<?php
/**
 * Parse LINE Business chat URLs into candidate Messaging API IDs.
 *
 * @package LinePostNotify
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extract a candidate group / room ID from a chat.line.biz URL.
 *
 * The URL chat segment is an internal LINE Business identifier. It sometimes
 * maps to a Messaging API group ID (C...) but cannot be relied on without a
 * successful push test or a webhook event.
 *
 * @return array{type:string,id:string,note:string}|WP_Error
 */
function linePostNotifyParseChatUrl( string $url ) {
	$url = trim( $url );
	if ( $url === '' ) {
		return new WP_Error( 'empty_url', '請貼上 chat.line.biz 的聊天室網址。' );
	}

	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
		return new WP_Error( 'invalid_url', '網址格式不正確。' );
	}

	$host = strtolower( (string) $parts['host'] );
	if ( $host !== 'chat.line.biz' ) {
		return new WP_Error( 'unsupported_host', '目前只支援 chat.line.biz 的聊天室網址。' );
	}

	$path = (string) ( $parts['path'] ?? '' );
	if ( ! preg_match( '#/chat/([^/]+)#', $path, $match ) ) {
		return new WP_Error( 'missing_chat_id', '網址中找不到 /chat/ 後面的聊天室 ID。' );
	}

	$chatSegment = (string) $match[1];
	$candidate   = linePostNotifyNormalizeChatSegment( $chatSegment );
	if ( is_wp_error( $candidate ) ) {
		return $candidate;
	}

	return array(
		'type' => $candidate['type'],
		'id'   => $candidate['id'],
		'note' => '這是從聊天室網址推測的 ID，仍需「測試推播」或 webhook 事件確認。',
	);
}

/**
 * Normalize a Messaging API source ID (C..., R..., U...).
 */
function linePostNotifyNormalizeSourceId( string $id ): string {
	$id = trim( $id );
	if ( $id === '' ) {
		return '';
	}
	$prefix = strtoupper( $id[0] );
	$suffix = strtolower( substr( $id, 1 ) );
	return $prefix . $suffix;
}

/**
 * Normalize the /chat/{segment} value into a Messaging API ID guess.
 *
 * @return array{type:string,id:string}|WP_Error
 */
function linePostNotifyNormalizeChatSegment( string $chatSegment ) {
	if ( preg_match( '/^(U[0-9a-f]{32})$/i', $chatSegment, $match ) ) {
		return array(
			'type' => 'user',
			'id'   => linePostNotifyNormalizeSourceId( $match[1] ),
		);
	}
	if ( preg_match( '/^(C[0-9a-f]{32})$/i', $chatSegment, $match ) ) {
		return array(
			'type' => 'group',
			'id'   => linePostNotifyNormalizeSourceId( $match[1] ),
		);
	}
	if ( preg_match( '/^(R[0-9a-f]{32})$/i', $chatSegment, $match ) ) {
		return array(
			'type' => 'room',
			'id'   => linePostNotifyNormalizeSourceId( $match[1] ),
		);
	}
	if ( preg_match( '/^2(C[0-9a-f]{32})$/i', $chatSegment, $match ) ) {
		return array(
			'type' => 'group',
			'id'   => linePostNotifyNormalizeSourceId( $match[1] ),
		);
	}
	if ( preg_match( '/^2(R[0-9a-f]{32})$/i', $chatSegment, $match ) ) {
		return array(
			'type' => 'room',
			'id'   => linePostNotifyNormalizeSourceId( $match[1] ),
		);
	}

	return new WP_Error(
		'unknown_chat_segment',
		'無法從這個聊天室網址推測 Messaging API 的 Group / Room ID，請改用 webhook 取得。'
	);
}
