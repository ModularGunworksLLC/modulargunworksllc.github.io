<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Queue data access — keep SQL and row helpers here, not in views or one-off actions.
 */
class MGW_Social_Queue {

    public static function table() {
        return MGW_Social_Database::queue_table();
    }

    public static function get($id) {
        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id = %d', (int) $id),
            ARRAY_A
        );
        return $row ?: null;
    }

    /**
     * Insert a draft row. Caller supplies polished caption when needed.
     *
     * @param array $data Queue columns
     * @return int|WP_Error New id
     */
    public static function insert_draft(array $data) {
        global $wpdb;
        $now = current_time('mysql');
        $row = [
            'source' => sanitize_key($data['source'] ?? 'ai'),
            'source_ref' => sanitize_text_field($data['source_ref'] ?? ''),
            'caption' => isset($data['caption']) ? (string) $data['caption'] : '',
            'image_url' => isset($data['image_url']) ? esc_url_raw($data['image_url']) : '',
            'platforms' => isset($data['platforms']) ? sanitize_text_field($data['platforms']) : 'facebook,instagram',
            'scheduled_at' => $data['scheduled_at'] ?? null,
            'status' => 'draft',
            'is_locked' => !empty($data['is_locked']) ? 1 : 0,
            'created_at' => $now,
            'updated_at' => $now,
            'error_message' => '',
        ];
        if (empty($row['scheduled_at'])) {
            return new WP_Error('mgw_queue', 'A schedule time is required.');
        }
        $ok = $wpdb->insert(self::table(), $row);
        if (!$ok) {
            return new WP_Error('mgw_queue', 'Could not save draft to queue.');
        }
        return (int) $wpdb->insert_id;
    }

    public static function update($id, array $data) {
        global $wpdb;
        $data['updated_at'] = current_time('mysql');
        return (false !== $wpdb->update(self::table(), $data, ['id' => (int) $id]));
    }

    public static function set_locked($id, $locked) {
        return self::update((int) $id, ['is_locked' => $locked ? 1 : 0]);
    }

    public static function is_locked(array $row) {
        return !empty($row['is_locked']);
    }

    /**
     * Copy a post to a new schedule time (draft).
     *
     * @param int         $id
     * @param string|null $scheduled_at_utc MySQL UTC datetime; default +1 hour from original
     * @return int|WP_Error
     */
    public static function duplicate($id, $scheduled_at_utc = null) {
        $row = self::get($id);
        if (!$row) {
            return new WP_Error('mgw_queue', 'Post not found.');
        }
        if ($scheduled_at_utc === null || $scheduled_at_utc === '') {
            try {
                $dt = new DateTime($row['scheduled_at'], new DateTimeZone('UTC'));
                $dt->modify('+1 hour');
                $scheduled_at_utc = $dt->format('Y-m-d H:i:s');
            } catch (Exception $e) {
                return new WP_Error('mgw_queue', 'Invalid schedule on source post.');
            }
        }
        $ref = (string) ($row['source_ref'] ?? '');
        if ($ref !== '' && strpos($ref, 'dup:') === false) {
            $ref = 'dup:' . (int) $id . '|' . $ref;
        }
        return self::insert_draft([
            'source' => $row['source'],
            'source_ref' => $ref,
            'caption' => $row['caption'],
            'image_url' => $row['image_url'],
            'platforms' => $row['platforms'],
            'scheduled_at' => $scheduled_at_utc,
            'is_locked' => 0,
        ]);
    }

    /**
     * Local calendar day (America/Chicago) → UTC half-open bounds.
     *
     * @return array{start:string,end:string}|null
     */
    public static function day_bounds_utc($ymd) {
        $tz = mgw_social_timezone();
        $start = DateTime::createFromFormat('Y-m-d', (string) $ymd, $tz);
        if (!$start) {
            return null;
        }
        $start->setTime(0, 0, 0);
        $end = clone $start;
        $end->modify('+1 day');
        $start_utc = clone $start;
        $start_utc->setTimezone(new DateTimeZone('UTC'));
        $end_utc = clone $end;
        $end_utc->setTimezone(new DateTimeZone('UTC'));
        return [
            'start' => $start_utc->format('Y-m-d H:i:s'),
            'end' => $end_utc->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Delete unlocked drafts for one local calendar day. Locked + scheduled stay.
     */
    public static function delete_unlocked_drafts_for_day($ymd) {
        global $wpdb;
        $bounds = self::day_bounds_utc($ymd);
        if (!$bounds) {
            return 0;
        }
        $table = self::table();
        return (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table}
             WHERE status = 'draft'
               AND COALESCE(is_locked, 0) = 0
               AND scheduled_at >= %s AND scheduled_at < %s",
            $bounds['start'],
            $bounds['end']
        ));
    }

    /**
     * Delete unlocked drafts for Mon–Sun week. Locked drafts stay.
     */
    public static function delete_unlocked_drafts_for_week(DateTime $monday) {
        global $wpdb;
        $bounds = MGW_Social_Content_Engine::week_bounds_utc($monday);
        $table = self::table();
        return (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table}
             WHERE status = 'draft'
               AND COALESCE(is_locked, 0) = 0
               AND scheduled_at >= %s AND scheduled_at < %s",
            $bounds['start'],
            $bounds['end']
        ));
    }

    /**
     * Other draft/scheduled posts in the same local hour.
     *
     * @return array[]
     */
    public static function conflicts_same_hour($scheduled_at_utc, $exclude_id = 0) {
        global $wpdb;
        if (!$scheduled_at_utc) {
            return [];
        }
        try {
            $dt = new DateTime($scheduled_at_utc, new DateTimeZone('UTC'));
            $dt->setTimezone(mgw_social_timezone());
            $hour_start = clone $dt;
            $hour_start->setTime((int) $dt->format('G'), 0, 0);
            $hour_end = clone $hour_start;
            $hour_end->modify('+1 hour');
            $hour_start->setTimezone(new DateTimeZone('UTC'));
            $hour_end->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception $e) {
            return [];
        }

        $table = self::table();
        $sql = "SELECT id, status, scheduled_at, caption, source_ref
                FROM {$table}
                WHERE status IN ('draft','scheduled')
                  AND scheduled_at >= %s AND scheduled_at < %s";
        $params = [
            $hour_start->format('Y-m-d H:i:s'),
            $hour_end->format('Y-m-d H:i:s'),
        ];
        if ($exclude_id) {
            $sql .= ' AND id <> %d';
            $params[] = (int) $exclude_id;
        }
        $sql .= ' ORDER BY scheduled_at ASC';
        return $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A) ?: [];
    }

    /**
     * Map of "Y-m-d|H" => count for conflict badges in the planner.
     *
     * @param array[] $rows
     * @return array<string,int>
     */
    public static function hour_conflict_map(array $rows) {
        $tz = mgw_social_timezone();
        $buckets = [];
        foreach ($rows as $row) {
            if (!in_array($row['status'] ?? '', ['draft', 'scheduled'], true)) {
                continue;
            }
            try {
                $dt = new DateTime($row['scheduled_at'], new DateTimeZone('UTC'));
                $dt->setTimezone($tz);
                $key = $dt->format('Y-m-d|G');
                $buckets[$key] = ($buckets[$key] ?? 0) + 1;
            } catch (Exception $e) {
                // skip
            }
        }
        $map = [];
        foreach ($buckets as $key => $n) {
            if ($n > 1) {
                $map[$key] = $n;
            }
        }
        return $map;
    }

    /**
     * Convert datetime-local value (America/Chicago) to UTC MySQL datetime.
     */
    public static function local_datetime_to_utc($local) {
        $local = trim((string) $local);
        if ($local === '') {
            return '';
        }
        $local = str_replace('T', ' ', $local);
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $local)) {
            $local .= ':00';
        }
        try {
            $dt = DateTime::createFromFormat('Y-m-d H:i:s', $local, mgw_social_timezone());
            if (!$dt) {
                $dt = new DateTime($local, mgw_social_timezone());
            }
            $dt->setTimezone(new DateTimeZone('UTC'));
            return $dt->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return '';
        }
    }

    /**
     * UTC MySQL -> value for datetime-local input in Central time.
     */
    public static function utc_to_local_input($utc_mysql) {
        if (!$utc_mysql) {
            return '';
        }
        try {
            $dt = new DateTime($utc_mysql, new DateTimeZone('UTC'));
            $dt->setTimezone(mgw_social_timezone());
            return $dt->format('Y-m-d\TH:i');
        } catch (Exception $e) {
            return '';
        }
    }

    /**
     * Find an open minute on a local day/hour (avoids exact-time collisions).
     */
    public static function next_free_datetime($ymd, $hour = 12, $minute = 0) {
        $tz = mgw_social_timezone();
        $dt = DateTime::createFromFormat('Y-m-d', (string) $ymd, $tz);
        if (!$dt) {
            return null;
        }
        $dt->setTime((int) $hour, (int) $minute, 0);
        global $wpdb;
        $table = self::table();
        for ($i = 0; $i < 50; $i++) {
            $utc = clone $dt;
            $utc->setTimezone(new DateTimeZone('UTC'));
            $stamp = $utc->format('Y-m-d H:i:s');
            $exists = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}
                 WHERE scheduled_at = %s AND status IN ('draft','scheduled')",
                $stamp
            ));
            if (!$exists) {
                return $dt;
            }
            $dt->modify('+5 minutes');
        }
        return $dt;
    }
}
