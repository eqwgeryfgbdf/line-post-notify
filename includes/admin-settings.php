<?php
/**
 * Settings screen under Settings → LINE 發文通知.
 *
 * @package LinePostNotify
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the plugin settings page.
 */
function linePostNotifyRegisterSettingsPage(): void {
	add_options_page(
		'LINE 發文通知',
		'LINE 發文通知',
		'manage_options',
		'line-post-notify',
		'linePostNotifyRenderSettingsPage'
	);
}

/**
 * Render the settings form, logs, and captured LINE source IDs.
 */
function linePostNotifyRenderSettingsPage(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( '沒有權限管理 LINE 發文通知。' );
	}

	$settings = linePostNotifyGetSettings();
	$notice   = isset( $_GET['lpn'] ) ? sanitize_key( (string) wp_unslash( $_GET['lpn'] ) ) : '';
	$webhook  = rest_url( 'line-post-notify/v1/webhook' );
	$log      = linePostNotifyGetLog();
	$sources  = is_array( $settings['lastWebhookSources'] ) ? $settings['lastWebhookSources'] : array();
	$preview  = (string) ( $settings['lastPreview'] ?? '' );
	$test     = (string) ( $settings['lastTestResult'] ?? '' );
	$lastWebhookAt = (string) ( $settings['lastWebhookAt'] ?? '' );
	$parsedChatId  = (string) ( $settings['lastParsedChatId'] ?? '' );
	$aiTest        = (string) ( $settings['lastAiTestResult'] ?? '' );
	$webhookDebug  = is_array( $settings['lastWebhookDebug'] ?? null ) ? $settings['lastWebhookDebug'] : array();
	$eventCount    = isset( $webhookDebug['eventCount'] ) ? (int) $webhookDebug['eventCount'] : -1;
	?>
	<div class="wrap" style="max-width:920px">
		<h1>LINE 發文通知</h1>
		<p>發佈符合分類的文章後，會先濃縮成快速重點，再推到 LINE 官方帳號。LINE Notify 已停用，這裡使用 Messaging API。</p>

		<?php if ( $notice === 'saved' ) : ?>
			<div class="notice notice-success is-dismissible"><p>設定已儲存。</p></div>
		<?php elseif ( $notice === 'save_failed' ) : ?>
			<div class="notice notice-error"><p>設定儲存失敗，請查看錯誤紀錄。</p></div>
		<?php elseif ( $notice === 'tested' ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $test !== '' ? $test : '測試訊息已送出。' ); ?></p></div>
		<?php elseif ( $notice === 'test_failed' ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $test !== '' ? $test : '測試訊息送出失敗。' ); ?></p></div>
		<?php elseif ( $notice === 'previewed' ) : ?>
			<div class="notice notice-success is-dismissible"><p>已用最新符合分類的文章產生預覽。</p></div>
		<?php elseif ( $notice === 'preview_failed' ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $preview !== '' ? $preview : '預覽失敗。' ); ?></p></div>
		<?php elseif ( $notice === 'parsed' ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $test !== '' ? $test : '已從聊天室網址解析候選 ID。' ); ?></p></div>
		<?php elseif ( $notice === 'parse_failed' ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $test !== '' ? $test : '無法解析聊天室網址。' ); ?></p></div>
		<?php elseif ( $notice === 'push_tested' ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $test !== '' ? $test : '群組推播測試成功。' ); ?></p></div>
		<?php elseif ( $notice === 'push_failed' ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $test !== '' ? $test : '群組推播測試失敗。' ); ?></p></div>
		<?php elseif ( $notice === 'ai_tested' ) : ?>
			<div class="notice notice-success is-dismissible"><p>AI 測試成功，摘要如下（尚未送到 LINE）。</p></div>
		<?php elseif ( $notice === 'ai_failed' ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $aiTest !== '' ? $aiTest : 'AI 測試失敗。' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="line_post_notify_save">
			<?php wp_nonce_field( 'line_post_notify_save' ); ?>

			<h2 class="title">LINE 頻道</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">啟用自動推播</th>
					<td>
						<label>
							<input type="checkbox" name="enabled" value="1" <?php checked( $settings['enabled'], '1' ); ?>>
							發佈文章時自動送到 LINE
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="channelAccessToken">Channel Access Token</label></th>
					<td>
						<input type="password" class="large-text" id="channelAccessToken" name="channelAccessToken" value="<?php echo esc_attr( (string) $settings['channelAccessToken'] ); ?>" autocomplete="off">
						<p class="description">LINE Developers → Messaging API → Channel access token。</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="channelSecret">Channel Secret</label></th>
					<td>
						<input type="password" class="large-text" id="channelSecret" name="channelSecret" value="<?php echo esc_attr( (string) $settings['channelSecret'] ); ?>" autocomplete="off">
						<p class="description">用來驗證 webhook 簽名，才能安全取得群組 / 使用者 ID。</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="targetType">發送對象</label></th>
					<td>
						<select id="targetType" name="targetType">
							<option value="broadcast" <?php selected( $settings['targetType'], 'broadcast' ); ?>>廣播給所有好友（Broadcast）</option>
							<option value="push" <?php selected( $settings['targetType'], 'push' ); ?>>指定 User / Group / Room ID</option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="targetId">對象 ID</label></th>
					<td>
						<input type="text" class="regular-text" id="targetId" name="targetId" value="<?php echo esc_attr( (string) $settings['targetId'] ); ?>" placeholder="U... / C... / R...">
						<p class="description">Broadcast 可留空。Push 請填使用者、群組或聊天室 ID。</p>
					</td>
				</tr>
				<tr>
					<th scope="row">Webhook URL</th>
					<td>
						<code><?php echo esc_html( $webhook ); ?></code>
						<p class="description">貼到 LINE Developers → Messaging API → Webhook URL，按 Verify 成功後再開啟 Use webhook。</p>
						<?php if ( $lastWebhookAt !== '' ) : ?>
							<p class="description">最近一次 webhook 連線：<strong><?php echo esc_html( $lastWebhookAt ); ?></strong>
							<?php if ( $eventCount === 0 ) : ?>
								（這次是 Verify，沒有群組訊息）
							<?php elseif ( $eventCount > 0 ) : ?>
								（收到 <?php echo (int) $eventCount; ?> 個事件：<?php echo esc_html( implode( ', ', (array) ( $webhookDebug['eventTypes'] ?? array() ) ) ); ?>）
							<?php endif; ?>
							</p>
						<?php else : ?>
							<p class="description" style="color:#b32d2e">尚未收到 webhook。若下方沒有 Group ID，通常是 webhook 還沒 Verify，或官方帳號尚未被加進群組。</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chatUrl">聊天室網址</label></th>
					<td>
						<input type="url" class="large-text" id="chatUrl" name="chatUrl" value="" placeholder="https://chat.line.biz/.../chat/...">
						<p class="description">貼 chat.line.biz 的訊息網址可<strong>嘗試</strong>推測 Group ID，但不一定可用。可靠做法仍是 webhook 收到的事件。</p>
						<?php if ( $parsedChatId !== '' ) : ?>
							<p class="description">上次解析候選 ID：<code><?php echo esc_html( $parsedChatId ); ?></code></p>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<h2 class="title">哪些文章要推播</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="categorySlugs">分類 slug</label></th>
					<td>
						<input type="text" class="regular-text" id="categorySlugs" name="categorySlugs" value="<?php echo esc_attr( (string) $settings['categorySlugs'] ); ?>">
						<p class="description">預設 <code>stock-views</code>（台股盤後）。多個用逗號分隔；留空代表所有文章。</p>
					</td>
				</tr>
				<tr>
					<th scope="row">更新後再送</th>
					<td>
						<label>
							<input type="checkbox" name="sendOnUpdate" value="1" <?php checked( $settings['sendOnUpdate'], '1' ); ?>>
							已發佈文章再次更新時也重送（預設只在第一次發佈時送）
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="disclaimer">結尾聲明</label></th>
					<td>
						<input type="text" class="large-text" id="disclaimer" name="disclaimer" value="<?php echo esc_attr( (string) $settings['disclaimer'] ); ?>">
					</td>
				</tr>
			</table>

			<h2 class="title">AI 濃縮（選用）</h2>
			<p>沒有 API Key 時，外掛會用文章結構自己抽出盤後重點。若要更接近你提供的範本語氣，可接 OpenAI 相容 API（含本地 Ollama <code>/v1</code>）。</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">啟用 AI</th>
					<td>
						<label>
							<input type="checkbox" name="aiEnabled" value="1" <?php checked( $settings['aiEnabled'], '1' ); ?>>
							用 AI 寫 LINE 重點；失敗時自動改用本地摘要
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aiBaseUrl">API Base URL</label></th>
					<td>
						<input type="url" class="large-text" id="aiBaseUrl" name="aiBaseUrl" value="<?php echo esc_attr( (string) $settings['aiBaseUrl'] ); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aiApiKey">API Key</label></th>
					<td>
						<input type="password" class="large-text" id="aiApiKey" name="aiApiKey" value="<?php echo esc_attr( (string) $settings['aiApiKey'] ); ?>" autocomplete="off">
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aiModel">模型名稱</label></th>
					<td>
						<input type="text" class="regular-text" id="aiModel" name="aiModel" value="<?php echo esc_attr( (string) $settings['aiModel'] ); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="extraPrompt">額外提示</label></th>
					<td>
						<textarea class="large-text" rows="4" id="extraPrompt" name="extraPrompt"><?php echo esc_textarea( (string) $settings['extraPrompt'] ); ?></textarea>
					</td>
				</tr>
			</table>

			<?php submit_button( '儲存設定' ); ?>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:-8px;margin-bottom:20px">
			<input type="hidden" name="action" value="line_post_notify_test_ai">
			<?php wp_nonce_field( 'line_post_notify_test_ai' ); ?>
			<p class="description" style="margin-bottom:8px">會用目前儲存的 API 設定，對最新一篇符合分類的文章產生摘要。即使尚未勾選「啟用 AI」也可以先測；不會送到 LINE。</p>
			<?php submit_button( '測試 AI', 'secondary', 'submit', false ); ?>
		</form>

		<?php if ( $aiTest !== '' ) : ?>
			<h3><?php echo $notice === 'ai_failed' ? 'AI 測試失敗' : 'AI 測試結果'; ?></h3>
			<textarea class="large-text" rows="16" readonly><?php echo esc_textarea( $aiTest ); ?></textarea>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:-8px;margin-bottom:20px">
			<input type="hidden" name="action" value="line_post_notify_parse_chat_url">
			<?php wp_nonce_field( 'line_post_notify_parse_chat_url' ); ?>
			<p>
				<label for="chatUrlStandalone">從聊天室網址解析 ID</label><br>
				<input type="url" class="large-text" id="chatUrlStandalone" name="chatUrl" placeholder="https://chat.line.biz/.../chat/...">
			</p>
			<?php submit_button( '解析並填入對象 ID', 'secondary', 'submit', false ); ?>
		</form>

		<div class="notice notice-warning inline" style="max-width:920px;padding:12px 16px">
			<p><strong>Verify 成功還是看不到 Group ID，幾乎都是這個原因：</strong></p>
			<p>你正在用 <code>chat.line.biz</code> 後台聊天。LINE 若設成「聊天」回應模式，群組訊息只會進後台，<strong>不會送到 webhook</strong>，所以外掛抓不到 Group ID。</p>
			<ol style="margin:8px 0 0 18px">
				<li>打開 <a href="https://manager.line.biz/" target="_blank" rel="noreferrer">LINE Official Account Manager</a></li>
				<li>設定 → <strong>回應設定</strong>（Response）</li>
				<li>把回應模式改成 <strong>Bot</strong>（不要用聊天／Chat）</li>
				<li>LINE Developers → Messaging API：確認 <code>Allow bot to join group chats</code> 已開</li>
				<li>在目標群組<strong>再傳一句「test」</strong>（加入時的事件不會補送）</li>
				<li>回到這頁重新整理，「Webhook 收到的 ID」應出現 <code>C</code> 開頭的 Group ID</li>
			</ol>
		</div>

		<hr>
		<h2>測試與預覽</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
			<input type="hidden" name="action" value="line_post_notify_test">
			<?php wp_nonce_field( 'line_post_notify_test' ); ?>
			<?php submit_button( '依目前設定送測試', 'secondary', 'submit', false ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
			<input type="hidden" name="action" value="line_post_notify_test_push">
			<?php wp_nonce_field( 'line_post_notify_test_push' ); ?>
			<?php submit_button( '只測群組 / Push ID', 'secondary', 'submit', false ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
			<input type="hidden" name="action" value="line_post_notify_preview">
			<?php wp_nonce_field( 'line_post_notify_preview' ); ?>
			<?php submit_button( '預覽最新盤後摘要', 'secondary', 'submit', false ); ?>
		</form>

		<?php if ( $preview !== '' && $notice === 'previewed' ) : ?>
			<h3>預覽內容</h3>
			<textarea class="large-text" rows="16" readonly><?php echo esc_textarea( $preview ); ?></textarea>
		<?php endif; ?>

		<?php if ( $sources !== array() ) : ?>
			<h2>Webhook 收到的 ID</h2>
			<table class="widefat striped">
				<thead><tr><th>時間</th><th>類型</th><th>事件</th><th>ID</th></tr></thead>
				<tbody>
				<?php foreach ( $sources as $row ) : ?>
					<tr>
						<td><?php echo esc_html( (string) ( $row['time'] ?? '' ) ); ?></td>
						<td><?php echo esc_html( (string) ( $row['type'] ?? '' ) ); ?></td>
						<td><?php echo esc_html( (string) ( $row['eventType'] ?? '' ) ); ?></td>
						<td><code><?php echo esc_html( (string) ( $row['id'] ?? '' ) ); ?></code></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<h2>Webhook 收到的 ID</h2>
			<p>還沒有收到群組／使用者訊息。Verify 成功不算。請把回應模式改成 Bot 後，在群組再傳一句 test。</p>
		<?php endif; ?>

		<h2>最近推播</h2>
		<?php if ( $log === array() ) : ?>
			<p>還沒有推播紀錄。</p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr><th>時間</th><th>文章</th><th>狀態</th><th>訊息</th></tr></thead>
				<tbody>
				<?php foreach ( $log as $row ) : ?>
					<tr>
						<td><?php echo esc_html( (string) ( $row['time'] ?? '' ) ); ?></td>
						<td>
							<?php
							$postId = (int) ( $row['postId'] ?? 0 );
							if ( $postId > 0 ) {
								echo '<a href="' . esc_url( get_edit_post_link( $postId ) ) . '">' . esc_html( (string) ( $row['title'] ?? ( '#' . $postId ) ) ) . '</a>';
							} else {
								echo esc_html( (string) ( $row['title'] ?? '' ) );
							}
							?>
						</td>
						<td><?php echo esc_html( (string) ( $row['status'] ?? '' ) ); ?></td>
						<td><?php echo esc_html( (string) ( $row['error'] ?? '' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Save settings from the admin form.
 */
function linePostNotifyHandleSaveSettings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( '沒有權限儲存 LINE 發文通知設定。' );
	}
	check_admin_referer( 'line_post_notify_save' );

	$current = linePostNotifyGetSettings();
	$posted  = wp_unslash( $_POST );

	$channelAccessToken = linePostNotifyKeepSecret( $posted['channelAccessToken'] ?? '', (string) $current['channelAccessToken'] );
	$channelSecret      = linePostNotifyKeepSecret( $posted['channelSecret'] ?? '', (string) $current['channelSecret'] );
	$aiApiKey           = linePostNotifyKeepSecret( $posted['aiApiKey'] ?? '', (string) $current['aiApiKey'] );

	$settings = array(
		'enabled'            => empty( $posted['enabled'] ) ? '' : '1',
		'channelAccessToken' => $channelAccessToken,
		'channelSecret'      => $channelSecret,
		'targetType'         => in_array( $posted['targetType'] ?? '', array( 'broadcast', 'push' ), true ) ? (string) $posted['targetType'] : 'broadcast',
		'targetId'           => sanitize_text_field( (string) ( $posted['targetId'] ?? '' ) ),
		'categorySlugs'      => sanitize_text_field( (string) ( $posted['categorySlugs'] ?? '' ) ),
		'sendOnUpdate'       => empty( $posted['sendOnUpdate'] ) ? '' : '1',
		'aiEnabled'          => empty( $posted['aiEnabled'] ) ? '' : '1',
		'aiBaseUrl'          => esc_url_raw( (string) ( $posted['aiBaseUrl'] ?? '' ) ),
		'aiApiKey'           => $aiApiKey,
		'aiModel'            => sanitize_text_field( (string) ( $posted['aiModel'] ?? '' ) ),
		'disclaimer'         => sanitize_text_field( (string) ( $posted['disclaimer'] ?? '' ) ),
		'extraPrompt'        => sanitize_textarea_field( (string) ( $posted['extraPrompt'] ?? '' ) ),
		'lastWebhookSources' => $current['lastWebhookSources'],
		'lastWebhookAt'      => $current['lastWebhookAt'] ?? '',
		'lastWebhookDebug'   => $current['lastWebhookDebug'] ?? array(),
		'lastParsedChatId'   => $current['lastParsedChatId'] ?? '',
		'lastTestResult'     => $current['lastTestResult'],
		'lastPreview'        => $current['lastPreview'],
		'lastAiTestResult'   => $current['lastAiTestResult'] ?? '',
	);

	$ok = linePostNotifySaveSettings( $settings );
	wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=' . ( $ok ? 'saved' : 'save_failed' ) ) );
	exit;
}

/**
 * Keep a previously saved secret when the password field is submitted empty.
 */
function linePostNotifyKeepSecret( $incoming, string $existing ): string {
	$value = is_string( $incoming ) ? trim( $incoming ) : '';
	if ( $value === '' ) {
		return $existing;
	}
	return $value;
}

/**
 * Send a short connectivity test to LINE.
 */
function linePostNotifyHandleTestSend(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( '沒有權限測試 LINE 發文通知。' );
	}
	check_admin_referer( 'line_post_notify_test' );

	$siteName = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$result   = linePostNotifySendText( "【測試】{$siteName} LINE 發文通知已連線。" );
	$settings = linePostNotifyGetSettings();
	if ( is_wp_error( $result ) ) {
		$settings['lastTestResult'] = $result->get_error_message();
		linePostNotifySaveSettings( $settings );
		wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=test_failed' ) );
		exit;
	}

	$settings['lastTestResult'] = '測試訊息已送到 LINE。';
	linePostNotifySaveSettings( $settings );
	wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=tested' ) );
	exit;
}

/**
 * Preview a summary of the latest matching published post.
 */
function linePostNotifyHandlePreview(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( '沒有權限預覽 LINE 摘要。' );
	}
	check_admin_referer( 'line_post_notify_preview' );

	$args = array(
		'post_type'      => 'post',
		'post_status'    => 'publish',
		'posts_per_page' => 1,
		'no_found_rows'  => true,
	);
	$slugs = linePostNotifyCategorySlugs();
	if ( $slugs !== array() ) {
		$args['category_name'] = implode( ',', $slugs );
	}

	$posts    = get_posts( $args );
	$settings = linePostNotifyGetSettings();
	if ( $posts === array() ) {
		$settings['lastPreview'] = '找不到符合分類的已發佈文章。';
		linePostNotifySaveSettings( $settings );
		wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=preview_failed' ) );
		exit;
	}

	$summary = linePostNotifySummarizePost( $posts[0] );
	if ( is_wp_error( $summary ) ) {
		$settings['lastPreview'] = $summary->get_error_message();
		linePostNotifySaveSettings( $settings );
		wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=preview_failed' ) );
		exit;
	}

	$settings['lastPreview'] = $summary;
	linePostNotifySaveSettings( $settings );
	wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=previewed' ) );
	exit;
}

/**
 * Parse a chat.line.biz URL and store the candidate target ID.
 */
function linePostNotifyHandleParseChatUrl(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( '沒有權限解析 LINE 聊天室網址。' );
	}
	check_admin_referer( 'line_post_notify_parse_chat_url' );

	$url      = isset( $_POST['chatUrl'] ) ? esc_url_raw( wp_unslash( (string) $_POST['chatUrl'] ) ) : '';
	$parsed   = linePostNotifyParseChatUrl( $url );
	$settings = linePostNotifyGetSettings();

	if ( is_wp_error( $parsed ) ) {
		$settings['lastTestResult'] = $parsed->get_error_message();
		linePostNotifySaveSettings( $settings );
		wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=parse_failed' ) );
		exit;
	}

	$settings['targetType']       = 'push';
	$settings['targetId']         = (string) $parsed['id'];
	$settings['lastParsedChatId'] = (string) $parsed['id'];
	$settings['lastTestResult']   = sprintf(
		'已解析候選 %s ID：%s。請按「只測群組 / Push ID」確認是否真的可用。',
		(string) $parsed['type'],
		(string) $parsed['id']
	);
	linePostNotifySaveSettings( $settings );
	wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=parsed' ) );
	exit;
}

