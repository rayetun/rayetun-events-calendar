<?php
/**
 * Organizer model.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes organizers: the people or groups who run events.
 */
class Organizer {

	/**
	 * Longest "About" text kept, in characters: a short paragraph, not a page.
	 */
	const ABOUT_LENGTH = 600;

	/**
	 * Records already read in this request, keyed by ID. Null means "looked
	 * for and not there", which is worth remembering too.
	 *
	 * @var array<int, array<string, mixed>|null>
	 */
	private static $seen = array();

	/**
	 * Coming events counted in this request, keyed by organizer ID.
	 *
	 * @var array<int, int>
	 */
	private static $count = array();

	/**
	 * Organizer data.
	 *
	 * @param int $id Organizer ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		if ( array_key_exists( $id, self::$seen ) ) {
			return self::$seen[ $id ];
		}

		$post = get_post( $id );
		if ( ! $post || Post_Types::ORGANIZER !== $post->post_type || 'trash' === $post->post_status ) {
			self::$seen[ $id ] = null;
			return null;
		}
		$logo_id = (int) get_post_thumbnail_id( $id );
		$src     = $logo_id ? wp_get_attachment_image_src( $logo_id, 'thumbnail' ) : false;

		self::$seen[ $id ] = array(
			'id'      => $id,
			'name'    => get_the_title( $post ),
			'email'   => (string) get_post_meta( $id, '_rayec_email', true ),
			'phone'   => (string) get_post_meta( $id, '_rayec_phone', true ),
			'website' => (string) get_post_meta( $id, '_rayec_website', true ),
			'about'   => (string) get_post_meta( $id, '_rayec_about', true ),
			'logo_id' => $src ? $logo_id : 0,
			'logo'    => $src ? (string) $src[0] : '',
		);

		return self::$seen[ $id ];
	}

	/**
	 * Forget what has been read, so a change is seen straight away.
	 *
	 * @return void
	 */
	public static function forget(): void {
		self::$seen  = array();
		self::$count = array();
	}

	/**
	 * How many published events an organiser has still to come, counted
	 * once each however many dates they have. An event under way counts.
	 *
	 * @param int $id Organizer ID.
	 * @return int
	 */
	public static function upcoming_count( int $id ): int {
		if ( isset( self::$count[ $id ] ) ) {
			return self::$count[ $id ];
		}
		global $wpdb;
		$table = $wpdb->prefix . Occurrences::TABLE;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; its name is internal.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT( DISTINCT o.event_id ) FROM {$table} o
				INNER JOIN {$wpdb->posts} p ON p.ID = o.event_id AND p.post_status = 'publish' AND p.post_type = %s
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = o.event_id AND m.meta_key = '_rayec_organizer_id' AND m.meta_value = %s
				WHERE o.end_utc >= %s",
				Post_Types::EVENT,
				(string) $id,
				gmdate( 'Y-m-d H:i:s' )
			)
		);
		// phpcs:enable
		self::$count[ $id ] = $count;
		return $count;
	}

	/**
	 * All organizers, alphabetical.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$ids = get_posts(
			array(
				'post_type'      => Post_Types::ORGANIZER,
				'post_status'    => 'publish',
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- a deliberate ceiling.
				'posts_per_page' => 500,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		return array_values( array_filter( array_map( array( __CLASS__, 'get' ), $ids ) ) );
	}

	/**
	 * Create or update an organizer.
	 *
	 * @param array<string, mixed> $data Organizer fields.
	 * @param int                  $id   Existing ID or 0.
	 * @return int|WP_Error
	 */
	public static function save( array $data, int $id = 0 ) {
		$name = sanitize_text_field( (string) ( $data['name'] ?? '' ) );
		if ( '' === $name ) {
			return new WP_Error( 'rayec_no_name', __( 'Give the organizer a name.', 'rayetun-events-calendar' ), array( 'status' => 400 ) );
		}
		if ( $id && ! self::get( $id ) ) {
			return new WP_Error( 'rayec_not_found', __( 'That organizer no longer exists.', 'rayetun-events-calendar' ), array( 'status' => 404 ) );
		}
		$email = (string) ( $data['email'] ?? '' );
		if ( '' !== $email && ! is_email( $email ) ) {
			return new WP_Error( 'rayec_bad_email', __( 'That email address does not look right.', 'rayetun-events-calendar' ), array( 'status' => 400 ) );
		}

		$args = array(
			'post_type'  => Post_Types::ORGANIZER,
			'post_title' => $name,
		);
		if ( $id ) {
			// Saving never changes whether it is published.
			$args['ID'] = $id;
		} else {
			// Whoever may add one (see Rest::can_publish()) adds it published.
			$args['post_status'] = 'publish';
		}
		$result = $id ? wp_update_post( wp_slash( $args ), true ) : wp_insert_post( wp_slash( $args ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$id = (int) $result;

		update_post_meta( $id, '_rayec_email', sanitize_email( $email ) );
		update_post_meta( $id, '_rayec_phone', sanitize_text_field( (string) ( $data['phone'] ?? '' ) ) );
		update_post_meta( $id, '_rayec_website', esc_url_raw( (string) ( $data['website'] ?? '' ) ) );
		if ( array_key_exists( 'about', $data ) ) {
			update_post_meta( $id, '_rayec_about', mb_substr( sanitize_textarea_field( (string) $data['about'] ), 0, self::ABOUT_LENGTH ) );
		}
		if ( array_key_exists( 'logo_id', $data ) ) {
			$logo_id = (int) $data['logo_id'];
			if ( $logo_id && wp_attachment_is_image( $logo_id ) ) {
				set_post_thumbnail( $id, $logo_id );
			} elseif ( ! $logo_id ) {
				delete_post_thumbnail( $id );
			}
		}

		// What was read earlier in this request is now out of date, and an
		// event's cached shape carries these details inside it.
		self::forget();
		Event::forget();

		return $id;
	}
}
