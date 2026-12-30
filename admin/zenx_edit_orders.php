<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/**
 * zenX Edit Orders — admin.
 * Tap-first editor: search, big +/- quantities, add by scan/search,
 * live recalc, refund/store-credit, email/print updated invoice,
 * audit trail. Original code.
 */
require 'includes/application_top.php';
require_once __DIR__ . '/includes/classes/ZenxEditOrdersManager.php';

function zeo_e($v) { return ZenxEditOrdersManager::e($v); }
function zeo_url($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8', false); }
$adminId = isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : 0;
$adminName = trim((string)($_SESSION['admin_name'] ?? ''));
if ($adminName === '' && $adminId > 0) {
    $ar = $db->Execute("SELECT admin_name FROM " . DB_PREFIX . "admin WHERE admin_id = " . $adminId);
    if (!$ar->EOF) $adminName = trim((string)$ar->fields['admin_name']);
}
if ($adminName === '') $adminName = 'Admin #' . $adminId;
$action = (string)($_GET['action'] ?? '');
$ordersId = (int)($_GET['oID'] ?? $_POST['oID'] ?? 0);

// AJAX endpoints (JSON in `payload`, entity-decoded: admin sanitizer
// HTML-encodes POST values, which would break json_decode).
if ($action === 'product_search' || $action === 'calculate') {
    header('Content-Type: application/json');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST'
        || empty($_POST['securityToken']) || !isset($_SESSION['securityToken'])
        || $_POST['securityToken'] !== $_SESSION['securityToken']) {
        echo json_encode(['error' => 'Security token mismatch']);
        exit;
    }
    $payload = json_decode(html_entity_decode((string)($_POST['payload'] ?? ''), ENT_QUOTES, 'UTF-8'), true);
    if (!is_array($payload)) $payload = [];
    if ($action === 'product_search') {
        echo json_encode(['products' => ZenxEditOrdersManager::productSearch((string)($payload['q'] ?? ''))]);
    } else {
        echo json_encode(ZenxEditOrdersManager::calculate(
            is_array($payload['lines'] ?? null) ? $payload['lines'] : [],
            ['discount' => $payload['discount'] ?? 0, 'shipping' => $payload['shipping'] ?? 0,
             'tax_override' => $payload['tax_override'] ?? null, 'extras' => $payload['extras'] ?? []]));
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['securityToken']) || !isset($_SESSION['securityToken'])
        || $_POST['securityToken'] !== $_SESSION['securityToken']) {
        $messageStack->add_session('Security token mismatch', 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_EDIT_ORDERS));
    }
    if ($action === 'settings') {
        $keys = ['ZENX_EDIT_ORDERS_ENABLED', 'ZENX_EDIT_ORDERS_ADJUST_STOCK',
            'ZENX_EDIT_ORDERS_REQUIRE_REASON', 'ZENX_EDIT_ORDERS_EMAIL_ON_SAVE',
            'ZENX_EDIT_ORDERS_ALLOW_STORE_CREDIT'];
        foreach ($keys as $key) {
            if (!isset($_POST[$key])) continue;
            $val = trim((string)$_POST[$key]) === 'true' ? 'true' : 'false';
            $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '$val',"
                . " last_modified = NOW() WHERE configuration_key = '$key'");
        }
        $messageStack->add_session('zenX Edit Orders settings saved', 'success');
        zen_redirect(zen_href_link(FILENAME_ZENX_EDIT_ORDERS, 'action=settings'));
    }
    if ($action === 'save' && $ordersId > 0) {
        $payload = json_decode(html_entity_decode((string)($_POST['payload'] ?? ''), ENT_QUOTES, 'UTF-8'), true);
        if (!is_array($payload)) {
            $messageStack->add_session('Could not read the edited order — nothing was saved.', 'error');
            zen_redirect(zen_href_link(FILENAME_ZENX_EDIT_ORDERS, 'oID=' . $ordersId));
        }
        [$ok, $msg] = ZenxEditOrdersManager::saveOrder($ordersId, $payload, $adminId, $adminName);
        $messageStack->add_session($msg, $ok ? 'success' : 'error');
        if ($ok && !empty($payload['email_invoice'])) {
            [, $mailMsg] = ZenxEditOrdersManager::emailInvoice($ordersId, $adminId, $adminName);
            $messageStack->add_session($mailMsg, 'caution');
        }
        zen_redirect(zen_href_link(FILENAME_ZENX_EDIT_ORDERS, 'oID=' . $ordersId));
    }
    if ($action === 'money' && $ordersId > 0) {
        [$ok, $msg] = ZenxEditOrdersManager::recordMoney($ordersId,
            (float)($_POST['amount'] ?? 0), (string)($_POST['method'] ?? ''),
            trim((string)($_POST['reference'] ?? '')), trim((string)($_POST['note'] ?? '')),
            $adminId, $adminName);
        $messageStack->add_session($msg, $ok ? 'success' : 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_EDIT_ORDERS, 'oID=' . $ordersId));
    }
    if ($action === 'email_invoice' && $ordersId > 0) {
        [$ok, $msg] = ZenxEditOrdersManager::emailInvoice($ordersId, $adminId, $adminName);
        $messageStack->add_session($msg, $ok ? 'success' : 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_EDIT_ORDERS, 'oID=' . $ordersId));
    }
}

