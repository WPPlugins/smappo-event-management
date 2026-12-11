<?php
/**
 * Dates, prices, places and seats, in the site's language.
 *
 * @package SmappoEventManagement
 */

defined( 'ABSPATH' ) || exit;

/**
 * Formatting helpers.
 */
class Smappo_Event_Management_Format {

	/**
	 * The event's time zone.
	 *
	 * @param array $event Event.
	 * @return DateTimeZone
	 */
	private static function zone( $event ) {
		try {
			return new DateTimeZone( ! empty( $event['timezone'] ) ? $event['timezone'] : 'UTC' );
		} catch ( Exception $error ) {
			return wp_timezone();
		}
	}

	/**
	 * A date in the visitors' language: WordPress's own words, or, with a language chosen in the settings that may not
	 * be the site's, the PHP intl extension's.
	 *
	 * @param string       $format  wp_date() format: 'D j M', 'l j F Y', 'j' or 'M'.
	 * @param int          $time    Timestamp.
	 * @param DateTimeZone $zone    Time zone.
	 * @return string
	 */
	private static function date( $format, $time, $zone ) {
		$patterns = array(
			'D j M'   => 'EEE d MMM',
			'l j F Y' => 'EEEE d MMMM y',
			'M'       => 'MMM',
		);
		if ( '' !== smappo_event_management_settings()['language'] && isset( $patterns[ $format ] ) && class_exists( 'IntlDateFormatter' ) ) {
			$formatter = new IntlDateFormatter( smappo_event_management_locale(), IntlDateFormatter::NONE, IntlDateFormatter::NONE, $zone->getName(), null, $patterns[ $format ] );
			$formatted = $formatter->format( $time );
			if ( false !== $formatted ) {
				return str_replace( '.', '', $formatted );
			}
		}
		return wp_date( $format, $time, $zone );
	}

	/**
	 * Languages that write weekdays and months in lower case.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lower( $text ) {
		$lang = smappo_event_management_lang();
		if ( in_array( $lang, array( 'it', 'fr', 'es', 'pt' ), true ) ) {
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
		}
		return $text;
	}

	/**
	 * «sab 19 dic · 20:30», in the event's own time zone.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	public static function when_short( $event ) {
		$start = strtotime( $event['starts_at'] );
		$zone  = self::zone( $event );
		return self::lower( self::date( 'D j M', $start, $zone ) ) . ' · ' . wp_date( get_option( 'time_format', 'H:i' ), $start, $zone );
	}

	/**
	 * «19» and «dic», for a card without a photo.
	 *
	 * @param array $event Event.
	 * @return array{0:string,1:string}
	 */
	public static function day_month( $event ) {
		$start = strtotime( $event['starts_at'] );
		$zone  = self::zone( $event );
		return array( wp_date( 'j', $start, $zone ), self::date( 'M', $start, $zone ) );
	}

	/**
	 * «sabato 19 dicembre 2026» and «20:30 – 23:00».
	 *
	 * @param array $event Event.
	 * @return array{0:string,1:string}
	 */
	public static function when_long( $event ) {
		$zone  = self::zone( $event );
		$start = strtotime( $event['starts_at'] );
		$end   = ! empty( $event['ends_at'] ) ? strtotime( $event['ends_at'] ) : null;
		$time  = get_option( 'time_format', 'H:i' );
		$date  = self::lower( self::date( 'l j F Y', $start, $zone ) );
		$hours = wp_date( $time, $start, $zone );
		if ( $end ) {
			if ( wp_date( 'Y-m-d', $end, $zone ) !== wp_date( 'Y-m-d', $start, $zone ) ) {
				$date .= ' – ' . self::lower( self::date( 'l j F Y', $end, $zone ) );
			}
			$hours .= ' – ' . wp_date( $time, $end, $zone );
		}
		return array( $date, $hours );
	}

