<?php
/**
 * Talks to Smappo: connecting with the organizer's code, and reading their upcoming events.
 *
 * @package SmappoEventManagement
 */

defined( 'ABSPATH' ) || exit;

/**
 * Smappo's API, with the events kept for five minutes.
 */
class Smappo_Event_Management_Api {

	const CACHE      = 'smappo_event_management_events';      // Transient: the events, for five minutes.
	const LAST_GOOD  = 'smappo_event_management_last_events'; // Option: the last events received, shown while Smappo doesn't answer.
	const CONNECTION = 'smappo_event_management_connection';  // Option: code, organizer, when connected.
	const MAX_BYTES  = 2097152;                      // A bigger answer isn't Smappo's: 2 MB.
	const MAX_EVENTS = 100;

	/**
	 * Smappo's address. A development copy of Smappo can be set in wp-config.php with SMAPPO_EVENT_MANAGEMENT_API.
	 *
	 * @return string
	 */
	public static function base() {
		$base = defined( 'SMAPPO_EVENT_MANAGEMENT_API' ) ? SMAPPO_EVENT_MANAGEMENT_API : 'https://smappo.com';
		return untrailingslashit( esc_url_raw( $base ) );
	}

	/**
	 * The connection saved by the settings page.
	 *
	 * @return array{code?:string,organizer?:string,organizer_url?:string,connected_at?:int}
	 */
	public static function connection() {
		$connection = get_option( self::CONNECTION, array() );
		return is_array( $connection ) ? $connection : array();
	}

	/**
	 * Whether a code is saved.
	 *
	 * @return bool
	 */
	public static function connected() {
		$connection = self::connection();
		return ! empty( $connection['code'] );
	}

	/**
	 * A call to Smappo.
	 *
	 * @param string     $method GET or POST.
	 * @param string     $path   Under /api/plugin/v1.
	 * @param string     $code   The connection code.
	 * @param array|null $body   JSON body.
	 * @return array{status:int,data:array|null}
	 */
	private static function request( $method, $path, $code, $body = null ) {
		$args = array(
			'method'              => $method,
			'timeout'             => 10,
			'redirection'         => 0,
			'limit_response_size' => self::MAX_BYTES,
			// Smappo itself is always a public address; a development copy (SMAPPO_EVENT_MANAGEMENT_API) may be a local one.
			'reject_unsafe_urls'  => ! defined( 'SMAPPO_EVENT_MANAGEMENT_API' ),
			'headers' => array(
				'Accept'              => 'application/json',
				'X-Smappo-Plugin-Code' => $code,
				'User-Agent'          => 'SmappoEventManagement/' . SMAPPO_EVENT_MANAGEMENT_VERSION . '; WordPress/' . get_bloginfo( 'version' ),
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$response = wp_remote_request( self::base() . '/api/plugin/v1/' . $path, $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'status' => 0,
				'data'   => null,
			);
		}
		$body = wp_remote_retrieve_body( $response );
		$data = strlen( $body ) < self::MAX_BYTES ? json_decode( $body, true ) : null;
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'data'   => is_array( $data ) ? $data : null,
		);
	}

	/**
	 * Connects this site with a code.
	 *
	 * @param string $code As the organizer pasted it.
	 * @return array{ok:bool,error?:string,organizer?:string,events?:int}
	 */
	public static function connect( $code ) {
		$answer = self::request( 'POST', 'connect', $code, array( 'site' => home_url( '/' ) ) );
		if ( 200 !== $answer['status'] || ! $answer['data'] ) {
			$errors = array(
				401 => 'invalid',
				409 => 'other_site',
				429 => 'busy',
			);
			return array(
				'ok'    => false,
				'error' => isset( $errors[ $answer['status'] ] ) ? $errors[ $answer['status'] ] : 'unreachable',
			);
		}
		update_option(
			self::CONNECTION,
			array(
				'code'          => $code,
				'organizer'     => isset( $answer['data']['organizer'] ) ? (string) $answer['data']['organizer'] : '',
				'organizer_url' => isset( $answer['data']['organizer_url'] ) ? (string) $answer['data']['organizer_url'] : '',
				'connected_at'  => time(),
			),
			false
		);
		self::refresh();
		return array(
			'ok'        => true,
			'organizer' => isset( $answer['data']['organizer'] ) ? (string) $answer['data']['organizer'] : '',
			'events'    => isset( $answer['data']['events'] ) ? (int) $answer['data']['events'] : 0,
		);
	}

