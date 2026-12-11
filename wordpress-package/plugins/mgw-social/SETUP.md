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
define('MGW_SOCIAL_AI_PROVIDER', 'openai'); // or anthropic / gemini / auto
define('MGW_SOCIAL_META_PAGE_ID', 'your-page-id');
define('MGW_SOCIAL_META_IG_USER_ID', 'your-ig-business-id');
define('MGW_SOCIAL_META_PAGE_TOKEN', 'your-long-lived-page-token');
```

You can also enter these under **Social → Settings**.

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

Default cadence is **4 organic posts/week** (setting: 3–5 under Social → Settings).

Typical mix:

- Tue — education or FFL / transfer help
- Wed evening — soft catalog / new arrival storytelling
- Fri — local community / brand
- Sat — Lipsey consumer promo **or** industry reshare (alternating weeks)

Steps:

1. **Social → Lipsey Promos → Sync Lipsey now** (also runs daily on cron). Use **Add to planner** on any promo for a one-off draft (uses the promo image when available).
2. **Social → Planner → Generate next week** (fills the next empty Mon–Sun week), or **Add post** for a single mid-week draft (topic preset, custom topic, Lipsey, article URL, or blank).
3. Review that week only (use Previous / This week / Next). Rejected posts stay hidden. Same-hour conflicts show a red mark on tiles and a warning in the editor.
4. Edit captions/time/image as needed; **Approve** or **Approve all drafts this week**. Drafts never publish until approved.
5. **Lock** polished drafts so regenerate will not overwrite them. **Duplicate** copies a post to another time (+1 hour by default).
6. To refresh AI drafts: **Regenerate this week’s drafts**, or the day **↻** control for one day only (unlocked drafts only; locked + scheduled stay).
7. Cron publishes approved (`scheduled`) items at their Central Time slots; publish runner checks every 15 minutes.
8. Optional: **Run publish now** to flush any due scheduled posts immediately.

## Notes

- Organic feed posts only (not paid Meta ads).
- Captions aim for polished-but-human local-shop voice; avoid hard buy-now / price language.
- Instagram posts require an image URL.
- Without an AI key, the plugin still generates template captions so you can test the queue.
- Lipsey sync uses their public consumer-promotions CMS (customer offers, not dealer nets).
