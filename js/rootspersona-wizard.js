/**
 * RootsPersona setup wizard, step 2: save layout and privacy, then create the
 * persona pages in small batches with a progress bar, then go on.
 */
( function () {
	'use strict';
	var form = document.querySelector( 'form[data-rp-wizard="pages"]' );
	if ( ! form ) {
		return;
	}
	function toggleHints() {
		var classic = form.querySelector( '[name="rp_storage"][value="page"]:checked' );
		form.querySelectorAll( '[data-rp-builder-hint]' ).forEach( function ( hint ) {
			hint.hidden = !! classic;
		} );
	}
	form.addEventListener( 'change', toggleHints );
	toggleHints();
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
		if ( button.disabled ) { return; }
		button.disabled = true;
		progress.hidden = false;
		var made = 0, errors = [];
		var url = form.getAttribute( 'data-ajax' );
		function report( message ) {
			status.textContent = doneText.replace( '%1$d', made ).replace( '%2$d', total ) + ' ' + message;
		}
		window.rpPageQueue.post( url, {
			action: 'rootspersona_setup_save',
			_wpnonce: form.getAttribute( 'data-save-nonce' ),
			rp_storage: checked( 'rp_storage' ),
			persona_template: checked( 'persona_template' ),
			privacy_living: checked( 'privacy_living' ),
			living_unknown: checked( 'living_unknown' ),
			living_age: ( form.querySelector( '[name="living_age"]' ) || {} ).value || ''
		} ).then( function () {
			return window.rpPageQueue.run( url, form.getAttribute( 'data-pages-nonce' ),
				form.getAttribute( 'data-batch' ), people, function ( done, data ) {
					if ( data.errors ) { errors.push( data.lines.join( ' ' ) ); }
					made = done;
					bar.style.width = Math.round( made / total * 100 ) + '%';
					report( '' );
				}, report );
		} ).then( function () {
			if ( errors.length ) { throw new Error( errors.join( ' ' ) ); }
			window.location = form.getAttribute( 'data-next' );
		} ).catch( function ( err ) {
			report( err.message + ' ' + window.rpQueueText.resume );
			button.disabled = false;
		} );
	} );
}() );
