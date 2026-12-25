=== ZapPress ===
Contributors: a4ashishjangid
Tags: automation, workflows, webhooks, api, woocommerce, openai, integration
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Self-hosted WordPress automation engine connecting WordPress, WooCommerce, and Contact Form 7 events to APIs, AI actions, and 13 native integrations.

== Description ==

ZapPress is a self-hosted workflow automation engine for WordPress. Build multi-step workflows triggered by WordPress core events, WooCommerce store activity, Contact Form 7 submissions, scheduled cron tickers, or inbound webhooks—without writing code or paying per-task SaaS fees.

For custom trigger events, private action nodes, or proprietary CRM integrations, contact a4ashishjangid@gmail.com.

= Triggers =
* **WordPress Core**: User Registration (`wp_user_registered`), User Login (`wp_user_login`), Post Published (`wp_post_published`), Post Updated (`wp_post_updated`), Comment Added (`wp_comment_added`).
* **Contact Form 7**: Form Submitted (`cf7_form_submitted`) with optional `form_id` filtering and `{{trigger.fields.*}}` mapping.
* **WooCommerce**: Order Created (`wc_order_created`), Payment Completed (`wc_order_paid`), Order Completed (`wc_order_completed`), Order Refunded (`wc_order_refunded`), Product Created (`wc_product_created`), Product Updated (`wc_product_updated`), Product Review Added (`wc_product_review_added`), Low Stock / Out of Stock (`wc_low_stock`).
* **ZapPress Internal**: Workflow Failed (`zappress_workflow_failed`) with recursion protection.
* **Scheduler & Webhooks**: Preset intervals & 5-field cron scheduler (`scheduler`) and unique inbound webhooks (`webhook`) with optional HMAC-SHA256 verification and idempotency windows.

= Core Actions & 13 Native Integrations =
* **Core Steps**: Outbound HTTP (`api_call`), Conditional Logic (`condition` with 9 operators), Email (`send_email`), Create Post (`create_post`), and Response Mapping (`response_mapping` for `user_meta`, `post_meta`, HPOS-compatible `wc_order_meta`, and `acf`).
* **OpenAI (`openai_ai_action`)**: Summaries, blog posts, SEO meta descriptions, product descriptions, translations, social media drafts, and review sentiment analysis.
* **LinkedIn (`linkedin_create_post`)**: Native OAuth 2.0 Authorization Code flow (`openid`, `profile`, `w_member_social`), OIDC `userinfo` member URN lookup, and `/rest/posts` publishing.
* **WooCommerce (`wc_update_product`)**: Updates `description` and `short_description` via WooCommerce CRUD with `wp_kses_post()` sanitization and loop protection.
* **Telegram (`telegram_send_message`)**: Bot API `sendMessage` with `/bot[REDACTED]` log sanitization.
* **WhatsApp Cloud API (`whatsapp_send_template`)**: Meta Graph API `v26.0` pre-approved template messaging with E.164 normalization.
* **Slack (`slack_post_message`)**: Slack Web API `chat.postMessage`.
* **Discord (`discord_send_message`)**: Discord Incoming Webhooks with `/api/webhooks/[REDACTED]` log sanitization.
* **Airtable (`airtable_create_record`)**: Creates records via Airtable REST API using Personal Access Tokens.
* **Mailchimp (`mailchimp_add_subscriber`)**: Data-center-aware idempotent subscriber upsert with double opt-in (`pending`) default.
* **Brevo (`brevo_create_contact`)**: Contact create/update via `/v3/contacts` (`api-key` header).
* **Razorpay (`razorpay_fetch_payment`)**: Payment verification and status/method lookup via Basic Auth.
* **Notion (`notion_create_page`)**: Database page creation via `/v1/pages` (`Notion-Version: 2022-06-28`).
* **Zoho CRM (`zoho_crm_upsert_lead`)**: Regional OAuth 2.0 (`zoho.com`, `zoho.eu`, `zoho.in`, `zoho.com.au`) and Leads upsert (`/crm/v6/Leads/upsert`).

= 25 Prebuilt Workflow Templates =

**AI & Content Automation (Coming Soon — Read-Only Preview)**
1. Auto-Generate SEO Title & Meta Description (`openai_auto_seo_description`)
2. AI Blog Post Generator from Webhook (`webhook_openai_blog_post`)
3. AI Product Description Generator (`woocommerce_ai_product_description`)
4. AI Blog Content Translator (`wordpress_ai_blog_translator`)
5. AI Blog Post to Social Media Draft (`wordpress_ai_social_drafts`)
6. AI Customer Review Analyzer (`wc_ai_review_analyzer`)

