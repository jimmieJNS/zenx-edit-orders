<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
if (!defined('FILENAME_ZENX_EDIT_ORDERS')) define('FILENAME_ZENX_EDIT_ORDERS', 'zenx_edit_orders');
if (!defined('TABLE_ZENX_EDIT_ORDERS_AUDIT')) define('TABLE_ZENX_EDIT_ORDERS_AUDIT', DB_PREFIX . 'zenx_edit_orders_audit');
