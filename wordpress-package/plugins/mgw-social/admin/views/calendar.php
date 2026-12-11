<?php
if (!defined('ABSPATH')) {
    exit;
}
$week_key = $week_monday->format('Y-m-d');
$sunday_key = $week_sunday->format('Y-m-d');
$month_key = $month_start->format('Y-m');
$ppw = MGW_Social_Content_Engine::posts_per_week();
$base_url = admin_url('admin.php?page=mgw-social');
$nav_base = [
    'page' => 'mgw-social',
    'view' => $view,
];
$has_posts = !empty($rows);
$selected_id = isset($selected_id) ? (int) $selected_id : 0;
$open_compose = !empty($open_compose);
$hour_conflicts = isset($hour_conflicts) && is_array($hour_conflicts) ? $hour_conflicts : [];
$topic_presets = isset($topic_presets) && is_array($topic_presets) ? $topic_presets : MGW_Social_Composer::topic_presets();
$lipsey_promos = isset($lipsey_promos) && is_array($lipsey_promos) ? $lipsey_promos : [];
$compose_default_day = isset($compose_default_day) ? $compose_default_day : (new DateTime('now', mgw_social_timezone()))->format('Y-m-d');

$planner_title = $view === 'month'
    ? $month_start->format('F Y')
    : $week_sunday->format('F Y');

