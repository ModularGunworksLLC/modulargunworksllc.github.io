# Deploy theme and MGW plugins from Git → Lightsail

Use this as the **single** checklist after you push to `main`.

Canonical path map: [`PATHS.md`](PATHS.md). **Do not deploy** anything from `legacy/github-pages-static/` — that is the old static site archive.

## Paths

| On server (Bitnami) | Source in repo |
|---------------------|----------------|
| `/opt/bitnami/wordpress/wp-content/themes/modulargunworks/` | `wordpress-package/modulargunworks/` |
| `/opt/bitnami/wordpress/wp-content/plugins/mgw-*` | `wordpress-package/plugins/mgw-*` |
| `/opt/bitnami/wordpress/wp-content/mu-plugins/mgw-*.php` | `wordpress-package/mu-plugins/` |

If your image only exposes `/bitnami/wordpress`, it is normally a symlink to `/opt/bitnami/wordpress` — use the `/opt/bitnami/...` form in docs and new scripts.

## 1. Pull on the server (if this repo is cloned there)

```bash
cd ~/modulargunworksllc.github.io
git pull origin main
```

## 2. Copy theme

From the clone directory:

```bash
sudo cp -a wordpress-package/modulargunworks/. /opt/bitnami/wordpress/wp-content/themes/modulargunworks/
sudo chown -R daemon:daemon /opt/bitnami/wordpress/wp-content/themes/modulargunworks
```

## 3. Copy custom plugins

```bash
for d in mgw-chattanooga-sync mgw-crypto-polyfill mgw-force-cart-checkout mgw-populate-filter-attributes mgw-sales-tax mgw-image-count; do
  sudo mkdir -p "/opt/bitnami/wordpress/wp-content/plugins/$d"
  sudo cp -a "wordpress-package/plugins/$d/." "/opt/bitnami/wordpress/wp-content/plugins/$d/"
done
sudo chown -R daemon:daemon /opt/bitnami/wordpress/wp-content/plugins/mgw-*
```

Also copy MU-plugins when present:

```bash
sudo cp -a wordpress-package/mu-plugins/mgw-*.php /opt/bitnami/wordpress/wp-content/mu-plugins/
sudo chown daemon:daemon /opt/bitnami/wordpress/wp-content/mu-plugins/mgw-*.php
```

### `mgw-image-count` vs legacy single file

If the server still has **`wp-content/plugins/mgw-image-count-plugin.php`** (root-level single file), remove it after the directory plugin is in place so WordPress does not load the plugin twice:

```bash
sudo rm -f /opt/bitnami/wordpress/wp-content/plugins/mgw-image-count-plugin.php
```

Then activate **MGW Product Image Count** from **Plugins** if needed (path: `mgw-image-count/mgw-image-count-plugin.php`).

## 4. PHP-FPM / Apache (optional)

```bash
sudo /opt/bitnami/ctlscript.sh restart php-fpm
```

## 5. Cache

- **Breeze:** WordPress admin → Breeze → purge all caches (or equivalent).  
- **Browser:** hard refresh when verifying CSS/JS.

## 6. Smoke test

- Shop grid and a single product page  
- Cart thumbnail and checkout  
- Any filter/AJAX shop flows you recently changed  

## See also

- [`PATHS.md`](PATHS.md) — canonical locations (WP vs archived static)  
- [`RUNTIME-STACK.md`](RUNTIME-STACK.md) — what else runs on production (not copied from Git)  
- [`DEPLOY-EVERYTHING.md`](DEPLOY-EVERYTHING.md) — cart/checkout/GunTab bootstrap  
