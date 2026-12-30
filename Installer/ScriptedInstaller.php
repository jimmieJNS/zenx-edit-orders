<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX Edit Orders installer (v1.0.4).
 * Creates the audit table, Configuration > zenX Edit Orders settings,
 * and the Customers > zenX Edit Orders admin page.
 * Uninstall deregisters the page and removes settings; the audit
 * table is retained so edit history is never destroyed.
 */
class ScriptedInstaller extends ScriptedInstallBase
{

    /** ScriptedInstallHelpers (addConfigurationKey/deleteConfigurationKeys)
     *  arrived in Zen Cart 2.0.1; on 2.0.0 do the same work directly. */
    private function zenxAddConfigurationKey(string $key, array $properties): void
    {
        if (method_exists($this, 'addConfigurationKey')) {
            $this->addConfigurationKey($key, $properties);
            return;
        }
        global $db;
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION
            : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'configuration';
        $exists = $db->Execute("SELECT configuration_id FROM " . $configTable
            . " WHERE configuration_key = '" . $db->prepare_input($key) . "' LIMIT 1");
        if (!$exists->EOF) return;
        $data = ['configuration_key' => $key, 'date_added' => 'now()'];
        foreach (['configuration_title', 'configuration_value', 'configuration_description',
                  'configuration_group_id', 'sort_order', 'use_function', 'set_function',
                  'val_function'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform($configTable, $data);
    }

    /** addConfigurationGroup() arrived in Zen Cart 2.0.1 with a
     *  (string $title, array $properties) signature; the array-only form
     *  arrived in 2.1.0. On 2.0.0 insert directly (existing group with
     *  the same title is reused, matching 2.1+ behaviour). */
    private function zenxAddConfigurationGroup(array $properties): int
    {
        if (method_exists($this, 'addConfigurationGroup')) {
            $params = (new ReflectionMethod($this, 'addConfigurationGroup'))->getParameters();
            $type = !empty($params) ? $params[0]->getType() : null;
            if ($type instanceof ReflectionNamedType && $type->getName() === 'string') {
                // Zen Cart 2.0.1's addConfigurationGroup() fatals in its
                // sort_order fix-up when no sort_order is supplied, so
                // pass a placeholder and then set sort_order to the new
                // group id, matching 2.1+ behaviour.
                $placeholder = empty($properties['sort_order']);
                if ($placeholder) $properties['sort_order'] = 9999;
                $groupId = (int)$this->addConfigurationGroup(
                    (string)($properties['configuration_group_title'] ?? ''), $properties);
                if ($placeholder && $groupId > 0) {
                    global $db;
                    $groupTable = defined('TABLE_CONFIGURATION_GROUP') ? TABLE_CONFIGURATION_GROUP
                        : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'configuration_group';
                    $db->Execute("UPDATE " . $groupTable . " SET sort_order = " . $groupId
                        . " WHERE configuration_group_id = " . $groupId);
                }
                return $groupId;
            }
            return (int)$this->addConfigurationGroup($properties);
        }
        global $db;
        $groupTable = defined('TABLE_CONFIGURATION_GROUP') ? TABLE_CONFIGURATION_GROUP
            : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'configuration_group';
        $title = (string)($properties['configuration_group_title'] ?? '');
        $exists = $db->Execute("SELECT configuration_group_id FROM " . $groupTable
            . " WHERE configuration_group_title = '" . $db->prepare_input($title) . "' LIMIT 1");
        if (!$exists->EOF) return (int)$exists->fields['configuration_group_id'];
        $data = [];
        foreach (['configuration_group_title', 'configuration_group_description',
                  'sort_order', 'visible'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform($groupTable, $data);
        $insertId = (int)$db->insert_ID();
        if (empty($data['sort_order']) && $insertId > 0) {
            $db->Execute("UPDATE " . $groupTable . " SET sort_order = " . $insertId
                . " WHERE configuration_group_id = " . $insertId);
        }
        return $insertId;
    }
    private function createTables(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        $db->Execute("CREATE TABLE IF NOT EXISTS " . $p . "zenx_edit_orders_audit (
            audit_id int(11) NOT NULL AUTO_INCREMENT,
            orders_id int(11) NOT NULL DEFAULT 0,
            admin_id int(11) NOT NULL DEFAULT 0,
            admin_name varchar(128) NOT NULL DEFAULT '',
            action varchar(32) NOT NULL DEFAULT 'edit',
            reason varchar(255) NOT NULL DEFAULT '',
            old_total decimal(12,2) NOT NULL DEFAULT 0.00,
            new_total decimal(12,2) NOT NULL DEFAULT 0.00,
            amount decimal(12,2) NOT NULL DEFAULT 0.00,
            method varchar(32) NOT NULL DEFAULT '',
            reference varchar(128) NOT NULL DEFAULT '',
            before_json mediumtext,
            after_json mediumtext,
            date_added datetime DEFAULT NULL,
            PRIMARY KEY (audit_id),
            KEY idx_orders (orders_id), KEY idx_admin (admin_id)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
    }

    private function installSettings(): void
    {
        $groupId = $this->zenxAddConfigurationGroup([
            'configuration_group_title' => 'zenX Edit Orders',
            'configuration_group_description' => 'Tap-first order editor settings',
            'visible' => 1,
        ]);
        $bool = "zen_cfg_select_option(['true', 'false'], ";
        $settings = [
            'ZENX_EDIT_ORDERS_ENABLED' => ['Edit Orders Enabled', 'true', 'Allow editing orders with zenX Edit Orders.', $bool],
            'ZENX_EDIT_ORDERS_ADJUST_STOCK' => ['Adjust Stock by Default', 'true', 'Pre-tick "adjust stock" when an order is opened. Quantity changes, added and removed lines move inventory (including POSM variant stock when present).', $bool],
            'ZENX_EDIT_ORDERS_REQUIRE_REASON' => ['Require Edit Reason', 'false', 'Require a reason note on every save (written to the audit trail and order history).', $bool],
            'ZENX_EDIT_ORDERS_EMAIL_ON_SAVE' => ['Email Updated Invoice on Save', 'false', 'Pre-tick "email updated invoice" on the editor. The email can always be sent manually from the order.', $bool],
            'ZENX_EDIT_ORDERS_EMAIL_SUBJECT' => ['Updated Invoice Email Subject', '', 'Blank = default "Updated invoice for order #{order_id} - {store_name}". Placeholders: {order_id} {store_name}.', null],
            'ZENX_EDIT_ORDERS_HISTORY_LIMIT' => ['History Rows Shown', '20', 'Order history / audit rows shown in the editor. Default: 20', null],
            'ZENX_EDIT_ORDERS_ALLOW_STORE_CREDIT' => ['Allow Store Credit Issue', 'true', 'Show the issue-store-credit action for money owed back to the customer (requires zenX Store Credit tables).', $bool],
        ];
        $sort = 1;
        foreach ($settings as $key => [$title, $default, $description, $setFunction]) {
            $properties = [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => $description,
                'configuration_group_id' => $groupId,
                'sort_order' => $sort++,
            ];
            if ($setFunction !== null) $properties['set_function'] = $setFunction;
            $this->zenxAddConfigurationKey($key, $properties);
        }
    }

    private function registerAdminPage(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_register_admin_page') && function_exists('zen_page_key_exists')) {
            if (!zen_page_key_exists('zenxEditOrders')) {
                zen_register_admin_page('zenxEditOrders', 'BOX_ZENX_EDIT_ORDERS', 'FILENAME_ZENX_EDIT_ORDERS', '', 'customers', 'Y', 30);
            }
        } else {
            $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages"
                . " (page_key, language_key, main_page, page_params, menu_key, display_on_menu, sort_order)"
                . " VALUES ('zenxEditOrders','BOX_ZENX_EDIT_ORDERS','FILENAME_ZENX_EDIT_ORDERS','','customers','Y',30)");
        }
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (1, 'zenxEditOrders')");
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (2, 'zenxEditOrders')");
    }

    protected function executeInstall()
    {
        $this->createTables();
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeInstall();
    }
    protected function executeUpgrade($oldVersion = null)
    {
        $this->createTables();
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeUpgrade($oldVersion);
    }
    protected function executeUninstall()
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(['zenxEditOrders']);
        } else {
            $db->Execute("DELETE FROM " . $p . "admin_pages WHERE page_key = 'zenxEditOrders'");
        }
        $db->Execute("DELETE FROM " . $p . "admin_pages_to_profiles WHERE page_key = 'zenxEditOrders'");
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $p . 'configuration';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP') ? TABLE_CONFIGURATION_GROUP : $p . 'configuration_group';
        $db->Execute("DELETE FROM " . $configTable . " WHERE configuration_key LIKE 'ZENX_EDIT_ORDERS_%'");
        $db->Execute("DELETE FROM " . $groupTable . " WHERE configuration_group_title = 'zenX Edit Orders'");
        // Audit table retained intentionally; see README purge SQL.
        parent::executeUninstall();
    }
}
