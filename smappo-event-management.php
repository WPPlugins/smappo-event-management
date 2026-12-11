<?php
/**
 * Plugin Name:       Smappo Event Management
 * Plugin URI:        https://smappo.com/en/help/events-on-wordpress
 * Description:       Your Smappo events on your WordPress site: guests buy tickets without leaving the page.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Smappo
 * Author URI:        https://smappo.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smappo-event-management
 * Domain Path:       /languages
 *
 * @package SmappoEventManagement
 */

defined( 'ABSPATH' ) || exit;

define( 'SMAPPO_EVENT_MANAGEMENT_VERSION', '1.0.0' );
define( 'SMAPPO_EVENT_MANAGEMENT_FILE', __FILE__ );
define( 'SMAPPO_EVENT_MANAGEMENT_DIR', plugin_dir_path( __FILE__ ) );
define( 'SMAPPO_EVENT_MANAGEMENT_URL', plugin_dir_url( __FILE__ ) );

require_once SMAPPO_EVENT_MANAGEMENT_DIR . 'includes/class-smappo-event-management-api.php';
require_once SMAPPO_EVENT_MANAGEMENT_DIR . 'includes/class-smappo-event-management-format.php';
require_once SMAPPO_EVENT_MANAGEMENT_DIR . 'includes/class-smappo-event-management-render.php';
require_once SMAPPO_EVENT_MANAGEMENT_DIR . 'includes/class-smappo-event-management-pages.php';
require_once SMAPPO_EVENT_MANAGEMENT_DIR . 'includes/class-smappo-event-management-settings.php';

/**
 * Plugin settings, with their defaults.
 *
 * @return array
 */
function smappo_event_management_settings() {
	$defaults = array(
		'layout'       => 'grid',
		'count'        => 6,
		'button_color' => '#151713',
		'button_text'  => '',
		'purchase'     => 'overlay',
		'event_pages'  => true,
		'language'     => '',
	);
	$saved = get_option( 'smappo_event_management_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

/**
 * The languages the plugin and Smappo's checkout speak, as WordPress names them.
 *
 * @return array<string,string> Code => WordPress locale.
 */
function smappo_event_management_languages() {
	return array(
		'it' => 'it_IT',
		'en' => 'en_US',
		'fr' => 'fr_FR',
		'de' => 'de_DE',
		'es' => 'es_ES',
		'pt' => 'pt_PT',
	);
}

/**
 * The language visitors see the events in: the one chosen in Settings > Smappo Event Management, else the site's.
 * In the dashboard each user keeps their own language.
 *
 * @return string WordPress locale, e.g. it_IT.
 */
function smappo_event_management_locale() {
	$languages = smappo_event_management_languages();
	$chosen    = smappo_event_management_settings()['language'];
	if ( ! is_admin() && isset( $languages[ $chosen ] ) ) {
		return $languages[ $chosen ];
	}
	return determine_locale();
}

/**
 * The two letters Smappo's checkout understands, for the chosen or the site's language.
 *
 * @return string
 */
function smappo_event_management_lang() {
	return strtolower( substr( smappo_event_management_locale(), 0, 2 ) );
}

add_filter(
	'plugin_locale',
	static function ( $locale, $domain ) {
		return 'smappo-event-management' === $domain ? smappo_event_management_locale() : $locale;
	},
	10,
	2
);

add_action(
	'init',
	static function () {
		// The plugin's own translations, in the site's language or the one chosen in the settings (for visitors): a
		// language chosen there replaces whatever WordPress loaded for the site.
		$smappo_event_management_locale = smappo_event_management_locale();
		if ( $smappo_event_management_locale !== determine_locale() ) {
			unload_textdomain( 'smappo-event-management', true );
		}
		$smappo_event_management_file = plugin_dir_path( SMAPPO_EVENT_MANAGEMENT_FILE ) . 'languages/smappo-event-management-' . $smappo_event_management_locale . '.mo';
		if ( is_readable( $smappo_event_management_file ) ) {
			load_textdomain( 'smappo-event-management', $smappo_event_management_file, $smappo_event_management_locale );
		}
		Smappo_Event_Management_Pages::register();
		Smappo_Event_Management_Render::register();
	}
);

add_action( 'init', array( 'Smappo_Event_Management_Settings', 'register' ) );
add_action( 'init', array( 'Smappo_Event_Management_Settings', 'flush_if_needed' ), 20 );
add_action( 'admin_menu', array( 'Smappo_Event_Management_Settings', 'menu' ) );
add_action( 'admin_post_smappo_event_management_connect', array( 'Smappo_Event_Management_Settings', 'connect' ) );
add_action( 'admin_post_smappo_event_management_disconnect', array( 'Smappo_Event_Management_Settings', 'disconnect' ) );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( 'Smappo_Event_Management_Settings', 'action_links' ) );

// Events stay fresh by themselves: every five minutes, and right away when a visitor finds them older than that.
add_filter(
	'cron_schedules',
	static function ( $schedules ) {
		$schedules['smappo_event_management_five_minutes'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => 'Smappo Event Management',
		);
		return $schedules;
	}
);
add_action( 'smappo_event_management_refresh', array( 'Smappo_Event_Management_Api', 'refresh' ) );

register_activation_hook(
	__FILE__,
	static function () {
		if ( ! wp_next_scheduled( 'smappo_event_management_refresh' ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'smappo_event_management_five_minutes', 'smappo_event_management_refresh' );
		}
		Smappo_Event_Management_Pages::register();
		flush_rewrite_rules();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'smappo_event_management_refresh' );
		flush_rewrite_rules();
	}
);
