#!/usr/bin/env node
/**
 * Fetch the full product feed CSV from Chattanooga API.
 * Fast — one API call + download. No pagination.
 *
 * Usage: node scripts/fetch-product-feed-csv.js
 * Requires .env: API_SID, API_TOKEN
 *
 * Output: data/products/chattanooga-product-feed.csv
 */

require('dotenv').config();
const fs = require('fs');
const path = require('path');
const https = require('https');
const http = require('http');
const crypto = require('crypto');

const API_BASE = 'https://api.chattanoogashooting.com/rest/v5';
const API_SID = process.env.API_SID;
const API_TOKEN = process.env.API_TOKEN;

if (!API_SID || !API_TOKEN) {
  console.error('❌ Set API_SID and API_TOKEN in .env');
  process.exit(1);
}

function md5(str) {
  return crypto.createHash('md5').update(str).digest('hex');
}

function getAuthHeader() {
  return `Basic ${API_SID}:${md5(API_TOKEN)}`;
}

async function fetchChattanooga(endpoint, params = {}) {
  const url = new URL(API_BASE + endpoint);
  Object.entries(params).forEach(([k, v]) => url.searchParams.append(k, v));
  return new Promise((resolve, reject) => {
    const opts = {
      method: 'GET',
      headers: { Authorization: getAuthHeader(), Accept: 'application/json' },
    };
    https.get(url, opts, (res) => {
      let data = '';
      res.on('data', (c) => (data += c));
      res.on('end', () => {
        if (res.statusCode >= 200 && res.statusCode < 300) {
          try {
            resolve(JSON.parse(data));
          } catch (e) {
            reject(new Error('API response not JSON: ' + e.message));
          }
        } else {
          reject(new Error('API ' + res.statusCode + ': ' + data));
        }
      });
    }).on('error', reject);
  });
}

async function downloadCsv(urlString) {
  const url = new URL(urlString);
  const mod = url.protocol === 'https:' ? https : http;
  return new Promise((resolve, reject) => {
    const req = mod.get(url, { headers: { Accept: '*/*' } }, (res) => {
      if (res.statusCode >= 300 && res.statusCode < 400 && res.headers.location) {
        return downloadCsv(res.headers.location).then(resolve).catch(reject);
      }
      if (res.statusCode !== 200) {
        let body = '';
        res.on('data', (c) => (body += c));
        res.on('end', () => reject(new Error('Download ' + res.statusCode + ': ' + body)));
        return;
      }
      resolve(res);
    });
    req.on('error', reject);
  });
}

async function main() {
  console.log('Requesting product feed CSV URL from Chattanooga API...');
  const data = await fetchChattanooga('/items/product-feed');
  const feedUrl = data.product_feed && data.product_feed.url;
  if (!feedUrl) {
    throw new Error('API did not return a product feed URL.');
  }
  console.log('Downloading full CSV...');

  const stream = await downloadCsv(feedUrl);
  const outDir = path.join(__dirname, '../data/products');
  if (!fs.existsSync(outDir)) fs.mkdirSync(outDir, { recursive: true });
  const csvPath = path.join(outDir, 'chattanooga-product-feed.csv');
  const file = fs.createWriteStream(csvPath);
  await new Promise((resolve, reject) => {
    stream.pipe(file);
    file.on('finish', () => file.close(resolve));
    file.on('error', reject);
  });

  const stats = fs.statSync(csvPath);
  const lines = fs.readFileSync(csvPath, 'utf8').split('\n').length;
  console.log('Done. Saved to:', csvPath);
  console.log('Size:', (stats.size / 1024 / 1024).toFixed(2), 'MB, ~', lines, 'lines');
}

main().catch((err) => {
  console.error('Error:', err.message);
  process.exit(1);
});
