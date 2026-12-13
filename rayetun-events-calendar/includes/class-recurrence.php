<?php
/**
 * Recurrence engine: expands an RRULE into concrete start times.
 *
 * Expansion happens in the event's own time zone so that a 6pm class stays at
 * 6pm on both sides of a daylight-saving change.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

use DateTimeImmutable;
use DateTimeZone;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * RRULE subset: FREQ, INTERVAL, COUNT, UNTIL, BYDAY, BYMONTHDAY, BYMONTH.
 */
class Recurrence {

	const DAYS = array( 'MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU' );

	/**
	 * Parse an RRULE string into its parts.
	 *
	 * @param string $rrule RRULE, with or without the "RRULE:" prefix.
	 * @return array<string, mixed>
	 */
	public static function parse( string $rrule ): array {
		$rule = array(
			'FREQ'       => '',
			'INTERVAL'   => 1,
			'COUNT'      => 0,
			'UNTIL'      => '',
			'BYDAY'      => array(),
			'BYMONTHDAY' => array(),
			'BYMONTH'    => array(),
		);

		$rrule = strtoupper( trim( (string) preg_replace( '/^RRULE:/i', '', trim( $rrule ) ) ) );
		if ( '' === $rrule ) {
			return $rule;
		}

		foreach ( explode( ';', $rrule ) as $part ) {
			if ( false === strpos( $part, '=' ) ) {
				continue;
			}
			list( $key, $value ) = explode( '=', $part, 2 );

			switch ( $key ) {
				case 'FREQ':
					if ( in_array( $value, array( 'DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY' ), true ) ) {
						$rule['FREQ'] = $value;
					}
					break;
				case 'INTERVAL':
					$rule['INTERVAL'] = max( 1, (int) $value );
					break;
				case 'COUNT':
					$rule['COUNT'] = max( 0, (int) $value );
					break;
				case 'UNTIL':
					if ( preg_match( '/^\d{8}(T\d{6}Z?)?$/', $value ) ) {
						$rule['UNTIL'] = $value;
					}
					break;
				case 'BYDAY':
					foreach ( explode( ',', $value ) as $token ) {
						if ( preg_match( '/^([+-]?\d{1,2})?(MO|TU|WE|TH|FR|SA|SU)$/', $token, $m ) ) {
							$rule['BYDAY'][] = array(
								'ord' => '' === $m[1] ? 0 : (int) $m[1],
								'day' => $m[2],
							);
						}
					}
					break;
				case 'BYMONTHDAY':
					foreach ( explode( ',', $value ) as $token ) {
						$day = (int) $token;
						if ( 0 !== $day && abs( $day ) <= 31 ) {
							$rule['BYMONTHDAY'][] = $day;
						}
					}
					break;
				case 'BYMONTH':
					foreach ( explode( ',', $value ) as $token ) {
						$month = (int) $token;
						if ( $month >= 1 && $month <= 12 ) {
							$rule['BYMONTH'][] = $month;
						}
					}
					break;
			}
		}

		return $rule;
	}

	/**
	 * Whether a string is a usable recurrence rule.
	 *
	 * @param string $rrule RRULE.
	 * @return bool
	 */
	public static function is_valid( string $rrule ): bool {
		$rule = self::parse( $rrule );
		return '' !== $rule['FREQ'];
	}

