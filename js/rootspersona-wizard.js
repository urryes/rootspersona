/**
 * RootsPersona setup wizard, step 2: save layout and privacy, then create the
 * persona pages in chunks of 100 with a progress bar, then go on.
 */
( function () {
	'use strict';
	var form = document.querySelector( 'form[data-rp-wizard="pages"]' );
	if ( ! form ) {
		return;
	}
	function post( data ) {
		var body = new FormData();
		Object.keys( data ).forEach( function ( k ) {
			if ( Array.isArray( data[ k ] ) ) {
				data[ k ].forEach( function ( v ) {
					body.append( k + '[]', v );
				} );
			} else {
				body.append( k, data[ k ] );
			}
		} );
		return fetch( form.getAttribute( 'data-ajax' ), { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.json();
		} );
	}
	form.addEventListener( 'submit', function ( e ) {
		e.preventDefault();
		var button   = form.querySelector( 'button[type="submit"]' );
		var progress = form.querySelector( '.rp-wizard__progress' );
		var bar      = form.querySelector( '.rp-wizard__bar span' );
		var status   = form.querySelector( '.rp-wizard__status' );
		var people   = JSON.parse( form.getAttribute( 'data-people' ) || '[]' );
		var total    = people.length;
		var doneText = form.getAttribute( 'data-done-text' );
		var checked  = function ( name ) {
			var el = form.querySelector( '[name="' + name + '"]:checked' ) || form.querySelector( 'select[name="' + name + '"]' );
			return el ? el.value : '';
		};
		button.disabled = true;
		post( {
			action: 'rootspersona_setup_save',
			_wpnonce: form.getAttribute( 'data-save-nonce' ),
			persona_template: checked( 'persona_template' ),
			privacy_living: checked( 'privacy_living' ),
			living_unknown: checked( 'living_unknown' ),
			living_age: ( form.querySelector( '[name="living_age"]' ) || {} ).value || ''
		} ).then( function () {
			if ( ! total ) {
				window.location = form.getAttribute( 'data-next' );
				return;
			}
			progress.hidden = false;
			var made = 0;
			var next = function () {
				var chunk = people.splice( 0, 100 );
				if ( ! chunk.length ) {
					window.location = form.getAttribute( 'data-next' );
					return;
				}
				post( {
					action: 'rootspersona_add_pages',
					_wpnonce: form.getAttribute( 'data-pages-nonce' ),
					batch_id: form.getAttribute( 'data-batch' ),
					persons: chunk
				} ).then( function ( r ) {
					if ( ! r || ! r.success ) {
						throw new Error( r && r.data && r.data.message ? r.data.message : 'error' );
					}
					made += chunk.length;
					bar.style.width = Math.round( made / total * 100 ) + '%';
					status.textContent = doneText.replace( '%1$d', made ).replace( '%2$d', total );
					next();
				} ).catch( function ( err ) {
					status.textContent = err.message;
					button.disabled = false;
				} );
			};
			next();
		} );
	} );
}() );
