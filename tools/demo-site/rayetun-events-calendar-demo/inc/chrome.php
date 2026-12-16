<?php
/**
 * The site's frame: header with logo, menu and Download button; footer with
 * real links and the honesty note. Saved as the theme's own template parts,
 * so they can be edited in the Site Editor like any other.
 *
 * A part is only written while it is the theme's own or one this plugin made:
 * an owner's edits are never overwritten.
 *
 * @package RayEtunEventsCalendarDemo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Save a template part for the active theme.
 *
 * @param string $slug    Part slug.
 * @param string $content Blocks.
 * @param string $area    Area (template parts only).
 * @param string $type    wp_template_part, or wp_template for a whole template.
 * @return void
 */
function rayecdemo_part( string $slug, string $content, string $area, string $type = 'wp_template_part' ): void {
	if ( ! function_exists( 'get_block_template' ) ) {
		return;
	}
	$theme   = get_stylesheet();
	$current = get_block_template( $theme . '//' . $slug, $type );
	$ours    = $current && ! empty( $current->wp_id ) && get_post_meta( (int) $current->wp_id, '_rayecdemo', true );
	if ( $current && 'theme' !== $current->source && ! $ours ) {
		return;
	}
	$post = array(
		'post_type'    => $type,
		'post_status'  => 'publish',
		'post_name'    => $slug,
		'post_title'   => ucwords( str_replace( '-', ' ', $slug ) ),
		'post_content' => wp_slash( $content ),
	);
	if ( $ours ) {
		$post['ID'] = (int) $current->wp_id;
		wp_update_post( $post );
		return;
	}
	$id = wp_insert_post( $post );
	if ( $id && ! is_wp_error( $id ) ) {
		wp_set_object_terms( $id, $theme, 'wp_theme' );
		if ( 'wp_template_part' === $type ) {
			wp_set_object_terms( $id, $area, 'wp_template_part_area' );
		}
		update_post_meta( $id, '_rayecdemo', 1 );
	}
}

/**
 * The menu, as a navigation post.
 *
 * @param array<string, mixed> $c Context.
 * @return int Navigation post ID.
 */
function rayecdemo_nav( array $c ): int {
	$links = array(
		array( 'What’s on', $c['urls']['whats-on'] ),
		array( 'Features', $c['home'] . '#features' ),
		array( 'Docs', $c['urls']['docs'] ),
		array( 'Moving from TEC', $c['urls']['moving'] ),
		array( 'Articles', $c['urls']['articles'] ),
		// Phones hide the header button, so the menu carries it instead.
		array( 'Get it free', $c['wporg'], 'ec-nav-get' ),
	);
	$content = '';
	foreach ( $links as $link ) {
		$content .= rayecdemo_dyn(
			'navigation-link',
			array(
				'label'          => $link[0],
				'url'            => $link[1],
				'kind'           => 'custom',
				'isTopLevelLink' => true,
				'className'      => $link[2] ?? null,
			)
		);
	}
	$id   = (int) get_option( 'rayecdemo_nav' );
	$post = array(
		'post_type'    => 'wp_navigation',
		'post_status'  => 'publish',
		'post_title'   => 'Demo menu',
		'post_content' => wp_slash( $content ),
	);
	if ( $id && get_post( $id ) ) {
		$post['ID'] = $id;
		wp_update_post( $post );
	} else {
		$id = (int) wp_insert_post( $post );
		update_option( 'rayecdemo_nav', $id, false );
	}
	return $id;
}

/**
 * Header, footer, and the theme's pinned search bar emptied.
 *
 * @param array<string, mixed> $c Context.
 * @return void
 */
