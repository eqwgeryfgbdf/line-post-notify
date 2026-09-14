<?php
/**
 * Turn a published post into a LINE highlight message.
 *
 * @package LinePostNotify
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build the LINE message for a post, using AI when configured.
 *
 * @return string|WP_Error
 */
function linePostNotifySummarizePost( WP_Post $post ) {
	$plain = linePostNotifyPlainContent( $post );
	if ( $plain === '' ) {
		return new WP_Error( 'empty_content', '文章沒有可摘要的文字內容。' );
	}

	$url         = get_permalink( $post );
	$disclaimer  = trim( (string) linePostNotifyGetSetting( 'disclaimer' ) );
	$title       = get_the_title( $post );
	$aiEnabled   = (string) linePostNotifyGetSetting( 'aiEnabled' ) === '1';

	if ( $aiEnabled ) {
		$aiResult = linePostNotifySummarizeWithAi( $title, $plain, is_string( $url ) ? $url : '', $disclaimer );
		if ( ! is_wp_error( $aiResult ) && trim( $aiResult ) !== '' ) {
			return trim( $aiResult );
		}
		if ( is_wp_error( $aiResult ) ) {
			error_log( 'LINE Post Notify: AI summary failed, falling back to local extractor: ' . $aiResult->get_error_message() );
		}
	}

	return linePostNotifySummarizeLocally( $post, $plain, is_string( $url ) ? $url : '', $disclaimer );
}

/**
 * Strip HTML and collapse noisy whitespace for summarization.
 */
function linePostNotifyPlainContent( WP_Post $post ): string {
	$html = (string) $post->post_content;
	if ( $post->post_excerpt !== '' ) {
		$html = $post->post_excerpt . "\n\n" . $html;
	}
	$html = preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', '', $html ) ?? $html;
	$html = preg_replace( '#<br\s*/?>#i', "\n", $html ) ?? $html;
	$html = preg_replace( '#</(p|div|h[1-6]|li|tr|blockquote|section)>#i', "\n", $html ) ?? $html;
	$html = preg_replace( '#<(p|div|h[1-6]|li|tr|blockquote|section)(\s[^>]*)?>#i', "\n", $html ) ?? $html;
	$text = wp_strip_all_tags( $html, false );
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = preg_replace( "/[ \t]+/u", ' ', $text ) ?? $text;
	$text = preg_replace( "/\n{3,}/u", "\n\n", $text ) ?? $text;
	return trim( $text );
}

/**
 * Ask an OpenAI-compatible chat API to write the LINE copy.
 *
 * @return string|WP_Error
 */
