<?php
if (!defined('ABSPATH')) {
    exit;
}
$tz = mgw_social_timezone();
$default_day = (new DateTime('now', $tz))->format('Y-m-d');
?>
<div class="wrap mgw-social-wrap">
  <h1>Lipsey Consumer Promotions</h1>
  <p>Synced from <a href="https://www.lipseys.com/consumerpromotions" target="_blank" rel="noopener">lipseys.com/consumerpromotions</a>. Use <strong>Add to planner</strong> to draft one promo into the calendar (manual — not auto-injected into approved weeks).</p>

  <?php if (!empty($_GET['lipsey_ok'])): ?>
    <div class="notice notice-success is-dismissible"><p>Synced <?php echo (int) ($_GET['upserted'] ?? 0); ?> promotions.</p></div>
  <?php endif; ?>
  <?php if (!empty($_GET['lipsey_err'])): ?>
    <div class="notice notice-error is-dismissible"><p><?php echo esc_html(rawurldecode(wp_unslash($_GET['lipsey_err']))); ?></p></div>
  <?php endif; ?>

  <div class="mgw-actions">
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('mgw_social_action'); ?>
      <input type="hidden" name="action" value="mgw_social_sync_lipsey" />
      <button type="submit" class="button button-primary">Sync Lipsey now</button>
    </form>
    <p class="description">Last sync: <?php echo $last ? esc_html($last) : 'never'; ?></p>
  </div>

  <?php if (empty($promos)): ?>
    <p>No active promotions stored yet. Click <strong>Sync Lipsey now</strong>.</p>
  <?php else: ?>
    <table class="widefat striped mgw-promo-table">
      <thead>
        <tr>
          <th>Image</th>
          <th>Manufacturer</th>
          <th>Title</th>
          <th>Ends</th>
          <th>Add to planner</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($promos as $p): ?>
          <tr>
            <td><?php if ($p['image_url']): ?><img src="<?php echo esc_url($p['image_url']); ?>" alt="" /><?php endif; ?></td>
            <td><?php echo esc_html($p['manufacturer']); ?></td>
            <td><?php echo esc_html($p['title']); ?></td>
            <td><?php echo esc_html($p['end_date']); ?></td>
            <td>
              <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="mgw-promo-add-form">
                <?php wp_nonce_field('mgw_social_action'); ?>
                <input type="hidden" name="action" value="mgw_social_add_lipsey_planner" />
                <input type="hidden" name="promo_id" value="<?php echo (int) $p['id']; ?>" />
                <label class="screen-reader-text" for="mgw-promo-day-<?php echo (int) $p['id']; ?>">Day</label>
                <input type="date" id="mgw-promo-day-<?php echo (int) $p['id']; ?>" name="compose_day" value="<?php echo esc_attr($default_day); ?>" required />
                <label class="screen-reader-text" for="mgw-promo-time-<?php echo (int) $p['id']; ?>">Time</label>
                <input type="datetime-local" id="mgw-promo-time-<?php echo (int) $p['id']; ?>" name="scheduled_local" value="" title="Optional — defaults to noon" />
                <button type="submit" class="button button-small">Add to planner</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
