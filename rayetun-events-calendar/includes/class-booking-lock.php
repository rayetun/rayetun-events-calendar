<?php
/**
 * The lock that lets one booking at a time count and take a date's places.
 *
 * Where the database has MySQL named locks, those are used: the database
 * keeps them for the request's connection and lets go if the request dies.
 *
 * Where it has none (the SQLite database WordPress Playground uses, or a host
 * that turns them off), a row in the options table stands in. While held, the
 * row holds the time it runs out and a token only its holder knows; when free,
 * it says so. Every change is one UPDATE that names the value it expects:
 *
 * - taken when free or run out, so of two requests that see it free, only
 *   one gets it;
 * - let go by marking it free, only if it still holds our own token, so a
 *   request that has outlived its lock cannot let go of someone else's;
 * - checked just before a booking is written, and renewed then if it has
 *   little time left.
 *
 * The row is never deleted while people are booking: on MySQL, adding and
 * deleting a row that others are trying to add leads to deadlocks. Free rows
 * are tidied away once a day. Every read goes to the table itself, never to
 * WordPress's option cache, which would keep the first answer for the whole
 * request.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Booking locks.
 */
class Booking_Lock {

	/**
	 * Seconds a stand-in lock lasts before someone else may take it over: a
	 * request that died cannot hold a date for long.
	 */
	const LASTS = 30;

	/**
	 * Seconds to wait for a lock before giving up.
	 */
	const WAIT = 5;

	/**
	 * Seconds a stand-in lock must have left for a booking to be written
	 * without renewing it first.
	 */
	const SPARE = 10;