	/**
	 * Rebuild a clean RRULE string from user input.
	 *
	 * @param string $rrule RRULE.
	 * @return string Normalised rule, or an empty string when invalid.
	 */
	public static function normalize( string $rrule ): string {
		$rule = self::parse( $rrule );
		if ( '' === $rule['FREQ'] ) {
			return '';
		}

		// Two rules that mean the same thing come out as the same string, so
		// that comparing them is comparing strings. "MO,WE" and "WE,MO" are
		// one rule.
		$parts = array( 'FREQ=' . $rule['FREQ'] );
		if ( $rule['INTERVAL'] > 1 ) {
			$parts[] = 'INTERVAL=' . $rule['INTERVAL'];
		}
		if ( $rule['BYMONTH'] ) {
			$months = $rule['BYMONTH'];
			sort( $months, SORT_NUMERIC );
			$parts[] = 'BYMONTH=' . implode( ',', $months );
		}
		if ( $rule['BYMONTHDAY'] ) {
			$days = $rule['BYMONTHDAY'];
			sort( $days, SORT_NUMERIC );
			$parts[] = 'BYMONTHDAY=' . implode( ',', $days );
		}
		if ( $rule['BYDAY'] ) {
			$by_day = $rule['BYDAY'];
			usort(
				$by_day,
				static function ( $a, $b ) {
					if ( $a['ord'] !== $b['ord'] ) {
						return $a['ord'] <=> $b['ord'];
					}
					return array_search( $a['day'], self::DAYS, true ) <=> array_search( $b['day'], self::DAYS, true );
				}
			);
			$parts[] = 'BYDAY=' . implode(
				',',
				array_map(
					static fn( $d ) => ( 0 !== $d['ord'] ? $d['ord'] : '' ) . $d['day'],
					$by_day
				)
			);
		}
		if ( $rule['COUNT'] > 0 ) {
			$parts[] = 'COUNT=' . $rule['COUNT'];
		} elseif ( '' !== $rule['UNTIL'] ) {
			$parts[] = 'UNTIL=' . $rule['UNTIL'];
		}

		return implode( ';', $parts );
	}

	/**
	 * End a rule on a given date, replacing any COUNT or UNTIL it had.
	 *
	 * @param string $rrule RRULE.
	 * @param string $until Last allowed date as "Ymd".
	 * @return string
	 */
	public static function with_until( string $rrule, string $until ): string {
		$parts = array_filter(
			explode( ';', self::normalize( $rrule ) ),
			static fn( $part ) => 0 !== strpos( $part, 'COUNT=' ) && 0 !== strpos( $part, 'UNTIL=' )
		);
		if ( ! $parts ) {
			return '';
		}
		$parts[] = 'UNTIL=' . $until;
		return implode( ';', $parts );
	}

	/**
	 * Expand a rule into start times.
	 *
	 * @param DateTimeImmutable      $start      First occurrence, in the event's time zone.
	 * @param string                 $rrule      RRULE.
	 * @param DateTimeImmutable|null $window_end Do not generate past this moment.
	 * @param int                    $limit      Maximum number of occurrences.
	 * @return DateTimeImmutable[]
	 */
	public static function expand( DateTimeImmutable $start, string $rrule, ?DateTimeImmutable $window_end = null, int $limit = 1000 ): array {
		$rule = self::parse( $rrule );
		if ( '' === $rule['FREQ'] ) {
			return array( $start );
		}

		$tz    = $start->getTimezone();
		$until = self::parse_until( $rule['UNTIL'], $tz );
		if ( $window_end && ( ! $until || $window_end < $until ) ) {
			$hard_stop = $window_end;
		} else {
			$hard_stop = $until;
		}
		if ( $rule['COUNT'] > 0 ) {
			$limit = min( $limit, $rule['COUNT'] );
		}

		$results = array( $start );
		$seen    = array( $start->format( 'Y-m-d H:i' ) => true );
		$hour    = (int) $start->format( 'G' );
		$minute  = (int) $start->format( 'i' );

		$found = count( $results );
		for ( $n = 0; $n < 6000 && $found < $limit; $n++ ) {
			$step       = $n * $rule['INTERVAL'];
			$candidates = self::period_candidates( $rule, $start, $step, $hour, $minute );
			$period_min = self::period_start( $rule['FREQ'], $start, $step );

			if ( $hard_stop && $period_min > $hard_stop ) {
				break;
			}

			foreach ( $candidates as $candidate ) {
				if ( $candidate <= $start ) {
					continue;
				}
				if ( $hard_stop && $candidate > $hard_stop ) {
					break 2;
				}
				$key = $candidate->format( 'Y-m-d H:i' );
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$results[]    = $candidate;
				if ( count( $results ) >= $limit ) {
					break 2;
				}
			}
		}

		return $results;
	}

