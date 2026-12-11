# Phase 2 — Automated drop-ship / PO submission

This catalog build **records** drop-ship eligibility only. Customer checkout and GunTab/FFL holds are unchanged. You still place POs in each dealer portal.

## What is already stored

| Field | Where |
|-------|--------|
| `can_dropship` | `wp_mgw_vendor_offers.can_dropship` and product meta `_mgw_can_dropship` |
| Chattanooga drop-ship price | `wp_mgw_vendor_offers.drop_ship_price` when the CSV has `Drop Ship Price` |
| Frozen PO target | Order line item meta `_mgw_fulfill_vendor`, `_mgw_fulfill_sku`, `_mgw_dealer_cost` |

Do not auto-submit until matching and margins look correct on real orders.

## Lipsey's order APIs (later)

Base: `https://api.lipseys.com` with the same login token as catalog sync.

- Accessories / optics to the **customer address**: `POST /api/Integration/Order/DropShip`
- Firearms to the **receiving FFL**: `POST /api/Integration/Order/DropShipFirearm` (requires FFL number). Only after [`mgw-ffl-restricted-shipping.php`](../mu-plugins/mgw-ffl-restricted-shipping.php) releases the on-hold verification.
- Restricted brands / warehouse stock: `POST /api/Integration/Order/APIOrder` (dealer account, ships to your FFL — not consumer drop-ship).

Lipsey caches catalog ~4 hours and pricing/qty ~1 hour. Drop-ship needs a separate fulfillment account from Lipsey in many cases.

## Chattanooga order API (later)

Same SID/token as product-feed. Place a PO with `drop_ship_flag` for consumer-direct accessories. Firearm drop-ship needs `ffl_number` plus adult-signature flags. See [developers.chattanoogashooting.com](https://developers.chattanoogashooting.com/).

## Rules to encode in Phase 2

1. Read frozen line-item vendor/SKU — do not re-pick cost after checkout.
2. Split carts: one PO per vendor.
3. Firearms never ship to a residential porch; use receiving dealer FFL from checkout meta `_mgw_ffl_dealer_name` / uploaded license.
4. Skip auto-submit when `can_dropship` is false; queue a warehouse/dealer PO instead.
5. Pull tracking back into Woo after the vendor ships.

Until then: open the order, copy **Fulfill with** vendor + SKU, and enter that SKU in the winning distributor’s portal.
