<?php
/**
 * The designed email.
 *
 * The template reads the plain text the way a person would, so these tests
 * check that it reads it right: a detail is a detail, a link is a button,
 * an access request is boxed, and a sentence that only happens to contain
 * a colon stays a sentence.
 *
 * @package RayEtun\EventsCalendar
 */

declare( strict_types = 1 );

namespace RayEtun\EventsCalendar\Tests;

use PHPUnit\Framework\TestCase;
use RayEtun\EventsCalendar\Email;

/**
 * Email template.
 */
final class EmailTest extends TestCase {

	/**
	 * A confirmation, written the way the plugin writes one.
	 *
	 * @return string
	 */
	private function confirmation(): string {
		return Email::html(
			'You are registered: Life drawing, 15 December',
			implode(
				"\n",
				array(
					'Hello Sam,',
					'',
					'You have a place at Life drawing.',
					'',
					'When: Tuesday 15 December, 7pm',
					'Where: Riverside Hall',
					'',
					'You told us about your access requirements:',
					'Step-free access, please.',
					'The organiser has this.',
					'',
					'Event page: https://example.com/events/life-drawing/',
					'Cancel your place: https://example.com/events/life-drawing/?rayec_cancel=1&rayec_key=abc',
					'',
					'Riverside Hall',
				)
			)
		);
	}

	/**
	 * The heading is the subject without the event's details after the colon.
	 */
	public function test_heading_and_language(): void {
		$html = $this->confirmation();
		$this->assertTrue( str_contains( $html, '>You are registered</h1>' ) );
		$this->assertTrue( str_contains( $html, '<html lang="en-GB" dir="ltr">' ) );
		$this->assertTrue( str_contains( $html, 'role="presentation"' ) );
	}

	/**
	 * "Label: value" lines become rows, with the label and the value apart.
	 */
	public function test_details_are_rows(): void {
		$html = $this->confirmation();
		$this->assertTrue( (bool) preg_match( '#>When</td><td[^>]*>Tuesday 15 December, 7pm</td>#', $html ) );
		$this->assertTrue( (bool) preg_match( '#>Where</td><td[^>]*>Riverside Hall</td>#', $html ) );
	}

	/**
	 * The first link is the main button; the next is quieter. Addresses are escaped.
	 */
	public function test_links_are_buttons(): void {
		$html = $this->confirmation();
		$this->assertTrue( (bool) preg_match( '#<a href="https://example.com/events/life-drawing/" style="[^"]*background:\#0f766e[^"]*">Event page</a>#', $html ) );
		$this->assertTrue( str_contains( $html, 'class="rayec-mail-quiet" href="https://example.com/events/life-drawing/?rayec_cancel=1&amp;rayec_key=abc"' ) );
		$this->assertTrue( str_contains( $html, '>Cancel your place</a>' ) );
	}

	/**
	 * A line ending in a colon introduces the next, which is boxed; the line after is ordinary.
	 */
	public function test_access_requirements_are_boxed(): void {
		$html = $this->confirmation();
		$this->assertTrue( (bool) preg_match( '#You told us about your access requirements:</p><div class="rayec-mail-box"[^>]*><p[^>]*>Step-free access, please\.</p></div><p[^>]*>The organiser has this\.</p>#', $html ) );
	}

	/**
	 * A sentence with a colon in it is not mistaken for a detail.
	 */
	public function test_a_sentence_with_a_colon_stays_a_sentence(): void {
		$html = Email::html( 'Waiting list: Yoga', "Hello Sam,\n\nYou are on the list.\n\nIf a place comes free, it is yours: we will book it for you.\n\nRiverside Hall" );
		$this->assertTrue( str_contains( $html, '>If a place comes free, it is yours: we will book it for you.</p>' ) );
		$this->assertFalse( str_contains( $html, '>If a place comes free, it is yours</td>' ) );
	}

	/**
	 * The site's name closes the email as a footer, not as a paragraph.
	 */
	public function test_signature_becomes_the_footer(): void {
		$html = $this->confirmation();
		$this->assertTrue( str_contains( $html, 'Riverside Hall<br><a href="https://example.com/"' ) );
	}

	/**
	 * Nothing a visitor typed can become markup.
	 */
	public function test_text_is_escaped(): void {
		$html = Email::html( 'New registration: Yoga', "<b>Sam</b> has registered.\n\nAccess requirements:\n<script>alert(1)</script>" );
		$this->assertFalse( str_contains( $html, '<script>' ) );
		$this->assertTrue( str_contains( $html, '&lt;b&gt;Sam&lt;/b&gt; has registered.' ) );
	}
}