	/**
	 * Parse an UNTIL value.
	 *
	 * @param string       $until Raw UNTIL.
	 * @param DateTimeZone $tz    Event time zone.
	 * @return DateTimeImmutable|null
	 */
	private static function parse_until( string $until, DateTimeZone $tz ): ?DateTimeImmutable {
		if ( '' === $until ) {
			return null;
		}
		if ( 8 === strlen( $until ) ) {
			$date = DateTimeImmutable::createFromFormat( '!Ymd', $until, $tz );
			return $date ? $date->setTime( 23, 59, 59 ) : null;
		}
		if ( 'Z' === substr( $until, -1 ) ) {
			$date = DateTimeImmutable::createFromFormat( '!Ymd\THis\Z', $until, new DateTimeZone( 'UTC' ) );
			return $date ? $date : null;
		}
		$date = DateTimeImmutable::createFromFormat( '!Ymd\THis', $until, $tz );
		return $date ? $date : null;
	}

	/**
	 * First moment of the nth period, used to know when to stop.
	 *
	 * @param string            $freq  Frequency.
	 * @param DateTimeImmutable $start Series start.
	 * @param int               $step  Periods from the start.
	 * @return DateTimeImmutable
	 */
	private static function period_start( string $freq, DateTimeImmutable $start, int $step ): DateTimeImmutable {
		$day = $start->setTime( 0, 0, 0 );
		switch ( $freq ) {
			case 'DAILY':
				return $day->modify( "+{$step} days" );
			case 'WEEKLY':
				$monday = $day->modify( '-' . ( (int) $day->format( 'N' ) - 1 ) . ' days' );
				return $monday->modify( "+{$step} weeks" );
			case 'MONTHLY':
				return $day->modify( 'first day of this month' )->modify( "+{$step} months" );
			default:
				return $day->setDate( (int) $day->format( 'Y' ) + $step, 1, 1 );
		}
	}

	/**
	 * Candidate start times inside the nth period, in order.
	 *
	 * @param array<string, mixed> $rule   Parsed rule.
	 * @param DateTimeImmutable    $start  Series start.
	 * @param int                  $step   Periods from the start.
	 * @param int                  $hour   Wall-clock hour.
	 * @param int                  $minute Wall-clock minute.
	 * @return DateTimeImmutable[]
	 */
	private static function period_candidates( array $rule, DateTimeImmutable $start, int $step, int $hour, int $minute ): array {
		$base = self::period_start( $rule['FREQ'], $start, $step );
		$out  = array();

		switch ( $rule['FREQ'] ) {
			case 'DAILY':
				if ( $rule['BYDAY'] ) {
					$allowed = array_column( $rule['BYDAY'], 'day' );
					if ( ! in_array( self::DAYS[ (int) $base->format( 'N' ) - 1 ], $allowed, true ) ) {
						break;
					}
				}
				$out[] = $base->setTime( $hour, $minute );
				break;

			case 'WEEKLY':
				$days = $rule['BYDAY'] ? array_column( $rule['BYDAY'], 'day' ) : array( self::DAYS[ (int) $start->format( 'N' ) - 1 ] );
				foreach ( self::DAYS as $offset => $code ) {
					if ( in_array( $code, $days, true ) ) {
						$out[] = $base->modify( "+{$offset} days" )->setTime( $hour, $minute );
					}
				}
				break;

			case 'MONTHLY':
				$out = self::month_candidates( $rule, $start, (int) $base->format( 'Y' ), (int) $base->format( 'n' ), $hour, $minute );
				break;

			case 'YEARLY':
				$year   = (int) $base->format( 'Y' );
				$months = $rule['BYMONTH'] ? $rule['BYMONTH'] : array( (int) $start->format( 'n' ) );
				sort( $months );
				foreach ( $months as $month ) {
					$out = array_merge( $out, self::month_candidates( $rule, $start, $year, $month, $hour, $minute ) );
				}
				break;
		}

		return $out;
	}

