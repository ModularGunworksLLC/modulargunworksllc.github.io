# GitHub Pages stub (`/docs`)

This folder is **only** a redirect to the live WordPress store. It is not the shop and must not contain a static product site.

The same redirect also exists at the repo root [`../index.html`](../index.html) so a Pages source of **`/`** or **`/docs`** both send visitors to WordPress.

## Configure on GitHub

1. Repo **Settings → Pages**
2. **Build and deployment → Source:** Deploy from a branch
3. Branch: **`main`** / folder: **`/docs`** (preferred) or **`/`** (root `index.html`)

## Contents

- **`index.html`** — Redirects to [https://www.modulargunworks.com](https://www.modulargunworks.com)

## Custom domain

DNS for **modulargunworks.com** / **www** must point at **Lightsail WordPress**, not GitHub Pages. The old [`CNAME`](../legacy/github-pages-static/CNAME) under the archived static site is historical only.

See [`../wordpress-package/PATHS.md`](../wordpress-package/PATHS.md).
