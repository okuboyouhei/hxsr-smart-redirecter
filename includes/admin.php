<?php
defined( 'ABSPATH' ) || exit;

// ── メニュー登録（トップレベル、HXMD/HXRVと同じ流儀） ──────
add_action( 'admin_menu', 'hxsr_admin_menu' );

function hxsr_admin_menu(): void {
	add_menu_page(
		__( 'HXSR — Smart Redirecter', 'hxsr-smart-redirecter' ),
		'HXSR',
		'manage_options',
		'hxsr-smart-redirecter',
		'hxsr_admin_page',
		'dashicons-randomize',
		31 // HXMD=30 の隣
	);
}

// ── スクリプト・スタイル ──────────────────────────────────
add_action( 'admin_enqueue_scripts', 'hxsr_admin_enqueue' );

function hxsr_admin_enqueue( string $hook ): void {
	if ( 'toplevel_page_hxsr-smart-redirecter' !== $hook ) {
		return;
	}

	// 【HXシリーズの鉄則】Alpineコンポーネント(hxsrApp)は Alpine 初期化前に
	// グローバル定義されている必要がある。
	// → alpine を admin.js に依存させ、両方 defer にする（HXMDで実績のある形）。
	//   依存順＝実行順: hxsr-admin → hxsr-alpine
	// 逆向き（admin.js が alpine に依存）にすると、WPのstrategy解決で
	// defer が剥がれて Alpine が先に初期化され、画面全体が空になる。
	wp_enqueue_script(
		'hxsr-admin',
		HXSR_URL . 'assets/js/admin.js',
		[],
		HXSR_VERSION,
		[ 'strategy' => 'defer' ]
	);

	wp_enqueue_script(
		'hxsr-alpine',
		HXSR_URL . 'assets/js/alpine.min.js',
		[ 'hxsr-admin' ],
		'3.15.12',
		[ 'strategy' => 'defer' ]
	);

	wp_enqueue_style(
		'hxsr-admin',
		HXSR_URL . 'assets/css/admin.css',
		[],
		HXSR_VERSION
	);

	wp_localize_script( 'hxsr-admin', 'hxsrAdmin', [
		'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
		'nonce'      => wp_create_nonce( 'hxsr_admin' ),
		'qrNonce'    => wp_create_nonce( 'hxsr_qr' ),
		'prefix'     => hxsr_get_prefix(),
		'homeUrl'    => home_url( '/' ),
		'categories' => hxsr_get_all_categories(),
		'i18n'      => [
			'confirmDelete'   => __( 'Delete this link and all its schedules?', 'hxsr-smart-redirecter' ),
			'confirmSched'    => __( 'Delete this schedule?', 'hxsr-smart-redirecter' ),
			'confirmReset'    => __( 'Reset the access count to 0? This cannot be undone.', 'hxsr-smart-redirecter' ),
			'saved'           => __( 'Saved.', 'hxsr-smart-redirecter' ),
			'deleted'         => __( 'Deleted.', 'hxsr-smart-redirecter' ),
			'error'           => __( 'An error occurred.', 'hxsr-smart-redirecter' ),
			'selectMedia'     => __( 'Select from Media Library', 'hxsr-smart-redirecter' ),
			'copy'            => __( 'Copy', 'hxsr-smart-redirecter' ),
			'copied'          => __( 'Copied!', 'hxsr-smart-redirecter' ),
		],
	] );

	// メディアアップローダー
	wp_enqueue_media();
}

// ── 管理画面HTML ─────────────────────────────────────────
function hxsr_admin_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// paged / hxsr_s / hxsr_cat は読み取り専用パラメータ（状態変更なし）のため nonce 不要
	// 検索キーは WordPress予約の `s` を避けて `hxsr_s`（HXMDでの教訓: 予約paramはメニュー解決を壊す）
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$cur_page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$search   = isset( $_GET['hxsr_s'] ) ? sanitize_text_field( wp_unslash( $_GET['hxsr_s'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$category = isset( $_GET['hxsr_cat'] ) ? sanitize_text_field( wp_unslash( $_GET['hxsr_cat'] ) ) : '';

	$per_page       = 20;
	$data           = hxsr_get_links( $per_page, $cur_page, $search, $category );
	$links          = $data['links'];
	$total          = $data['total'];
	$prefix         = hxsr_get_prefix();
	$pages          = (int) ceil( $total / $per_page );
	$all_categories = hxsr_get_all_categories();

	include HXSR_DIR . 'templates/admin-page.php';
}