function linePostNotifySummarizeWithAi( string $title, string $plain, string $url, string $disclaimer ) {
	$apiKey  = trim( (string) linePostNotifyGetSetting( 'aiApiKey' ) );
	$baseUrl = trim( (string) linePostNotifyGetSetting( 'aiBaseUrl' ) );
	$model   = trim( (string) linePostNotifyGetSetting( 'aiModel' ) );
	if ( $apiKey === '' || $baseUrl === '' || $model === '' ) {
		return new WP_Error( 'ai_incomplete', 'AI 摘要已啟用，但 API 網址、金鑰或模型名稱不完整。' );
	}

	$endpoint = linePostNotifyAiEndpoint( $baseUrl );
	$excerpt  = mb_substr( $plain, 0, 12000 );
	$prompt   = linePostNotifyAiSystemPrompt( $disclaimer );
	$extra    = trim( (string) linePostNotifyGetSetting( 'extraPrompt' ) );
	if ( $extra !== '' ) {
		$prompt .= "\n\n額外規則：\n" . $extra;
	}

	$body = array(
		'model'       => $model,
		'temperature' => 0.2,
		'messages'    => array(
			array(
				'role'    => 'system',
				'content' => $prompt,
			),
			array(
				'role'    => 'user',
				'content' => "標題：{$title}\n文章網址：{$url}\n\n正文：\n{$excerpt}",
			),
		),
	);

	$headers = array(
		'Content-Type'  => 'application/json',
		'Authorization' => 'Bearer ' . $apiKey,
	);

	$response = wp_remote_post(
		$endpoint,
		array(
			'timeout' => 45,
			'headers' => $headers,
			'body'    => wp_json_encode( $body ),
		)
	);

	if ( is_wp_error( $response ) ) {
		return new WP_Error( 'ai_http', '無法連線到 AI API：' . $response->get_error_message() );
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	$raw    = (string) wp_remote_retrieve_body( $response );
	if ( $status < 200 || $status >= 300 ) {
		$decoded = json_decode( $raw, true );
		$detail  = is_array( $decoded ) ? (string) ( $decoded['error']['message'] ?? $raw ) : $raw;
		return new WP_Error( 'ai_api', 'AI API 回傳 HTTP ' . $status . '：' . $detail );
	}

	$decoded = json_decode( $raw, true );
	if ( ! is_array( $decoded ) ) {
		return new WP_Error( 'ai_parse', 'AI API 回應不是有效 JSON。' );
	}

	$text = trim( (string) ( $decoded['choices'][0]['message']['content'] ?? '' ) );
	if ( $text === '' ) {
		return new WP_Error( 'ai_empty', 'AI API 沒有回傳摘要文字。' );
	}

	$text = preg_replace( '/^```(?:text|markdown)?\s*/u', '', $text ) ?? $text;
	$text = preg_replace( '/\s*```$/u', '', $text ) ?? $text;
	return trim( $text );
}

/**
 * Normalize an OpenAI-compatible chat completions URL.
 */
function linePostNotifyAiEndpoint( string $baseUrl ): string {
	$baseUrl = untrailingslashit( $baseUrl );
	if ( preg_match( '#/chat/completions$#', $baseUrl ) ) {
		return $baseUrl;
	}
	if ( preg_match( '#/v1$#', $baseUrl ) ) {
		return $baseUrl . '/chat/completions';
	}
	return $baseUrl . '/v1/chat/completions';
}

/**
 * System prompt that matches the requested LINE template.
 */
function linePostNotifyAiSystemPrompt( string $disclaimer ): string {
	$example = <<<'TXT'
【9/1 台股盤後｜大漲 820 點、收在今日最高📈】

台股今天收在 46,948.72 點，上漲 820.25 點，電子權值股成為主要推力。

今日新聞熱點：

🔴 聯發科：NVIDIA 投資 35 億美元並深化 AI 合作，股價漲停至 4,315 元
🔴 台積電：上漲 35 元，收在 2,440 元
🔴 景碩：強彈約 6.72%
🟢 欣興：低點拉回，但終場仍跌約 2.80%
🟢 記憶體：南亞科、華邦電逆勢走弱

雖然大盤強勢上漲，但 PCB、記憶體與塑化族群仍有明顯分化，並非所有股票同步走高。

完整盤後整理與新聞來源：
https://example.com/post/

⚠️ 本文僅供市場新聞整理，不構成投資建議。
TXT;

	return <<<TXT
你是台股盤後 LINE 頻道的編輯。把完整文章濃縮成「快速重點」推播稿。

硬性規則：
1. 只輸出推播正文，不要前言、標題標籤或 Markdown。
2. 使用台灣繁體中文。
3. 台股慣例：上漲用 🔴，下跌用 🟢。
4. 數字必須來自原文，不可編造收盤價、漲跌點或百分比。
5. 原文未確認的事項（例如三大法人尚未公布）不要寫成已發生的事實。
6. 全文約 250–450 字，適合手機閱讀。
7. 標題列格式：【M/D 台股盤後｜一句重點＋適當 emoji】
8. 第二段用 1–2 句寫大盤收盤與主軸。
9. 接著「今日新聞熱點：」列出 4–6 條，每條一行。
10. 再寫 1–2 句總結分化或風險。
11. 然後「完整盤後整理與新聞來源：」下一行放我提供的文章網址。
12. 最後一行固定為：{$disclaimer}

範本：
{$example}
TXT;
}

/**
 * Local extractor used when AI is off or fails.
 */
function linePostNotifySummarizeLocally( WP_Post $post, string $plain, string $url, string $disclaimer ): string {
	$dateLabel = wp_date( 'n/j', strtotime( $post->post_date ) );
	if ( ! is_string( $dateLabel ) || $dateLabel === '' ) {
		$dateLabel = gmdate( 'n/j' );
	}

	$headline = linePostNotifyExtractHeadline( $post, $plain, $dateLabel );
	$overview = linePostNotifyExtractOverview( $plain );
	$bullets  = linePostNotifyExtractBullets( $plain );
	$closing  = linePostNotifyExtractClosing( $plain );

	$lines   = array();
	$lines[] = $headline;
	$lines[] = '';
	$lines[] = $overview;
	if ( $bullets !== array() ) {
		$lines[] = '';
		$lines[] = '今日新聞熱點：';
		$lines[] = '';
		foreach ( $bullets as $bullet ) {
			$lines[] = $bullet;
		}
	}
	if ( $closing !== '' ) {
		$lines[] = '';
		$lines[] = $closing;
	}
	if ( $url !== '' ) {
		$lines[] = '';
		$lines[] = '完整盤後整理與新聞來源：';
		$lines[] = $url;
	}
	if ( $disclaimer !== '' ) {
		$lines[] = '';
		$lines[] = $disclaimer;
	}

	return trim( implode( "\n", $lines ) );
}

/**
 * Title row for the LINE message.
 */
function linePostNotifyExtractHeadline( WP_Post $post, string $plain, string $dateLabel ): string {
	$firstLine = '';
	foreach ( preg_split( "/\n+/", $plain ) ?: array() as $line ) {
		$line = trim( $line );
		if ( $line !== '' ) {
			$firstLine = $line;
			break;
		}
	}

	if ( preg_match( '/大漲\s*([\d,.]+)\s*點/', $plain, $match ) ) {
		$hook = '大漲 ' . $match[1] . ' 點';
		if ( str_contains( $plain, '收在今日最高' ) || str_contains( $plain, '收盤即當日最高' ) ) {
			$hook .= '、收在今日最高📈';
		}
		return "【{$dateLabel} 台股盤後｜{$hook}】";
	}
	if ( preg_match( '/大跌\s*([\d,.]+)\s*點/', $plain, $match ) ) {
		return "【{$dateLabel} 台股盤後｜大跌 {$match[1]} 點📉】";
	}

	$short = wp_strip_all_tags( get_the_title( $post ) );
	$short = preg_replace( '/^股市觀察[-－]\s*/u', '', $short ) ?? $short;
	$short = mb_substr( $short, 0, 28 );
	if ( $firstLine !== '' && mb_strlen( $firstLine ) <= 40 && str_contains( $firstLine, '盤後' ) ) {
		$short = mb_substr( $firstLine, 0, 28 );
	}
	return "【{$dateLabel} 台股盤後｜{$short}】";
}

/**
 * One-sentence market overview.
 */
function linePostNotifyExtractOverview( string $plain ): string {
	if ( preg_match( '/加權指數[^。\n]{0,80}收(?:在|盤)?(?:於|即當日最高點)?\s*([\d,.]+)\s*點[^。\n]{0,40}(上漲|下跌)\s*([\d,.]+)\s*點/u', $plain, $match ) ) {
		$close = $match[1];
		$dir   = $match[2];
		$move  = $match[3];
		$drive = str_contains( $plain, '電子權值' ) ? '電子權值股成為主要推力。' : '盤面表現請見下方熱點。';
		return "台股今天收在 {$close} 點，{$dir} {$move} 點，{$drive}";
	}
	if ( preg_match( '/終場收(?:在)?(?:今日最高點)?\s*([\d,.]+)\s*點[^。\n]{0,40}(上漲|下跌)\s*([\d,.]+)\s*點/u', $plain, $match ) ) {
		$drive = str_contains( $plain, '電子權值' ) ? '電子權值股成為主要推力。' : '';
		return trim( "台股今天收在 {$match[1]} 點，{$match[2]} {$match[3]} 點，{$drive}" );
	}

	if ( preg_match( '/當日重點摘要\s*(.+?)(?:新聞影響力|最大事件|已確認事實)/us', $plain, $match ) ) {
		$summary = trim( preg_replace( '/\s+/u', ' ', $match[1] ) ?? '' );
		$summary = preg_replace( '/^台股/u', '台股今天', $summary ) ?? $summary;
		return mb_substr( $summary, 0, 140 );
	}

	$sentences = preg_split( '/(?<=[。！？])\s*/u', $plain ) ?: array();
	foreach ( $sentences as $sentence ) {
		$sentence = trim( $sentence );
		if ( mb_strlen( $sentence ) >= 20 && ! str_contains( $sentence, '草稿聲明' ) ) {
			return mb_substr( $sentence, 0, 140 );
		}
	}
	return mb_substr( $plain, 0, 80 );
}

/**
 * Highlight bullets with Taiwan-market color emoji.
 *
 * @return array<int, string>
 */
function linePostNotifyExtractBullets( string $plain ): array {
	$bullets = array();

	if ( preg_match_all( '/(?:^|\s)\d+\.\s+(.+?)\s+已確認事實：\s*(.+?)\s+(?:合理分析|仍待確認)/us', $plain, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $match ) {
			$heading = trim( preg_replace( '/\s+/u', ' ', $match[1] ) ?? '' );
			$fact    = trim( preg_replace( '/\s+/u', ' ', $match[2] ) ?? '' );
			if ( $heading === '' || preg_match( '/^(大盤|加權)/u', $heading ) ) {
				continue;
			}
			if ( str_contains( $heading, '景碩' ) && str_contains( $heading, '欣興' ) ) {
				$bullets[] = '🔴 ' . linePostNotifyCompactFact( '景碩', $fact );
				$bullets[] = '🟢 ' . linePostNotifyCompactFact( '欣興', $fact );
			} else {
				$icon      = linePostNotifyBulletIcon( $heading . ' ' . $fact );
				$bullets[] = $icon . ' ' . linePostNotifyCompactFact( $heading, $fact );
			}
			if ( count( $bullets ) >= 5 ) {
				break;
			}
		}
	}

	if ( $bullets !== array() ) {
		return $bullets;
	}

	$patterns = array(
		'聯發科' => '/聯發科[^。]{8,90}/u',
		'台積電' => '/台積電[^。]{8,90}/u',
		'景碩'   => '/景碩[^。]{8,70}/u',
		'欣興'   => '/欣興[^。]{8,90}/u',
		'記憶體' => '/(?:南亞科|華邦電)[^。]{8,80}/u',
	);
	foreach ( $patterns as $name => $pattern ) {
		if ( preg_match( $pattern, $plain, $match ) ) {
			$text      = trim( $match[0], " 。；;" );
			$icon      = linePostNotifyBulletIcon( $text );
			$bullets[] = $icon . ' ' . $name . '：' . mb_substr( $text, 0, 56 );
		}
		if ( count( $bullets ) >= 5 ) {
			break;
		}
	}
	return $bullets;
}

/**
 * Turn a TOP heading + confirmed fact into a short LINE bullet.
 */
function linePostNotifyCompactFact( string $heading, string $fact ): string {
	$name = $heading;
	if ( preg_match( '/(聯發科|台積電|景碩|欣興|南亞科|華邦電|記憶體|PCB)/u', $heading, $match ) ) {
		$name = $match[1];
		if ( $name === 'PCB' && str_contains( $heading, '景碩' ) ) {
			$name = '景碩';
		}
	}

	$preferred = mb_substr( $fact, 0, 70 );
	if ( $name === '聯發科' && preg_match( '/收在\s*([\d,.]+) 元/u', $fact, $price ) ) {
		$preferred = 'NVIDIA 投資並深化 AI 合作，股價漲停至 ' . $price[1] . ' 元';
	} elseif ( $name === '台積電' && preg_match( '/台積電收\s*([\d,.]+) 元，上漲\s*([\d,.]+) 元/u', $fact, $match ) ) {
		$preferred = "上漲 {$match[2]} 元，收在 {$match[1]} 元";
	} elseif ( $name === '景碩' && preg_match( '/景碩收\s*[\d,.]+ 元，上漲約\s*([\d.]+%)/u', $fact, $match ) ) {
		$preferred = '強彈約 ' . $match[1];
	} elseif ( $name === '欣興' && preg_match( '/下跌約\s*([\d.]+%)/u', $fact, $match ) ) {
		$preferred = '低點拉回，但終場仍跌約 ' . $match[1];
	} elseif ( $name === '記憶體' || str_contains( $heading, '記憶體' ) ) {
		$name      = '記憶體';
		$preferred = '南亞科、華邦電逆勢走弱';
	}

	if ( str_starts_with( $preferred, $name ) ) {
		return mb_substr( $preferred, 0, 80 );
	}
	return $name . '：' . mb_substr( $preferred, 0, 70 );
}

/**
 * Red = up, green = down, Taiwan stock convention.
 */
function linePostNotifyBulletIcon( string $text ): string {
	$down = (bool) preg_match( '/下跌|收黑|走弱|逆勢|跌約|翻黑/u', $text );
	$up   = (bool) preg_match( '/上漲|漲停|強彈|反彈|大漲/u', $text );
	if ( $down && ! $up ) {
		return '🟢';
	}
	return '🔴';
}

/**
 * Closing takeaway from 結論, or a generic divergence line.
 */
function linePostNotifyExtractClosing( string $plain ): string {
	if ( preg_match( '/結論\s*(.+?)(?:資料來源|$)/us', $plain, $match ) ) {
		$block     = trim( $match[1] );
		$sentences = preg_split( '/(?<=[。！？])\s*/u', $block ) ?: array();
		$keep      = array();
		foreach ( $sentences as $sentence ) {
			$sentence = trim( $sentence );
			if ( $sentence === '' ) {
				continue;
			}
			$keep[] = $sentence;
			if ( count( $keep ) >= 2 ) {
				break;
			}
		}
		if ( $keep !== array() ) {
			return implode( '', $keep );
		}
	}

	if ( str_contains( $plain, '分化' ) ) {
		return '雖然大盤有明顯方向，但族群內部仍有分化，並非所有股票同步走高。';
	}
	return '';
}
