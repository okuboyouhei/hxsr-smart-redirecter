<?php
defined( 'ABSPATH' ) || exit;

/**
 * スケジュール一覧取得 Ajax
 * admin.js の loadSchedules() から呼ばれる
 */
add_action( 'wp_ajax_hxsr_get_schedules', 'hxsr_ajax_get_schedules' );

function hxsr_ajax_get_schedules(): void {
	check_ajax_referer( 'hxsr_admin', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'hxsr-smart-redirecter' ) ], 403 );
	}

	$link_id   = isset( $_POST['link_id'] ) ? (int) $_POST['link_id'] : 0;
	$schedules = hxsr_get_schedules( $link_id );

	// post/media はIDのままだと分かりにくいので表示用ラベルを付与
	foreach ( $schedules as $s ) {
		if ( 'post' === $s->redirect_type ) {
			$title    = get_the_title( (int) $s->redirect_url );
			$s->label = $title ?: '#' . $s->redirect_url;
		} elseif ( 'media' === $s->redirect_type ) {
			$att      = get_post( (int) $s->redirect_url );
			$s->label = $att ? $att->post_title : '#' . $s->redirect_url;
		} else {
			$s->label = $s->redirect_url;
		}
	}

	wp_send_json_success( [ 'schedules' => $schedules ] );
}
