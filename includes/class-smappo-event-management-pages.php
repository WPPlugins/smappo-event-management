<?php
/**
 * A page on this site for each event («Crea una pagina per ogni evento»): kept in step with Smappo at every refresh.
 *
 * Each page is a post of the hidden type «smappo_event» whose content is [smappo_event code="…"]: the details, the
 * prices and the seats come from the latest copy of the events, so the page is never out of date. Pages of events no
 * longer on sale are removed. The organizer doesn't edit them: they change in Smappo.
 *
 * @package SmappoEventManagement
 */

defined( 'ABSPATH' ) || exit;

/**
 * Event pages.
 */
class Smappo_Event_Management_Pages {

	const TYPE = 'smappo_event';

	/**
	 * The post type, and how its pages are drawn by block themes and classic themes.
	 */
	public static function register() {
		$settings = smappo_event_management_settings();
		register_post_type(
			self::TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Smappo events', 'smappo-event-management' ),
					'singular_name' => __( 'Smappo event', 'smappo-event-management' ),
				),
				'public'              => (bool) $settings['event_pages'],
				'publicly_queryable'  => (bool) $settings['event_pages'],
				'exclude_from_search' => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'supports'            => array( 'title' ),
				/* translators: the address of the events' pages on the site, e.g. example.com/events/concert-abc123. Lower case, no spaces. */
				'rewrite'             => array(
					'slug'       => _x( 'events', 'URL slug', 'smappo-event-management' ),
					'with_front' => false,
				),
			)
		);
		if ( function_exists( 'register_block_template' ) && ! empty( $settings['event_pages'] ) ) {
			register_block_template(
				'smappo-event-management//single-' . self::TYPE,
				array(
					'title'       => __( 'Smappo event', 'smappo-event-management' ),
					'description' => __( 'The page of an event sold with Smappo.', 'smappo-event-management' ),
					'content'     => '<!-- wp:template-part {"slug":"header","area":"header","tagName":"header"} /-->'
						. '<!-- wp:group {"tagName":"main","layout":{"type":"constrained","wideSize":"1120px","contentSize":"1120px"},"style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|60","left":"var:preset|spacing|50","right":"var:preset|spacing|50"}}}} -->'
						. '<main class="wp-block-group" style="padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--50)"><!-- wp:post-content {"layout":{"type":"default"}} /--></main>'
						. '<!-- /wp:group -->'
						. '<!-- wp:template-part {"slug":"footer","area":"footer","tagName":"footer"} /-->',
				)
			);
		}
		add_filter( 'template_include', array( __CLASS__, 'classic_template' ) );
	}

	/**
	 * Classic themes: the plugin's own page, between the theme's header and footer (no post date or author).
	 *
	 * @param string $template The theme's choice.
	 * @return string
	 */
	public static function classic_template( $template ) {
		if ( is_singular( self::TYPE ) && ! ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) ) {
			return SMAPPO_EVENT_MANAGEMENT_DIR . 'templates/single-event.php';
		}
		return $template;
	}

	/**
	 * The page of an event, if there is one.
	 *
	 * @param string $code Event code.
	 * @return string|null
	 */
	public static function url( $code ) {
		$posts = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'publish',
				'meta_key'       => '_smappo_code', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $code, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		return $posts ? get_permalink( $posts[0] ) : null;
	}

	/**
	 * One page per event on sale, none for the others. With event pages turned off, none at all.
	 *
	 * @param array $events Events from Smappo.
	 */
	public static function sync( $events ) {
		$settings = smappo_event_management_settings();
		$wanted   = array();
		if ( ! empty( $settings['event_pages'] ) ) {
			foreach ( $events as $event ) {
				if ( ! empty( $event['code'] ) ) {
					$wanted[ $event['code'] ] = $event;
				}
			}
		}
		$existing = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
			)
		);
		$changed  = false;
		foreach ( $existing as $post ) {
			$code = (string) get_post_meta( $post->ID, '_smappo_code', true );
			if ( ! isset( $wanted[ $code ] ) ) {
				wp_delete_post( $post->ID, true );
				continue;
			}
			$event = $wanted[ $code ];
			unset( $wanted[ $code ] );
			if ( $post->post_title !== $event['title'] ) {
				wp_update_post(
					array(
						'ID'         => $post->ID,
						'post_title' => $event['title'],
					)
				);
			}
		}
		foreach ( $wanted as $code => $event ) {
			$id = wp_insert_post(
				array(
					'post_type'    => self::TYPE,
					'post_status'  => 'publish',
					'post_title'   => $event['title'],
					'post_name'    => sanitize_title( $event['slug'] . '-' . $code ),
					'post_content' => '[smappo_event code="' . sanitize_key( $code ) . '"]',
				)
			);
			if ( $id && ! is_wp_error( $id ) ) {
				update_post_meta( $id, '_smappo_code', sanitize_key( $code ) );
				$changed = true;
			}
		}
		if ( $changed && ! get_option( 'smappo_event_management_rules' ) ) {
			// The first pages: their addresses start working.
			update_option( 'smappo_event_management_rules', 1, false );
			flush_rewrite_rules( false );
		}
	}
}
