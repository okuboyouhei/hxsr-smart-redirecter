# HXSR — Smart Redirecter: API Reference

Version: 0.2.0

## DB Functions (includes/db.php)

| Function | Signature | Description |
|----------|-----------|-------------|
| `hxsr_create_table` | `(): void` | dbDelta で2テーブル作成 + db_version更新 |
| `hxsr_maybe_upgrade` | `(): void` | plugins_loaded でスキーマ差分適用 |
| `hxsr_get_link_by_slug` | `(string $slug): ?object` | スラッグでリンク取得 |
| `hxsr_get_link_by_id` | `(int $id): ?object` | IDでリンク取得 |
| `hxsr_get_links` | `(int $per_page, int $page, string $search = ''): array{links,total}` | 一覧。slug/redirect_url/memo/カテゴリ部分一致＋シリアル逆引き＋カテゴリ完全一致絞り込み（第4引数） |
| `hxsr_save_link` | `(array $data): int\|false` | 新規/更新（idキーで分岐）。日時はPHP側でセット |
| `hxsr_delete_link` | `(int $id): bool` | リンク＋スケジュール削除 |
| `hxsr_increment_count` | `(int $id): void` | アクセスカウント +1（IPなし） |
| `hxsr_reset_count` | `(int $id): bool` | アクセスカウントを0にリセット |
| `hxsr_normalize_categories` | `(array\|string): string` | カテゴリを保存形式 `,a,b,` に正規化 |
| `hxsr_parse_categories` | `(?string): array` | 保存形式を配列に戻す（NULL可） |
| `hxsr_get_all_categories` | `(): string[]` | 登録済み全カテゴリを重複なしで取得 |
| `hxsr_add_schedule` | `(int $link_id, string $type, string $url, string $dt): int\|false` | スケジュール追加 |
| `hxsr_get_schedules` | `(int $link_id): object[]` | スケジュール一覧 |
| `hxsr_delete_schedule` | `(int $schedule_id): bool` | スケジュール削除 |
| `hxsr_apply_due_schedules` | `(int $link_id = 0): void` | 期限到来分を適用。0=全リンク(cron)、ID指定=lazy適用 |
| `hxsr_apply_scheduled_redirects` | `(): void` | Cronエントリポイント（内部で上を呼ぶ） |
| `hxsr_sanitize_redirect_type` | `(string $type): string` | 'url'/'post'/'media' allowlist |
| `hxsr_sanitize_redirect_value` | `(string $type, string $value): string` | url=esc_url_raw / post,media=absint |
| `hxsr_resolve_redirect_url` | `(object $link): string` | リンク行→実URL解決 |
| `hxsr_resolve_url` | `(string $type, string $value): string` | type+値→実URL解決 |

## Redirect Functions (includes/redirect.php)

| Function | Signature | Description |
|----------|-----------|-------------|
| `hxsr_get_prefix` | `(): string` | 現在のプレフィックス取得 |
| `hxsr_get_short_url` | `(string $slug): string` | 完全なショートURLを返す |

## QR Functions (includes/qr.php)

| Function | Signature | Description |
|----------|-----------|-------------|
| `hxsr_generate_qr_png` | `(string $url, ?int $link_id): string\|false` | PNG バイナリ生成（外部API、admin限定） |
| `hxsr_qr_preview_url` | `(string $url): string` | 管理画面プレビュー用URL |

## Markdown Functions (includes/markdown.php)

| Function | Signature | Description |
|----------|-----------|-------------|
| `hxsr_link_to_markdown` | `(object $link, array $schedules): string` | MDテキスト生成 |
| `hxsr_fire_after_save` | `(object $link, array $schedules): void` | `hxsr_after_save` アクション発火 |

## Actions (fired by HXSR)

| Hook | Args | Description |
|------|------|-------------|
| `hxsr_after_save` | `object $link, object[] $schedules, string $markdown` | リンク保存後。HXMDブリッジ(v1.5.0+)がこれを購読 |

## Ajax Actions

| Action | Auth | Method | Description |
|--------|------|--------|-------------|
| `hxsr_save_link` | manage_options | POST | リンク保存（redirect_type対応） |
| `hxsr_delete_link` | manage_options | POST | リンク削除 |
| `hxsr_add_schedule` | manage_options | POST | スケジュール追加（redirect_type対応） |
| `hxsr_delete_schedule` | manage_options | POST | スケジュール削除 |
| `hxsr_get_schedules` | manage_options | POST | スケジュール一覧取得（label付き） |
| `hxsr_save_settings` | manage_options | POST | プレフィックス保存 |
| `hxsr_search_posts` | manage_options | POST | 投稿・固定ページのタイトル検索（20件） |
| `hxsr_get_media_url` | upload_files | POST | メディアID→URL取得 |
| `hxsr_reset_count` | manage_options | POST | アクセスカウントを0にリセット |
| `hxsr_check_slug` | manage_options | POST | スラッグ重複をリアルタイム判定（300msデバウンス） |
| `hxsr_qr` | manage_options | GET | QR PNG ダウンロード（nonce: hxsr_qr） |
| `hxsr_get_md` | manage_options | POST | MD をJSONで取得（フロントでコピー表示） |

POST系のnonceは `hxsr_admin`（`hxsr_qr` のみGET・専用nonce）。

## Subscribed Hooks

| Hook | Type | Description |
|------|------|-------------|
| `template_redirect` (priority 1) | action | リダイレクト処理（lazy適用込み） |
| `hxsr_cron_apply_scheduled` | cron action | スケジュール適用（hourly、バックストップ） |
| `init` | action | cron登録 |
| `plugins_loaded` | action | DBスキーマ差分適用 |
| `admin_menu` / `admin_enqueue_scripts` | action | 管理画面 |

## DB Schema

### {prefix}hxsr_links

| Column | Type | Description |
|--------|------|-------------|
| id | BIGINT UNSIGNED AUTO_INCREMENT | PK |
| slug | VARCHAR(200) UNIQUE | スラッグ |
| redirect_type | VARCHAR(20) | 'url' / 'post' / 'media' |
| redirect_url | TEXT | url=絶対URL / post=投稿ID / media=添付ID |
| memo | TEXT | 使用箇所メモ |
| access_count | BIGINT UNSIGNED | アクセス数（IPなし） |
| created_at | DATETIME | PHP側でセット |
| updated_at | DATETIME | PHP側でセット |

### {prefix}hxsr_schedules

| Column | Type | Description |
|--------|------|-------------|
| id | BIGINT UNSIGNED AUTO_INCREMENT | PK |
| link_id | BIGINT UNSIGNED | hxsr_links.id FK |
| redirect_type | VARCHAR(20) | 'url' / 'post' / 'media' |
| redirect_url | TEXT | 切り替え先（URLまたはID） |
| scheduled_at | DATETIME | 適用予定日時 |
| applied | TINYINT(1) | 適用済みフラグ |
| created_at | DATETIME | PHP側でセット |
