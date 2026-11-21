/**
 * Checks that the QR codes the dashboard draws can be read back.
 *
 * Usage: node tests/qr-check.mjs
 *
 * Draws each address with the same qrPath() the dashboard uses, turns the
 * SVG path into pixels, and reads it with jsQR (a development dependency
 * only; it is not part of the plugin).
 */
import jsQR from 'jsqr';
import { qrPath } from '../src/admin/qr-path.mjs';

let passed = 0;
let failed = 0;
const check = ( what, ok, detail = '' ) => {
	if ( ok ) {
		passed++;
		console.log( `  ok    ${ what }` );
	} else {
		failed++;
		console.log( `  FAIL  ${ what }${ detail ? ` (${ detail })` : '' }` );
	}
};

/**
 * Pixels for a path of "M x y h w v1 h-w z" rectangles, black on white.
 *
 * @param {string} d     Path.
 * @param {number} span  Size in squares.
 * @param {number} scale Pixels per square.
 * @return {{data: Uint8ClampedArray, size: number, squares: number}} RGBA pixels, their width, and how many rectangles were drawn.
 */
function raster( d, span, scale ) {
	const size = span * scale;
	const data = new Uint8ClampedArray( size * size * 4 ).fill( 255 );
	const each = /M(\d+) (\d+)h(\d+)v1h-(\d+)z/g;
	let squares = 0;
	let found;
	while ( ( found = each.exec( d ) ) ) {
		const [ , x, y, w ] = found.map( Number );
		squares++;
		for ( let py = y * scale; py < ( y + 1 ) * scale; py++ ) {
			for ( let px = x * scale; px < ( x + w ) * scale; px++ ) {
				const at = ( py * size + px ) * 4;
				data[ at ] = 0;
				data[ at + 1 ] = 0;
				data[ at + 2 ] = 0;
			}
		}
	}
	return { data, size, squares };
}

const addresses = {
	'a check-in page for one date':
		'http://pinspot-dev.local/wp-admin/admin-post.php?action=rayec_check_in&event=28022&date=2026-11-20%2018%3A00%3A00',
	'a short address':
		'https://example.org/wp-admin/admin-post.php?action=rayec_check_in&event=5',
	'a long address on a site in a sub-folder, over HTTPS':
		'https://events.community-arts-trust.example.org/our-calendar/wp-admin/admin-post.php?action=rayec_check_in&event=1234567&date=2027-12-31%2023%3A59%3A00',
};

console.log( '\nReading the codes back' );
for ( const [ what, url ] of Object.entries( addresses ) ) {
	const { d, span } = qrPath( url );
	const { data, size, squares } = raster( d, span, 6 );
	const read = jsQR( data, size, size );
	check(
		`${ what } reads back exactly`,
		!! read && read.data === url,
		read ? read.data : 'not read'
	);
	check(
		`${ what }: a quiet margin of four squares on every side`,
		d.length > 0 &&
			! /M[0-3] /.test( d ) &&
			! / [0-3]h/.test( d ) &&
			squares > 0
	);
}

const small = qrPath( addresses[ 'a short address' ] );
const large = qrPath(
	addresses[ 'a long address on a site in a sub-folder, over HTTPS' ]
);
check(
	'a longer address gets a larger code, not a crowded one',
	large.span > small.span,
	`${ small.span } and ${ large.span }`
);
check(
	'the same address always draws the same code',
	qrPath( addresses[ 'a short address' ] ).d === small.d
);

console.log( `\n${ passed } passed, ${ failed } failed` );
process.exit( failed ? 1 : 0 );
