<?php
defined( 'ABSPATH' ) || exit;

// ── スラッグ重複チェック（リアルタイム）───────────────────
add_action( 'wp_ajax_hxsr_check_slug', 'hxsr_ajax_check_slug' );

function hxsr_ajax_check_slug(): void {
	check_ajax_referer( 'hxsr_admin', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'hxsr-smart-redirecter' ) ], 403 );
	}

	$slug        = isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '';
	$excluded_id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;

	$existing = $slug ? hxsr_get_link_by_slug( $slug ) : null;
	$taken    = $existing && (int) $existing->id !== $excluded_id;

	wp_send_json_success( [ 'taken' => $taken ] );
}

// ── リンク保存 ───────────────────────────────────────────
add_action( 'wp_ajax_hxsr_save_link', 'hxsr_ajax_save_link' );

function hxsr_ajax_save_link(): void {
	check_ajax_referer( 'hxsr_admin', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'hxsr-smart-redirecter' ) ], 403 );
	}

	$id            = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	$slug          = isset( $_POST['slug'] )          ? sanitize_text_field( wp_unslash( $_POST['slug'] ) )          : '';
	$redirect_type = isset( $_POST['redirect_type'] ) ? sanitize_text_field( wp_unslash( $_POST['redirect_type'] ) ) : 'url';
	$redirect_url  = isset( $_POST['redirect_url'] )  ? sanitize_text_field( wp_unslash( $_POST['redirect_url'] ) )  : '';
	$memo          = isset( $_POST['memo'] )          ? sanitize_textarea_field( wp_unslash( $_POST['memo'] ) )       : '';

	// カテゴリはタグ方式（複数）。categories[] で配列として届く。
	// 各要素のサニタイズ・カンマ除去・重複排除は hxsr_normalize_categories() が行う。
	$categories = [];
	if ( isset( $_POST['categories'] ) && is_array( $_POST['categories'] ) ) {
		$categories = array_map( 'sanitize_text_field', wp_unslash( $_POST['categories'] ) );
	}

	if ( ! $slug ) {
		wp_send_json_error( [ 'message' => __( 'Slug is required.', 'hxsr-smart-redirecter' ) ] );
	}

	if ( ! preg_match( '/^[a-zA-Z0-9\-_]+$/', $slug ) ) {
		wp_send_json_error( [ 'message' => __( 'Slug must contain only letters, numbers, hyphens, and underscores.', 'hxsr-smart-redirecter' ) ] );
	}

	if ( ! $redirect_url ) {
		wp_send_json_error( [ 'message' => __( 'Redirect destination is required.', 'hxsr-smart-redirecter' ) ] );
	}

	$result = hxsr_save_link( [
		'id'            => $id,
		'slug'          => $slug,
		'redirect_type' => $redirect_type,
		'redirect_url'  => $redirect_url,
		'memo'          => $memo,
		'categories'    => $categories,
	] );

	if ( false === $result ) {
		// UNIQUE制約(slug)違反の可能性が高いケースを具体的に案内する
		$existing = hxsr_get_link_by_slug( $slug );
		if ( $existing && (int) $existing->id !== $id ) {
			wp_send_json_error( [
				/* translators: %s: the slug that is already in use */
				'message' => sprintf( __( 'The slug "%s" is already in use by another link. Please choose a different slug.', 'hxsr-smart-redirecter' ), $slug ),
			] );
		}
		wp_send_json_error( [ 'message' => __( 'Failed to save. Please try again.', 'hxsr-smart-redirecter' ) ] );
	}

	$link      = hxsr_get_link_by_id( $result );
	$schedules = hxsr_get_schedules( $result );

	// HXMDブリッジ（hxsr_after_save フックを発火）
	hxsr_fire_after_save( $link, $schedules );

	wp_send_json_success( [
		'id'        => $result,
		'short_url' => hxsr_get_short_url( $slug ),
		'message'   => __( 'Saved successfully.', 'hxsr-smart-redirecter' ),
	] );
}

// ── リンク削除 ───────────────────────────────────────────
add_action( 'wp_ajax_hxsr_delete_link', 'hxsr_ajax_delete_link' );

function hxsr_ajax_delete_link(): void {
	check_ajax_referer( 'hxsr_admin', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'hxsr-smart-redirecter' ) ], 403 );
	}

	$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	if ( ! $id || ! hxsr_delete_link( $id ) ) {
		wp_send_json_error( [ 'message' => __( 'Failed to delete.', 'hxsr-smart-redirecter' ) ] );
	}

	wp_send_json_success( [ 'message' => __( 'Deleted successfully.', 'hxsr-smart-redirecter' ) ] );
}

// ── スケジュール追加 ─────────────────────────────────────
add_action( 'wp_ajax_hxsr_add_schedule', 'hxsr_ajax_add_schedule' );