/**
 * Push a test message to the configured target ID only.
 */
function linePostNotifyHandleTestPush(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( '沒有權限測試 LINE 群組推播。' );
	}
	check_admin_referer( 'line_post_notify_test_push' );

	$targetId = trim( (string) linePostNotifyGetSetting( 'targetId' ) );
	$settings = linePostNotifyGetSettings();
	if ( $targetId === '' ) {
		$settings['lastTestResult'] = '請先填寫對象 ID，或從聊天室網址解析。';
		linePostNotifySaveSettings( $settings );
		wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=push_failed' ) );
		exit;
	}

	$siteName = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$result   = linePostNotifySendTextToTarget( "【測試】{$siteName} 群組推播連線測試", $targetId );
	if ( is_wp_error( $result ) ) {
		$settings['lastTestResult'] = $result->get_error_message() . ' 若持續失敗，請確認官方帳號已在群組內，並用 webhook 取得真正的 C 開頭 Group ID。';
		linePostNotifySaveSettings( $settings );
		wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=push_failed' ) );
		exit;
	}

	$settings['lastTestResult'] = '群組 / Push 測試訊息已成功送到 ' . $targetId;
	linePostNotifySaveSettings( $settings );
	wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=push_tested' ) );
	exit;
}

/**
 * Latest published post that matches the category filter.
 */
