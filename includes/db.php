<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * カスタムテーブルを作成する
 *
 * dbDelta 注意点（HXMDで学んだ流儀に合わせる）:
 * - PRIMARY KEY と定義の間はスペース2つ必須
 * - DEFAULT CURRENT_TIMESTAMP / ON UPDATE は使わず、日時はPHP側でセット
 */
function hxsr_create_table(): void {
	global $wpdb;
	$table   = $wpdb->prefix . 'hxsr_links';
	$charset = $wpdb->get_charset_collate();

	// redirect_type: 'url' | 'post' | 'media'
	// redirect_url:  url=絶対URL / post=投稿ID / media=添付ファイルID
	// categories:    ,カテゴリA,カテゴリB, の形式（前後カンマ付き）で保存する。
	//                前後にカンマを付けることで LIKE '%,春,%' が「春」に完全一致し、
	//                「春フェア」を誤ってヒットさせない。カテゴリ名にカンマは使えない（保存時に除去）。
	//                【NOT NULL にしないこと】既存テーブルへの ALTER TABLE ADD COLUMN で
	//                「Cannot add a NOT NULL column with default value NULL」となり、
	//                アップグレード時にカラム追加が失敗する（SQLite / MySQL strict mode）。
	//                読み出し側は hxsr_parse_categories() が NULL を許容する。
	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		slug VARCHAR(200) NOT NULL,
		redirect_type VARCHAR(20) NOT NULL DEFAULT 'url',
		redirect_url TEXT NOT NULL,
		memo TEXT NOT NULL,
		categories TEXT NULL,
		access_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
		created_at DATETIME NOT NULL,
		updated_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY slug (slug)
	) {$charset};";

	$table_sched = $wpdb->prefix . 'hxsr_schedules';
	$sql_sched   = "CREATE TABLE {$table_sched} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		link_id BIGINT UNSIGNED NOT NULL,
		redirect_type VARCHAR(20) NOT NULL DEFAULT 'url',
		redirect_url TEXT NOT NULL,
		scheduled_at DATETIME NOT NULL,
		applied TINYINT(1) NOT NULL DEFAULT 0,
		created_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY link_id (link_id),
		KEY scheduled_at (scheduled_at)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
	dbDelta( $sql_sched );
	update_option( 'hxsr_db_version', HXSR_VERSION );
}

/**
 * DBスキーマのアップグレード（HXMDと同じパターン）
 * バージョンが変わっていたら dbDelta を再実行してカラム追加を反映する。
 */
function hxsr_maybe_upgrade(): void {
	if ( get_option( 'hxsr_db_version' ) !== HXSR_VERSION ) {
		hxsr_create_table();
	}
}

/* -------------------------------------------------------------------------
 * カテゴリ（タグ方式・1リンクに複数・自由入力）
 * ---------------------------------------------------------------------- */

/**
 * 入力（配列 or カンマ区切り文字列）を保存形式 ",a,b," に正規化する。
 * 空配列の場合は空文字を返す。
 *
 * @param array|string $input
 */
function hxsr_normalize_categories( array|string $input ): string {
	$items = is_array( $input ) ? $input : explode( ',', $input );

	$clean = [];
	foreach ( $items as $item ) {
		// カンマは区切り文字なのでカテゴリ名には使えない。除去する。
		$name = trim( str_replace( ',', '', sanitize_text_field( (string) $item ) ) );
		if ( '' !== $name && ! in_array( $name, $clean, true ) ) {
			$clean[] = $name;
		}
	}

	if ( empty( $clean ) ) {
		return '';
	}

	return ',' . implode( ',', $clean ) . ',';
}

/**
 * 保存形式 ",a,b," を配列に戻す。
 */
function hxsr_parse_categories( ?string $stored ): array {
	if ( null === $stored || '' === trim( $stored ) ) {
		return [];
	}
	return array_values( array_filter( array_map( 'trim', explode( ',', $stored ) ), 'strlen' ) );
}

/**
 * 登録済みの全カテゴリを重複なしで取得する（入力補完・絞り込みUI用）。
 *
 * @return string[] 五十音／アルファベット順
 */
