<?php
/**
 * Templates for the events address.
 *
 * Out of the box a theme shows the event archive the way it shows any list of
 * posts: a heading reading "Archives: Events" and a stack of titles. That is
 * not what anyone following a date link expects, and the mini calendar and the
 * upcoming list both fall back to this address when no page holds the calendar
 * block. So the plugin supplies its own archive: a block template a block theme
 * can take over in the Site Editor, and a plain template for classic themes.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The event archive and single event templates.
 */
class Templates {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		// After the post type exists, and after Blocks::register so the calendar block is known.
		add_action( 'init', array( __CLASS__, 'register' ), 12 );
		add_filter( 'archive_template', array( __CLASS__, 'classic_template' ) );
		add_filter( 'get_the_archive_title_prefix', array( __CLASS__, 'archive_title_prefix' ) );
		// Astra prints "By <author> / <date published>" over every single post,
		// and on an event the date published reads like the date of the event.
		add_filter( 'astra_single_post_meta', array( __CLASS__, 'no_post_meta' ) );
	}

	/**
	 * No author and publishing date over an event, where they mean nothing
	 * to a visitor and the date could be taken for the event's own.
	 *
	 * @param string $html The theme's line of post details.
	 * @return string
	 */
	public static function no_post_meta( $html ) {
		return is_singular( Post_Types::EVENT ) ? '' : $html;
	}

	/**
	 * Register the block template, for block themes.
	 *
	 * A template the owner edits in the Site Editor wins over this one, so
	 * anyone who wants the plain list of titles back can have it.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! function_exists( 'register_block_template' ) || ! wp_is_block_theme() ) {
			return;
		}

		register_block_template(
			'rayetun-events-calendar//archive-' . Post_Types::EVENT,
			array(
				'title'       => __( 'Event archive: calendar', 'rayetun-events-calendar' ),
				'description' => __( 'The calendar visitors see at the events address. Edit it here to change the heading, the width or what sits around the calendar.', 'rayetun-events-calendar' ),
				'content'     => self::content(),
			)
		);

		// A theme's single post template prints the author and the post's
		// categories ("Written by … in …"), which an event has neither of, so
		// the line came out empty. Events get a template of their own, which
		// a theme's own single-event template, or one edited in the Site
		// Editor, still replaces.
		register_block_template(
			'rayetun-events-calendar//single-' . Post_Types::EVENT,
			array(
				'title'       => __( 'Single event', 'rayetun-events-calendar' ),
				'description' => __( 'The page for one event: its picture, its name, then the event details. Edit it here to change what sits around the details.', 'rayetun-events-calendar' ),
				'post_types'  => array( Post_Types::EVENT ),
				'content'     => self::single_content(),
			)
		);
	}

	/**
	 * The block markup for one event.
	 *
	 * @return string
	 */
	private static function single_content(): string {
		// The classes let the page line its picture and title up with the
		// description when the booking box sits beside it (frontend.css,
		// "Event page side column").
		return '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
			. '<!-- wp:group {"tagName":"main","className":"rayec-event-page","layout":{"type":"constrained"}} --><main class="wp-block-group rayec-event-page">'
			. '<!-- wp:post-featured-image {"align":"wide","className":"rayec-event-page__image"} /-->'
			. '<!-- wp:post-title {"level":1,"className":"rayec-event-page__title"} /-->'
			. '<!-- wp:post-content {"align":"full","layout":{"type":"constrained"}} /-->'
			. '</main><!-- /wp:group -->'
			. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
	}

	/**
	 * The block markup for the archive.
	 *
	 * @return string
	 */
	private static function content(): string {
		return '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
			. '<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} --><main class="wp-block-group">'
			. '<!-- wp:query-title {"type":"archive","level":1} /-->'
			. '<!-- wp:rayec/calendar {"align":"wide"} /-->'
			. '</main><!-- /wp:group -->'
			. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
	}

	/**
	 * Hand classic themes a template of our own for the event archive.
	 *
	 * @param string $template Template path the theme offered.
	 * @return string
	 */
	public static function classic_template( $template ) {
		if ( ! is_post_type_archive( Post_Types::EVENT ) || wp_is_block_theme() ) {
			return $template;
		}
		// A theme that has gone to the trouble of its own event archive keeps it.
		if ( $template && basename( (string) $template ) !== 'archive.php' && basename( (string) $template ) !== 'index.php' ) {
			return $template;
		}
		return RAYEC_DIR . 'templates/archive-event.php';
	}

	/**
	 * Drop the "Archives:" prefix on our own archives.
	 *
	 * @param string $prefix Prefix.
	 * @return string
	 */
	public static function archive_title_prefix( $prefix ) {
		if ( is_post_type_archive( Post_Types::EVENT ) ) {
			return '';
		}
		return $prefix;
	}
}
