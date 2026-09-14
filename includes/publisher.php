<?php
/**
 * Queue and send LINE notifications when posts are published.
 *
 * @package LinePostNotify
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue a send when a post first becomes published.
 *
 * @param string  $newStatus New post status.
 * @param string  $oldStatus Previous post status.
 * @param WP_Post $post      Post object.
 */
function linePostNotifyOnStatusChange( string $newStatus, string $oldStatus, $post ): void {
	if ( ! $post instanceof WP_Post ) {
		return;
	}
	if ( $post->post_type !== 'post' ) {
		return;
	}
	if ( $newStatus !== 'publish' ) {
		return;
	}
	if ( $oldStatus === 'publish' && (string) linePostNotifyGetSetting( 'sendOnUpdate' ) !== '1' ) {
		return;
	}
	linePostNotifyQueueSend( (int) $post->ID );
}

/**
 * Queue a send when a matching category is attached after publish.
 *
 * @param int                  $objectId Object ID.
 * @param array<int, mixed>    $terms    Term slugs or IDs.
 * @param array<int, int>      $ttIds    Term taxonomy IDs.
 * @param string               $taxonomy Taxonomy name.
 */
function linePostNotifyOnTermsAssigned( $objectId, $terms, $ttIds, $taxonomy ): void {
	unset( $terms, $ttIds );
	$postId = (int) $objectId;
	if ( $taxonomy !== 'category' || $postId <= 0 ) {
		return;
	}
	$post = get_post( $postId );
	if ( ! $post instanceof WP_Post || $post->post_type !== 'post' || $post->post_status !== 'publish' ) {
		return;
	}
	if ( get_post_meta( $postId, '_line_post_notify_sent_at', true ) ) {
		return;
	}
	linePostNotifyQueueSend( $postId );
}

/**
 * Schedule a delayed send so categories and permalinks are ready.
 */
function linePostNotifyQueueSend( int $postId, bool $force = false ): void {
	if ( $postId <= 0 ) {
		error_log( 'LINE Post Notify: refused to queue an invalid post ID.' );
		return;
	}
	if ( (string) linePostNotifyGetSetting( 'enabled' ) !== '1' && ! $force ) {
		return;
	}
	if ( ! $force && trim( (string) linePostNotifyGetSetting( 'channelAccessToken' ) ) === '' ) {
		error_log( 'LINE Post Notify: skipped queue for post ' . $postId . ' because Channel Access Token is empty.' );
		return;
	}
	if ( ! $force && get_post_meta( $postId, '_line_post_notify_skip', true ) === '1' ) {
		return;
	}
	$lockKey = 'line_post_notify_queued_' . $postId;
	if ( ! $force && get_transient( $lockKey ) ) {
		return;
	}
	if ( ! $force && get_post_meta( $postId, '_line_post_notify_sent_at', true ) && (string) linePostNotifyGetSetting( 'sendOnUpdate' ) !== '1' ) {
		return;
	}

	$queued = set_transient( $lockKey, '1', 2 * MINUTE_IN_SECONDS );
	if ( false === $queued ) {
		error_log( 'LINE Post Notify: failed to set queue lock for post ' . $postId );
	}

	$GLOBALS['linePostNotifyPending']   = $GLOBALS['linePostNotifyPending'] ?? array();
	$GLOBALS['linePostNotifyPending'][] = $postId;

	$timestamp = time() + 20;
	$scheduled = wp_schedule_single_event( $timestamp, LINE_POST_NOTIFY_CRON_HOOK, array( $postId ) );
	if ( false === $scheduled && ! wp_next_scheduled( LINE_POST_NOTIFY_CRON_HOOK, array( $postId ) ) ) {
		error_log( 'LINE Post Notify: wp-cron would not schedule post ' . $postId . '; will send on shutdown.' );
	}
}

/**
 * Send queued posts after the publish request finishes.
 */
function linePostNotifyFlushQueue(): void {
	$pending = $GLOBALS['linePostNotifyPending'] ?? array();
	if ( ! is_array( $pending ) || $pending === array() ) {
		return;
	}
	$GLOBALS['linePostNotifyPending'] = array();
	foreach ( array_unique( array_map( 'intval', $pending ) ) as $postId ) {
		if ( $postId <= 0 ) {
			continue;
		}
		linePostNotifyRunSend( $postId );
	}
}

/**
 * Generate the summary and push it to LINE.
 *
 * @return true|WP_Error
 */
function linePostNotifyRunSend( int $postId, bool $force = false ) {
	$post = get_post( $postId );
	if ( ! $post instanceof WP_Post ) {
		return new WP_Error( 'missing_post', '找不到文章 ID ' . $postId . '。' );
	}
	if ( $post->post_type !== 'post' || $post->post_status !== 'publish' ) {
		return new WP_Error( 'not_published', '文章尚未發佈，略過 LINE 推播。' );
	}
	if ( ! $force && get_post_meta( $postId, '_line_post_notify_skip', true ) === '1' ) {
		return new WP_Error( 'skipped', '這篇文章已勾選略過 LINE 推播。' );
	}
	if ( ! linePostNotifyPostMatchesFilter( $postId ) ) {
		return new WP_Error( 'filtered', '文章分類不在 LINE 推播範圍內。' );
	}
	if ( ! $force && get_post_meta( $postId, '_line_post_notify_sent_at', true ) && (string) linePostNotifyGetSetting( 'sendOnUpdate' ) !== '1' ) {
		return new WP_Error( 'already_sent', '這篇文章已經推播過 LINE。' );
	}

	$sendingKey = 'line_post_notify_sending_' . $postId;
	if ( get_transient( $sendingKey ) ) {
		return new WP_Error( 'in_progress', '這篇文章正在推播中。' );
	}
	if ( false === set_transient( $sendingKey, '1', 2 * MINUTE_IN_SECONDS ) ) {
		error_log( 'LINE Post Notify: failed to set sending lock for post ' . $postId );
	}

	try {
		$summary = linePostNotifySummarizePost( $post );
		if ( is_wp_error( $summary ) ) {
			linePostNotifyStoreResult( $postId, 'error', '', $summary->get_error_message() );
			return $summary;
		}

		$sent = linePostNotifySendText( $summary );
		if ( is_wp_error( $sent ) ) {
			linePostNotifyStoreResult( $postId, 'error', $summary, $sent->get_error_message() );
			return $sent;
		}

		linePostNotifyStoreResult( $postId, 'sent', $summary, '' );
		delete_transient( 'line_post_notify_queued_' . $postId );
		return true;
	} finally {
		delete_transient( $sendingKey );
	}
}

/**
 * Persist send outcome on the post and in the activity log.
 */
function linePostNotifyStoreResult( int $postId, string $status, string $message, string $error ): void {
	$now = current_time( 'mysql' );
	update_post_meta( $postId, '_line_post_notify_status', $status );
	update_post_meta( $postId, '_line_post_notify_message', $message );
	update_post_meta( $postId, '_line_post_notify_error', $error );
	if ( $status === 'sent' ) {
		update_post_meta( $postId, '_line_post_notify_sent_at', $now );
	}

	linePostNotifyAppendLog(
		array(
			'time'    => $now,
			'postId'  => $postId,
			'title'   => get_the_title( $postId ),
			'status'  => $status,
			'error'   => $error,
		)
	);

	if ( $error !== '' ) {
		error_log( 'LINE Post Notify: post ' . $postId . ' status=' . $status . ' error=' . $error );
	}
}
