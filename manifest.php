<?php
return [
    'pluginVersion' => 'v1.0.3',
    'pluginName' => 'zenX Edit Orders',
    'pluginDescription' => 'Tap-first order editor for Zen Cart: search an order by number, name, email or phone; edit line quantities with big +/- buttons, prices, tax rates and attributes; add catalog products by barcode/model/name search with attribute picker, or custom/labor lines; totals recalculate live (subtotal, discount, shipping, tax, fees); optional stock adjustment including POSM variant stock; difference due/refund banner; record refunds or issue store credit; email or print an updated invoice; full before/after audit trail on every save. An Edit Order button on the admin order screen opens the editor for that order. Encapsulated, no core edits.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v2.2.2', 'v2.2.3'],
    'changelog' => 'v1.0.3 2026-12-21: admin layout polish only (dark-mode overrides, help text, status/balance badges, sticky save bar, unsaved-changes warning); no order, money or settings behavior changes. v1.0.2 2026-12-20: fix POSM variant-stock column names (pos_id/products_quantity/pos_model) that fataled the editor on single-attribute POSM lines. v1.0.1 2026-12-20: Edit Order button on the admin order screen (top and bottom) opens the editor for that order. v1.0.0 2026-12-20: initial release.',
    'github_repo' => '',
    'pluginGroups' => [],
    'removesOldVersions' => true,
];
