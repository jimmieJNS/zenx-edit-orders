<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX Edit Orders installer (v1.0.0).
 * Creates the audit table, Configuration > zenX Edit Orders settings,
 * and the Customers > zenX Edit Orders admin page.
 * Uninstall deregisters the page and removes settings; the audit
 * table is retained so edit history is never destroyed.
 */
class ScriptedInstaller extends ScriptedInstallBase
{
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
        $groupId = $this->addConfigurationGroup([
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
            $this->addConfigurationKey($key, $properties);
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
