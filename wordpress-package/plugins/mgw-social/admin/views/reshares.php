<?php
if (!defined('ABSPATH')) { exit; }
$pages = MGW_Social_Reshare::get_pages();
$candidates = isset($candidates) ? $candidates : [];
?>
<div class="wrap mgw-social-wrap">
  <h1>Manufacturer Reposts</h1>
  <p>Pull manufacturer/industry <strong>articles</strong> from RSS (or paste an article URL). Each draft is a full caption people can read in the feed, plus an image. Facebook post links are blocked — they can’t show a preview and turn into dead URL posts.</p>

  <?php if (!empty($_GET['mgw_msg'])): ?>
    <div class="notice notice-success is-dismissible"><p><?php echo esc_html(rawurldecode(wp_unslash($_GET['mgw_msg']))); ?></p></div>
  <?php endif; ?>
  <?php if (!empty($_GET['reshare_ok'])): ?>
    <div class="notice notice-success is-dismissible"><p>Reshare draft queued (#<?php echo (int) $_GET['reshare_ok']; ?>). Review it under Week Calendar.</p></div>
  <?php endif; ?>
  <?php if (!empty($_GET['reshare_err'])): ?>
    <div class="notice notice-error is-dismissible"><p><?php echo esc_html(rawurldecode(wp_unslash($_GET['reshare_err']))); ?></p></div>
  <?php endif; ?>
  <?php if (!empty($_GET['pages_saved'])): ?>
    <div class="notice notice-success is-dismissible"><p>Watch list saved.</p></div>
  <?php endif; ?>

  <div class="mgw-actions">
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('mgw_social_action'); ?>
      <input type="hidden" name="action" value="mgw_social_sync_repost" />
      <button type="submit" class="button button-primary">Sync manufacturer RSS inbox</button>
    </form>
  </div>
  <?php if (!empty($repost_synced)): ?>
    <p class="description">Last sync: <?php echo esc_html($repost_synced); ?></p>
  <?php endif; ?>

  <h2>Repost inbox</h2>
  <?php if (empty($candidates)): ?>
    <p>No candidates yet. Click <strong>Sync manufacturer RSS inbox</strong>.</p>
  <?php else: ?>
    <table class="widefat striped" style="max-width:1100px;margin-bottom:2rem;">
      <thead><tr><th>Source</th><th>Title</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($candidates as $c): ?>
        <tr>
          <td><?php echo esc_html($c['source_name']); ?></td>
          <td>
            <a href="<?php echo esc_url($c['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($c['title']); ?></a>
            <?php if (!empty($c['image_url'])): ?><br /><img src="<?php echo esc_url($c['image_url']); ?>" alt="" style="max-width:120px;height:auto;margin-top:6px;" /><?php endif; ?>
          </td>
          <td><?php echo esc_html($c['status']); ?></td>
          <td>
            <?php if ($c['status'] === 'new'): ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
              <?php wp_nonce_field('mgw_social_action'); ?>
              <input type="hidden" name="action" value="mgw_social_queue_candidate" />
              <input type="hidden" name="candidate_id" value="<?php echo (int) $c['id']; ?>" />
              <button type="submit" class="button">Queue to week</button>
            </form>
            <?php else: ?>
              Queued
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <h2>Queue an article URL</h2>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:720px;margin-bottom:2rem;">
    <?php wp_nonce_field('mgw_social_action'); ?>
    <input type="hidden" name="action" value="mgw_social_queue_reshare" />
    <p>
      <label>Manufacturer article / blog URL (not a facebook.com link)<br />
        <input type="url" name="post_url" class="regular-text" style="width:100%" placeholder="https://fnamerica.com/..." required />
      </label>
    </p>
    <p>
      <label>Source name (optional)<br />
        <input type="text" name="source_name" class="regular-text" placeholder="e.g. Daniel Defense" />
      </label>
    </p>
    <p><button type="submit" class="button button-primary">Add reshare draft</button></p>
  </form>

  <h2>Manufacturer pages to watch (manual FB list)</h2>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:720px;">
    <?php wp_nonce_field('mgw_social_action'); ?>
    <input type="hidden" name="action" value="mgw_social_save_watch_pages" />
    <textarea name="watch_pages" rows="10" style="width:100%;font-family:monospace;"><?php
      foreach ($pages as $p) {
          echo esc_textarea(($p['name'] ?? '') . ' | ' . ($p['url'] ?? '')) . "\n";
      }
    ?></textarea>
    <p><button type="submit" class="button">Save watch list</button></p>
  </form>
</div>