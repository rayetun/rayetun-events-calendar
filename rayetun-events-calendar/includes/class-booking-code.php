<?php
/**
 * A short code for each booking, to give at the door.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every booking has a code like "K4F9-QX2M". It is worked out from the
 * booking's number and the site's own secret, so it is never stored, every
 * booking made before this existed has one too, and nobody can guess
 * another person's code from their own.
 *
 * People find it in their confirmation email and their bookings. At the
 * door, the phone check-in and Who is coming find a booking by its code as
 * well as by name, which helps when two people share a name or a name is
 * hard to spell.
 *
 * Add-ons use the same code: a printed ticket shows this code, and a QR
 * code holds it, so a code read out and a code scanned always agree. Keep
 * the recipe as it is: changing it would change every code already sent.
 */
class Booking_Code {

	/**
	 * Letters and digits a code is made of: no 0, O, 1 or I, which are
	 * easy to mix up when read aloud or typed.
	 */
	const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	/**
	 * Statuses of a booking whose code means something at the door.
	 */
	const HOLDING = array( 'confirmed', 'attended' );

	/**
	 * A booking's code for one purpose: eight letters and digits only this
	 * site can make. "scan" is the code people see; add-ons may ask for
	 * another purpose, such as a secret link to a ticket, which gives a
	 * different code.
	 *
	 * @param int    $id      Registration ID.
	 * @param string $purpose "scan", or an add-on's own purpose.
	 * @return string
	 */
	public static function make( int $id, string $purpose = 'scan' ): string {
		// The "rayecp_ticket" in the message is part of the recipe: the
		// codes were first made by the Pro add-on, and every code already
		// printed or emailed must stay the same.
		$hash = hash_hmac( 'sha256', 'rayecp_ticket|' . $purpose . '|' . $id, wp_salt( 'auth' ), true );
		$code = '';
		for ( $i = 0; $i < 8; $i++ ) {
			$code .= self::ALPHABET[ ord( $hash[ $i ] ) % 32 ];
		}
		return $code;
	}

	/**
	 * The code as people read it: "K4F9-QX2M".
	 *
	 * @param int $id Registration ID.
	 * @return string
	 */
	public static function readable( int $id ): string {
		$code = self::make( $id );
		return substr( $code, 0, 4 ) . '-' . substr( $code, 4 );
	}

	/**
	 * Whether a booking's code is worth showing: it has a place.
	 *
	 * @param object $row Registration.
	 * @return bool
	 */
	public static function shows( object $row ): bool {
		return in_array( (string) $row->status, self::HOLDING, true );
	}

	/**
	 * The code in the forms people type it, lower case, for a search to
	 * match: "k4f9-qx2m k4f9qx2m k4f9 qx2m".
	 *
	 * @param int $id Registration ID.
	 * @return string
	 */
	public static function searchable( int $id ): string {
		$code = strtolower( self::make( $id ) );
		$a    = substr( $code, 0, 4 );
		$b    = substr( $code, 4 );
		return $a . '-' . $b . ' ' . $code . ' ' . $a . ' ' . $b;
	}
}
