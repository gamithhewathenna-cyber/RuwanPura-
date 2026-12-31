<?php
require_once __DIR__ . '/includes/functions.php';
maybe_show_maintenance_page();

$suggestedProducts = get_suggested_products(12);

include __DIR__ . '/includes/header.php';
?>

<!-- ================= CART ================= -->
<section class="cart-page">
    <div class="container">
        <h1 class="cart-page-title">Your Cart</h1>

        <div id="cartEmpty" class="cart-empty" style="display:none;">
            Your cart is empty. <a href="<?= BASE_URL ?>gemstones.php">Browse the catalogue</a> to add gemstones.
        </div>

        <div id="cartWrap" class="cart-wrap" style="display:none;">
            <div>
                <div class="cart-items" id="cartItems"></div>
            </div>

            <div class="cart-checkout">
                <h2>Order Summary</h2>
                <div class="shipping-note">
                    <ul>
                        <li>Our gemstones are priced <strong>on request</strong> — prices are not listed online.</li>
                        <li>After you place your order, <strong>our team will contact you within a few hours</strong> with the gemstone price and shipping charges.</li>
                        <li>The <strong>final amount, including shipping</strong>, will be confirmed with you before payment.</li>
                    </ul>
                </div>
                <a href="<?= BASE_URL ?>checkout.php" class="btn-dark" style="display:block;text-align:center;margin-top:18px;">Proceed to Checkout</a>
            </div>
        </div>
    </div>
</section>

<?php if ($suggestedProducts): ?>
<!-- ================= YOU MAY ALSO LIKE ================= -->
<?php // cart.js hides stones already in the cart, shows the first 4 left, and hides the section if none remain ?>
<section class="related-products" id="cartSuggestions" data-show="4">
    <div class="container">
        <h2 class="related-title">You May Also Like</h2>
        <div class="product-grid">
            <?php foreach ($suggestedProducts as $i => $sp): ?>
                <a href="<?= BASE_URL ?>gemstone.php?slug=<?= urlencode($sp['slug']) ?>" class="product-card"
                   data-id="<?= (int) $sp['id'] ?>"<?= $i >= 4 ? ' style="display:none;"' : '' ?>>
                    <div class="product-card-img">
                        <?php if ($sp['thumb']): ?>
                            <img src="<?= UPLOAD_URL . e($sp['thumb']) ?>" alt="<?= e($sp['name']) ?>" loading="lazy">
                        <?php else: ?>
                            <div class="product-card-noimg">No Image</div>
                        <?php endif; ?>
                    </div>
                    <div class="product-card-body">
                        <h3><?= e($sp['name']) ?></h3>
                        <p class="product-card-meta">
                            <?php
                                $spMeta = [];
                                if ($sp['weight'] !== null) $spMeta[] = $sp['weight'] . ' ct';
                                $spShape = lookup_name('gem_shapes', $sp['shape_id']);
                                if ($spShape) $spMeta[] = $spShape;
                                echo e(implode(' · ', $spMeta));
                            ?>
                        </p>
                        <p class="cart-item-price" style="margin-top:8px;"><span class="price-now">Price on Request</span></p>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
