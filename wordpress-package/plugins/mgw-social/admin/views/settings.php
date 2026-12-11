<?php
if (!defined('ABSPATH')) {
    exit;
}
$s = is_array($settings) ? $settings : [];
$get = function ($key, $default = '') use ($s) {
    return isset($s[$key]) ? $s[$key] : $default;
};
?>
<div class="wrap mgw-social-wrap">
  <h1>Social Settings</h1>
  <p>Store API keys here, or define constants in <code>wp-config.php</code> (preferred for secrets). See <code>SETUP.md</code> in the plugin folder.</p>

  <?php if (!empty($_GET['settings_saved']) || (!empty($_GET['mgw_msg']) && $_GET['mgw_msg'] === 'settings_saved')): ?>
    <div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>
  <?php endif; ?>
  <?php if (!empty($_GET['meta_ok'])): ?>
    <div class="notice notice-success is-dismissible"><p>Meta connection OK: <?php echo esc_html(rawurldecode(wp_unslash($_GET['meta_ok']))); ?></p></div>
  <?php endif; ?>
  <?php if (!empty($_GET['meta_err'])): ?>
    <div class="notice notice-error is-dismissible"><p>Meta test failed: <?php echo esc_html(rawurldecode(wp_unslash($_GET['meta_err']))); ?></p></div>
  <?php endif; ?>

  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="mgw-settings-grid">
    <?php wp_nonce_field('mgw_social_action'); ?>
    <input type="hidden" name="action" value="mgw_social_save_settings" />

    <h2>Posting cadence</h2>
    <p class="description">Industry guidance for local FFLs is about 3–5 organic feed posts per week. Default is 4 to stay active without feeling spammy.</p>
    <p>
      <label>Posts per week<br />
        <select name="posts_per_week">
          <?php for ($n = 3; $n <= 5; $n++): ?>
            <option value="<?php echo (int) $n; ?>" <?php selected((int) $get('posts_per_week', 4), $n); ?>><?php echo (int) $n; ?> posts / week</option>
          <?php endfor; ?>
        </select>
      </label>
    </p>

    <h2>Caption generation</h2>
    <p class="description">Use <strong>Auto failover</strong> so if OpenAI is out of credit, Gemini (or Anthropic) is tried next. Templates are last resort. Captions aim for polished-but-human local-shop voice.</p>
    <p>
      <label>Provider<br />
        <select name="ai_provider">
          <option value="auto" <?php selected($get('ai_provider', 'auto'), 'auto'); ?>>Auto failover (Gemini → OpenAI → Anthropic)</option>
          <option value="gemini" <?php selected($get('ai_provider', 'auto'), 'gemini'); ?>>Gemini first</option>
          <option value="openai" <?php selected($get('ai_provider', 'auto'), 'openai'); ?>>OpenAI first</option>
          <option value="anthropic" <?php selected($get('ai_provider', 'auto'), 'anthropic'); ?>>Anthropic first</option>
          <option value="templates" <?php selected($get('ai_provider', 'auto'), 'templates'); ?>>Free templates only</option>
        </select>
      </label>
    </p>
    <p>
      <label>OpenAI API key<br />
        <input type="password" name="openai_api_key" value="<?php echo esc_attr($get('openai_api_key')); ?>" autocomplete="off" />
      </label>
    </p>
    <p>
      <label>OpenAI model<br />
        <input type="text" name="openai_model" value="<?php echo esc_attr($get('openai_model', 'gpt-4o-mini')); ?>" />
      </label>
    </p>
    <p>
      <label>Gemini API key (Google AI Studio)<br />
        <input type="password" name="gemini_api_key" value="<?php echo esc_attr($get('gemini_api_key')); ?>" autocomplete="off" />
      </label>
    </p>
    <p>
      <label>Gemini model<br />
        <input type="text" name="gemini_model" value="<?php echo esc_attr($get('gemini_model', 'gemini-flash-lite-latest')); ?>" placeholder="gemini-flash-lite-latest" />
        <span class="description"> Use a model your Google AI Studio key can access. Free-tier keys often work with <code>gemini-flash-lite-latest</code>; paid models need billing.</span>
      </label>
    </p>
    <p>
      <label>Anthropic API key<br />
        <input type="password" name="anthropic_api_key" value="<?php echo esc_attr($get('anthropic_api_key')); ?>" autocomplete="off" />
      </label>
    </p>
    <p>
      <label>Anthropic model<br />
        <input type="text" name="anthropic_model" value="<?php echo esc_attr($get('anthropic_model', 'claude-sonnet-4-20250514')); ?>" />
      </label>
    </p>

    <h2>Meta (Facebook + Instagram)</h2>
    <p>
      <label>Facebook Page ID<br />
        <input type="text" name="meta_page_id" value="<?php echo esc_attr($get('meta_page_id')); ?>" />
      </label>
    </p>
    <p>
      <label>Instagram Business Account ID<br />
        <input type="text" name="meta_ig_user_id" value="<?php echo esc_attr($get('meta_ig_user_id')); ?>" />
      </label>
    </p>
    <p>
      <label>Page access token (long-lived)<br />
        <input type="password" name="meta_page_token" value="<?php echo esc_attr($get('meta_page_token')); ?>" autocomplete="off" />
      </label>
    </p>

    <h2>Lipsey (optional override)</h2>
    <p class="description">Normally discovered from Lipsey’s public site. Only set if sync fails.</p>
    <p>
      <label>CMS API token override<br />
        <input type="password" name="lipsey_cms_token" value="<?php echo esc_attr($get('lipsey_cms_token')); ?>" autocomplete="off" />
      </label>
    </p>

    <p><button type="submit" class="button button-primary">Save settings</button></p>
  </form>

  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:12px;">
    <?php wp_nonce_field('mgw_social_action'); ?>
    <input type="hidden" name="action" value="mgw_social_test_meta" />
    <button type="submit" class="button">Test Meta connection</button>
  </form>
</div>
