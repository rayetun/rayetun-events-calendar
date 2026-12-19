<?php
/**
 * The designed email.
 *
 * Every email the plugin sends is written as plain text, one line after
 * another, and add-ons add their own lines the same way. This class turns
 * those lines into one designed HTML email and sends both together, so a
 * mail app or screen reader that prefers text still gets the text, and
 * nobody has to build their own template.
 *
 * It reads the text the way a person would: the first paragraph is the
 * greeting; a "Label: value" line is a detail; a "Label: web address" line is
 * a button, the first one bold and the rest quieter; a line that ends
 * with a colon introduces the line after it, which goes in a box (that is
 * how access requirements are written); the last paragraph signs off.
 * Translations keep working because nothing depends on the words.
 *
 * Accessible by construction: real text, never pictures of it; the site's
 * language and direction; one column; 16px text; tables only for layout and
 * marked as such; a colour scheme for dark mode; the accent colour used on a
 * button only when its text passes 4.5:1. No tracking pixels, no remote
 * images, no shortened links.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML and plain text together.
 */
class Email {

	/**
	 * The calendar's own teal, used when the site's accent is too pale for white text.
	 */
	const ACCENT = '#0f766e';

	/**
	 * Whether emails go out designed, or as plain text only.
	 *
	 * @return bool
	 */
	public static function designed(): bool {
		return 'plain' !== Plugin::setting( 'email_style' );
	}

	/**
	 * The accent for buttons and the top rule, and the text on it, both
	 * checked against each other and against the white card.
	 *
	 * @return array{0: string, 1: string} Accent, text on it.
	 */
	public static function colours(): array {
		$accent = sanitize_hex_color( (string) Plugin::setting( 'accent' ) );
		if ( ! $accent ) {
			return array( self::ACCENT, '#ffffff' );
		}
		$text = sanitize_hex_color( (string) Plugin::setting( 'accent_text' ) );
		foreach ( array_filter( array( $text, '#ffffff', '#111111' ) ) as $on ) {
			// The button must read on its own, and stand out from the white card.
			if ( Frontend::contrast( $accent, $on ) >= 4.5 && Frontend::contrast( $accent, '#ffffff' ) >= 3 ) {
				return array( $accent, $on );
			}
		}
		return array( self::ACCENT, '#ffffff' );
	}