function linePostNotifyLatestMatchingPost(): ?WP_Post {
	$args = array(
		'post_type'      => 'post',
		'post_status'    => 'publish',
		'posts_per_page' => 1,
		'no_found_rows'  => true,
	);
	$slugs = linePostNotifyCategorySlugs();
	if ( $slugs !== array() ) {
		$args['category_name'] = implode( ',', $slugs );
	}
	$posts = get_posts( $args );
	return ( isset( $posts[0] ) && $posts[0] instanceof WP_Post ) ? $posts[0] : null;
}

/**
 * Test the AI API with the latest matching post. Does not send to LINE.
 */
function linePostNotifyHandleTestAi(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( '沒有權限測試 AI 摘要。' );
	}
	check_admin_referer( 'line_post_notify_test_ai' );

	$settings = linePostNotifyGetSettings();
	$apiKey   = trim( (string) $settings['aiApiKey'] );
	$baseUrl  = trim( (string) $settings['aiBaseUrl'] );
	$model    = trim( (string) $settings['aiModel'] );
	if ( $baseUrl === '' || $model === '' ) {
		$settings['lastAiTestResult'] = '請先儲存 API Base URL 與模型名稱，再測試 AI。';
		linePostNotifySaveSettings( $settings );
		wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=ai_failed' ) );
		exit;
	}
	if ( $apiKey === '' ) {
		$settings['lastAiTestResult'] = '請先儲存 API Key 再測試 AI。本地 Ollama 可填任意字串例如 ollama。';
		linePostNotifySaveSettings( $settings );
		wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=ai_failed' ) );
		exit;
	}

	$post = linePostNotifyLatestMatchingPost();
	if ( ! $post instanceof WP_Post ) {
		$settings['lastAiTestResult'] = '找不到符合分類的已發佈文章，無法測試 AI 摘要。';
		linePostNotifySaveSettings( $settings );
		wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=ai_failed' ) );
		exit;
	}

	$plain = linePostNotifyPlainContent( $post );
	if ( $plain === '' ) {
		$settings['lastAiTestResult'] = '最新文章沒有可摘要的文字內容。';
		linePostNotifySaveSettings( $settings );
		wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=ai_failed' ) );
		exit;
	}

	$url        = get_permalink( $post );
	$disclaimer = trim( (string) $settings['disclaimer'] );
	$title      = get_the_title( $post );
	$started    = microtime( true );
	$summary    = linePostNotifySummarizeWithAi(
		$title,
		$plain,
		is_string( $url ) ? $url : '',
		$disclaimer
	);
	$elapsedMs  = (int) round( ( microtime( true ) - $started ) * 1000 );

	if ( is_wp_error( $summary ) ) {
		$settings['lastAiTestResult'] = sprintf(
			'模型 %s（%s）測試失敗：%s',
			$model,
			linePostNotifyAiEndpoint( $baseUrl ),
			$summary->get_error_message()
		);
		linePostNotifySaveSettings( $settings );
		wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=ai_failed' ) );
		exit;
	}

	$header = sprintf(
		"模型：%s\n端點：%s\n文章：%s\n耗時：%d ms\n\n",
		$model,
		linePostNotifyAiEndpoint( $baseUrl ),
		$title,
		$elapsedMs
	);
	$settings['lastAiTestResult'] = $header . $summary;
	linePostNotifySaveSettings( $settings );
	wp_safe_redirect( admin_url( 'options-general.php?page=line-post-notify&lpn=ai_tested' ) );
	exit;
}
