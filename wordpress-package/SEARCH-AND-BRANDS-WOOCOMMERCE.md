# Search Filtering & Brands in WordPress/WooCommerce

Summary of how your current live site works and how to replicate it in WooCommerce.

---

## Current Live Site: How It Works

### Search & filtering (search.html, category pages)

- **Search**: Form submits `?q=...`, then client-side filter by name, brand, SKU across all loaded products
- **Filters**: Category, brand, price range, in-stock only, sort (name, price, etc.)
- **Data**: Products loaded from `mapped-products/*.json` via `load-products.js` and `shop-products-ui.js`
- **UI**: Grid/list toggle, product count, filter sidebar

### Brands (brands.html, brand-products.html)

- **Brands page**: Lists featured manufacturers with product counts; links to `brand-products.html?brand=Glock`
- **Brand products page**: Filters products where `Manufacturer` matches the brand
- **Data**: Manufacturer from JSON; display names via `MANUFACTURER_NAME_MAP`; curated `FEATURED_MANUFACTURERS`

---

## Replicating in WooCommerce

### 1. Search filtering

| Current (Live) | WooCommerce approach |
|----------------|----------------------|
| Client-side search/filter over JSON | Server-side search via WooCommerce + optional filter plugin |
| Search by name, brand, SKU | WooCommerce searches title, SKU, excerpt, description natively |
| Filter by category | WooCommerce product categories + layered nav |
| Filter by brand | Need a Brand taxonomy or attribute |
| Filter by price | WooCommerce price filter widget |
| In-stock filter | WooCommerce stock filter or custom |

**Built-in options**

- **Product Search widget**: Add to sidebar/header (name, SKU, description)
- **Shop page**: Uses `?s=...` for search
- **Product categories**: Sidebar “Filter by category”
- **Product attributes**: Can act as filters if you create a Brand attribute

**Plugins (to match your current behavior)**

- **YITH WooCommerce Ajax Product Filter** – AJAX filters (category, price, attributes)
- **WOOF – WooCommerce Products Filter** – Layered filtering similar to your sidebar
- **WooCommerce Product Search** – Stronger search (SKU, attributes)
- **JetSmartFilters** (Elementor) – If you use Elementor

**Steps**

1. Add search widget to header/sidebar
2. Create a Brand attribute or taxonomy (see Brands section)
3. Add attribute filter to shop/category pages
4. Optionally add an AJAX filter plugin for smoother UX

---

### 2. Brands

WooCommerce has no built-in “Brand” concept. Use one of these:

#### Option A: Product attribute “Brand” (simplest)

1. **Products → Attributes** → Add attribute `Brand` (or `Manufacturer`)
2. During import, add a **Brand** column to your CSV with values like `Glock`, `Sig Sauer`, `Federal`
3. Map raw Manufacturer to display names (you already have `MANUFACTURER_NAME_MAP`)
4. Update `json-to-woocommerce-csv.js` to output a `Brand` column using that mapping
5. On the shop, enable “Filter products by attribute” for Brand

**Limitation**: No dedicated brand archive URLs like `/brand/glock/` unless you add custom routes.

#### Option B: Custom taxonomy “Brand” (best for brand pages)

1. Register a taxonomy `product_brand` (via theme `functions.php` or a small plugin)
2. During import: either use a plugin that creates terms from a Brand column, or run a script after import to assign products to brand terms using Manufacturer
3. Create a template `taxonomy-product_brand.php` to style brand archives
4. Brand URLs: `yoursite.com/product-brand/glock/`

**Plugins that add brands**

- **Perfect Brands for WooCommerce** (free) – Adds brand taxonomy and shortcodes
- **WooCommerce Brands** (official, paid) – Full brand support
- **YITH WooCommerce Brands** – Brands + filters + widgets

#### Option C: Product categories as brands

1. Create a parent category `Brands` with child categories: Glock, Sig Sauer, etc.
2. During import, add Brand to the Categories column (e.g. `Brands > Glock`)
3. Brand URLs: `yoursite.com/product-category/brands/glock/`

**Pros**: No extra plugins.  
**Cons**: Mixes brands with product categories in the same tree.

---

## Implementation checklist

### Search filtering

- [ ] Add Brand attribute (or taxonomy) to products
- [ ] Update `json-to-woocommerce-csv.js` to include Brand column with display names from `MANUFACTURER_NAME_MAP`
- [ ] Import products with Brand data
- [ ] Add search widget and filter widgets to theme
- [ ] Optionally install YITH Ajax Filter or WOOF for AJAX filtering

### Brands

- [ ] Choose approach: Attribute, taxonomy plugin, or categories
- [ ] Add Brand data to import CSV
- [ ] Create brand archive page (or use plugin defaults)
- [ ] Add “Shop by Brand” to nav (link to brands page or first brand category)
- [ ] Copy brand logos from `images/brands/` into theme or media library if desired

### CSV update for Brand column

Add to `json-to-woocommerce-csv.js`:

```javascript
// Use same MANUFACTURER_NAME_MAP / FEATURED_MANUFACTURERS logic
// Output Brand column with display name (e.g. "Glock", "Federal")
// Only include if in FEATURED_MANUFACTURERS
```

---

## Quick reference

| Feature        | Live site source                     | WooCommerce equivalent                                      |
|----------------|--------------------------------------|-------------------------------------------------------------|
| Search         | `search.html?q=...` + client filter  | Search widget + `?s=` or Product Search plugin             |
| Filter by cat  | Sidebar filter                       | Layered nav / YITH Ajax Filter / WOOF                      |
| Filter by brand| Sidebar + brand-products?brand=      | Brand attribute filter or taxonomy archive                 |
| Filter by price| Min/max inputs                       | Price filter widget                                         |
| In-stock only  | Checkbox                             | Stock filter or custom query                                |
| Brands page    | brands.html (grid of brands)         | Custom page with shortcode or taxonomy archive index        |
| Brand products | brand-products.html?brand=X          | `/product-brand/glock/` or `?filter_brand=glock`           |
