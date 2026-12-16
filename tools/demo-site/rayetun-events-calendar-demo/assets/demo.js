/**
 * The demo's small interactions: the "type a schedule" box, the light /
 * dark switch on the email previews, the docs contents, the hero calendar
 * on phones, the header's scrolled state and Back to top. No dependencies.
 */
( function () {
	'use strict';

	var config = window.rayecdemo || {};

	function el( tag, cls, text ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	// ------------------------------------------------------------ Schedule box
	document.querySelectorAll( '[data-ec-sched]' ).forEach( function ( box ) {
		var form = box.querySelector( 'form' );
		var input = box.querySelector( 'input' );
		var out = box.querySelector( '[data-ec-sched-result]' );
		var busy = false;

		function show( data ) {
			out.textContent = '';
			if ( ! data || ! data.understood || ! data.dates || ! data.dates.length ) {
				out.appendChild( el( 'p', 'ec-sched__error', 'That one wasn’t understood. Try a day and a time, such as “every Monday at 6pm”.' ) );
				return;
			}
			var head = el( 'p', 'ec-sched__summary' );
			head.appendChild( el( 'span', 'ec-sched__read', 'Read as: ' ) );
			head.appendChild( el( 'strong', '', data.summary ) );
			out.appendChild( head );

			var list = el( 'ol', 'ec-sched__dates' );
			data.dates.forEach( function ( date ) {
				list.appendChild( el( 'li', '', date ) );
			} );
			out.appendChild( list );
			if ( data.more ) {
				out.appendChild( el( 'p', 'ec-sched__more', 'And so on. In the plugin, this becomes one event, however long it runs.' ) );
			}
			( data.notes || [] ).forEach( function ( note ) {
				out.appendChild( el( 'p', 'ec-sched__note', note ) );
			} );
		}

		function run() {
			var text = input.value.trim();
			if ( ! text || busy || ! config.schedule ) {
				return;
			}
			busy = true;
			out.setAttribute( 'aria-busy', 'true' );
			fetch( config.schedule + ( config.schedule.indexOf( '?' ) > -1 ? '&' : '?' ) + 'text=' + encodeURIComponent( text ), {
				headers: { Accept: 'application/json' },
			} )
				.then( function ( response ) {
					return response.json().then( function ( body ) {
						if ( ! response.ok ) {
							throw new Error( body && body.message ? body.message : 'Something went wrong.' );
						}
						return body;
					} );
				} )
				.then( show )
				.catch( function ( error ) {
					out.textContent = '';
					out.appendChild( el( 'p', 'ec-sched__error', error.message ) );
				} )
				.finally( function () {
					busy = false;
					out.removeAttribute( 'aria-busy' );
				} );
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			run();
		} );
		box.querySelectorAll( '.ec-sched__try' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				input.value = button.getAttribute( 'data-text' );
				run();
			} );
		} );
	} );

	// ---------------------------------------------------------- Email previews
	function fit( frame ) {
		try {
			var doc = frame.contentDocument;
			if ( doc && doc.documentElement ) {
				frame.style.height = Math.max( 320, doc.documentElement.scrollHeight ) + 'px';
			}
		} catch ( e ) {}
	}

	document.querySelectorAll( '[data-ec-mail]' ).forEach( function ( figure ) {
		var frame = figure.querySelector( 'iframe' );
		if ( ! frame ) {
			return;
		}
		frame.addEventListener( 'load', function () {
			fit( frame );
		} );
		if ( frame.contentDocument && 'complete' === frame.contentDocument.readyState ) {
			fit( frame );
		}
		figure.querySelectorAll( '.ec-mail__mode' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				var mode = button.getAttribute( 'data-mode' );
				frame.srcdoc = frame.srcdoc.replace( /@media (?:not )?all\{/, 'dark' === mode ? '@media all{' : '@media not all{' );
				figure.classList.toggle( 'is-dark', 'dark' === mode );
				figure.querySelectorAll( '.ec-mail__mode' ).forEach( function ( other ) {
					other.setAttribute( 'aria-pressed', other === button ? 'true' : 'false' );
				} );
				window.setTimeout( function () {
					fit( frame );
				}, 50 );
			} );
		} );
	} );
	// Docs: mark the section being read in the contents list.
	var toc = document.querySelectorAll( 'ul.ec-toc a[href^="#"]' );
	if ( toc.length && 'IntersectionObserver' in window ) {
		var links = {};
		toc.forEach( function ( a ) {
			links[ a.getAttribute( 'href' ).slice( 1 ) ] = a;
		} );
		var seen = new IntersectionObserver(
			function ( entries ) {
				entries.forEach( function ( entry ) {
					if ( ! entry.isIntersecting || ! links[ entry.target.id ] ) {
						return;
					}
					toc.forEach( function ( a ) {
						a.removeAttribute( 'aria-current' );
					} );
					links[ entry.target.id ].setAttribute( 'aria-current', 'true' );
				} );
			},
			{ rootMargin: '0px 0px -70% 0px' }
		);
		Object.keys( links ).forEach( function ( id ) {
			var section = document.getElementById( id );
			if ( section ) {
				seen.observe( section );
			}
		} );
	}
	// Hero calendar on phones: show the top of the month, and the rest on request.
	var stage = document.querySelector( '.ec-hero__stage' );
	if ( stage && window.matchMedia ) {
		var narrow = window.matchMedia( '(max-width: 600px)' );
		var more = el( 'button', 'ec-stage-more wp-element-button', 'Show the full calendar' );
		more.type = 'button';
		more.setAttribute( 'aria-expanded', 'false' );
		stage.id = stage.id || 'ec-hero-calendar';
		more.setAttribute( 'aria-controls', stage.id );
		stage.appendChild( more );

		var fit_stage = function () {
			var open = 'true' === more.getAttribute( 'aria-expanded' );
			stage.classList.toggle( 'is-capped', narrow.matches && ! open );
			more.hidden = ! narrow.matches;
		};
		more.addEventListener( 'click', function () {
			var open = 'true' !== more.getAttribute( 'aria-expanded' );
			more.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			more.textContent = open ? 'Show less of the calendar' : 'Show the full calendar';
			fit_stage();
			if ( ! open ) {
				stage.scrollIntoView( { block: 'start' } );
			}
		} );
		if ( narrow.addEventListener ) {
			narrow.addEventListener( 'change', fit_stage );
		}
		fit_stage();
	}
	// ------------------------------------------------- Header and back to top
	var still = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var up = el( 'button', 'ec-to-top' );
	up.type = 'button';
	up.setAttribute( 'aria-label', 'Back to top' );
	up.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 19V5M6 11l6-6 6 6"/></svg>';
	document.body.appendChild( up );
	up.addEventListener( 'click', function () {
		window.scrollTo( { top: 0, behavior: still ? 'auto' : 'smooth' } );
		var first = document.querySelector( '.ec-header a, .ec-header button' );
		if ( first ) {
			first.focus( { preventScroll: true } );
		}
	} );

	var ticking = false;
	function scrolled() {
		var y = window.scrollY || window.pageYOffset;
		document.body.classList.toggle( 'is-scrolled', y > 8 );
		up.classList.toggle( 'is-visible', y > 900 );
		ticking = false;
	}
	window.addEventListener(
		'scroll',
		function () {
			if ( ! ticking ) {
				ticking = true;
				window.requestAnimationFrame( scrolled );
			}
		},
		{ passive: true }
	);
	scrolled();
} )();
