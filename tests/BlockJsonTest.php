<?php
/**
 * The blocks' block.json files.
 *
 * Every block shares the same look settings (accent colour, the text on it,
 * corners) and the same editor style supports. They are written out in each
 * block.json, so these tests catch one that falls behind the PHP that renders
 * them.
 *
 * @package RayEtun\EventsCalendar
 */

declare( strict_types = 1 );

namespace RayEtun\EventsCalendar\Tests;

use PHPUnit\Framework\TestCase;
use RayEtun\EventsCalendar\Frontend;

/**
 * Block metadata.
 */
final class BlockJsonTest extends TestCase {

	/**
	 * The six blocks, each read from its file.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function blocks(): array {
		$out = array();
		foreach ( array( 'calendar', 'mini-calendar', 'upcoming', 'countdown', 'register', 'my-bookings' ) as $slug ) {
			$file = __DIR__ . '/../rayetun-events-calendar/blocks/' . $slug . '/block.json';
			$this->assertTrue( is_readable( $file ), $slug . ' has a block.json' );
			$json = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local test file.
			$this->assertTrue( is_array( $json ), $slug . '/block.json is valid JSON' );
			$out[ $slug ] = $json;
		}
		return $out;
	}

	/**
	 * Names, the text domain and the API version.
	 */
	public function test_each_block_names_itself(): void {
		foreach ( $this->blocks() as $slug => $json ) {
			$this->assertSame( 'rayec/' . $slug, $json['name'] );
			$this->assertSame( 3, $json['apiVersion'] );
			$this->assertSame( 'rayetun-events-calendar', $json['textdomain'] );
			$this->assertNotEmpty( $json['title'] );
			$this->assertNotEmpty( $json['description'] );
		}
	}

	/**
	 * The look attributes match the PHP that reads them.
	 */
	public function test_each_block_has_the_look_attributes(): void {
		foreach ( $this->blocks() as $slug => $json ) {
			foreach ( Frontend::look_attributes() as $name => $schema ) {
				$this->assertSame( $schema, $json['attributes'][ $name ] ?? null, $slug . ' attribute ' . $name );
			}
		}
	}

	/**
	 * The editor's colour, size and spacing supports match as well.
	 */
	public function test_each_block_has_the_look_supports(): void {
		foreach ( $this->blocks() as $slug => $json ) {
			foreach ( Frontend::look_supports() as $name => $support ) {
				$this->assertSame( $support, $json['supports'][ $name ] ?? null, $slug . ' supports ' . $name );
			}
			$this->assertFalse( $json['supports']['html'], $slug . ' has no HTML editing' );
		}
	}

	/**
	 * Only the two blocks that book or switch views in place use the Interactivity API.
	 */
	public function test_interactivity_only_where_it_is_used(): void {
		foreach ( $this->blocks() as $slug => $json ) {
			$this->assertSame( in_array( $slug, array( 'calendar', 'register' ), true ), $json['supports']['interactivity'], $slug );
		}
	}
}
