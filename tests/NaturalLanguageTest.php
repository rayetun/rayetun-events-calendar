<?php
/**
 * Plain-language scheduling.
 *
 * Every sentence the plugin shows people as an example (the readme, the
 * dashboard's hint, the screenshots) is here, because an example that does not
 * work is the first thing someone tries and the first thing they report.
 *
 * @package RayEtun\EventsCalendar
 */

declare( strict_types = 1 );

namespace RayEtun\EventsCalendar\Tests;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use RayEtun\EventsCalendar\Natural_Language;

/**
 * Sentence parsing.
 */
final class NaturalLanguageTest extends TestCase {

	/**
	 * Parse a sentence on Sunday 13 December 2026, 10am in London.
	 *
	 * @param string $text Sentence.
	 * @return array<string, mixed>
	 */
	private function parse( string $text ): array {
		$tz = new DateTimeZone( 'Europe/London' );
		return Natural_Language::parse( $text, $tz, new DateTimeImmutable( '2026-12-13 10:00', $tz ) );
	}

	/**
	 * The readme's first example.
	 */
	public function test_every_second_tuesday_is_fortnightly(): void {
		$r = $this->parse( 'every second Tuesday at 7pm' );
		$this->assertSame( 'FREQ=WEEKLY;INTERVAL=2;BYDAY=TU', $r['rrule'] );
		$this->assertSame( '2026-12-15T19:00', $r['start'] );
		$this->assertSame( '2026-12-15T20:00', $r['end'] );
		$this->assertSame( '', $r['title'] );
	}

	/**
	 * A title in front of the schedule is kept as the title.
	 */
	public function test_title_before_every_second_tuesday(): void {
		$r = $this->parse( 'Life drawing every second Tuesday at 7pm' );
		$this->assertSame( 'Life drawing', $r['title'] );
		$this->assertSame( 'FREQ=WEEKLY;INTERVAL=2;BYDAY=TU', $r['rrule'] );
	}

	/**
	 * "Every other" means the same as "every second".
	 */
	public function test_every_other_tuesday(): void {
		$r = $this->parse( 'Book club every other Tuesday at 7pm' );
		$this->assertSame( 'Book club', $r['title'] );
		$this->assertSame( 'FREQ=WEEKLY;INTERVAL=2;BYDAY=TU', $r['rrule'] );
		$this->assertFalse( $r['all_day'] );
	}

	/**
	 * Without a time the event is all day.
	 */
	public function test_every_other_tuesday_without_a_time_is_all_day(): void {
		$r = $this->parse( 'every other Tuesday' );
		$this->assertSame( 'FREQ=WEEKLY;INTERVAL=2;BYDAY=TU', $r['rrule'] );
		$this->assertTrue( $r['all_day'] );
		$this->assertSame( '2026-12-15T00:00', $r['start'] );
	}

	/**
	 * A gap of three weeks, and more than one day.
	 */
	public function test_every_third_monday_and_thursday(): void {
		$r = $this->parse( 'every third Mon and Thu at 6pm' );
		$this->assertSame( 'FREQ=WEEKLY;INTERVAL=3;BYDAY=MO,TH', $r['rrule'] );
	}

	/**
	 * "The second Tuesday of the month" stays a monthly rule.
	 */
	public function test_second_tuesday_of_the_month_is_monthly(): void {
		$r = $this->parse( 'Life drawing on the second Tuesday of the month at 7pm' );
		$this->assertSame( 'FREQ=MONTHLY;BYDAY=2TU', $r['rrule'] );
		$this->assertSame( '2027-01-12T19:00', $r['start'] );
	}

	/**
	 * The readme's second example: the "20" is a date, not the end of the class.
	 */
	public function test_weekdays_until_a_date(): void {
		$r = $this->parse( 'weekdays at 9am until 20 December' );
		$this->assertSame( 'FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR;UNTIL=20261220', $r['rrule'] );
		$this->assertSame( '2026-12-14T09:00', $r['start'] );
		$this->assertSame( '2026-12-14T10:00', $r['end'] );
		$this->assertSame( '', $r['title'] );
	}

	/**
	 * "20th of December" is a date as well.
	 */
	public function test_until_an_ordinal_date(): void {
		$r = $this->parse( 'Standup weekdays at 9am until the 20th of December' );
		$this->assertSame( 'Standup', $r['title'] );
		$this->assertSame( '2026-12-14T10:00', $r['end'] );
		$this->assertStringEndsWith( 'UNTIL=20261220', $r['rrule'] );
	}

	/**
	 * A real time range is still a time range.
	 */
	public function test_a_time_range_still_reads_as_one(): void {
		$r = $this->parse( 'Choir every Wednesday 7:30pm to 9pm' );
		$this->assertSame( '2026-12-16T19:30', $r['start'] );
		$this->assertSame( '2026-12-16T21:00', $r['end'] );
		$r = $this->parse( 'Repair cafe on the last Saturday of every month 10am-1pm' );
		$this->assertSame( '2026-12-26T10:00', $r['start'] );
		$this->assertSame( '2026-12-26T13:00', $r['end'] );
	}

	/**
	 * The readme's third example.
	 */
	public function test_last_friday_of_the_month(): void {
		$r = $this->parse( 'the last Friday of the month' );
		$this->assertSame( 'FREQ=MONTHLY;BYDAY=-1FR', $r['rrule'] );
		$this->assertSame( '2026-12-25T00:00', $r['start'] );
	}

	/**
	 * The dashboard's hint and the screenshots' sentence.
	 */
	public function test_the_dashboard_hint(): void {
		$r = $this->parse( 'Yoga every Tue and Thu at 6pm until June' );
		$this->assertSame( 'Yoga', $r['title'] );
		$this->assertSame( 'FREQ=WEEKLY;BYDAY=TU,TH;UNTIL=20270630', $r['rrule'] );
		$this->assertSame( '2026-12-15T18:00', $r['start'] );
	}

	/**
	 * A number of weeks between dates.
	 */
	public function test_every_three_weeks(): void {
		$r = $this->parse( 'every 3 weeks on Monday at 6pm' );
		$this->assertSame( 'FREQ=WEEKLY;INTERVAL=3;BYDAY=MO', $r['rrule'] );
	}
}