	/**
	 * Candidate start times inside one calendar month.
	 *
	 * @param array<string, mixed> $rule   Parsed rule.
	 * @param DateTimeImmutable    $start  Series start.
	 * @param int                  $year   Year.
	 * @param int                  $month  Month.
	 * @param int                  $hour   Wall-clock hour.
	 * @param int                  $minute Wall-clock minute.
	 * @return DateTimeImmutable[]
	 */
	private static function month_candidates( array $rule, DateTimeImmutable $start, int $year, int $month, int $hour, int $minute ): array {
		$days_in_month = (int) $start->setDate( $year, $month, 1 )->format( 't' );
		$days          = array();

		if ( $rule['BYMONTHDAY'] ) {
			foreach ( $rule['BYMONTHDAY'] as $day ) {
				$resolved = $day > 0 ? $day : $days_in_month + $day + 1;
				if ( $resolved >= 1 && $resolved <= $days_in_month ) {
					$days[] = $resolved;
				}
			}
		} elseif ( $rule['BYDAY'] ) {
			foreach ( $rule['BYDAY'] as $by_day ) {
				$weekday = array_search( $by_day['day'], self::DAYS, true ) + 1;
				$matches = array();
				for ( $d = 1; $d <= $days_in_month; $d++ ) {
					if ( (int) $start->setDate( $year, $month, $d )->format( 'N' ) === $weekday ) {
						$matches[] = $d;
					}
				}
				if ( 0 === $by_day['ord'] ) {
					$days = array_merge( $days, $matches );
				} elseif ( $by_day['ord'] > 0 && isset( $matches[ $by_day['ord'] - 1 ] ) ) {
					$days[] = $matches[ $by_day['ord'] - 1 ];
				} elseif ( $by_day['ord'] < 0 && isset( $matches[ count( $matches ) + $by_day['ord'] ] ) ) {
					$days[] = $matches[ count( $matches ) + $by_day['ord'] ];
				}
			}
		} else {
			$day = (int) $start->format( 'j' );
			if ( $day <= $days_in_month ) {
				$days[] = $day;
			}
		}

		$days = array_unique( $days );
		sort( $days );

		return array_map(
			static fn( $d ) => $start->setDate( $year, $month, $d )->setTime( $hour, $minute ),
			$days
		);
	}

