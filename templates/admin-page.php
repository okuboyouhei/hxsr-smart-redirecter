<?php
defined( 'ABSPATH' ) || exit;
/**
 * 管理画面テンプレート
 *
 * @var object[] $links
 * @var int      $total
 * @var string   $prefix
 * @var int      $pages
 * @var int      $cur_page
 */
?>
<div class="wrap hxsr-wrap" x-data="hxsrApp()" x-init="init()">

	<h1 class="wp-heading-inline">
		<?php esc_html_e( 'HXSR — Smart Redirecter', 'hxsr-smart-redirecter' ); ?>
	</h1>
	<span class="hxsr-version">v<?php echo esc_html( HXSR_VERSION ); ?></span>

	<!-- ── フラッシュメッセージ ────────────────────────── -->
	<template x-if="flash.message">
		<div :class="['notice', 'is-dismissible', flash.type === 'error' ? 'notice-error' : 'notice-success']"
			 class="hxsr-notice-margin">
			<p x-text="flash.message"></p>
		</div>
	</template>

	<!-- ── タブ ────────────────────────────────────────── -->
	<nav class="nav-tab-wrapper hxsr-tabs">
		<a href="#links"    @click.prevent="tab='links'"    :class="{'nav-tab-active': tab==='links'}"    class="nav-tab"><?php esc_html_e( 'Links', 'hxsr-smart-redirecter' ); ?></a>
		<a href="#settings" @click.prevent="tab='settings'" :class="{'nav-tab-active': tab==='settings'}" class="nav-tab"><?php esc_html_e( 'Settings', 'hxsr-smart-redirecter' ); ?></a>
	</nav>

	<!-- ═══ LINKS タブ ════════════════════════════════════ -->
	<div x-show="tab === 'links'">

		<div class="hxsr-toolbar-row">
			<button class="button button-primary" @click="openNew()">
				+ <?php esc_html_e( 'Add New Link', 'hxsr-smart-redirecter' ); ?>
			</button>
			<form method="get" class="hxsr-search">
				<input type="hidden" name="page" value="hxsr-smart-redirecter" />
				<?php if ( $category ) : ?>
					<input type="hidden" name="hxsr_cat" value="<?php echo esc_attr( $category ); ?>" />
				<?php endif; ?>
				<input type="search" name="hxsr_s" value="<?php echo esc_attr( $search ); ?>"
					placeholder="<?php esc_attr_e( 'Search slug, URL, memo, category, SN…', 'hxsr-smart-redirecter' ); ?>" />
				<button class="button"><?php esc_html_e( 'Search', 'hxsr-smart-redirecter' ); ?></button>
				<?php if ( $search ) : ?>
					<a class="button button-link-delete" href="<?php echo esc_url( add_query_arg( array_filter( [ 'page' => 'hxsr-smart-redirecter', 'hxsr_cat' => $category ] ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Clear', 'hxsr-smart-redirecter' ); ?></a>
				<?php endif; ?>
			</form>
		</div>

		<?php if ( $all_categories ) : ?>
			<div class="hxsr-cat-filter">
				<a class="hxsr-tag hxsr-tag-filter<?php echo '' === $category ? ' is-active' : ''; ?>"
					href="<?php echo esc_url( add_query_arg( array_filter( [ 'page' => 'hxsr-smart-redirecter', 'hxsr_s' => $search ] ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'All', 'hxsr-smart-redirecter' ); ?></a>
				<?php foreach ( $all_categories as $hxsr_filter_cat ) : ?>
					<a class="hxsr-tag hxsr-tag-filter<?php echo $category === $hxsr_filter_cat ? ' is-active' : ''; ?>"
						href="<?php echo esc_url( add_query_arg( array_filter( [ 'page' => 'hxsr-smart-redirecter', 'hxsr_cat' => $hxsr_filter_cat, 'hxsr_s' => $search ] ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $hxsr_filter_cat ); ?></a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( $search || $category ) : ?>
			<p class="hxsr-search-note">
				<?php if ( $search && $category ) : ?>
					<?php
					/* translators: 1: result count, 2: search term, 3: category name */
					printf( esc_html__( '%1$d result(s) for "%2$s" in category "%3$s"', 'hxsr-smart-redirecter' ), (int) $total, esc_html( $search ), esc_html( $category ) );
					?>
				<?php elseif ( $search ) : ?>
					<?php
					/* translators: 1: result count, 2: search term */
					printf( esc_html__( '%1$d result(s) for "%2$s"', 'hxsr-smart-redirecter' ), (int) $total, esc_html( $search ) );
					?>
				<?php else : ?>
					<?php
					/* translators: 1: result count, 2: category name */
					printf( esc_html__( '%1$d link(s) in category "%2$s"', 'hxsr-smart-redirecter' ), (int) $total, esc_html( $category ) );
					?>
				<?php endif; ?>
			</p>
		<?php endif; ?>

		<table class="wp-list-table widefat fixed striped hxsr-table">
			<thead>
				<tr>
					<th class="hxsr-col-short-url"><?php esc_html_e( 'Short URL', 'hxsr-smart-redirecter' ); ?></th>
					<th><?php esc_html_e( 'Redirect To', 'hxsr-smart-redirecter' ); ?></th>
					<th class="hxsr-col-type"><?php esc_html_e( 'Type', 'hxsr-smart-redirecter' ); ?></th>
					<th class="hxsr-col-count"><?php esc_html_e( 'Count', 'hxsr-smart-redirecter' ); ?></th>
					<th class="hxsr-col-actions"><?php esc_html_e( 'Actions', 'hxsr-smart-redirecter' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $links ) : ?>
				<tr>
					<td colspan="5"><?php esc_html_e( 'No links yet. Add your first one!', 'hxsr-smart-redirecter' ); ?></td>
				</tr>
				<?php endif; ?>
				<?php foreach ( $links as $hxsr_link ) :
					$hxsr_short_url    = hxsr_get_short_url( $hxsr_link->slug );
					$hxsr_resolved_url = hxsr_resolve_redirect_url( $hxsr_link );
					$hxsr_type_label   = [
						'url'   => 'URL',
						'post'  => __( 'Post', 'hxsr-smart-redirecter' ),
						'media' => __( 'Media', 'hxsr-smart-redirecter' ),
					][ $hxsr_link->redirect_type ] ?? $hxsr_link->redirect_type;

					// post/mediaはラベル表示（タイトル or ファイル名）
					$hxsr_display_dest = $hxsr_link->redirect_url;
					if ( 'post' === $hxsr_link->redirect_type ) {
						$hxsr_post_title   = get_the_title( (int) $hxsr_link->redirect_url );
						$hxsr_display_dest = $hxsr_post_title ?: '#' . $hxsr_link->redirect_url;
					} elseif ( 'media' === $hxsr_link->redirect_type ) {
						$hxsr_att          = get_post( (int) $hxsr_link->redirect_url );
						$hxsr_display_dest = $hxsr_att ? $hxsr_att->post_title : '#' . $hxsr_link->redirect_url;
					}
				?>
				<tr>
					<td>
						<code><a href="<?php echo esc_url( $hxsr_short_url ); ?>" target="_blank"><?php echo esc_html( '/' . $prefix . '/' . $hxsr_link->slug ); ?></a></code>
						<div class="hxsr-link-meta">
							<span class="hxsr-serial">SN:<?php echo esc_html( sprintf( '%06d', (int) $hxsr_link->id ) ); ?></span>
							<?php if ( $hxsr_link->memo ) : ?>
								<span class="hxsr-memo-icon" title="<?php echo esc_attr( $hxsr_link->memo ); ?>"><span class="dashicons dashicons-edit-page"></span></span>
							<?php endif; ?>
						</div>
						<?php $hxsr_cats = hxsr_parse_categories( $hxsr_link->categories ?? '' ); ?>
						<?php if ( $hxsr_cats ) : ?>
							<div class="hxsr-link-cats">
								<?php foreach ( $hxsr_cats as $hxsr_cat ) : ?>
									<a class="hxsr-tag hxsr-tag-link"
										href="<?php echo esc_url( add_query_arg( [ 'page' => 'hxsr-smart-redirecter', 'hxsr_cat' => $hxsr_cat ], admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $hxsr_cat ); ?></a>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</td>
					<td class="hxsr-redirect-url">
						<?php if ( $hxsr_resolved_url ) : ?>
							<a href="<?php echo esc_url( $hxsr_resolved_url ); ?>" target="_blank" title="<?php echo esc_attr( $hxsr_resolved_url ); ?>">
								<?php echo esc_html( $hxsr_display_dest ); ?>
							</a>
						<?php else : ?>
							<span class="hxsr-unresolved"><?php echo esc_html( $hxsr_display_dest ); ?></span>
						<?php endif; ?>
					</td>
					<td><span class="hxsr-type-badge hxsr-type-<?php echo esc_attr( $hxsr_link->redirect_type ); ?>"><?php echo esc_html( $hxsr_type_label ); ?></span></td>
					<td class="hxsr-count">
						<?php echo esc_html( number_format_i18n( (int) $hxsr_link->access_count ) ); ?>
						<button type="button" class="hxsr-count-reset" title="<?php esc_attr_e( 'Reset count to 0', 'hxsr-smart-redirecter' ); ?>"
							@click="resetCount(<?php echo (int) $hxsr_link->id; ?>)">
							<span class="dashicons dashicons-image-rotate"></span>
						</button>
					</td>
					<td class="hxsr-actions">
						<button class="button button-small"
							@click="openEdit(<?php echo (int) $hxsr_link->id; ?>, <?php echo esc_attr( wp_json_encode( [
								'slug'           => $hxsr_link->slug,
								'redirect_type'  => $hxsr_link->redirect_type,
								'redirect_url'   => $hxsr_link->redirect_url,
								'redirect_label' => $hxsr_display_dest,
								'memo'           => $hxsr_link->memo,
								'categories'     => hxsr_parse_categories( $hxsr_link->categories ?? '' ),
								'short_url'      => $hxsr_short_url,
							] ) ); ?>)">
							<?php esc_html_e( 'Edit', 'hxsr-smart-redirecter' ); ?>
						</button>
						<a class="button button-small" href="<?php echo esc_url( add_query_arg( [ 'action' => 'hxsr_qr', 'id' => $hxsr_link->id, 'serial' => '0', 'nonce' => wp_create_nonce( 'hxsr_qr' ) ], admin_url( 'admin-ajax.php' ) ) ); ?>" download>QR</a>
						<button class="button button-small" @click="showMd(<?php echo (int) $hxsr_link->id; ?>)">MD</button>
						<button class="button button-small button-link-delete" @click="deleteLink(<?php echo (int) $hxsr_link->id; ?>)">
							<?php esc_html_e( 'Delete', 'hxsr-smart-redirecter' ); ?>
						</button>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $pages > 1 ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<?php echo wp_kses_post( paginate_links( [
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'current'   => $cur_page,
					'total'     => $pages,
					'prev_text' => '&laquo;',
					'next_text' => '&raquo;',
				] ) ); ?>
			</div>
		</div>
		<?php endif; ?>

	</div><!-- /links tab -->

	<!-- ═══ SETTINGS タブ ═════════════════════════════════ -->
	<div x-show="tab === 'settings'" class="hxsr-settings-panel">
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="hxsr-prefix"><?php esc_html_e( 'URL Prefix', 'hxsr-smart-redirecter' ); ?></label>
				</th>
				<td>
					<code><?php echo esc_html( home_url( '/' ) ); ?></code>
					<input type="text" id="hxsr-prefix" x-model="settings.prefix"
						class="regular-text hxsr-input-prefix"
						pattern="[a-zA-Z0-9\-_]+" />
					<code>/{slug}/</code>
					<p class="description">
						<?php esc_html_e( 'Letters, numbers, hyphens and underscores only. Default: go', 'hxsr-smart-redirecter' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<button class="button button-primary" @click="saveSettings()">
			<?php esc_html_e( 'Save Settings', 'hxsr-smart-redirecter' ); ?>
		</button>
	</div>

	<!-- ═══ モーダル（新規・編集）════════════════════════ -->
	<div x-show="modal.open" x-cloak class="hxsr-modal-overlay" @click.self="modal.open = false">
		<div class="hxsr-modal">
			<h2 x-text="modal.id ? '<?php esc_html_e( 'Edit Link', 'hxsr-smart-redirecter' ); ?>' : '<?php esc_html_e( 'New Link', 'hxsr-smart-redirecter' ); ?>'"></h2>

			<div x-show="modalError" x-cloak x-ref="modalErrorEl" class="hxsr-modal-error" x-text="modalError"></div>

			<table class="form-table hxsr-form-table-flush">
				<tr>
					<th><label><?php esc_html_e( 'Slug', 'hxsr-smart-redirecter' ); ?> <span class="required">*</span></label></th>
					<td>
						<code x-text="settings.prefix + '/'"></code>
						<input type="text" x-model="modal.slug" class="regular-text hxsr-input-slug"
							:class="{ 'hxsr-input-error': modal.slugTaken }"
							placeholder="summer-sale" pattern="[a-zA-Z0-9\-_]+" />
						<span x-show="modal.slugChecking" class="hxsr-slug-checking"><?php esc_html_e( 'Checking…', 'hxsr-smart-redirecter' ); ?></span>
						<p class="hxsr-slug-taken" x-show="modal.slugTaken" x-cloak>
							<?php esc_html_e( 'This slug is already in use. Please choose a different one.', 'hxsr-smart-redirecter' ); ?>
						</p>
						<p class="description" x-show="modal.slug && !modal.slugTaken">
							<a :href="hxsrAdmin.homeUrl + settings.prefix + '/' + modal.slug + '/'" target="_blank"
							   x-text="hxsrAdmin.homeUrl + settings.prefix + '/' + modal.slug + '/'"></a>
						</p>
					</td>
				</tr>
				<tr>
					<th><label><?php esc_html_e( 'Redirect To', 'hxsr-smart-redirecter' ); ?> <span class="required">*</span></label></th>
					<td>
						<!-- タイプ選択 -->
						<div class="hxsr-type-selector">
							<label class="hxsr-radio">
								<input type="radio" x-model="modal.redirect_type" value="url" @change="onTypeChange('modal')" />
								<?php esc_html_e( 'URL', 'hxsr-smart-redirecter' ); ?>
							</label>
							<label class="hxsr-radio">
								<input type="radio" x-model="modal.redirect_type" value="post" @change="onTypeChange('modal')" />
								<?php esc_html_e( 'Post / Page', 'hxsr-smart-redirecter' ); ?>
							</label>
							<label class="hxsr-radio">
								<input type="radio" x-model="modal.redirect_type" value="media" @change="onTypeChange('modal')" />
								<?php esc_html_e( 'Media', 'hxsr-smart-redirecter' ); ?>
							</label>
						</div>

						<!-- URL 入力 -->
						<div x-show="modal.redirect_type === 'url'" class="hxsr-mt-6">
							<input type="url" x-model="modal.redirect_url" class="large-text"
								placeholder="https://example.com/page/" />
						</div>

						<!-- 投稿選択 -->
						<div x-show="modal.redirect_type === 'post'" class="hxsr-mt-6">
							<div x-show="modal.redirect_label" class="hxsr-selected-item">
								<strong x-text="modal.redirect_label"></strong>
								<button type="button" class="button button-small" @click="modal.redirect_url=''; modal.redirect_label=''">✕</button>
							</div>
							<div x-show="!modal.redirect_label" class="hxsr-inline-row">
								<input type="text" x-model="modal.redirect_url" class="regular-text"
									placeholder="<?php esc_attr_e( 'Search by title...', 'hxsr-smart-redirecter' ); ?>"
									@keydown.enter.prevent="searchPosts('modal')" />
								<button type="button" class="button" @click="searchPosts('modal')">
									<?php esc_html_e( 'Search', 'hxsr-smart-redirecter' ); ?>
								</button>
							</div>
							<!-- 検索結果 -->
							<ul x-show="postSearch.results.length && postSearch.target === 'modal'" class="hxsr-post-results">
								<template x-for="p in postSearch.results" :key="p.id">
									<li @click="selectPost(p)">
										<span x-text="p.title"></span>
										<small x-text="p.type" class="hxsr-post-type"></small>
									</li>
								</template>
							</ul>
							<p x-show="postSearch.loading && postSearch.target === 'modal'" class="description"><?php esc_html_e( 'Searching...', 'hxsr-smart-redirecter' ); ?></p>
						</div>

						<!-- メディア選択 -->
						<div x-show="modal.redirect_type === 'media'" class="hxsr-mt-6">
							<div x-show="modal.redirect_label" class="hxsr-selected-item">
								<strong x-text="modal.redirect_label"></strong>
								<button type="button" class="button button-small" @click="modal.redirect_url=''; modal.redirect_label=''">✕</button>
							</div>
							<button x-show="!modal.redirect_label" type="button" class="button"
								@click="openMediaPicker('modal')">
								<span class="dashicons dashicons-admin-media"></span><?php esc_html_e( 'Select from Media Library', 'hxsr-smart-redirecter' ); ?>
							</button>
						</div>
					</td>
				</tr>
				<tr>
					<th><label><?php esc_html_e( 'Categories', 'hxsr-smart-redirecter' ); ?></label></th>
					<td>
						<div class="hxsr-tag-field">
							<template x-for="cat in modal.categories" :key="cat">
								<span class="hxsr-tag">
									<span x-text="cat"></span>
									<button type="button" class="hxsr-tag-remove" @click="removeCategory(cat)"
										:aria-label="'<?php echo esc_js( __( 'Remove', 'hxsr-smart-redirecter' ) ); ?> ' + cat">&times;</button>
								</span>
							</template>
							<input type="text" x-model="catInput" class="hxsr-tag-input"
								placeholder="<?php esc_attr_e( 'Add a category and press Enter', 'hxsr-smart-redirecter' ); ?>"
								@keydown.enter.prevent="addCategory()"
								@keydown.backspace="if (!catInput && modal.categories.length) removeCategory(modal.categories[modal.categories.length - 1])" />
						</div>
						<div class="hxsr-tag-suggest" x-show="categorySuggestions().length" x-cloak>
							<span class="hxsr-tag-suggest-label"><?php esc_html_e( 'Existing:', 'hxsr-smart-redirecter' ); ?></span>
							<template x-for="s in categorySuggestions()" :key="s">
								<button type="button" class="hxsr-tag hxsr-tag-ghost" @click="addCategory(s)" x-text="s"></button>
							</template>
						</div>
						<p class="description"><?php esc_html_e( 'Group links by campaign, client, or medium. Commas are not allowed in category names.', 'hxsr-smart-redirecter' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label><?php esc_html_e( 'Memo', 'hxsr-smart-redirecter' ); ?></label></th>
					<td>
						<textarea x-model="modal.memo" class="large-text" rows="3"
							placeholder="<?php esc_attr_e( 'e.g. Used in summer 2024 flyer, QR on p.3', 'hxsr-smart-redirecter' ); ?>"></textarea>
					</td>
				</tr>
			</table>

			<!-- QRプレビュー -->
			<div x-show="modal.slug && modal.redirect_url" class="hxsr-qr-preview">
				<h3><?php esc_html_e( 'QR Code Preview', 'hxsr-smart-redirecter' ); ?></h3>
				<img :src="qrPreviewUrl()" alt="QR Preview" class="hxsr-qr-img" />
				<div x-show="modal.id" class="hxsr-mt-8">
					<a class="button" :href="qrDownloadUrl(false)" download>
						<span class="dashicons dashicons-download"></span><?php esc_html_e( 'Download PNG', 'hxsr-smart-redirecter' ); ?>
					</a>
					<a class="button" :href="qrDownloadUrl(true)" download>
						<span class="dashicons dashicons-download"></span><?php esc_html_e( 'Download PNG (with Serial)', 'hxsr-smart-redirecter' ); ?>
					</a>
				</div>
			</div>

			<!-- スケジュール（編集時のみ） -->
			<div x-show="modal.id" class="hxsr-schedules">
				<h3><?php esc_html_e( 'Scheduled Redirects', 'hxsr-smart-redirecter' ); ?></h3>

				<template x-if="modal.schedules.length">
					<table class="widefat hxsr-sched-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Type', 'hxsr-smart-redirecter' ); ?></th>
								<th><?php esc_html_e( 'Redirect To', 'hxsr-smart-redirecter' ); ?></th>
								<th><?php esc_html_e( 'Date/Time', 'hxsr-smart-redirecter' ); ?></th>
								<th><?php esc_html_e( 'Status', 'hxsr-smart-redirecter' ); ?></th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							<template x-for="sched in modal.schedules" :key="sched.id">
								<tr>
									<td><span :class="'hxsr-type-badge hxsr-type-' + sched.redirect_type" x-text="sched.redirect_type"></span></td>
									<td x-text="sched.label || sched.redirect_url" class="hxsr-redirect-url"></td>
									<td x-text="sched.scheduled_at"></td>
									<td x-text="sched.applied == 1 ? '✅ Applied' : '⏳ Pending'"></td>
									<td>
										<button class="button button-small button-link-delete"
											@click="deleteSchedule(sched.id)">
											<?php esc_html_e( 'Delete', 'hxsr-smart-redirecter' ); ?>
										</button>
									</td>
								</tr>
							</template>
						</tbody>
					</table>
				</template>

				<!-- スケジュール追加フォーム -->
				<div class="hxsr-add-schedule">
					<strong class="hxsr-add-schedule-title"><?php esc_html_e( 'Add Schedule', 'hxsr-smart-redirecter' ); ?></strong>

					<!-- スケジュールのタイプ選択 -->
					<div class="hxsr-type-selector">
						<label class="hxsr-radio">
							<input type="radio" x-model="newSched.redirect_type" value="url" @change="onTypeChange('sched')" />
							<?php esc_html_e( 'URL', 'hxsr-smart-redirecter' ); ?>
						</label>
						<label class="hxsr-radio">
							<input type="radio" x-model="newSched.redirect_type" value="post" @change="onTypeChange('sched')" />
							<?php esc_html_e( 'Post / Page', 'hxsr-smart-redirecter' ); ?>
						</label>
						<label class="hxsr-radio">
							<input type="radio" x-model="newSched.redirect_type" value="media" @change="onTypeChange('sched')" />
							<?php esc_html_e( 'Media', 'hxsr-smart-redirecter' ); ?>
						</label>
					</div>

					<div class="hxsr-sched-row">
						<!-- URL -->
						<div class="hxsr-field" x-show="newSched.redirect_type === 'url'">
							<label><?php esc_html_e( 'Redirect To', 'hxsr-smart-redirecter' ); ?></label>
							<input type="url" x-model="newSched.redirect_url" class="hxsr-input-url-wide"
								placeholder="https://example.com/" />
						</div>

						<!-- 投稿選択 -->
						<div class="hxsr-field" x-show="newSched.redirect_type === 'post'">
							<label><?php esc_html_e( 'Redirect To', 'hxsr-smart-redirecter' ); ?></label>
							<div x-show="newSched.redirect_label" class="hxsr-selected-item hxsr-mb-4">
								<strong x-text="newSched.redirect_label"></strong>
								<button type="button" class="button button-small" @click="newSched.redirect_url=''; newSched.redirect_label=''">✕</button>
							</div>
							<div x-show="!newSched.redirect_label" class="hxsr-inline-row hxsr-inline-row-tight">
								<input type="text" x-model="newSched.redirect_url" class="hxsr-input-search-narrow"
									placeholder="<?php esc_attr_e( 'Search...', 'hxsr-smart-redirecter' ); ?>"
									@keydown.enter.prevent="searchPosts('sched')" />
								<button type="button" class="button button-small" @click="searchPosts('sched')"><?php esc_html_e( 'Search', 'hxsr-smart-redirecter' ); ?></button>
							</div>
							<ul x-show="postSearch.results.length && postSearch.target === 'sched'" class="hxsr-post-results">
								<template x-for="p in postSearch.results" :key="p.id">
									<li @click="selectPost(p)">
										<span x-text="p.title"></span>
										<small x-text="p.type" class="hxsr-post-type"></small>
									</li>
								</template>
							</ul>
						</div>

						<!-- メディア選択 -->
						<div class="hxsr-field" x-show="newSched.redirect_type === 'media'">
							<label><?php esc_html_e( 'Redirect To', 'hxsr-smart-redirecter' ); ?></label>
							<div x-show="newSched.redirect_label" class="hxsr-selected-item">
								<strong x-text="newSched.redirect_label"></strong>
								<button type="button" class="button button-small" @click="newSched.redirect_url=''; newSched.redirect_label=''">✕</button>
							</div>
							<button x-show="!newSched.redirect_label" type="button" class="button button-small"
								@click="openMediaPicker('sched')">
								<span class="dashicons dashicons-admin-media"></span><?php esc_html_e( 'Select', 'hxsr-smart-redirecter' ); ?>
							</button>
						</div>

						<div class="hxsr-field">
							<label><?php esc_html_e( 'Date & Time', 'hxsr-smart-redirecter' ); ?></label>
							<input type="datetime-local" x-model="newSched.scheduled_at" />
						</div>
						<button class="button hxsr-sched-add" @click="addSchedule()">
							<?php esc_html_e( 'Add', 'hxsr-smart-redirecter' ); ?>
						</button>
					</div>
				</div>
			</div>

			<!-- MDエクスポート（編集時のみ） -->
			<div x-show="modal.id" class="hxsr-mt-16">
				<button class="button" @click="showMd(modal.id)">
					<span class="dashicons dashicons-media-text"></span><?php esc_html_e( 'Export as Markdown', 'hxsr-smart-redirecter' ); ?>
				</button>
			</div>

			<!-- ボタン -->
			<div class="hxsr-modal-footer">
				<button class="button button-primary" @click="saveLink()"
					:disabled="modal.slugTaken || modal.slugChecking || !modal.slug"
					:class="{ 'hxsr-btn-disabled': modal.slugTaken || modal.slugChecking || !modal.slug }">
					<?php esc_html_e( 'Save', 'hxsr-smart-redirecter' ); ?>
				</button>
				<button class="button" @click="modal.open = false">
					<?php esc_html_e( 'Close', 'hxsr-smart-redirecter' ); ?>
				</button>
			</div>
		</div>
	</div>

	<!-- ═══ MDビューア ═════════════════════════════════════ -->
	<div x-show="mdView.open" x-cloak class="hxsr-modal-overlay hxsr-md-overlay" @click.self="mdView.open = false">
		<div class="hxsr-modal hxsr-md-modal">
			<h2><?php esc_html_e( 'Markdown Export', 'hxsr-smart-redirecter' ); ?> <code x-show="mdView.slug" x-text="'hxsr-' + mdView.slug + '.md'"></code></h2>
			<p x-show="mdView.loading" class="description"><?php esc_html_e( 'Loading…', 'hxsr-smart-redirecter' ); ?></p>
			<textarea x-ref="mdArea" x-show="!mdView.loading" x-model="mdView.content" readonly rows="14" class="hxsr-md-textarea"></textarea>
			<div class="hxsr-modal-footer">
				<button class="button button-primary" @click="copyMd()"
					x-text="mdView.copied ? hxsrAdmin.i18n.copied : hxsrAdmin.i18n.copy"></button>
				<button class="button" @click="mdView.open = false">
					<?php esc_html_e( 'Close', 'hxsr-smart-redirecter' ); ?>
				</button>
			</div>
		</div>
	</div>

</div><!-- /wrap -->