	/**
	 * Group lines into paragraphs at the blank lines.
	 *
	 * @param string $text Plain text.
	 * @return array<int, string[]>
	 */
	private static function paragraphs( string $text ): array {
		$out  = array();
		$part = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
			if ( '' === trim( $line ) ) {
				if ( $part ) {
					$out[] = $part;
					$part  = array();
				}
				continue;
			}
			$part[] = rtrim( $line );
		}
		if ( $part ) {
			$out[] = $part;
		}
		return $out;
	}

	/**
	 * Split "Label: value" into its two halves, or null.
	 *
	 * @param string $line Line.
	 * @return array{0: string, 1: string}|null
	 */
	private static function pair( string $line ): ?array {
		// A label, a colon (or a full-width one), then the value.
		if ( ! preg_match( '/^([^:：]{1,80}?)\s?[:：]\s+(\S.*)$/u', $line, $m ) || preg_match( '#^https?$#i', $m[1] ) ) {
			return null;
		}
		$label = trim( $m[1] );
		$value = trim( $m[2] );
		// A link may follow a longer phrase ("Cancel the whole course").
		// A detail's label is a few words, not half a sentence ("it is yours: we will book it").
		if ( ! self::is_url( $value ) && ( preg_match( '/[,.;!?،、]/u', $label ) || count( preg_split( '/\s+/u', $label ) ) > 4 ) ) {
			return null;
		}
		return array( $label, $value );
	}

	/**
	 * Whether a line introduces the one after it ("Access requirements:").
	 *
	 * @param string $line Line.
	 * @return bool
	 */
	private static function introduces( string $line ): bool {
		return (bool) preg_match( '/[:：]$/u', $line ) && null === self::pair( $line );
	}

	/**
	 * Whether a value is one web address and nothing else.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	private static function is_url( string $value ): bool {
		return (bool) preg_match( '#^https?://\S+$#i', $value );
	}

	/**
	 * Text with any web addresses in it made into links.
	 *
	 * @param string $text   Plain text.
	 * @param string $accent Link colour.
	 * @return string HTML.
	 */
	private static function linked( string $text, string $accent ): string {
		$parts = preg_split( '#(https?://[^\s<>"]+)#i', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		$html  = '';
		foreach ( (array) $parts as $i => $part ) {
			$html .= 1 === $i % 2
				? '<a class="rayec-mail-link" href="' . esc_url( $part ) . '" style="color:' . esc_attr( $accent ) . ';text-decoration:underline;">' . esc_html( $part ) . '</a>'
				: esc_html( $part );
		}
		return $html;
	}

	/**
	 * Build the designed email from its plain text.
	 *
	 * @param string $subject Subject, used as the heading.
	 * @param string $text    The plain text, as it will also be sent.
	 * @return string A complete HTML document.
	 */
	public static function html( string $subject, string $text ): string {
		list( $accent, $on_accent ) = self::colours();

		$site    = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$lang    = str_replace( '_', '-', (string) get_bloginfo( 'language' ) );
		$dir     = is_rtl() ? 'rtl' : 'ltr';
		$align   = is_rtl() ? 'right' : 'left';
		$paras   = self::paragraphs( $text );
		$sign    = count( $paras ) > 1 && 1 === count( (array) end( $paras ) ) && trim( (string) end( $paras )[0] ) === $site ? array_pop( $paras ) : null;
		$heading = preg_replace( '/:\s.*$/u', '', $subject );
		$heading = '' !== trim( (string) $heading ) ? (string) $heading : $subject;
		$buttons = 0;
		$body    = '';

		$p     = 'margin:0 0 16px;font-size:16px;line-height:1.6;';
		$muted = '#475467';

		foreach ( $paras as $index => $lines ) {
			$rows  = array();
			$html  = '';
			$count = count( $lines );
			for ( $i = 0; $i < $count; $i++ ) {
				$line = $lines[ $i ];
				$pair = self::pair( $line );
				if ( self::introduces( $line ) && isset( $lines[ $i + 1 ] ) ) {
					// "Access requirements:" and what the person wrote, in a box of its own.
					$html .= self::rows( $rows, $muted );
					$rows  = array();
					$html .= '<p style="' . $p . 'margin-bottom:6px;font-weight:700;">' . esc_html( $line ) . '</p>';
					$html .= '<div class="rayec-mail-box" style="margin:0 0 20px;padding:14px 16px;border-' . $align . ':4px solid ' . esc_attr( $accent ) . ';background:#f2f4f7;border-radius:6px;"><p style="margin:0;font-size:16px;line-height:1.55;">' . self::linked( $lines[ ++$i ], $accent ) . '</p></div>';
				} elseif ( $pair && self::is_url( $pair[1] ) ) {
					$html .= self::rows( $rows, $muted );
					$rows  = array();
					$html .= self::button( $pair[0], $pair[1], 0 === $buttons, $accent, $on_accent );
					++$buttons;
				} elseif ( $pair && 0 !== $index ) {
					$rows[] = $pair;
				} else {
					$html .= self::rows( $rows, $muted );
					$rows  = array();
					// The paragraph after the greeting is the email's main news.
					$style = 1 === $index && 0 === $i ? $p . 'font-size:18px;font-weight:600;' : $p;
					$html .= '<p style="' . $style . '">' . self::linked( $line, $accent ) . '</p>';
				}
			}
			$body .= $html . self::rows( $rows, $muted );
		}

		$footer = $sign
			? '<p style="margin:0;font-size:14px;line-height:1.5;color:' . $muted . ';">' . esc_html( $site ) . '<br><a href="' . esc_url( home_url( '/' ) ) . '" style="color:' . $muted . ';">' . esc_html( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</a></p>'
			: '';

		$doc  = '<!DOCTYPE html><html lang="' . esc_attr( $lang ) . '" dir="' . esc_attr( $dir ) . '"><head><meta charset="utf-8">';
		$doc .= '<meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light dark"><meta name="supported-color-schemes" content="light dark">';
		$doc .= '<title>' . esc_html( $subject ) . '</title>';
		// Mail apps that honour dark mode get colours made for it; the rest keep the light ones.
		$doc .= '<style>@media (prefers-color-scheme: dark){body,.rayec-mail-bg{background:#101828 !important}.rayec-mail-card{background:#1d2939 !important;color:#f2f4f7 !important}.rayec-mail-card p,.rayec-mail-card td,.rayec-mail-card h1{color:#f2f4f7 !important}.rayec-mail-box{background:#344054 !important}.rayec-mail-muted,.rayec-mail-muted a,.rayec-mail-card td.rayec-mail-muted{color:#d0d5dd !important}.rayec-mail-link{color:#99f6e4 !important}.rayec-mail-quiet{color:#f2f4f7 !important;border-color:#d0d5dd !important}}</style>';
		$doc .= '</head><body style="margin:0;padding:0;background:#f2f4f7;">';
		$doc .= '<table role="presentation" class="rayec-mail-bg" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f4f7;"><tr><td align="center" style="padding:24px 12px;">';
		// Classic desktop Outlook ignores max-width, so it gets a fixed 600px column of its own.
		$doc .= '<!--[if mso]><table role="presentation" width="600" align="center" cellpadding="0" cellspacing="0"><tr><td><![endif]-->';
		$doc .= '<table role="presentation" class="rayec-mail-card" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:10px;border-top:6px solid ' . esc_attr( $accent ) . ';color:#101828;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;text-align:' . $align . ';">';
		$doc .= '<tr><td style="padding:28px 28px 8px;"><p class="rayec-mail-muted" style="margin:0 0 6px;font-size:14px;line-height:1.4;color:' . $muted . ';">' . esc_html( $site ) . '</p>';
		$doc .= '<h1 style="margin:0 0 20px;font-size:24px;line-height:1.3;font-weight:700;">' . esc_html( $heading ) . '</h1></td></tr>';
		$doc .= '<tr><td style="padding:0 28px 12px;">' . $body . '</td></tr>';
		if ( '' !== $footer ) {
			$doc .= '<tr><td class="rayec-mail-muted" style="padding:16px 28px 28px;border-top:1px solid #eaecf0;">' . $footer . '</td></tr>';
		}
		$doc .= '</table><!--[if mso]></td></tr></table><![endif]--></td></tr></table></body></html>';

		/**
		 * Filters the designed version of an email.
		 *
		 * @param string $doc     HTML document.
		 * @param string $subject Subject.
		 * @param string $text    The plain text sent with it.
		 */
		return (string) apply_filters( 'rayec_email_html', $doc, $subject, $text );
	}

	/**
	 * Details as label and value rows.
	 *
	 * @param array<int, array{0: string, 1: string}> $rows  Rows.
	 * @param string                                  $muted Label colour.
	 * @return string
	 */
	private static function rows( array $rows, string $muted ): string {
		if ( ! $rows ) {
			return '';
		}
		list( $accent ) = self::colours();
		$html           = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px;border-collapse:collapse;">';
		foreach ( $rows as $row ) {
			$html .= '<tr><td class="rayec-mail-muted" style="padding:8px 12px 8px 0;border-bottom:1px solid #eaecf0;width:32%;vertical-align:top;font-size:15px;line-height:1.5;color:' . $muted . ';">' . esc_html( $row[0] ) . '</td>';
			$html .= '<td style="padding:8px 0;border-bottom:1px solid #eaecf0;vertical-align:top;font-size:16px;line-height:1.5;font-weight:600;">' . self::linked( $row[1], $accent ) . '</td></tr>';
		}
		return $html . '</table>';
	}

	/**
	 * A button that is a link. The label says where it goes.
	 *
	 * @param string $label     What the line called it, such as "Event page".
	 * @param string $url       Where it goes.
	 * @param bool   $main      The first, bold button; the rest are quieter.
	 * @param string $accent    Accent.
	 * @param string $on_accent Text on the accent.
	 * @return string
	 */
	private static function button( string $label, string $url, bool $main, string $accent, string $on_accent ): string {
		$label = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $label, 0, 1 ) ) . mb_substr( $label, 1 ) : ucfirst( $label );
		$style = $main
			? 'display:inline-block;padding:12px 22px;border-radius:8px;background:' . $accent . ';color:' . $on_accent . ';font-size:16px;font-weight:700;text-decoration:none;'
			: 'display:inline-block;padding:10px 18px;border-radius:8px;border:2px solid ' . $accent . ';color:' . $accent . ';font-size:15px;font-weight:600;text-decoration:none;';
		return '<p style="margin:0 0 14px;"><a' . ( $main ? '' : ' class="rayec-mail-quiet"' ) . ' href="' . esc_url( $url ) . '" style="' . esc_attr( $style ) . '">' . esc_html( $label ) . '</a></p>';
	}

	/**
	 * Sample emails for the preview in Settings, written the way the real
	 * ones are, with an event that does not exist.
	 *
	 * @param string $kind "confirmation", "waitlist", "request" or "organiser".
	 * @return array{subject: string, text: string}
	 */
	public static function sample( string $kind ): array {
		$site  = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$title = __( 'Life drawing', 'rayetun-events-calendar' );
		$when  = wp_date( (string) get_option( 'date_format', 'F j, Y' ) . ' ' . Plugin::time_format(), strtotime( 'next tuesday 19:00' ) );
		$page  = home_url( '/events/life-drawing/' );
		$name  = __( 'Sam', 'rayetun-events-calendar' );

		switch ( $kind ) {
			case 'waitlist':
				$lines = array(
					/* translators: %s: the person's name. */
					sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $name ),
					'',
					/* translators: 1: event title, 2: date and time. */
					sprintf( __( '%1$s on %2$s is full, so you are on the waiting list.', 'rayetun-events-calendar' ), $title, $when ),
					/* translators: %d: place in the queue, such as 3. */
					sprintf( __( 'You are number %d in line.', 'rayetun-events-calendar' ), 2 ),
					'',
					__( 'If a place comes free, it is yours: we will book it and email you your confirmation straight away. You do not need to do anything until then.', 'rayetun-events-calendar' ),
					'',
					/* translators: %s: web address. */
					sprintf( __( 'Event page: %s', 'rayetun-events-calendar' ), $page ),
					/* translators: %s: web address. */
					sprintf( __( 'Leave the waiting list: %s', 'rayetun-events-calendar' ), $page ),
				);
				/* translators: %s: event title. */
				$subject = sprintf( __( 'You are on the waiting list: %s', 'rayetun-events-calendar' ), $title );
				break;
			case 'request':
				$lines = array(
					/* translators: %s: the person's name. */
					sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $name ),
					'',
					/* translators: 1: event title, 2: date and time, or "all 6 dates". */
					sprintf( __( 'Thank you for asking for a place at %1$s, %2$s.', 'rayetun-events-calendar' ), $title, $when ),
					'',
					__( 'The organiser confirms each booking by hand. Your place is held while they do, and we will email you as soon as they have.', 'rayetun-events-calendar' ),
					'',
					/* translators: %s: web address. */
					sprintf( __( 'Event page: %s', 'rayetun-events-calendar' ), $page ),
					/* translators: %s: web address. */
					sprintf( __( 'Withdraw your request: %s', 'rayetun-events-calendar' ), $page ),
				);
				/* translators: %s: event title. */
				$subject = sprintf( __( 'Request received: %s', 'rayetun-events-calendar' ), $title );
				break;
			case 'organiser':
				$lines = array(
					/* translators: 1: person's name, 2: event title, 3: date and time. */
					sprintf( __( '%1$s has registered for %2$s on %3$s.', 'rayetun-events-calendar' ), $name, $title, $when ),
					'',
					/* translators: %s: email address. */
					sprintf( __( 'Email: %s', 'rayetun-events-calendar' ), 'sam@example.com' ),
					/* translators: %d: number of places. */
					sprintf( __( 'Places: %d', 'rayetun-events-calendar' ), 2 ),
					'',
					__( 'Access requirements:', 'rayetun-events-calendar' ),
					__( 'Step-free access, please.', 'rayetun-events-calendar' ),
					'',
					/* translators: 1: places taken, 2: places in total. */
					sprintf( __( '%1$d of %2$d places are now taken on this date.', 'rayetun-events-calendar' ), 9, 12 ),
					'',
					/* translators: %s: web address. */
					sprintf( __( 'Everyone registered: %s', 'rayetun-events-calendar' ), admin_url( 'admin.php?page=' . Admin::PAGE_SLUG ) ),
				);
				/* translators: 1: event title, 2: date and time. */
				$subject = sprintf( __( 'New registration: %1$s, %2$s', 'rayetun-events-calendar' ), $title, $when );
				break;
			default:
				$lines = array(
					/* translators: %s: the person's name. */
					sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $name ),
					'',
					/* translators: %s: event title. */
					sprintf( _n( 'You have a place at %s.', 'You have places at %s.', 2, 'rayetun-events-calendar' ), $title ),
					'',
					/* translators: %s: date and time. */
					sprintf( __( 'When: %s', 'rayetun-events-calendar' ), $when ),
					/* translators: %s: venue or "Online". */
					sprintf( __( 'Where: %s', 'rayetun-events-calendar' ), __( 'Community Hall, Main Street', 'rayetun-events-calendar' ) ),
					/* translators: %d: number of places. */
					sprintf( __( 'Places: %d', 'rayetun-events-calendar' ), 2 ),
					/* translators: %s: booking code, such as K4F9-QX2M. */
					sprintf( __( 'Booking code: %s', 'rayetun-events-calendar' ), 'K4F9-QX2M' ),
					'',
					__( 'You told us about your access requirements:', 'rayetun-events-calendar' ),
					__( 'Step-free access, please.', 'rayetun-events-calendar' ),
					__( 'The organiser has this, and will get in touch if they need to know more.', 'rayetun-events-calendar' ),
					'',
					/* translators: %s: web address. */
					sprintf( __( 'Event page: %s', 'rayetun-events-calendar' ), $page ),
					/* translators: %s: web address. */
					sprintf( __( 'Cancel your place: %s', 'rayetun-events-calendar' ), $page ),
					'',
					__( 'A calendar file for this date is attached.', 'rayetun-events-calendar' ),
				);
				/* translators: 1: event title, 2: date and time. */
				$subject = sprintf( __( 'You are registered: %1$s, %2$s', 'rayetun-events-calendar' ), $title, $when );
		}
		$lines[] = '';
		$lines[] = $site;
		return array(
			'subject' => $subject,
			'text'    => implode( "\n", $lines ),
		);
	}
}
