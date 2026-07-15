<?php
/**
 * アンインストール時にDBテーブルとオプションを削除する
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// 自プラグインのテーブル削除はアンインストール処理の本質のため直接クエリを許容
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'hxsr_schedules' ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'hxsr_links' ) );

// オプション削除
delete_option( 'hxsr_prefix' );
delete_option( 'hxsr_db_version' );

// Cron 削除
$hxsr_timestamp = wp_next_scheduled( 'hxsr_cron_apply_scheduled' );
if ( $hxsr_timestamp ) {
	wp_unschedule_event( $hxsr_timestamp, 'hxsr_cron_apply_scheduled' );
}
