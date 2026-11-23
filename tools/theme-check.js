/**
 * The theme test run: every front-end page of the plugin, in every theme, at
 * phone, tablet and laptop widths. Run before every release.
 *
 *   node tools/theme-check.js [--base=http://site.local] [--themes=a,b]
 *                             [--pages=/x/,/y/] [--widths=375,768,1280]
 *                             [--wp="wp"] [--shots=dir]
 *
 * For each theme it switches the site with WP-CLI (--wp is the command that
 * runs WP-CLI for the site, "wp" by default), then opens each page as a
 * visitor and checks:
 *
 *   - nothing the plugin draws reaches past the edge of the screen, and the
 *     page does not scroll sideways (when it does and the plugin is not the
 *     cause, the theme is named instead, since no plugin can fix that);
 *   - axe finds no WCAG A or AA failures inside the plugin's own markup.
 *
 * It uses the Chrome or Edge already on this machine and the axe-core in
 * node_modules; nothing is fetched from the internet. The theme that was
 * active at the start is switched back at the end. Exit code 1 on any
 * failure.
 */

/* eslint-disable no-console, import/no-extraneous-dependencies -- A command-line tool; puppeteer-core comes with @wordpress/scripts. */

const fs = require( 'fs' );
const path = require( 'path' );
const { execSync } = require( 'child_process' );
const puppeteer = require( 'puppeteer-core' );

const CHROME = [
	'C:/Program Files/Google/Chrome/Application/chrome.exe',
	'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe',
	'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
	'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
	'/usr/bin/google-chrome',
	'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
].find( ( p ) => fs.existsSync( p ) );

const AXE = require.resolve( 'axe-core/axe.min.js' );

// The pages of the development site that show every block and the event
// page. Pass --pages to check others.
const PAGES = [
	'/calendar/',
	'/rayec-demo/',
	'/registration-block-demo/',
	'/registration-block-demo-split/',
	'/registration-block-demo-compact/',
	'/registration-block-demo-styled/',
	'/my-bookings/',
	'/events/jazz-in-the-hall/',
	'/events/big-night-test-list/',
	'/events/beginners-pottery-six-weeks-course-demo/',
	'/events/spring-craft-market-stalls-booking-tools-demo/',
];

function option( name, fallback ) {
	const found = process.argv.find( ( a ) => a.startsWith( `--${ name }=` ) );
	return found ? found.slice( name.length + 3 ) : fallback;
}

const base = option( 'base', 'http://pinspot-dev.local' ).replace( /\/$/, '' );
const pages = option( 'pages', PAGES.join( ',' ) ).split( ',' ).filter( Boolean );
const widths = option( 'widths', '375,768,1280' ).split( ',' ).map( Number );
const wp = option( 'wp', 'wp' );
const shots = option( 'shots', '' );

function cli( args ) {
	return execSync( `${ wp } ${ args }`, { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } ).trim();
}

/**
 * Runs in the page: what the plugin draws that reaches past the screen, and
 * whether the page itself scrolls sideways.
 */
function measure() {
	const view = document.documentElement.clientWidth;
	const own = ( el ) => el.closest( '[class*="rayec-"]' );
	const visible = ( el ) => {
		const style = getComputedStyle( el );
		if ( style.display === 'none' || style.visibility === 'hidden' ) {
			return false;
		}
		if ( el.closest( '.rayec-sr, [hidden], dialog:not([open])' ) ) {
			return false;
		}
		// Content a scroll box keeps inside itself is not past the screen.
		for ( let p = el.parentElement; p; p = p.parentElement ) {
			const o = getComputedStyle( p ).overflowX;
			if ( o === 'auto' || o === 'scroll' || o === 'hidden' || o === 'clip' ) {
				const box = p.getBoundingClientRect();
				if ( box.right <= view + 1 && box.left >= -1 ) {
					return false;
				}
			}
		}
		const r = el.getBoundingClientRect();
		return r.width > 0 && r.height > 0;
	};
	const label = ( el ) => {
		const cls = [ ...el.classList ].filter( ( c ) => c.startsWith( 'rayec-' ) ).slice( 0, 2 ).join( '.' );
		return el.tagName.toLowerCase() + ( cls ? '.' + cls : '' );
	};

	const ours = [];
	document.querySelectorAll( '[class*="rayec-"], [class*="rayec-"] *' ).forEach( ( el ) => {
		if ( ! visible( el ) ) {
			return;
		}
		const r = el.getBoundingClientRect();
		// Wholly off to the left is deliberate (the spam trap's hidden
		// field) and never makes a page scroll; cut off at either side is not.
		if ( r.right > view + 1 || ( r.left < -1 && r.right > 0 ) ) {
			ours.push( `${ label( own( el ) === el ? el : own( el ) ) } > ${ el.tagName.toLowerCase() } ${ Math.round( r.left ) }..${ Math.round( r.right ) }` );
		}
	} );

	// Mark the outermost elements of the plugin for axe.
	let roots = 0;
	document.querySelectorAll( '[class*="rayec-"]' ).forEach( ( el ) => {
		if ( ! el.parentElement || ! own( el.parentElement ) ) {
			el.setAttribute( 'data-theme-check', '' );
			roots++;
		}
	} );

	const scroll = document.documentElement.scrollWidth - view;
	let culprit = '';
	if ( scroll > 1 && ! ours.length ) {
		// The widest element outside the plugin, so the report can name it.
		let widest = null;
		document.querySelectorAll( 'body *' ).forEach( ( el ) => {
			if ( own( el ) || ! visible( el ) ) {
				return;
			}
			const r = el.getBoundingClientRect();
			if ( r.right > view + 1 && ( ! widest || r.right > widest.r ) ) {
				widest = { el, r: r.right };
			}
		} );
		if ( widest ) {
			const el = widest.el;
			culprit = el.tagName.toLowerCase() + ( el.id ? '#' + el.id : '' ) + ( el.classList.length ? '.' + [ ...el.classList ].slice( 0, 2 ).join( '.' ) : '' );
		}
	}

	return { scroll, ours: ours.slice( 0, 5 ), more: Math.max( 0, ours.length - 5 ), roots, culprit, aside: !! document.querySelector( '.rayec-stick' ) && getComputedStyle( document.querySelector( '.rayec-stick' ) ).display !== 'none' };
}

