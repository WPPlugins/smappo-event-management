<?php
/**
 * What visitors see: the events (block and shortcode), each event's page, the checkout over the site.
 *
 * @package SmappoEventManagement
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front-end rendering.
 */
class Smappo_Event_Management_Render {

	/**
	 * Shortcodes, the block, styles and scripts.
	 */
	public static function register() {
		add_shortcode( 'smappo_events', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'smappo_event', array( __CLASS__, 'event_shortcode' ) );
		wp_register_style( 'smappo-event-management', SMAPPO_EVENT_MANAGEMENT_URL . 'assets/smappo-event-management.css', array(), SMAPPO_EVENT_MANAGEMENT_VERSION );
		wp_register_script( 'smappo-event-management-overlay', SMAPPO_EVENT_MANAGEMENT_URL . 'assets/overlay.js', array(), SMAPPO_EVENT_MANAGEMENT_VERSION, true );
		$block = register_block_type(
			SMAPPO_EVENT_MANAGEMENT_DIR . 'blocks/events',
			array( 'render_callback' => array( __CLASS__, 'block' ) )
		);
		if ( $block && ! empty( $block->editor_script_handles ) ) {
			wp_set_script_translations( $block->editor_script_handles[0], 'smappo-event-management', SMAPPO_EVENT_MANAGEMENT_DIR . 'languages' );
		}
		add_action( 'wp_head', array( __CLASS__, 'schema' ) );
	}

	/**
	 * Styles always, the overlay's script only when purchases happen over the site.
	 *
	 * @param array $settings Settings.
	 */
	private static function enqueue( $settings ) {
		wp_enqueue_style( 'smappo-event-management' );
		if ( 'overlay' === $settings['purchase'] ) {
			wp_enqueue_script( 'smappo-event-management-overlay' );
			wp_localize_script(
				'smappo-event-management-overlay',
				'smappoEventi',
				array(
					/* translators: %s: event title. */
					'dialogLabel' => __( 'Tickets for %s', 'smappo-event-management' ),
				)
			);
		}
	}

