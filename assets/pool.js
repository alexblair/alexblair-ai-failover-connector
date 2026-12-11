/**
 * AI Pool 页面交互：账号排序、增删、预设填充、单账号测试/检测。
 *
 * 依赖 jQuery（由 wp_enqueue_script 声明）。
 * 所有文案由 PHP 通过 abOaicPool.i18n 注入，保持三语一致。
 */
( function ( $ ) {
	'use strict';

	if ( typeof abOaicPool === 'undefined' ) {
		return;
	}

	/**
	 * 重新编号账号：顺序即优先级。
	 */
	function reindex() {
		$( '#alexblair-ai-failover-pool-accounts .alexblair-ai-failover-account' ).each( function ( index ) {
			var $card = $( this );

			$card.attr( 'data-index', index );
			$card.find( '.alexblair-ai-failover-account__order' ).text( '#' + ( index + 1 ) );

			$card.find( 'input, select, textarea' ).each( function () {
				var name = $( this ).attr( 'name' );
				if ( ! name ) {
					return;
				}
				$( this ).attr( 'name', name.replace( /accounts\[[^\]]+\]/, 'accounts[' + index + ']' ) );
			} );
		} );
	}

	/**
	 * 按预设 ID 查找本地化的预设数据。
	 *
	 * @param {string} id 预设 ID。
	 * @return {Object|null} 预设。
	 */
	function findPreset( id ) {
		for ( var i = 0; i < abOaicPool.presets.length; i++ ) {
			if ( abOaicPool.presets[ i ].id === id ) {
				return abOaicPool.presets[ i ];
			}
		}

		return null;
	}

	/**
	 * 收集单个账号卡片的当前表单值。
	 *
	 * @param {jQuery} $card 账号卡片。
	 * @return {Object} AJAX 参数。
	 */
	function accountPayload( $card ) {
		return {
			account_id: $card.find( 'input[name$="[id]"]' ).val() || '',
			label: $card.find( 'input[name$="[label]"]' ).val() || '',
			preset: $card.find( 'select[name$="[preset]"]' ).val() || '',
			protocol: $card.find( 'select[name$="[protocol]"]' ).val() || 'openai',
			base_url: $card.find( 'input[name$="[base_url]"]' ).val() || '',
			api_key: $card.find( 'input[name$="[api_key]"]' ).val() || '',
			headers: $card.find( 'textarea[name$="[headers]"]' ).val() || '',
			timeout: $card.find( 'input[name$="[timeout]"]' ).val() || '20',
			weight: $card.find( 'input[name$="[weight]"]' ).val() || '1',
			cost: $card.find( 'input[name$="[cost]"]' ).val() || '1.0',
			sslverify: $card.find( 'input[type="checkbox"][name$="[sslverify]"]' ).is( ':checked' ) ? 1 : 0,
			enabled: $card.find( 'input[type="checkbox"][name$="[enabled]"]' ).is( ':checked' ) ? 1 : 0,
			manual_models: $card.find( 'input[name$="[manual_models]"]' ).val() || ''
		};
	}

	/**
	 * 在卡片内显示结果。
	 *
	 * @param {jQuery}  $card 卡片。
	 * @param {string}  message 文本。
	 * @param {boolean} ok 是否成功。
	 */
	function showResult( $card, message, ok ) {
		$card.find( '.alexblair-ai-failover-account-result' )
			.removeClass( 'is-ok is-error' )
			.addClass( ok ? 'is-ok' : 'is-error' )
			.text( message );
	}

	/**
	 * 调用测试/检测 AJAX。
	 *
	 * @param {jQuery} $card  卡片。
	 * @param {string} action AJAX action。
	 * @param {string} busy   进行中文案。
	 */
	function runAction( $card, action, busy ) {
		var $spinner = $card.find( '.alexblair-ai-failover-account-spinner' );

		showResult( $card, busy, true );
		$spinner.addClass( 'is-active' );

		$.post(
			abOaicPool.ajaxurl,
			$.extend( accountPayload( $card ), { action: action, nonce: abOaicPool.nonce } ),
			null,
			'json'
		)
			.done( function ( response ) {
				if ( response.success ) {
					showResult( $card, response.data.message, true );
					if ( response.data.account_id ) {
						$card.find( 'input[name$="[id]"]' ).val( response.data.account_id );
						$card.attr( 'data-account-id', response.data.account_id );
					}
					return;
				}

				showResult(
					$card,
					response.data && response.data.message ? response.data.message : abOaicPool.i18n.unknownError,
					false
				);
			} )
			.fail( function ( xhr ) {
				var message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
					? xhr.responseJSON.data.message
					: abOaicPool.i18n.unknownError;
				showResult( $card, message, false );
			} )
			.always( function () {
				$spinner.removeClass( 'is-active' );
			} );
	}

	$( document ).on( 'click', '#alexblair-ai-failover-pool-add', function () {
		var html = $( '#alexblair-ai-failover-pool-template' ).html();
		if ( ! html ) {
			return;
		}

		var next = $( '#alexblair-ai-failover-pool-accounts .alexblair-ai-failover-account' ).length;
		html = html.replace( /__i__/g, String( next ) );

		var $card = $( html );
		$( '#alexblair-ai-failover-pool-accounts' ).append( $card );
		reindex();
		$card.find( 'input[name$="[label]"]' ).trigger( 'focus' );
	} );

	$( document ).on( 'click', '.alexblair-ai-failover-account-remove', function () {
		var $card = $( this ).closest( '.alexblair-ai-failover-account' );
		var count = $( '#alexblair-ai-failover-pool-accounts .alexblair-ai-failover-account' ).length;
		var message = count <= 1 ? abOaicPool.i18n.confirmLast : abOaicPool.i18n.confirmRemove;

		if ( ! window.confirm( message ) ) {
			return;
		}

		$card.remove();
		reindex();
	} );

	$( document ).on( 'click', '.alexblair-ai-failover-account-up', function () {
		var $card = $( this ).closest( '.alexblair-ai-failover-account' );
		var $prev = $card.prev( '.alexblair-ai-failover-account' );
		if ( $prev.length ) {
			$card.insertBefore( $prev );
			reindex();
		}
	} );

	$( document ).on( 'click', '.alexblair-ai-failover-account-down', function () {
		var $card = $( this ).closest( '.alexblair-ai-failover-account' );
		var $next = $card.next( '.alexblair-ai-failover-account' );
		if ( $next.length ) {
			$card.insertAfter( $next );
			reindex();
		}
	} );

	$( document ).on( 'change', '.alexblair-ai-failover-account-preset', function () {
		var $card = $( this ).closest( '.alexblair-ai-failover-account' );
		var preset = findPreset( String( $( this ).val() || '' ) );
		if ( ! preset ) {
			return;
		}

		$card.find( 'input[name$="[base_url]"]' ).val( preset.base_url || '' );

		var $label = $card.find( 'input[name$="[label]"]' );
		if ( '' === String( $label.val() || '' ) || $label.data( 'auto' ) ) {
			$label.val( preset.name || '' ).data( 'auto', true );
		}

		$card.find( 'input[name$="[manual_models]"]' ).val( ( preset.models || [] ).join( ', ' ) );
		$card.find( 'select[name$="[protocol]"]' ).val( preset.protocol || 'openai' );
		$card.find( '.alexblair-ai-failover-account__protocol' ).text( preset.protocol || 'openai' );
	} );

	$( document ).on( 'input', 'input[name$="[label]"]', function () {
		$( this ).data( 'auto', false );
	} );

	$( document ).on( 'click', '.alexblair-ai-failover-account-test', function () {
		runAction( $( this ).closest( '.alexblair-ai-failover-account' ), 'alexblair_ai_failover_pool_test', abOaicPool.i18n.saving );
	} );

	$( document ).on( 'click', '.alexblair-ai-failover-account-detect', function () {
		runAction( $( this ).closest( '.alexblair-ai-failover-account' ), 'alexblair_ai_failover_pool_detect', abOaicPool.i18n.detecting );
	} );

	/**
	 * HTML 转义。
	 *
	 * @param {*} text 原始值。
	 * @return {string} 转义后的 HTML。
	 */
	function esc( text ) {
		return $( '<div>' ).text( text === null || typeof text === 'undefined' ? '' : String( text ) ).html();
	}

	/**
	 * 渲染路由诊断结果。
	 *
	 * @param {Object} data AJAX 返回数据。
	 */
	function renderDiagnostics( data ) {
		var $box = $( '#alexblair-ai-failover-diag-result' );
		var rows = data.candidates || [];

		if ( ! rows.length ) {
			$box.html( '<p class="description">' + esc( abOaicPool.i18n.noCandidates ) + '</p>' );
			return;
		}

		var meta = [
			'strategy: ' + ( data.strategy || '' ),
			'max attempts: ' + ( data.max_attempts || '' ),
			'protocol: ' + ( data.protocol || '' ),
			abOaicPool.i18n.pin + ': ' + ( data.pin || '—' ),
			abOaicPool.i18n.skipped + ': ' + ( ( data.skipped || [] ).join( ', ' ) || '—' )
		];

		var html = '<h3>' + esc( abOaicPool.i18n.diagnosticTitle ) + ' — <code>' + esc( data.model ) + '</code></h3>';
		html += '<p class="description">' + esc( meta.join( ' · ' ) ) + '</p>';
		html += '<table class="widefat striped"><thead><tr><th>#</th><th>Account</th><th>Model</th><th>Source</th><th>Protocol</th><th>State</th></tr></thead><tbody>';

		rows.forEach( function ( row ) {
			var state = row.healthy
				? esc( abOaicPool.i18n.healthy )
				: esc( abOaicPool.i18n.cooling.replace( '%d', row.cooling ) );

			html += '<tr>'
				+ '<td>' + esc( row.order ) + '</td>'
				+ '<td>' + esc( row.label ) + ' <code>' + esc( row.account ) + '</code></td>'
				+ '<td><code>' + esc( row.model ) + '</code></td>'
				+ '<td>' + esc( row.source ) + '</td>'
				+ '<td>' + esc( row.protocol ) + '</td>'
				+ '<td>' + state + '</td>'
				+ '</tr>';
		} );

		html += '</tbody></table>';
		$box.html( html );
	}

	$( document ).on( 'click', '#alexblair-ai-failover-diag-run', function () {
		var model = String( $( '#alexblair-ai-failover-diag-model' ).val() || '' );
		var $box  = $( '#alexblair-ai-failover-diag-result' );

		if ( ! model ) {
			$box.html( '<p class="description">' + esc( abOaicPool.i18n.noCandidates ) + '</p>' );
			return;
		}

		var skip = $( '.alexblair-ai-failover-diag-skip:checked' ).map( function () {
			return this.value;
		} ).get();

		$box.html( '<p class="description">' + esc( abOaicPool.i18n.diagRunning ) + '</p>' );

		$.post(
			abOaicPool.ajaxurl,
			{ action: 'alexblair_ai_failover_pool_plan', nonce: abOaicPool.nonce, model: model, skip: skip },
			null,
			'json'
		)
			.done( function ( response ) {
				if ( response.success ) {
					renderDiagnostics( response.data );
					return;
				}
				$box.html( '<p class="description">' + esc( response.data && response.data.message ? response.data.message : abOaicPool.i18n.unknownError ) + '</p>' );
			} )
			.fail( function ( xhr ) {
				var message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
					? xhr.responseJSON.data.message
					: abOaicPool.i18n.unknownError;
				$box.html( '<p class="description">' + esc( message ) + '</p>' );
			} );
	} );

	/**
	 * 重新编号功能池行。
	 */
	function poolReindex() {
		$( '#alexblair-ai-failover-pools .alexblair-ai-failover-pool-row' ).each( function ( index ) {
			var $row = $( this );
			$row.attr( 'data-index', index );
			$row.find( '.alexblair-ai-failover-pool-row__num' ).text( index + 1 );
			$row.find( 'input, select' ).each( function () {
				var name = $( this ).attr( 'name' );
				if ( ! name ) {
					return;
				}
				$( this ).attr( 'name', name.replace( /pools\[[^\]]+\]/, 'pools[' + index + ']' ) );
			} );
		} );
	}

	$( document ).on( 'click', '#alexblair-ai-failover-pool-add-pool', function () {
		var html = $( '#alexblair-ai-failover-pool-template' ).html();
		if ( ! html ) {
			return;
		}
		var next = $( '#alexblair-ai-failover-pools .alexblair-ai-failover-pool-row' ).length;
		html = html.replace( /__i__/g, String( next ) );
		var $row = $( html );
		$( '#alexblair-ai-failover-pools' ).append( $row );
		poolReindex();
		$row.find( 'input[name$="[label]"]' ).trigger( 'focus' );
	} );

	$( document ).on( 'click', '.alexblair-ai-failover-pool-remove', function () {
		if ( ! window.confirm( abOaicPool.i18n.confirmRemove ) ) {
			return;
		}
		$( this ).closest( '.alexblair-ai-failover-pool-row' ).remove();
		poolReindex();
	} );

	$( document ).on( 'click', '#alexblair-ai-failover-test-all', function () {
		var $box = $( '#alexblair-ai-failover-test-all-result' );
		$box.html( '<p class="description">' + esc( abOaicPool.i18n.testAllRunning ) + '</p>' );

		$.post(
			abOaicPool.ajaxurl,
			{ action: 'alexblair_ai_failover_pool_test_all', nonce: abOaicPool.nonce },
			null,
			'json'
		)
			.done( function ( response ) {
				if ( ! response.success ) {
					$box.html( '<p class="description">' + esc( response.data && response.data.message ? response.data.message : abOaicPool.i18n.unknownError ) + '</p>' );
					return;
				}

				var data = response.data;
				var html = '<h3>' + esc( abOaicPool.i18n.testAllTitle ) + ' — ' + esc( data.ok ) + '/' + esc( data.total ) + '</h3>';
				html += '<table class="widefat striped"><thead><tr><th>Account</th><th>Result</th><th>Models</th><th>Message</th></tr></thead><tbody>';

				( data.results || [] ).forEach( function ( row ) {
					html += '<tr>'
						+ '<td>' + esc( row.label ) + ' <code>' + esc( row.account ) + '</code></td>'
						+ '<td>' + ( row.ok ? 'OK' : 'FAIL' ) + '</td>'
						+ '<td>' + esc( row.count ) + '</td>'
						+ '<td>' + esc( row.message || '' ) + '</td>'
						+ '</tr>';
				} );

				html += '</tbody></table>';
				$box.html( html );
			} )
			.fail( function ( xhr ) {
				var message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
					? xhr.responseJSON.data.message
					: abOaicPool.i18n.unknownError;
				$box.html( '<p class="description">' + esc( message ) + '</p>' );
			} );
	} );
} )( jQuery );
