/**
 * 设置页交互：测试连接 / 检测模型 / 预设地址。
 * 依赖 jQuery（由 wp_enqueue_script 声明依赖）。
 */
( function ( $ ) {
	'use strict';

	var TEXT_DOMAIN = 'alexblair-ai-failover-connector';

	/**
	 * 翻译辅助（与连接器卡片模块共用同一 text domain）。
	 *
	 * @param {string} text 源字符串。
	 * @return {string} 译文。
	 */
	function t( text ) {
		return window.wp && window.wp.i18n ? window.wp.i18n.__( text, TEXT_DOMAIN ) : text;
	}

	if ( typeof abOaic === 'undefined' ) {
		return;
	}

	/**
	 * 收集当前表单里的连接参数（允许未保存就测试）。
	 *
	 * @return {Object} AJAX 参数。
	 */
	function collect() {
		return {
			nonce: abOaic.nonce,
			base_url: $( '#alexblair_ai_failover_base_url' ).val(),
			api_key: $( '#alexblair_ai_failover_api_key' ).val(),
			headers: $( '#alexblair_ai_failover_headers' ).val(),
			timeout: $( '#alexblair_ai_failover_timeout' ).val(),
			sslverify: $( 'input[name="sslverify"]' ).is( ':checked' ) ? 1 : 0,
			preset: $( '#alexblair_ai_failover_preset' ).val(),
			manual_models: $( '#alexblair_ai_failover_manual_models' ).val(),
			locale: $( '#alexblair_ai_failover_locale' ).val()
		};
	}

	/**
	 * 显示结果提示。
	 *
	 * @param {string} message 提示文本。
	 * @param {boolean} ok 是否成功。
	 */
	function showNotice( message, ok ) {
		var $box = $( '#alexblair_ai_failover_result' );
		$box.removeClass( 'notice-success notice-error' )
			.addClass( ok ? 'notice-success' : 'notice-error' )
			.html( '<p>' + $( '<div>' ).text( message ).html() + '</p>' )
			.show();
	}

	/**
	 * 统一的 AJAX 错误处理。
	 *
	 * @param {Object} xhr jqXHR。
	 */
	function onError( xhr ) {
		var message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
			? xhr.responseJSON.data.message
			: t( 'Request failed: ' ) + xhr.status + ' ' + xhr.statusText;
		showNotice( message, false );
	}

	$( '#alexblair_ai_failover_test' ).on( 'click', function () {
		var data = $.extend( collect(), { action: 'alexblair_ai_failover_test' } );
		$( '#alexblair_ai_failover_spinner' ).addClass( 'is-active' );
		$.post( abOaic.ajaxurl, data, null, 'json' )
			.done( function ( response ) {
				if ( response.success ) {
					showNotice( response.data.message, true );
				} else {
					showNotice( response.data && response.data.message ? response.data.message : t( 'Unknown error' ), false );
				}
			} )
			.fail( onError )
			.always( function () {
				$( '#alexblair_ai_failover_spinner' ).removeClass( 'is-active' );
			} );
	} );

	$( '#alexblair_ai_failover_detect' ).on( 'click', function () {
		var data = $.extend( collect(), { action: 'alexblair_ai_failover_detect' } );
		$( '#alexblair_ai_failover_spinner' ).addClass( 'is-active' );
		$.post( abOaic.ajaxurl, data, null, 'json' )
			.done( function ( response ) {
				if ( response.success ) {
					showNotice( response.data.message, true );
					if ( response.data.html ) {
						renderModels( response.data.html );
					}
				} else {
					showNotice( response.data && response.data.message ? response.data.message : t( 'Unknown error' ), false );
				}
			} )
			.fail( onError )
			.always( function () {
				$( '#alexblair_ai_failover_spinner' ).removeClass( 'is-active' );
			} );
	} );

	/**
	 * 初始化模型参数：二次确认后按接口数据重建，丢弃全部人工修改。
	 * 这是破坏性操作，用户必须先明确确认。
	 */
	$( '#alexblair_ai_failover_reset' ).on( 'click', function () {
		if ( ! window.confirm(
			t( 'Initialize model parameters?\\n\\nAll manual changes (capabilities, modalities, context window, and enabled/disabled states) will be cleared. The catalog will be rebuilt from the endpoint data only.' )
		) ) {
			return;
		}

		var data = $.extend( collect(), { action: 'alexblair_ai_failover_reset' } );
		$( '#alexblair_ai_failover_spinner' ).addClass( 'is-active' );
		$.post( abOaic.ajaxurl, data, null, 'json' )
			.done( function ( response ) {
				if ( response.success ) {
					showNotice( response.data.message, true );
					if ( response.data.html ) {
						renderModels( response.data.html );
					}
				} else {
					showNotice( response.data && response.data.message ? response.data.message : t( 'Unknown error' ), false );
				}
			} )
			.fail( onError )
			.always( function () {
				$( '#alexblair_ai_failover_spinner' ).removeClass( 'is-active' );
			} );
	} );

	/**
	 * 选择服务商预设：自动填入地址、展示名和推荐模型。
	 * 预设数据由 PHP 本地化注入 abOaic.presets（来自 models.dev，MIT）。
	 */
	$( '#alexblair_ai_failover_preset' ).on( 'change', function () {
		var id = String( $( this ).val() || '' );
		var found = null;
		for ( var i = 0; i < abOaic.presets.length; i++ ) {
			if ( abOaic.presets[ i ].id === id ) {
				found = abOaic.presets[ i ];
				break;
			}
		}

		if ( ! found ) {
			$( '#alexblair_ai_failover_preset_note' ).text( 'Custom mode: enter the base URL manually; you can click「Test connection」to verify.' );
			return;
		}

		$( '#alexblair_ai_failover_base_url' ).val( found.base_url );
		$( '#alexblair_ai_failover_display_name' ).val( found.name );
		$( '#alexblair_ai_failover_manual_models' ).val( ( found.models || [] ).join( ', ' ) );

		var bits = [ found.name ];
		if ( found.env && found.env.length ) {
			bits.push( t( 'Key environment variable: ' ) + found.env.join( ', ' ) );
		}
		if ( found.models && found.models.length ) {
			bits.push( t( 'Recommended models: ' ) + found.models.join( ', ' ) );
		}
		if ( found.doc ) {
			bits.push( t( 'Docs: ' ) + found.doc );
		}
		$( '#alexblair_ai_failover_preset_note' ).text( bits.join( ' ｜ ' ) );
		updatePreview();
	} );

	/**
	 * 实时显示最终会请求的 URL，并提醒缺少 /v1 的情况。
	 */
	function updatePreview() {
		var raw = String( $( '#alexblair_ai_failover_base_url' ).val() || '' ).trim();
		var base = raw.replace( /\/+$/, '' );
		var models = base ? base + '/models' : '—';
		var chat = base ? base + '/chat/completions' : '—';

		$( '#alexblair_ai_failover_preview_models' ).text( models );
		$( '#alexblair_ai_failover_preview_chat' ).text( chat );

		// 仅有协议+主机、没有任何路径时提示（多数兼容端点需要 /v1）。
		var hasPath = /^https?:\/\/[^/]+\/.+/.test( base );
		$( '#alexblair_ai_failover_url_warning' ).toggle( '' !== base && ! hasPath );
	}

	$( '#alexblair_ai_failover_base_url' ).on( 'input change', updatePreview );
	updatePreview();

	/**
	 * 批量勾选/取消「启用」。用事件委托，兼容 AJAX 检测后卡片区被整体替换的情况。
	 *
	 * @param {boolean} checked 是否全选。
	 */
	function toggleAllEnabled( checked ) {
		$( '#alexblair_ai_failover_grid input[type="checkbox"][name$="[enabled]"]' ).prop( 'checked', checked );
	}

	/**
	 * 用 AJAX 返回的 HTML 重绘卡片区，并保留用户当前的筛选词。
	 *
	 * @param {string} html 服务端渲染的卡片区 HTML。
	 */
	function renderModels( html ) {
		var keyword = String( $( '#alexblair_ai_failover_search' ).val() || '' );
		$( '#alexblair_ai_failover_models_wrap' ).html( html );
		$( '#alexblair_ai_failover_search' ).val( keyword );
		refreshCards();
	}

	/**
	 * 刷新启用计数、卡片状态与筛选结果。
	 * 重新检测 / 初始化会整块替换 HTML，因此每次重绘后都要重新计算。
	 */
	function refreshCards() {
		var $grid  = $( '#alexblair_ai_failover_grid' );
		if ( ! $grid.length ) {
			return;
		}
		var $cards = $grid.children( '.alexblair-ai-failover-card' );
		var enabled = 0;
		var keyword = String( $( '#alexblair_ai_failover_search' ).val() || '' ).toLowerCase();
		var visible = 0;

		$cards.each( function () {
			var $card   = $( this );
			var isOn    = $card.find( 'input[type="checkbox"][name$="[enabled]"]' ).is( ':checked' );
			var matched = '' === keyword || String( $card.attr( 'data-search' ) || '' ).toLowerCase().indexOf( keyword ) !== -1;

			if ( isOn ) {
				enabled++;
			}
			$card.toggleClass( 'is-enabled', isOn ).prop( 'hidden', ! matched );
			if ( matched ) {
				visible++;
			}
		} );

		$( '#alexblair_ai_failover_count' ).text( t( 'Enabled ' ) + enabled + t( ' / 共 ' ) + $cards.length );

		var $empty = $( '#alexblair_ai_failover_no_match' );
		if ( ! $empty.length ) {
			$empty = $( '<p class="alexblair-ai-failover-empty" id="alexblair_ai_failover_no_match" hidden></p>' ).text( t( 'No matching models' ) ).appendTo( $grid );
		}
		$empty.prop( 'hidden', visible > 0 );
	}

	$( document ).on( 'click', '#alexblair_ai_failover_all', function () {
		toggleAllEnabled( true );
		refreshCards();
	} );
	$( document ).on( 'click', '#alexblair_ai_failover_none', function () {
		toggleAllEnabled( false );
		refreshCards();
	} );
	$( document ).on( 'change', '#alexblair_ai_failover_grid input[type="checkbox"][name$="[enabled]"]', refreshCards );
	$( document ).on( 'input change', '#alexblair_ai_failover_search', refreshCards );

	refreshCards();
} )( jQuery );
