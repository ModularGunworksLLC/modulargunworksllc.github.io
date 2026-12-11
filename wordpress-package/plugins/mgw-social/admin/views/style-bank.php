<?php
if (!defined('ABSPATH')) { exit; }
?>
<div class="wrap mgw-social-wrap">
  <h1>Style Bank</h1>
  <p>Gold examples teach the AI voice. Paste posts you like, sync industry RSS excerpts, and rebuild the voice card. Active examples: <strong><?php echo (int) $count; ?></strong></p>

  <?php if (!empty($_GET['mgw_msg'])): ?>
    <div class="notice notice-success is-dismissible"><p><?php echo esc_html(rawurldecode(wp_unslash($_GET['mgw_msg']))); ?></p></div>
  <?php endif; ?>
  <?php if (!empty($_GET['mgw_msg']) && $_GET['mgw_msg'] === 'style_updated'): ?>
    <div class="notice notice-success is-dismissible"><p>Style example updated.</p></div>
  <?php endif; ?>

  <div class="mgw-actions">
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('mgw_social_action'); ?>
      <input type="hidden" name="action" value="mgw_social_sync_style" />
      <button type="submit" class="button button-primary">Sync RSS + IG captions</button>
    </form>
  </div>

  <h2>Paste a gold example</h2>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:720px;margin-bottom:2rem;">
    <?php wp_nonce_field('mgw_social_action'); ?>
    <input type="hidden" name="action" value="mgw_social_save_style_example" />
    <p>
      <label>Caption / post text<br />
        <textarea name="style_body" rows="6" style="width:100%" required></textarea>
      </label>
    </p>
    <p>
      <label>Hook type
        <select name="hook_type">
          <option value="local">local</option>
          <option value="promo">promo</option>
          <option value="education">education</option>
          <option value="humor">humor</option>
          <option value="ffl">ffl</option>
          <option value="brand">brand</option>
        </select>
      </label>
      &nbsp;
      <label><input type="checkbox" name="is_gold" value="1" checked /> Mark as gold</label>
    </p>
    <p><button type="submit" class="button button-primary">Save example</button></p>
  </form>

  <h2>Voice card</h2>
  <pre style="white-space:pre-wrap;background:#fff;border:1px solid #ccd0d4;padding:12px;max-width:900px;"><?php echo esc_html($voice); ?></pre>

  <h2>Examples</h2>
  <table class="widefat striped" style="max-width:1100px;">
    <thead><tr><th>ID</th><th>Source</th><th>Hook</th><th>Gold</th><th>Active</th><th>Body</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ((array) $examples as $ex): ?>
      <tr>
        <td><?php echo (int) $ex['id']; ?></td>
        <td><?php echo esc_html($ex['source'] . ' / ' . $ex['author']); ?></td>
        <td><?php echo esc_html($ex['hook_type']); ?></td>
        <td><?php echo !empty($ex['is_gold']) ? 'yes' : ''; ?></td>
        <td><?php echo !empty($ex['is_active']) ? 'yes' : 'no'; ?></td>
        <td><?php echo esc_html(wp_html_excerpt($ex['body'], 140)); ?></td>
        <td>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
            <?php wp_nonce_field('mgw_social_action'); ?>
            <input type="hidden" name="action" value="mgw_social_style_toggle" />
            <input type="hidden" name="example_id" value="<?php echo (int) $ex['id']; ?>" />
            <?php if (!empty($ex['is_active'])): ?>
              <button class="button" name="style_action" value="deactivate">Off</button>
            <?php else: ?>
              <button class="button" name="style_action" value="activate">On</button>
            <?php endif; ?>
            <?php if (empty($ex['is_gold'])): ?>
              <button class="button" name="style_action" value="gold">Gold</button>
            <?php else: ?>
              <button class="button" name="style_action" value="ungold">Un-gold</button>
            <?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>