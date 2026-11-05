<?php
require_once __DIR__ . '/auth.php';
require_admin();
require_once __DIR__ . '/form-helpers.php';
require_role('gemstones');

$id      = (int)($_GET['id'] ?? 0);
$product = null;
if ($id) {
    $stmt = db()->prepare("SELECT * FROM products WHERE id=?");
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    if (!$product) {
        header('Location: ' . BASE_URL . 'admin/gemstones-list.php');
        exit;
    }
}
$page_title = $product ? 'Edit Gemstone' : 'Add Gemstone';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (verify_csrf()) {
        $action = $_POST['action'] ?? 'save';

        if ($action === 'save') {
            $name        = trim($_POST['name'] ?? '');
            $sku         = trim($_POST['sku'] ?? '');
            $categoryId  = (int)($_POST['category_id'] ?? 0) ?: null;
            $shapeId     = (int)($_POST['shape_id'] ?? 0) ?: null;
            $treatmentId = (int)($_POST['treatment_id'] ?? 0) ?: null;
            $originId    = (int)($_POST['origin_id'] ?? 0) ?: null;
            $weight      = $_POST['weight'] !== '' ? (float)$_POST['weight'] : null;
            $dimensions  = trim($_POST['dimensions'] ?? '') ?: null;
            $description = trim($_POST['description'] ?? '');
            $certInfo    = trim($_POST['certificate_info'] ?? '');
            $certLab     = trim($_POST['certificate_lab'] ?? '') ?: null;

            // Certificate file (PDF or image): replace on upload, or clear when "remove" is ticked
            $certFile = $product['certificate_file'] ?? null;
            if (!empty($_POST['remove_certificate_file']) && $certFile) {
                if (file_exists(UPLOAD_DIR . '/' . $certFile)) @unlink(UPLOAD_DIR . '/' . $certFile);
                $certFile = null;
            }
            $certFile = handle_upload('certificate_file', $certFile ?? '', ['pdf', 'jpg', 'jpeg', 'png', 'webp'], 10 * 1024 * 1024) ?: null;
            $status      = $_POST['status'] ?? 'available';
            if (!array_key_exists($status, product_status_labels())) $status = 'available';
            $isActive    = isset($_POST['is_active']) ? 1 : 0;

            $price          = $_POST['price'] !== '' ? max(0, (float)$_POST['price']) : null;
            $discountType   = $_POST['discount_type'] ?? 'none';
            if (!in_array($discountType, ['none', 'amount', 'percentage'], true)) $discountType = 'none';
            $discountValue  = $_POST['discount_value'] !== '' ? (float)$_POST['discount_value'] : null;
            if ($discountValue !== null) {
                $discountValue = $discountType === 'percentage' ? max(0, min(100, $discountValue)) : max(0, $discountValue);
            }
            $discountActive = (isset($_POST['discount_active']) && $discountType !== 'none' && $discountValue !== null && $discountValue > 0) ? 1 : 0;
            $quantity       = max(0, (int)($_POST['quantity'] ?? 1));

            // Restocking a Reserved/Sold gemstone (quantity back above 0) should clear that
            // auto-set status automatically — otherwise it stays hidden as unavailable even
            // though units now exist to sell again.
            if ($quantity > 0 && in_array($status, ['reserved', 'sold'], true)) {
                $status = 'available';
            }

            if ($name === '') {
                set_flash('error', 'Please enter a gemstone name.');
                header('Location: ' . BASE_URL . 'admin/gemstones-edit.php' . ($id ? '?id=' . $id : ''));
                exit;
            }

            if ($id) {
                $slug = unique_slug('products', $name, $id);
                $stmt = db()->prepare("UPDATE products SET name=?, slug=?, sku=?, price=?, discount_type=?, discount_value=?, discount_active=?, quantity=?, category_id=?, shape_id=?, treatment_id=?, origin_id=?, weight=?, dimensions=?, description=?, certificate_info=?, certificate_lab=?, certificate_file=?, status=?, is_active=? WHERE id=?");
                $stmt->execute([$name, $slug, $sku, $price, $discountType, $discountValue, $discountActive, $quantity, $categoryId, $shapeId, $treatmentId, $originId, $weight, $dimensions, $description, $certInfo, $certLab, $certFile, $status, $isActive, $id]);
            } else {
                $slug = unique_slug('products', $name);
                $ord  = db()->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM products")->fetchColumn();
                $stmt = db()->prepare("INSERT INTO products (name, slug, sku, price, discount_type, discount_value, discount_active, quantity, category_id, shape_id, treatment_id, origin_id, weight, dimensions, description, certificate_info, certificate_lab, certificate_file, status, is_active, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                $stmt->execute([$name, $slug, $sku, $price, $discountType, $discountValue, $discountActive, $quantity, $categoryId, $shapeId, $treatmentId, $originId, $weight, $dimensions, $description, $certInfo, $certLab, $certFile, $status, $isActive, $ord]);
                $id = (int) db()->lastInsertId();
            }

            set_flash('success', 'Gemstone saved.');
            header('Location: ' . BASE_URL . 'admin/gemstones-edit.php?id=' . $id);
            exit;
        }
        elseif ($action === 'upload_video' && $id) {
            $video = handle_video_upload('video', $product['video'] ?? '', 30 * 1024 * 1024);
            db()->prepare("UPDATE products SET video=? WHERE id=?")->execute([$video, $id]);
            set_flash('success', 'Video updated.');
            header('Location: ' . BASE_URL . 'admin/gemstones-edit.php?id=' . $id);
            exit;
        }
        elseif ($action === 'upload_images' && $id) {
            if (!empty($_FILES['images']['name'][0])) {
                $hasPrimary = (bool) db()->query("SELECT COUNT(*) FROM product_images WHERE product_id=$id AND is_primary=1")->fetchColumn();
                $maxOrd     = (int) db()->query("SELECT COALESCE(MAX(sort_order),0) FROM product_images WHERE product_id=$id")->fetchColumn();

                foreach ($_FILES['images']['name'] as $i => $fname) {
                    if ($_FILES['images']['error'][$i] !== UPLOAD_ERR_OK) continue;
                    $_FILES['__single'] = [
                        'name'     => $fname,
                        'type'     => $_FILES['images']['type'][$i],
                        'tmp_name' => $_FILES['images']['tmp_name'][$i],
                        'error'    => $_FILES['images']['error'][$i],
                        'size'     => $_FILES['images']['size'][$i],
                    ];
                    $saved = handle_upload('__single', '');
                    if ($saved) {
                        resize_crop_image_to_square($saved);
                        $maxOrd++;
                        $primary = !$hasPrimary ? 1 : 0;
                        if ($primary) $hasPrimary = true;
                        db()->prepare("INSERT INTO product_images (product_id, image, is_primary, sort_order) VALUES (?,?,?,?)")
                            ->execute([$id, $saved, $primary, $maxOrd]);
                    }
                }
                set_flash('success', 'Images uploaded.');
            }
            header('Location: ' . BASE_URL . 'admin/gemstones-edit.php?id=' . $id);
            exit;
        }
        elseif ($action === 'delete_image') {
            $imgId = (int)($_POST['image_id'] ?? 0);
            $row   = db()->prepare("SELECT * FROM product_images WHERE id=? AND product_id=?");
            $row->execute([$imgId, $id]);
            $img = $row->fetch();
            if ($img) {
                if ($img['image'] && file_exists(UPLOAD_DIR . '/' . $img['image'])) @unlink(UPLOAD_DIR . '/' . $img['image']);
                db()->prepare("DELETE FROM product_images WHERE id=?")->execute([$imgId]);
                if ($img['is_primary']) {
                    $next = db()->prepare("SELECT id FROM product_images WHERE product_id=? ORDER BY sort_order, id LIMIT 1");
                    $next->execute([$id]);
                    $nextId = $next->fetchColumn();
                    if ($nextId) db()->prepare("UPDATE product_images SET is_primary=1 WHERE id=?")->execute([$nextId]);
                }
            }
            header('Location: ' . BASE_URL . 'admin/gemstones-edit.php?id=' . $id);
            exit;
        }
        elseif ($action === 'set_primary_image') {
            $imgId = (int)($_POST['image_id'] ?? 0);
            db()->prepare("UPDATE product_images SET is_primary=0 WHERE product_id=?")->execute([$id]);
            db()->prepare("UPDATE product_images SET is_primary=1 WHERE id=? AND product_id=?")->execute([$imgId, $id]);
            header('Location: ' . BASE_URL . 'admin/gemstones-edit.php?id=' . $id);
            exit;
        }
    }
    header('Location: ' . BASE_URL . 'admin/gemstones-edit.php' . ($id ? '?id=' . $id : ''));
    exit;
}