	/**
	 * Where: online, the venue and the city, or only the venue when the address is secret.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	public static function place( $event ) {
		if ( isset( $event['event_type'] ) && 'online' === $event['event_type'] ) {
			return __( 'Online', 'smappo-event-management' );
		}
		return implode( ', ', array_filter( array( $event['venue_name'] ?? '', $event['city'] ?? '' ) ) );
	}

	/**
	 * «12 €», «12,50 €», «£8.50».
	 *
	 * @param int    $cents    Amount in cents.
	 * @param string $currency ISO code.
	 * @return string
	 */
	public static function money( $cents, $currency ) {
		$amount   = $cents / 100;
		$decimals = ( 0 === $cents % 100 ) ? 0 : 2;
		$code     = strtoupper( $currency ? $currency : 'eur' );
		if ( class_exists( 'NumberFormatter' ) ) {
			$formatter = new NumberFormatter( smappo_event_management_locale(), NumberFormatter::CURRENCY );
			$formatter->setAttribute( NumberFormatter::FRACTION_DIGITS, $decimals );
			$formatted = $formatter->formatCurrency( $amount, $code );
			if ( false !== $formatted ) {
				return $formatted;
			}
		}
		$symbols = array(
			'EUR' => '€',
			'GBP' => '£',
			'CHF' => 'CHF',
			'USD' => '$',
		);
		$symbol  = isset( $symbols[ $code ] ) ? $symbols[ $code ] : $code;
		$number  = number_format_i18n( $amount, $decimals );
		return in_array( $code, array( 'GBP', 'USD' ), true ) ? $symbol . $number : $number . ' ' . $symbol;
	}

	/**
	 * What the card says about the price: «Gratuito», «da 10 €», «Esaurito».
	 *
	 * @param array $event Event.
	 * @return string
	 */
	public static function price( $event ) {
		if ( ! empty( $event['sold_out'] ) ) {
			return __( 'Sold out', 'smappo-event-management' );
		}
		if ( empty( $event['open'] ) ) {
			return __( 'Sales closed', 'smappo-event-management' );
		}
		if ( ! empty( $event['free'] ) ) {
			return __( 'Free', 'smappo-event-management' );
		}
		if ( null === $event['from_price'] ) {
			return '';
		}
		/* translators: %s: the cheapest ticket's price, e.g. «10 €». */
		return sprintf( __( 'from %s', 'smappo-event-management' ), self::money( (int) $event['from_price'], $event['currency'] ) );
	}

	/**
	 * «18 posti rimasti», or «Ultimi 4 posti» when few are left (then $few is true).
	 *
	 * @param int|null $remaining Seats left; null: no limit.
	 * @param int      $few_left  Below this, «last seats».
	 * @return array{0:string,1:bool}
	 */
	public static function seats( $remaining, $few_left ) {
		if ( null === $remaining || $remaining <= 0 ) {
			return array( '', false );
		}
		if ( 1 === (int) $remaining ) {
			return array( __( 'Last seat', 'smappo-event-management' ), true );
		}
		if ( $remaining <= $few_left ) {
			/* translators: %d: seats left, a few (always more than one). */
			return array( sprintf( _n( 'Last %d seat', 'Last %d seats', $remaining, 'smappo-event-management' ), $remaining ), true );
		}
		/* translators: %d: seats left. */
		return array( sprintf( _n( '%d seat left', '%d seats left', $remaining, 'smappo-event-management' ), $remaining ), false );
	}

	/**
	 * The button's words: the organizer's own, «Prendi il biglietto», or «Iscriviti» for free events.
	 *
	 * @param array $event    Event.
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function button( $event, $settings ) {
		if ( ! empty( $event['sold_out'] ) ) {
			return __( 'Sold out', 'smappo-event-management' );
		}
		if ( ! empty( $event['free'] ) ) {
			return __( 'Register', 'smappo-event-management' );
		}
		return '' !== trim( $settings['button_text'] ) ? $settings['button_text'] : __( 'Get your ticket', 'smappo-event-management' );
	}

	/**
	 * Black or white text on the button's colour.
	 *
	 * @param string $hex «#rrggbb».
	 * @return string
	 */
	public static function contrast( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 6 !== strlen( $hex ) ) {
			return '#ffffff';
		}
		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );
		return ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) > 160 ? '#151713' : '#ffffff';
	}
}