	/**
	 * Work out the repeat that gives exactly these dates.
	 *
	 * Another calendar may hand over the dates of a series rather than its
	 * rule. This tries the shapes a person would have picked (every year,
	 * every month on a day or a weekday, every week on some days, every few
	 * days) and keeps one only when expanding it gives back every date. Any
	 * date the rule adds on top comes back as a skipped date, and a rule that
	 * would need too many of those is not offered: the dates did not follow it.
	 *
	 * @param DateTimeImmutable[] $dates Starts, all in the event's time zone.
	 * @return array{rrule: string, exdates: array<int, string>}|null
	 */
	public static function from_dates( array $dates ): ?array {
		$by_key = array();
		foreach ( $dates as $date ) {
			$by_key[ $date->format( 'Y-m-d H:i' ) ] = $date;
		}
		ksort( $by_key );
		$dates = array_values( $by_key );
		if ( count( $dates ) < 2 || count( $dates ) > 1000 ) {
			return null;
		}

		// One rule gives one time of day; dates at different times follow no rule of ours.
		$first = $dates[0];
		foreach ( $dates as $date ) {
			if ( $date->format( 'H:i' ) !== $first->format( 'H:i' ) ) {
				return null;
			}
		}

		$day_zero  = self::day_number( $first );
		$week_zero = $day_zero - ( (int) $first->format( 'N' ) - 1 );
		$gaps      = array(
			'days'   => 0,
			'weeks'  => 0,
			'months' => 0,
			'years'  => 0,
		);
		$weekdays  = array();
		$monthdays = array();
		$nths      = array();
		$lasts     = array();
		$yeardays  = array();

		foreach ( $dates as $date ) {
			$day  = self::day_number( $date );
			$week = $day - ( (int) $date->format( 'N' ) - 1 );

			$gaps['days']   = self::gcd( $gaps['days'], $day - $day_zero );
			$gaps['weeks']  = self::gcd( $gaps['weeks'], intdiv( $week - $week_zero, 7 ) );
			$gaps['months'] = self::gcd( $gaps['months'], ( (int) $date->format( 'Y' ) * 12 + (int) $date->format( 'n' ) ) - ( (int) $first->format( 'Y' ) * 12 + (int) $first->format( 'n' ) ) );
			$gaps['years']  = self::gcd( $gaps['years'], (int) $date->format( 'Y' ) - (int) $first->format( 'Y' ) );

			$weekday                                 = self::DAYS[ (int) $date->format( 'N' ) - 1 ];
			$weekdays[ $weekday ]                    = true;
			$monthdays[ (int) $date->format( 'j' ) ] = true;
			$nths[ intdiv( (int) $date->format( 'j' ) - 1, 7 ) + 1 ]                      = true;
			$lasts[ (int) $date->format( 'j' ) + 7 > (int) $date->format( 't' ) ? 1 : 0 ] = true;
			$yeardays[ $date->format( 'm-d' ) ] = true;
		}

		$shape = static function ( string $freq, int $every, string $by = '' ): string {
			return 'FREQ=' . $freq . ( $every > 1 ? ';INTERVAL=' . $every : '' ) . $by;
		};

		// Tried in this order, so that of two equally good rules the plainer one wins.
		$shapes = array();
		if ( 1 === count( $yeardays ) ) {
			$shapes[] = $shape( 'YEARLY', max( 1, $gaps['years'] ) );
		}
		if ( 1 === count( $monthdays ) ) {
			$shapes[] = $shape( 'MONTHLY', max( 1, $gaps['months'] ), ';BYMONTHDAY=' . array_key_first( $monthdays ) );
		}
		if ( 1 === count( $weekdays ) ) {
			$weekday = (string) array_key_first( $weekdays );
			if ( 1 === count( $nths ) && array_key_first( $nths ) <= 4 ) {
				$shapes[] = $shape( 'MONTHLY', max( 1, $gaps['months'] ), ';BYDAY=' . array_key_first( $nths ) . $weekday );
			}
			if ( array( 1 => true ) === $lasts ) {
				$shapes[] = $shape( 'MONTHLY', max( 1, $gaps['months'] ), ';BYDAY=-1' . $weekday );
			}
		}
		$weekly = $shape( 'WEEKLY', max( 1, $gaps['weeks'] ), ';BYDAY=' . implode( ',', array_values( array_intersect( self::DAYS, array_keys( $weekdays ) ) ) ) );
		$daily  = $shape( 'DAILY', max( 1, $gaps['days'] ) );
		// "Every day" reads plainer than "Tuesday to Friday" for four days in a row,
		// but "every 7 days" is just "every week on Tuesday" said badly.
		array_push( $shapes, ...( 0 === $gaps['days'] % 7 ? array( $weekly, $daily ) : array( $daily, $weekly ) ) );

		$until = end( $dates )->format( 'Ymd' );
		$best  = null;
		foreach ( $shapes as $candidate ) {
			$rrule = self::with_until( $candidate, $until );
			$made  = array();
			foreach ( self::expand( $first, $rrule, null, 1000 ) as $date ) {
				$made[ $date->format( 'Y-m-d H:i' ) ] = true;
			}
			if ( array_diff_key( $by_key, $made ) ) {
				continue;
			}

			$skipped = array_map(
				static fn( $key ) => substr( (string) $key, 0, 10 ),
				array_keys( array_diff_key( $made, $by_key ) )
			);
			if ( count( $skipped ) > intdiv( count( $dates ), 3 ) ) {
				continue;
			}
			if ( null === $best || count( $skipped ) < count( $best['exdates'] ) ) {
				$best = array(
					'rrule'   => $rrule,
					'exdates' => array_values( $skipped ),
				);
			}
		}

		return $best;
	}

	/**
	 * Days since 1970 for a date's calendar day, whatever its time zone.
	 *
	 * @param DateTimeImmutable $date Date.
	 * @return int
	 */
	private static function day_number( DateTimeImmutable $date ): int {
		return intdiv( (int) gmmktime( 0, 0, 0, (int) $date->format( 'n' ), (int) $date->format( 'j' ), (int) $date->format( 'Y' ) ), 86400 );
	}

	/**
	 * Greatest common divisor.
	 *
	 * @param int $a First.
	 * @param int $b Second.
	 * @return int
	 */
	private static function gcd( int $a, int $b ): int {
		$a = abs( $a );
		$b = abs( $b );
		while ( 0 !== $b ) {
			list( $a, $b ) = array( $b, $a % $b );
		}
		return $a;
	}

