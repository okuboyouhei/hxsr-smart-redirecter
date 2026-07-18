/* HXSR Admin JS — Alpine.js component */
/* global hxsrAdmin, wp */

function hxsrApp() {
	return {
		tab: 'links',
		flash: { message: '', type: 'success' },
		modalError: '',
		mdView: { open: false, content: '', slug: '', copied: false, loading: false },

		settings: {
			prefix: hxsrAdmin.prefix,
		},

		modal: {
			open:          false,
			id:            null,
			slug:          '',
			redirect_type: 'url',   // 'url' | 'post' | 'media'
			redirect_url:  '',      // url=絶対URL / post=投稿ID / media=添付ファイルID
			redirect_label: '',     // post/media 選択時の表示ラベル
			memo:          '',
			categories:    [],     // タグ方式（複数）
			schedules:     [],
			slugChecking:  false,
			slugTaken:     false,
		},

		catInput: '',              // カテゴリ入力中の文字列

		slugCheckTimer: null,

		newSched: {
			redirect_type:  'url',
			redirect_url:   '',
			redirect_label: '',
			scheduled_at:   '',
		},

		// 投稿検索
		postSearch: {
			keyword: '',
			results: [],
			loading: false,
			target:  'modal', // 'modal' | 'sched'
		},

		init() {
			document.addEventListener( 'keydown', ( e ) => {
				if ( e.key === 'Escape' ) {
					this.modal.open = false;
					this.postSearch.results = [];
				}
			} );

			// スラッグ入力を監視してリアルタイムで重複チェック（デバウンス300ms）
			this.$watch( 'modal.slug', ( value ) => {
				clearTimeout( this.slugCheckTimer );
				this.modal.slugTaken = false;

				if ( ! value || ! /^[a-zA-Z0-9\-_]+$/.test( value ) ) {
					this.modal.slugChecking = false;
					return;
				}

				this.modal.slugChecking = true;
				this.slugCheckTimer = setTimeout( () => this.checkSlug( value ), 300 );
			} );
		},

		async checkSlug( slug ) {
			const fd = new FormData();
			fd.append( 'action', 'hxsr_check_slug' );
			fd.append( 'nonce',  hxsrAdmin.nonce );
			fd.append( 'slug',   slug );
			if ( this.modal.id ) fd.append( 'id', this.modal.id );

			try {
				const res  = await fetch( hxsrAdmin.ajaxUrl, { method: 'POST', body: fd } );
				const json = await res.json();
				// 入力が変わっている間に返ってきた古いレスポンスは無視
				if ( slug !== this.modal.slug ) return;
				this.modal.slugTaken = json.success && json.data.taken;
			} catch ( e ) {
				// チェック自体の失敗は保存をブロックしない（サーバー側の重複チェックが最終防波堤）
			} finally {
				if ( slug === this.modal.slug ) this.modal.slugChecking = false;
			}
		},

		// モーダル内をどこまでスクロールしていてもエラーが必ず視界に入るようにする
		scrollToModalError() {
			this.$nextTick( () => {
				this.$refs.modalErrorEl?.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			} );
		},

		// ─── フラッシュメッセージ ───────────────────────────
		showFlash( message, type = 'success' ) {
			this.flash = { message, type };
			setTimeout( () => { this.flash.message = ''; }, 4000 );
		},

		// ─── redirect_type 変更時のリセット ─────────────────
		onTypeChange( target ) {
			if ( target === 'modal' ) {
				this.modal.redirect_url   = '';
				this.modal.redirect_label = '';
			} else {
				this.newSched.redirect_url   = '';
				this.newSched.redirect_label = '';
			}
			this.postSearch.results = [];
		},

		// ─── モーダル開閉 ────────────────────────────────────
		// ─── カテゴリ（タグ方式）────────────────────────────
		addCategory( name ) {
			const value = ( name !== undefined ? name : this.catInput ).trim().replace( /,/g, '' );
			if ( ! value ) return;
			if ( ! this.modal.categories.includes( value ) ) {
				this.modal.categories.push( value );
			}
			this.catInput = '';
		},

		removeCategory( name ) {
			this.modal.categories = this.modal.categories.filter( c => c !== name );
		},

		// 入力中の文字にマッチする既存カテゴリ（未選択のものだけ）
		categorySuggestions() {
			const q = this.catInput.trim().toLowerCase();
			const pool = ( hxsrAdmin.categories || [] ).filter( c => ! this.modal.categories.includes( c ) );
			if ( ! q ) return pool.slice( 0, 8 );
			return pool.filter( c => c.toLowerCase().includes( q ) ).slice( 0, 8 );
		},

		openNew() {
			this.modalError = '';
			this.modal = {
				open: true, id: null,
				slug: '', redirect_type: 'url', redirect_url: '', redirect_label: '', memo: '',
				categories: [], schedules: [],
			};
			this.catInput = '';
			this.postSearch.results = [];
		},

		openEdit( id, data ) {
			this.modalError = '';
			this.modal = {
				open:           true,
				id:             id,
				slug:           data.slug,
				redirect_type:  data.redirect_type  || 'url',
				redirect_url:   data.redirect_url   || '',
				redirect_label: data.redirect_label || '',
				memo:           data.memo,
				categories:     Array.isArray( data.categories ) ? [ ...data.categories ] : [],
				schedules:      [],
			};
			this.catInput = '';
			this.postSearch.results = [];
			this.loadSchedules( id );
		},

		// ─── リダイレクト先の表示テキスト ───────────────────
		redirectDisplay( type, url, label ) {
			if ( type === 'post' || type === 'media' ) {
				return label || ( '#' + url );
			}
			return url;
		},

		// ─── スケジュール読み込み ────────────────────────────
		async loadSchedules( linkId ) {
			const fd = new FormData();
			fd.append( 'action',  'hxsr_get_schedules' );
			fd.append( 'nonce',   hxsrAdmin.nonce );
			fd.append( 'link_id', linkId );

			const res  = await fetch( hxsrAdmin.ajaxUrl, { method: 'POST', body: fd } );
			const json = await res.json();
			if ( json.success ) {
				this.modal.schedules = json.data.schedules;
			}
		},

		// ─── リンク保存 ──────────────────────────────────────
		async saveLink() {
			if ( this.modal.slugTaken ) return; // ボタンが無効化されているはずだが念のための二重チェック
			this.modalError = '';
			const fd = new FormData();
			fd.append( 'action',        'hxsr_save_link' );
			fd.append( 'nonce',         hxsrAdmin.nonce );
			fd.append( 'slug',          this.modal.slug );
			fd.append( 'redirect_type', this.modal.redirect_type );
			fd.append( 'redirect_url',  this.modal.redirect_url );
			fd.append( 'memo',          this.modal.memo );
			// 未確定の入力が残っていても取りこぼさない
			if ( this.catInput.trim() ) this.addCategory();
			this.modal.categories.forEach( c => fd.append( 'categories[]', c ) );
			if ( this.modal.id ) fd.append( 'id', this.modal.id );

			try {
				const res  = await fetch( hxsrAdmin.ajaxUrl, { method: 'POST', body: fd } );
				const json = await res.json();

				if ( json.success ) {
					this.showFlash( json.data.message );
					this.modal.id = json.data.id;
					setTimeout( () => location.reload(), 800 );
				} else {
					// モーダルが開いている間、ページ上部のフラッシュは見えないためモーダル内に表示
					this.modalError = json.data.message || hxsrAdmin.i18n.error;
					this.scrollToModalError();
				}
			} catch ( e ) {
				this.modalError = hxsrAdmin.i18n.error;
				this.scrollToModalError();
			}
		},

		// ─── リンク削除 ──────────────────────────────────────
		async deleteLink( id ) {
			if ( ! confirm( hxsrAdmin.i18n.confirmDelete ) ) return;

			const fd = new FormData();
			fd.append( 'action', 'hxsr_delete_link' );
			fd.append( 'nonce',  hxsrAdmin.nonce );
			fd.append( 'id',     id );

			const res  = await fetch( hxsrAdmin.ajaxUrl, { method: 'POST', body: fd } );
			const json = await res.json();

			if ( json.success ) {
				this.showFlash( json.data.message );
				setTimeout( () => location.reload(), 800 );
			} else {
				this.showFlash( json.data.message, 'error' );
			}
		},

		// ─── 投稿検索 ────────────────────────────────────────
		async searchPosts( target ) {
			this.postSearch.target  = target;
			this.postSearch.loading = true;
			this.postSearch.results = [];

			const keyword = target === 'modal'
				? this.modal.redirect_url
				: this.newSched.redirect_url;

			const fd = new FormData();
			fd.append( 'action',  'hxsr_search_posts' );
			fd.append( 'nonce',   hxsrAdmin.nonce );
			fd.append( 'keyword', keyword );

			const res  = await fetch( hxsrAdmin.ajaxUrl, { method: 'POST', body: fd } );
			const json = await res.json();
			this.postSearch.loading = false;

			if ( json.success ) {
				this.postSearch.results = json.data.posts;
			}
		},

		selectPost( post ) {
			const target = this.postSearch.target;
			if ( target === 'modal' ) {
				this.modal.redirect_url   = String( post.id );
				this.modal.redirect_label = post.title + ' (' + post.type + ')';
			} else {
				this.newSched.redirect_url   = String( post.id );
				this.newSched.redirect_label = post.title + ' (' + post.type + ')';
			}
			this.postSearch.results = [];
		},

		// ─── メディアライブラリ ──────────────────────────────
		openMediaPicker( target ) {
			const frame = wp.media( {
				title:    hxsrAdmin.i18n.selectMedia,
				button:   { text: hxsrAdmin.i18n.selectMedia },
				multiple: false,
			} );

			frame.on( 'select', () => {
				const att = frame.state().get( 'selection' ).first().toJSON();
				if ( target === 'modal' ) {
					this.modal.redirect_url   = String( att.id );
					this.modal.redirect_label = att.filename || att.title;
				} else {
					this.newSched.redirect_url   = String( att.id );
					this.newSched.redirect_label = att.filename || att.title;
				}
			} );

			frame.open();
		},

		// ─── スケジュール追加 ────────────────────────────────
		async addSchedule() {
			if ( ! this.newSched.redirect_url || ! this.newSched.scheduled_at ) return;

			const fd = new FormData();
			fd.append( 'action',        'hxsr_add_schedule' );
			fd.append( 'nonce',         hxsrAdmin.nonce );
			fd.append( 'link_id',       this.modal.id );
			fd.append( 'redirect_type', this.newSched.redirect_type );
			fd.append( 'redirect_url',  this.newSched.redirect_url );
			fd.append( 'scheduled_at',  this.newSched.scheduled_at );

			try {
				const res  = await fetch( hxsrAdmin.ajaxUrl, { method: 'POST', body: fd } );
				const json = await res.json();

				if ( json.success ) {
					this.modalError = '';
					this.newSched = { redirect_type: 'url', redirect_url: '', redirect_label: '', scheduled_at: '' };
					await this.loadSchedules( this.modal.id );
					this.showFlash( json.data.message );
				} else {
					this.modalError = json.data.message || hxsrAdmin.i18n.error;
					this.scrollToModalError();
				}
			} catch ( e ) {
				this.modalError = hxsrAdmin.i18n.error;
				this.scrollToModalError();
			}
		},

		// ─── スケジュール削除 ────────────────────────────────
		async deleteSchedule( scheduleId ) {
			if ( ! confirm( hxsrAdmin.i18n.confirmSched ) ) return;

			const fd = new FormData();
			fd.append( 'action',      'hxsr_delete_schedule' );
			fd.append( 'nonce',       hxsrAdmin.nonce );
			fd.append( 'schedule_id', scheduleId );

			const res  = await fetch( hxsrAdmin.ajaxUrl, { method: 'POST', body: fd } );
			const json = await res.json();

			if ( json.success ) {
				await this.loadSchedules( this.modal.id );
				this.showFlash( json.data.message );
			} else {
				this.modalError = json.data.message || hxsrAdmin.i18n.error;
			}
		},

		// ─── アクセスカウントリセット ─────────────────────────
		async resetCount( id ) {
			if ( ! confirm( hxsrAdmin.i18n.confirmReset ) ) return;

			const fd = new FormData();
			fd.append( 'action', 'hxsr_reset_count' );
			fd.append( 'nonce',  hxsrAdmin.nonce );
			fd.append( 'id',     id );

			try {
				const res  = await fetch( hxsrAdmin.ajaxUrl, { method: 'POST', body: fd } );
				const json = await res.json();

				if ( json.success ) {
					this.showFlash( json.data.message );
					setTimeout( () => location.reload(), 600 );
				} else {
					this.showFlash( json.data.message, 'error' );
				}
			} catch ( e ) {
				this.showFlash( hxsrAdmin.i18n.error, 'error' );
			}
		},

		// ─── 設定保存 ────────────────────────────────────────
		async saveSettings() {
			const fd = new FormData();
			fd.append( 'action', 'hxsr_save_settings' );
			fd.append( 'nonce',  hxsrAdmin.nonce );
			fd.append( 'prefix', this.settings.prefix );

			const res  = await fetch( hxsrAdmin.ajaxUrl, { method: 'POST', body: fd } );
			const json = await res.json();

			if ( json.success ) {
				hxsrAdmin.prefix = json.data.prefix;
				this.showFlash( json.data.message );
			} else {
				this.showFlash( json.data.message, 'error' );
			}
		},

		// ─── QR URL生成 ──────────────────────────────────────
		qrPreviewUrl() {
			const shortUrl = hxsrAdmin.homeUrl + this.settings.prefix + '/' + this.modal.slug + '/';
			return 'https://api.qrserver.com/v1/create-qr-code/?size=150x150&data='
				+ encodeURIComponent( shortUrl ) + '&format=png&margin=10';
		},

		qrDownloadUrl( serial ) {
			return hxsrAdmin.ajaxUrl
				+ '?action=hxsr_qr'
				+ '&id=' + this.modal.id
				+ '&serial=' + ( serial ? '1' : '0' )
				+ '&nonce=' + hxsrAdmin.qrNonce;
		},

		// ─── MD ビューア ─────────────────────────────────────
		async showMd( id ) {
			this.mdView = { open: true, content: '', slug: '', copied: false, loading: true };

			const fd = new FormData();
			fd.append( 'action', 'hxsr_get_md' );
			fd.append( 'nonce',  hxsrAdmin.nonce );
			fd.append( 'id',     id );

			try {
				const res  = await fetch( hxsrAdmin.ajaxUrl, { method: 'POST', body: fd } );
				const json = await res.json();
				if ( json.success ) {
					this.mdView.content = json.data.markdown;
					this.mdView.slug    = json.data.slug;
				} else {
					this.mdView.content = json.data.message || hxsrAdmin.i18n.error;
				}
			} catch ( e ) {
				this.mdView.content = hxsrAdmin.i18n.error;
			}
			this.mdView.loading = false;
		},

		async copyMd() {
			let ok = false;
			// http環境（.localなど）では navigator.clipboard が使えないためフォールバック必須
			try {
				await navigator.clipboard.writeText( this.mdView.content );
				ok = true;
			} catch ( e ) {
				const ta = this.$refs.mdArea;
				if ( ta ) {
					ta.focus();
					ta.select();
					ok = document.execCommand( 'copy' );
				}
			}
			if ( ok ) {
				this.mdView.copied = true;
				setTimeout( () => { this.mdView.copied = false; }, 2000 );
			}
		},
	};
}