	/**
	 * Forgets the code and the events.
	 */
	public static function disconnect() {
		delete_option( self::CONNECTION );
		delete_option( self::LAST_GOOD );
		delete_transient( self::CACHE );
		Smappo_Event_Management_Pages::sync( array() );
	}

	/**
	 * Reads the events again (the cron, and visitors when the copy is older than five minutes).
	 *
	 * @return array|null The events, or null when Smappo didn't answer.
	 */
	public static function refresh() {
		$connection = self::connection();
		if ( empty( $connection['code'] ) ) {
			return null;
		}
		$answer = self::request( 'GET', 'events', $connection['code'] );
		if ( 401 === $answer['status'] ) {
			// The code was replaced or taken back in Smappo: nothing to show any more.
			$events = array(
				'events'     => array(),
				'organizer'  => array(),
				'few_left'   => 10,
				'updated_at' => time(),
				'revoked'    => true,
			);
		} elseif ( 200 === $answer['status'] && isset( $answer['data']['events'] ) && is_array( $answer['data']['events'] ) ) {
			$events               = self::clean( $answer['data'] );
			$events['updated_at'] = time();
		} else {
			// Smappo is busy or unreachable: the last copy stays, a little longer.
			$last = get_option( self::LAST_GOOD );
			if ( is_array( $last ) ) {
				set_transient( self::CACHE, $last, MINUTE_IN_SECONDS );
			}
			return null;
		}
		set_transient( self::CACHE, $events, 5 * MINUTE_IN_SECONDS );
		update_option( self::LAST_GOOD, $events, false );
		Smappo_Event_Management_Pages::sync( $events['events'] );
		return $events;
	}

	/**
	 * Only what the plugin shows, each field of the expected kind: whatever Smappo's answer holds (or something
	 * pretending to be Smappo), nothing else reaches the pages, the database or the page's HTML.
	 *
	 * @param array $data The answer of /api/plugin/v1/events.
	 * @return array{events:array,organizer:array,few_left:int}
	 */
	public static function clean( $data ) {
		$organizer = isset( $data['organizer'] ) && is_array( $data['organizer'] ) ? $data['organizer'] : array();
		$events    = array();
		foreach ( array_slice( (array) $data['events'], 0, self::MAX_EVENTS ) as $event ) {
			$event = is_array( $event ) ? self::clean_event( $event ) : null;
			if ( $event ) {
				$events[] = $event;
			}
		}
		return array(
			'events'    => $events,
			'organizer' => array(
				'name' => self::text( $organizer, 'name', 200 ),
				'url'  => self::link( $organizer, 'url' ),
			),
			'few_left'  => isset( $data['few_left'] ) && is_numeric( $data['few_left'] ) ? max( 0, min( 1000, (int) $data['few_left'] ) ) : 10,
		);
	}

	/**
	 * One event, or null when it can't be one (no code, no date).
	 *
	 * @param array $event As received.
	 * @return array|null
	 */
	private static function clean_event( $event ) {
		$code  = isset( $event['code'] ) && is_string( $event['code'] ) && preg_match( '/^[a-z0-9]{4,20}$/i', $event['code'] ) ? strtolower( $event['code'] ) : '';
		$start = self::text( $event, 'starts_at', 40 );
		if ( '' === $code || '' === $start || false === strtotime( $start ) ) {
			return null;
		}
		$end     = self::text( $event, 'ends_at', 40 );
		$tickets = array();
		foreach ( array_slice( isset( $event['tickets'] ) && is_array( $event['tickets'] ) ? $event['tickets'] : array(), 0, 30 ) as $ticket ) {
			if ( ! is_array( $ticket ) ) {
				continue;
			}
			$tickets[] = array(
				'name'              => self::text( $ticket, 'name', 200 ),
				'price'             => self::number( $ticket, 'price' ) ?? 0,
				'currency'          => self::currency( $ticket ),
				'free'              => ! empty( $ticket['free'] ),
				'pay_what_you_want' => ! empty( $ticket['pay_what_you_want'] ),
				'on_sale'           => ! empty( $ticket['on_sale'] ),
				'sold_out'          => ! empty( $ticket['sold_out'] ),
				'remaining'         => self::number( $ticket, 'remaining' ),
				'capacity'          => self::number( $ticket, 'capacity' ),
			);
		}
		$checkout = self::link( $event, 'checkout_url' );
		return array(
			'code'           => $code,
			'slug'           => sanitize_title( self::text( $event, 'slug', 200 ) ),
			'title'          => self::text( $event, 'title', 300 ),
			'description'    => self::text( $event, 'description', 20000, true ),
			'timezone'       => in_array( self::text( $event, 'timezone', 64 ), timezone_identifiers_list(), true ) ? self::text( $event, 'timezone', 64 ) : 'UTC',
			'starts_at'      => $start,
			'ends_at'        => ( '' !== $end && false !== strtotime( $end ) ) ? $end : null,
			'event_type'     => 'online' === self::text( $event, 'event_type', 20 ) ? 'online' : 'physical',
			'venue_name'     => self::text( $event, 'venue_name', 200 ),
			'address'        => self::text( $event, 'address', 300 ),
			'city'           => self::text( $event, 'city', 120 ),
			'postal_code'    => self::text( $event, 'postal_code', 20 ),
			'country'        => preg_match( '/^[a-z]{2}$/i', self::text( $event, 'country', 2 ) ) ? strtolower( self::text( $event, 'country', 2 ) ) : '',
			'address_secret' => ! empty( $event['address_secret'] ),
			'url'            => self::link( $event, 'url' ),
			'checkout_url'   => false !== strpos( (string) wp_parse_url( $checkout, PHP_URL_PATH ), '/embed/checkout/' ) ? $checkout : '',
			'cover_url'      => self::link( $event, 'cover_url' ),
			'image_url'      => self::link( $event, 'image_url' ),
			'open'           => ! empty( $event['open'] ),
			'sold_out'       => ! empty( $event['sold_out'] ),
			'free'           => ! empty( $event['free'] ),
			'from_price'     => self::number( $event, 'from_price' ),
			'currency'       => self::currency( $event ),
			'remaining'      => self::number( $event, 'remaining' ),
			'capacity'       => self::number( $event, 'capacity' ),
			'tickets'        => $tickets,
		);
	}

