<div align="center">

# LINE Post Notify

**把已發布的文章整理成重點，推播到 LINE 官方帳號**

Send post highlights to a LINE Official Account.

<p>
  <img src="https://img.shields.io/badge/version-1.0.0-21759B" alt="版本 1.0.0">
  <img src="https://img.shields.io/badge/WordPress-6.0%2B-21759B" alt="WordPress 6.0 以上">
  <img src="https://img.shields.io/badge/PHP-8.0%2B-21759B" alt="PHP 8.0 以上">
  <img src="https://img.shields.io/badge/license-GPL--2.0--or--later-21759B" alt="授權 GPL-2.0-or-later">
</p>

</div>

## 特色

| | |
| --- | --- |
| **自動推播** | 依分類挑選文章，可決定更新後是否再送。 |
| **彈性對象** | 可廣播，也可指定對象 ID，並從 Webhook 查看收到的 ID。 |
| **AI 濃縮** | 選用 OpenAI 相容 API 整理重點，預設關閉。 |
| **測試與紀錄** | 後台可預覽、測試，並查看最近推播結果。 |

## 安裝

1. 從本頁 **Code → Download ZIP** 下載，解壓縮後將資料夾改名為 `line-post-notify`。
2. 上傳到 `wp-content/plugins/`。
3. 在 WordPress 後台啟用 **LINE Post Notify**。

## 開始使用

1. 在 LINE Developers 取得 Messaging API 的 Channel access token 與 Channel secret。
2. 到「設定 → LINE 發文通知」填入憑證、發送對象與分類。
3. 先用「測試與預覽」確認內容。

> [!NOTE]
> 預設發送對象是全部好友（廣播），請先確認對象與訊息額度。啟用 AI 時，文章內容會送到你設定的 API。憑證存在 WordPress 資料庫，請限制後台管理員帳號。

## 授權

[GPL-2.0-or-later](LICENSE)。作者 Roy，原為 [wordpress.yuchenglung.com](https://wordpress.yuchenglung.com) 開發。
