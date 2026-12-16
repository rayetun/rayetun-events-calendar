<?php
/**
 * Small helpers that write core block markup the way each block's save()
 * does, so the editor opens every page without "unexpected content".
 *
 * Text passed in is trusted markup written in this plugin (it may hold
 * <strong>, <a> and <code>); nothing here takes visitor input.
 *
 * @package RayEtunEventsCalendarDemo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block comment attributes, or an empty string.
 *
 * @param array<string, mixed> $attrs Attributes.
 * @return string
 */
function rayecdemo_attrs( array $attrs ): string {
	$attrs = array_filter( $attrs, static fn( $v ) => null !== $v && '' !== $v && array() !== $v );
	return $attrs ? ' ' . serialize_block_attributes( $attrs ) : '';
}

/**
 * A class attribute, or an empty string.
 *
 * @param string ...$names Class names, empty ones skipped.
 * @return string
 */
function rayecdemo_class( string ...$names ): string {
	$names = trim( implode( ' ', array_filter( $names ) ) );
	return '' === $names ? '' : ' class="' . esc_attr( $names ) . '"';
}

/**
 * A dynamic block with no inner markup.
 *
 * @param string               $name  Block name, such as "rayec/calendar".
 * @param array<string, mixed> $attrs Attributes.
 * @return string
 */
function rayecdemo_dyn( string $name, array $attrs = array() ): string {
	return '<!-- wp:' . $name . rayecdemo_attrs( $attrs ) . ' /-->';
}

/**
 * A group.
 *
 * @param string               $inner Inner blocks.
 * @param array<string, mixed> $args  class, align, anchor, tag, layout (array), content (contentSize).
 * @return string
 */
function rayecdemo_group( string $inner, array $args = array() ): string {
	$tag    = $args['tag'] ?? 'div';
	$layout = $args['layout'] ?? array( 'type' => 'constrained' );
	if ( ! empty( $args['content'] ) ) {
		$layout['contentSize'] = $args['content'];
	}
	$attrs = array(
		'tagName'   => 'div' === $tag ? null : $tag,
		'anchor'    => $args['anchor'] ?? null,
		'align'     => $args['align'] ?? null,
		'className' => $args['class'] ?? null,
		'layout'    => $layout,
	);
	$id = ! empty( $args['anchor'] ) ? ' id="' . esc_attr( $args['anchor'] ) . '"' : '';
	return '<!-- wp:group' . rayecdemo_attrs( $attrs ) . ' --><' . $tag . rayecdemo_class( 'wp-block-group', ! empty( $args['align'] ) ? 'align' . $args['align'] : '', $args['class'] ?? '' ) . $id . '>' . $inner . '</' . $tag . '><!-- /wp:group -->';
}

/**
 * A heading.
 *
 * @param string $text   Text (markup allowed).
 * @param int    $level  1 to 6.
 * @param string $class  Extra class.
 * @param string $anchor ID.
 * @return string
 */
function rayecdemo_h( string $text, int $level = 2, string $class = '', string $anchor = '' ): string {
	$attrs = array(
		'level'     => 2 === $level ? null : $level,
		'anchor'    => $anchor,
		'className' => $class,
	);
	$id = '' !== $anchor ? ' id="' . esc_attr( $anchor ) . '"' : '';
	return '<!-- wp:heading' . rayecdemo_attrs( $attrs ) . ' --><h' . $level . rayecdemo_class( 'wp-block-heading', $class ) . $id . '>' . $text . '</h' . $level . '><!-- /wp:heading -->';
}

/**
 * A paragraph.
 *
 * @param string $text  Text (markup allowed).
 * @param string $class Extra class.
 * @return string
 */
function rayecdemo_p( string $text, string $class = '' ): string {
	return '<!-- wp:paragraph' . rayecdemo_attrs( array( 'className' => $class ) ) . ' --><p' . rayecdemo_class( $class ) . '>' . $text . '</p><!-- /wp:paragraph -->';
}

/**
 * A list.
 *
 * @param string[] $items   Items (markup allowed).
 * @param string   $class   Extra class.
 * @param bool     $ordered Numbered.
 * @return string
 */
