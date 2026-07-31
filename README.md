# Modular Gun Works — WordPress source (GitHub)

This repository is the **version-controlled source** for the **custom WordPress theme and Modular Gun Works (MGW) plugins** used on **AWS Lightsail**.

**Live storefront (only):** [https://www.modulargunworks.com](https://www.modulargunworks.com)

This is **not** a static GitHub Pages shop. The pre-WordPress HTML site is archived under `legacy/` and must not be treated as deployable storefront code. Path map: [`wordpress-package/PATHS.md`](wordpress-package/PATHS.md).

## Where everything lives

| Path | Purpose |
|------|---------|
| **[`wordpress-package/modulargunworks/`](wordpress-package/modulargunworks/)** | Active **`modulargunworks` theme** → `/opt/bitnami/wordpress/wp-content/themes/modulargunworks/` |
| **[`wordpress-package/plugins/`](wordpress-package/plugins/)** | Custom plugins (`mgw-*`) → `wp-content/plugins/` |
| **[`wordpress-package/mu-plugins/`](wordpress-package/mu-plugins/)** | MU-plugins → `wp-content/mu-plugins/` |
| **[`wordpress-package/PATHS.md`](wordpress-package/PATHS.md)** | **Canonical** server/repo/URL map (read this first) |
| **[`wordpress-package/*.md`](wordpress-package/)** + scripts | Deploy notes, audits, maintenance scripts |
| **[`legacy/github-pages-static/`](legacy/github-pages-static/)** | **Archived** pre-WordPress HTML — do not deploy |
| **[`docs/`](docs/)** + root [`index.html`](index.html) | GitHub Pages **redirect stubs** only → live WordPress |

## Quick links

- Paths (WP vs archived static): [`wordpress-package/PATHS.md`](wordpress-package/PATHS.md)
- Deploy from Git: [`wordpress-package/DEPLOY-FROM-GIT.md`](wordpress-package/DEPLOY-FROM-GIT.md)
- Sync live → Git: [`wordpress-package/SYNC-LIVE-TO-GITHUB.md`](wordpress-package/SYNC-LIVE-TO-GITHUB.md)
- Cart/checkout/GunTab: [`wordpress-package/DEPLOY-EVERYTHING.md`](wordpress-package/DEPLOY-EVERYTHING.md)
- Production plugin reference: [`wordpress-package/RUNTIME-STACK.md`](wordpress-package/RUNTIME-STACK.md)

## What is *not* in this repo

- WordPress core, `wp-config.php` secrets, database dumps  
- `wp-content/uploads/`  
- Third-party plugins (WooCommerce, Breeze, etc.) — install and upgrade on the server; versions are summarized in **RUNTIME-STACK.md**

## Archived static site

The old HTML storefront lived at the root of this repo / GitHub Pages before the WordPress migration. It is preserved only in **`legacy/github-pages-static/`** and on branch **`archive/github-pages-static`**. See [`legacy/README.md`](legacy/README.md).

## GitHub Pages (optional stub)

If Pages is enabled for this repo, it must only **redirect** to WordPress:

1. **Settings → Pages → Source:** Deploy from branch **`main`**
2. Prefer folder **`/docs`**, or keep root **`index.html`** (both redirect to `www.modulargunworks.com`)
3. Do **not** point a shop custom domain at GitHub Pages — DNS for `modulargunworks.com` stays on Lightsail

## Push from this clone (Lightsail)

This repo’s `origin` may use the SSH host alias **`github-modulargunworks`** (see `~/.ssh/config`) with a **deploy key** at `~/.ssh/modulargunworks_github`. On GitHub: **Repo → Settings → Deploy keys → Add deploy key**, paste the contents of **`~/.ssh/modulargunworks_github.pub`**, and enable **Allow write access**. Then:

```bash
cd ~/modulargunworksllc.github.io
git push origin main
```

If you use HTTPS instead, set `origin` to  
`https://github.com/ModularGunworksLLC/modulargunworksllc.github.io.git` and authenticate with a **personal access token** (classic: `repo` scope).

## Workflow

1. Change theme/plugins under **`wordpress-package/`**, commit, push `main`.  
2. Deploy to Lightsail per **DEPLOY-FROM-GIT.md** (hotfixes on the server should be **back-ported** the same day via **SYNC-LIVE-TO-GITHUB.md**).  
3. Purge caching (Breeze or CDN) after deploy when templates or assets change.
