<?php
/**
 * Per-post skip / resend metabox.
 *
 * @package LinePostNotify
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the LINE metabox on posts.
 */
function linePostNotifyRegisterMetabox(): void {
	add_meta_box(
		'line-post-notify',
		'LINE 發文通知',
		'linePostNotifyRenderMetabox',
		'post',
		'side',
		'default'
	);
}

/**
 * Render skip checkbox, last send status, and a resend button.
 */
function linePostNotifyRenderMetabox( WP_Post $post ): void {
	wp_nonce_field( 'line_post_notify_metabox', 'line_post_notify_metabox_nonce' );
	$skip    = get_post_meta( $post->ID, '_line_post_notify_skip', true ) === '1';
	$status  = (string) get_post_meta( $post->ID, '_line_post_notify_status', true );
	$sentAt  = (string) get_post_meta( $post->ID, '_line_post_notify_sent_at', true );
	$error   = (string) get_post_meta( $post->ID, '_line_post_notify_error', true );
	$message = (string) get_post_meta( $post->ID, '_line_post_notify_message', true );
	?>
	<p>
		<label>
			<input type="checkbox" name="line_post_notify_skip" value="1" <?php checked( $skip ); ?>>
			這篇不要送到 LINE
		</label>
	</p>
	<?php if ( $status !== '' ) : ?>
		<p>
			<strong>狀態：</strong> <?php echo esc_html( $status ); ?><br>
			<?php if ( $sentAt !== '' ) : ?>
				<strong>時間：</strong> <?php echo esc_html( $sentAt ); ?><br>
			<?php endif; ?>
			<?php if ( $error !== '' ) : ?>
				<span style="color:#d63638"><?php echo esc_html( $error ); ?></span>
			<?php endif; ?>
		</p>
	<?php endif; ?>
	<?php if ( $message !== '' ) : ?>
		<p><label for="line-post-notify-last">上次內容</label></p>
		<textarea id="line-post-notify-last" class="widefat" rows="8" readonly><?php echo esc_textarea( $message ); ?></textarea>
	<?php endif; ?>
	<?php if ( $post->post_status === 'publish' ) : ?>
		<p>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=line_post_notify_resend&post_id=' . (int) $post->ID ), 'line_post_notify_resend_' . $post->ID ) ); ?>">
				立即重送到 LINE
			</a>
		</p>
	<?php else : ?>
		<p class="description">發佈後會自動濃縮並推播（需先完成設定）。</p>
	<?php endif; ?>
	<?php
}

/**
 * Save the per-post skip flag.
 *
 * @param int     $postId Post ID.
 * @param WP_Post $post   Post object.
 */
function linePostNotifySaveMetabox( int $postId, $post ): void {
	if ( ! $post instanceof WP_Post ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! isset( $_POST['line_post_notify_metabox_nonce'] ) ) {
		return;
	}
	$nonce = sanitize_text_field( wp_unslash( (string) $_POST['line_post_notify_metabox_nonce'] ) );
	if ( ! wp_verify_nonce( $nonce, 'line_post_notify_metabox' ) ) {
		error_log( 'LINE Post Notify: metabox nonce failed for post ' . $postId );
		return;
	}
	if ( ! current_user_can( 'edit_post', $postId ) ) {
		error_log( 'LINE Post Notify: user cannot edit post ' . $postId . ' while saving metabox.' );
		return;
	}

	$skip = isset( $_POST['line_post_notify_skip'] ) ? '1' : '';
	if ( $skip === '1' ) {
		update_post_meta( $postId, '_line_post_notify_skip', '1' );
		return;
	}
	delete_post_meta( $postId, '_line_post_notify_skip' );
}

/**
 * Manual resend from the post editor.
 */
function linePostNotifyHandleResend(): void {
	$postId = isset( $_GET['post_id'] ) ? (int) $_GET['post_id'] : 0;
	if ( $postId <= 0 ) {
		wp_die( '缺少文章 ID，無法重送 LINE。' );
	}
	if ( ! current_user_can( 'edit_post', $postId ) ) {
		wp_die( '沒有權限重送這篇文章到 LINE。' );
	}
	check_admin_referer( 'line_post_notify_resend_' . $postId );

	$result = linePostNotifyRunSend( $postId, true );
	$query  = array( 'post' => $postId, 'action' => 'edit' );
	if ( is_wp_error( $result ) ) {
		$query['lpn_resend'] = 'error';
	} else {
		$query['lpn_resend'] = 'ok';
	}

	wp_safe_redirect( add_query_arg( $query, admin_url( 'post.php' ) ) );
	exit;
}

add_action(
	'admin_notices',
	static function (): void {
		if ( ! isset( $_GET['lpn_resend'] ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->base !== 'post' ) {
			return;
		}
		$status = sanitize_key( (string) wp_unslash( $_GET['lpn_resend'] ) );
		if ( $status === 'ok' ) {
			echo '<div class="notice notice-success is-dismissible"><p>已重送到 LINE。</p></div>';
			return;
		}
		$postId = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		$error  = $postId > 0 ? (string) get_post_meta( $postId, '_line_post_notify_error', true ) : '';
		echo '<div class="notice notice-error is-dismissible"><p>重送到 LINE 失敗' . ( $error !== '' ? '：' . esc_html( $error ) : '。' ) . '</p></div>';
	}
);