**WooCommerce & E-commerce**
7. WooCommerce Payment Confirmation via WhatsApp Cloud API (`wc_order_whatsapp_confirmation`)
8. WooCommerce Low Stock Alert via Email (`wc_low_stock_email_alert`)
9. WooCommerce Refund to Google Sheets (`wc_refund_google_sheets`)
10. WooCommerce Payment to Razorpay Tracking (`wc_order_razorpay_tracking`)
11. WooCommerce Customer Spending VIP Alert (`wc_vip_spending_alert`)

**CRM & Lead Management**
12. WooCommerce to HubSpot CRM Sync (`woocommerce_hubspot_sync`)
13. WordPress Registration to HubSpot (`wp_user_hubspot_sync`)
14. Contact Form 7 to Brevo (`cf7_brevo_sync`)
15. WooCommerce Customer to Zoho CRM (`wc_customer_zoho_crm`)

**Marketing & Social Media**
16. WordPress Post Auto-Summarize & Share (`post_linkedin_ai_share`) *(Coming Soon — Read-Only Preview)*
17. WooCommerce New Customer to Mailchimp (`wc_new_customer_mailchimp`)

**Communication & Notifications**
18. WooCommerce New Order Alert via Telegram (`wc_order_telegram_alert`)
19. WordPress New User Alert via Slack (`wp_new_user_slack_alert`)
20. Workflow Failure Notification via Discord (`zappress_failure_discord_alert`)

**Forms & Data Management**
21. Contact Lead Webhook to Google Sheets (`webhook_google_sheets_lead`)
22. Contact Form 7 to Google Sheets (`cf7_google_sheets`)
23. WooCommerce Order to Google Sheets (`wc_order_google_sheets`)
24. WooCommerce Order to Airtable (`wc_order_airtable`)
25. WordPress Form to Notion Database (`cf7_notion_database`)

= Security & Reliability =
* **AES-256-GCM Encryption**: Credentials are encrypted at rest with HKDF-SHA256 key derivation (plus legacy AES-256-CTR read fallback).
* **SSRF & Secret Redaction**: Validates outbound URLs, blocks private/loopback/link-local/metadata IPs, rejects URL-embedded credentials, and redacts secrets from logs and snapshots.
* **Deduplication & Retries**: Atomic DB-backed event deduplication (`dedup_window`) with manual Run Now bypass, plus automatic WP-Cron retries (`1m`, `5m`, `1h`, up to 10 attempts).

== Installation ==

1. Upload the `zappress` folder to `/wp-content/plugins/`, or upload `zappress-v1.0.0.zip` via **Plugins > Add New > Upload Plugin**.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Open **ZapPress** in the WordPress admin sidebar, add your credentials under **API Credentials**, and import any template under **Templates** (step-by-step setup guides are included in **Templates** and **Help & Docs**).

== Frequently Asked Questions ==

= Is this plugin safe to use? =
Yes. ZapPress encrypts all API credentials using authenticated AES-256-GCM with HKDF-SHA256 key derivation, validates outbound HTTP URLs against SSRF, and redacts sensitive tokens from logs. Imported templates start Paused until you review and activate them.

= Do I need a third-party ZapPress subscription? =
No. ZapPress runs entirely on your own WordPress server. You only need accounts and API keys/OAuth apps for the external services you choose to connect.

= Does ZapPress support WooCommerce HPOS? =
Yes. WooCommerce order triggers and `wc_order_meta` response mappings use WooCommerce CRUD APIs and are locally verified with Legacy CPT, HPOS-only, and HPOS + Sync storage modes.

== Screenshots ==

1. ZapPress Dashboard showing workflow metrics, recent execution activity, and integration status (`assets/screenshots/dashboard.png`).
2. Workflows list with live active/paused toggles, step summaries, and manual Run Now controls (`assets/screenshots/workflows.png`).
3. Visual Workflow Builder displaying a WooCommerce trigger, conditional filter, and Slack action step (`assets/screenshots/workflow-editor.png`).
4. Template Library displaying all 25 prebuilt workflows organized by category (`assets/screenshots/templates.png`).
5. Help & Documentation screen with step-by-step app creation and credential setup guides (`assets/screenshots/help.png`).

== Changelog ==

= 1.0.0 =
* Initial release with core workflow engine, AES-256-GCM encryption, SSRF protection, OAuth 2.0 foundation, 13 native integrations, 17 triggers, WP-Cron scheduler reliability, and 25 prebuilt workflow templates with in-app setup guides.
