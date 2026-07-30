#!/usr/bin/env node
/**
 * Convert mapped-products JSON files to WooCommerce Product CSV.
 * Run: node scripts/json-to-woocommerce-csv.js
 *
 * Output: data/products/woocommerce-products.csv
 * Import in WP: Products → Import → Choose this CSV
 * Map columns: SKU, Name, Type, Regular price, Categories, Images, Description, Stock
 */

const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
const MAPPED_DIR = path.join(ROOT, 'data/products/mapped-products');
const OUTPUT_PATH = path.join(ROOT, 'data/products/woocommerce-products.csv');

function escapeCSV(val) {
  if (val == null || val === '') return '';
  const s = String(val);
  if (s.includes(',') || s.includes('"') || s.includes('\n')) {
    return '"' + s.replace(/"/g, '""') + '"';
  }
  return s;
}

function toHighResImageUrl(url, size = 500) {
  if (!url || typeof url !== 'string') return '';
  return url.replace(/\?w=\d+&h=\d+/, '?w=' + size + '&h=' + size);
}

function priceForDisplay(row) {
  const msrp = parseFloat(row['MSRP']);
  const map = parseFloat(row['MAP']);
  const price = parseFloat(row['Price']);
  if (Number.isFinite(msrp) && msrp > 0) return msrp;
  if (Number.isFinite(map) && map > 0) return map;
  if (Number.isFinite(price) && price > 0) return price;
  return null;
}

const files = fs.readdirSync(MAPPED_DIR).filter((f) => f.endsWith('.json'));
let allProducts = [];

for (const file of files) {
  const filePath = path.join(MAPPED_DIR, file);
  const data = JSON.parse(fs.readFileSync(filePath, 'utf8'));
  const items = Array.isArray(data) ? data : data.items || [];
  allProducts = allProducts.concat(items);
}

// Deduplicate by SKU (keep first occurrence)
const seen = new Set();
const products = allProducts.filter((p) => {
  const sku = (p['SKU'] || '').trim();
  if (!sku || seen.has(sku)) return false;
  seen.add(sku);
  return true;
});

const headers = [
  'ID',
  'Type',
  'SKU',
  'Name',
  'Published',
  'Is featured?',
  'Visibility in catalog',
  'Short description',
  'Description',
  'Regular price',
  'Sale price',
  'Categories',
  'Tags',
  'Images',
  'In stock?',
  'Stock',
  'Weight (kg)',
  'Length (cm)',
  'Width (cm)',
  'Height (cm)',
];

const rows = [headers.join(',')];

for (const p of products) {
  const price = priceForDisplay(p);
  const sku = (p['SKU'] || '').trim();
  const name = (p['Web Item Name'] || p['Item Name'] || '').trim() || p['Item Name'] || 'Product';
  const desc = (p['Web Item Description'] || '').trim();
  const shortDesc = (p['Item Name'] || '').trim();
  const qty = parseInt(p['Quantity In Stock'], 10) || 0;
  const inStock = qty > 0 ? '1' : '0';

  const top = (p.mappedCategory && p.mappedCategory.top) || '';
  const sub = (p.mappedCategory && p.mappedCategory.sub) || '';
  const category = sub ? `${top} > ${sub}` : top;

  const rawImg = (p['Image Location'] || p['image'] || '').trim();
  const imageUrl = toHighResImageUrl(rawImg, 500);

  const row = [
    '',
    'simple',
    escapeCSV(sku),
    escapeCSV(name),
    '1',
    '0',
    'visible',
    escapeCSV(shortDesc),
    escapeCSV(desc),
    price != null ? price.toFixed(2) : '',
    '',
    escapeCSV(category),
    '',
    escapeCSV(imageUrl),
    inStock,
    qty,
    p['Ship Weight'] ? parseFloat(p['Ship Weight']) : '',
    p['Length'] ? parseFloat(p['Length']) : '',
    p['Width'] ? parseFloat(p['Width']) : '',
    p['Height'] ? parseFloat(p['Height']) : '',
  ];

  rows.push(row.join(','));
}

fs.writeFileSync(OUTPUT_PATH, rows.join('\n'), 'utf8');
console.log('Wrote', OUTPUT_PATH);
console.log('Products:', products.length);
console.log('');
console.log('Import in WordPress:');
console.log('  1. Products → All Products → Import');
console.log('  2. Choose', path.basename(OUTPUT_PATH));
console.log('  3. Map columns (WooCommerce should auto-map most)');
console.log('  4. Run importer');
console.log('');
console.log('Images will be downloaded from Chattanooga CDN during import.');
