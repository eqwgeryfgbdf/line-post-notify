<?php
/**
 * LINE webhook used to capture User / Group IDs for push targets.
 *
 * @package LinePostNotify
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the public webhook route LINE Developers console can call.
 */
function linePostNotifyRegisterWebhook(): void {
	register_rest_route(
		'line-post-notify/v1',
		'/webhook',
		array(
			'methods'             => 'POST',
			'callback'            => 'linePostNotifyHandleWebhook',
			'permission_callback' => '__return_true',
		)
	);
}

/**
 * Verify the LINE signature and remember recent source IDs.
 *
 * @param WP_REST_Request $request Incoming webhook request.
 * @return WP_REST_Response
 */
function linePostNotifyHandleWebhook( WP_REST_Request $request ): WP_REST_Response {
	$secret = trim( (string) linePostNotifyGetSetting( 'channelSecret' ) );
	if ( $secret === '' ) {
		error_log( 'LINE Post Notify: webhook received but Channel Secret is empty; refused.' );
		return new WP_REST_Response( array( 'error' => 'channel secret is not configured' ), 403 );
	}

	$rawBody   = $request->get_body();
	$signature = (string) $request->get_header( 'x-line-signature' );
	$expected  = base64_encode( hash_hmac( 'sha256', $rawBody, $secret, true ) );
	if ( $signature === '' || ! hash_equals( $expected, $signature ) ) {
		error_log( 'LINE Post Notify: webhook signature mismatch.' );
		return new WP_REST_Response( array( 'error' => 'invalid signature' ), 403 );
	}

	$payload = json_decode( $rawBody, true );
	if ( ! is_array( $payload ) ) {
		linePostNotifyRecordWebhookHit( array(), 0, 'body_not_json' );
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	$events = ( isset( $payload['events'] ) && is_array( $payload['events'] ) ) ? $payload['events'] : array();
	linePostNotifyRecordWebhookHit( $events, strlen( $rawBody ), (string) ( $payload['destination'] ?? '' ) );

	if ( $events === array() ) {
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	$settings = linePostNotifyGetSettings();
	$sources  = is_array( $settings['lastWebhookSources'] ) ? $settings['lastWebhookSources'] : array();

	foreach ( $events as $event ) {
		if ( ! is_array( $event ) || empty( $event['source'] ) || ! is_array( $event['source'] ) ) {
			continue;
		}
		$source     = $event['source'];
		$sourceType = (string) ( $source['type'] ?? '' );
		$eventType  = (string) ( $event['type'] ?? '' );
		$id         = '';
		if ( $sourceType === 'user' ) {
			$id = (string) ( $source['userId'] ?? '' );
		} elseif ( $sourceType === 'group' ) {
			$id = (string) ( $source['groupId'] ?? '' );
		} elseif ( $sourceType === 'room' ) {
			$id = (string) ( $source['roomId'] ?? '' );
		}
		if ( $id === '' ) {
			continue;
		}
		array_unshift(
			$sources,
			array(
				'time'      => current_time( 'mysql' ),
				'type'      => $sourceType,
				'eventType' => $eventType,
				'id'        => $id,
			)
		);
	}

	$unique = array();
	$seen   = array();
	foreach ( $sources as $row ) {
		if ( ! is_array( $row ) || empty( $row['id'] ) ) {
			continue;
		}
		$key = (string) $row['id'];
		if ( isset( $seen[ $key ] ) ) {
			continue;
		}
		$seen[ $key ] = true;
		$unique[]     = $row;
		if ( count( $unique ) >= 10 ) {
			break;
		}
	}

	$settings['lastWebhookSources'] = $unique;
	linePostNotifySaveSettings( $settings );

	return new WP_REST_Response( array( 'ok' => true ), 200 );
}

/**
 * Remember the latest verified webhook hit for diagnostics.
 *
 * @param array<int, mixed> $events LINE event objects.
 */
function linePostNotifyRecordWebhookHit( array $events, int $bodyLength, string $destination ): void {
	$types = array();
	foreach ( $events as $event ) {
		if ( is_array( $event ) && ! empty( $event['type'] ) ) {
			$types[] = (string) $event['type'];
		}
	}

	$settings                      = linePostNotifyGetSettings();
	$settings['lastWebhookAt']     = current_time( 'mysql' );
	$settings['lastWebhookDebug']  = array(
		'time'        => current_time( 'mysql' ),
		'eventCount'  => count( $events ),
		'eventTypes'  => $types,
		'destination' => $destination,
		'bodyLength'  => $bodyLength,
	);
	linePostNotifySaveSettings( $settings );
}