$categories   = get_categories_tree(false);
$shapes       = get_shapes(false);
$treatments   = get_treatments(false);
$origins      = get_origins(false);
$statusLabels = product_status_labels();
$images       = $id ? get_product_images($id) : [];

require_once __DIR__ . '/layout-top.php';
?>

<form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">

    <div class="card">
        <div class="card-head-row">
            <div><h2><?= $product ? 'Edit Gemstone' : 'Add Gemstone' ?></h2>
            <p class="card-sub" style="margin:4px 0 0;">Core details shown on the catalogue and product page.</p></div>
            <button type="submit" class="btn btn-primary">Save Gemstone</button>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label>Name</label>
                <input type="text" name="name" class="form-control" value="<?= e($product['name'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label>Lot Number <span class="hint">(unique ID, e.g. PSANEC502)</span></label>
                <input type="text" name="sku" class="form-control" value="<?= e($product['sku'] ?? '') ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label>Category</label>
                <select name="category_id" class="form-control">
                    <option value="">— Select —</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (isset($product['category_id']) && (int)$product['category_id'] === (int)$c['id']) ? 'selected' : '' ?>><?= !empty($c['depth']) ? '— ' : '' ?><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Weight (carat)</label>
                <input type="number" step="0.01" min="0" name="weight" class="form-control" value="<?= e($product['weight'] ?? '') ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group" style="grid-column: span 2;">
                <label>Measurements (mm) <span class="hint">(optional)</span></label>
                <input type="text" name="dimensions" class="form-control" value="<?= e($product['dimensions'] ?? '') ?>" placeholder="e.g. 10.9 x 8.9">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label>Shape</label>
                <select name="shape_id" class="form-control">
                    <option value="">— Select —</option>
                    <?php foreach ($shapes as $s): ?>
                        <option value="<?= (int)$s['id'] ?>" <?= (isset($product['shape_id']) && (int)$product['shape_id'] === (int)$s['id']) ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Treatment</label>
                <select name="treatment_id" class="form-control">
                    <option value="">— Select —</option>
                    <?php foreach ($treatments as $t): ?>
                        <option value="<?= (int)$t['id'] ?>" <?= (isset($product['treatment_id']) && (int)$product['treatment_id'] === (int)$t['id']) ? 'selected' : '' ?>><?= e($t['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label>Origin</label>
                <select name="origin_id" class="form-control">
                    <option value="">— Select —</option>
                    <?php foreach ($origins as $o): ?>
                        <option value="<?= (int)$o['id'] ?>" <?= (isset($product['origin_id']) && (int)$product['origin_id'] === (int)$o['id']) ? 'selected' : '' ?>><?= e($o['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Availability</label>
                <select name="status" class="form-control">
                    <?php foreach ($statusLabels as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= (isset($product['status']) ? $product['status'] === $key : $key === 'available') ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

    </div>

    <div class="card">
        <h2>Pricing &amp; Discount</h2>
        <p class="card-sub">The gemstone-only selling price. Shipping is calculated separately and added by an admin after the order is placed.</p>

        <div class="form-row">
            <div class="form-group">
                <label>Price (USD)</label>
                <input type="number" step="0.01" min="0" name="price" class="form-control" value="<?= e($product['price'] ?? '') ?>" placeholder="e.g. 1250.00">
            </div>
            <div class="form-group">
                <label>Quantity in Stock</label>
                <input type="number" step="1" min="0" name="quantity" class="form-control" value="<?= e($product['quantity'] ?? 1) ?>">
                <div class="hint" style="margin-top:6px;">Most gemstones are one-of-a-kind (1). For products you hold in bulk, set the actual number of units available (e.g. 15–20).</div>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label>Discount Type</label>
                <select name="discount_type" class="form-control">
                    <option value="none" <?= (($product['discount_type'] ?? 'none') === 'none') ? 'selected' : '' ?>>No Discount</option>
                    <option value="amount" <?= (($product['discount_type'] ?? '') === 'amount') ? 'selected' : '' ?>>Fixed Amount Off</option>
                    <option value="percentage" <?= (($product['discount_type'] ?? '') === 'percentage') ? 'selected' : '' ?>>Percentage Off</option>
                </select>
            </div>
            <div class="form-group">
                <label>Discount Value</label>
                <input type="number" step="0.01" min="0" name="discount_value" class="form-control" value="<?= e($product['discount_value'] ?? '') ?>" placeholder="e.g. 10">
            </div>
        </div>

        <div class="form-group">
            <label class="switch-label">
                <input type="checkbox" name="discount_active" value="1" <?= !empty($product['discount_active']) ? 'checked' : '' ?>>
                Discount is active (shown to customers)
            </label>
        </div>

        <?php $editPricing = $product ? product_pricing($product) : null; if ($editPricing && $editPricing['original'] !== null): ?>
            <p class="hint">Customer sees:
                <?php if ($editPricing['has_discount']): ?>
                    <span class="price-was"><?= format_money($editPricing['original']) ?></span> <span class="price-now"><?= format_money($editPricing['final']) ?></span>
                <?php else: ?>
                    <span class="price-now"><?= format_money($editPricing['final']) ?></span>
                <?php endif; ?>
            </p>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="form-group">
            <label>Description</label>
            <textarea name="description" class="form-control" rows="4"><?= e($product['description'] ?? '') ?></textarea>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label>Certificate Lab <span class="hint">(e.g. AGL, GIA, GRS — optional)</span></label>
                <input type="text" name="certificate_lab" class="form-control" value="<?= e($product['certificate_lab'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Certificate File <span class="hint">(PDF or image, up to 10MB)</span></label>
                <input type="file" name="certificate_file" accept="application/pdf,image/jpeg,image/png,image/webp">
                <?php if (!empty($product['certificate_file'])): ?>
                    <div class="hint" style="margin-top:6px;">
                        Current: <a href="<?= UPLOAD_URL . e($product['certificate_file']) ?>" target="_blank" rel="noopener">View certificate</a>
                        — uploading a new file replaces it.
                        <label class="switch-label" style="margin-top:6px;">
                            <input type="checkbox" name="remove_certificate_file" value="1"> Remove current certificate
                        </label>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label>Certificate Notes <span class="hint">(certificate number, extra details — optional)</span></label>
            <textarea name="certificate_info" class="form-control" rows="2"><?= e($product['certificate_info'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
            <label class="switch-label">
                <input type="checkbox" name="is_active" value="1" <?= (!$product || $product['is_active']) ? 'checked' : '' ?>>
                Show this gemstone on the website
            </label>
        </div>
    </div>
</form>

<div class="card">
    <h2>Product Images</h2>
    <p class="card-sub">The Primary image is used as the catalogue thumbnail. Images are cropped to exactly 1000 × 1000px before upload — use the crop tool that opens when you choose a file.</p>

    <?php if ($images): ?>
        <div class="gem-image-grid">
            <?php foreach ($images as $img): ?>
                <div class="gem-image-item">
                    <img src="<?= UPLOAD_URL . e($img['image']) ?>">
                    <?php if ($img['is_primary']): ?><span class="badge on gem-image-badge">Primary</span><?php endif; ?>
                    <div class="gem-image-actions">
                        <?php if (!$img['is_primary']): ?>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="set_primary_image">
                                <input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
                                <button class="btn btn-sm" type="submit">Make Primary</button>
                            </form>
                        <?php endif; ?>
                        <form method="post" onsubmit="return confirm('Delete this image?')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_image">
                            <input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
                            <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="section-divider"></div>
    <?php endif; ?>

    <?php if ($product): ?>
        <form method="post" enctype="multipart/form-data" id="imagesUploadForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_images">
            <div class="form-group">
                <label>Add More Images</label>
                <input type="file" id="imagesFileInput" name="images[]" accept="image/*" multiple>
                <div class="hint" style="margin-top:6px;">Select one or more photos — you'll be asked to crop each one to a 1000 × 1000px square before they're added below.</div>
            </div>
            <div id="croppedPreviewList" class="gem-image-grid" style="display:none;margin-bottom:16px;"></div>
            <button type="submit" class="btn btn-primary" id="uploadImagesBtn" disabled>Upload Images</button>
        </form>

        <!-- Crop modal -->
        <div id="cropModal" class="crop-modal" style="display:none;">
            <div class="crop-modal-box">
                <div class="crop-modal-head">
                    <h3>Crop Image <span id="cropModalCount"></span></h3>
                    <p class="card-sub" style="margin:2px 0 0;">Drag to reposition, resize the corners to zoom. The output will be exactly 1000 × 1000px.</p>
                </div>
                <div class="crop-modal-body">
                    <img id="cropModalImage" src="" alt="">
                </div>
                <div class="crop-modal-actions">
                    <button type="button" class="btn btn-sm" id="cropSkipBtn">Skip This Image</button>
                    <button type="button" class="btn btn-sm btn-primary" id="cropConfirmBtn">Crop &amp; Continue</button>
                </div>
            </div>
        </div>
    <?php else: ?>
        <p class="card-sub">Save the gemstone first, then come back here to upload images.</p>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Product Video</h2>
    <p class="card-sub">Optional MP4 shown in the gallery alongside the images, at the same size and aspect ratio. Use a white background, matching the product photos.</p>

    <?php if (!empty($product['video'])): ?>
        <video src="<?= UPLOAD_URL . e($product['video']) ?>" controls style="width:220px;aspect-ratio:1/1;object-fit:cover;border-radius:8px;margin-bottom:14px;display:block;"></video>
    <?php endif; ?>

    <?php if ($product): ?>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_video">
            <div class="form-group">
                <label>Video File</label>
                <input type="file" name="video" accept="video/mp4,video/webm,video/quicktime">
                <div class="hint" style="margin-top:6px;">Uploading a new file replaces the current video. Up to 30MB.</div>
            </div>
            <button type="submit" class="btn btn-primary">Upload Video</button>
        </form>
    <?php else: ?>
        <p class="card-sub">Save the gemstone first, then come back here to upload a video.</p>
    <?php endif; ?>
</div>

<?php if ($product): ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script>
<script>
(function () {
    var fileInput   = document.getElementById('imagesFileInput');
    var previewList = document.getElementById('croppedPreviewList');
    var uploadBtn    = document.getElementById('uploadImagesBtn');
    var uploadForm   = document.getElementById('imagesUploadForm');
    var modal        = document.getElementById('cropModal');
    var modalImg      = document.getElementById('cropModalImage');
    var modalCount    = document.getElementById('cropModalCount');
    var skipBtn       = document.getElementById('cropSkipBtn');
    var confirmBtn    = document.getElementById('cropConfirmBtn');
    if (!fileInput) return;

    var CROP_SIZE = 1000;
    var queue = [];       // remaining raw Files still to crop
    var queueTotal = 0;
    var croppedFiles = []; // resulting cropped File objects
    var cropper = null;
    var currentObjectUrl = null;

    function updateInputFiles() {
        var dt = new DataTransfer();
        croppedFiles.forEach(function (f) { dt.items.add(f); });
        fileInput.files = dt.files;
        uploadBtn.disabled = croppedFiles.length === 0;
    }

    function renderPreviews() {
        previewList.innerHTML = '';
        previewList.style.display = croppedFiles.length ? 'grid' : 'none';
        croppedFiles.forEach(function (file, idx) {
            var url = URL.createObjectURL(file);
            var item = document.createElement('div');
            item.className = 'cropped-preview-item';
            item.innerHTML = '<img src="' + url + '"><button type="button" class="cropped-preview-remove" aria-label="Remove">&times;</button>';
            item.querySelector('button').addEventListener('click', function () {
                croppedFiles.splice(idx, 1);
                updateInputFiles();
                renderPreviews();
            });
            previewList.appendChild(item);
        });
    }

    function closeModal() {
        modal.style.display = 'none';
        if (cropper) { cropper.destroy(); cropper = null; }
        if (currentObjectUrl) { URL.revokeObjectURL(currentObjectUrl); currentObjectUrl = null; }
    }

    function processNext() {
        if (!queue.length) {
            closeModal();
            updateInputFiles();
            renderPreviews();
            return;
        }
        var file = queue.shift();
        var doneCount = queueTotal - queue.length;
        modalCount.textContent = '(' + doneCount + ' of ' + queueTotal + ')';

        currentObjectUrl = URL.createObjectURL(file);
        modal.style.display = 'flex';
        modalImg.src = currentObjectUrl;

        modalImg.onload = function () {
            if (cropper) cropper.destroy();
            cropper = new Cropper(modalImg, {
                aspectRatio: 1,
                viewMode: 1,
                autoCropArea: 1,
                dragMode: 'move',
                background: false,
                responsive: true
            });
        };
    }

    fileInput.addEventListener('change', function () {
        if (!fileInput.files || !fileInput.files.length) return;
        queue = Array.prototype.slice.call(fileInput.files);
        queueTotal = queue.length;
        processNext();
    });

    confirmBtn.addEventListener('click', function () {
        if (!cropper) return;
        var canvas = cropper.getCroppedCanvas({ width: CROP_SIZE, height: CROP_SIZE, imageSmoothingQuality: 'high' });
        canvas.toBlob(function (blob) {
            if (blob) {
                var name = 'cropped-' + Date.now() + '-' + croppedFiles.length + '.jpg';
                croppedFiles.push(new File([blob], name, { type: 'image/jpeg' }));
            }
            if (cropper) { cropper.destroy(); cropper = null; }
            if (currentObjectUrl) { URL.revokeObjectURL(currentObjectUrl); currentObjectUrl = null; }
            processNext();
        }, 'image/jpeg', 0.92);
    });

    skipBtn.addEventListener('click', function () {
        if (cropper) { cropper.destroy(); cropper = null; }
        if (currentObjectUrl) { URL.revokeObjectURL(currentObjectUrl); currentObjectUrl = null; }
        processNext();
    });

    uploadForm.addEventListener('submit', function (e) {
        if (!croppedFiles.length) {
            e.preventDefault();
        }
    });
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/layout-bottom.php'; ?>
