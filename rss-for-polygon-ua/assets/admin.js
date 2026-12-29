/* Екран «Налаштування → POLYGON.UA»: копіювання адреси, вибір аватарки, перевірка, чи відкривається стрічка. */
( function ( $, s ) {
	'use strict';

	var address = $( '#polygon-ua-address' );

	$( '#polygon-ua-copy' ).on( 'click', function () {
		var button = $( this ), label = button.text();
		var done = function () {
			button.text( s.copied );
			setTimeout( function () {
				button.text( label );
			}, 2000 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( address.val() ).then( done );
		} else {
			address.trigger( 'focus' ).trigger( 'select' );
			document.execCommand( 'copy' );
			done();
		}
	} );

	// Аватарка.
	var frame;
	function show( url ) {
		$( '#polygon-ua-big, #polygon-ua-small' ).each( function () {
			var box = $( this );
			if ( ! box.data( 'letter' ) ) {
				box.data( 'letter', box.find( 'img' ).length ? ' ' : box.text() );
			}
			if ( url ) {
				box.empty().append( $( '<img alt="">' ).attr( 'src', url ) );
			} else {
				box.text( box.data( 'letter' ) );
			}
		} );
	}
	$( '#polygon-ua-choose' ).on( 'click', function () {
		if ( ! frame ) {
			frame = wp.media( { title: s.choose, button: { text: s.use }, library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function () {
				var image = frame.state().get( 'selection' ).first().toJSON();
				$( '#polygon-ua-avatar' ).val( image.id );
				$( '#polygon-ua-remove' ).prop( 'hidden', false );
				$( '#polygon-ua-avatar-note' ).text( s.unsaved );
				show( image.url );
			} );
		}
		frame.open();
	} );
	$( '#polygon-ua-remove' ).on( 'click', function () {
		$( '#polygon-ua-avatar' ).val( 0 );
		$( this ).prop( 'hidden', true );
		$( '#polygon-ua-avatar-note' ).text( s.unsaved );
		show( s.icon );
	} );

	// Перевірка зв'язку з POLYGON. Відповідь сервер сайту повертає вже готовим безпечним HTML.
	$( '#polygon-ua-link' ).on( 'click', '#polygon-ua-check', function () {
		var box = $( '#polygon-ua-link' ), button = $( this );
		button.prop( 'disabled', true ).after( $( '<span class="description polygon-ua-wait">' ).text( ' ' + s.checking ) );
		$.ajax( { url: s.ajax, method: 'POST', timeout: 120000, data: { action: 'polygon_ua_check', nonce: s.check } } ).done( function ( answer ) {
			if ( answer && answer.success && answer.data && answer.data.html ) {
				box.html( answer.data.html );
			} else {
				box.find( '.polygon-ua-wait' ).text( ' ' + s.failed );
			}
		} ).fail( function () {
			box.find( '.polygon-ua-wait' ).text( ' ' + s.failed );
			button.prop( 'disabled', false );
		} );
	} );

	// Заявка на підключення: форма відкривається кнопкою.
	$( '#polygon-ua-link' ).on( 'click', '#polygon-ua-apply-open', function () {
		$( this ).closest( 'p' ).hide();
		$( '#polygon-ua-apply' ).prop( 'hidden', false ).find( 'input[data-field="publisher"]' ).trigger( 'focus' );
	} ).on( 'click', '#polygon-ua-apply-send', function () {
		var box = $( '#polygon-ua-link' ), button = $( this ), error = box.find( '.polygon-ua-apply-error' ), data = { action: 'polygon_ua_apply', nonce: s.check };
		box.find( '#polygon-ua-apply [data-field]' ).each( function () {
			if ( 'checkbox' === this.type ) {
				data[ $( this ).data( 'field' ) ] = this.checked ? 1 : '';
			} else {
				data[ $( this ).data( 'field' ) ] = this.value;
			}
		} );
		box.find( '.polygon-ua-wrong' ).removeClass( 'polygon-ua-wrong' );
		button.prop( 'disabled', true );
		error.removeClass( 'is-error' ).text( s.checking );
		$.ajax( { url: s.ajax, method: 'POST', timeout: 120000, data: data } ).done( function ( answer ) {
			if ( answer && answer.success && answer.data && answer.data.html ) {
				box.html( answer.data.html );
				return;
			}
			error.addClass( 'is-error' ).text( answer && answer.data && answer.data.message ? answer.data.message : s.failed );
			if ( answer && answer.data && answer.data.field ) {
				box.find( '#polygon-ua-apply [data-field="' + String( answer.data.field ).replace( /[^a-z]/g, '' ) + '"]' ).addClass( 'polygon-ua-wrong' ).trigger( 'focus' );
			}
			button.prop( 'disabled', false );
		} ).fail( function () {
			error.addClass( 'is-error' ).text( s.failed );
			button.prop( 'disabled', false );
		} );
	} );

	// Чи справді сайт віддає стрічку. Питає браузер, а не сервер: так перевірка не залежить від налаштувань хостингу.
	function works( url ) {
		return fetch( url, { cache: 'no-store', credentials: 'omit' } ).then( function ( r ) {
			return r.ok ? r.text() : '';
		} ).then( function ( text ) {
			return text.indexOf( '<rss' ) !== -1;
		} ).catch( function () {
			return false;
		} );
	}
	function setPlain( plain ) {
		if ( plain === ( 1 === parseInt( s.plain, 10 ) ) ) {
			return;
		}
		$.post( s.ajax, { action: 'polygon_ua_address', nonce: s.nonce, plain: plain ? 1 : 0 } ).done( function ( answer ) {
			s.plain = plain ? 1 : 0;
			if ( answer && answer.success ) {
				address.val( answer.data.address );
				$( '#polygon-ua-open' ).attr( 'href', answer.data.address );
			}
		} );
	}
	function broken() {
		$( '#polygon-ua-state' ).empty().append(
			$( '<span class="dashicons dashicons-dismiss polygon-ua-bad">' ),
			$( '<div>' ).append( $( '<strong>' ).text( s.broken ), '<br>', document.createTextNode( s.brokenAt ) )
		);
	}
	if ( window.fetch && s.spare.indexOf( location.origin + '/' ) === 0 ) {
		( s.pretty ? works( s.pretty ) : Promise.resolve( false ) ).then( function ( pretty ) {
			if ( pretty ) {
				setPlain( false );
				return;
			}
			works( s.spare ).then( function ( spare ) {
				if ( ! spare ) {
					broken();
				} else if ( s.pretty ) {
					setPlain( true );
				}
			} );
		} );
	}
}( jQuery, window.polygonUa ) );
