<?php
/**
 * The block editor script's dependencies (written by hand: the plugin has no build step).
 *
 * @package SmappoEventManagement
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
	'version'      => '1.0.0',
);