function hxsr_get_all_categories(): array {
	global $wpdb;
	$table = $wpdb->prefix . 'hxsr_links';

	$rows = $wpdb->get_col(
		$wpdb->prepare( "SELECT categories FROM %i WHERE categories IS NOT NULL AND categories != %s", $table, '' )
	);

	$all = [];
	foreach ( (array) $rows as $row ) {
		foreach ( hxsr_parse_categories( $row ) as $cat ) {
			if ( ! in_array( $cat, $all, true ) ) {
				$all[] = $cat;
			}
		}
	}

	// 日本語を含むためロケール順で並べる
	if ( function_exists( 'collator_create' ) ) {
		$collator = collator_create( get_locale() );
		if ( $collator ) {
			collator_sort( $collator, $all );
			return $all;
		}
	}
	sort( $all, SORT_NATURAL | SORT_FLAG_CASE );
	return $all;
}

/**
 * スラッグでリンクを取得
 */
function hxsr_get_link_by_slug( string $slug ): ?object {
	global $wpdb;
	$table = $wpdb->prefix . 'hxsr_links';
	return $wpdb->get_row(
		$wpdb->prepare( 'SELECT * FROM %i WHERE slug = %s LIMIT 1', $table, $slug )
	) ?: null;
}

/**
 * IDでリンクを取得
 */
function hxsr_get_link_by_id( int $id ): ?object {
	global $wpdb;
	$table = $wpdb->prefix . 'hxsr_links';
	return $wpdb->get_row(
		$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', $table, $id )
	) ?: null;
}

/**
 * 全リンクを取得（検索・カテゴリ絞り込み対応）
 *
 * @param int    $per_page
 * @param int    $page
 * @param string $search   slug / redirect_url / memo / カテゴリ を部分一致検索（シリアル逆引きも対応）
 * @param string $category このカテゴリを持つリンクだけに絞り込む（完全一致）
 * @return array{ links: object[], total: int }
 */
function hxsr_get_links( int $per_page = 20, int $page = 1, string $search = '', string $category = '' ): array {
	global $wpdb;
	$table  = $wpdb->prefix . 'hxsr_links';
	$offset = ( $page - 1 ) * $per_page;

	// 【SQLを動的に組み立てない理由】
	// WHERE句を文字列連結すると、たとえ連結元が固定文字列でも
	// InterpolatedNotPrepared / UnescapedDBParameter の警告が出る。
	// そこで「有効フラグ %d = 0 なら常に真」というガードを条件の先頭に置き、
	// SQL自体は常に同じ固定文字列にした。プレースホルダの数も常に一定で、
	// 検索なし・カテゴリ絞り込みなしの場合はその条件群が丸ごと無効化される。
	$has_search = '' !== $search ? 1 : 0;
	$has_cat    = '' !== $category ? 1 : 0;

	$like = $has_search ? '%' . $wpdb->esc_like( $search ) . '%' : '';

	// シリアルナンバー逆引き: "SN:000001" / "000001" / "1" → id = 1
	// （QRのシリアルは sprintf('SN:%06d', id) で生成されるため）
	$serial    = preg_replace( '/^sn:?\s*/i', '', trim( $search ) );
	$serial_id = ( $has_search && ctype_digit( $serial ) ) ? (int) $serial : 0;

	// ",春," で完全一致させる（"春フェア" を誤ヒットさせない）
	$cat_like = $has_cat ? '%,' . $wpdb->esc_like( $category ) . ',%' : '';

	$links = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT * FROM %i
			 WHERE ( %d = 0 OR slug LIKE %s OR redirect_url LIKE %s OR memo LIKE %s OR categories LIKE %s OR id = %d )
			   AND ( %d = 0 OR categories LIKE %s )
			 ORDER BY created_at DESC
			 LIMIT %d OFFSET %d',
			$table,
			$has_search,
			$like,
			$like,
			$like,
			$like,
			$serial_id,
			$has_cat,
			$cat_like,
			$per_page,
			$offset
		)
	);

	$total = (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(*) FROM %i
			 WHERE ( %d = 0 OR slug LIKE %s OR redirect_url LIKE %s OR memo LIKE %s OR categories LIKE %s OR id = %d )
			   AND ( %d = 0 OR categories LIKE %s )',
			$table,
			$has_search,
			$like,
			$like,
			$like,
			$like,
			$serial_id,
			$has_cat,
			$cat_like
		)
	);

	return [ 'links' => $links ?: [], 'total' => $total ];
}

