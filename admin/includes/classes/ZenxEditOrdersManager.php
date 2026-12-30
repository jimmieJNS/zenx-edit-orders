<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Edit Orders — manager.
 * All order reads/writes for the tap-first editor. Original code;
 * works directly on the standard Zen Cart order tables so every
 * other module (POS, Returns, Quote, Labels, Zen Books) sees the
 * edited order exactly as if it had been placed that way.
 */
class ZenxEditOrdersManager
{
    public static function e($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }

    public static function auditTable(): string
    {
        return defined('TABLE_ZENX_EDIT_ORDERS_AUDIT') ? TABLE_ZENX_EDIT_ORDERS_AUDIT
            : (defined('DB_PREFIX') ? DB_PREFIX : '') . 'zenx_edit_orders_audit';
    }

    private static function p(): string
    {
        return defined('DB_PREFIX') ? DB_PREFIX : '';
    }

    private static function tableExists(string $table): bool
    {
        global $db;
        $r = $db->Execute("SHOW TABLES LIKE '" . zen_db_input($table) . "'");
        return !$r->EOF;
    }

    private static function columnExists(string $table, string $column): bool
    {
        global $db;
        $r = $db->Execute("SHOW COLUMNS FROM " . $table . " LIKE '" . zen_db_input($column) . "'");
        return !$r->EOF;
    }

    public static function setting(string $key, string $default = ''): string
    {
        return defined($key) ? (string)constant($key) : $default;
    }

    /** Editable wording; blank setting = general default. */
    public static function wording(string $key, string $default, array $vars = []): string
    {
        $v = trim(self::setting($key, ''));
        if ($v === '') $v = $default;
        return $vars ? strtr($v, $vars) : $v;
    }

    // ---------- reads ----------

