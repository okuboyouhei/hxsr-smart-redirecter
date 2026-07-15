<?php
defined( 'ABSPATH' ) || exit;

/**
 * template_redirect フックでリダイレクト処理を行う
 */
add_action( 'template_redirect', 'hxsr_handle_redirect', 1 );

function hxsr_handle_redirect(): void {
	$prefix = hxsr_get_prefix();
	if ( ! $prefix ) {
		return;
	}

	// リクエストURIを取得（クエリ文字列を除いたパス部分）
	$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$request_path = strtok( $request_uri, '?' );

	// サイトのベースパスを考慮
	$home_path = wp_parse_url( home_url(), PHP_URL_PATH ) ?? '';
	$path      = '/' . ltrim( substr( $request_path, strlen( $home_path ) ), '/' );

	// /{prefix}/{slug} にマッチするか確認
	$pattern = '#^/' . preg_quote( $prefix, '#' ) . '/([^/]+)/?$#';
	if ( ! preg_match( $pattern, $path, $matches ) ) {
		return;
	}

	$slug = $matches[1];
	$link = hxsr_get_link_by_slug( $slug );

	if ( ! $link ) {
		return;
	}

	// 期限が来た予約をこのタイミングで適用（lazy適用）
	// hourly cron だけだと最大59分ズレるため、アクセス時にも即時反映する
	hxsr_apply_due_schedules( (int) $link->id );
	$link = hxsr_get_link_by_id( (int) $link->id ); // 適用後の最新状態を再取得

	// アクセスカウントをインクリメント（IPは記録しない）
	// ただし manage_options 権限のログイン中ユーザー（サイト管理者自身の動作確認クリック等）は
	// カウント対象外にする。訪問者の実アクセスのみを数える。
	if ( ! current_user_can( 'manage_options' ) ) {
		hxsr_increment_count( (int) $link->id );
	}

	// リダイレクト先URLを type に応じて解決
	// post  → get_permalink()  ：環境のドメインで自動解決
	// media → wp_get_attachment_url() ：同上
	// url   → 保存済み絶対URL そのまま
	$url = hxsr_resolve_redirect_url( $link );
	if ( ! $url ) {
		return; // 削除済み投稿など解決できない場合は 404 のまま
	}

	// 302 リダイレクト
	// wp_safe_redirect() は allowed_redirect_hosts 外（＝外部サイト全般）への
	// 転送を拒否するため使用しない。外部URLへの転送はHXSRの本体機能。
	// 転送先は manage_options 権限者のみが登録でき、保存時に esc_url_raw で
	// サニタイズ済み（訪問者入力由来のURLは一切使わない）。
	// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
	wp_redirect( $url, 302 );
	exit;
}

/**
 * 設定からプレフィックスを取得
 */
function hxsr_get_prefix(): string {
	return sanitize_text_field( get_option( 'hxsr_prefix', 'go' ) );
}

/**
 * 指定スラッグの完全 Short URL を返す
 */
function hxsr_get_short_url( string $slug ): string {
	return home_url( '/' . hxsr_get_prefix() . '/' . $slug . '/' );
}