	/**
	 * A stand-in lock nobody holds.
	 */
	const FREE = '0:free';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( Installer::CRON_HOOK, array( __CLASS__, 'tidy' ) );
	}

	/**
	 * Locks this request holds: name => kind ("mysql" or "row"), the row's
	 * value, and how many times it was taken.
	 *
	 * @var array<string, array{kind: string, value: string, depth: int}>
	 */
	private static array $held = array();

	/**
	 * Whether the database has named locks, once asked.
	 *
	 * @var bool|null
	 */
	private static ?bool $named = null;

	/**
	 * Take a lock, waiting up to five seconds for it.
	 *
	 * Taking one this request already holds succeeds, and it is then let go
	 * as many times as it was taken.
	 *
	 * @param string $name Lock name.
	 * @return bool Whether it is ours.
	 */
	public static function take( string $name ): bool {
		global $wpdb;

		if ( isset( self::$held[ $name ] ) ) {
			++self::$held[ $name ]['depth'];
			return true;
		}

		if ( false !== self::$named ) {
			$suppress = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a MySQL named lock, held only while the places are counted and the row written.
			$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, self::WAIT ) );
			$wpdb->suppress_errors( $suppress );
			if ( null !== $got && '' === (string) $wpdb->last_error ) {
				self::$named = true;
				if ( 1 !== (int) $got ) {
					return false;
				}
				self::$held[ $name ] = array(
					'kind'  => 'mysql',
					'value' => '',
					'depth' => 1,
				);
				return true;
			}
			self::$named = false;
		}

		$until = microtime( true ) + self::WAIT;
		do {
			$value = self::row_take( $name );
			if ( '' !== $value ) {
				self::$held[ $name ] = array(
					'kind'  => 'row',
					'value' => $value,
					'depth' => 1,
				);
				return true;
			}
			// A little apart, so the waiting do not all ask at once.
			usleep( wp_rand( 50000, 120000 ) );
		} while ( microtime( true ) < $until );

		return false;
	}

	/**
	 * Whether a lock taken by take() is still ours, just before writing.
	 *
	 * A stand-in lock can run out under a slow request and be taken over; if
	 * it is still ours, it is made to last another half minute.
	 *
	 * @param string $name Lock name.
	 * @return bool
	 */
	public static function still_ours( string $name ): bool {
		global $wpdb;

		$held = self::$held[ $name ] ?? null;
		if ( ! $held ) {
			return false;
		}
		if ( 'mysql' === $held['kind'] ) {
			return true;
		}
		// Ours, with time to spare: nobody can take it over before the
		// booking is written, so there is nothing to change.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read from the table, never the option cache.
		$now = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::option( $name ) ) );
		if ( $now !== $held['value'] ) {
			return false;
		}
		if ( (int) strtok( $now, ':' ) - time() > self::SPARE ) {
			return true;
		}
		$fresh = self::value();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the lock's own row, compared and renewed in one step.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s', $wpdb->options, $fresh, self::option( $name ), $held['value'] ) );
		if ( 1 !== (int) $wpdb->rows_affected ) {
			return false;
		}
		self::$held[ $name ]['value'] = $fresh;
		return true;
	}

	/**
	 * Let go of a lock taken by take(). A lock this request does not hold is
	 * left alone.
	 *
	 * @param string $name Lock name.
	 * @return void
	 */
	public static function release( string $name ): void {
		global $wpdb;

		$held = self::$held[ $name ] ?? null;
		if ( ! $held ) {
			return;
		}
		if ( --self::$held[ $name ]['depth'] > 0 ) {
			return;
		}
		unset( self::$held[ $name ] );

		if ( 'mysql' === $held['kind'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- releasing the named lock taken above.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
			return;
		}
		// Only our own: if it ran out and someone took it over, it is theirs.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the lock's own row.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s', $wpdb->options, self::FREE, self::option( $name ), $held['value'] ) );
	}

	/**
	 * Remove stand-in rows nobody holds, and ones left by a request that died
	 * over an hour ago. Runs once a day.
	 *
	 * @return int How many were removed.
	 */
	public static function tidy(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the locks' own rows.
		$rows    = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name LIKE %s LIMIT 500', $wpdb->options, $wpdb->esc_like( 'rayec_lock_' ) . '%' ) );
		$removed = 0;
		foreach ( $rows as $row ) {
			if ( (int) strtok( (string) $row->option_value, ':' ) > time() - HOUR_IN_SECONDS ) {
				continue;
			}
			// Named with the value seen, so one taken meanwhile stays.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the lock's own row.
			$removed += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, (string) $row->option_name, (string) $row->option_value ) );
		}
		return $removed;
	}

	/**
	 * Use the stand-in lock whatever the database has; for tests.
	 *
	 * @param bool $on Whether to.
	 * @return void
	 */
	public static function use_rows( bool $on = true ): void {
		self::$named = $on ? false : null;
	}

	/**
	 * Try once to take a stand-in lock.
	 *
	 * @param string $name Lock name.
	 * @return string The value now in the row if it is ours, or empty.
	 */
	private static function row_take( string $name ): string {
		global $wpdb;

		$option = self::option( $name );
		$value  = self::value();

		// A plain read, which locks nothing.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read from the table, never the option cache.
		$now = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $option ) );
		if ( null === $now ) {
			// The first booking on this date: add the row, free. Whoever adds
			// it, everyone then takes it the same way.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the lock's own row; added only if there is none.
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $wpdb->options, $option, self::FREE, 'off' ) );
			$now = self::FREE;
		}
		if ( (int) strtok( (string) $now, ':' ) >= time() ) {
			return ''; // Someone holds it.
		}
		// Free, or run out: take it, if nobody else got there first.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the lock's own row, compared and changed in one step.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s', $wpdb->options, $value, $option, (string) $now ) );
		return 1 === (int) $wpdb->rows_affected ? $value : '';
	}

	/**
	 * The options row that stands in for a lock.
	 *
	 * @param string $name Lock name.
	 * @return string
	 */
	private static function option( string $name ): string {
		return 'rayec_lock_' . md5( $name );
	}

	/**
	 * A new value for a stand-in lock: when it runs out, and a token nobody
	 * else has.
	 *
	 * @return string
	 */
	private static function value(): string {
		return ( time() + self::LASTS ) . ':' . wp_generate_password( 20, false );
	}
}
