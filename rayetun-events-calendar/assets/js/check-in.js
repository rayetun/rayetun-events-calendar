/**
 * The check-in page: find a name, check people in without a reload, and
 * pick up arrivals marked on another phone or in the dashboard.
 *
 * Every button is an ordinary form that works without this script; this
 * sends the same form in the background and falls back to sending it the
 * ordinary way if anything goes wrong.
 */
( function () {
	'use strict';

	var settings = window.rayecCheckIn;
	if ( ! settings || ! window.fetch || ! window.FormData ) {
		return;
	}
	var text = settings.text;
	var list = document.querySelector( '.rayec-checkin__list' );
	if ( ! list ) {
		return;
	}
	var people = Array.prototype.slice.call(
		list.querySelectorAll( '[data-rayec-person]' )
	);
	var status = document.querySelector( '[data-rayec-status]' );
	var tools = document.querySelector( '[data-rayec-tools]' );
	var find = document.getElementById( 'rayec-checkin-find' );
	var waiting = document.querySelector( '[data-rayec-waiting]' );
	var found = document.querySelector( '[data-rayec-found]' );
	var none = document.querySelector( '[data-rayec-none]' );
	var count = document.querySelector( '[data-rayec-count]' );
	var bar = document.querySelector( '[data-rayec-bar]' );
	var busy = 0;
	var lastResult = null;

	function format( template ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var next = 0;
		return template.replace( /%(?:(\d)\$)?d/g, function ( match, index ) {
			return String( index ? args[ index - 1 ] : args[ next++ ] );
		} );
	}

	// Lower case, without accents, so "Zoe" finds "Zoë".
	function plain( value ) {
		return value
			.normalize( 'NFD' )
			.replace( /[̀-ͯ]/g, '' )
			.toLowerCase()
			.trim();
	}

	function say( message ) {
		// Cleared first, so the same words twice are still read out.
		status.textContent = '';
		window.setTimeout( function () {
			status.textContent = message;
		}, 50 );
	}

	function showCounts( state ) {
		count.textContent = format( text.count, state.here, state.expected );
		bar.style.width =
			( state.expected
				? Math.round( ( 100 * state.here ) / state.expected )
				: 0 ) + '%';
	}

	function showPerson( item, person ) {
		item.classList.toggle( 'is-here', person.here );
		item.classList.toggle( 'is-part', ! person.here && person.count > 0 );
		item.querySelector( '[data-rayec-time]' ).textContent = person.time;
		if (
			String( person.count ) === item.getAttribute( 'data-rayec-count' )
		) {
			return;
		}
		item.setAttribute( 'data-rayec-count', String( person.count ) );

		// The buttons depend on how many are here ("Check in the other 1",
		// a step either way), so they come drawn from the server. Focus goes
		// back to the same one, or to the main button if that one is now off.
		var act = item.querySelector( '[data-rayec-act]' );
		if ( ! act || typeof person.controls !== 'string' ) {
			return;
		}
		var had = act.contains( document.activeElement )
			? document.activeElement.getAttribute( 'data-rayec-control' )
			: '';
		act.innerHTML = person.controls;
		if ( had ) {
			var again = act.querySelector(
				'[data-rayec-control="' + had + '"]'
			);
			if ( ! again || again.disabled ) {
				again = act.querySelector( '[data-rayec-control="main"]' );
			}
			if ( again ) {
				again.focus();
			}
		}
	}

	// What a tap did, large on its row: "Checked in", or "Already here,
	// checked in at 6:04 pm" when another phone got there first. It stays
	// until the next tap, so it is there whenever the person looks down.
	// A short buzz says the same to a hand busy with the door: one for a
	// change, two for one that was already made.
	function showResult( item, data ) {
		if ( lastResult && lastResult !== item ) {
			var old = lastResult.querySelector( '[data-rayec-result]' );
			if ( old ) {
				old.hidden = true;
				old.textContent = '';
			}
		}
		lastResult = item;
		var line = item.querySelector( '[data-rayec-result]' );
		if ( ! line || ! data.result ) {
			return;
		}
		line.textContent = data.result;
		line.className = 'rayec-checkin__result is-' + data.outcome;
		line.hidden = false;
		if ( window.navigator.vibrate ) {
			window.navigator.vibrate(
				data.outcome === 'already' ? [ 60, 90, 60 ] : 40
			);
		}
	}

	function showState( state ) {
		showCounts( state );
		people.forEach( function ( item ) {
			var person =
				state.people[ item.getAttribute( 'data-rayec-person' ) ];
			if ( person ) {
				showPerson( item, person );
			}
		} );
		filter( false );
	}

	function filter( announce ) {
		var words = find ? plain( find.value ) : '';
		var onlyWaiting = waiting && waiting.checked;
		var shown = 0;
		people.forEach( function ( item ) {
			var match =
				( ! words ||
					item.getAttribute( 'data-rayec-find' ).indexOf( words ) !==
						-1 ) &&
				! ( onlyWaiting && item.classList.contains( 'is-here' ) );
			item.hidden = ! match;
			shown += match ? 1 : 0;
		} );
		var message = '';
		if ( ! shown ) {
			message = onlyWaiting && ! words ? text.everyone : text.none;
		}
		none.textContent = message;
		none.hidden = ! message;
		found.textContent = words ? format( text.found, shown ) : '';
		if ( announce ) {
			say( message || found.textContent );
		}
	}

	if ( tools ) {
		tools.hidden = false;
		var timer = 0;
		find.addEventListener( 'input', function () {
			filter( false );
			// Read the number out once typing pauses, not on every letter.
			window.clearTimeout( timer );
			timer = window.setTimeout( function () {
				filter( true );
			}, 600 );
		} );
		waiting.addEventListener( 'change', function () {
			filter( true );
		} );
	}

	list.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		var item = form.closest( '[data-rayec-person]' );
		if ( ! item ) {
			return;
		}
		event.preventDefault();
		if ( form.getAttribute( 'aria-busy' ) === 'true' ) {
			return;
		}
		var body = new window.FormData( form );
		body.append( 'js', '1' );
		form.setAttribute( 'aria-busy', 'true' );
		busy++;

		window
			// Not form.action: the form has a field named "action".
			.fetch( form.getAttribute( 'action' ), {
				method: 'POST',
				body: body,
				credentials: 'same-origin',
				headers: { Accept: 'application/json' },
			} )
			.then( function ( response ) {
				return response.json().then( function ( json ) {
					return { ok: response.ok, json: json };
				} );
			} )
			.then( function ( result ) {
				if ( ! result.ok || ! result.json.success ) {
					say(
						( result.json.data && result.json.data.message ) ||
							text.failed
					);
					return;
				}
				showState( result.json.data );
				showResult( item, result.json.data );
				say(
					result.json.data.message +
						' ' +
						format(
							text.count,
							result.json.data.here,
							result.json.data.expected
						)
				);
			} )
			.catch( function () {
				// No answer we can read: send the form the ordinary way.
				form.submit();
			} )
			.finally( function () {
				form.removeAttribute( 'aria-busy' );
				busy--;
			} );
	} );

	// Arrivals marked elsewhere: ask now and then while the page is in view.
	function refresh() {
		if ( document.hidden || busy ) {
			return;
		}
		window
			.fetch( settings.state, {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' },
			} )
			.then( function ( response ) {
				return response.ok ? response.json() : null;
			} )
			.then( function ( state ) {
				if ( state && state.people && ! busy ) {
					showState( state );
				}
			} )
			.catch( function () {} );
	}
	window.setInterval( refresh, settings.refresh * 1000 );
	document.addEventListener( 'visibilitychange', refresh );
} )();