    public static function searchOrders(string $q, int $limit = 30): array
    {
        global $db;
        $q = trim($q);
        $where = '1=1';
        if ($q !== '') {
            $like = "'%" . zen_db_input($q) . "%'";
            $where = "(o.orders_id = " . (int)$q
                . " OR o.customers_name LIKE $like OR o.customers_email_address LIKE $like"
                . " OR o.customers_telephone LIKE $like OR o.customers_company LIKE $like)";
        }
        $rows = [];
        $r = $db->Execute("SELECT o.orders_id, o.customers_id, o.customers_name, o.customers_company,
                o.customers_email_address, o.customers_telephone, o.date_purchased, o.order_total,
                o.orders_status, o.payment_method,
                (SELECT orders_status_name FROM " . self::p() . "orders_status s
                  WHERE s.orders_status_id = o.orders_status AND s.language_id = 1 LIMIT 1) AS status_name,
                (SELECT COUNT(*) FROM " . self::p() . "orders_products op WHERE op.orders_id = o.orders_id) AS line_count
            FROM " . self::p() . "orders o WHERE $where
            ORDER BY o.orders_id DESC LIMIT " . max(1, min(100, $limit)));
        while (!$r->EOF) {
            $rows[] = $r->fields;
            $r->MoveNext();
        }
        return $rows;
    }

    public static function getOrder(int $ordersId): ?array
    {
        global $db;
        $r = $db->Execute("SELECT * FROM " . self::p() . "orders WHERE orders_id = " . $ordersId);
        if ($r->EOF) return null;
        $order = $r->fields;

        $lines = [];
        $r = $db->Execute("SELECT * FROM " . self::p() . "orders_products WHERE orders_id = " . $ordersId
            . " ORDER BY orders_products_id");
        while (!$r->EOF) {
            $line = $r->fields;
            $line['attributes'] = [];
            $a = $db->Execute("SELECT * FROM " . self::p() . "orders_products_attributes"
                . " WHERE orders_id = " . $ordersId . " AND orders_products_id = " . (int)$line['orders_products_id']
                . " ORDER BY orders_products_attributes_id");
            while (!$a->EOF) {
                $line['attributes'][] = $a->fields;
                $a->MoveNext();
            }
            // POSM variant stock for the chosen attribute, when tracked.
            $line['variant_stock'] = self::variantStock((int)$line['products_id'], $line['attributes']);
            $lines[] = $line;
            $r->MoveNext();
        }

        $totals = [];
        $r = $db->Execute("SELECT * FROM " . self::p() . "orders_total WHERE orders_id = " . $ordersId
            . " ORDER BY sort_order, orders_total_id");
        while (!$r->EOF) {
            $totals[] = $r->fields;
            $r->MoveNext();
        }

        $history = [];
        $r = $db->Execute("SELECT * FROM " . self::p() . "orders_status_history WHERE orders_id = " . $ordersId
            . " ORDER BY orders_status_history_id DESC LIMIT " . max(1, min(200, (int)self::setting('ZENX_EDIT_ORDERS_HISTORY_LIMIT', '20'))));
        while (!$r->EOF) {
            $history[] = $r->fields;
            $r->MoveNext();
        }

        $audit = [];
        if (self::tableExists(self::auditTable())) {
            $r = $db->Execute("SELECT audit_id, admin_name, action, reason, old_total, new_total, amount, method, reference, date_added"
                . " FROM " . self::auditTable() . " WHERE orders_id = " . $ordersId
                . " ORDER BY audit_id DESC LIMIT " . max(1, min(200, (int)self::setting('ZENX_EDIT_ORDERS_HISTORY_LIMIT', '20'))));
            while (!$r->EOF) {
                $audit[] = $r->fields;
                $r->MoveNext();
            }
        }

        $statuses = [];
        $r = $db->Execute("SELECT orders_status_id, orders_status_name FROM " . self::p()
            . "orders_status WHERE language_id = 1 ORDER BY sort_order, orders_status_id");
        while (!$r->EOF) {
            $statuses[] = $r->fields;
            $r->MoveNext();
        }

        return ['order' => $order, 'lines' => $lines, 'totals' => $totals,
                'history' => $history, 'audit' => $audit, 'statuses' => $statuses];
    }

    /** POSM per-variant stock for a line's chosen attributes, or null. */
    public static function variantStock(int $productsId, array $attributes): ?array
    {
        global $db;
        if ($productsId <= 0 || count($attributes) !== 1) return null;
        $stockTable = self::p() . 'products_options_stock';
        $attrTable = self::p() . 'products_options_stock_attributes';
        if (!self::tableExists($stockTable) || !self::tableExists($attrTable)) return null;
        $valueId = (int)($attributes[0]['products_options_values_id'] ?? 0);
        if ($valueId <= 0) return null;
        $r = $db->Execute("SELECT s.pos_id, s.products_quantity, s.pos_model"
            . " FROM $stockTable s JOIN $attrTable sa"
            . " ON sa.pos_id = s.pos_id"
            . " WHERE s.products_id = $productsId AND sa.options_values_id = $valueId LIMIT 1");
        if ($r->EOF) return null;
        return ['stock_id' => (int)$r->fields['pos_id'],
                'quantity' => (float)$r->fields['products_quantity'],
                'model' => (string)($r->fields['pos_model'] ?? '')];
    }

    public static function productSearch(string $q, int $limit = 20): array
    {
        global $db;
        $q = trim($q);
        if ($q === '') return [];
        $like = "'%" . zen_db_input($q) . "%'";
        $barcode = self::columnExists(self::p() . 'products', 'products_barcode')
            ? " OR p.products_barcode = '" . zen_db_input($q) . "'" : '';
        $rows = [];
        $r = $db->Execute("SELECT p.products_id, p.products_model, p.products_price, p.products_quantity,
                p.products_virtual, p.products_tax_class_id, p.products_weight, p.product_is_free,
                pd.products_name
            FROM " . self::p() . "products p
            JOIN " . self::p() . "products_description pd ON pd.products_id = p.products_id AND pd.language_id = 1
            WHERE p.products_status = 1 AND (pd.products_name LIKE $like OR p.products_model LIKE $like$barcode)
            ORDER BY (p.products_model = '" . zen_db_input($q) . "') DESC, pd.products_name
            LIMIT " . max(1, min(50, $limit)));
        while (!$r->EOF) {
            $row = $r->fields;
            $row['tax_rate'] = self::taxRate((int)$row['products_tax_class_id']);
            $row['options'] = self::productOptions((int)$row['products_id']);
            $rows[] = $row;
            $r->MoveNext();
        }
        return $rows;
    }

    public static function taxRate(int $taxClassId): float
    {
        global $db;
        if ($taxClassId <= 0) return 0.0;
        $r = $db->Execute("SELECT SUM(tax_rate) AS rate FROM " . self::p() . "tax_rates"
            . " WHERE tax_class_id = " . $taxClassId);
        return $r->EOF ? 0.0 : (float)($r->fields['rate'] ?? 0);
    }

    public static function productOptions(int $productsId): array
    {
        global $db;
        $options = [];
        $r = $db->Execute("SELECT pa.options_id, po.products_options_name, pa.options_values_id,
                pov.products_options_values_name, pa.options_values_price, pa.price_prefix,
                pa.products_attributes_id
            FROM " . self::p() . "products_attributes pa
            JOIN " . self::p() . "products_options po ON po.products_options_id = pa.options_id AND po.language_id = 1
            JOIN " . self::p() . "products_options_values pov ON pov.products_options_values_id = pa.options_values_id AND pov.language_id = 1
            WHERE pa.products_id = " . $productsId . "
            ORDER BY po.products_options_sort_order, pa.products_options_sort_order, pov.products_options_values_sort_order");
        while (!$r->EOF) {
            $oid = (int)$r->fields['options_id'];
            if (!isset($options[$oid])) {
                $options[$oid] = ['options_id' => $oid, 'name' => $r->fields['products_options_name'], 'values' => []];
            }
            $options[$oid]['values'][] = [
                'values_id' => (int)$r->fields['options_values_id'],
                'name' => $r->fields['products_options_values_name'],
                'price' => (float)$r->fields['options_values_price'],
                'prefix' => (string)$r->fields['price_prefix'],
            ];
            $r->MoveNext();
        }
        return array_values($options);
    }

    // ---------- totals ----------

    /**
     * Recalculate totals from edited lines.
     * $lines: each qty, final_price, tax_rate, onetime_charges
     * $opts: discount (positive), shipping, tax_override (null = auto),
     *        extras: [{title, value, class}] preserved fee rows.
     */
    public static function calculate(array $lines, array $opts): array
    {
        $subtotal = 0.0;
        $tax = 0.0;
        foreach ($lines as $line) {
            $qty = (float)($line['qty'] ?? 0);
            $price = (float)($line['final_price'] ?? 0);
            $subtotal += $qty * $price + (float)($line['onetime_charges'] ?? 0);
            $tax += $qty * $price * (float)($line['tax_rate'] ?? 0) / 100;
        }
        $discount = max(0.0, (float)($opts['discount'] ?? 0));
        $shipping = (float)($opts['shipping'] ?? 0);
        if (isset($opts['tax_override']) && $opts['tax_override'] !== null && $opts['tax_override'] !== '') {
            $tax = (float)$opts['tax_override'];
        }
        $extrasTotal = 0.0;
        foreach (($opts['extras'] ?? []) as $extra) {
            $extrasTotal += (float)($extra['value'] ?? 0);
        }
        $total = $subtotal - $discount + $shipping + $tax + $extrasTotal;
        return [
            'subtotal' => round($subtotal, 2),
            'discount' => round($discount, 2),
            'shipping' => round($shipping, 2),
            'tax' => round($tax, 2),
            'extras' => round($extrasTotal, 2),
            'total' => round($total, 2),
        ];
    }

    // ---------- save ----------

    /**
     * Save an edited order. Returns [bool ok, string message, array calc].
     * Payload shape mirrors the editor JS state.
     */
    public static function saveOrder(int $ordersId, array $payload, int $adminId, string $adminName): array
    {
        global $db;
        $before = self::getOrder($ordersId);
        if (!$before) return [false, 'Order not found', []];
        $order = $before['order'];
        $oldTotal = (float)$order['order_total'];

        $lines = is_array($payload['lines'] ?? null) ? $payload['lines'] : [];
        $lines = array_values(array_filter($lines, static function ($l) {
            return is_array($l) && (float)($l['qty'] ?? 0) > 0
                && trim((string)($l['name'] ?? '')) !== '';
        }));
        if (!$lines) return [false, 'An order needs at least one line — add an item or cancel the order instead.', []];

        $reason = trim((string)($payload['reason'] ?? ''));
        if (self::setting('ZENX_EDIT_ORDERS_REQUIRE_REASON', 'false') === 'true' && $reason === '') {
            return [false, 'A reason is required for this edit (Settings > Require Edit Reason).', []];
        }
        $adjustStock = !empty($payload['adjust_stock']);
        $calc = self::calculate($lines, [
            'discount' => $payload['discount'] ?? 0,
            'shipping' => $payload['shipping'] ?? 0,
            'tax_override' => $payload['tax_override'] ?? null,
            'extras' => $payload['extras'] ?? [],
        ]);

        // --- order header fields (whitelist) ---
        $fields = [
            'customers_name', 'customers_company', 'customers_street_address', 'customers_suburb',
            'customers_city', 'customers_postcode', 'customers_state', 'customers_country',
            'customers_telephone', 'customers_email_address',
            'delivery_name', 'delivery_company', 'delivery_street_address', 'delivery_suburb',
            'delivery_city', 'delivery_postcode', 'delivery_state', 'delivery_country',
            'billing_name', 'billing_company', 'billing_street_address', 'billing_suburb',
            'billing_city', 'billing_postcode', 'billing_state', 'billing_country',
            'payment_method', 'shipping_method',
        ];
        $set = [];
        foreach ($fields as $f) {
            if (isset($payload['order'][$f])) {
                $set[] = "$f = '" . zen_db_input(substr(trim((string)$payload['order'][$f]), 0, 255)) . "'";
            }
        }
        $newStatus = isset($payload['order']['orders_status']) ? (int)$payload['order']['orders_status'] : (int)$order['orders_status'];
        $diff = round($calc['total'] - $oldTotal, 2);
        $oldBalance = isset($order['balance_due']) ? (float)$order['balance_due'] : 0.0;
        $newBalance = max(0.0, round($oldBalance + $diff, 2));
        $set[] = "orders_status = $newStatus";
        $set[] = "order_total = " . $calc['total'];
        $set[] = "order_tax = " . $calc['tax'];
        if (self::columnExists(self::p() . 'orders', 'balance_due')) {
            $set[] = "balance_due = $newBalance";
        }
        $set[] = "last_modified = NOW()";
        $db->Execute("UPDATE " . self::p() . "orders SET " . implode(', ', $set) . " WHERE orders_id = $ordersId");

        // --- lines: stock deltas first (against before-state) ---
        $oldByOp = [];
        foreach ($before['lines'] as $old) $oldByOp[(int)$old['orders_products_id']] = $old;
        $keptOp = [];
        foreach ($lines as $line) {
            $opId = (int)($line['orders_products_id'] ?? 0);
            if ($opId > 0 && isset($oldByOp[$opId])) {
                $keptOp[$opId] = true;
                if ($adjustStock) {
                    self::adjustStock($oldByOp[$opId], (float)$line['qty'] - (float)$oldByOp[$opId]['products_quantity']);
                }
            } elseif ($adjustStock) {
                self::adjustStock($line, (float)$line['qty']);
            }
        }
        foreach ($oldByOp as $opId => $old) {
            if (!isset($keptOp[$opId]) && $adjustStock) {
                self::adjustStock($old, -(float)$old['products_quantity']);
            }
        }

        // --- lines: write ---
        foreach ($oldByOp as $opId => $old) {
            if (!isset($keptOp[$opId])) {
                $db->Execute("DELETE FROM " . self::p() . "orders_products_attributes WHERE orders_id = $ordersId AND orders_products_id = $opId");
                $db->Execute("DELETE FROM " . self::p() . "orders_products WHERE orders_id = $ordersId AND orders_products_id = $opId");
            }
        }
        foreach ($lines as $line) {
            $opId = (int)($line['orders_products_id'] ?? 0);
            $productsId = (int)($line['products_id'] ?? 0);
            $qty = (float)$line['qty'];
            $price = (float)$line['final_price'];
            $basePrice = isset($line['products_price']) ? (float)$line['products_price'] : $price;
            $taxRate = (float)($line['tax_rate'] ?? 0);
            $name = substr(trim((string)$line['name']), 0, 255);
            $model = substr(trim((string)($line['model'] ?? '')), 0, 64);
            $prid = $productsId > 0 ? (string)$productsId : '0';
            $attrs = is_array($line['attributes'] ?? null) ? $line['attributes'] : [];
            if ($attrs) {
                $parts = [];
                foreach ($attrs as $a) $parts[] = (int)($a['options_id'] ?? 0) . '_' . (int)($a['values_id'] ?? 0);
                sort($parts);
                $prid = $productsId . ':' . md5(implode(',', $parts));
            }
            if ($opId > 0 && isset($oldByOp[$opId])) {
                $db->Execute("UPDATE " . self::p() . "orders_products SET"
                    . " products_id = $productsId, products_model = '" . zen_db_input($model) . "'"
                    . ", products_name = '" . zen_db_input($name) . "'"
                    . ", products_price = $basePrice, final_price = $price, products_tax = $taxRate"
                    . ", products_quantity = $qty, onetime_charges = " . (float)($line['onetime_charges'] ?? 0)
                    . ", products_prid = '" . zen_db_input($prid) . "'"
                    . " WHERE orders_id = $ordersId AND orders_products_id = $opId");
            } else {
                $virtual = !empty($line['virtual']) ? 1 : 0;
                $weight = (float)($line['weight'] ?? 0);
                $db->Execute("INSERT INTO " . self::p() . "orders_products"
                    . " (orders_id, products_id, products_model, products_name, products_price, final_price,"
                    . " products_tax, products_quantity, onetime_charges, products_priced_by_attribute,"
                    . " product_is_free, products_discount_type, products_discount_type_from, products_prid,"
                    . " products_weight, products_virtual, product_is_always_free_shipping,"
                    . " products_quantity_order_min, products_quantity_order_units, products_quantity_order_max,"
                    . " products_quantity_mixed, products_mixed_discount_quantity)"
                    . " VALUES ($ordersId, $productsId, '" . zen_db_input($model) . "', '" . zen_db_input($name) . "'"
                    . ", $basePrice, $price, $taxRate, $qty, " . (float)($line['onetime_charges'] ?? 0)
                    . ", 0, 0, 0, 0, '" . zen_db_input($prid) . "', $weight, $virtual, 0, 1, 1, 0, 1, 0)");
                $opId = (int)$db->Insert_ID();
            }
            // attributes: replace set for this line
            $db->Execute("DELETE FROM " . self::p() . "orders_products_attributes WHERE orders_id = $ordersId AND orders_products_id = $opId");
            foreach ($attrs as $a) {
                $db->Execute("INSERT INTO " . self::p() . "orders_products_attributes"
                    . " (orders_id, orders_products_id, products_options, products_options_values,"
                    . " options_values_price, price_prefix, product_attribute_is_free,"
                    . " products_attributes_weight, products_attributes_weight_prefix, attributes_discounted,"
                    . " attributes_price_base_included, attributes_price_onetime, attributes_price_factor,"
                    . " attributes_price_factor_offset, attributes_price_factor_onetime,"
                    . " attributes_price_factor_onetime_offset, attributes_qty_prices,"
                    . " attributes_qty_prices_onetime, attributes_price_words, attributes_price_words_free,"
                    . " attributes_price_letters, attributes_price_letters_free,"
                    . " products_options_id, products_options_values_id, products_prid)"
                    . " VALUES ($ordersId, $opId, '" . zen_db_input(substr((string)($a['options_name'] ?? ''), 0, 64)) . "'"
                    . ", '" . zen_db_input(substr((string)($a['values_name'] ?? ''), 0, 128)) . "'"
                    . ", " . (float)($a['price'] ?? 0) . ", '" . zen_db_input(substr((string)($a['prefix'] ?? '+'), 0, 1)) . "'"
                    . ", 0, 0, '+', 1, 1, 0, 0, 0, 0, 0, '', '', 0, 0, 0, 0"
                    . ", " . (int)($a['options_id'] ?? 0) . ", " . (int)($a['values_id'] ?? 0)
                    . ", '" . zen_db_input($prid) . "')");
            }
        }

        // --- totals rows: rebuild standard + preserved extras ---
        $shippingTitle = 'Shipping:';
        foreach ($before['totals'] as $t) {
            if ($t['class'] === 'ot_shipping' && trim((string)$t['title']) !== '') $shippingTitle = (string)$t['title'];
        }
        $db->Execute("DELETE FROM " . self::p() . "orders_total WHERE orders_id = $ordersId");
        $rows = [
            ['Sub-Total:', $calc['subtotal'], 'ot_subtotal', 100],
        ];
        if ($calc['discount'] > 0) $rows[] = ['Discount:', -$calc['discount'], 'ot_discount', 200];
        if ($calc['shipping'] != 0.0) $rows[] = [$shippingTitle, $calc['shipping'], 'ot_shipping', 300];
        $sort = 400;
        foreach (($payload['extras'] ?? []) as $extra) {
            $title = trim((string)($extra['title'] ?? ''));
            if ($title === '') continue;
            $class = preg_replace('/[^a-z0-9_]/i', '', (string)($extra['class'] ?? 'ot_custom')) ?: 'ot_custom';
            $rows[] = [substr($title, 0, 255), (float)($extra['value'] ?? 0), $class, $sort];
            $sort += 10;
        }
        if ($calc['tax'] != 0.0) $rows[] = ['Tax:', $calc['tax'], 'ot_tax', 800];
        $rows[] = ['Total:', $calc['total'], 'ot_total', 900];
        foreach ($rows as [$title, $value, $class, $sortOrder]) {
            $text = ($value < 0 ? '-' : '') . '$' . number_format(abs($value), 2);
            $db->Execute("INSERT INTO " . self::p() . "orders_total (orders_id, title, text, value, class, sort_order)"
                . " VALUES ($ordersId, '" . zen_db_input($title) . "', '" . zen_db_input($text) . "', $value,"
                . " '" . zen_db_input($class) . "', $sortOrder)");
        }

        if (self::tableExists(self::p() . 'db_cache')) {
            $db->Execute("TRUNCATE " . self::p() . "db_cache");
        }

        $after = self::getOrder($ordersId);
        $note = 'Order edited with zenX Edit Orders by ' . $adminName
            . '. Total $' . number_format($oldTotal, 2) . ' -> $' . number_format($calc['total'], 2)
            . ($diff > 0 ? ' (additional $' . number_format($diff, 2) . ' due)' : '')
            . ($diff < 0 ? ' ($' . number_format(abs($diff), 2) . ' owed back to customer)' : '')
            . ($adjustStock ? '. Stock adjusted.' : '. Stock not adjusted.')
            . ($reason !== '' ? ' Reason: ' . $reason : '');
        self::history($ordersId, $newStatus, $note, $adminName, false);
        self::audit($ordersId, $adminId, $adminName, 'edit', $reason, $oldTotal, $calc['total'], $diff, '', '',
            $before, $after);

        $msg = 'Order #' . $ordersId . ' saved. Total $' . number_format($calc['total'], 2)
            . ($diff > 0 ? ' — additional $' . number_format($diff, 2) . ' due from customer.' : '')
            . ($diff < 0 ? ' — $' . number_format(abs($diff), 2) . ' owed back: record a refund or issue store credit below.' : '');
        return [true, $msg, $calc + ['diff' => $diff, 'old_total' => $oldTotal]];
    }

    /** Move inventory for a quantity delta (+ = more sold). */
    private static function adjustStock(array $line, float $delta): void
    {
        global $db;
        if ($delta == 0.0) return;
        $productsId = (int)($line['products_id'] ?? 0);
        if ($productsId <= 0 || !empty($line['products_virtual']) || !empty($line['virtual'])) return;
        $attrs = $line['attributes'] ?? [];
        // Normalize attribute shape (before-lines use DB column names).
        $norm = [];
        foreach ($attrs as $a) {
            $norm[] = ['products_options_values_id' => (int)($a['products_options_values_id'] ?? $a['values_id'] ?? 0)];
        }
        $variant = self::variantStock($productsId, $norm);
        if ($variant) {
            $db->Execute("UPDATE " . self::p() . "products_options_stock"
                . " SET products_quantity = products_quantity - $delta WHERE pos_id = " . $variant['stock_id']);
            // Resync parent from variant sum, like POS does.
            $r = $db->Execute("SELECT COALESCE(SUM(products_quantity),0) AS q FROM " . self::p()
                . "products_options_stock WHERE products_id = $productsId");
            $parentQty = $r->EOF ? 0 : (float)$r->fields['q'];
            $db->Execute("UPDATE " . self::p() . "products SET products_quantity = $parentQty,"
                . " products_ordered = products_ordered + $delta WHERE products_id = $productsId");
        } else {
            $db->Execute("UPDATE " . self::p() . "products SET products_quantity = products_quantity - $delta,"
                . " products_ordered = products_ordered + $delta WHERE products_id = $productsId");
        }
    }

    public static function history(int $ordersId, int $status, string $comment, string $adminName, bool $notified): void
    {
        global $db;
        $db->Execute("INSERT INTO " . self::p() . "orders_status_history"
            . " (orders_id, orders_status_id, date_added, customer_notified, comments, updated_by)"
            . " VALUES ($ordersId, $status, NOW(), " . ($notified ? 1 : 0) . ", '"
            . zen_db_input(substr($comment, 0, 2000)) . "', '" . zen_db_input(substr($adminName, 0, 45)) . "')");
    }

    public static function audit(int $ordersId, int $adminId, string $adminName, string $action,
        string $reason, float $oldTotal, float $newTotal, float $amount, string $method,
        string $reference, $before, $after): void
    {
        global $db;
        if (!self::tableExists(self::auditTable())) return;
        $db->Execute("INSERT INTO " . self::auditTable()
            . " (orders_id, admin_id, admin_name, action, reason, old_total, new_total, amount,"
            . " method, reference, before_json, after_json, date_added) VALUES ("
            . "$ordersId, $adminId, '" . zen_db_input(substr($adminName, 0, 128)) . "', '"
            . zen_db_input(substr($action, 0, 32)) . "', '" . zen_db_input(substr($reason, 0, 255)) . "', "
            . "$oldTotal, $newTotal, $amount, '" . zen_db_input(substr($method, 0, 32)) . "', '"
            . zen_db_input(substr($reference, 0, 128)) . "', '"
            . zen_db_input($before === null ? '' : (string)json_encode($before)) . "', '"
            . zen_db_input($after === null ? '' : (string)json_encode($after)) . "', NOW())");
    }

    // ---------- refund / credit / payment ----------

    /**
     * Record money movement after an edit.
     * $method: refund_card|refund_cash|refund_check|store_credit|payment_received
     * Returns [bool ok, string message].
     */
    public static function recordMoney(int $ordersId, float $amount, string $method,
        string $reference, string $note, int $adminId, string $adminName): array
    {
        global $db;
        $data = self::getOrder($ordersId);
        if (!$data) return [false, 'Order not found'];
        $order = $data['order'];
        $amount = round(abs($amount), 2);
        if ($amount <= 0) return [false, 'Enter an amount greater than zero.'];
        $allowed = ['refund_card', 'refund_cash', 'refund_check', 'store_credit', 'payment_received'];
        if (!in_array($method, $allowed, true)) return [false, 'Pick how the money moved.'];

        if ($method === 'store_credit') {
            if (self::setting('ZENX_EDIT_ORDERS_ALLOW_STORE_CREDIT', 'true') !== 'true') {
                return [false, 'Store credit issuing is turned off in settings.'];
            }
            $err = self::issueStoreCredit((int)$order['customers_id'], $ordersId, $amount, $adminName);
            if ($err !== '') return [false, $err];
        }
        if ($method === 'payment_received' && self::columnExists(self::p() . 'orders', 'balance_due')) {
            $db->Execute("UPDATE " . self::p() . "orders SET balance_due = GREATEST(0, balance_due - $amount),"
                . " last_modified = NOW() WHERE orders_id = $ordersId");
        }

        $labels = [
            'refund_card' => 'Refund to card', 'refund_cash' => 'Cash refund',
            'refund_check' => 'Refund by check', 'store_credit' => 'Store credit issued',
            'payment_received' => 'Additional payment received',
        ];
        $comment = $labels[$method] . ' $' . number_format($amount, 2) . ' recorded by ' . $adminName
            . ' (zenX Edit Orders).'
            . ($reference !== '' ? ' Reference: ' . $reference . '.' : '')
            . ($note !== '' ? ' ' . $note : '');
        self::history($ordersId, (int)$order['orders_status'], $comment, $adminName, false);
        self::audit($ordersId, $adminId, $adminName, $method, $note,
            (float)$order['order_total'], (float)$order['order_total'], $amount, $method, $reference, null, null);
        return [true, $labels[$method] . ' $' . number_format($amount, 2) . ' recorded on order #' . $ordersId . '.'];
    }

    private static function issueStoreCredit(int $customersId, int $ordersId, float $amount, string $adminName): string
    {
        global $db;
        if ($customersId <= 0) return 'This order has no customer account to credit.';
        if (class_exists('ZenxStoreCreditManager') && method_exists('ZenxStoreCreditManager', 'addCredit')) {
            ZenxStoreCreditManager::addCredit($customersId, $amount,
                'Order #' . $ordersId . ' edit credit');
            return '';
        }
        $custTable = self::p() . 'zenx_store_credit_customers';
        $txnTable = self::p() . 'zenx_store_credit_transactions';
        if (!self::tableExists($custTable) || !self::tableExists($txnTable)) {
            return 'zenX Store Credit is not installed, so credit cannot be issued here.';
        }
        $dedupe = 'edit-orders-' . $ordersId . '-' . md5($customersId . '|' . $amount . '|' . microtime(true));
        $r = $db->Execute("SELECT amount, pending FROM $custTable WHERE customers_id = $customersId");
        if ($r->EOF) {
            $db->Execute("INSERT INTO $custTable (customers_id, amount, pending, created_on, modified_on)"
                . " VALUES ($customersId, $amount, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP())");
            $balance = $amount;
            $pending = 0.0;
        } else {
            $balance = (float)$r->fields['amount'] + $amount;
            $pending = (float)$r->fields['pending'];
            $db->Execute("UPDATE $custTable SET amount = $balance, modified_on = UNIX_TIMESTAMP()"
                . " WHERE customers_id = $customersId");
        }
        $db->Execute("INSERT INTO $txnTable (customers_id, orders_id, type, amount, balance_after,"
            . " pending_after, message, admin_name, dedupe_key, created_at) VALUES ("
            . "$customersId, $ordersId, 'edit_credit', $amount, $balance, $pending, '"
            . zen_db_input('Order #' . $ordersId . ' edit credit') . "', '"
            . zen_db_input(substr($adminName, 0, 128)) . "', '" . zen_db_input($dedupe) . "', NOW())");
        return '';
    }

    // ---------- invoice email / print ----------

    // -----------------------------------------------------------------
    // Branded documents (invoice PDF/email, sales receipt, refund/void)
    // Light design: store name/address/phone left, logo right, navy
    // #173f63 table header. Everything store-neutral: name, address and
    // phone come from the store's own Zen Cart settings, the logo from
    // the store's template/email header image when one is on disk.
    // -----------------------------------------------------------------

    private static function storePhone(): string
    {
        return defined('STORE_TELEPHONE_CUSTSERVICE') ? trim((string)STORE_TELEPHONE_CUSTSERVICE) : '';
    }

    private static function money($v): string
    {
        return '$' . number_format((float)$v, 2);
    }

    private static function receiptQty($q): string
    {
        return rtrim(rtrim(number_format((float)$q, 2, '.', ''), '0'), '.');
    }

    private static function brandName()
    {
        return defined('STORE_NAME') ? trim((string)STORE_NAME) : 'Store';
    }

    /** Store address lines from STORE_NAME_ADDRESS, name/phone deduped. */
    private static function brandAddressLines()
    {
        if (!defined('STORE_NAME_ADDRESS')) return [];
        $raw = str_replace(['<br>', '<br/>', '<br />', '<BR>', '<BR/>', '<BR />'], "\n", (string)STORE_NAME_ADDRESS);
        $phoneDigits = preg_replace('/\D/', '', self::storePhone());
        $nameNorm = preg_replace('/[^a-z0-9]/', '', strtolower(self::brandName()));
        $lines = [];
        foreach (explode("\n", strip_tags($raw)) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $norm = preg_replace('/[^a-z0-9]/', '', strtolower($line));
            if ($norm === $nameNorm) continue;
            // First address line is usually the store name again (maybe
            // worded slightly differently); drop near-duplicates of it.
            if ($lines === [] && $nameNorm !== '' && similar_text($norm, $nameNorm) / max(1, strlen($nameNorm)) > 0.72
                && !preg_match('/^\d/', $line)) {
                continue;
            }
            if ($phoneDigits !== '' && preg_replace('/\D/', '', $line) === $phoneDigits) continue;
            $lines[] = $line;
        }
        return $lines;
    }

    /**
     * Store logo on disk + its public URL, or null. Prefers a plain
     * template logo (zenX template setting / HEADER_LOGO_IMAGE) over
     * the wide email header banner, which already contains the store
     * name/address as part of the image.
     * Returns ['path'=>filesystem path, 'url'=>public URL] or null.
     */
    private static function brandLogo()
    {
        static $cache = false;
        if ($cache !== false) return $cache;
        $cache = null;
        if (!defined('DIR_FS_CATALOG')) return $cache;
        $candidates = []; // catalog-relative paths, best first
        // Core email logo first, so documents use the exact same
        // logo file as the core email shell.
        if (defined('EMAIL_LOGO_FILENAME') && trim((string)EMAIL_LOGO_FILENAME) !== '') {
            $candidates[] = 'email/' . ltrim(trim((string)EMAIL_LOGO_FILENAME), '/');
        }
        foreach (['ZENX_TPL_LOGO_FILE', 'HEADER_LOGO_IMAGE'] as $const) {
            if (!defined($const)) continue;
            $file = trim((string)constant($const));
            if ($file === '' || strpos($file, '..') !== false) continue;
            if (strpos($file, '/') !== false) {
                $candidates[] = ltrim($file, '/');
            } else {
                foreach ((array)glob(DIR_FS_CATALOG . 'includes/templates/*/images/' . $file) as $hit) {
                    $candidates[] = substr($hit, strlen(DIR_FS_CATALOG));
                }
                $candidates[] = 'images/' . $file;
            }
        }
        $candidates[] = 'email/header-zenx.jpg';
        $candidates[] = 'email/header.jpg';
        $candidates[] = 'email/header.png';
        foreach (array_unique($candidates) as $rel) {
            $path = DIR_FS_CATALOG . $rel;
            if (!is_file($path) || !is_readable($path)) continue;
            $info = @getimagesize($path);
            if ($info === false || empty($info[0])) continue;
            $url = (defined('HTTP_CATALOG_SERVER') ? HTTP_CATALOG_SERVER : '')
                . (defined('DIR_WS_CATALOG') ? DIR_WS_CATALOG : '/')
                . implode('/', array_map('rawurlencode', explode('/', str_replace('\\', '/', $rel))));
            $cache = ['path' => $path, 'url' => $url, 'width' => (int)$info[0], 'height' => (int)$info[1]];
            return $cache;
        }
        return $cache;
    }

    /** Public URL for a product image file ('' when none on file). */
    private static function productImageUrl($imageFile)
    {
        $imageFile = trim((string)$imageFile);
        if ($imageFile === '' || strpos($imageFile, '..') !== false) return '';
        $dir = defined('DIR_WS_IMAGES') ? DIR_WS_IMAGES : 'images/';
        return (defined('HTTP_CATALOG_SERVER') ? HTTP_CATALOG_SERVER : '')
            . (defined('DIR_WS_CATALOG') ? DIR_WS_CATALOG : '/') . $dir
            . implode('/', array_map('rawurlencode', explode('/', str_replace('\\', '/', $imageFile))));
    }

    private static function badgeHtml($balance)
    {
        return $balance <= 0.004
            ? '<span style="display:inline-block;background:#1b6e2a;color:#ffffff;font-weight:bold;padding:5px 14px;border-radius:999px;font-size:13px">PAID IN FULL</span>'
            : '<span style="display:inline-block;background:#b00020;color:#ffffff;font-weight:bold;padding:5px 14px;border-radius:999px;font-size:13px">BALANCE DUE ' . self::money($balance) . '</span>';
    }

    /**
     * Branded document header + title row (HTML email fragment).
     * Left: store name/address/phone. Right: store logo.
     * Then the document title, meta line and optional badge.
     */
    private static function brandHeaderHtml($title, $meta = '', $badge = '', $withHeader = true)
    {
        $logo = self::brandLogo();
        $phone = self::storePhone();
        $left = '<div style="font-size:20px;font-weight:bold;color:#173f63;line-height:1.2">' . self::e(self::brandName()) . '</div>';
        foreach (self::brandAddressLines() as $line) {
            $left .= '<div style="font-size:12px;color:#43586b;line-height:1.35">' . self::e($line) . '</div>';
        }
        if ($phone !== '') {
            $left .= '<div style="font-size:12px;color:#43586b;line-height:1.35">' . self::e($phone) . '</div>';
        }
        $right = $logo !== null
            ? '<img src="' . self::e($logo['url']) . '" alt="' . self::e(self::brandName()) . '" style="max-width:230px;max-height:72px;width:auto;height:auto">'
            : '';
        // Sent mail goes through zen_mail(), whose core email
        // template already renders the store header once; email
        // callers pass $withHeader=false. Printable page keeps it.
        $headerHtml = $withHeader
            ? '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;border-bottom:3px solid #173f63;margin:0 0 14px"><tr>'
            . '<td style="vertical-align:top;padding:0 12px 10px 0">' . $left . '</td>'
            . '<td style="vertical-align:top;text-align:right;padding:0 0 10px">' . $right . '</td>'
            . '</tr></table>'
            : '';
        return $headerHtml
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;margin:0 0 12px"><tr>'
            . '<td style="vertical-align:middle"><span style="font-size:24px;font-weight:bold;color:#173f63">' . self::e($title) . '</span>'
            . ($meta !== '' ? '<div style="color:#43586b;font-size:13px;margin-top:2px">' . self::e($meta) . '</div>' : '')
            . '</td>'
            . ($badge !== '' ? '<td style="vertical-align:middle;text-align:right;padding-left:12px">' . $badge . '</td>' : '')
            . '</tr></table>';
    }

    private static function brandFooterHtml($question = 'Questions about this document?')
    {
        $phone = self::storePhone();
        $addr = self::brandAddressLines();
        return '<p style="margin:14px 0 4px">' . self::e($question)
            . ($phone !== '' ? ' Call us at <strong>' . self::e($phone) . '</strong>' : '')
            . (defined('STORE_OWNER_EMAIL_ADDRESS') ? ($phone !== '' ? ' or reply to this email' : ' Reply to this email') : '') . '.</p>'
            . '<p style="margin:0;color:#43586b;font-size:13px"><strong style="color:#173f63">' . self::e(self::brandName()) . '</strong>'
            . ($addr ? '<br>' . self::e(implode(', ', $addr)) : '')
            . ($phone !== '' ? '<br>' . self::e($phone) : '') . '</p>';
    }

    /**
     * Branded items table: image / qty / item / model / price / total.
     * Rows are orders_products rows with optional _attrs (strings) and
     * _product_image (products.products_image).
     */
    private static function itemsTableHtml(array $items)
    {
        $th = 'padding:9px 8px;color:#ffffff;font-size:12px;letter-spacing:.04em;text-transform:uppercase';
        $html = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;margin:0 0 14px">'
            . '<thead><tr style="background:#173f63">'
            . '<th style="' . $th . ';text-align:left;border-radius:6px 0 0 0">Image</th>'
            . '<th style="' . $th . ';text-align:center">Qty</th>'
            . '<th style="' . $th . ';text-align:left">Item</th>'
            . '<th style="' . $th . ';text-align:left">Model</th>'
            . '<th style="' . $th . ';text-align:right">Price</th>'
            . '<th style="' . $th . ';text-align:right;border-radius:0 6px 0 0">Total</th>'
            . '</tr></thead><tbody>';
        $i = 0;
        foreach ($items as $it) {
            $qty = (float)$it['products_quantity'];
            $line = round((float)$it['final_price'] * $qty + (float)($it['onetime_charges'] ?? 0), 2);
            $imgUrl = self::productImageUrl($it['_product_image'] ?? '');
            $img = $imgUrl !== ''
                ? '<img src="' . self::e($imgUrl) . '" alt="" width="54" height="54" style="width:54px;height:54px;object-fit:contain;border:1px solid #d7e1ec;border-radius:6px;background:#ffffff">'
                : '<div style="width:54px;height:54px;border:1px solid #d7e1ec;border-radius:6px;background:#eef3f8;color:#8aa5bd;text-align:center;line-height:54px;font-size:18px">&mdash;</div>';
            $attrs = $it['_attrs'] ?? [];
            $td = 'padding:8px;border-bottom:1px solid #e3ebf3;vertical-align:top' . ($i % 2 ? ';background:#f4f8fc' : '');
            $html .= '<tr>'
                . '<td style="' . $td . ';width:62px">' . $img . '</td>'
                . '<td style="' . $td . ';text-align:center">' . self::receiptQty($qty) . '</td>'
                . '<td style="' . $td . '"><strong>' . self::e($it['products_name']) . '</strong>'
                . ($attrs ? '<br><span style="color:#5a6b7a;font-size:12px">' . self::e(implode('; ', $attrs)) . '</span>' : '')
                . '</td>'
                . '<td style="' . $td . ';color:#43586b;font-size:12px;word-break:break-word">' . self::e(trim((string)($it['products_model'] ?? ''))) . '</td>'
                . '<td style="' . $td . ';text-align:right;white-space:nowrap">' . self::money($it['final_price']) . '</td>'
                . '<td style="' . $td . ';text-align:right;white-space:nowrap"><strong>' . self::money($line) . '</strong></td></tr>';
            $i++;
        }
        return $html . '</tbody></table>';
    }

    /** Product images by products_id: [id => products_image]. */
    private static function productImages(array $lines): array
    {
        global $db;
        $ids = [];
        foreach ($lines as $line) {
            $id = (int)($line['products_id'] ?? 0);
            if ($id > 0) $ids[$id] = $id;
        }
        if ($ids === []) return [];
        $map = [];
        $r = $db->Execute("SELECT products_id, products_image FROM " . self::p() . "products"
            . " WHERE products_id IN (" . implode(',', $ids) . ")");
        while (!$r->EOF) {
            $map[(int)$r->fields['products_id']] = (string)$r->fields['products_image'];
            $r->MoveNext();
        }
        return $map;
    }

    /**
     * Branded updated-invoice HTML (email + printable page): store
     * name/address/phone left, logo right, navy items table with
     * image/qty/item/model/price/total, totals and balance badge.
     */
    public static function invoiceHtml(array $data, bool $withHeader = true): string
    {
        $o = $data['order'];
        $store = defined('STORE_NAME') ? STORE_NAME : 'Store';
        $images = self::productImages($data['lines']);
        $items = [];
        foreach ($data['lines'] as $line) {
            $attrs = [];
            foreach (($line['attributes'] ?? []) as $a) {
                $attrs[] = trim($a['products_options'] . ': ' . $a['products_options_values']);
            }
            $line['_attrs'] = $attrs;
            $line['_product_image'] = $images[(int)($line['products_id'] ?? 0)] ?? '';
            $items[] = $line;
        }
        $balance = isset($o['balance_due']) && $o['balance_due'] !== null ? (float)$o['balance_due'] : null;
        $badge = $balance === null ? '' : self::badgeHtml($balance);
        $date = !empty($o['date_purchased']) ? date('F j, Y', strtotime((string)$o['date_purchased'])) : '';
        $html = self::brandHeaderHtml('Updated Invoice',
                'Order #' . (int)$o['orders_id'] . ($date !== '' ? ' - ' . $date : ''), $badge, $withHeader)
            . '<p style="margin:0 0 12px">Hello ' . self::e($o['customers_name']) . ',<br>'
            . 'Here is your updated invoice from ' . self::e($store) . '.</p>'
            . self::itemsTableHtml($items);
        $html .= '<table role="presentation" cellspacing="0" cellpadding="0" style="border-collapse:collapse;margin:0 0 14px auto;min-width:290px">';
        foreach ($data['totals'] as $t) {
            $title = trim(html_entity_decode(strip_tags((string)$t['title']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $value = ((float)$t['value'] < 0 ? '-' : '') . self::money(abs((float)$t['value']));
            $isTotal = (($t['class'] ?? '') === 'ot_total');
            $style = 'padding:5px 8px;text-align:right' . ($isTotal ? ';border-top:2px solid #173f63;font-size:16px;color:#173f63' : '');
            $html .= '<tr><td style="' . $style . '">' . ($isTotal ? '<strong>' : '') . self::e($title) . ($isTotal ? '</strong>' : '') . '</td>'
                . '<td style="' . $style . ';width:130px;white-space:nowrap">' . ($isTotal ? '<strong>' : '') . self::e($value) . ($isTotal ? '</strong>' : '') . '</td></tr>';
        }
        if ($balance !== null) {
            $html .= '<tr><td style="padding:6px 8px;text-align:right;background:#eaf1f8;border-radius:6px 0 0 6px"><strong>Balance due</strong></td>'
                . '<td style="padding:6px 8px;text-align:right;width:130px;white-space:nowrap;background:#eaf1f8;border-radius:0 6px 6px 0"><strong>'
                . self::money(max(0, $balance)) . '</strong></td></tr>';
        }
        $html .= '</table>';
        if (!empty($o['payment_method'])) {
            $html .= '<p style="margin:0 0 6px"><strong>Payment method:</strong> ' . self::e($o['payment_method']) . '</p>';
        }
        if (!empty($o['shipping_method'])) {
            $html .= '<p style="margin:0 0 6px"><strong>Shipping / pickup:</strong> '
                . self::e(html_entity_decode(strip_tags((string)$o['shipping_method']), ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</p>';
        }
        $html .= '<p style="margin:0 0 6px"><strong style="color:#173f63">Customer</strong><br>'
            . self::e($o['customers_name'])
            . (!empty($o['customers_company']) ? ' (' . self::e($o['customers_company']) . ')' : '')
            . (!empty($o['customers_email_address']) ? '<br>' . self::e($o['customers_email_address']) : '')
            . (!empty($o['customers_telephone']) ? '<br>' . self::e($o['customers_telephone']) : '')
            . '</p>'
            . self::brandFooterHtml('Questions about this invoice?');
        return $html;
    }


    public static function invoiceText(array $data): string
    {
        $o = $data['order'];
        $store = defined('STORE_NAME') ? STORE_NAME : 'Store';
        $lines = [];
        $lines[] = $store;
        foreach (self::brandAddressLines() as $addrLine) $lines[] = $addrLine;
        if (self::storePhone() !== '') $lines[] = self::storePhone();
        $lines[] = 'Updated invoice for order #' . $o['orders_id'];
        $lines[] = 'Date purchased: ' . $o['date_purchased'];
        $lines[] = 'Customer: ' . $o['customers_name']
            . (!empty($o['customers_company']) ? ' (' . $o['customers_company'] . ')' : '');
        if (!empty($o['payment_method'])) $lines[] = 'Payment: ' . $o['payment_method'];
        if (!empty($o['shipping_method'])) $lines[] = 'Shipping: ' . $o['shipping_method'];
        $lines[] = str_repeat('-', 56);
        foreach ($data['lines'] as $line) {
            $qty = rtrim(rtrim(number_format((float)$line['products_quantity'], 2), '0'), '.');
            $lines[] = $qty . ' x ' . $line['products_name']
                . (!empty($line['products_model']) ? ' [' . $line['products_model'] . ']' : '')
                . '  @ $' . number_format((float)$line['final_price'], 2)
                . '  = $' . number_format((float)$line['final_price'] * (float)$line['products_quantity'], 2);
            foreach ($line['attributes'] as $a) {
                $lines[] = '      ' . $a['products_options'] . ': ' . $a['products_options_values'];
            }
        }
        $lines[] = str_repeat('-', 56);
        foreach ($data['totals'] as $t) {
            $lines[] = rtrim((string)$t['title'], ':') . ': '
                . ((float)$t['value'] < 0 ? '-' : '') . '$' . number_format(abs((float)$t['value']), 2);
        }
        if (isset($o['balance_due']) && (float)$o['balance_due'] > 0) {
            $lines[] = 'Balance due: $' . number_format((float)$o['balance_due'], 2);
        }
        $lines[] = '';
        $lines[] = 'Questions? Reply to this email'
            . (self::storePhone() !== '' ? ' or call ' . self::storePhone() : '') . '.';
        return implode("\n", $lines);
    }

    /** Returns [bool ok, string message]. */
    public static function emailInvoice(int $ordersId, int $adminId, string $adminName): array
    {
        $data = self::getOrder($ordersId);
        if (!$data) return [false, 'Order not found'];
        $o = $data['order'];
        $to = trim((string)$o['customers_email_address']);
        if ($to === '' || strpos($to, '@') === false) {
            return [false, 'This order has no customer email address to send to.'];
        }
        if (defined('SEND_EMAILS') && strtolower((string)SEND_EMAILS) !== 'true') {
            return [false, 'Store email is turned off (SEND_EMAILS), so nothing was sent. The invoice is ready to print instead.'];
        }
        if (!function_exists('zen_mail')) return [false, 'Mail function unavailable.'];
        $store = defined('STORE_NAME') ? STORE_NAME : 'Store';
        $from = defined('STORE_OWNER_EMAIL_ADDRESS') ? STORE_OWNER_EMAIL_ADDRESS : $to;
        $subject = self::wording('ZENX_EDIT_ORDERS_EMAIL_SUBJECT', 'Updated invoice for order #{order_id} - {store_name}', ['{order_id}' => $ordersId, '{store_name}' => $store]);
        $body = self::invoiceText($data);
        $html = self::invoiceHtml($data, false); // core email shell adds header
        zen_mail($o['customers_name'] !== '' ? $o['customers_name'] : $to, $to, $subject, $body,
            $store, $from, ['EMAIL_MESSAGE_HTML' => $html], 'zenx_edit_orders');
        self::history($ordersId, (int)$o['orders_status'],
            'Updated invoice emailed to ' . $to . ' by ' . $adminName . ' (zenX Edit Orders).',
            $adminName, true);
        self::audit($ordersId, $adminId, $adminName, 'email_invoice', '', (float)$o['order_total'],
            (float)$o['order_total'], 0, 'email', $to, null, null);
        return [true, 'Updated invoice emailed to ' . $to . '.'];
    }
}