// Printable updated invoice.
if ($action === 'invoice' && $ordersId > 0) {
    $data = ZenxEditOrdersManager::getOrder($ordersId);
    if (!$data) { echo 'Order not found'; exit; }
    $o = $data['order'];
    ?>
<!DOCTYPE html><html><head><meta charset="utf-8"><title>Invoice order #<?= (int)$ordersId ?></title>
<style>body{font-family:Arial,sans-serif;margin:32px;color:#111}table{width:100%;border-collapse:collapse}
td,th{padding:8px;border-bottom:1px solid #ddd;text-align:left}.r{text-align:right}
.btn{padding:12px 22px;font-size:16px;cursor:pointer}@media print{.btn{display:none}}</style></head><body>
<h1><?= zeo_e(defined('STORE_NAME') ? STORE_NAME : 'Store') ?></h1>
<h2>Updated invoice — order #<?= (int)$ordersId ?></h2>
<p><?= zeo_e($o['customers_name']) ?><?= !empty($o['customers_company']) ? ' (' . zeo_e($o['customers_company']) . ')' : '' ?><br>
<?= zeo_e($o['customers_email_address']) ?> <?= zeo_e($o['customers_telephone']) ?><br>
Date purchased: <?= zeo_e($o['date_purchased']) ?>
<?php if (!empty($o['payment_method'])): ?><br>Payment: <?= zeo_e($o['payment_method']) ?><?php endif; ?>
<?php if (!empty($o['shipping_method'])): ?><br>Shipping: <?= zeo_e($o['shipping_method']) ?><?php endif; ?></p>
<table><tr><th>Qty</th><th>Item</th><th>Model</th><th class="r">Price</th><th class="r">Total</th></tr>
<?php foreach ($data['lines'] as $line): ?>
<tr><td><?= zeo_e(rtrim(rtrim(number_format((float)$line['products_quantity'], 2), '0'), '.')) ?></td>
<td><?= zeo_e($line['products_name']) ?>
<?php foreach ($line['attributes'] as $a): ?><br><small><?= zeo_e($a['products_options']) ?>: <?= zeo_e($a['products_options_values']) ?></small><?php endforeach; ?></td>
<td><?= zeo_e($line['products_model']) ?></td>
<td class="r">$<?= number_format((float)$line['final_price'], 2) ?></td>
<td class="r">$<?= number_format((float)$line['final_price'] * (float)$line['products_quantity'], 2) ?></td></tr>
<?php endforeach; ?>
<?php foreach ($data['totals'] as $t): ?>
<tr><td colspan="4" class="r"><strong><?= zeo_e($t['title']) ?></strong></td>
<td class="r"><?= (float)$t['value'] < 0 ? '-' : '' ?>$<?= number_format(abs((float)$t['value']), 2) ?></td></tr>
<?php endforeach; ?>
</table>
<?php if (isset($o['balance_due']) && (float)$o['balance_due'] > 0): ?>
<p><strong>Balance due: $<?= number_format((float)$o['balance_due'], 2) ?></strong></p><?php endif; ?>
<p><button class="btn" onclick="window.print()">Print invoice</button></p>
</body></html>
    <?php
    exit;
}

$enabled = ZenxEditOrdersManager::setting('ZENX_EDIT_ORDERS_ENABLED', 'true') === 'true';
$data = $ordersId > 0 ? ZenxEditOrdersManager::getOrder($ordersId) : null;
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zeo{max-width:1180px;margin:0 auto;padding:12px;font-size:16px}
.zeo h1{font-size:26px;margin:8px 0}.zeo .tabs{display:flex;gap:8px;flex-wrap:wrap;margin:10px 0}
.zeo .tab{padding:12px 20px;border:2px solid #2563eb;border-radius:10px;text-decoration:none;font-weight:700}
.zeo .tab.on{background:#2563eb;color:#fff}
.zeo input,.zeo select,.zeo textarea{padding:11px;border:1px solid #999;border-radius:8px;font-size:16px;box-sizing:border-box}
.zeo .big{padding:14px 24px;font-size:18px;font-weight:800;border:0;border-radius:10px;cursor:pointer}
.zeo .green{background:#15803d;color:#fff}.zeo .blue{background:#2563eb;color:#fff}
.zeo .gray{background:#e5e7eb}.zeo .red{background:#dc2626;color:#fff}
.zeo .card{border:1px solid #ccc;border-radius:12px;padding:14px;margin:12px 0;background:#fff;color:#111}
.zeo .orderrow{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:14px;border:1px solid #ccc;border-radius:12px;margin:8px 0;text-decoration:none;color:#111;background:#fff}
.zeo .line{display:grid;grid-template-columns:1fr auto;gap:10px;border:1px solid #ddd;border-radius:12px;padding:12px;margin:10px 0}
.zeo .qty{display:flex;align-items:center;gap:8px}.zeo .qty button{width:52px;height:52px;font-size:26px;font-weight:800;border-radius:10px;border:1px solid #999;cursor:pointer}
.zeo .qty input{width:84px;text-align:center;font-size:18px;font-weight:700}
.zeo .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px}
.zeo label{display:block;font-weight:700;margin:6px 0 4px}
.zeo .totals{font-size:18px}.zeo .totals div{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #eee}
.zeo .grand{font-size:24px;font-weight:900}
.zeo .banner{padding:14px;border-radius:12px;font-weight:800;margin:10px 0}
.zeo .due{background:#fef3c7}.zeo .back{background:#dcfce7}.zeo .same{background:#e5e7eb}
.zeo .results button{display:block;width:100%;text-align:left;padding:13px;margin:6px 0;border:1px solid #999;border-radius:10px;background:#f8fafc;cursor:pointer;font-size:16px}
.zeo .attr{color:#444;font-size:14px}.zeo .small{font-size:13px;color:#555}
.zeo .zeo-help{font-size:14px;color:#555;margin:4px 0 10px;line-height:1.45}
.zeo .zeo-badge{display:inline-block;padding:3px 10px;border-radius:999px;background:#e0e7ff;color:#1e3a8a;font-size:13px;font-weight:700;vertical-align:middle;margin-left:6px}
.zeo .zeo-badge.warn{background:#fef3c7;color:#92400e}
.zeo .zeo-sticky{position:sticky;bottom:0;z-index:20;display:flex;gap:12px;align-items:center;flex-wrap:wrap;background:#fff;border:1px solid #ccc;border-radius:12px;padding:12px;margin:12px 0;box-shadow:0 -4px 16px rgba(0,0,0,.12)}
.zeo .zeo-sticky .big{flex:1;min-width:220px}
.zeo .zeo-dirty{font-weight:800;color:#b45309}
[data-bs-theme="dark"] .zeo,body.dark .zeo{color:#e5e7eb}
[data-bs-theme="dark"] .zeo .card,body.dark .zeo .card,[data-bs-theme="dark"] .zeo .orderrow,body.dark .zeo .orderrow,[data-bs-theme="dark"] .zeo .zeo-sticky,body.dark .zeo .zeo-sticky{background:#1f2937;color:#f3f4f6;border-color:#4b5563}
[data-bs-theme="dark"] .zeo .line,body.dark .zeo .line{border-color:#4b5563}
[data-bs-theme="dark"] .zeo input,body.dark .zeo input,[data-bs-theme="dark"] .zeo select,body.dark .zeo select,[data-bs-theme="dark"] .zeo textarea,body.dark .zeo textarea{background:#111827;color:#f9fafb;border-color:#6b7280}
[data-bs-theme="dark"] .zeo .small,body.dark .zeo .small,[data-bs-theme="dark"] .zeo .zeo-help,body.dark .zeo .zeo-help,[data-bs-theme="dark"] .zeo .attr,body.dark .zeo .attr{color:#cbd5e1}
[data-bs-theme="dark"] .zeo .gray,body.dark .zeo .gray{background:#374151;color:#f9fafb}
[data-bs-theme="dark"] .zeo .results button,body.dark .zeo .results button{background:#111827;color:#f9fafb;border-color:#6b7280}
[data-bs-theme="dark"] .zeo .qty button,body.dark .zeo .qty button{background:#374151;color:#f9fafb;border-color:#6b7280}
[data-bs-theme="dark"] .zeo .due,body.dark .zeo .due{background:#78350f;color:#fef3c7}
[data-bs-theme="dark"] .zeo .back,body.dark .zeo .back{background:#14532d;color:#dcfce7}
[data-bs-theme="dark"] .zeo .same,body.dark .zeo .same{background:#374151;color:#f3f4f6}
[data-bs-theme="dark"] .zeo .zeo-badge,body.dark .zeo .zeo-badge{background:#1e3a8a;color:#dbeafe}
[data-bs-theme="dark"] .zeo .zeo-badge.warn,body.dark .zeo .zeo-badge.warn{background:#78350f;color:#fef3c7}
[data-bs-theme="dark"] .zeo .zeo-dirty,body.dark .zeo .zeo-dirty{color:#fbbf24}
[data-bs-theme="dark"] .zeo .totals div,body.dark .zeo .totals div{border-bottom-color:#374151}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="zeo">
<h1>zenX Edit Orders</h1>
<p class="zeo-help">Fix an order after it was placed: change quantities or prices, add or remove items, then save. The banner shows whether the customer owes more or is owed money back. Nothing changes until you tap Save.</p>
<div class="tabs">
  <a class="tab <?= $action !== 'settings' ? 'on' : '' ?>" href="<?= zeo_url(zen_href_link(FILENAME_ZENX_EDIT_ORDERS)) ?>">Orders</a>
  <a class="tab <?= $action === 'settings' ? 'on' : '' ?>" href="<?= zeo_url(zen_href_link(FILENAME_ZENX_EDIT_ORDERS, 'action=settings')) ?>">Settings</a>
  <?php if ($data): ?><a class="tab" target="_blank" href="<?= zeo_url(zen_href_link(FILENAME_ZENX_EDIT_ORDERS, 'action=invoice&oID=' . $ordersId)) ?>">Print invoice</a><?php endif; ?>
</div>
<?php if (!$enabled): ?><div class="banner due">zenX Edit Orders is turned off in Settings.</div><?php endif; ?>

<?php if ($action === 'settings'): ?>
  <form method="post" id="zeo-settings-form" action="<?= zeo_url(zen_href_link(FILENAME_ZENX_EDIT_ORDERS, 'action=settings')) ?>">
    <input type="hidden" name="securityToken" value="<?= zeo_e($_SESSION['securityToken'] ?? '') ?>">
    <?php
    $settingRows = [
        'ZENX_EDIT_ORDERS_ENABLED' => 'Edit Orders enabled',
        'ZENX_EDIT_ORDERS_ADJUST_STOCK' => 'Adjust stock by default',
        'ZENX_EDIT_ORDERS_REQUIRE_REASON' => 'Require an edit reason on every save',
        'ZENX_EDIT_ORDERS_EMAIL_ON_SAVE' => 'Pre-tick "email updated invoice" on save',
        'ZENX_EDIT_ORDERS_ALLOW_STORE_CREDIT' => 'Allow issuing store credit',
    ];
    $settingHelp = [
        'ZENX_EDIT_ORDERS_ENABLED' => 'Turn the whole editor off without uninstalling it.',
        'ZENX_EDIT_ORDERS_ADJUST_STOCK' => 'Pre-ticks "Adjust stock" on every edit. You can still untick it per save.',
        'ZENX_EDIT_ORDERS_REQUIRE_REASON' => 'Makes the reason box required, so every change says why in the audit trail.',
        'ZENX_EDIT_ORDERS_EMAIL_ON_SAVE' => 'Pre-ticks sending the customer an updated invoice after each save.',
        'ZENX_EDIT_ORDERS_ALLOW_STORE_CREDIT' => 'Lets money owed back be issued as store credit instead of a refund.',
    ];
    foreach ($settingRows as $key => $label):
        $val = ZenxEditOrdersManager::setting($key, 'false'); ?>
      <div class="card"><label><?= zeo_e($label) ?></label>
        <p class="zeo-help"><?= zeo_e($settingHelp[$key] ?? '') ?></p>
        <select name="<?= zeo_e($key) ?>">
          <option value="true" <?= $val === 'true' ? 'selected' : '' ?>>On</option>
          <option value="false" <?= $val !== 'true' ? 'selected' : '' ?>>Off</option>
        </select></div>
    <?php endforeach; ?>
    <div class="zeo-sticky"><span class="zeo-dirty" id="zeo-settings-dirty" hidden>Unsaved changes</span>
    <button class="big green" type="submit">Save settings</button></div>
  </form>
  <script>
  (function(){var f=document.getElementById('zeo-settings-form'),d=false,go=false;
  f.addEventListener('change',function(){d=true;document.getElementById('zeo-settings-dirty').hidden=false;});
  f.addEventListener('submit',function(){go=true;});
  window.addEventListener('beforeunload',function(e){if(d&&!go){e.preventDefault();e.returnValue='';}});})();
  </script>

<?php elseif (!$data): ?>
  <form method="get" action="<?= zeo_url(zen_href_link(FILENAME_ZENX_EDIT_ORDERS)) ?>">
    <input type="hidden" name="cmd" value="zenx_edit_orders">
    <label>Search order number, customer name, email, phone or company</label>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <input type="search" name="q" value="<?= zeo_e($_GET['q'] ?? '') ?>" style="flex:1;min-width:260px" autofocus placeholder="Start typing, then Search">
      <button class="big blue" type="submit">Search</button>
    </div>
  </form>
  <p class="zeo-help">Tap an order to open it in the editor. Leave the box empty and tap Search to see recent orders.</p>
  <?php $zeoRows = ZenxEditOrdersManager::searchOrders((string)($_GET['q'] ?? '')); ?>
  <p class="zeo-help"><?= count($zeoRows) ?> order(s) shown.</p>
  <?php foreach ($zeoRows as $row): ?>
    <a class="orderrow" href="<?= zeo_url(zen_href_link(FILENAME_ZENX_EDIT_ORDERS, 'oID=' . (int)$row['orders_id'])) ?>">
      <span><strong>#<?= (int)$row['orders_id'] ?></strong> — <?= zeo_e($row['customers_name']) ?>
        <?= !empty($row['customers_company']) ? '(' . zeo_e($row['customers_company']) . ')' : '' ?><br>
        <span class="small"><?= zeo_e($row['customers_email_address']) ?> <?= zeo_e($row['customers_telephone']) ?>
        · <?= zeo_e($row['date_purchased']) ?> · <?= (int)$row['line_count'] ?> line(s)</span></span>
      <span><strong>$<?= number_format((float)$row['order_total'], 2) ?></strong><br>
        <?php if (!empty($row['status_name'])): ?><span class="zeo-badge"><?= zeo_e($row['status_name']) ?></span><?php endif; ?></span>
    </a>
  <?php endforeach; ?>

<?php else:
    $o = $data['order'];
    // Build editor state for JS.
    $stateLines = [];
    foreach ($data['lines'] as $line) {
        $attrs = [];
        foreach ($line['attributes'] as $a) {
            $attrs[] = ['options_id' => (int)$a['products_options_id'], 'values_id' => (int)$a['products_options_values_id'],
                'options_name' => $a['products_options'], 'values_name' => $a['products_options_values'],
                'price' => (float)$a['options_values_price'], 'prefix' => $a['price_prefix']];
        }
        $stateLines[] = [
            'orders_products_id' => (int)$line['orders_products_id'],
            'products_id' => (int)$line['products_id'], 'name' => $line['products_name'],
            'model' => $line['products_model'], 'qty' => (float)$line['products_quantity'],
            'final_price' => (float)$line['final_price'], 'products_price' => (float)$line['products_price'],
            'tax_rate' => (float)$line['products_tax'], 'onetime_charges' => (float)$line['onetime_charges'],
            'virtual' => (int)$line['products_virtual'], 'weight' => (float)$line['products_weight'],
            'variant_stock' => $line['variant_stock'], 'attributes' => $attrs,
        ];
    }
    $discount = 0.0; $shipping = 0.0; $extras = [];
    foreach ($data['totals'] as $t) {
        if ($t['class'] === 'ot_discount') $discount = abs((float)$t['value']);
        elseif ($t['class'] === 'ot_shipping') $shipping = (float)$t['value'];
        elseif (!in_array($t['class'], ['ot_subtotal', 'ot_tax', 'ot_total'], true)) {
            $extras[] = ['title' => $t['title'], 'value' => (float)$t['value'], 'class' => $t['class']];
        }
    }
    $state = [
        'orders_id' => $ordersId, 'old_total' => (float)$o['order_total'],
        'lines' => $stateLines, 'discount' => $discount, 'shipping' => $shipping, 'extras' => $extras,
        'order' => array_intersect_key($o, array_flip([
            'customers_name','customers_company','customers_street_address','customers_suburb','customers_city',
            'customers_postcode','customers_state','customers_country','customers_telephone','customers_email_address',
            'delivery_name','delivery_company','delivery_street_address','delivery_suburb','delivery_city',
            'delivery_postcode','delivery_state','delivery_country','billing_name','billing_company',
            'billing_street_address','billing_suburb','billing_city','billing_postcode','billing_state',
            'billing_country','payment_method','shipping_method','orders_status'])),
    ];
?>
  <h2>Order #<?= $ordersId ?> — <?= zeo_e($o['customers_name']) ?>
    <span class="small">(<?= zeo_e($o['date_purchased']) ?>, was $<?= number_format((float)$o['order_total'], 2) ?>)</span>
    <span class="zeo-badge"><?= count($data['lines']) ?> line(s)</span>
    <?php if (isset($o['balance_due']) && (float)$o['balance_due'] > 0): ?><span class="zeo-badge warn">Balance due $<?= number_format((float)$o['balance_due'], 2) ?></span><?php endif; ?></h2>
  <p class="zeo-help">Edit the items and totals below, add a reason, then Save edited order. Refunds and store credit are recorded after saving, in the money box at the bottom.</p>
  <div id="zeo-banner" class="banner same">No changes yet.</div>

  <div class="card">
    <h3>Items</h3>
    <p class="zeo-help">Use the big − / + buttons for quantity. Price and tax % can be typed over. Removing a line asks first.</p>
    <div id="zeo-lines"></div>
    <label>Add product — scan barcode or type model / name</label>
    <input id="zeo-add-q" type="search" style="width:100%" placeholder="Start typing to search products">
    <div id="zeo-add-results" class="results"></div>
    <div id="zeo-add-attrs"></div>
    <h4>Custom / labor line</h4>
    <div class="grid">
      <span><label>Name</label><input id="zeo-custom-name" style="width:100%"></span>
      <span><label>Model (optional)</label><input id="zeo-custom-model" style="width:100%"></span>
      <span><label>Price</label><input id="zeo-custom-price" type="number" step="0.01" style="width:100%"></span>
      <span><label>Tax %</label><input id="zeo-custom-tax" type="number" step="0.01" value="0" style="width:100%"></span>
    </div>
    <p><button type="button" class="big gray" id="zeo-custom-add">+ Add custom line</button></p>
  </div>

  <div class="card totals">
    <h3>Totals</h3>
    <p class="zeo-help">Tax works itself out from the lines — only type a tax override if you need a set amount. Fee rows from the original order stay unless you remove them.</p>
    <div><span>Sub-Total</span><strong id="zeo-subtotal">$0.00</strong></div>
    <div><span>Discount $</span><input id="zeo-discount" type="number" step="0.01" min="0" style="width:140px"></div>
    <div><span>Shipping $</span><input id="zeo-shipping" type="number" step="0.01" style="width:140px"></div>
    <div id="zeo-extras"></div>
    <div><span>Tax <span class="small">(blank = auto from lines)</span></span>
      <span><strong id="zeo-tax">$0.00</strong> <input id="zeo-tax-override" type="number" step="0.01" placeholder="override" style="width:130px"></span></div>
    <div class="grand"><span>Total</span><span id="zeo-total">$0.00</span></div>
  </div>

  <details class="card"><summary><strong>Customer / delivery / billing / payment</strong> (tap to open)</summary>
    <div class="grid" id="zeo-order-fields"></div>
    <label>Order status</label>
    <select id="zeo-status">
      <?php foreach ($data['statuses'] as $s): ?>
        <option value="<?= (int)$s['orders_status_id'] ?>" <?= (int)$s['orders_status_id'] === (int)$o['orders_status'] ? 'selected' : '' ?>><?= zeo_e($s['orders_status_name']) ?></option>
      <?php endforeach; ?>
    </select>
  </details>

  <div class="card">
    <label>Reason for edit <?= ZenxEditOrdersManager::setting('ZENX_EDIT_ORDERS_REQUIRE_REASON', 'false') === 'true' ? '(required)' : '(optional, goes in audit trail)' ?></label>
    <input id="zeo-reason" style="width:100%" placeholder="e.g. customer swapped color, added a bag">
    <p><label><input type="checkbox" id="zeo-stock" <?= ZenxEditOrdersManager::setting('ZENX_EDIT_ORDERS_ADJUST_STOCK', 'true') === 'true' ? 'checked' : '' ?>> Adjust stock for quantity changes / added / removed lines</label></p>
    <p><label><input type="checkbox" id="zeo-email" <?= ZenxEditOrdersManager::setting('ZENX_EDIT_ORDERS_EMAIL_ON_SAVE', 'false') === 'true' ? 'checked' : '' ?>> Email updated invoice to customer after saving</label></p>
    <form method="post" id="zeo-save-form" action="<?= zeo_url(zen_href_link(FILENAME_ZENX_EDIT_ORDERS, 'action=save&oID=' . $ordersId)) ?>">
      <input type="hidden" name="securityToken" value="<?= zeo_e($_SESSION['securityToken'] ?? '') ?>">
      <input type="hidden" name="payload" id="zeo-payload">
      <button class="big green" type="submit" style="width:100%">Save edited order</button>
    </form>
    <form method="post" class="zeo-guard" action="<?= zeo_url(zen_href_link(FILENAME_ZENX_EDIT_ORDERS, 'action=email_invoice&oID=' . $ordersId)) ?>" style="margin-top:10px">
      <input type="hidden" name="securityToken" value="<?= zeo_e($_SESSION['securityToken'] ?? '') ?>">
      <button class="big blue" type="submit">Email updated invoice now</button>
      <a class="big gray" style="text-decoration:none;display:inline-block" target="_blank"
         href="<?= zeo_url(zen_href_link(FILENAME_ZENX_EDIT_ORDERS, 'action=invoice&oID=' . $ordersId)) ?>">Print invoice</a>
    </form>
  </div>

  <div class="card">
    <h3>Refund / store credit / payment received</h3>
    <p class="zeo-help">Use after saving an edit that changed the total. Card refunds still run on the terminal/gateway first — record them here.</p>
    <form method="post" class="zeo-guard" action="<?= zeo_url(zen_href_link(FILENAME_ZENX_EDIT_ORDERS, 'action=money&oID=' . $ordersId)) ?>">
      <input type="hidden" name="securityToken" value="<?= zeo_e($_SESSION['securityToken'] ?? '') ?>">
      <div class="grid">
        <span><label>Amount $</label><input name="amount" type="number" step="0.01" min="0" required style="width:100%"></span>
        <span><label>How</label><select name="method" style="width:100%">
          <option value="refund_card">Refund to card</option>
          <option value="refund_cash">Cash refund</option>
          <option value="refund_check">Refund by check</option>
          <?php if (ZenxEditOrdersManager::setting('ZENX_EDIT_ORDERS_ALLOW_STORE_CREDIT', 'true') === 'true'): ?>
          <option value="store_credit">Issue store credit</option><?php endif; ?>
          <option value="payment_received">Additional payment received</option>
        </select></span>
        <span><label>Reference (last 4 / check #)</label><input name="reference" style="width:100%"></span>
        <span><label>Note</label><input name="note" style="width:100%"></span>
      </div>
      <p><button class="big blue" type="submit">Record money movement</button></p>
    </form>
  </div>

  <div class="zeo-sticky">
    <span><strong>Total <span id="zeo-sticky-total">$0.00</span></strong><br>
    <span class="zeo-dirty" id="zeo-dirty" hidden>Unsaved changes — tap Save</span></span>
    <button class="big green" type="submit" form="zeo-save-form">Save edited order</button>
  </div>

  <?php if ($data['audit']): ?>
  <div class="card"><h3>Edit audit trail</h3>
    <?php foreach ($data['audit'] as $a): ?>
      <p><strong><?= zeo_e($a['date_added']) ?></strong> — <?= zeo_e($a['admin_name']) ?> · <?= zeo_e($a['action']) ?>
      <?php if ((float)$a['amount'] != 0.0): ?>· $<?= number_format(abs((float)$a['amount']), 2) ?><?php endif; ?>
      <?php if (!empty($a['reference'])): ?>· <?= zeo_e($a['reference']) ?><?php endif; ?>
      <?php if (!empty($a['reason'])): ?><br><span class="small"><?= zeo_e($a['reason']) ?></span><?php endif; ?></p>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

<script>
const ZEO = <?= json_encode($state) ?>;
const ZEO_TOKEN = <?= json_encode((string)($_SESSION['securityToken'] ?? '')) ?>;
const ZEO_URL = <?= json_encode(html_entity_decode(zen_href_link(FILENAME_ZENX_EDIT_ORDERS), ENT_QUOTES, 'UTF-8')) ?>;
let lines = ZEO.lines, extras = ZEO.extras;
const $ = id => document.getElementById(id);
const money = v => (v < 0 ? '-$' : '$') + Math.abs(v).toFixed(2);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

function calc() {
  let sub = 0, tax = 0;
  lines.forEach(l => { sub += l.qty * l.final_price + (+l.onetime_charges || 0);
                       tax += l.qty * l.final_price * (+l.tax_rate || 0) / 100; });
  const discount = Math.max(0, parseFloat($('zeo-discount').value) || 0);
  const shipping = parseFloat($('zeo-shipping').value) || 0;
  const override = $('zeo-tax-override').value;
  if (override !== '') tax = parseFloat(override) || 0;
  const extrasTotal = extras.reduce((s, x) => s + (+x.value || 0), 0);
  const total = sub - discount + shipping + tax + extrasTotal;
  $('zeo-subtotal').textContent = money(sub);
  $('zeo-tax').textContent = money(tax);
  $('zeo-total').textContent = money(total);
  var st = $('zeo-sticky-total'); if (st) st.textContent = money(total);
  const diff = Math.round((total - ZEO.old_total) * 100) / 100;
  const banner = $('zeo-banner');
  if (diff > 0) { banner.className = 'banner due';
    banner.textContent = 'New total ' + money(total) + ' — additional ' + money(diff) + ' due from customer.'; }
  else if (diff < 0) { banner.className = 'banner back';
    banner.textContent = 'New total ' + money(total) + ' — ' + money(-diff) + ' owed back: refund or store credit after saving.'; }
  else { banner.className = 'banner same'; banner.textContent = 'Total unchanged at ' + money(total) + '.'; }
  return total;
}

function renderLines() {
  $('zeo-lines').innerHTML = lines.map((l, i) => `
    <div class="line">
      <div>
        <input value="${esc(l.name)}" style="width:100%;font-weight:700" onchange="lines[${i}].name=this.value">
        <div class="small">Model <input value="${esc(l.model)}" style="width:150px;padding:6px" onchange="lines[${i}].model=this.value">
        ${l.variant_stock ? ' · variant stock ' + esc(l.variant_stock.quantity) : ''}</div>
        ${(l.attributes || []).map(a => `<div class="attr">${esc(a.options_name)}: <strong>${esc(a.values_name)}</strong></div>`).join('')}
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
          <label>Price $ <input type="number" step="0.01" value="${(+l.final_price).toFixed(2)}" style="width:120px"
            onchange="lines[${i}].final_price=parseFloat(this.value)||0;calc()"></label>
          <label>Tax % <input type="number" step="0.01" value="${l.tax_rate}" style="width:90px"
            onchange="lines[${i}].tax_rate=parseFloat(this.value)||0;calc()"></label>
          <button type="button" class="big red" style="padding:10px 16px;font-size:15px"
            onclick="if(confirm('Remove this line?')){lines.splice(${i},1);renderLines();calc();}">Remove</button>
        </div>
      </div>
      <div class="qty">
        <button type="button" onclick="lines[${i}].qty=Math.max(0,(+lines[${i}].qty)-1);renderLines();calc();">−</button>
        <input type="number" step="0.01" min="0" value="${l.qty}" onchange="lines[${i}].qty=parseFloat(this.value)||0;calc()">
        <button type="button" onclick="lines[${i}].qty=(+lines[${i}].qty)+1;renderLines();calc();">+</button>
      </div>
      <div style="grid-column:1/-1;text-align:right;font-weight:800">Line total ${money(l.qty * l.final_price)}</div>
    </div>`).join('') || '<p>No lines — add a product below.</p>';
}

function renderExtras() {
  $('zeo-extras').innerHTML = extras.map((x, i) => `
    <div><span>${esc(x.title)}</span>
    <span><input type="number" step="0.01" value="${x.value}" style="width:120px"
      onchange="extras[${i}].value=parseFloat(this.value)||0;calc()">
    <button type="button" class="big gray" style="padding:8px 12px;font-size:14px"
      onclick="extras.splice(${i},1);renderExtras();calc();">✕</button></span></div>`).join('');
}

const ORDER_FIELDS = {
  customers_name:'Customer name', customers_company:'Company', customers_telephone:'Phone',
  customers_email_address:'Email', customers_street_address:'Customer street', customers_city:'Customer city',
  customers_state:'Customer state', customers_postcode:'Customer ZIP', customers_country:'Customer country',
  delivery_name:'Delivery name', delivery_company:'Delivery company', delivery_street_address:'Delivery street',
  delivery_city:'Delivery city', delivery_state:'Delivery state', delivery_postcode:'Delivery ZIP',
  delivery_country:'Delivery country', billing_name:'Billing name', billing_company:'Billing company',
  billing_street_address:'Billing street', billing_city:'Billing city', billing_state:'Billing state',
  billing_postcode:'Billing ZIP', billing_country:'Billing country',
  payment_method:'Payment method', shipping_method:'Shipping method'
};
$('zeo-order-fields').innerHTML = Object.keys(ORDER_FIELDS).map(k =>
  `<span><label>${ORDER_FIELDS[k]}</label><input id="zeo-f-${k}" value="${esc(ZEO.order[k] || '')}" style="width:100%"></span>`).join('');

$('zeo-discount').value = ZEO.discount;
$('zeo-shipping').value = ZEO.shipping;
['zeo-discount','zeo-shipping','zeo-tax-override'].forEach(id => $(id).addEventListener('input', calc));
renderLines(); renderExtras(); calc();

// Add product: autocomplete search, tap to add (attribute picker when needed).
let addTimer = null, pendingProduct = null;
$('zeo-add-q').addEventListener('input', e => {
  clearTimeout(addTimer);
  const q = e.target.value.trim();
  if (q.length < 2) { $('zeo-add-results').innerHTML = ''; return; }
  addTimer = setTimeout(async () => {
    const body = new URLSearchParams({securityToken: ZEO_TOKEN, payload: JSON.stringify({q})});
    const res = await fetch(ZEO_URL + (ZEO_URL.includes('?') ? '&' : '?') + 'action=product_search',
      {method: 'POST', body, credentials: 'same-origin'});
    const data = await res.json();
    window._zeoProducts = data.products || [];
    $('zeo-add-results').innerHTML = window._zeoProducts.map((p, i) =>
      `<button type="button" onclick="zeoPick(${i})"><strong>${esc(p.products_name)}</strong>
       ${esc(p.products_model)} — ${money(+p.products_price)} · stock ${esc(p.products_quantity)}</button>`).join('')
      || '<p class="small">No matching active products.</p>';
  }, 250);
});
function zeoAddLine(p, attrs) {
  let price = +p.products_price;
  attrs.forEach(a => { price += (a.prefix === '-' ? -1 : 1) * (+a.price || 0); });
  lines.push({orders_products_id: 0, products_id: +p.products_id, name: p.products_name,
    model: p.products_model, qty: 1, final_price: Math.round(price * 100) / 100,
    products_price: +p.products_price, tax_rate: +p.tax_rate || 0, onetime_charges: 0,
    virtual: +p.products_virtual || 0, weight: +p.products_weight || 0, attributes: attrs});
  $('zeo-add-q').value = ''; $('zeo-add-results').innerHTML = ''; $('zeo-add-attrs').innerHTML = '';
  renderLines(); calc(); zeoMarkDirty();
}
function zeoPick(i) {
  const p = window._zeoProducts[i];
  if (!p.options || !p.options.length) { zeoAddLine(p, []); return; }
  pendingProduct = p;
  $('zeo-add-attrs').innerHTML = '<div class="card"><strong>' + esc(p.products_name) + '</strong>' +
    p.options.map((o, oi) => `<label>${esc(o.name)}</label><select id="zeo-opt-${oi}" style="width:100%">` +
      o.values.map((v, vi) => `<option value="${vi}">${esc(v.name)}${+v.price ? ' (' + v.prefix + money(+v.price) + ')' : ''}</option>`).join('') +
      '</select>').join('') +
    '<p><button type="button" class="big green" onclick="zeoAddWithAttrs()">Add to order</button></p></div>';
}
function zeoAddWithAttrs() {
  const p = pendingProduct;
  const attrs = p.options.map((o, oi) => {
    const v = o.values[+$('zeo-opt-' + oi).value];
    return {options_id: o.options_id, values_id: v.values_id, options_name: o.name,
            values_name: v.name, price: +v.price, prefix: v.prefix};
  });
  zeoAddLine(p, attrs);
}
$('zeo-custom-add').addEventListener('click', () => {
  const name = $('zeo-custom-name').value.trim();
  if (!name) { alert('Give the custom line a name first.'); return; }
  lines.push({orders_products_id: 0, products_id: 0, name, model: $('zeo-custom-model').value.trim(),
    qty: 1, final_price: parseFloat($('zeo-custom-price').value) || 0,
    products_price: parseFloat($('zeo-custom-price').value) || 0,
    tax_rate: parseFloat($('zeo-custom-tax').value) || 0, onetime_charges: 0,
    virtual: 1, weight: 0, attributes: []});
  $('zeo-custom-name').value = ''; $('zeo-custom-model').value = ''; $('zeo-custom-price').value = '';
  renderLines(); calc();
});

let zeoDirty = false, zeoSubmitting = false;
function zeoMarkDirty() { zeoDirty = true; var d = $('zeo-dirty'); if (d) d.hidden = false; }
document.querySelector('.zeo').addEventListener('input', e => { if (e.target.id !== 'zeo-add-q') zeoMarkDirty(); });
document.querySelector('.zeo').addEventListener('change', zeoMarkDirty);
document.querySelector('.zeo').addEventListener('click', e => {
  if (e.target.closest('#zeo-lines button, #zeo-custom-add, #zeo-extras button')) zeoMarkDirty();
});
window.addEventListener('beforeunload', e => {
  if (zeoDirty && !zeoSubmitting) { e.preventDefault(); e.returnValue = ''; }
});
document.querySelectorAll('.zeo-guard').forEach(f => f.addEventListener('submit', e => {
  if (zeoDirty && !confirm('You have unsaved edits on this order. Save the edited order first, or continue anyway?')) e.preventDefault();
  else zeoSubmitting = true;
}));
$('zeo-save-form').addEventListener('submit', e => {
  zeoSubmitting = true;
  const order = {};
  Object.keys(ORDER_FIELDS).forEach(k => { order[k] = $('zeo-f-' + k).value; });
  order.orders_status = +$('zeo-status').value;
  $('zeo-payload').value = JSON.stringify({
    lines, extras, order,
    discount: parseFloat($('zeo-discount').value) || 0,
    shipping: parseFloat($('zeo-shipping').value) || 0,
    tax_override: $('zeo-tax-override').value === '' ? null : parseFloat($('zeo-tax-override').value),
    reason: $('zeo-reason').value,
    adjust_stock: $('zeo-stock').checked,
    email_invoice: $('zeo-email').checked
  });
});
</script>
<?php endif; ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
