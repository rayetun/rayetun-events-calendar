<?php
/**
 * The site's look, and the two pieces no block can do: the "type a schedule"
 * box and the email preview.
 *
 * Every file is served from this site: no CDN, no third-party fonts.
 *
 * @package RayEtunEventsCalendarDemo
 */

use RayEtun\EventsCalendar\Email;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_enqueue_scripts',
	static function () {
		$ver = RAYECDEMO_VERSION . '-' . (string) filemtime( RAYECDEMO_DIR . 'assets/site.css' );
		wp_enqueue_style( 'rayecdemo-site', RAYECDEMO_URL . 'assets/site.css', array(), $ver );
		wp_add_inline_style( 'rayecdemo-site', rayecdemo_font_faces() );

		wp_register_script(
			'rayecdemo',
			RAYECDEMO_URL . 'assets/demo.js',
			array(),
			RAYECDEMO_VERSION . '-' . (string) filemtime( RAYECDEMO_DIR . 'assets/demo.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		// Here, not in the shortcode: a block theme renders shortcodes before
		// scripts are registered, and localizing an unknown handle does nothing.
		wp_localize_script(
			'rayecdemo',
			'rayecdemo',
			array( 'schedule' => esc_url_raw( rest_url( 'rayecdemo/v1/schedule' ) ) )
		);
		// Every page: the header's scrolled state and Back to top.
		wp_enqueue_script( 'rayecdemo' );
	},
	20
);

/**
 * @font-face rules for the two typefaces, from this site only.
 *
 * @return string CSS.
 */
function rayecdemo_font_faces(): string {
	$css  = '@font-face{font-family:"Jost";src:url("' . esc_url( RAYECDEMO_URL . 'assets/fonts/Jost-VariableFont_wght.woff2' ) . '") format("woff2");font-weight:300 800;font-style:normal;font-display:swap}';
	if ( function_exists( 'wp_get_font_dir' ) ) {
		$dir = wp_get_font_dir();
		foreach ( array( 'normal', 'italic' ) as $style ) {
			$file = 'atkinson-hyperlegible-next-' . $style . '-latin.woff2';
			if ( file_exists( trailingslashit( $dir['path'] ) . $file ) ) {
				$css .= '@font-face{font-family:"Atkinson Hyperlegible Next";src:url("' . esc_url( trailingslashit( $dir['url'] ) . $file ) . '") format("woff2");font-weight:200 800;font-style:' . $style . ';font-display:swap}';
			}
		}
	}
	return $css;
}

add_filter(
	'body_class',
	static function ( $classes ) {
		$classes[] = 'rayecdemo';
		return $classes;
	}
);

/*
 * ---------------------------------------------------------------------------
 * [rayecdemo_schedule]: type a schedule, see the dates.
 * ---------------------------------------------------------------------------
 */
add_shortcode(
	'rayecdemo_schedule',
	static function () {
		wp_enqueue_script( 'rayecdemo' );
		$examples = array( 'every Tuesday and Thursday at 6pm', 'the last Friday of the month at 7:30pm', 'weekdays at 9am for 3 weeks', 'every other Saturday at 10am, skip public holidays' );
		$chips    = '';
		foreach ( $examples as $example ) {
			$chips .= '<li><button type="button" class="ec-sched__try" data-text="' . esc_attr( $example ) . '">' . esc_html( $example ) . '</button></li>';
		}
		return '<div class="ec-sched" data-ec-sched>'
			. '<form class="ec-sched__form" action="#repeats" method="get">'
			. '<label class="ec-sched__label" for="ec-sched-text">When does your event happen?</label>'
			. '<div class="ec-sched__row"><input id="ec-sched-text" class="ec-sched__input" type="text" name="ec_schedule" maxlength="120" autocomplete="off" spellcheck="false" value="the first Monday of the month at 7pm">'
			. '<button class="ec-sched__go wp-element-button" type="submit">Show the dates</button></div>'
			. '</form>'
			. '<p class="ec-sched__hint" id="ec-sched-hint">Or try one of these:</p>'
			. '<ul class="ec-sched__examples" aria-describedby="ec-sched-hint">' . $chips . '</ul>'
			. '<div class="ec-sched__result" aria-live="polite" data-ec-sched-result>'
			. '<p class="ec-sched__empty">Press <strong>Show the dates</strong> to see the plugin read your sentence.</p>'
			. '</div>'
			. '<noscript><p class="ec-sched__empty">This box needs JavaScript. In the plugin itself, the schedule field also works with the menus beneath it.</p></noscript>'
			. '</div>';
	}
);

/*
 * ---------------------------------------------------------------------------
 * [rayecdemo_email kind="confirmation" toggle="1"]: one designed email.
 * ---------------------------------------------------------------------------
 */
add_shortcode(
	'rayecdemo_email',
	static function ( $atts ) {
		$atts = shortcode_atts(
			array(
				'kind'   => 'confirmation',
				'toggle' => '',
			),
			$atts,
			'rayecdemo_email'
		);
		if ( ! class_exists( Email::class ) || ! method_exists( Email::class, 'sample' ) ) {
			return '';
		}
		$kind   = sanitize_key( $atts['kind'] );
		$sample = Email::sample( $kind );
		if ( empty( $sample['subject'] ) ) {
			return '';
		}
		$html = Email::html( (string) $sample['subject'], (string) $sample['text'] );
		// Show the light version whatever the visitor's device prefers; the
		// toggle switches this one query on and off (see demo.js).
		$html = str_replace( '@media (prefers-color-scheme: dark){', '@media not all{', $html );
		static $n = 0;
		++$n;
		$id = 'ec-mail-' . $n;
		wp_enqueue_script( 'rayecdemo' );

		$out  = '<figure class="ec-mail" data-ec-mail>';
		$out .= '<div class="ec-mail__bar"><p class="ec-mail__subject"><span class="screen-reader-text">Subject: </span>' . esc_html( (string) $sample['subject'] ) . '</p>';
		if ( $atts['toggle'] ) {
			$out .= '<div class="ec-mail__modes" role="group" aria-label="Inbox colours">'
				. '<button type="button" class="ec-mail__mode" aria-pressed="true" data-mode="light" aria-controls="' . esc_attr( $id ) . '">Light</button>'
				. '<button type="button" class="ec-mail__mode" aria-pressed="false" data-mode="dark" aria-controls="' . esc_attr( $id ) . '">Dark</button>'
				. '</div>';
		}
		$out .= '</div>';
		$out .= '<iframe id="' . esc_attr( $id ) . '" class="ec-mail__frame" title="' . esc_attr( 'Email preview: ' . (string) $sample['subject'] ) . '" loading="lazy" sandbox="allow-same-origin" srcdoc="' . esc_attr( $html ) . '"></iframe>';
		$out .= '<figcaption class="ec-mail__caption">Drawn by the plugin from its own template. The event and person are samples.</figcaption>';
		$out .= '</figure>';
		return $out;
	}
);

// "More guides" leaves out the article being read.
add_filter(
	'query_loop_block_query_vars',
	static function ( $query, $block ) {
		if ( ! empty( $block->context['query']['rayecdemoExcludeCurrent'] ) && is_singular( 'post' ) ) {
			$query['post__not_in'] = array( (int) get_queried_object_id() );
		}
		return $query;
	},
	10,
	2
);