	/**
	 * Describe a rule in plain language.
	 *
	 * @param string            $rrule RRULE.
	 * @param DateTimeImmutable $start Series start.
	 * @return string
	 */
	public static function describe( string $rrule, DateTimeImmutable $start ): string {
		$rule = self::parse( $rrule );
		if ( '' === $rule['FREQ'] ) {
			return __( 'Does not repeat', 'rayetun-events-calendar' );
		}

		$names = array(
			'MO' => __( 'Monday', 'rayetun-events-calendar' ),
			'TU' => __( 'Tuesday', 'rayetun-events-calendar' ),
			'WE' => __( 'Wednesday', 'rayetun-events-calendar' ),
			'TH' => __( 'Thursday', 'rayetun-events-calendar' ),
			'FR' => __( 'Friday', 'rayetun-events-calendar' ),
			'SA' => __( 'Saturday', 'rayetun-events-calendar' ),
			'SU' => __( 'Sunday', 'rayetun-events-calendar' ),
		);
		$ords  = array(
			1  => __( 'first', 'rayetun-events-calendar' ),
			2  => __( 'second', 'rayetun-events-calendar' ),
			3  => __( 'third', 'rayetun-events-calendar' ),
			4  => __( 'fourth', 'rayetun-events-calendar' ),
			5  => __( 'fifth', 'rayetun-events-calendar' ),
			-1 => __( 'last', 'rayetun-events-calendar' ),
		);

		$interval = $rule['INTERVAL'];
		switch ( $rule['FREQ'] ) {
			case 'DAILY':
				/* translators: %d: number of days. */
				$text = 1 === $interval ? __( 'Every day', 'rayetun-events-calendar' ) : sprintf( __( 'Every %d days', 'rayetun-events-calendar' ), $interval );
				break;
			case 'WEEKLY':
				/* translators: %d: number of weeks. */
				$text = 1 === $interval ? __( 'Every week', 'rayetun-events-calendar' ) : sprintf( __( 'Every %d weeks', 'rayetun-events-calendar' ), $interval );
				break;
			case 'MONTHLY':
				/* translators: %d: number of months. */
				$text = 1 === $interval ? __( 'Every month', 'rayetun-events-calendar' ) : sprintf( __( 'Every %d months', 'rayetun-events-calendar' ), $interval );
				break;
			default:
				/* translators: %d: number of years. */
				$text = 1 === $interval ? __( 'Every year', 'rayetun-events-calendar' ) : sprintf( __( 'Every %d years', 'rayetun-events-calendar' ), $interval );
		}

		if ( $rule['BYDAY'] ) {
			$labels = array();
			foreach ( $rule['BYDAY'] as $by_day ) {
				$label = $names[ $by_day['day'] ];
				if ( 0 !== $by_day['ord'] && isset( $ords[ $by_day['ord'] ] ) ) {
					/* translators: 1: ordinal such as "second", 2: weekday name. */
					$label = sprintf( __( 'the %1$s %2$s', 'rayetun-events-calendar' ), $ords[ $by_day['ord'] ], $label );
				}
				$labels[] = $label;
			}
			/* translators: 1: frequency such as "Every week", 2: list of weekdays. */
			$text = sprintf( __( '%1$s on %2$s', 'rayetun-events-calendar' ), $text, wp_sprintf( '%l', $labels ) );
		} elseif ( $rule['BYMONTHDAY'] ) {
			/* translators: 1: frequency such as "Every month", 2: list of day numbers. */
			$text = sprintf( __( '%1$s on day %2$s', 'rayetun-events-calendar' ), $text, wp_sprintf( '%l', array_map( 'strval', $rule['BYMONTHDAY'] ) ) );
		}

		if ( $rule['COUNT'] > 0 ) {
			/* translators: 1: recurrence description, 2: number of occurrences. */
			$text = sprintf( __( '%1$s, %2$d times', 'rayetun-events-calendar' ), $text, $rule['COUNT'] );
		} else {
			$until = self::parse_until( $rule['UNTIL'], $start->getTimezone() );
			if ( $until ) {
				/* translators: 1: recurrence description, 2: end date. */
				$text = sprintf( __( '%1$s until %2$s', 'rayetun-events-calendar' ), $text, wp_date( get_option( 'date_format' ), $until->getTimestamp(), $start->getTimezone() ) );
			}
		}

		return $text;
	}
}