function rayecdemo_make_chrome( array $c ): void {
	$nav = rayecdemo_nav( $c );

	$brand = rayecdemo_group(
		rayecdemo_dyn(
			'site-logo',
			array(
				'width'  => 36,
				'isLink' => false,
			)
		)
		. rayecdemo_dyn( 'site-title', array( 'level' => 0 ) ),
		array(
			'class'  => 'ec-brand',
			'layout' => array(
				'type'       => 'flex',
				'flexWrap'   => 'nowrap',
			),
		)
	);
	$menu = rayecdemo_group(
		rayecdemo_dyn(
			'navigation',
			array(
				'ref'         => $nav,
				'overlayMenu' => 'mobile',
				'icon'        => 'menu',
				'layout'      => array(
					'type'           => 'flex',
					'justifyContent' => 'right',
				),
				'ariaLabel'   => 'Main',
			)
		)
		. rayecdemo_buttons( array( array( 'Get it free', $c['wporg'], 'ec-btn-primary' ) ), 'ec-header-cta' ),
		array(
			'class'  => 'ec-menu',
			'layout' => array(
				'type'     => 'flex',
				'flexWrap' => 'nowrap',
			),
		)
	);
	$header = rayecdemo_group(
		rayecdemo_group(
			$brand . $menu,
			array(
				'class'  => 'ec-header__row',
				'layout' => array(
					'type'           => 'flex',
					'flexWrap'       => 'nowrap',
					'justifyContent' => 'space-between',
				),
			)
		),
		array(
			'align'   => 'full',
			'class'   => 'ec-header',
			'content' => '1200px',
		)
	);
	rayecdemo_part( 'header', $header, 'header' );

	$link   = static fn( string $text, string $url ): string => '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
	$column = static fn( string $title, array $links ): array => array(
		rayecdemo_h( $title, 2, 'ec-footer-heading' ) . rayecdemo_list( $links, 'ec-footer-links' ),
		'',
		'ec-footer-col',
	);
	$footer = rayecdemo_group(
		rayecdemo_columns(
			array(
				array(
					rayecdemo_p( '<strong>RayEtun Accessible Events Calendar</strong>', 'ec-footer-name' )
					. rayecdemo_p( 'Events, repeats and free bookings for WordPress, made so everyone can use them.', 'ec-footer-pitch' )
					. rayecdemo_buttons( array( array( 'Get it free', $c['wporg'], 'ec-btn-primary' ) ), 'ec-footer-cta' ),
					'34%',
					'ec-footer-about',
				),
				$column(
					'The plugin',
					array(
						$link( 'Get it on WordPress.org', $c['wporg'] ),
						$link( 'Live Preview', $c['preview'] ),
						$link( 'Support forum', $c['support'] ),
						$link( 'Source on GitHub', $c['github'] ),
					)
				),
				$column(
					'Learn',
					array(
						$link( 'Documentation', $c['urls']['docs'] ),
						$link( 'Moving from The Events Calendar', $c['urls']['moving'] ),
						$link( 'Articles', $c['urls']['articles'] ),
						$link( 'The emails', $c['urls']['emails'] ),
					)
				),
				$column(
					'Try it',
					array(
						$link( 'What’s on', $c['urls']['whats-on'] ),
						$link( 'Book a place', $c['home'] . '#book' ),
						$link( 'Join a waiting list', $c['home'] . '#waitlist' ),
						$link( 'My bookings', $c['urls']['my-bookings'] ),
					)
				),
			),
			'ec-footer-cols'
		)
		// Who made it: the author's own studio site.
		. rayecdemo_group(
			rayecdemo_group(
				rayecdemo_p( 'Made by <a href="https://rayetun.com/">Rayetun</a>', 'ec-footer-maker__name' )
				. rayecdemo_p( 'Custom WordPress plugins and blocks, WooCommerce fixes and features, and speed work, for agencies and growing businesses.', 'ec-footer-maker__pitch' ),
				array(
					'class'  => 'ec-footer-maker__text',
					'layout' => array( 'type' => 'default' ),
				)
			)
			. rayecdemo_buttons(
				array(
					array( 'Visit rayetun.com', 'https://rayetun.com/', 'ec-btn-ghost' ),
					array( 'All plugins', 'https://rayetun.com/plugins/', 'ec-btn-ghost' ),
				),
				'ec-footer-maker__links'
			),
			array(
				'class'  => 'ec-footer-maker',
				'layout' => array(
					'type'              => 'flex',
					'flexWrap'          => 'wrap',
					'justifyContent'    => 'space-between',
					'verticalAlignment' => 'center',
				),
			)
		)
		. rayecdemo_p( 'Riverside Arts Centre, its events, people and bookings are fictional samples. Bookings made here are deleted every night, and no email is sent. Photos: WordPress Photo Directory (CC0).', 'ec-footer-note' ),
		array(
			'align'   => 'full',
			'class'   => 'ec-footer',
			'content' => '1200px',
		)
	);
	rayecdemo_part( 'footer', $footer, 'footer' );

	// Ipsum pins an icon-only search to the bottom of every page; this site has
	// nothing to search that the menu doesn't reach.
	rayecdemo_part( 'search-bar', rayecdemo_group( '', array( 'class' => 'ec-no-search' ) ), 'uncategorized' );

	rayecdemo_part( 'single', rayecdemo_single_template( $c ), '', 'wp_template' );
}

