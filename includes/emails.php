<?php
/**
 * Order email notifications — plain text, sent through send_mail()
 * (SMTP when configured in Website Settings, otherwise PHP mail()).
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/mailer.php';

/* Shared bank-transfer instructions block, built from the bank_details content group */
function bank_transfer_instructions_text()
{
    $lines = [];
    if (c('bank_name')) $lines[] = 'Bank: ' . c('bank_name');
    if (c('bank_account_name')) $lines[] = 'Account Name: ' . c('bank_account_name');
    if (c('bank_account_number')) $lines[] = 'Account Number: ' . c('bank_account_number');
    if (c('bank_branch')) $lines[] = 'Branch: ' . c('bank_branch');
    if (c('bank_swift')) $lines[] = 'SWIFT / BIC: ' . c('bank_swift');
    if (c('bank_instructions_extra')) $lines[] = c('bank_instructions_extra');

    if (!$lines) return "Our team will send bank transfer details shortly.";
    return implode("\n", $lines);
}

/* $withPrices = false for customer emails sent before the team has quoted (prices are on request) */
function order_items_summary_text($items, $withPrices = true)
{
    $lines = [];
    foreach ($items as $it) {
        $meta = [];
        if ($it['weight'] !== null) $meta[] = $it['weight'] . ' ct';
        if ($it['shape']) $meta[] = $it['shape'];
        if ((int) $it['quantity'] > 1) $meta[] = 'Qty ' . (int) $it['quantity'];
        $lines[] = '- ' . $it['product_name'] . ($meta ? ' (' . implode(', ', $meta) . ')' : '')
                 . ($withPrices ? ' — ' . format_money($it['line_total']) : '');
    }
    return implode("\n", $lines);
}

function send_order_placed_email($order, $items)
{
    $siteName   = setting('site_name', 'Ruwanpura Gems');
    $adminEmail = setting('admin_email');

    $body = "Dear {$order['customer_name']},\n\n"
          . "Your order has been received and is currently being processed. Our team will contact you with the price and shipping charges before payment.\n\n"
          . "Order Number: {$order['order_number']}\n\n"
          . "Items:\n" . order_items_summary_text($items, false) . "\n\n"
          . "- Our gemstones are priced on request — prices are not listed online.\n"
          . "- Our team will contact you within a few hours with the gemstone price and shipping charges.\n"
          . "- The final amount, including shipping, will be confirmed with you before payment.\n\n"
          . "Best regards,\n$siteName";

    send_mail($order['customer_email'], "Order Received — {$order['order_number']} — $siteName", $body, ['reply_to' => $adminEmail]);

    // Notify the admin email + every "Notification Emails (CC)" address
    $shipTo = implode(', ', array_filter([
        $order['shipping_address_line1'] ?? '', $order['shipping_address_line2'] ?? '', $order['shipping_city'] ?? '',
        $order['shipping_state'] ?? '', $order['shipping_postal_code'] ?? '', $order['shipping_country'] ?? '',
    ]));
    $adminUrl = (defined('SITE_URL') ? rtrim(SITE_URL, '/') . '/' : site_url()) . 'admin/orders-edit.php?id=' . (int) $order['id'];

    $adminBody = "A new order has been placed.\n\n"
               . "Order Number: {$order['order_number']}\n"
               . "Customer: {$order['customer_name']}\n"
               . "Email: {$order['customer_email']}\n"
               . (!empty($order['customer_phone']) ? "Phone: {$order['customer_phone']}\n" : '')
               . (!empty($order['customer_wechat']) ? "WeChat ID: {$order['customer_wechat']}\n" : '')
               . (!empty($order['customer_country']) ? "Country: {$order['customer_country']}\n" : '')
               . ($shipTo !== '' ? "Ship to: $shipTo\n" : '')
               . "\nItems:\n" . order_items_summary_text($items) . "\n\n"
               . "Gemstone Total: " . format_money($order['gemstone_total']) . "\n\n"
               . "Open the order to add the shipping charge:\n$adminUrl\n\n"
               . "Reply to this email to contact the customer directly.";
    send_notification("New Order — {$order['order_number']} — {$order['customer_name']}", $adminBody,
        ['reply_to' => $order['customer_email'], 'reply_to_name' => $order['customer_name']]);
}

function send_shipping_confirmation_email($order, $items)
{
    $siteName = setting('site_name', 'Ruwanpura Gems');

    $body = "Dear {$order['customer_name']},\n\n"
          . "Thank you for your order. We have now calculated your shipping charge.\n\n"
          . "Order Number: {$order['order_number']}\n\n"
          . "Items:\n" . order_items_summary_text($items) . "\n\n"
          . "Gemstone Total: " . format_money($order['gemstone_total']) . "\n"
          . "Shipping Charge: " . format_money($order['shipping_charge']) . "\n"
          . "Final Payable Total: " . format_money($order['final_total']) . "\n\n"
          . "Payment Method: Bank Transfer\n"
          . bank_transfer_instructions_text() . "\n\n"
          . "Please make your payment and reference your order number: {$order['order_number']}.\n\n"
          . "Best regards,\n$siteName";

    return send_mail($order['customer_email'], "Your Final Total — {$order['order_number']} — $siteName", $body, ['reply_to' => setting('admin_email')]);
}

function send_payment_confirmation_email($order, $items)
{
    $siteName = setting('site_name', 'Ruwanpura Gems');

    $body = "Dear {$order['customer_name']},\n\n"
          . "We have received and verified your payment. Thank you!\n\n"
          . "Order Number: {$order['order_number']}\n"
          . "Final Total Paid: " . format_money($order['final_total']) . "\n\n"
          . "Your order is now confirmed and will be prepared for shipment. We will keep you updated on its status.\n\n"
          . "Best regards,\n$siteName";

    return send_mail($order['customer_email'], "Payment Confirmed — {$order['order_number']} — $siteName", $body, ['reply_to' => setting('admin_email')]);
}
