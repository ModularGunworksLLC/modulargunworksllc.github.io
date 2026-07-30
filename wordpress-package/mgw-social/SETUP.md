# MGW Social — Setup Checklist

Custom WordPress plugin for Modular Gunworks. No paid social SaaS.

## Install on Lightsail

1. Deploy `wordpress-package/mgw-social` to:
   `/opt/bitnami/wordpress/wp-content/plugins/mgw-social`
2. In WP Admin → **Plugins**, activate **MGW Social**.
3. Open **Social** in the left admin menu.

GitHub Actions: push changes under `wordpress-package/mgw-social/**` (see deploy workflow), or use `deploy-to-lightsail.ps1`.

## Recommended secrets in `wp-config.php`

Above the “That’s all, stop editing!” line:

```php
define('MGW_SOCIAL_OPENAI_API_KEY', 'sk-...');
define('MGW_SOCIAL_AI_PROVIDER', 'openai'); // or anthropic
define('MGW_SOCIAL_META_PAGE_ID', 'your-page-id');
define('MGW_SOCIAL_META_IG_USER_ID', 'your-ig-business-id');
define('MGW_SOCIAL_META_PAGE_TOKEN', 'your-long-lived-page-token');
```

You can also enter these under **Social → Settings**.

### If secrets were exposed (`wp option list`, logs, chat)

Treat printed tokens as compromised:

1. **OpenAI** — [API keys](https://platform.openai.com/api-keys): revoke the old key; create a new one; update `MGW_SOCIAL_OPENAI_API_KEY` (and Desk `.env` if used there).
2. **Gemini / Anthropic** — same: revoke + replace in `wp-config.php` / Social → Settings.
3. **Meta** — Meta for Developers: invalidate the old Page access token; mint a new long-lived token; update `MGW_SOCIAL_META_PAGE_TOKEN`.
4. Prefer **`wp-config.php` defines** over storing raw keys in the `mgw_social_settings` option (so `wp option list` cannot dump them).
5. In WP Admin → Social → Settings, clear any leftover pasted keys after moving to `wp-config.php`.

## Connect Facebook + Instagram (one-time)

1. Confirm Instagram is a **Business/Creator** account linked to your Facebook Page.
2. Go to [Meta for Developers](https://developers.facebook.com/) → create an app (Business type).
3. Add **Facebook Login** / Graph API products as needed for Page posting.
4. Generate a **Page access token** with permissions such as:
   - `pages_show_list`
   - `pages_manage_posts`
   - `pages_read_engagement`
   - `instagram_basic`
   - `instagram_content_publish`
5. Exchange for a **long-lived** token.
6. Paste Page ID, Instagram Business Account ID, and token into Social → Settings.
7. Click **Test Meta connection**.

### Finding IDs

- Page ID: Page → About, or Graph API `me/accounts`.
- IG Business ID: Graph `/{page-id}?fields=instagram_business_account`.

## Weekly workflow

1. **Social → Lipsey Promos → Sync Lipsey now** (also runs daily on cron).
2. **Social → Week Calendar → Generate next week (AI)**.
3. Review captions; **Approve** or **Approve all drafts**.
4. Cron posts approved items at peak times (12:00 / 19:00 America/Chicago).
5. Optional: **Run publish now** to flush any due scheduled posts immediately.

## Notes

- Organic feed posts only (not paid Meta ads).
- Instagram posts require an image URL.
- Without an AI key, the plugin still generates template captions so you can test the queue.
- Lipsey sync uses their public consumer-promotions CMS (customer offers, not dealer nets).
