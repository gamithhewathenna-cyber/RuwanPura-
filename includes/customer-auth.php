<?php
/**
 * Customer authentication layer (mirrors admin/auth.php, customer-scoped).
 */
require_once __DIR__ . '/functions.php';

/* Require a logged-in customer (include at top of protected account/checkout pages) */
function require_customer()
{
    if (empty($_SESSION['customer_id'])) {
        header('Location: ' . BASE_URL . 'account/login.php');
        exit;
    }
    // The account may have been deleted by an admin while this session was open
    if (!current_customer()) {
        logout_customer();
        header('Location: ' . BASE_URL . 'account/login.php');
        exit;
    }
}

/* Check an email + password without logging in. Returns the customer row or false. */
function check_customer_credentials($email, $password)
{
    $stmt = db()->prepare("SELECT * FROM customers WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $customer = $stmt->fetch();
    if (!$customer || !password_verify($password, $customer['password_hash'])) {
        return false;
    }
    if (password_needs_rehash($customer['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare("UPDATE customers SET password_hash = ? WHERE id = ?")
            ->execute([password_hash($password, PASSWORD_DEFAULT), $customer['id']]);
    }
    return $customer;
}

/* Start the logged-in customer session for a customer row (or id). */
function login_customer_session($customer)
{
    if (!is_array($customer)) {
        $stmt = db()->prepare("SELECT * FROM customers WHERE id = ? LIMIT 1");
        $stmt->execute([(int) $customer]);
        $customer = $stmt->fetch();
        if (!$customer) return false;
    }
    session_regenerate_id(true);
    $_SESSION['customer_id']    = $customer['id'];
    $_SESSION['customer_name']  = $customer['full_name'];
    $_SESSION['customer_email'] = $customer['email'];
    return true;
}

/* Password-only login (kept for compatibility; login pages add the OTP step). */
function attempt_customer_login($email, $password)
{
    $customer = check_customer_credentials($email, $password);
    return $customer ? login_customer_session($customer) : false;
}

/* Shared password step for account/login.php and checkout.php.
   $returnTo is where to send the customer once fully signed in.
   Redirects and exits on success; returns an error message otherwise. */
function begin_customer_login($email, $password, $returnTo, $remember = false)
{
    require_once __DIR__ . '/otp.php';
    $customer = check_customer_credentials($email, $password);
    if (!$customer) return 'Invalid email or password.';

    if (!otp_enabled('customer')) {
        login_customer_session($customer);
        if ($remember) remember_issue('customer', $customer['id']);
        set_flash('success', 'Welcome back, ' . $customer['full_name'] . '.');
        header('Location: ' . $returnTo);
        exit;
    }
    if (otp_start('customer', $customer['id'], $customer['email'], $customer['full_name'], ['return' => $returnTo, 'remember' => $remember ? 1 : 0])) {
        header('Location: ' . BASE_URL . 'account/login-verify.php');
        exit;
    }
    return 'We could not email your verification code right now. Please try again in a few minutes or contact us.';
}

function logout_customer()
{
    remember_forget('customer'); // also forget this browser's "Remember me"
    unset($_SESSION['customer_id'], $_SESSION['customer_name'], $_SESSION['customer_email']);
    session_regenerate_id(true);
}

function current_customer_id()
{
    return $_SESSION['customer_id'] ?? null;
}

function current_customer()
{
    static $cache = null;
    $id = current_customer_id();
    if (!$id) return null;
    if ($cache !== null && (int) $cache['id'] === (int) $id) return $cache;
    $stmt = db()->prepare("SELECT * FROM customers WHERE id = ?");
    $stmt->execute([$id]);
    $cache = $stmt->fetch() ?: null;
    return $cache;
}

/* Register a new customer account. Returns ['id' => int] on success,
   or ['errors' => [...]] on validation failure. */
function register_customer($data)
{
    $fullName = trim($data['full_name'] ?? '');
    $email    = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';
    $errors   = [];

    if ($fullName === '') $errors[] = 'Please enter your full name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
    $wechat = trim($data['wechat_id'] ?? '');
    if ($wechat === '') $errors[] = 'Please enter your WeChat ID.';
    elseif (mb_strlen($wechat) > 100) $errors[] = 'WeChat ID is too long.';

    if (!$errors) {
        $chk = db()->prepare("SELECT COUNT(*) FROM customers WHERE email = ?");
        $chk->execute([$email]);
        if ((int) $chk->fetchColumn() > 0) {
            $errors[] = 'An account with that email already exists. Please log in instead.';
        }
    }

    if ($errors) return ['errors' => $errors];

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = db()->prepare("INSERT INTO customers (full_name, email, password_hash, phone, country,
        billing_address_line1, billing_address_line2, billing_city, billing_state, billing_postal_code, billing_country,
        shipping_same_as_billing, shipping_address_line1, shipping_address_line2, shipping_city, shipping_state, shipping_postal_code, shipping_country)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $stmt->execute(customer_profile_params($data, $fullName, $email, $hash));

    $newId = (int) db()->lastInsertId();
    save_customer_wechat($newId, $wechat);

    return ['id' => $newId];
}

/* Update an existing customer's profile + address fields (not password/email). */
function save_customer_profile($customerId, $data)
{
    $row = db()->prepare("SELECT full_name FROM customers WHERE id = ?");
    $row->execute([$customerId]);
    $existing = $row->fetch();
    if (!$existing) return false;

    $fullName      = trim($data['full_name'] ?? $existing['full_name']);
    $sameAsBilling = !empty($data['shipping_same_as_billing']) ? 1 : 0;

    $stmt = db()->prepare("UPDATE customers SET full_name=?, phone=?, country=?,
        billing_address_line1=?, billing_address_line2=?, billing_city=?, billing_state=?, billing_postal_code=?, billing_country=?,
        shipping_same_as_billing=?, shipping_address_line1=?, shipping_address_line2=?, shipping_city=?, shipping_state=?, shipping_postal_code=?, shipping_country=?
        WHERE id=?");
    $stmt->execute([
        $fullName,
        trim($data['phone'] ?? ''),
        trim($data['country'] ?? ''),
        trim($data['billing_address_line1'] ?? ''),
        trim($data['billing_address_line2'] ?? ''),
        trim($data['billing_city'] ?? ''),
        trim($data['billing_state'] ?? ''),
        trim($data['billing_postal_code'] ?? ''),
        trim($data['billing_country'] ?? ''),
        $sameAsBilling,
        $sameAsBilling ? trim($data['billing_address_line1'] ?? '') : trim($data['shipping_address_line1'] ?? ''),
        $sameAsBilling ? trim($data['billing_address_line2'] ?? '') : trim($data['shipping_address_line2'] ?? ''),
        $sameAsBilling ? trim($data['billing_city'] ?? '') : trim($data['shipping_city'] ?? ''),
        $sameAsBilling ? trim($data['billing_state'] ?? '') : trim($data['shipping_state'] ?? ''),
        $sameAsBilling ? trim($data['billing_postal_code'] ?? '') : trim($data['shipping_postal_code'] ?? ''),
        $sameAsBilling ? trim($data['billing_country'] ?? '') : trim($data['shipping_country'] ?? ''),
        $customerId,
    ]);

    if (array_key_exists('wechat_id', $data)) {
        save_customer_wechat($customerId, $data['wechat_id']);
    }

    $_SESSION['customer_name'] = $fullName;
    return true;
}

/* Store a customer's WeChat ID (adds the column on first use; no-op if that fails). */
function save_customer_wechat($customerId, $wechat)
{
    if (!ensure_wechat_columns()) return false;
    $wechat = mb_substr(trim((string) $wechat), 0, 100);
    db()->prepare("UPDATE customers SET wechat_id = ? WHERE id = ?")->execute([$wechat !== '' ? $wechat : null, (int) $customerId]);
    return true;
}

/* Shared field-extraction for register_customer()/save_customer_profile() —
   builds the ordered param list (full_name, email, password_hash, phone, country, billing..., shipping...). */
function customer_profile_params($data, $fullName, $email, $passwordHash)
{
    $sameAsBilling = !empty($data['shipping_same_as_billing']) ? 1 : 0;

    return [
        $fullName,
        $email,
        $passwordHash,
        trim($data['phone'] ?? ''),
        trim($data['country'] ?? ''),
        trim($data['billing_address_line1'] ?? ''),
        trim($data['billing_address_line2'] ?? ''),
        trim($data['billing_city'] ?? ''),
        trim($data['billing_state'] ?? ''),
        trim($data['billing_postal_code'] ?? ''),
        trim($data['billing_country'] ?? ''),
        $sameAsBilling,
        $sameAsBilling ? trim($data['billing_address_line1'] ?? '') : trim($data['shipping_address_line1'] ?? ''),
        $sameAsBilling ? trim($data['billing_address_line2'] ?? '') : trim($data['shipping_address_line2'] ?? ''),
        $sameAsBilling ? trim($data['billing_city'] ?? '') : trim($data['shipping_city'] ?? ''),
        $sameAsBilling ? trim($data['billing_state'] ?? '') : trim($data['shipping_state'] ?? ''),
        $sameAsBilling ? trim($data['billing_postal_code'] ?? '') : trim($data['shipping_postal_code'] ?? ''),
        $sameAsBilling ? trim($data['billing_country'] ?? '') : trim($data['shipping_country'] ?? ''),
    ];
}