function hxsr_ajax_add_schedule(): void {
	check_ajax_referer( 'hxsr_admin', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'hxsr-smart-redirecter' ) ], 403 );
	}

	$link_id       = isset( $_POST['link_id'] )       ? (int) $_POST['link_id']                                         : 0;
	$redirect_type = isset( $_POST['redirect_type'] ) ? sanitize_text_field( wp_unslash( $_POST['redirect_type'] ) )    : 'url';
	$redirect_url  = isset( $_POST['redirect_url'] )  ? sanitize_text_field( wp_unslash( $_POST['redirect_url'] ) )     : '';
	$scheduled_at  = isset( $_POST['scheduled_at'] )  ? sanitize_text_field( wp_unslash( $_POST['scheduled_at'] ) )     : '';

	if ( ! $link_id || ! $redirect_url || ! $scheduled_at ) {
		wp_send_json_error( [ 'message' => __( 'All fields are required.', 'hxsr-smart-redirecter' ) ] );
	}

	$dt = DateTime::createFromFormat( 'Y-m-d\TH:i', $scheduled_at );
	if ( ! $dt ) {
		wp_send_json_error( [ 'message' => __( 'Invalid date format.', 'hxsr-smart-redirecter' ) ] );
	}

	$mysql_dt = $dt->format( 'Y-m-d H:i:s' );
	$result   = hxsr_add_schedule( $link_id, $redirect_type, $redirect_url, $mysql_dt );

	if ( false === $result ) {
		wp_send_json_error( [ 'message' => __( 'Failed to add schedule.', 'hxsr-smart-redirecter' ) ] );
	}

	wp_send_json_success( [
		'id'      => $result,
		'message' => __( 'Schedule added.', 'hxsr-smart-redirecter' ),
	] );
}

// ── スケジュール削除 ─────────────────────────────────────
add_action( 'wp_ajax_hxsr_delete_schedule', 'hxsr_ajax_delete_schedule' );

function hxsr_ajax_delete_schedule(): void {
	check_ajax_referer( 'hxsr_admin', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'hxsr-smart-redirecter' ) ], 403 );
	}

	$schedule_id = isset( $_POST['schedule_id'] ) ? (int) $_POST['schedule_id'] : 0;
	if ( ! $schedule_id || ! hxsr_delete_schedule( $schedule_id ) ) {
		wp_send_json_error( [ 'message' => __( 'Failed to delete schedule.', 'hxsr-smart-redirecter' ) ] );
	}

	wp_send_json_success( [ 'message' => __( 'Schedule deleted.', 'hxsr-smart-redirecter' ) ] );
}

// ── プレフィックス保存 ───────────────────────────────────
add_action( 'wp_ajax_hxsr_save_settings', 'hxsr_ajax_save_settings' );

function hxsr_ajax_save_settings(): void {
	check_ajax_referer( 'hxsr_admin', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'hxsr-smart-redirecter' ) ], 403 );
	}

	$prefix = isset( $_POST['prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['prefix'] ) ) : '';

	if ( ! $prefix || ! preg_match( '/^[a-zA-Z0-9\-_]+$/', $prefix ) ) {
		wp_send_json_error( [ 'message' => __( 'Invalid prefix.', 'hxsr-smart-redirecter' ) ] );
	}

	update_option( 'hxsr_prefix', $prefix );

	wp_send_json_success( [
		'prefix'  => $prefix,
		'message' => __( 'Settings saved.', 'hxsr-smart-redirecter' ),
	] );
}

// ── アクセスカウントリセット ─────────────────────────────
add_action( 'wp_ajax_hxsr_reset_count', 'hxsr_ajax_reset_count' );

function hxsr_ajax_reset_count(): void {
	check_ajax_referer( 'hxsr_admin', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'hxsr-smart-redirecter' ) ], 403 );
	}

	$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	if ( ! $id || ! hxsr_reset_count( $id ) ) {
		wp_send_json_error( [ 'message' => __( 'Failed to reset count.', 'hxsr-smart-redirecter' ) ] );
	}

	wp_send_json_success( [ 'message' => __( 'Count reset to 0.', 'hxsr-smart-redirecter' ) ] );
}

// ── 投稿検索（post type選択UI用）────────────────────────
add_action( 'wp_ajax_hxsr_search_posts', 'hxsr_ajax_search_posts' );

function hxsr_ajax_search_posts(): void {
	check_ajax_referer( 'hxsr_admin', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'hxsr-smart-redirecter' ) ], 403 );
	}

	$keyword = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';

	$posts = get_posts( [
		's'              => $keyword,
		'post_type'      => [ 'post', 'page' ],
		'post_status'    => 'publish',
		'posts_per_page' => 20,
		'orderby'        => 'relevance',
	] );

	$results = array_map( function ( $p ) {
		$pto = get_post_type_object( $p->post_type );
		return [
			'id'    => $p->ID,
			'title' => get_the_title( $p ),
			'type'  => $pto ? $pto->labels->singular_name : $p->post_type,
			'url'   => get_permalink( $p ),
		];
	}, $posts );

	wp_send_json_success( [ 'posts' => $results ] );
}

// ── メディアID→URL取得補助 ───────────────────────────────
add_action( 'wp_ajax_hxsr_get_media_url', 'hxsr_ajax_get_media_url' );

function hxsr_ajax_get_media_url(): void {
	check_ajax_referer( 'hxsr_admin', 'nonce' );

	if ( ! current_user_can( 'upload_files' ) ) {
		wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'hxsr-smart-redirecter' ) ], 403 );
	}

	$attachment_id = isset( $_POST['attachment_id'] ) ? (int) $_POST['attachment_id'] : 0;
	if ( ! $attachment_id ) {
		wp_send_json_error( [ 'message' => __( 'Invalid attachment ID.', 'hxsr-smart-redirecter' ) ] );
	}

	$url = wp_get_attachment_url( $attachment_id );
	if ( ! $url ) {
		wp_send_json_error( [ 'message' => __( 'Attachment not found.', 'hxsr-smart-redirecter' ) ] );
	}

	wp_send_json_success( [ 'url' => $url, 'id' => $attachment_id ] );
}