	/**
	 * Plain text, without tags or control characters, at most $max characters.
	 *
	 * @param array  $from       Source.
	 * @param string $key        Field.
	 * @param int    $max        Length.
	 * @param bool   $multiline  Keep line breaks.
	 * @return string
	 */
	private static function text( $from, $key, $max, $multiline = false ) {
		if ( ! isset( $from[ $key ] ) || ! is_scalar( $from[ $key ] ) || is_bool( $from[ $key ] ) ) {
			return '';
		}
		$text = $multiline ? sanitize_textarea_field( (string) $from[ $key ] ) : sanitize_text_field( (string) $from[ $key ] );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	/**
	 * A whole number, or null.
	 *
	 * @param array  $from Source.
	 * @param string $key  Field.
	 * @return int|null
	 */
	private static function number( $from, $key ) {
		return isset( $from[ $key ] ) && is_numeric( $from[ $key ] ) ? max( 0, min( 100000000, (int) $from[ $key ] ) ) : null;
	}

	/**
	 * A three-letter currency, euro when missing.
	 *
	 * @param array $from Source.
	 * @return string
	 */
	private static function currency( $from ) {
		$currency = self::text( $from, 'currency', 3 );
		return preg_match( '/^[a-z]{3}$/i', $currency ) ? strtolower( $currency ) : 'eur';
	}

	/**
	 * An http(s) address, or ''.
	 *
	 * @param array  $from Source.
	 * @param string $key  Field.
	 * @return string
	 */
	private static function link( $from, $key ) {
		$url = isset( $from[ $key ] ) && is_string( $from[ $key ] ) ? esc_url_raw( $from[ $key ], array( 'http', 'https' ) ) : '';
		return ( '' !== $url && wp_http_validate_url( $url ) ) || ( '' !== $url && defined( 'SMAPPO_EVENT_MANAGEMENT_API' ) && preg_match( '#^https?://#', $url ) ) ? $url : '';
	}

	/**
	 * The events as last read, refreshed when older than five minutes.
	 *
	 * @return array{events:array,organizer:array,few_left:int,updated_at:int}
	 */
	public static function events() {
		$cached = get_transient( self::CACHE );
		if ( false === $cached && self::connected() ) {
			$cached = self::refresh();
			if ( null === $cached ) {
				$cached = get_option( self::LAST_GOOD );
			}
		}
		$empty = array(
			'events'     => array(),
			'organizer'  => array(),
			'few_left'   => 10,
			'updated_at' => 0,
		);
		return is_array( $cached ) ? wp_parse_args( $cached, $empty ) : $empty;
	}

	/**
	 * One event, by its Smappo code.
	 *
	 * @param string $code Event code.
	 * @return array|null
	 */
	public static function event( $code ) {
		foreach ( self::events()['events'] as $event ) {
			if ( isset( $event['code'] ) && $event['code'] === $code ) {
				return $event;
			}
		}
		return null;
	}
}