/**
 * リンクを保存（新規 or 更新）— 日時はPHP側でセット
 *
 * @param array $data  slug / redirect_type / redirect_url / memo / categories / id(任意)
 */
function hxsr_save_link( array $data ): int|false {
	global $wpdb;
	$table = $wpdb->prefix . 'hxsr_links';
	$now   = current_time( 'mysql' );

	$type = hxsr_sanitize_redirect_type( $data['redirect_type'] ?? 'url' );

	$fields = [
		'slug'          => sanitize_text_field( $data['slug'] ),
		'redirect_type' => $type,
		'redirect_url'  => hxsr_sanitize_redirect_value( $type, $data['redirect_url'] ?? '' ),
		'memo'          => sanitize_textarea_field( $data['memo'] ?? '' ),
		'categories'    => hxsr_normalize_categories( $data['categories'] ?? [] ),
		'updated_at'    => $now,
	];
	$formats = [ '%s', '%s', '%s', '%s', '%s', '%s' ];

	// スラッグ重複（UNIQUE制約違反）は想定内のユーザーエラーであり、バグではない。
	// WP_DEBUG_DISPLAY が有効な環境だと $wpdb がエラーHTMLを直接echoしてしまい、
	// Ajaxレスポンスの手前に生HTMLが混入してJSONパースが壊れる（＝フロントでエラーが
	// 一切表示されない状態になる）。この呼び出しの間だけDBエラー出力を止める。
	$suppress = $wpdb->suppress_errors( true );

	if ( ! empty( $data['id'] ) ) {
		$result = $wpdb->update( $table, $fields, [ 'id' => (int) $data['id'] ], $formats, [ '%d' ] );
		$wpdb->suppress_errors( $suppress );
		return $result !== false ? (int) $data['id'] : false;
	}

	$fields['created_at'] = $now;
	$formats[]            = '%s';

	$result = $wpdb->insert( $table, $fields, $formats );
	$wpdb->suppress_errors( $suppress );
	return $result ? (int) $wpdb->insert_id : false;
}

/**
 * リンクを削除（スケジュールも含む）
 */
function hxsr_delete_link( int $id ): bool {
	global $wpdb;
	$wpdb->delete( $wpdb->prefix . 'hxsr_schedules', [ 'link_id' => $id ], [ '%d' ] );
	return (bool) $wpdb->delete( $wpdb->prefix . 'hxsr_links', [ 'id' => $id ], [ '%d' ] );
}

/**
 * アクセスカウントをインクリメント（IPは記録しない）
 */
function hxsr_increment_count( int $id ): void {
	global $wpdb;
	$table = $wpdb->prefix . 'hxsr_links';
	$wpdb->query(
		$wpdb->prepare(
			'UPDATE %i SET access_count = access_count + 1 WHERE id = %d',
			$table,
			$id
		)
	);
}

/**
 * アクセスカウントを0にリセットする
 */
function hxsr_reset_count( int $id ): bool {
	global $wpdb;
	$table = $wpdb->prefix . 'hxsr_links';
	return false !== $wpdb->update(
		$table,
		[ 'access_count' => 0 ],
		[ 'id' => $id ],
		[ '%d' ],
		[ '%d' ]
	);
}

/**
 * スケジュールを追加
 */
function hxsr_add_schedule( int $link_id, string $type, string $redirect_url, string $scheduled_at ): int|false {
	global $wpdb;
	$table  = $wpdb->prefix . 'hxsr_schedules';
	$type   = hxsr_sanitize_redirect_type( $type );
	$result = $wpdb->insert(
		$table,
		[
			'link_id'       => $link_id,
			'redirect_type' => $type,
			'redirect_url'  => hxsr_sanitize_redirect_value( $type, $redirect_url ),
			'scheduled_at'  => $scheduled_at,
			'applied'       => 0,
			'created_at'    => current_time( 'mysql' ),
		],
		[ '%d', '%s', '%s', '%s', '%d', '%s' ]
	);
	return $result ? (int) $wpdb->insert_id : false;
}

