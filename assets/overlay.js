/**
 * Smappo Event Management: the checkout over the site.
 *
 * A click on a buy button opens Smappo's checkout in a window over the page (centred on a computer, the whole screen
 * on a phone). ✕ (inside the checkout), Esc and a click outside close it. The checkout tells this page when to close
 * and when a purchase is complete (the page hears «smappo:purchase» on document). If the checkout doesn't open within
 * a few seconds, the event opens on smappo.com instead, as it does without JavaScript.
 */
( function () {
	'use strict';

	var open = null;
	var settings = window.smappoEventi || {};

	function close() {
		if ( ! open ) {
			return;
		}
		var current = open;
		open = null;
		window.clearTimeout( current.timer );
		document.removeEventListener( 'keydown', current.onKey, true );
		window.removeEventListener( 'message', current.onMessage );
		current.overlay.parentNode.removeChild( current.overlay );
		document.documentElement.classList.remove( 'smappo-event-management-open' );
		if ( current.opener && current.opener.focus ) {
			current.opener.focus();
		}
	}

	function show( link ) {
		var url;
		try {
			url = new URL( link.getAttribute( 'data-smappo-checkout' ), window.location.href );
		} catch ( error ) {
			return false;
		}
		if ( url.protocol !== 'https:' && url.protocol !== 'http:' ) {
			return false;
		}
		close();

		var overlay = document.createElement( 'div' );
		overlay.className = 'smappo-event-management-overlay';
		var dialog = document.createElement( 'div' );
		dialog.className = 'smappo-event-management-dialog';
		dialog.setAttribute( 'role', 'dialog' );
		dialog.setAttribute( 'aria-modal', 'true' );
		var title = link.getAttribute( 'data-smappo-title' ) || '';
		dialog.setAttribute( 'aria-label', ( settings.dialogLabel || '%s' ).replace( '%s', title ) );
		var frame = document.createElement( 'iframe' );
		frame.src = url.toString();
		frame.title = title;
		frame.allow = 'payment *';
		dialog.appendChild( frame );
		overlay.appendChild( dialog );

		var state = {
			overlay: overlay,
			frame: frame,
			opener: link,
			origin: url.origin,
			alive: false,
			timer: 0,
		};
		state.onKey = function ( event ) {
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				close();
			} else if ( event.key === 'Tab' ) {
				// Focus stays in the checkout while it is open.
				event.preventDefault();
				frame.focus();
			}
		};
		state.onMessage = function ( event ) {
			if ( event.origin !== state.origin || event.source !== frame.contentWindow || ! event.data || typeof event.data !== 'object' ) {
				return;
			}
			state.alive = true;
			if ( event.data.type === 'smappo:close' ) {
				close();
			} else if ( event.data.type === 'smappo:purchase' ) {
				document.dispatchEvent( new CustomEvent( 'smappo:purchase', { detail: { event: event.data.event, people: event.data.people, paid: event.data.paid } } ) );
			}
		};
		overlay.addEventListener( 'click', function ( event ) {
			if ( event.target === overlay ) {
				close();
			}
		} );
		frame.addEventListener( 'load', function () {
			frame.focus();
		} );
		// The checkout says hello as soon as it is shown. Not a word: it couldn't open here, so smappo.com it is.
		state.timer = window.setTimeout( function () {
			if ( open === state && ! state.alive ) {
				close();
				window.location.href = link.href;
			}
		}, 6000 );

		document.addEventListener( 'keydown', state.onKey, true );
		window.addEventListener( 'message', state.onMessage );
		document.documentElement.classList.add( 'smappo-event-management-open' );
		document.body.appendChild( overlay );
		open = state;
		frame.focus();
		return true;
	}

	document.addEventListener( 'click', function ( event ) {
		if ( event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return;
		}
		var link = event.target.closest ? event.target.closest( 'a[data-smappo-checkout]' ) : null;
		if ( link && show( link ) ) {
			event.preventDefault();
		}
	} );
} )();
