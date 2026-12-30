<?php
return [
    'pluginVersion' => 'v1.0.6',
    'pluginName' => 'zenX Edit Orders',
    'pluginDescription' => 'Tap-first order editor for Zen Cart: search an order by number, name, email or phone; edit line quantities with big +/- buttons, prices, tax rates and attributes; add catalog products by barcode/model/name search with attribute picker, or custom/labor lines; totals recalculate live (subtotal, discount, shipping, tax, fees); optional stock adjustment including POSM variant stock; difference due/refund banner; record refunds or issue store credit; email or print an updated invoice; full before/after audit trail on every save. An Edit Order button on the admin order screen opens the editor for that order. Encapsulated, no core edits.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
    'changelog' => 'v1.0.6 2026-12-30: branded updated invoice - the emailed and printable updated invoice is now a proper HTML document (store name/address/phone from the store settings on the left, store logo on the right, navy #173f63 items table with product image / qty / item / model / price / total, totals and balance-due badge) instead of monospace plain text in a pre block; the plain-text email alternative keeps the same details with the store address/phone added. No settings, data or editing-behaviour changes. v1.0.5 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error). v1.0.4 2026-12-23: Zen Cart 2.0.0-2.2.3 compatibility (PHP 8.0 or later; Zen Cart 2.2.x itself requires PHP 8.2+). Installer no longer requires the ScriptedInstallHelpers added in 2.0.1 / changed in 2.1.0, and executeUpgrade signature matches the 2.0.x parent class. No settings, data or feature changes. v1.0.3 2026-12-21: admin layout polish only (dark-mode overrides, help text, status/balance badges, sticky save bar, unsaved-changes warning); no order, money or settings behavior changes. v1.0.2 2026-12-20: fix POSM variant-stock column names (pos_id/products_quantity/pos_model) that fataled the editor on single-attribute POSM lines. v1.0.1 2026-12-20: Edit Order button on the admin order screen (top and bottom) opens the editor for that order. v1.0.0 2026-12-20: initial release.',
    'github_repo' => '',
    'pluginGroups' => [],
    'removesOldVersions' => true,
];