	/**
	 * [smappo_events layout="grid|list" count="6"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'layout' => '',
				'count'  => 0,
			),
			$atts,
			'smappo_events'
		);
		return self::events_html( $atts['layout'], (int) $atts['count'] );
	}

	/**
	 * The «Eventi Smappo» block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function block( $attributes ) {
		$layout = isset( $attributes['layout'] ) ? $attributes['layout'] : '';
		$count  = isset( $attributes['count'] ) ? (int) $attributes['count'] : 0;
		$html   = self::events_html( $layout, $count );
		return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * CSS variables for the organizer's button colour.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	private static function style( $settings ) {
		$color = sanitize_hex_color( $settings['button_color'] );
		$color = $color ? $color : '#151713';
		return '--smappo-button:' . $color . ';--smappo-button-text:' . Smappo_Event_Management_Format::contrast( $color ) . ';';
	}

	/**
	 * The upcoming events, as cards.
	 *
	 * @param string $layout grid|list (empty: the settings').
	 * @param int    $count  How many (0: the settings').
	 * @return string
	 */
	public static function events_html( $layout = '', $count = 0 ) {
		$settings = smappo_event_management_settings();
		$layout   = in_array( $layout, array( 'grid', 'list' ), true ) ? $layout : $settings['layout'];
		$count    = $count > 0 ? min( $count, 50 ) : max( 1, (int) $settings['count'] );
		if ( ! Smappo_Event_Management_Api::connected() ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<p class="smappo-event-management-notice">' . esc_html__( 'Connect Smappo Event Management in Settings > Smappo Event Management to show your events here.', 'smappo-event-management' ) . '</p>';
			}
			return '';
		}
		self::enqueue( $settings );
		$data   = Smappo_Event_Management_Api::events();
		$events = array_slice( $data['events'], 0, $count );
		if ( ! $events ) {
			return '<div class="smappo-event-management smappo-event-management--empty"><p>' . esc_html__( 'No upcoming events right now.', 'smappo-event-management' ) . '</p></div>';
		}
		$cards = '';
		foreach ( $events as $event ) {
			$cards .= self::card( $event, $settings, (int) $data['few_left'] );
		}
		return '<div class="smappo-event-management smappo-event-management--' . esc_attr( $layout ) . '" style="' . esc_attr( self::style( $settings ) ) . '">' . $cards . '</div>';
	}

	/**
	 * Where the event's title leads: its page on this site, or on smappo.com.
	 *
	 * @param array $event    Event.
	 * @param array $settings Settings.
	 * @return string
	 */
	private static function page_url( $event, $settings ) {
		if ( $settings['event_pages'] ) {
			$page = Smappo_Event_Management_Pages::url( $event['code'] );
			if ( $page ) {
				return $page;
			}
		}
		return $event['url'];
	}

	/**
	 * The buy button: over the site (overlay.js), or on smappo.com. Without JavaScript it simply opens smappo.com.
	 *
	 * @param array  $event    Event.
	 * @param array  $settings Settings.
	 * @param string $class    Extra class.
	 * @return string
	 */
	public static function button( $event, $settings, $class = '' ) {
		$label = Smappo_Event_Management_Format::button( $event, $settings );
		if ( empty( $event['open'] ) ) {
			return '<span class="smappo-event-management-button is-disabled ' . esc_attr( $class ) . '" aria-disabled="true">' . esc_html( ! empty( $event['sold_out'] ) ? $label : __( 'Sales closed', 'smappo-event-management' ) ) . '</span>';
		}
		$overlay = 'overlay' === $settings['purchase'] ? ' data-smappo-checkout="' . esc_url( add_query_arg( 'lang', smappo_event_management_lang(), $event['checkout_url'] ) ) . '" data-smappo-title="' . esc_attr( $event['title'] ) . '"' : '';
		return '<a class="smappo-event-management-button ' . esc_attr( $class ) . '" href="' . esc_url( $event['url'] ) . '"' . $overlay . '>' . esc_html( $label ) . '</a>';
	}

	/**
	 * Price and seats, as the card and the page show them.
	 *
	 * @param array $event    Event.
	 * @param int   $few_left Below this, «last seats» in red.
	 * @return string
	 */
	private static function price_line( $event, $few_left ) {
		if ( empty( $event['open'] ) ) {
			return ''; // The button says it: sold out, or sales closed.
		}
		list( $seats, $few ) = Smappo_Event_Management_Format::seats( $event['remaining'], $few_left );
		$html                = '<span class="smappo-event-price">' . esc_html( Smappo_Event_Management_Format::price( $event ) ) . '</span>';
		if ( $seats ) {
			$html .= '<span class="smappo-event-seats' . ( $few ? ' is-few' : '' ) . '">' . esc_html( $seats ) . '</span>';
		}
		return $html;
	}

	/**
	 * One event's card.
	 *
	 * @param array $event    Event.
	 * @param array $settings Settings.
	 * @param int   $few_left Below this, «last seats».
	 * @return string
	 */
	private static function card( $event, $settings, $few_left ) {
		$link  = self::page_url( $event, $settings );
		$place = Smappo_Event_Management_Format::place( $event );
		$html  = '<article class="smappo-event-card">';
		if ( ! empty( $event['cover_url'] ) ) {
			$html .= '<a class="smappo-event-image" href="' . esc_url( $link ) . '" tabindex="-1" aria-hidden="true"><img src="' . esc_url( $event['cover_url'] ) . '" alt="" loading="lazy" decoding="async"></a>';
		} else {
			// No photo: the day, large, in the button's colour.
			list( $day, $month ) = Smappo_Event_Management_Format::day_month( $event );
			$html .= '<a class="smappo-event-image smappo-event-image--empty" href="' . esc_url( $link ) . '" tabindex="-1" aria-hidden="true"><span class="smappo-event-day">' . esc_html( $day ) . '</span><span class="smappo-event-month">' . esc_html( $month ) . '</span></a>';
		}
		$html .= '<div class="smappo-event-body">';
		$html .= '<p class="smappo-event-when">' . esc_html( Smappo_Event_Management_Format::when_short( $event ) ) . '</p>';
		$html .= '<h3 class="smappo-event-title"><a href="' . esc_url( $link ) . '">' . esc_html( $event['title'] ) . '</a></h3>';
		if ( $place ) {
			$html .= '<p class="smappo-event-place">' . esc_html( $place ) . '</p>';
		}
		$html .= '<div class="smappo-event-foot"><p class="smappo-event-meta">' . self::price_line( $event, $few_left ) . '</p>' . self::button( $event, $settings ) . '</div>';
		$html .= '</div></article>';
		return $html;
	}

	/**
	 * [smappo_event code="…"]: one event's page.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function event_shortcode( $atts ) {
		$atts  = shortcode_atts( array( 'code' => '' ), $atts, 'smappo_event' );
		$event = Smappo_Event_Management_Api::event( sanitize_key( $atts['code'] ) );
		if ( ! $event ) {
			return '<div class="smappo-event-page"><p>' . esc_html__( 'This event is no longer on sale here.', 'smappo-event-management' ) . '</p></div>';
		}
		$settings = smappo_event_management_settings();
		self::enqueue( $settings );
		$data     = Smappo_Event_Management_Api::events();
		$few_left = (int) $data['few_left'];
		list( $date, $hours ) = Smappo_Event_Management_Format::when_long( $event );

		$html = '<div class="smappo-event-page" style="' . esc_attr( self::style( $settings ) ) . '">';
		if ( ! empty( $event['cover_url'] ) ) {
			$html .= '<img class="smappo-event-page-cover" src="' . esc_url( $event['cover_url'] ) . '" alt="">';
		}
		$html .= '<div class="smappo-event-page-layout"><div class="smappo-event-page-main">';
		$html .= '<p class="smappo-event-when">' . esc_html( $date . ' · ' . $hours ) . '</p>';
		$html .= '<h1 class="smappo-event-page-title">' . esc_html( $event['title'] ) . '</h1>';
		$html .= '<p class="smappo-event-place">' . esc_html( self::full_place( $event ) ) . '</p>';
		if ( ! empty( $event['address_secret'] ) ) {
			$html .= '<p class="smappo-event-secret">' . esc_html( ! empty( $event['free'] ) ? __( 'The address comes with your registration.', 'smappo-event-management' ) : __( 'The address comes with your ticket.', 'smappo-event-management' ) ) . '</p>';
		}
		if ( ! empty( $event['description'] ) ) {
			$html .= '<div class="smappo-event-description">' . wpautop( esc_html( $event['description'] ) ) . '</div>';
		}
		$html .= '</div><aside class="smappo-event-tickets"><h2>' . esc_html__( 'Tickets', 'smappo-event-management' ) . '</h2><ul>';
		foreach ( $event['tickets'] as $ticket ) {
			$state = '';
			if ( ! empty( $ticket['sold_out'] ) ) {
				$state = __( 'Sold out', 'smappo-event-management' );
			} elseif ( empty( $ticket['on_sale'] ) ) {
				$state = __( 'Not on sale', 'smappo-event-management' );
			}
			if ( ! empty( $ticket['pay_what_you_want'] ) ) {
				$price = __( 'Pay what you want', 'smappo-event-management' );
			} elseif ( ! empty( $ticket['free'] ) ) {
				$price = __( 'Free', 'smappo-event-management' );
			} else {
				$price = Smappo_Event_Management_Format::money( (int) $ticket['price'], $ticket['currency'] );
			}
			$html .= '<li' . ( $state ? ' class="is-off"' : '' ) . '><span class="smappo-ticket-name">' . esc_html( $ticket['name'] );
			if ( $state ) {
				$html .= ' <small>' . esc_html( $state ) . '</small>';
			}
			$html .= '</span><span class="smappo-ticket-price">' . esc_html( $price ) . '</span></li>';
		}
		$html .= '</ul>';
		if ( ! empty( $event['open'] ) && null !== $event['remaining'] && ! empty( $event['capacity'] ) ) {
			list( $seats, $few ) = Smappo_Event_Management_Format::seats( (int) $event['remaining'], $few_left );
			$taken = max( 0, min( 100, round( 100 * ( $event['capacity'] - $event['remaining'] ) / $event['capacity'] ) ) );
			$html .= '<div class="smappo-seats-bar' . ( $few ? ' is-few' : '' ) . '"><span style="width:' . esc_attr( $taken ) . '%"></span></div>';
			$html .= '<p class="smappo-event-seats' . ( $few ? ' is-few' : '' ) . '">' . esc_html( $seats ) . '</p>';
		}
		$html .= self::button( $event, $settings, 'is-wide' );
		$html .= '</aside></div>';
		// On a phone: the price and the button stay at the bottom of the screen.
		$html .= '<div class="smappo-event-bar"><span class="smappo-event-price">' . esc_html( Smappo_Event_Management_Format::price( $event ) ) . '</span>' . self::button( $event, $settings ) . '</div>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * The venue and its address (only the venue when the address is secret).
	 *
	 * @param array $event Event.
	 * @return string
	 */
	private static function full_place( $event ) {
		if ( isset( $event['event_type'] ) && 'online' === $event['event_type'] ) {
			return __( 'Online', 'smappo-event-management' );
		}
		return implode( ' · ', array_filter( array( $event['venue_name'] ?? '', ( $event['address'] ?? '' ) ?: ( $event['city'] ?? '' ) ) ) );
	}

	/**
	 * Schema.org Event on each event's page, for search engines.
	 */
	public static function schema() {
		if ( ! is_singular( Smappo_Event_Management_Pages::TYPE ) ) {
			return;
		}
		$event = Smappo_Event_Management_Api::event( (string) get_post_meta( get_the_ID(), '_smappo_code', true ) );
		if ( ! $event ) {
			return;
		}
		$data = array(
			'@context'            => 'https://schema.org',
			'@type'               => 'Event',
			'name'                => $event['title'],
			'description'         => wp_trim_words( (string) $event['description'], 60, '…' ),
			'startDate'           => $event['starts_at'],
			'eventStatus'         => 'https://schema.org/EventScheduled',
			'eventAttendanceMode' => 'online' === $event['event_type'] ? 'https://schema.org/OnlineEventAttendanceMode' : 'https://schema.org/OfflineEventAttendanceMode',
			'url'                 => get_permalink(),
		);
		if ( ! empty( $event['ends_at'] ) ) {
			$data['endDate'] = $event['ends_at'];
		}
		if ( ! empty( $event['image_url'] ) || ! empty( $event['cover_url'] ) ) {
			$data['image'] = array( ! empty( $event['image_url'] ) ? $event['image_url'] : $event['cover_url'] );
		}
		if ( 'online' === $event['event_type'] ) {
			$data['location'] = array(
				'@type' => 'VirtualLocation',
				'url'   => $event['url'],
			);
		} else {
			$address          = array_filter(
				array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => $event['address'] ?? null,
					'addressLocality' => $event['city'] ?? null,
					'postalCode'      => $event['postal_code'] ?? null,
					'addressCountry'  => $event['country'] ?? null,
				)
			);
			$data['location'] = array_filter(
				array(
					'@type'   => 'Place',
					'name'    => $event['venue_name'] ?? null,
					'address' => count( $address ) > 1 ? $address : null,
				)
			);
		}
		$offers = array();
		foreach ( $event['tickets'] as $ticket ) {
			$offers[] = array(
				'@type'         => 'Offer',
				'name'          => $ticket['name'],
				'price'         => number_format( ( (int) $ticket['price'] ) / 100, 2, '.', '' ),
				'priceCurrency' => strtoupper( $ticket['currency'] ),
				'availability'  => ! empty( $ticket['sold_out'] ) ? 'https://schema.org/SoldOut' : ( ! empty( $ticket['on_sale'] ) ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock' ),
				'url'           => $event['url'],
			);
		}
		if ( $offers ) {
			$data['offers'] = $offers;
		}
		$organizer = Smappo_Event_Management_Api::events()['organizer'];
		if ( ! empty( $organizer['name'] ) ) {
			$data['organizer'] = array_filter(
				array(
					'@type' => 'Organization',
					'name'  => $organizer['name'],
					'url'   => $organizer['url'] ?? null,
				)
			);
		}
		// JSON_HEX_TAG writes «<» and «>» as \u003C and \u003E: nothing in the data can close the script tag.
		wp_print_inline_script_tag( wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ), array( 'type' => 'application/ld+json' ) );
	}
}
