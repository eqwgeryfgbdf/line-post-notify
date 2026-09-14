<?php
/**
 * Plugin settings helpers.
 *
 * @package LinePostNotify
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const LINE_POST_NOTIFY_OPTION = 'line_post_notify_settings';

/**
 * Default settings used when an option is missing.
 *
 * @return array<string, mixed>
 */
function linePostNotifyDefaultSettings(): array {
	return array(
		'enabled'             => '1',
		'channelAccessToken'  => '',
		'channelSecret'       => '',
		'targetType'          => 'broadcast',
		'targetId'            => '',
		'categorySlugs'       => 'stock-views',
		'sendOnUpdate'        => '',
		'aiEnabled'           => '',
		'aiBaseUrl'           => 'https://api.openai.com/v1',
		'aiApiKey'            => '',
		'aiModel'             => 'gpt-4o-mini',
		'disclaimer'          => '⚠️ 本文僅供市場新聞整理，不構成投資建議。',
		'extraPrompt'         => '',
		'lastWebhookSources'  => array(),
		'lastWebhookAt'       => '',
		'lastWebhookDebug'    => array(),
		'lastParsedChatId'    => '',
		'lastTestResult'      => '',
		'lastPreview'         => '',
		'lastAiTestResult'    => '',
	);
}

/**
 * Return merged plugin settings.
 *
 * @return array<string, mixed>
 */
function linePostNotifyGetSettings(): array {
	$stored = get_option( LINE_POST_NOTIFY_OPTION, array() );
	if ( ! is_array( $stored ) ) {
		error_log( 'LINE Post Notify: stored settings are not an array; using defaults.' );
		$stored = array();
	}
	return array_merge( linePostNotifyDefaultSettings(), $stored );
}

/**
 * Persist settings without autoloading secrets on every request.
 *
 * @param array<string, mixed> $settings Sanitized settings.
 * @return bool
 */
function linePostNotifySaveSettings( array $settings ): bool {
	$updated = update_option( LINE_POST_NOTIFY_OPTION, $settings, false );
	if ( false === $updated && get_option( LINE_POST_NOTIFY_OPTION ) !== $settings ) {
		error_log( 'LINE Post Notify: failed to save settings.' );
		return false;
	}
	return true;
}

/**
 * One setting value with a default fallback.
 *
 * @param string $key Setting key.
 * @return mixed
 */
function linePostNotifyGetSetting( string $key ) {
	$settings = linePostNotifyGetSettings();
	if ( ! array_key_exists( $key, $settings ) ) {
		$defaults = linePostNotifyDefaultSettings();
		return $defaults[ $key ] ?? '';
	}
	return $settings[ $key ];
}

/**
 * Category slugs that should trigger a LINE send.
 *
 * An empty list means every post type=post is eligible.
 *
 * @return array<int, string>
 */
function linePostNotifyCategorySlugs(): array {
	$raw = (string) linePostNotifyGetSetting( 'categorySlugs' );
	$parts = preg_split( '/[\s,]+/', $raw ) ?: array();
	$slugs = array();
	foreach ( $parts as $part ) {
		$slug = sanitize_title( $part );
		if ( $slug !== '' ) {
			$slugs[] = $slug;
		}
	}
	return array_values( array_unique( $slugs ) );
}

/**
 * Whether this post is in an allowed category (or no filter is set).
 */
function linePostNotifyPostMatchesFilter( int $postId ): bool {
	$slugs = linePostNotifyCategorySlugs();
	if ( $slugs === array() ) {
		return true;
	}
	foreach ( $slugs as $slug ) {
		if ( has_term( $slug, 'category', $postId ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Recent send log, newest first.
 *
 * @return array<int, array<string, mixed>>
 */
function linePostNotifyGetLog(): array {
	$log = get_option( 'line_post_notify_log', array() );
	return is_array( $log ) ? $log : array();
}

/**
 * Append a compact send log entry.
 *
 * @param array<string, mixed> $entry Log row.
 */
function linePostNotifyAppendLog( array $entry ): void {
	$log = linePostNotifyGetLog();
	array_unshift( $log, $entry );
	$updated = update_option( 'line_post_notify_log', array_slice( $log, 0, 30 ), false );
	if ( false === $updated && linePostNotifyGetLog() === array() ) {
		error_log( 'LINE Post Notify: failed to write activity log.' );
	}
}
