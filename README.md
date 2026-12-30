# zenX Edit Orders v1.0.4

Tap-first order editor for Zen Cart 2.0.0 through 2.2.3. Encapsulated plugin, no core edits.

## What it does
- **Edit button on the order screen** — open any order in Customers → Orders and tap **Edit Order** (top of the page, and again beside Invoice / Packing Slip at the bottom) to jump straight into the editor for that order.
- **Find an order fast** — search by order number, customer name, email, phone or company; recent orders listed as big tap rows.
- **Edit lines tap-first** — big − / + quantity buttons, editable name/model/price/tax %, remove line, attributes shown per line (POSM variant stock shown when tracked).
- **Add products** — scan a barcode or type model/name; results appear as you type, tap to add. Products with attributes get a picker; attribute price adjustments are included in the line price.
- **Custom / labor lines** — name, optional model, price, tax %.
- **Live recalculation** — subtotal, discount, shipping, preserved fee rows (e.g. card surcharge), tax auto-calculated from line tax rates with manual override, grand total, and a banner showing additional amount due or amount owed back versus the original total.
- **Customer / delivery / billing / payment / shipping / status** editable in a tap-to-open panel.
- **Stock adjustment (optional, per save)** — quantity changes, added and removed lines move `products_quantity`/`products_ordered`; POSM variant stock is adjusted and the parent resynced when the line's variant is tracked.
- **Refund / store credit / payment received** — record card/cash/check refunds (run the actual refund on your terminal/gateway first), issue store credit into zenX Store Credit, or record an additional payment against balance due.
- **Updated invoice** — email it to the customer and/or print it, straight from the editor.
- **Audit trail** — every save and money movement writes a before/after snapshot to `zenx_edit_orders_audit` plus a plain-language entry in the order's status history. Balance due is adjusted by the edit difference.

## Install
Admin → Modules → Plugin Manager → Install **zenX Edit Orders**, then enable it.
The editor appears at **Customers → zenX Edit Orders**, and an **Edit Order** button is added to the admin order screen. Settings live in the editor's
Settings tab (also Configuration → zenX Edit Orders): enabled, adjust stock by default,
require edit reason, pre-tick email-on-save, allow store credit.

## Notes
- Editing writes to the standard Zen Cart order tables, so POS, Returns, Quote,
  Labels and reports all see the edited order.
- Card refunds are recorded, not processed — refund on the terminal/gateway first,
  then record amount + last 4 here.
- Store credit issuing requires zenX Store Credit tables; without them the action
  reports that clearly and changes nothing.
- Uninstall removes the menu page and settings; the audit table is retained.
  To purge it manually: `DROP TABLE zenx_edit_orders_audit;`

## Compatibility and changelog

- **v1.0.4 (2026-12-23):** Zen Cart **2.0.0 through 2.2.3**, PHP 8.0 or later (Zen Cart 2.2.x itself requires PHP 8.2+). Installer compatibility for Zen Cart 2.0.0/2.0.1 (ScriptedInstallHelpers arrived in 2.0.1 and the configuration-group signature changed in 2.1.0). No settings, data or feature changes.


## v1.0.5 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.

## v1.0.7 (2026-12-30)

The emailed updated invoice starts at its title/badge; the core zen_mail template renders the store identity/logo header once, so it is no longer duplicated (the printable invoice page still shows the header). Logo resolution prefers the core email logo (EMAIL_LOGO_FILENAME), so the invoice and core mail use the same logo file.

## v1.0.6 (2026-12-30)

- Branded updated invoice: the emailed and printable updated invoice
  is now a proper HTML document — store name/address/phone (from your
  store settings) on the left, store logo on the right, a navy items
  table with product image / qty / item / model / price / total,
  totals and a balance-due badge — instead of monospace plain text.
  The plain-text email alternative carries the same details.

## v1.0.8 (2026-12-30)

Hardcoded-settings audit: updated-invoice email subject and history/audit rows shown are now settings (blank/default shown in Configuration). Existing values/behavior unchanged.
