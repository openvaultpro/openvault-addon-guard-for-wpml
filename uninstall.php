<?php
/**
 * Removes the plugin's own options and scheduled checks. Never touches WPML.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'openvault_wag_state' );
delete_option( 'openvault_wag_settings' );
wp_clear_scheduled_hook( 'openvault_wag_check' );
wp_clear_scheduled_hook( 'openvault_wag_daily' );
