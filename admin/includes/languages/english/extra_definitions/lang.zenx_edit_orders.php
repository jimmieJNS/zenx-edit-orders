<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
$define = [
    'BOX_ZENX_EDIT_ORDERS' => 'zenX Edit Orders',
    'BUTTON_ZENX_EDIT_ORDER' => 'Edit Order',
];
return $define;
