<?php
/**
 * Remove plugin options on uninstall. Post meta is kept as a send history.
 *
 * @package LinePostNotify
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'line_post_notify_settings' );
delete_option( 'line_post_notify_log' );
