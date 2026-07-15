<?php
/**
 * Plugin Name: HXSR — Smart Redirecter
 * Plugin URI:  https://github.com/okuboyouhei/hxsr-smart-redirecter
 * Description: Code-First Smart Redirect Manager. Define custom slug-based short links with scheduled redirects, usage memos, access counting, QR code generation, and Markdown export.
 * Version:     0.1.13
 * Author:      Youhei Okubo
 * Author URI:  https://profiles.wordpress.org/youheiokubo/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: hxsr-smart-redirecter
 * Requires at least: 6.3
 * Requires PHP:      7.4
 */

defined( 'ABSPATH' ) || exit;

define( 'HXSR_VERSION',  '0.1.13' );
define( 'HXSR_DIR',      plugin_dir_path( __FILE__ ) );
define( 'HXSR_URL',      plugin_dir_url( __FILE__ ) );
define( 'HXSR_BASENAME', plugin_basename( __FILE__ ) );

// ── Autoload ──────────────────────────────────────────────
require_once HXSR_DIR . 'includes/db.php';
require_once HXSR_DIR . 'includes/redirect.php';
require_once HXSR_DIR . 'includes/admin.php';
require_once HXSR_DIR . 'includes/ajax.php';
require_once HXSR_DIR . 'includes/ajax-schedules.php';
require_once HXSR_DIR . 'includes/qr.php';
require_once HXSR_DIR . 'includes/markdown.php';

// ── Activation / Deactivation / Uninstall ─────────────────
register_activation_hook( __FILE__,   'hxsr_activate' );
register_deactivation_hook( __FILE__, 'hxsr_deactivate' );

function hxsr_activate(): void {
	hxsr_create_table();
	// デフォルトプレフィックスを設定
	if ( false === get_option( 'hxsr_prefix' ) ) {
		add_option( 'hxsr_prefix', 'go' );
	}
}

function hxsr_deactivate(): void {
	// 予約済みcronを削除
	$timestamp = wp_next_scheduled( 'hxsr_cron_apply_scheduled' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'hxsr_cron_apply_scheduled' );
	}
}

// ── Cron ──────────────────────────────────────────────────
add_action( 'hxsr_cron_apply_scheduled', 'hxsr_apply_scheduled_redirects' );

// cron登録はグローバルスコープではなくinitで行う
add_action( 'init', function (): void {
	if ( ! wp_next_scheduled( 'hxsr_cron_apply_scheduled' ) ) {
		wp_schedule_event( time(), 'hourly', 'hxsr_cron_apply_scheduled' );
	}
} );

// ── DBスキーマ自動アップグレード ──────────────────────────
// バージョンアップでカラムが増えた場合に dbDelta を再実行する（HXMDと同じパターン）
add_action( 'plugins_loaded', 'hxsr_maybe_upgrade' );

// ── i18n ──────────────────────────────────────────────────
// WordPress.org ホストのプラグインは翻訳が自動ロードされるため
// load_plugin_textdomain() は不要（WP 4.6以降）