async function checkPage( page, url, width, theme ) {
	await page.setViewport( { width, height: 900 } );
	const response = await page.goto( url, { waitUntil: 'networkidle0', timeout: 60000 } );
	if ( ! response || response.status() >= 400 ) {
		return { fail: [ `HTTP ${ response ? response.status() : 'no response' }` ], note: [] };
	}
	await page.evaluate( () => document.fonts && document.fonts.ready );

	const m = await page.evaluate( measure );
	const fail = [];
	const note = [];
	if ( ! m.roots ) {
		fail.push( 'nothing from the plugin on the page' );
	}
	m.ours.forEach( ( o ) => fail.push( `past the edge: ${ o }` ) );
	if ( m.more ) {
		fail.push( `and ${ m.more } more past the edge` );
	}
	if ( m.scroll > 1 && ! m.ours.length ) {
		note.push( `the theme scrolls sideways by ${ m.scroll }px${ m.culprit ? ' (' + m.culprit + ')' : '' }; not the plugin` );
	}
	if ( url.includes( '/events/' ) && width >= 1280 ) {
		note.push( m.aside ? 'booking box beside the text' : 'no booking box beside the text' );
	}

	if ( m.roots ) {
		await page.addScriptTag( { path: AXE } );
		const result = await page.evaluate( () =>
			window.axe.run( { include: [ [ '[data-theme-check]' ] ] }, { runOnly: { type: 'tag', values: [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ] } } )
		);
		result.violations.forEach( ( v ) => {
			const first = v.nodes[ 0 ];
			const why = first.any.concat( first.all, first.none ).map( ( c ) => c.message ).filter( Boolean )[ 0 ] || v.help;
			fail.push( `axe ${ v.id }: ${ v.nodes.length } × ${ first.target.join( ' ' ) } (${ why })` );
		} );
	}

	if ( shots ) {
		const slug = url.replace( base, '' ).replace( /[^a-z0-9]+/gi, '-' ).replace( /^-|-$/g, '' ) || 'home';
		fs.mkdirSync( shots, { recursive: true } );
		await page.screenshot( { path: path.join( shots, `${ theme }--${ slug }--${ width }.png` ), fullPage: true } );
	}
	return { fail, note };
}

async function main() {
	if ( ! CHROME ) {
		console.error( 'No Chrome or Edge found. Install one, or add its path to tools/theme-check.js.' );
		process.exit( 1 );
	}

	const start = cli( 'option get stylesheet' );
	const themes = option( 'themes', start ).split( ',' ).filter( Boolean );
	const browser = await puppeteer.launch( { executablePath: CHROME } );
	const page = await browser.newPage();
	await page.emulateMediaFeatures( [ { name: 'prefers-reduced-motion', value: 'reduce' } ] );

	let failures = 0;
	try {
		for ( const theme of themes ) {
			cli( `theme activate ${ theme }` );
			console.log( `\n${ theme }` );
			for ( const p of pages ) {
				for ( const width of widths ) {
					const { fail, note } = await checkPage( page, base + p, width, theme );
					failures += fail.length;
					const mark = fail.length ? 'FAIL' : 'ok  ';
					console.log( `  ${ mark } ${ String( width ).padStart( 4 ) }  ${ p }` );
					fail.forEach( ( f ) => console.log( `         ${ f }` ) );
					note.forEach( ( n ) => console.log( `         · ${ n }` ) );
				}
			}
		}
	} finally {
		await browser.close();
		cli( `theme activate ${ start }` );
	}

	console.log( failures ? `\n${ failures } problem(s).` : '\nEvery page fits and axe is clean.' );
	process.exit( failures ? 1 : 0 );
}

main().catch( ( e ) => {
	console.error( e.message );
	process.exit( 1 );
} );
