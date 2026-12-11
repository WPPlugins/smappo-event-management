<?php
/**
 * Settings > Smappo Event Management: the connection code, and how the events look on the site.
 *
 * @package SmappoEventManagement
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
class Smappo_Event_Management_Settings {

	const PAGE = 'smappo-event-management';

	/**
	 * The display settings, saved through the Settings API.
	 */
	public static function register() {
		register_setting(
			'smappo_event_management',
			'smappo_event_management_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
			)
		);
		add_action( 'update_option_smappo_event_management_settings', array( __CLASS__, 'changed' ), 10, 2 );
		add_action( 'add_option_smappo_event_management_settings', array( __CLASS__, 'changed' ), 10, 0 );
	}

	/**
	 * Only known values.
	 *
	 * @param mixed $input Posted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$color = isset( $input['button_color'] ) ? sanitize_hex_color( $input['button_color'] ) : '';
		return array(
			'layout'       => ( isset( $input['layout'] ) && 'list' === $input['layout'] ) ? 'list' : 'grid',
			'count'        => isset( $input['count'] ) ? max( 1, min( 50, absint( $input['count'] ) ) ) : 6,
			'button_color' => $color ? $color : '#151713',
			'button_text'  => isset( $input['button_text'] ) ? sanitize_text_field( wp_unslash( $input['button_text'] ) ) : '',
			'purchase'     => ( isset( $input['purchase'] ) && 'smappo' === $input['purchase'] ) ? 'smappo' : 'overlay',
			'event_pages'  => ! empty( $input['event_pages'] ),
			'language'     => ( isset( $input['language'] ) && is_string( $input['language'] ) && isset( smappo_event_management_languages()[ $input['language'] ] ) ) ? $input['language'] : '',
		);
	}

	/**
	 * Event pages turned on or off: their addresses and the pages themselves follow.
	 *
	 * @param mixed $old Previous value.
	 * @param mixed $new New value.
	 */
	public static function changed( $old = array(), $new = array() ) {
		$before = is_array( $old ) && ! empty( $old['event_pages'] );
		$after  = is_array( $new ) && ! empty( $new['event_pages'] );
		if ( $before !== $after || ! func_num_args() ) {
			update_option( 'smappo_event_management_flush', 1, false );
		}
	}

	/**
	 * After a change of the event pages setting: addresses and pages again, once.
	 */
	public static function flush_if_needed() {
		if ( get_option( 'smappo_event_management_flush' ) ) {
			delete_option( 'smappo_event_management_flush' );
			delete_option( 'smappo_event_management_rules' );
			Smappo_Event_Management_Pages::sync( Smappo_Event_Management_Api::events()['events'] );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Under Settings.
	 */
	public static function menu() {
		$hook = add_options_page( 'Smappo Event Management', 'Smappo Event Management', 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
		add_action(
			'admin_print_styles-' . $hook,
			static function () {
				wp_enqueue_style( 'wp-color-picker' );
				wp_enqueue_style( 'smappo-event-management-admin', SMAPPO_EVENT_MANAGEMENT_URL . 'assets/admin.css', array(), SMAPPO_EVENT_MANAGEMENT_VERSION );
			}
		);
		add_action(
			'admin_print_scripts-' . $hook,
			static function () {
				wp_enqueue_script( 'smappo-event-management-admin', SMAPPO_EVENT_MANAGEMENT_URL . 'assets/admin.js', array( 'wp-color-picker' ), SMAPPO_EVENT_MANAGEMENT_VERSION, true );
			}
		);
	}

	/**
	 * «Settings» next to the plugin in the plugin list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'smappo-event-management' ) . '</a>' );
		return $links;
	}

	/**
	 * A message for the next page load.
	 *
	 * @param string $type    success|error.
	 * @param string $message Text.
	 */
	private static function notice( $type, $message ) {
		set_transient(
			'smappo_event_management_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Back to the settings page.
	 */
	private static function back() {
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * «Collega».
	 */
	public static function connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'smappo-event-management' ) );
		}
		check_admin_referer( 'smappo_event_management_connect' );
		$code = isset( $_POST['smappo_event_management_code'] ) ? strtoupper( preg_replace( '/\s+/', '', sanitize_text_field( wp_unslash( $_POST['smappo_event_management_code'] ) ) ) ) : '';
		if ( ! preg_match( '/^SMP(-[A-Z0-9]{4}){4}$/', $code ) ) {
			self::notice( 'error', __( 'This code doesn\'t look right. Copy it again from Smappo: Site & Social > WordPress plugin.', 'smappo-event-management' ) );
			self::back();
		}
		$result = Smappo_Event_Management_Api::connect( $code );
		if ( $result['ok'] ) {
			$found = sprintf(
				/* translators: %d: number of upcoming events. */
				_n( '%d event found.', '%d events found.', $result['events'], 'smappo-event-management' ),
				$result['events']
			);
			$message = '' !== $result['organizer']
				/* translators: %s: the organizer's name on Smappo. */
				? sprintf( __( 'Connected to the Smappo account of %s.', 'smappo-event-management' ), $result['organizer'] )
				: __( 'Connected to your Smappo account.', 'smappo-event-management' );
			self::notice( 'success', $message . ' ' . $found );
		} else {
			$errors = array(
				'invalid'    => __( 'This code doesn\'t work. Check it in Smappo: Site & Social > WordPress plugin.', 'smappo-event-management' ),
				'other_site' => __( 'This code is already connected to another site. Create a new code in Smappo and paste it here.', 'smappo-event-management' ),
				'busy'       => __( 'Too many tries. Wait a few minutes and try again.', 'smappo-event-management' ),
				'unreachable' => __( 'Smappo isn\'t answering right now. Try again in a few minutes.', 'smappo-event-management' ),
			);
			self::notice( 'error', $errors[ $result['error'] ] );
		}
		self::back();
	}

	/**
	 * «Scollega».
	 */
	public static function disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'smappo-event-management' ) );
		}
		check_admin_referer( 'smappo_event_management_disconnect' );
		Smappo_Event_Management_Api::disconnect();
		self::notice( 'success', __( 'Disconnected. Your events no longer show on this site.', 'smappo-event-management' ) );
		self::back();
	}

	/**
	 * The page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings   = smappo_event_management_settings();
		$connection = Smappo_Event_Management_Api::connection();
		$connected  = ! empty( $connection['code'] );
		$notice     = get_transient( 'smappo_event_management_notice_' . get_current_user_id() );
		delete_transient( 'smappo_event_management_notice_' . get_current_user_id() );
		$data = $connected ? Smappo_Event_Management_Api::events() : null;
		?>
		<div class="wrap smappo-event-management-admin">
			<h1>Smappo Event Management</h1>
			<?php if ( is_array( $notice ) ) : ?>
				<div class="notice notice-<?php echo 'success' === $notice['type'] ? 'success' : 'error'; ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>

			<div class="smappo-event-management-card">
				<h2><?php esc_html_e( 'Connection', 'smappo-event-management' ); ?></h2>
				<?php if ( $connected ) : ?>
					<p class="smappo-event-management-status">
						<span class="smappo-event-management-dot" aria-hidden="true"></span>
						<?php
						if ( $data && ! empty( $data['revoked'] ) ) {
							esc_html_e( 'The code no longer works: it was replaced or removed in Smappo. Paste the new code.', 'smappo-event-management' );
						} elseif ( $data && $data['updated_at'] ) {
							/* translators: %s: time since the last update, e.g. «2 minutes». */
							echo esc_html( sprintf( __( 'Connected · events updated %s ago', 'smappo-event-management' ), human_time_diff( $data['updated_at'] ) ) );
						} else {
							esc_html_e( 'Connected', 'smappo-event-management' );
						}
						?>
					</p>
					<?php if ( ! empty( $connection['organizer'] ) ) : ?>
						<p class="description">
							<?php
							/* translators: %s: the organizer's name on Smappo. */
							echo esc_html( sprintf( __( 'Smappo account: %s', 'smappo-event-management' ), $connection['organizer'] ) );
							?>
						</p>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="smappo_event_management_disconnect">
						<?php wp_nonce_field( 'smappo_event_management_disconnect' ); ?>
						<?php submit_button( __( 'Disconnect', 'smappo-event-management' ), 'secondary', 'submit', false ); ?>
					</form>
				<?php endif; ?>
				<?php if ( ! $connected || ( $data && ! empty( $data['revoked'] ) ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="smappo-event-management-connect">
						<input type="hidden" name="action" value="smappo_event_management_connect">
						<?php wp_nonce_field( 'smappo_event_management_connect' ); ?>
						<label for="smappo_event_management_code"><?php esc_html_e( 'Connection code', 'smappo-event-management' ); ?></label>
						<div class="smappo-event-management-connect-row">
							<input type="text" id="smappo_event_management_code" name="smappo_event_management_code" class="regular-text code" autocomplete="off" spellcheck="false" placeholder="SMP-XXXX-XXXX-XXXX-XXXX" required>
							<?php submit_button( __( 'Connect', 'smappo-event-management' ), 'primary', 'submit', false ); ?>
						</div>
						<p class="description"><?php esc_html_e( 'You find it in Smappo: Site & Social > WordPress plugin.', 'smappo-event-management' ); ?></p>
					</form>
				<?php endif; ?>
			</div>

			<form method="post" action="options.php" class="smappo-event-management-card">
				<?php settings_fields( 'smappo_event_management' ); ?>
				<h2><?php esc_html_e( 'Show the events', 'smappo-event-management' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Where', 'smappo-event-management' ); ?></th>
						<td>
							<p>
								<?php
								echo wp_kses(
									sprintf(
										/* translators: 1: the block's name, 2: the shortcode. */
										__( 'Add the %1$s block to a page, or the shortcode %2$s.', 'smappo-event-management' ),
										'<strong>' . esc_html__( 'Smappo Events', 'smappo-event-management' ) . '</strong>',
										'<code>[smappo_events]</code>'
									),
									array(
										'strong' => array(),
										'code'   => array(),
									)
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Look', 'smappo-event-management' ); ?></th>
						<td>
							<fieldset class="smappo-event-management-choices">
								<label><input type="radio" name="smappo_event_management_settings[layout]" value="grid" <?php checked( $settings['layout'], 'grid' ); ?>> <?php esc_html_e( 'Grid', 'smappo-event-management' ); ?></label>
								<label><input type="radio" name="smappo_event_management_settings[layout]" value="list" <?php checked( $settings['layout'], 'list' ); ?>> <?php esc_html_e( 'List', 'smappo-event-management' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="smappo_event_management_count"><?php esc_html_e( 'Events to show', 'smappo-event-management' ); ?></label></th>
						<td><input type="number" min="1" max="50" id="smappo_event_management_count" name="smappo_event_management_settings[count]" value="<?php echo esc_attr( $settings['count'] ); ?>" class="small-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="smappo_event_management_color"><?php esc_html_e( 'Button colour', 'smappo-event-management' ); ?></label></th>
						<td><input type="text" id="smappo_event_management_color" name="smappo_event_management_settings[button_color]" value="<?php echo esc_attr( $settings['button_color'] ); ?>" class="smappo-event-management-color" data-default-color="#151713"></td>
					</tr>
					<tr>
						<th scope="row"><label for="smappo_event_management_text"><?php esc_html_e( 'Button text', 'smappo-event-management' ); ?></label></th>
						<td>
							<input type="text" id="smappo_event_management_text" name="smappo_event_management_settings[button_text]" value="<?php echo esc_attr( $settings['button_text'] ); ?>" placeholder="<?php esc_attr_e( 'Get your ticket', 'smappo-event-management' ); ?>" class="regular-text">
							<p class="description"><?php esc_html_e( 'For free events the button says «Register».', 'smappo-event-management' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Purchase', 'smappo-event-management' ); ?></th>
						<td>
							<fieldset class="smappo-event-management-choices">
								<label><input type="radio" name="smappo_event_management_settings[purchase]" value="overlay" <?php checked( $settings['purchase'], 'overlay' ); ?>> <?php esc_html_e( 'On the page, over your site', 'smappo-event-management' ); ?></label>
								<label><input type="radio" name="smappo_event_management_settings[purchase]" value="smappo" <?php checked( $settings['purchase'], 'smappo' ); ?>> <?php esc_html_e( 'On smappo.com', 'smappo-event-management' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="smappo_event_management_language"><?php esc_html_e( 'Language', 'smappo-event-management' ); ?></label></th>
						<td>
							<select id="smappo_event_management_language" name="smappo_event_management_settings[language]">
								<option value="" <?php selected( $settings['language'], '' ); ?>><?php esc_html_e( 'As the site', 'smappo-event-management' ); ?></option>
								<?php
								$smappo_event_management_names = array(
									'it' => 'Italiano',
									'en' => 'English',
									'fr' => 'Français',
									'de' => 'Deutsch',
									'es' => 'Español',
									'pt' => 'Português',
								);
								foreach ( $smappo_event_management_names as $smappo_event_management_code => $smappo_event_management_name ) :
									?>
									<option value="<?php echo esc_attr( $smappo_event_management_code ); ?>" <?php selected( $settings['language'], $smappo_event_management_code ); ?>><?php echo esc_html( $smappo_event_management_name ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'The language of your events on the site and of the window where guests buy.', 'smappo-event-management' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Event pages', 'smappo-event-management' ); ?></th>
						<td>
							<label><input type="checkbox" name="smappo_event_management_settings[event_pages]" value="1" <?php checked( ! empty( $settings['event_pages'] ) ); ?>> <?php esc_html_e( 'Create a page for each event', 'smappo-event-management' ); ?></label>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save changes', 'smappo-event-management' ) ); ?>
			</form>
		</div>
		<?php
	}
}