function rayecdemo_list( array $items, string $class = '', bool $ordered = false ): string {
	$tag   = $ordered ? 'ol' : 'ul';
	$inner = '';
	foreach ( $items as $item ) {
		$inner .= '<!-- wp:list-item --><li>' . $item . '</li><!-- /wp:list-item -->';
	}
	$attrs = array(
		'ordered'   => $ordered ? true : null,
		'className' => $class,
	);
	return '<!-- wp:list' . rayecdemo_attrs( $attrs ) . ' --><' . $tag . rayecdemo_class( 'wp-block-list', $class ) . '>' . $inner . '</' . $tag . '><!-- /wp:list -->';
}

/**
 * A row of buttons.
 *
 * @param array<int, array{0: string, 1: string, 2?: string}> $buttons [text, url, class].
 * @param string                                             $class   Extra class on the row.
 * @return string
 */
function rayecdemo_buttons( array $buttons, string $class = '' ): string {
	$inner = '';
	foreach ( $buttons as $b ) {
		$bc     = $b[2] ?? '';
		$inner .= '<!-- wp:button' . rayecdemo_attrs( array( 'className' => $bc ) ) . ' --><div' . rayecdemo_class( 'wp-block-button', $bc ) . '><a class="wp-block-button__link wp-element-button" href="' . esc_url( $b[1] ) . '">' . $b[0] . '</a></div><!-- /wp:button -->';
	}
	return '<!-- wp:buttons' . rayecdemo_attrs( array( 'className' => $class ) ) . ' --><div' . rayecdemo_class( 'wp-block-buttons', $class ) . '>' . $inner . '</div><!-- /wp:buttons -->';
}

/**
 * Columns.
 *
 * @param array<int, array{0: string, 1?: string, 2?: string}> $cols  [inner, width such as "40%", class].
 * @param string                                              $class Extra class.
 * @return string
 */
function rayecdemo_columns( array $cols, string $class = '' ): string {
	$inner = '';
	foreach ( $cols as $c ) {
		$width  = $c[1] ?? '';
		$cc     = $c[2] ?? '';
		$attrs  = array(
			'width'     => $width,
			'className' => $cc,
		);
		$style  = '' !== $width ? ' style="flex-basis:' . esc_attr( $width ) . '"' : '';
		$inner .= '<!-- wp:column' . rayecdemo_attrs( $attrs ) . ' --><div' . rayecdemo_class( 'wp-block-column', $cc ) . $style . '>' . $c[0] . '</div><!-- /wp:column -->';
	}
	return '<!-- wp:columns' . rayecdemo_attrs( array( 'className' => $class ) ) . ' --><div' . rayecdemo_class( 'wp-block-columns', $class ) . '>' . $inner . '</div><!-- /wp:columns -->';
}

/**
 * An image from the media library.
 *
 * @param int    $id      Attachment ID.
 * @param string $caption Caption (markup allowed), or empty.
 * @param string $class   Extra class.
 * @param string $size    Size slug.
 * @return string
 */
function rayecdemo_image( int $id, string $caption = '', string $class = '', string $size = 'large' ): string {
	if ( ! $id ) {
		return '';
	}
	$src = wp_get_attachment_image_url( $id, $size );
	if ( ! $src ) {
		return '';
	}
	$alt   = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
	$attrs = array(
		'id'              => $id,
		'sizeSlug'        => $size,
		'linkDestination' => 'none',
		'className'       => $class,
	);
	$cap = '' !== $caption ? '<figcaption class="wp-element-caption">' . $caption . '</figcaption>' : '';
	return '<!-- wp:image' . rayecdemo_attrs( $attrs ) . ' --><figure' . rayecdemo_class( 'wp-block-image', 'size-' . $size, $class ) . '><img src="' . esc_url( set_url_scheme( $src, 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ) ? 'https' : 'http' ) ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . (int) $id . '"/>' . $cap . '</figure><!-- /wp:image -->';
}

/**
 * A question and answer that opens.
 *
 * @param string $summary Question.
 * @param string $inner   Answer blocks.
 * @return string
 */
