<?php
/**
 * LINE Messaging API client.
 *
 * @package LinePostNotify
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const LINE_POST_NOTIFY_TEXT_LIMIT = 5000;

/**
 * Send a text message through the configured LINE destination.
 *
 * @return true|WP_Error
 */
function linePostNotifySendText( string $text ) {
	$targetType = (string) linePostNotifyGetSetting( 'targetType' );
	if ( $targetType === 'push' ) {
		$targetId = trim( (string) linePostNotifyGetSetting( 'targetId' ) );
		if ( $targetId === '' ) {
			return new WP_Error( 'missing_target', '推播模式需要填寫 User ID、Group ID 或 Room ID。' );
		}
		return linePostNotifySendTextToTarget( $text, $targetId );
	}

	return linePostNotifySendTextToTarget( $text, null );
}

/**
 * Push or broadcast a text message.
 *
 * @param string|null $targetId Messaging API recipient. Null means broadcast.
 * @return true|WP_Error
 */
function linePostNotifySendTextToTarget( string $text, ?string $targetId ) {
	$text = trim( $text );
	if ( $text === '' ) {
		return new WP_Error( 'empty_message', 'LINE 訊息內容是空的，無法送出。' );
	}

	$token = trim( (string) linePostNotifyGetSetting( 'channelAccessToken' ) );
	if ( $token === '' ) {
		return new WP_Error( 'missing_token', '尚未設定 LINE Channel Access Token。' );
	}

	$messages = linePostNotifySplitMessages( $text );
	if ( $targetId !== null && trim( $targetId ) !== '' ) {
		return linePostNotifyRequest(
			'https://api.line.me/v2/bot/message/push',
			$token,
			array(
				'to'       => trim( $targetId ),
				'messages' => $messages,
			)
		);
	}

	return linePostNotifyRequest(
		'https://api.line.me/v2/bot/message/broadcast',
		$token,
		array(
			'messages' => $messages,
		)
	);
}

/**
 * Split a long body into LINE text messages (max 5 per request).
 *
 * @return array<int, array{type:string,text:string}>
 */
function linePostNotifySplitMessages( string $text ): array {
	$chunks = array();
	$remaining = $text;
	while ( $remaining !== '' && count( $chunks ) < 5 ) {
		if ( mb_strlen( $remaining ) <= LINE_POST_NOTIFY_TEXT_LIMIT ) {
			$chunks[]   = array(
				'type' => 'text',
				'text' => $remaining,
			);
			$remaining  = '';
			break;
		}
		$slice    = mb_substr( $remaining, 0, LINE_POST_NOTIFY_TEXT_LIMIT );
		$breakAt  = mb_strrpos( $slice, "\n\n" );
		if ( $breakAt === false || $breakAt < 200 ) {
			$breakAt = mb_strrpos( $slice, "\n" );
		}
		if ( $breakAt === false || $breakAt < 100 ) {
			$breakAt = LINE_POST_NOTIFY_TEXT_LIMIT;
		}
		$chunks[]  = array(
			'type' => 'text',
			'text' => trim( mb_substr( $remaining, 0, $breakAt ) ),
		);
		$remaining = trim( mb_substr( $remaining, $breakAt ) );
	}
	if ( $remaining !== '' ) {
		error_log( 'LINE Post Notify: message truncated because it exceeded 5 LINE text bubbles.' );
	}
	return $chunks;
}

/**
 * POST JSON to the LINE Messaging API.
 *
 * @param array<string, mixed> $body Request body.
 * @return true|WP_Error
 */
function linePostNotifyRequest( string $url, string $token, array $body ) {
	$response = wp_remote_post(
		$url,
		array(
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( $body ),
		)
	);

	if ( is_wp_error( $response ) ) {
		error_log( 'LINE Post Notify: HTTP error talking to LINE: ' . $response->get_error_message() );
		return new WP_Error(
			'line_http',
			'無法連線到 LINE API：' . $response->get_error_message()
		);
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	$raw    = (string) wp_remote_retrieve_body( $response );
	if ( $status >= 200 && $status < 300 ) {
		return true;
	}

	$decoded = json_decode( $raw, true );
	$detail  = '';
	if ( is_array( $decoded ) ) {
		$detail = (string) ( $decoded['message'] ?? '' );
		if ( ! empty( $decoded['details'] ) && is_array( $decoded['details'] ) ) {
			$parts = array();
			foreach ( $decoded['details'] as $item ) {
				if ( is_array( $item ) && ! empty( $item['message'] ) ) {
					$parts[] = (string) $item['message'];
				}
			}
			if ( $parts !== array() ) {
				$detail .= ' (' . implode( '; ', $parts ) . ')';
			}
		}
	}
	if ( $detail === '' ) {
		$detail = $raw !== '' ? $raw : 'HTTP ' . $status;
	}

	error_log( 'LINE Post Notify: LINE API rejected the message with HTTP ' . $status . ': ' . $detail );
	return new WP_Error( 'line_api', 'LINE API 回傳錯誤：' . $detail );
}
