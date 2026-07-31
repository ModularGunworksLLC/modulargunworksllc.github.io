# Canonical paths (WordPress on Lightsail)

**Live storefront:** [https://www.modulargunworks.com](https://www.modulargunworks.com) on AWS Lightsail (Bitnami WordPress).

This repo is **not** a static website. The old GitHub Pages HTML storefront is archived under [`legacy/github-pages-static/`](../legacy/github-pages-static/) and must **never** be deployed as the shop.

## Source of truth

| Role | Location |
|------|----------|
| **Production code (running site)** | Lightsail WordPress under `/opt/bitnami/wordpress/` |
| **Version control** | This GitHub repo → `wordpress-package/` |
| **Customer URL** | `https://www.modulargunworks.com` (DNS → Lightsail) |

Prefer editing in Git, then deploy. If you hotfix on the server, run [`scripts/sync-live-to-repo.sh`](scripts/sync-live-to-repo.sh) the same day and push.

## Server ↔ repo map

Use **`/opt/bitnami/wordpress`** everywhere (scripts, docs, muscle memory). On many Bitnami images `/bitnami/wordpress` is only a symlink to the same tree — do not document both as if they were different apps.

| Production (Lightsail) | This repo |
|------------------------|-----------|
| `/opt/bitnami/wordpress/wp-content/themes/modulargunworks/` | `wordpress-package/modulargunworks/` |
| `/opt/bitnami/wordpress/wp-content/plugins/mgw-*` | `wordpress-package/plugins/mgw-*` |
| `/opt/bitnami/wordpress/wp-content/mu-plugins/mgw-*.php` | `wordpress-package/mu-plugins/` |
| Clone of this repo (optional) | `~/modulargunworksllc.github.io` |

## Not used for the live shop

| Path / host | What it is |
|-------------|------------|
| `legacy/github-pages-static/` | Archived pre-WP HTML — history only |
| Branch `archive/github-pages-static` | Snapshot before WordPress-first layout |
| `docs/` and root `index.html` | GitHub Pages **redirect stub** → live WordPress |
| `https://modulargunworksllc.github.io` | Must only redirect; never a second storefront |

## Deploy / sync checklists

- Git → live: [`DEPLOY-FROM-GIT.md`](DEPLOY-FROM-GIT.md)
- Live → Git: [`SYNC-LIVE-TO-GITHUB.md`](SYNC-LIVE-TO-GITHUB.md)
