<?php
/**
 * Plugin Name: LINE Post Notify
 * Description: Summarize a published post into LINE-ready highlights and send it to a configured Official Account channel.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author: Roy
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: line-post-notify
 *
 * @package LinePostNotify
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LINE_POST_NOTIFY_VERSION', '1.0.0' );
define( 'LINE_POST_NOTIFY_FILE', __FILE__ );
define( 'LINE_POST_NOTIFY_DIR', plugin_dir_path( __FILE__ ) );
define( 'LINE_POST_NOTIFY_CRON_HOOK', 'line_post_notify_send' );

require_once LINE_POST_NOTIFY_DIR . 'includes/options.php';
require_once LINE_POST_NOTIFY_DIR . 'includes/chat-url.php';
require_once LINE_POST_NOTIFY_DIR . 'includes/summarizer.php';
require_once LINE_POST_NOTIFY_DIR . 'includes/line-client.php';
require_once LINE_POST_NOTIFY_DIR . 'includes/publisher.php';
require_once LINE_POST_NOTIFY_DIR . 'includes/webhook.php';
require_once LINE_POST_NOTIFY_DIR . 'includes/admin-settings.php';
require_once LINE_POST_NOTIFY_DIR . 'includes/admin-metabox.php';

register_activation_hook( __FILE__, 'linePostNotifyActivate' );
register_deactivation_hook( __FILE__, 'linePostNotifyDeactivate' );

/**
 * Activation is a no-op; settings must be filled before anything is sent.
 */
function linePostNotifyActivate(): void {
}

/**
 * Clear plugin cron events on deactivate.
 */
function linePostNotifyDeactivate(): void {
	wp_clear_scheduled_hook( LINE_POST_NOTIFY_CRON_HOOK );
}

add_action( 'plugins_loaded', 'linePostNotifyBoot' );

/**
 * Register runtime hooks after WordPress is ready.
 */
function linePostNotifyBoot(): void {
	add_action( 'transition_post_status', 'linePostNotifyOnStatusChange', 20, 3 );
	add_action( 'set_object_terms', 'linePostNotifyOnTermsAssigned', 20, 4 );
	add_action( LINE_POST_NOTIFY_CRON_HOOK, 'linePostNotifyRunSend', 10, 1 );
	add_action( 'shutdown', 'linePostNotifyFlushQueue' );
	add_action( 'admin_menu', 'linePostNotifyRegisterSettingsPage' );
	add_action( 'admin_post_line_post_notify_save', 'linePostNotifyHandleSaveSettings' );
	add_action( 'admin_post_line_post_notify_test', 'linePostNotifyHandleTestSend' );
	add_action( 'admin_post_line_post_notify_preview', 'linePostNotifyHandlePreview' );
	add_action( 'admin_post_line_post_notify_parse_chat_url', 'linePostNotifyHandleParseChatUrl' );
	add_action( 'admin_post_line_post_notify_test_push', 'linePostNotifyHandleTestPush' );
	add_action( 'admin_post_line_post_notify_test_ai', 'linePostNotifyHandleTestAi' );
	add_action( 'add_meta_boxes', 'linePostNotifyRegisterMetabox' );
	add_action( 'save_post_post', 'linePostNotifySaveMetabox', 10, 2 );
	add_action( 'admin_post_line_post_notify_resend', 'linePostNotifyHandleResend' );
	add_action( 'rest_api_init', 'linePostNotifyRegisterWebhook' );
	add_filter( 'plugin_action_links_' . plugin_basename( LINE_POST_NOTIFY_FILE ), 'linePostNotifyActionLinks' );
	add_action( 'admin_notices', 'linePostNotifyAdminNotice' );
}

/**
 * Add a Settings shortcut on the plugins screen.
 *
 * @param array<int, string> $links Existing action links.
 * @return array<int, string>
 */
function linePostNotifyActionLinks( array $links ): array {
	$url     = admin_url( 'options-general.php?page=line-post-notify' );
	$links[] = '<a href="' . esc_url( $url ) . '">設定</a>';
	return $links;
}

/**
 * Remind admins to finish LINE credentials.
 */
function linePostNotifyAdminNotice(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( trim( (string) linePostNotifyGetSetting( 'channelAccessToken' ) ) !== '' ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen && $screen->id === 'settings_page_line-post-notify' ) {
		return;
	}
	$url = admin_url( 'options-general.php?page=line-post-notify' );
	echo '<div class="notice notice-warning"><p><strong>LINE 發文通知：</strong>外掛已啟用，請到 <a href="' . esc_url( $url ) . '">設定 → LINE 發文通知</a> 填入 Channel Access Token，發佈台股盤後文章才會送到 LINE。</p></div>';
}
