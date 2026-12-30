# zenX Edit Orders — Instructions

1. Open the order in **Customers → Orders** and tap **Edit Order** (top of the
   page, or beside Invoice / Packing Slip at the bottom) — or go to
   **Customers → zenX Edit Orders** and search for it.
2. Search the order number, customer name, email or phone, and tap the order.
3. Change quantities with the big **− / +** buttons, edit a price or tax % in its
   box, or tap **Remove** to drop a line.
4. To add an item, scan its barcode or type the model/name in **Add product** and
   tap the result. If it has options (color, size…), pick them and tap **Add to order**.
   For labor or anything not in the catalog, use **Custom / labor line**.
5. Adjust **Discount**, **Shipping** or fee rows if needed. Tax recalculates from
   the lines; type over it only if you need a manual tax amount. The banner at the
   top tells you if the customer owes more or is owed money back.
6. Tap **Customer / delivery / billing / payment** to fix addresses, payment or
   shipping method, or change the order status.
7. Add a **reason** (recommended), leave **Adjust stock** ticked unless the goods
   already left and you don't want inventory moved, tick **Email updated invoice**
   if the customer should get the new invoice, then tap **Save edited order**.
8. If money is owed back, use **Refund / store credit / payment received**:
   refund on your card terminal first, then record it here — or issue store credit
   in one tap. If the customer owes more, record their payment when it arrives.
9. **Print invoice** and **Email updated invoice now** are always available.
   Every change is listed in the **Edit audit trail** at the bottom.

The Save button also sticks to the bottom of the screen while you scroll, and the page warns you if you try to leave with unsaved changes.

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
