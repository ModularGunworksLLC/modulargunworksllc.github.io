# Make WordPress Look & Act Like Your Live Site

This guide covers migrating your current live site (GitHub Pages + product JSON) to WordPress/WooCommerce on Lightsail so products, images, categories, and layout match.

---

## Overview

| Live Site (Current)              | WordPress (Target)                    |
|---------------------------------|--------------------------------------|
| Static HTML + JSON product data | WooCommerce products + theme         |
| `shop/ammunition.html`, etc.    | WooCommerce shop + category pages   |
| `product-detail.html?sku=...`  | WooCommerce single product pages     |
| Images from Chattanooga CDN     | Same URLs (WooCommerce downloads on import) |
| Cart + GunTab                   | WooCommerce cart + GunTab plugin     |

---

## Step 1: Create WooCommerce Product CSV

Your mapped-products JSON has all product data. Convert it to WooCommerce CSV:

```bash
node scripts/json-to-woocommerce-csv.js
```

**Output:** `data/products/woocommerce-products.csv` (~12,000 products)

**If import fails or times out:** Split into batches. Edit the script or use `head`/`split` to create smaller CSV files (e.g. 500 products per file), import each batch.

---

## Step 2: Create Categories in WooCommerce (Before Import)

WooCommerce needs categories to exist before import. Create these in **Products → Categories**:

- Ammunition
- Magazines  
- Gear
- Optics
- Gun Parts
- Reloading
- Outdoors
- Knives
- Firearms
- Clothing & Footwear

Add subcategories as needed (e.g. **Ammunition > Handgun Ammunition**). The CSV uses `Parent > Child` format.

---

## Step 3: Import Products in WordPress

1. **Products** → **All Products** → **Import**
2. **Choose file:** `data/products/woocommerce-products.csv`
3. **Column mapping:** WooCommerce should auto-map:
   - SKU → SKU
   - Name → Name
   - Type → Type
   - Regular price → Regular price
   - Categories → Categories
   - **Images** → Images (map this column; WooCommerce will download from Chattanooga URLs)
   - Description → Description
   - In stock? → In stock?
   - Stock → Stock
4. **Update existing products:** Leave unchecked for first import
5. **Run importer**

WooCommerce will download images from the Chattanooga CDN URLs during import. This can take a while for 12K products — consider importing in batches if the server times out.

---

## Step 4: Theme Parity (Look & Feel)

Your `modulargunworks` theme already includes:

- Design system CSS (colors, typography)
- Product tiles, layout, age gate
- WooCommerce support in `functions.php`

To match the live site more closely:

1. **Deploy the theme** (Git push or `deploy-to-lightsail.ps1`)
2. **WooCommerce template overrides** — If product/category pages don’t match, copy templates from the live `shop/*.html` structure into WooCommerce overrides:
   - `woocommerce/single-product.php`
   - `woocommerce/content-single-product.php`
   - `woocommerce/archive-product.php`
3. **CSS tweaks** — Reuse styles from `shop/ammunition.css`, `product-tiles.css`, etc. in the theme’s `assets/css/`

---

## Step 5: Keep Products in Sync (Optional)

Your live site syncs from Chattanooga every 4 hours via `npm run sync`. For WordPress:

**Option A: Manual re-run**

- Run `node scripts/sync-products.js` to update mapped-products JSON
- Run `node scripts/json-to-woocommerce-csv.js` to regenerate CSV
- In WooCommerce: **Products → Import** with “Update existing products” checked (match by SKU)

**Option B: Scheduled automation**

- GitHub Actions can run sync + CSV generation, then you’d need a way to trigger WooCommerce import (e.g. WP-CLI or a plugin that watches for CSV changes)
- Or use a plugin like **WP All Import** with a scheduled import from a URL

---

## Step 6: Payments (GunTab)

- Install GunTab WooCommerce plugin (or follow GunTab’s integration docs)
- Add API credentials in WooCommerce → Settings → Payments
- Test checkout flow

---

## Quick Reference

| Task              | Command / Location                                   |
|-------------------|------------------------------------------------------|
| Generate CSV      | `node scripts/json-to-woocommerce-csv.js`           |
| Sync products     | `npm run sync` (updates JSON from Chattanooga)       |
| Deploy theme      | `git push` (if GitHub Actions secrets set) or `.\deploy-to-lightsail.ps1` |
| Import products   | WP Admin → Products → Import → choose CSV           |

---

## Troubleshooting

**Cart link does nothing / cart page blank**

1. **Create WooCommerce pages** (if wizard wasn’t run):
   - **WooCommerce → Status → Tools** → Run “Create default WooCommerce pages”
   - Or **WooCommerce → Settings → Advanced** → assign the Cart, Checkout, and My Account pages
2. **Cart page content** – The cart page must include the shortcode `[woocommerce_cart]`
3. **Permalinks** – Go to **Settings → Permalinks** and click **Save Changes** (no need to change anything) to refresh rewrite rules
4. **Theme fix** – The theme no longer loads the old static `cart.js` when WooCommerce is active (it was conflicting). Redeploy the theme.

**Images not loading after import**

- Verify image URLs are valid (open one in a browser)
- Check WooCommerce import log for failed image downloads
- Ensure `ALLOW_UNFILTERED_UPLOADS` is not blocking (some hosts restrict external URLs)

**Import timeout**

- Split CSV into 500–1000 product batches
- Increase PHP `max_execution_time` and `memory_limit` on Lightsail
- Use **Product CSV Import Suite** or **WP All Import** for large catalogs

**Categories not linking**

- Create categories in WooCommerce before import
- Ensure CSV uses exact names: `Ammunition > Handgun Ammunition`
