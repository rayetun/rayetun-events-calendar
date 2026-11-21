import qrcode from 'qrcode-generator';

/**
 * The squares of a QR code as one SVG path, with the quiet margin of four
 * squares that scanners need. Kept apart from the component so the test in
 * tools/ can draw exactly what the dashboard draws and read it back.
 *
 * @param {string} text What the code holds.
 * @return {{d: string, span: number}} The path, and the width and height in squares.
 */
export function qrPath( text ) {
	// Type 0 picks the smallest code that fits; M recovers 15% damage.
	const qr = qrcode( 0, 'M' );
	qr.addData( text );
	qr.make();
	const count = qr.getModuleCount();
	const margin = 4;
	let d = '';
	for ( let row = 0; row < count; row++ ) {
		// One rectangle per run of dark squares along the row.
		let col = 0;
		while ( col < count ) {
			if ( ! qr.isDark( row, col ) ) {
				col++;
				continue;
			}
			const from = col;
			while ( col < count && qr.isDark( row, col ) ) {
				col++;
			}
			d += `M${ from + margin } ${ row + margin }h${ col - from }v1h-${
				col - from
			}z`;
		}
	}
	return { d, span: count + margin * 2 };
}