/**
 * The article template: a header band with the category, title and reading
 * time, the picture across it, a measure made for reading, then a way to try
 * what the article describes and three more guides.
 *
 * @param array<string, mixed> $c Context.
 * @return string
 */
function rayecdemo_single_template( array $c ): string {
	$head = rayecdemo_group(
		rayecdemo_dyn( 'post-terms', array( 'term' => 'category', 'className' => 'ec-post__kicker' ) )
		. rayecdemo_dyn( 'post-title', array( 'level' => 1, 'className' => 'ec-article__title' ) )
		. rayecdemo_group(
			rayecdemo_dyn( 'post-date', array( 'className' => 'ec-article__date' ) )
			. rayecdemo_dyn( 'post-time-to-read', array( 'className' => 'ec-article__time' ) ),
			array(
				'class'  => 'ec-article__meta',
				'layout' => array(
					'type'     => 'flex',
					'flexWrap' => 'wrap',
				),
			)
		),
		array(
			'align'   => 'full',
			'class'   => 'ec-article__head',
			'content' => '820px',
		)
	);
	$image = rayecdemo_dyn(
		'post-featured-image',
		array(
			'align'       => 'wide',
			'aspectRatio' => '16/9',
			'className'   => 'ec-article__image',
		)
	);
	$body  = rayecdemo_dyn(
		'post-content',
		array(
			'className' => 'ec-article__body',
			'layout'    => array(
				'type'        => 'constrained',
				'contentSize' => '860px',
			),
		)
	);
	$try   = rayecdemo_group(
		rayecdemo_h( 'See it working', 2, 'ec-article__try-title' )
		. rayecdemo_p( 'Everything in these guides runs on this site, with the plugin’s own calendar and booking forms. Book a place, join a waiting list, or open an event page.' )
		. rayecdemo_buttons(
			array(
				array( 'See what’s on', $c['urls']['whats-on'], 'ec-btn-dark' ),
				array( 'Get it free', $c['wporg'], 'is-style-outline' ),
			),
			'ec-actions'
		),
		array(
			'class'   => 'ec-article__try',
			'content' => '860px',
		)
	);
	$more  = rayecdemo_band(
		rayecdemo_h( 'More guides', 2, 'ec-title ec-title--small' )
		. rayecdemo_guides_loop(
			array(
				'perPage'                => 3,
				'rayecdemoExcludeCurrent' => true,
			),
			3,
			'ec-posts ec-posts--grid'
		),
		'is-tint ec-more'
	);
	$main  = rayecdemo_group(
		$head . $image . $body . $try . $more,
		array(
			'tag'    => 'main',
			'class'  => 'ec-article',
			'layout' => array( 'type' => 'constrained' ),
		)
	);
	return '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->' . $main . '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
}