function rayecdemo_details( string $summary, string $inner ): string {
	return '<!-- wp:details --><details class="wp-block-details"><summary>' . $summary . '</summary>' . $inner . '</details><!-- /wp:details -->';
}

/**
 * A table.
 *
 * @param string[]   $head  Header cells.
 * @param string[][] $rows  Body rows.
 * @param string     $class Extra class.
 * @param string     $caption Caption.
 * @return string
 */
function rayecdemo_table( array $head, array $rows, string $class = '', string $caption = '' ): string {
	$h = '<thead><tr>' . implode( '', array_map( static fn( $c ) => '<th>' . $c . '</th>', $head ) ) . '</tr></thead>';
	$b = '<tbody>';
	foreach ( $rows as $row ) {
		$b .= '<tr>' . implode( '', array_map( static fn( $c ) => '<td>' . $c . '</td>', $row ) ) . '</tr>';
	}
	$b  .= '</tbody>';
	$cap = '' !== $caption ? '<figcaption class="wp-element-caption">' . $caption . '</figcaption>' : '';
	return '<!-- wp:table' . rayecdemo_attrs( array( 'className' => $class ) ) . ' --><figure' . rayecdemo_class( 'wp-block-table', $class ) . '><table class="has-fixed-layout">' . $h . $b . '</table>' . $cap . '</figure><!-- /wp:table -->';
}

/**
 * Raw HTML, for the few pieces no core block can hold.
 *
 * @param string $html Markup.
 * @return string
 */
function rayecdemo_html( string $html ): string {
	return '<!-- wp:html -->' . $html . '<!-- /wp:html -->';
}

/**
 * A shortcode block.
 *
 * @param string $code Shortcode.
 * @return string
 */
function rayecdemo_shortcode( string $code ): string {
	return '<!-- wp:shortcode -->' . $code . '<!-- /wp:shortcode -->';
}

/**
 * One band of a page: a full-width section with its content in a column.
 *
 * @param string $inner  Inner blocks.
 * @param string $mod    Modifier classes, such as "is-tint" or "is-dark".
 * @param string $anchor ID.
 * @param string $width  Content width.
 * @return string
 */
function rayecdemo_band( string $inner, string $mod = '', string $anchor = '', string $width = '1200px' ): string {
	return rayecdemo_group(
		$inner,
		array(
			'align'   => 'full',
			'class'   => trim( 'ec-band ' . $mod ),
			'anchor'  => $anchor,
			'tag'     => 'section',
			'content' => $width,
		)
	);
}

/**
 * A section heading with its one-line introduction.
 *
 * @param string $title Heading.
 * @param string $intro Introduction, or empty.
 * @param string $class Extra class on the wrapper.
 * @return string
 */
function rayecdemo_head( string $title, string $intro = '', string $class = '' ): string {
	$inner = rayecdemo_h( $title, 2, 'ec-title' ) . ( '' !== $intro ? rayecdemo_p( $intro, 'ec-intro' ) : '' );
	return rayecdemo_group( $inner, array( 'class' => trim( 'ec-head ' . $class ), 'layout' => array( 'type' => 'default' ) ) );
}

/**
 * A line icon, drawn in the text colour. Decorative: always beside words
 * that say the same thing.
 *
 * @param string $name Icon name.
 * @return string
 */
