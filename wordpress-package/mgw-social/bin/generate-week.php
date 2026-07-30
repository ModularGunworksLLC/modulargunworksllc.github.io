<?php
/**
 * One-off runner: generate social week drafts. Safe to delete after use.
 */
$r = MGW_Social_AI_Draft::generate_week();
echo "GENERATE:\n";
print_r($r);

global $wpdb;
$t = MGW_Social_Database::queue_table();
$count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t}");
echo "QUEUE_COUNT={$count}\n";

$promos = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . MGW_Social_Database::promos_table() . ' WHERE is_active = 1');
echo "ACTIVE_PROMOS={$promos}\n";