$planner_hiddens = static function () use ($view, $sunday_key, $month_key) {
    echo '<input type="hidden" name="planner_view" value="' . esc_attr($view) . '" />';
    echo '<input type="hidden" name="planner_week" value="' . esc_attr($sunday_key) . '" />';
    echo '<input type="hidden" name="planner_month" value="' . esc_attr($month_key) . '" />';
};
?>
<div class="wrap mgw-social-wrap mgw-planner">
  <div class="mgw-planner-hero">
    <div>
      <h1>Planner</h1>
      <p class="mgw-planner-sub">Plan your marketing calendar by creating, scheduling, and managing your content. About <?php echo (int) $ppw; ?> posts/week, with 2 style options (A/B) on each posting day so you can pick the better one. Add one-offs anytime without regenerating the whole week.</p>
    </div>
    <div class="mgw-planner-hero-actions">
      <button type="button" class="button button-primary" data-mgw-open-compose="1">Add post</button>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field('mgw_social_action'); ?>
        <input type="hidden" name="action" value="mgw_social_generate_week" />
        <?php $planner_hiddens(); ?>
        <button type="submit" class="button">Generate next week</button>
      </form>
    </div>
  </div>

  <?php if (!empty($_GET['mgw_msg'])): ?>
    <?php
    $raw_msg = rawurldecode(wp_unslash($_GET['mgw_msg']));
    $friendly = [
      'approved_all' => 'Approved all drafts for this week (A and B).',
      'queue_updated' => 'Post updated.',
      'missing_id' => 'Missing post id.',
      'locked' => 'Post locked — regenerate day/week will leave it alone.',
      'unlocked' => 'Post unlocked.',
      'duplicated' => 'Duplicated as a new draft.',
    ];
    $display = isset($friendly[$raw_msg]) ? $friendly[$raw_msg] : $raw_msg;
    ?>
    <div class="notice notice-success is-dismissible"><p><?php echo esc_html($display); ?></p></div>
  <?php endif; ?>

  <?php if (isset($_GET['gen_created']) || isset($_GET['gen_updated'])): ?>
    <?php
    $gc = (int) ($_GET['gen_created'] ?? 0);
    $gu = (int) ($_GET['gen_updated'] ?? 0);
    $gs = (int) ($_GET['gen_skipped'] ?? 0);
    $gw = !empty($_GET['gen_week']) ? sanitize_text_field(wp_unslash($_GET['gen_week'])) : $week_key;
    $parts = [];
    if ($gc) {
        $parts[] = sprintf('%d created', $gc);
    }
    if ($gu) {
        $parts[] = sprintf('%d updated', $gu);
    }
    if ($gs) {
        $parts[] = sprintf('%d skipped (locked or already scheduled)', $gs);
    }
    if (empty($parts) && empty($_GET['gen_err'])) {
        $parts[] = 'no new drafts';
    }
    ?>
    <?php if (!empty($parts)): ?>
      <div class="notice notice-success is-dismissible">
        <p>
          Week of <?php echo esc_html(date_i18n('M j, Y', strtotime($gw))); ?>:
          <?php echo esc_html(implode(', ', $parts)); ?>.
        </p>
      </div>
    <?php endif; ?>
  <?php endif; ?>

  <?php if (!empty($_GET['gen_warn'])): ?>
    <div class="notice notice-warning is-dismissible"><p><?php echo esc_html(rawurldecode(wp_unslash($_GET['gen_warn']))); ?></p></div>
  <?php endif; ?>
  <?php if (!empty($_GET['gen_err'])): ?>
    <div class="notice notice-error is-dismissible"><p><?php echo esc_html(rawurldecode(wp_unslash($_GET['gen_err']))); ?></p></div>
  <?php endif; ?>
  <?php if (isset($_GET['pub_count'])): ?>
    <div class="notice notice-info is-dismissible"><p>Publish tick ran for <?php echo (int) $_GET['pub_count']; ?> due post(s).</p></div>
  <?php endif; ?>

  <div class="mgw-planner-toolbar">
    <div class="mgw-view-toggle" role="tablist">
      <a class="mgw-view-btn<?php echo $view === 'week' ? ' is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array_merge($nav_base, ['view' => 'week', 'week' => $sunday_key]), admin_url('admin.php'))); ?>">Week</a>
      <a class="mgw-view-btn<?php echo $view === 'month' ? ' is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array_merge($nav_base, ['view' => 'month', 'month' => $month_key]), admin_url('admin.php'))); ?>">Month</a>
    </div>

    <div class="mgw-planner-nav">
      <?php if ($view === 'month'): ?>
        <a class="button" href="<?php echo esc_url(add_query_arg(array_merge($nav_base, ['month' => $prev_month->format('Y-m')]), admin_url('admin.php'))); ?>" aria-label="Previous month">&lsaquo;</a>
        <a class="button" href="<?php echo esc_url(add_query_arg(array_merge($nav_base, ['month' => $today->format('Y-m')]), admin_url('admin.php'))); ?>">Today</a>
        <a class="button" href="<?php echo esc_url(add_query_arg(array_merge($nav_base, ['month' => $next_month->format('Y-m')]), admin_url('admin.php'))); ?>" aria-label="Next month">&rsaquo;</a>
      <?php else: ?>
        <a class="button" href="<?php echo esc_url(add_query_arg(array_merge($nav_base, ['week' => $prev_week->format('Y-m-d')]), admin_url('admin.php'))); ?>" aria-label="Previous week">&lsaquo;</a>
        <a class="button" href="<?php echo esc_url(add_query_arg(array_merge($nav_base, ['week' => $this_week_sunday->format('Y-m-d')]), admin_url('admin.php'))); ?>">Today</a>
        <a class="button" href="<?php echo esc_url(add_query_arg(array_merge($nav_base, ['week' => $next_week->format('Y-m-d')]), admin_url('admin.php'))); ?>" aria-label="Next week">&rsaquo;</a>
      <?php endif; ?>
      <h2 class="mgw-planner-month-label"><?php echo esc_html($planner_title); ?></h2>
    </div>

    <div class="mgw-planner-stats mgw-meta">
      <?php echo (int) $status_counts['draft']; ?> draft
      · <?php echo (int) $status_counts['scheduled']; ?> scheduled
      · <?php echo (int) $status_counts['published']; ?> published
      <?php if ($rejected_count): ?>
        · <?php echo (int) $rejected_count; ?> rejected (hidden)
      <?php endif; ?>
    </div>
  </div>

  <div class="mgw-actions">
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('mgw_social_action'); ?>
      <input type="hidden" name="action" value="mgw_social_regenerate_week" />
      <input type="hidden" name="week_start" value="<?php echo esc_attr($week_key); ?>" />
      <?php $planner_hiddens(); ?>
      <button type="submit" class="button" onclick="return confirm('Replace unlocked draft posts for this week only? Locked and approved/scheduled posts stay.');">Regenerate this week’s drafts</button>
    </form>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('mgw_social_action'); ?>
      <input type="hidden" name="action" value="mgw_social_queue_action" />
      <input type="hidden" name="queue_action" value="approve_all" />
      <input type="hidden" name="week_start" value="<?php echo esc_attr($week_key); ?>" />
      <?php $planner_hiddens(); ?>
      <button type="submit" class="button" onclick="return confirm('Approve ALL drafts this week, including Option A and B? Change times first if you want them spaced out.');">Approve all drafts this week</button>
    </form>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('mgw_social_action'); ?>
      <input type="hidden" name="action" value="mgw_social_sync_industry" />
      <input type="hidden" name="week_start" value="<?php echo esc_attr($week_key); ?>" />
      <?php $planner_hiddens(); ?>
      <button type="submit" class="button">Sync industry photos</button>
    </form>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('mgw_social_action'); ?>
      <input type="hidden" name="action" value="mgw_social_publish_now" />
      <input type="hidden" name="week_start" value="<?php echo esc_attr($week_key); ?>" />
      <?php $planner_hiddens(); ?>
      <button type="submit" class="button">Run publish now</button>
    </form>
  </div>

  <?php if ($view === 'week'): ?>
    <div class="mgw-fb-calendar mgw-fb-week" role="grid" aria-label="Week planner">
      <?php foreach ($by_day as $day): ?>
        <div class="mgw-fb-day<?php echo !empty($day['is_today']) ? ' is-today' : ''; ?>" role="gridcell">
          <div class="mgw-fb-day-head">
            <span class="mgw-fb-dow"><?php echo esc_html($day['dow']); ?></span>
            <span class="mgw-fb-daynum"><?php echo esc_html($day['daynum']); ?></span>
            <span class="mgw-fb-day-tools">
              <button type="button" class="mgw-day-tool" data-mgw-open-compose="1" data-compose-day="<?php echo esc_attr($day['key']); ?>" title="Add post this day">+</button>
              <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="mgw-day-regen-form">
                <?php wp_nonce_field('mgw_social_action'); ?>
                <input type="hidden" name="action" value="mgw_social_regenerate_day" />
                <input type="hidden" name="day" value="<?php echo esc_attr($day['key']); ?>" />
                <?php $planner_hiddens(); ?>
                <button type="submit" class="mgw-day-tool" title="Regenerate this day" onclick="return confirm('Replace unlocked drafts on <?php echo esc_js($day['label']); ?> only? Locked and scheduled posts stay.');">↻</button>
              </form>
            </span>
          </div>
          <div class="mgw-fb-day-body">
            <?php if (empty($day['rows'])): ?>
              <button type="button" class="mgw-fb-empty-slot" data-mgw-open-compose="1" data-compose-day="<?php echo esc_attr($day['key']); ?>">Add post</button>
            <?php else: ?>
              <?php foreach ($day['rows'] as $row): ?>
                <?php
                $pid = (int) $row['id'];
                $active = $selected_id === $pid;
                $tile_url = add_query_arg(
                    [
                        'page' => 'mgw-social',
                        'view' => 'week',
                        'week' => $sunday_key,
                        'post_id' => $pid,
                    ],
                    admin_url('admin.php')
                );
                $locked = !empty($row['is_locked']);
                $conflict = false;
                try {
                    $cdt = new DateTime($row['scheduled_at'], new DateTimeZone('UTC'));
                    $cdt->setTimezone(mgw_social_timezone());
                    $ckey = $cdt->format('Y-m-d|G');
                    $conflict = isset($hour_conflicts[$ckey]);
                } catch (Exception $e) {
                    $conflict = false;
                }
                ?>
                <a
                  class="mgw-fb-post status-<?php echo esc_attr($row['status']); ?><?php echo $active ? ' is-active' : ''; ?><?php echo $locked ? ' is-locked' : ''; ?><?php echo $conflict ? ' has-conflict' : ''; ?>"
                  href="<?php echo esc_url($tile_url); ?>"
                  data-post-id="<?php echo $pid; ?>"
                  data-mgw-open-post="1"
                >
                  <span class="mgw-fb-time">
                    <?php echo esc_html($row['_local_time'] ?? ''); ?>
                    <?php echo MGW_Social_Admin::choice_badge($row['source_ref'] ?? ''); ?>
                    <?php if ($locked): ?><span class="mgw-lock-badge" title="Locked">Lock</span><?php endif; ?>
                    <?php if ($conflict): ?><span class="mgw-conflict-badge" title="Same-hour conflict">!</span><?php endif; ?>
                  </span>
                  <?php if (!empty($row['image_url'])): ?>
                    <span class="mgw-fb-thumb" style="background-image:url('<?php echo esc_url($row['image_url']); ?>')">
                      <span class="mgw-fb-stack" aria-hidden="true"></span>
                    </span>
                  <?php else: ?>
                    <span class="mgw-fb-thumb mgw-fb-thumb-empty">
                      <span class="mgw-fb-stack" aria-hidden="true"></span>
                    </span>
                  <?php endif; ?>
                  <span class="mgw-fb-snippet"><?php echo esc_html(wp_trim_words(wp_strip_all_tags((string) $row['caption']), 10, '…')); ?></span>
                  <span class="mgw-fb-post-foot">
                    <span class="mgw-badge <?php echo esc_attr($row['status']); ?>"><?php echo esc_html($row['status']); ?></span>
                    <span class="mgw-plat-row"><?php echo MGW_Social_Admin::platform_icons($row['_platforms'] ?? []); ?></span>
                  </span>
                </a>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="mgw-fb-month">
      <div class="mgw-fb-month-head">
        <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $dow): ?>
          <div><?php echo esc_html($dow); ?></div>
        <?php endforeach; ?>
      </div>
      <div class="mgw-fb-month-grid">
        <?php foreach ($by_day as $day): ?>
          <div class="mgw-fb-month-cell<?php echo empty($day['in_month']) ? ' is-outside' : ''; ?><?php echo !empty($day['is_today']) ? ' is-today' : ''; ?>">
            <div class="mgw-fb-month-date">
              <?php echo esc_html($day['daynum']); ?>
              <?php if (!empty($day['in_month'])): ?>
                <button type="button" class="mgw-day-tool mgw-month-add" data-mgw-open-compose="1" data-compose-day="<?php echo esc_attr($day['key']); ?>" title="Add post">+</button>
              <?php endif; ?>
            </div>
            <div class="mgw-fb-month-items">
              <?php foreach ($day['rows'] as $row): ?>
                <?php
                $pid = (int) $row['id'];
                $tile_url = add_query_arg(
                    [
                        'page' => 'mgw-social',
                        'view' => 'month',
                        'month' => $month_key,
                        'post_id' => $pid,
                    ],
                    admin_url('admin.php')
                );
                $pill_class = 'mgw-pill status-' . $row['status'];
                if ($row['status'] === 'draft') {
                    $pill_class .= ' is-draft';
                }
                if (!empty($row['is_locked'])) {
                    $pill_class .= ' is-locked';
                }
                ?>
                <a class="<?php echo esc_attr($pill_class); ?>" href="<?php echo esc_url($tile_url); ?>" data-mgw-open-post="1">
                  <span class="mgw-pill-time">
                    <?php echo esc_html($row['_local_time'] ?? ''); ?>
                    <?php echo MGW_Social_Admin::choice_badge($row['source_ref'] ?? ''); ?>
                    <?php if (!empty($row['is_locked'])): ?><span class="mgw-lock-badge">Lock</span><?php endif; ?>
                  </span>
                  <span class="mgw-plat-row"><?php echo MGW_Social_Admin::platform_icons($row['_platforms'] ?? []); ?></span>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <?php if (!$has_posts): ?>
    <p class="mgw-empty-week">
      No posts in this <?php echo esc_html($view); ?>.
      Click <strong>Add post</strong> for a one-off, or <strong>Generate next week</strong> for a full week of drafts.
    </p>
  <?php endif; ?>

  <div class="mgw-fb-modal<?php echo $open_compose ? ' is-open' : ''; ?>" id="mgw-compose-modal" aria-hidden="<?php echo $open_compose ? 'false' : 'true'; ?>">
    <div class="mgw-fb-modal-backdrop" data-mgw-close-compose="1"></div>
    <div class="mgw-fb-modal-dialog mgw-card mgw-compose-dialog" role="dialog" aria-modal="true" aria-labelledby="mgw-compose-title">
      <button type="button" class="mgw-fb-modal-close" data-mgw-close-compose="1" aria-label="Close">&times;</button>
      <h2 id="mgw-compose-title">Add post</h2>
      <p class="description">Creates one draft for the day you pick. Edit caption/image/time, then approve when ready — nothing publishes until you approve.</p>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="mgw-compose-form">
        <?php wp_nonce_field('mgw_social_action'); ?>
        <input type="hidden" name="action" value="mgw_social_compose_post" />
        <?php $planner_hiddens(); ?>

        <p class="mgw-compose-row">
          <label>Day<br />
            <input type="date" name="compose_day" id="mgw-compose-day" value="<?php echo esc_attr($compose_default_day); ?>" required />
          </label>
          <label>Time <span class="description">(Central — optional)</span><br />
            <input type="datetime-local" name="scheduled_local" id="mgw-compose-time" value="" />
          </label>
        </p>
        <p class="description">Leave time blank to default to noon that day. Still stays a draft until you approve (won’t publish on its own).</p>

        <fieldset class="mgw-compose-modes">
          <legend>What to draft</legend>
          <label><input type="radio" name="compose_mode" value="preset" checked /> Topic preset</label>
          <label><input type="radio" name="compose_mode" value="topic" /> Custom topic</label>
          <label><input type="radio" name="compose_mode" value="lipsey" /> Lipsey promo</label>
          <label><input type="radio" name="compose_mode" value="url" /> From article URL</label>
          <label><input type="radio" name="compose_mode" value="blank" /> Blank (write yourself)</label>
        </fieldset>

        <div class="mgw-compose-panel" data-mode-panel="preset">
          <label>Preset<br />
            <select name="compose_preset">
              <?php foreach ($topic_presets as $key => $preset): ?>
                <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($preset['label']); ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>
        <div class="mgw-compose-panel" data-mode-panel="topic" hidden>
          <label>Topic<br />
            <textarea name="compose_topic" rows="3" placeholder="e.g. Reminder that we handle FFL transfers for online orders…"></textarea>
          </label>
        </div>
        <div class="mgw-compose-panel" data-mode-panel="lipsey" hidden>
          <?php if (empty($lipsey_promos)): ?>
            <p class="description">No active Lipsey promos. Sync them on the Lipsey Promos page first.</p>
          <?php else: ?>
            <label>Promotion<br />
              <select name="promo_id">
                <?php foreach ($lipsey_promos as $promo): ?>
                  <option value="<?php echo (int) $promo['id']; ?>">
                    <?php echo esc_html(trim(($promo['manufacturer'] ?? '') . ' — ' . ($promo['title'] ?? ''))); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </label>
            <p class="description">Uses the promo image when available.</p>
          <?php endif; ?>
        </div>
        <div class="mgw-compose-panel" data-mode-panel="url" hidden>
          <label>Article URL<br />
            <input type="url" name="compose_url" class="regular-text" style="width:100%" placeholder="https://…" />
          </label>
          <p class="description">Manufacturer/article page (not a Facebook post link). AI drafts a short MGW take.</p>
        </div>
        <div class="mgw-compose-panel" data-mode-panel="blank" hidden>
          <p class="description">Empty caption + a stock image — write it yourself in the editor.</p>
        </div>

        <p>
          <label>
            <input type="checkbox" name="compose_lock" value="1" />
            Lock after create (regenerate day/week won’t overwrite it)
          </label>
        </p>

        <p class="mgw-card-actions">
          <button type="submit" class="button button-primary">Create draft</button>
          <button type="button" class="button" data-mgw-close-compose="1">Cancel</button>
        </p>
      </form>
    </div>
  </div>

  <?php if ($selected_post): ?>
    <?php
    $row = $selected_post;
    $is_locked = !empty($row['is_locked']);
    $editor_conflicts = MGW_Social_Queue::conflicts_same_hour($row['scheduled_at'] ?? '', (int) $row['id']);
    $reshare_url = '';
    if (($row['source'] ?? '') === 'reshare') {
        $parsed = MGW_Social_Content_Engine::parse_choice_ref($row['source_ref'] ?? '');
        if ($parsed && strpos($parsed['extra'], 'url:') === 0) {
            $reshare_url = substr($parsed['extra'], 4);
        } elseif (!empty($row['source_ref']) && strpos($row['source_ref'], 'http') === 0) {
            $reshare_url = $row['source_ref'];
        }
    }
    ?>
    <div class="mgw-fb-modal<?php echo $open_editor ? ' is-open' : ''; ?>" id="mgw-post-modal" aria-hidden="<?php echo $open_editor ? 'false' : 'true'; ?>">
      <div class="mgw-fb-modal-backdrop" data-mgw-close-modal="1"></div>
      <div class="mgw-fb-modal-dialog mgw-card mgw-fb-editor" id="mgw-post-editor" data-post-id="<?php echo (int) $row['id']; ?>" role="dialog" aria-modal="true" aria-labelledby="mgw-edit-title">
        <button type="button" class="mgw-fb-modal-close" data-mgw-close-modal="1" aria-label="Close">&times;</button>
        <div class="mgw-fb-editor-head">
          <h2 id="mgw-edit-title">
            Edit post <?php echo MGW_Social_Admin::choice_badge($row['source_ref'] ?? ''); ?>
            <?php if ($is_locked): ?><span class="mgw-lock-badge">Locked</span><?php endif; ?>
          </h2>
          <p class="mgw-meta">
            <span class="mgw-badge <?php echo esc_attr($row['status']); ?>"><?php echo esc_html($row['status']); ?></span>
            · <?php echo esc_html($row['source']); ?>
            · <?php echo esc_html($row['_local_label'] ?? MGW_Social_Admin::format_local($row['scheduled_at'])); ?>
            · <span class="mgw-plat-row"><?php echo MGW_Social_Admin::platform_icons($row['_platforms'] ?? []); ?></span>
          </p>
          <p class="description">Each posting day has two style options (A/B). Approve one or both. Change the time if you want them spaced out the same day. Lock polished drafts so regenerate won’t wipe them.</p>
          <?php if ($editor_conflicts): ?>
            <div class="notice notice-warning inline"><p>Same-hour conflict: another draft/scheduled post is in this hour. Stagger times before approving both.</p></div>
          <?php endif; ?>
        </div>
        <?php if ($reshare_url): ?>
          <p class="mgw-meta">Reshare link: <a href="<?php echo esc_url($reshare_url); ?>" target="_blank" rel="noopener">Open original</a></p>
        <?php endif; ?>
        <div class="mgw-fb-editor-body">
          <div class="mgw-fb-editor-preview">
            <?php if (!empty($row['image_url'])): ?>
              <img class="mgw-image-preview" src="<?php echo esc_url($row['image_url']); ?>" alt="" />
            <?php else: ?>
              <p class="mgw-image-empty"><strong>No image</strong> — Instagram needs one.</p>
            <?php endif; ?>
          </div>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="mgw-fb-editor-form">
            <?php wp_nonce_field('mgw_social_action'); ?>
            <input type="hidden" name="action" value="mgw_social_queue_action" />
            <input type="hidden" name="post_id" value="<?php echo (int) $row['id']; ?>" />
            <input type="hidden" name="week_start" value="<?php echo esc_attr($week_key); ?>" />
            <?php $planner_hiddens(); ?>
            <p class="mgw-schedule-field">
              <label>Post time <span class="description">(Central Time)</span><br />
                <input
                  type="datetime-local"
                  name="scheduled_local"
                  class="mgw-schedule-input"
                  value="<?php echo esc_attr(MGW_Social_Admin::utc_to_local_input($row['scheduled_at'])); ?>"
                  required
                />
              </label>
            </p>
            <textarea class="mgw-caption" name="caption"><?php echo esc_textarea($row['caption']); ?></textarea>
            <p class="mgw-image-field">
              <label>Image URL<br />
                <input type="url" name="image_url" class="mgw-image-url regular-text" value="<?php echo esc_attr($row['image_url']); ?>" style="width:100%" placeholder="https://…" />
              </label>
              <button type="button" class="button mgw-upload-image">Upload / Select image</button>
              <span class="description" style="display:block;margin-top:6px;">Opens on <strong>Upload files</strong>.</span>
              <span class="mgw-upload-status" style="display:none;margin-top:6px;"></span>
            </p>
            <?php if (!empty($row['error_message'])): ?>
              <p style="color:#842029;"><strong>Error:</strong> <?php echo esc_html($row['error_message']); ?></p>
            <?php endif; ?>
            <?php if (!empty($row['permalink'])): ?>
              <p><a href="<?php echo esc_url($row['permalink']); ?>" target="_blank" rel="noopener">View live post</a></p>
            <?php endif; ?>
            <div class="mgw-card-actions">
              <?php if (in_array($row['status'], ['draft', 'failed'], true)): ?>
                <button class="button button-primary" name="queue_action" value="approve" type="submit">Approve</button>
              <?php endif; ?>
              <button class="button" name="queue_action" value="save" type="submit">Save edits</button>
              <?php if ($is_locked): ?>
                <button class="button" name="queue_action" value="unlock" type="submit">Unlock</button>
              <?php else: ?>
                <button class="button" name="queue_action" value="lock" type="submit">Lock</button>
              <?php endif; ?>
              <?php if ($row['status'] !== 'published'): ?>
                <button class="button" name="queue_action" value="reject" type="submit">Reject</button>
              <?php endif; ?>
            </div>
          </form>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="mgw-duplicate-form">
            <?php wp_nonce_field('mgw_social_action'); ?>
            <input type="hidden" name="action" value="mgw_social_queue_action" />
            <input type="hidden" name="queue_action" value="duplicate" />
            <input type="hidden" name="post_id" value="<?php echo (int) $row['id']; ?>" />
            <?php $planner_hiddens(); ?>
            <p class="mgw-compose-row">
              <label>Duplicate to time <span class="description">(optional — default +1 hour)</span><br />
                <input type="datetime-local" name="duplicate_local" value="" />
              </label>
              <button class="button" type="submit">Duplicate</button>
            </p>
          </form>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>
