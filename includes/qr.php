<?php
defined( 'ABSPATH' ) || exit;

/**
 * QRコードPNG生成エンドポイント
 * /wp-admin/admin-ajax.php?action=hxsr_qr&id={link_id}&serial={0|1}
 *
 * 外部API（api.qrserver.com）を使用して生成する軽量実装。
 * プライバシー上の懸念がある場合はサーバーサイド生成ライブラリに差し替え可能。
 */
add_action( 'wp_ajax_hxsr_qr',        'hxsr_ajax_qr' );
add_action( 'wp_ajax_nopriv_hxsr_qr', '__return_false' );

function hxsr_ajax_qr(): void {
	check_ajax_referer( 'hxsr_qr', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized.', 'hxsr-smart-redirecter' ), 403 );
	}

	$id     = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
	$serial = isset( $_GET['serial'] ) && '1' === $_GET['serial'];

	$link = hxsr_get_link_by_id( $id );
	if ( ! $link ) {
		wp_die( esc_html__( 'Link not found.', 'hxsr-smart-redirecter' ), 404 );
	}

	$short_url = hxsr_get_short_url( $link->slug );
	$png_data  = hxsr_generate_qr_png( $short_url, $serial ? $link->id : null );

	if ( false === $png_data ) {
		wp_die( esc_html__( 'QR code generation failed.', 'hxsr-smart-redirecter' ), 500 );
	}

	$filename = 'hxsr-qr-' . sanitize_file_name( $link->slug );
	if ( $serial ) {
		$filename .= '-' . sprintf( '%06d', $link->id );
	}
	$filename .= '.png';

	header( 'Content-Type: image/png' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	header( 'Content-Length: ' . strlen( $png_data ) );
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo $png_data;
	exit;
}

/**
 * QR PNG バイナリを生成する
 *
 * 外部API (api.qrserver.com) を wp_remote_get で取得。
 * シリアルナンバー付きの場合はPHP GD でテキストを合成する。
 *
 * @param string   $url      QRコードに埋め込むURL
 * @param int|null $link_id  シリアルナンバー用ID（nullなら付加しない）
 * @return string|false PNG バイナリ
 */
function hxsr_generate_qr_png( string $url, ?int $link_id ): string|false {
	$api_url  = 'https://api.qrserver.com/v1/create-qr-code/';
	$api_url .= '?size=300x300&data=' . rawurlencode( $url ) . '&format=png&margin=10';

	$response = wp_remote_get( $api_url, [ 'timeout' => 15 ] );

	if ( is_wp_error( $response ) ) {
		return false;
	}

	$png_data = wp_remote_retrieve_body( $response );
	if ( empty( $png_data ) ) {
		return false;
	}

	// シリアルナンバーなしはそのまま返す
	if ( null === $link_id ) {
		return $png_data;
	}

	// GD が使えない場合もそのまま返す
	if ( ! function_exists( 'imagecreatefromstring' ) ) {
		return $png_data;
	}

	// GD でシリアルナンバーを合成
	$img = imagecreatefromstring( $png_data );
	if ( false === $img ) {
		return $png_data;
	}

	$serial_text = sprintf( 'SN:%06d', $link_id );
	$font_size   = 5; // ビルトインフォント（最大）
	$text_w      = imagefontwidth( $font_size ) * strlen( $serial_text );
	$img_w       = imagesx( $img );
	$img_h       = imagesy( $img );
	$margin      = 5;
	$bar_h       = imagefontheight( $font_size ) + $margin * 2;

	// 下部に白帯を追加してテキストを描画
	$new_h   = $img_h + $bar_h;
	$new_img = imagecreatetruecolor( $img_w, $new_h );
	if ( false === $new_img ) {
		imagedestroy( $img );
		return $png_data;
	}

	// 【重要】色は必ず描画先（truecolor）に対して allocate する。
	// コピー元（パレットPNG）に allocate するとパレットindexが返り、
	// truecolor側では #000002 のような黒近似になって「黒帯に黒文字」＝シリアル不可視になる。
	$white = imagecolorallocate( $new_img, 255, 255, 255 );
	$black = imagecolorallocate( $new_img, 0, 0, 0 );

	imagefill( $new_img, 0, 0, $white );
	imagecopy( $new_img, $img, 0, 0, 0, 0, $img_w, $img_h );

	$x = (int) ( ( $img_w - $text_w ) / 2 );
	$y = $img_h + $margin;
	imagestring( $new_img, $font_size, $x, $y, $serial_text, $black );

	ob_start();
	imagepng( $new_img );
	$result = ob_get_clean();

	imagedestroy( $img );
	imagedestroy( $new_img );

	return $result ?: false;
}

/**
 * QRコードプレビュー用のURL（管理画面表示用）
 *
 * @param string $url
 * @return string
 */
function hxsr_qr_preview_url( string $url ): string {
	return 'https://api.qrserver.com/v1/create-qr-code/?size=150x150&data='
		. rawurlencode( $url ) . '&format=png&margin=10';
}