function rayecdemo_icon( string $name ): string {
	$paths = array(
		'calendar'  => '<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
		'repeat'    => '<path d="M17 2.5l3.5 3.5L17 9.5"/><path d="M3.5 11V9.5A3.5 3.5 0 0 1 7 6h13.5"/><path d="M7 21.5L3.5 18 7 14.5"/><path d="M20.5 13v1.5A3.5 3.5 0 0 1 17 18H3.5"/>',
		'ticket'    => '<path d="M3.5 7.5A1.5 1.5 0 0 1 5 6h14a1.5 1.5 0 0 1 1.5 1.5v2a2.5 2.5 0 0 0 0 5v2A1.5 1.5 0 0 1 19 18H5a1.5 1.5 0 0 1-1.5-1.5v-2a2.5 2.5 0 0 0 0-5z"/><path d="M14.5 6v12" stroke-dasharray="2 2.2"/>',
		'mail'      => '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="M3.5 7.5l8.5 6 8.5-6"/>',
		'check'     => '<rect x="5" y="4" width="14" height="17" rx="2.5"/><path d="M9 3h6v3H9z"/><path d="M9 13l2.2 2.2L15.5 11"/>',
		'access'    => '<circle cx="12" cy="4.5" r="1.75"/><path d="M5 8.5c2.3.7 4.6 1 7 1s4.7-.3 7-1"/><path d="M12 9.5v4.5M9 21l3-7 3 7"/>',
		'pin'       => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
		'swap'      => '<path d="M12 3.5v11M8 10.5l4 4 4-4"/><path d="M4 16.5v1.5a2.5 2.5 0 0 0 2.5 2.5h11A2.5 2.5 0 0 0 20 18v-1.5"/>',
		'search'    => '<circle cx="11" cy="11" r="6.5"/><path d="M20.5 20.5l-4.9-4.9"/>',
		'layout'    => '<rect x="3.5" y="4" width="17" height="16" rx="2.5"/><path d="M3.5 9h17M9.5 9v11"/>',
		'code'      => '<path d="M8 7.5L3.5 12 8 16.5M16 7.5l4.5 4.5-4.5 4.5M13.5 5l-3 14"/>',
		'shield'    => '<path d="M12 3l7 3v5.5c0 4.4-2.9 8.2-7 9.5-4.1-1.3-7-5.1-7-9.5V6z"/><path d="M9.2 12.2l2 2 3.6-3.6"/>',
		'blocks'    => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><path d="M17 13.5v7M13.5 17h7"/>',
		'layers'    => '<path d="M12 3.5l8.5 4.5-8.5 4.5L3.5 8z"/><path d="M3.5 12l8.5 4.5 8.5-4.5"/><path d="M3.5 16l8.5 4.5 8.5-4.5"/>',
		'brackets'  => '<path d="M8.5 4H6a1.5 1.5 0 0 0-1.5 1.5v13A1.5 1.5 0 0 0 6 20h2.5M15.5 4H18a1.5 1.5 0 0 1 1.5 1.5v13A1.5 1.5 0 0 1 18 20h-2.5"/>',
		'arrow'     => '<path d="M5 12h14M13 6l6 6-6 6"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return '<svg class="ec-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * A card: an optional picture, a heading that links (the whole card is the
 * target, through the heading's link) and a line of text.
 *
 * @param array<string, mixed> $args image (ID), title, text, url, icon, class.
 * @return string
 */
function rayecdemo_card( array $args ): string {
	$title = esc_html( (string) $args['title'] );
	if ( ! empty( $args['url'] ) ) {
		$title = '<a href="' . esc_url( (string) $args['url'] ) . '">' . $title . '</a>';
	}
	$inner  = ! empty( $args['image'] ) ? rayecdemo_image( (int) $args['image'], '', 'ec-card__media', 'medium_large' ) : '';
	$inner .= ! empty( $args['icon'] ) ? rayecdemo_html( '<span class="ec-card__icon">' . rayecdemo_icon( (string) $args['icon'] ) . '</span>' ) : '';
	$inner .= rayecdemo_h( $title, (int) ( $args['level'] ?? 3 ), 'ec-card__title' );
	$inner .= ! empty( $args['text'] ) ? rayecdemo_p( (string) $args['text'], 'ec-card__text' ) : '';
	return rayecdemo_group(
		$inner,
		array(
			'class'  => trim( 'ec-card ' . ( ! empty( $args['url'] ) ? 'has-link ' : '' ) . ( $args['class'] ?? '' ) ),
			'layout' => array( 'type' => 'default' ),
		)
	);
}

/**
 * A grid of blocks, sized by the stylesheet (ec-grid--2, --3, --4).
 *
 * @param string $inner Blocks.
 * @param string $class Extra classes.
 * @return string
 */
function rayecdemo_grid( string $inner, string $class = '' ): string {
	return rayecdemo_group(
		$inner,
		array(
			'class'  => trim( 'ec-grid ' . $class ),
			'layout' => array( 'type' => 'default' ),
		)
	);
}