/**
 * リンクのスケジュール一覧を取得
 *
 * @return object[]
 */
function hxsr_get_schedules( int $link_id ): array {
	global $wpdb;
	$table = $wpdb->prefix . 'hxsr_schedules';
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT * FROM %i WHERE link_id = %d ORDER BY scheduled_at ASC',
			$table,
			$link_id
		)
	) ?: [];
}

/**
 * スケジュールを削除
 */
function hxsr_delete_schedule( int $schedule_id ): bool {
	global $wpdb;
	return (bool) $wpdb->delete(
		$wpdb->prefix . 'hxsr_schedules',
		[ 'id' => $schedule_id ],
		[ '%d' ]
	);
}

/**
 * 期限が来た未適用スケジュールをリンクに反映
 *
 * @param int $link_id 0なら全リンク対象（Cron用）、指定ありなら該当リンクのみ（アクセス時のlazy適用用）
 */
function hxsr_apply_due_schedules( int $link_id = 0 ): void {
	global $wpdb;
	$table_links = $wpdb->prefix . 'hxsr_links';
	$table_sched = $wpdb->prefix . 'hxsr_schedules';
	$now         = current_time( 'mysql' );

	if ( $link_id > 0 ) {
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE link_id = %d AND scheduled_at <= %s AND applied = 0 ORDER BY scheduled_at ASC',
				$table_sched,
				$link_id,
				$now
			)
		);
	} else {
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE scheduled_at <= %s AND applied = 0 ORDER BY scheduled_at ASC',
				$table_sched,
				$now
			)
		);
	}

	if ( ! $rows ) {
		return;
	}

	foreach ( $rows as $row ) {
		$wpdb->update(
			$table_links,
			[
				'redirect_type' => $row->redirect_type,
				'redirect_url'  => $row->redirect_url,
				'updated_at'    => $now,
			],
			[ 'id' => (int) $row->link_id ],
			[ '%s', '%s', '%s' ],
			[ '%d' ]
		);
		$wpdb->update(
			$table_sched,
			[ 'applied' => 1 ],
			[ 'id' => (int) $row->id ],
			[ '%d' ],
			[ '%d' ]
		);
	}
}

/**
 * Cronエントリポイント（後方互換のため旧名を維持）
 */
function hxsr_apply_scheduled_redirects(): void {
	hxsr_apply_due_schedules( 0 );
}

// ── ヘルパー ──────────────────────────────────────────────

/**
 * redirect_type を許可値に限定する
 */
function hxsr_sanitize_redirect_type( string $type ): string {
	return in_array( $type, [ 'url', 'post', 'media' ], true ) ? $type : 'url';
}

/**
 * redirect_type に応じて保存値をサニタイズする
 */
function hxsr_sanitize_redirect_value( string $type, string $value ): string {
	if ( 'url' === $type ) {
		return esc_url_raw( $value );
	}
	// post / media はIDを整数として保持
	return (string) absint( $value );
}

/**
 * リンクの実際のリダイレクト先URLを解決する
 */
function hxsr_resolve_redirect_url( object $link ): string {
	return hxsr_resolve_url( $link->redirect_type ?? 'url', $link->redirect_url ?? '' );
}

/**
 * type + value からURLを解決する
 *
 * post/media はIDから実行時に解決するため、
 * テスト環境と本番でドメイン・階層が違っても正しいURLになる。
 */
function hxsr_resolve_url( string $type, string $value ): string {
	switch ( $type ) {
		case 'post':
			$id  = absint( $value );
			$url = $id ? get_permalink( $id ) : '';
			return $url ?: '';

		case 'media':
			$id  = absint( $value );
			$url = $id ? wp_get_attachment_url( $id ) : '';
			return $url ?: '';

		default: // 'url'
			return esc_url_raw( $value );
	}
}

// phpcs:enable
