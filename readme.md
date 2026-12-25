<p align="center">
  <img src="assets/brand/zappress-logo-dark.png" alt="ZapPress — WP Automation Engine" width="320" />
</p>

# ZapPress — Self-Hosted WordPress Automation Engine

ZapPress is a self-hosted workflow automation plugin for WordPress. It connects WordPress core events, WooCommerce store activity, Contact Form 7 submissions, scheduled cron tickers, and inbound webhooks to external APIs, AI models, and native service integrations—directly from your WordPress dashboard without per-task SaaS fees.

![ZapPress Dashboard](assets/screenshots/dashboard.png)

---

## Table of Contents

1. [What Is ZapPress?](#what-is-zappress)
2. [Key Features](#key-features)
3. [How ZapPress Works](#how-zappress-works)
4. [Supported Integrations](#supported-integrations)
5. [All 25 Ready-Made Templates (By Category)](#all-25-ready-made-templates-by-category)
   - [AI & Content Automation](#ai--content-automation)
   - [WooCommerce & E-commerce](#woocommerce--e-commerce)
   - [CRM & Lead Management](#crm--lead-management)
   - [Marketing & Social Media](#marketing--social-media)
   - [Communication & Notifications](#communication--notifications)
   - [Forms & Data Management](#forms--data-management)
6. [Workflow Builder](#workflow-builder)
7. [Triggers, Conditions, and Actions](#triggers-conditions-and-actions)
8. [Integration Connections & Credential Setup](#integration-connections--credential-setup)
9. [Installation Instructions](#installation-instructions)
10. [Initial Configuration](#initial-configuration)
11. [Creating an Automation from a Template](#creating-an-automation-from-a-template)
12. [Creating a Custom Workflow](#creating-a-custom-workflow)
13. [Execution History & Logs](#execution-history--logs)
14. [Scheduled Automations](#scheduled-automations)
15. [Security & Credential Handling](#security--credential-handling)
16. [Requirements & Compatibility](#requirements--compatibility)
17. [Known Limitations](#known-limitations)
18. [Frequently Asked Questions](#frequently-asked-questions)
19. [Support & Contributing](#support--contributing)

---

## What Is ZapPress?

ZapPress is a WordPress-native automation platform (`v1.0.0`) designed for site owners, WooCommerce merchants, agencies, and developers who want full control over their automation workflows and credentials.

Instead of routing sensitive customer, order, or form data through third-party automation SaaS platforms, ZapPress runs inside your own WordPress installation:

- **Visual Workflow Builder**: Chain triggers, conditional logic gates, native integrations, and custom HTTP requests in a single interface.
- **25 Prebuilt Templates**: Import ready-to-configure workflows for AI content generation, CRM syncing, team alerts, e-commerce operations, and spreadsheet/database logging.
- **Encrypted Credential Vault**: API tokens and OAuth 2.0 credentials are encrypted at rest inside your WordPress database and never sent back to the browser.

---

## Key Features

- **17 Event, Schedule, and Webhook Triggers** across WordPress Core, WooCommerce, Contact Form 7, ZapPress internal failure events, WP-Cron schedules, and inbound webhooks.
- **13 Native Integrations** registered in `ZapPress_Integration_Registry`, plus flexible `api_call` steps for HubSpot CRM, Google Sheets Apps Script, and custom REST endpoints.
- **25 Prebuilt Workflow Templates** organized into 6 business categories, each importing in `paused` mode with structural duplicate detection and zero embedded secrets.
- **Conditional Branching (`condition`)**: Gate workflow execution with 9 comparison operators (`equals`, `not_equals`, `contains`, `starts_with`, `ends_with`, `greater_than`, `less_than`, `is_empty`, `is_not_empty`).
- **Response Mapping (`response_mapping`)**: Persist API or AI step outputs back into `user_meta`, `post_meta`, WooCommerce `wc_order_meta` (via CRUD APIs for Legacy CPT & HPOS compatibility), or Advanced Custom Fields (`acf`).
- **Automatic Retries & Failure Alerts**: Transient failures (`0`, `429`, `5xx`) queue background WP-Cron retries (`1m`, `5m`, or `1h` intervals, up to 10 attempts) with optional admin email and failure webhook notifications.
- **Security Hardening**: Authenticated `AES-256-GCM` encryption with `HKDF-SHA256` key derivation, outbound SSRF protection, single-use OAuth `state` validation, atomic event deduplication, and automatic secret redaction in logs.

---

## How ZapPress Works

1. **Event Occurs**: A WordPress hook fires (e.g., an order is created, a post is published, a Contact Form 7 form is submitted), a scheduled cron tick matches, or an external service calls a workflow's webhook URL.
2. **Trigger Context & Deduplication**: ZapPress builds a structured `{{trigger.*}}` payload and checks any configured `dedup_window` (using atomic option locks) to prevent duplicate runs.
3. **Sequential Step Execution**: `ZapPress_Engine` executes each step in order—evaluating `condition` gates, resolving `{{trigger.*}}`, `{{steps.*}}`, `{{connections.*}}`, and `{{site.*}}` placeholders, and running native actions or HTTP calls.
4. **Logging & Retries**: Every run is recorded in `wp_zappress_logs` with sanitized request/response details and timing. Transient errors schedule a background retry via `wp_zappress_retries`.

---

## Supported Integrations

### Native Integrations (`ZapPress_Integration_Registry`)

| Integration | Action Type | Auth Type | Capabilities |
|---|---|---|---|
| **OpenAI** | `openai_ai_action` | Bearer Token | AI summaries, blog posts, SEO meta descriptions, product descriptions, translations, social drafts, and review sentiment analysis (`gpt-4o-mini` default) |
| **LinkedIn** | `linkedin_create_post` | OAuth 2.0 (`openid`, `profile`, `w_member_social`) | OIDC member identity & `author_urn` lookup via `/v2/userinfo` and publishing via `POST /rest/posts` |
| **WooCommerce** | `wc_update_product` | Native (No external auth) | Updates `description` and `short_description` via `WC_Product` CRUD with `wp_kses_post()` sanitization and loop protection |
| **Telegram Bot** | `telegram_send_message` | Bearer Token (Bot Token) | Sends messages via `POST /bot<TOKEN>/sendMessage` with `/bot[REDACTED]` log redaction |
| **WhatsApp Cloud API** | `whatsapp_send_template` | Bearer Token (Meta System User) | Sends pre-approved Meta template messages via Graph API `v26.0` with E.164 phone normalization |
| **Slack** | `slack_post_message` | Bearer Token (Bot Token) | Posts channel messages via `POST https://slack.com/api/chat.postMessage` |
| **Discord** | `discord_send_message` | Bearer Token (Webhook URL) | Sends messages to Discord Incoming Webhooks with `/api/webhooks/[REDACTED]` log redaction |
| **Airtable** | `airtable_create_record` | Bearer Token (PAT) | Creates records via `POST https://api.airtable.com/v0/{baseId}/{tableName}` |
| **Mailchimp** | `mailchimp_add_subscriber` | Bearer Token (API Key with `-dc`) | Data-center-aware idempotent subscriber upsert (`PUT /3.0/lists/{list_id}/members/{md5}`) |
| **Brevo** | `brevo_create_contact` | API Key (`api-key` header) | Creates or updates CRM contacts (`POST /v3/contacts` with `updateEnabled: true`) |
| **Razorpay** | `razorpay_fetch_payment` | Basic Auth (`key_id:key_secret`) | Fetches verified payment status, method, and metadata (`GET /v1/payments/{id}`) |
| **Notion** | `notion_create_page` | Bearer Token (Integration Token) | Creates database pages via `POST /v1/pages` (`Notion-Version: 2022-06-28`) |
| **Zoho CRM** | `zoho_crm_upsert_lead` | OAuth 2.0 (Regional) | Regional OAuth (`zoho.com`, `zoho.eu`, `zoho.in`, `zoho.com.au`) and lead upsert (`POST /crm/v6/Leads/upsert`) |

### Prebuilt HTTP (`api_call`) Integrations

- **HubSpot CRM**: Contacts v3 `batch/upsert` (`POST https://api.hubapi.com/crm/v3/objects/contacts/batch/upsert`) using a HubSpot Private App Bearer token.
- **Google Sheets**: Deployed Google Apps Script Web App (`/exec`) endpoint receiving JSON row payloads via `POST`.
- **Custom REST APIs**: Any `GET`, `POST`, `PUT`, `PATCH`, or `DELETE` HTTPS/HTTP endpoint with `bearer`, `apikey`, `basic`, or `custom` header authentication.

---

## All 25 Ready-Made Templates (By Category)

All 25 templates are registered in `ZapPress_API::get_templates()`, organized across **6 categories**. Every imported template starts **Paused** (`status: paused`) so you can bind credentials and review mappings before activating it.

> **Note:** AI-powered templates (all 6 templates in **AI & Content Automation** plus **#16 WordPress Post Auto-Summarize & Share**) are currently marked **Coming Soon** (shown in read-only preview mode in the Template Library with importing disabled).

![ZapPress Template Library](assets/screenshots/templates.png)

---

### AI & Content Automation *(Coming Soon — Read-Only Preview)*

#### 1. Auto-Generate SEO Title & Meta Description (`openai_auto_seo_description`)

- **Purpose**: Automatically generates an SEO meta description whenever a WordPress post is published and writes it to post metadata.
- **Business problem it solves**: Eliminates manual meta description writing across editorial teams and ensures newly published posts have SEO metadata ready immediately.
- **Trigger**: `wp_post_published` (fires when a public post transitions to `publish`).
- **Workflow / Actions**:
  1. `openai_ai_action` (`ai_task: description`) analyzes `{{trigger.post_content}}`.
  2. `response_mapping` stores `{{steps.step_ai_meta.text}}` into `post_meta` key `_yoast_wpseo_metadesc` on `{{trigger.post_id}}`.
- **Applications & integrations**: WordPress Core, OpenAI (`openai`).
- **Required credentials**: OpenAI API Key (`Bearer Token`).
- **Configuration fields**: Bind your OpenAI connection on Step 1; optionally adjust the prompt or destination meta key (defaults to Yoast's `_yoast_wpseo_metadesc`).
- **Example usage**: An editorial blog publishes 20 articles a week and wants every article to receive a concise meta description automatically.
- **Limitations & prerequisites**: Requires an active OpenAI API billing account; writes `_yoast_wpseo_metadesc` post meta only (compatible with Yoast SEO).

#### 2. AI Blog Post Generator from Webhook (`webhook_openai_blog_post`)

- **Purpose**: Accepts a topic, outline, and tone via an inbound webhook, generates a full blog article with OpenAI, and saves it as a WordPress draft.
- **Business problem it solves**: Lets content pipelines, Notion/Airtable boards, or external forms trigger AI-assisted first drafts in WordPress without giving external systems WordPress admin credentials.
- **Trigger**: `webhook` (auto-generates a 32-character `webhook_token` on import).
- **Workflow / Actions**:
  1. `openai_ai_action` (`ai_task: blog`) generates an article from `{{trigger.topic}}`, `{{trigger.outline}}`, and `{{trigger.tone}}`.
  2. `create_post` creates a WordPress `post` in `draft` status titled `{{trigger.topic}}`.
  3. `response_mapping` saves `{{trigger.topic}}` to `post_meta` key `_zappress_ai_topic`.
- **Applications & integrations**: Inbound Webhook, OpenAI (`openai`), WordPress Core.
- **Required credentials**: OpenAI API Key (`Bearer Token`).
- **Configuration fields**: Bind your OpenAI connection; copy the generated webhook URL (`/wp-json/zappress/v1/webhook/{token}`) into your external sender.
- **Example usage**: Sending a JSON payload (`{"topic": "...", "outline": "...", "tone": "practical"}`) from an editorial intake form to create a ready-to-edit draft.
- **Limitations & prerequisites**: Posts are always created as `draft` for human review; requires JSON payloads containing `topic` (and optional `outline`, `tone`).

#### 3. AI Product Description Generator (`woocommerce_ai_product_description`)

- **Purpose**: Generates a factual full product description and short description for newly created WooCommerce products and updates the product automatically.
- **Business problem it solves**: Speeds up catalog onboarding when merchants import or create products with only a title, price, and SKU.
- **Trigger**: `wc_product_created` (`woocommerce_new_product`).
- **Workflow / Actions**:
  1. `openai_ai_action` (`ai_task: product_description`, default tone: `Clear, helpful, and factual`) uses `product_id`, `product_name`, `price`, `sku`, `description`, and `short_description`.
  2. `wc_update_product` writes sanitized HTML (`wp_kses_post()`) to `description` and `short_description` via WooCommerce CRUD (`WC_Product::save()`).
- **Applications & integrations**: WooCommerce, OpenAI (`openai`), Native WooCommerce product action.
- **Required credentials**: OpenAI API Key (`Bearer Token`).
- **Configuration fields**: Bind your OpenAI connection; optionally customize `tone`.
- **Example usage**: A store adds 50 new SKUs via CSV or admin and automatically receives structured descriptions without modifying prices, titles, or inventory.
- **Limitations & prerequisites**: Requires active WooCommerce; updates only `description` and `short_description` (with recursion protection so updating the product does not re-trigger the workflow).

#### 4. AI Blog Content Translator (`wordpress_ai_blog_translator`)

- **Purpose**: Translates newly published WordPress posts into a target language using OpenAI and saves the result as a separate WordPress draft.
- **Business problem it solves**: Produces fast, structure-preserving draft translations for multilingual sites without altering the original published post.
- **Trigger**: `wp_post_published`.
- **Workflow / Actions**:
  1. `openai_ai_action` (`ai_task: translate`, default `target_language: Spanish`) translates `{{trigger.post_title}}` and `{{trigger.post_content}}`.
  2. `create_post` creates a new `draft` preserving `{{trigger.post_type}}`.
- **Applications & integrations**: WordPress Core, OpenAI (`openai`).
- **Required credentials**: OpenAI API Key (`Bearer Token`).
- **Configuration fields**: Bind your OpenAI connection and set `target_language` (default `Spanish`).
- **Example usage**: Publishing an English product announcement automatically creates a Spanish draft ready for a bilingual editor to review and publish.
- **Limitations & prerequisites**: Creates a separate draft in WordPress core rather than linking to third-party multilingual plugins (e.g., WPML/Polylang); requires human review before publishing.

#### 5. AI Blog Post to Social Media Draft (`wordpress_ai_social_drafts`)

- **Purpose**: Generates platform-specific LinkedIn, Facebook, and X (Twitter) drafts from a newly published post and stores them as WordPress drafts.
- **Business problem it solves**: Eliminates repetitive copywriting across social channels while keeping a reviewable audit trail in WordPress before anything is posted publicly.
- **Trigger**: `wp_post_published`.
- **Workflow / Actions**:
  1. `openai_ai_action` (`ai_task: social_drafts`, `platforms: ['linkedin', 'facebook', 'x']`) drafts copy for all three platforms using `post_title`, `post_url`, and `post_content`.
  2. Three `create_post` steps create `[LinkedIn Draft]`, `[Facebook Draft]`, and `[X Draft]` WordPress `draft` posts, each paired with two `response_mapping` steps storing `_zappress_source_post_id` and `_zappress_social_platform`.
- **Applications & integrations**: WordPress Core, OpenAI (`openai`).
- **Required credentials**: OpenAI API Key (`Bearer Token`).
- **Configuration fields**: Bind your OpenAI connection on Step 1.
- **Example usage**: A marketing team gets three tailored social drafts saved in WordPress Posts every time a new blog article goes live.
- **Limitations & prerequisites**: Does not auto-publish to LinkedIn, Facebook, or X; saves drafts inside WordPress only.

#### 6. AI Customer Review Analyzer (`wc_ai_review_analyzer`)

- **Purpose**: Analyzes new WooCommerce product reviews with OpenAI for sentiment, summary, key themes, and a suggested reply, saves insights to product meta, and emails the site admin.
- **Business problem it solves**: Helps store managers spot negative product feedback quickly and respond faster with a pre-drafted reply.
- **Trigger**: `wc_product_review_added` (`comment_post` filtered to non-spam/trash WooCommerce `product` reviews).
- **Workflow / Actions**:
  1. `openai_ai_action` (`ai_task: review_analysis`) evaluates `product_name`, `rating`, `reviewer_name`, and `review_text`.
  2. Two `response_mapping` steps save `_zappress_review_sentiment` and `_zappress_last_review_summary` to `post_meta` on `{{trigger.product_id}}`.
  3. `send_email` notifies `{{site.admin_email}}` with the rating, sentiment, summary, key themes, review text, and suggested reply.
- **Applications & integrations**: WooCommerce, OpenAI (`openai`), WordPress Mail (`wp_mail`).
- **Required credentials**: OpenAI API Key (`Bearer Token`).
- **Configuration fields**: Bind your OpenAI connection; optionally change the recipient email on the `send_email` step.
- **Example usage**: Receiving a 2-star review triggers an immediate admin email with sentiment classification and a polite draft response.
- **Limitations & prerequisites**: Requires active WooCommerce and working WordPress email delivery (`wp_mail()`).

---

### WooCommerce & E-commerce

#### 7. WooCommerce Payment Confirmation via WhatsApp Cloud API (`wc_order_whatsapp_confirmation`)

- **Purpose**: Sends an approved WhatsApp Cloud API template message to the customer when a WooCommerce order is paid.
- **Business problem it solves**: Delivers instant order payment confirmations on WhatsApp without manual messaging.
- **Trigger**: `wc_order_paid` (`woocommerce_payment_complete`).
- **Workflow / Actions**:
  1. `whatsapp_send_template` sends a Meta-approved template (default `order_payment_confirmation`, `en_US`) via Graph API `v26.0` to `{{trigger.billing_phone}}` with body parameters `billing_first_name`, `order_number`, and `total`.
- **Applications & integrations**: WooCommerce, WhatsApp Cloud API (`whatsapp`).
- **Required credentials**: Meta System User Bearer Token (`whatsapp`).
- **Configuration fields**: Bind your WhatsApp credential, enter your numeric `phone_number_id`, and ensure `template_name` / `language_code` match an approved template in Meta Business Manager.
- **Example usage**: When a customer completes checkout payment, they receive an immediate WhatsApp confirmation with their order number and total.
- **Limitations & prerequisites**: Requires active WooCommerce, a valid billing phone number (normalized to E.164), and a pre-approved Meta WhatsApp template matching the 3 body variables.

#### 8. WooCommerce Low Stock Alert via Email (`wc_low_stock_email_alert`)

- **Purpose**: Emails the store administrator whenever a WooCommerce product reaches low stock or out-of-stock status.
- **Business problem it solves**: Prevents missed restocks and prolonged out-of-stock periods on high-velocity products.
- **Trigger**: `wc_low_stock` (`woocommerce_low_stock` and `woocommerce_no_stock`, with per-request single-dispatch guard and `dedup_window: 300`).
- **Workflow / Actions**:
  1. `send_email` sends an alert to `{{site.admin_email}}` with `product_name`, `product_id`, `sku`, and `stock_quantity`.
- **Applications & integrations**: WooCommerce, WordPress Mail (`wp_mail`).
- **Required credentials**: None (uses WordPress `wp_mail()`).
- **Configuration fields**: Optionally customize the recipient `to` address, subject, or message template.
- **Example usage**: Inventory drops to the WooCommerce low-stock threshold during a flash sale, alerting the operations manager within seconds.
- **Limitations & prerequisites**: Requires active WooCommerce with stock management enabled and reliable `wp_mail()` delivery; uses a 300-second deduplication window.

#### 9. WooCommerce Refund to Google Sheets (`wc_refund_google_sheets`)

- **Purpose**: Logs refunded WooCommerce order details to a Google Sheet via a Google Apps Script Web App.
- **Business problem it solves**: Keeps finance and support teams' refund ledgers updated automatically without exporting CSVs.
- **Trigger**: `wc_order_refunded` (`woocommerce_order_status_refunded`, `dedup_window: 300`).
- **Workflow / Actions**:
  1. `api_call` (`POST`) sends JSON containing `order_id`, `order_number`, `customer_name`, `customer_email`, `order_total`, `refund_amount`, `currency`, and `status` to your Apps Script `/exec` URL.
- **Applications & integrations**: WooCommerce, Google Sheets (via Apps Script `/exec`).
- **Required credentials**: None in API Credentials (uses your deployed Google Apps Script Web App `/exec` URL).
- **Configuration fields**: Replace `https://script.google.com/macros/s/YOUR_MACRO_ID/exec` with your deployed Apps Script Web App URL.
- **Example usage**: Every refunded order appends a clean accounting row with order total, refund amount, and currency.
- **Limitations & prerequisites**: Requires active WooCommerce and a deployed Google Apps Script Web App (ZapPress includes a built-in step-by-step Apps Script setup modal under **API Credentials → Google Sheets setup**).

#### 10. WooCommerce Payment to Razorpay Tracking (`wc_order_razorpay_tracking`)

- **Purpose**: Verifies Razorpay-paid WooCommerce orders by fetching payment status and method from Razorpay and saving them to WooCommerce order metadata.
- **Business problem it solves**: Provides authoritative payment method and capture status directly on WooCommerce orders for reconciliation and support.
- **Trigger**: `wc_order_paid` (`dedup_window: 300`).
- **Workflow / Actions**:
  1. `condition` checks `{{trigger.payment_method}}` `equals` `razorpay` (non-Razorpay orders halt cleanly without calling Razorpay).
  2. `razorpay_fetch_payment` (`GET /v1/payments/{id}`) fetches `{{trigger.transaction_id}}`.
  3. Two `response_mapping` steps save `_razorpay_payment_status` and `_razorpay_payment_method` to `wc_order_meta` on `{{trigger.order_id}}`.
- **Applications & integrations**: WooCommerce, Razorpay (`razorpay`).
- **Required credentials**: Razorpay Basic Auth (`Key ID` as Username, `Key Secret` as Password).
- **Configuration fields**: Bind your Razorpay credential on Step 2; verify your WooCommerce Razorpay gateway ID is `razorpay`.
- **Example usage**: A UPI or card payment completes via Razorpay and ZapPress records `_razorpay_payment_method` (`upi`, `card`, etc.) and `_razorpay_payment_status` on the order.
- **Limitations & prerequisites**: Requires active WooCommerce, Razorpay gateway orders with a non-empty `transaction_id`, and `dedup_window: 300`.

#### 11. WooCommerce Customer Spending VIP Alert (`wc_vip_spending_alert`)

- **Purpose**: Sends an email alert to the store admin when a completed order pushes a registered customer's lifetime spend above the VIP threshold (default `500`).
- **Business problem it solves**: Enables high-touch VIP outreach (thank-you notes, loyalty perks, account management) the moment a customer crosses a spending milestone.
- **Trigger**: `wc_order_completed` (`woocommerce_order_status_completed`, `dedup_window: 300`).
- **Workflow / Actions**:
  1. `condition` checks `{{trigger.customer_total_spent}}` `greater_than` `500`.
  2. `send_email` sends a VIP alert to `{{site.admin_email}}` with customer name, email, order number, order total, currency, and lifetime spend.
- **Applications & integrations**: WooCommerce, WordPress Mail (`wp_mail`).
- **Required credentials**: None.
- **Configuration fields**: Optionally adjust the `500` threshold in Step 1 (`condition`) or recipient email in Step 2 (`send_email`).
- **Example usage**: A returning customer's completed order brings their WooCommerce lifetime spend to `640.00`, triggering an instant VIP notification.
- **Limitations & prerequisites**: Requires active WooCommerce and `wp_mail()`. **Guest orders (`customer_id = 0`) default `customer_total_spent` conservatively to `0`** so a single guest checkout cannot falsely qualify as lifetime VIP spending.

---

### CRM & Lead Management

#### 12. WooCommerce to HubSpot CRM Sync (`woocommerce_hubspot_sync`)

- **Purpose**: Upserts WooCommerce customers as HubSpot CRM contacts whenever a new order is created and saves the HubSpot Contact ID back to the order.
- **Business problem it solves**: Keeps sales and marketing CRM contact records synchronized with store orders without manual CSV imports.
- **Trigger**: `wc_order_created`.
- **Workflow / Actions**:
  1. `api_call` (`POST https://api.hubapi.com/crm/v3/objects/contacts/batch/upsert`) upserts by `email` with `billing_email`, `billing_first_name`, and `billing_last_name` using `Bearer {{connections.hubspot.token}}`.
  2. `response_mapping` stores `{{steps.step_crm_post.results.0.id}}` into `post_meta` key `_hubspot_contact_id` on `{{trigger.order_id}}`.
- **Applications & integrations**: WooCommerce, HubSpot CRM (`hubspot` via `api_call`).
- **Required credentials**: HubSpot Private App Bearer Token (named `hubspot` or bound via `{{connections.hubspot.token}}`).
- **Configuration fields**: Create a HubSpot Bearer credential in **API Credentials** with `crm.objects.contacts.read` and `crm.objects.contacts.write` scopes.
- **Example usage**: Every new WooCommerce checkout creates or updates the customer's HubSpot contact and links the HubSpot ID to the order.
- **Limitations & prerequisites**: Requires active WooCommerce and a HubSpot Private App token.

#### 13. WordPress Registration to HubSpot (`wp_user_hubspot_sync`)

- **Purpose**: Automatically creates or updates a HubSpot CRM contact whenever a new WordPress user registers and stores the HubSpot ID in WordPress user meta.
- **Business problem it solves**: Ensures membership, community, or SaaS WordPress signups immediately enter your HubSpot CRM pipeline.
- **Trigger**: `wp_user_registered` (`user_register`, `dedup_window: 300`).
- **Workflow / Actions**:
  1. `api_call` (`POST https://api.hubapi.com/crm/v3/objects/contacts/batch/upsert`) upserts `user_email`, `first_name`, and `last_name`.
  2. `response_mapping` saves `{{steps.step_hubspot_upsert.results.0.id}}` to `user_meta` key `_hubspot_contact_id` on `{{trigger.user_id}}`.
- **Applications & integrations**: WordPress Core, HubSpot CRM (`hubspot` via `api_call`).
- **Required credentials**: HubSpot Private App Bearer Token.
- **Configuration fields**: Save your HubSpot Bearer token in **API Credentials** (`crm.objects.contacts.read` / `.write`).
- **Example usage**: A user registers on a WordPress membership portal and appears in HubSpot within seconds.
- **Limitations & prerequisites**: Requires a HubSpot Private App token; uses a 300-second deduplication window.

#### 14. Contact Form 7 to Brevo (`cf7_brevo_sync`)

- **Purpose**: Creates or updates a Brevo CRM contact whenever someone submits a Contact Form 7 form.
- **Business problem it solves**: Routes website contact/lead form inquiries directly into Brevo campaigns and CRM lists without manual export.
- **Trigger**: `cf7_form_submitted` (`wpcf7_before_send_mail`, default `form_id: 0` matches all forms).
- **Workflow / Actions**:
  1. `brevo_create_contact` (`POST /v3/contacts` with `updateEnabled: true`) sends `{{trigger.fields.your-email}}` and `{{trigger.fields.your-name}}`.
- **Applications & integrations**: Contact Form 7, Brevo (`brevo`).
- **Required credentials**: Brevo API Key (`API Key` auth type, sent via `api-key` header).
- **Configuration fields**: Bind your Brevo credential, optionally set `form_id` to target a specific CF7 form, and optionally provide `list_ids` or map custom CF7 field names.
- **Example usage**: A visitor submits a newsletter or demo request form and is added/updated in Brevo immediately.
- **Limitations & prerequisites**: Requires Contact Form 7 active; default field mapping expects `your-email` and `your-name` (editable if your form uses different field tags).

#### 15. WooCommerce Customer to Zoho CRM (`wc_customer_zoho_crm`)

- **Purpose**: Creates or updates a Zoho CRM lead whenever a WooCommerce order is created using Zoho's regional OAuth 2.0 API, and saves the Zoho Lead ID to WooCommerce order meta.
- **Business problem it solves**: Connects WooCommerce stores hosted globally to the matching regional Zoho CRM data center (`US`, `EU`, `IN`, `AU`).
- **Trigger**: `wc_order_created` (`dedup_window: 300`).
- **Workflow / Actions**:
  1. `zoho_crm_upsert_lead` (`POST /crm/v6/Leads/upsert`) maps `billing_email`, `billing_first_name`, `billing_last_name`, `billing_phone`, and `lead_source: WooCommerce`.
  2. `response_mapping` stores `{{steps.step_zoho_upsert_lead.lead_id}}` into `wc_order_meta` key `_zoho_lead_id`.
- **Applications & integrations**: WooCommerce, Zoho CRM (`zoho`).
- **Required credentials**: Zoho CRM OAuth 2.0 connection (`client_id`, `client_secret`, and explicit `data_center`: `zoho.com`, `zoho.eu`, `zoho.in`, or `zoho.com.au`), authorized in **API Credentials**.
- **Configuration fields**: Connect Zoho OAuth 2.0 for your account's exact region and bind the connection on Step 1.
- **Example usage**: An Indian or European WooCommerce store syncs order buyers into `zoho.in` or `zoho.eu` Leads automatically.
- **Limitations & prerequisites**: Requires active WooCommerce and a Zoho API Console OAuth app configured with ZapPress's callback URI and `ZohoCRM.modules.leads.ALL` (or write) scope.

---

### Marketing & Social Media

#### 16. WordPress Post Auto-Summarize & Share (`post_linkedin_ai_share`) *(Coming Soon — Read-Only Preview)*

- **Purpose**: Generates an AI summary of a newly published WordPress post using OpenAI and publishes it to LinkedIn with the article link.
- **Business problem it solves**: Automates social distribution for new blog content without manually drafting and pasting summaries into LinkedIn.
- **Trigger**: `wp_post_published`.
- **Workflow / Actions**:
  1. `openai_ai_action` (`ai_task: summary`) summarizes `{{trigger.post_title}}` and `{{trigger.post_content}}`.
  2. `linkedin_create_post` (`POST https://api.linkedin.com/rest/posts`) publishes `{{steps.step_ai_summary.text}} - Read more at {{trigger.post_url}}` with `visibility: PUBLIC`.
- **Applications & integrations**: WordPress Core, OpenAI (`openai`), LinkedIn (`linkedin`).
- **Required credentials**: OpenAI API Key (`Bearer Token`) + LinkedIn OAuth 2.0 connection (`openid`, `profile`, `w_member_social`).
- **Configuration fields**: Bind both OpenAI and LinkedIn connections; verify/populate your LinkedIn `author` URN (automatically discovered on OAuth connect via OIDC `/v2/userinfo`).
- **Example usage**: Publishing a company blog post automatically shares a crisp 2-sentence takeaway and link on the author's LinkedIn feed.
- **Limitations & prerequisites**: Requires approved LinkedIn Developer App products (*Sign In with LinkedIn using OpenID Connect* and *Share on LinkedIn*); LinkedIn access tokens expire and require reconnection when refresh tokens are absent.

#### 17. WooCommerce New Customer to Mailchimp (`wc_new_customer_mailchimp`)

- **Purpose**: Adds or updates WooCommerce order customers in a Mailchimp audience using idempotent email upsert and double opt-in (`pending`) by default.
- **Business problem it solves**: Grows your email marketing audience from store buyers while respecting double opt-in consent and avoiding duplicate subscriber errors.
- **Trigger**: `wc_order_created` (`dedup_window: 300`).
- **Workflow / Actions**:
  1. `mailchimp_add_subscriber` (`PUT /3.0/lists/{list_id}/members/{md5_email}`) sends `billing_email`, `billing_first_name`, `billing_last_name`, and `status_if_new: pending`.
- **Applications & integrations**: WooCommerce, Mailchimp (`mailchimp`).
- **Required credentials**: Mailchimp API Key (must include the data-center suffix, e.g. `-us21`).
- **Configuration fields**: Bind your Mailchimp credential and replace `YOUR_LIST_ID` with your Mailchimp Audience ID.
- **Example usage**: First-time store customers receive a Mailchimp confirmation email and are tagged with their first and last name.
- **Limitations & prerequisites**: Requires active WooCommerce, a valid Mailchimp Audience `list_id`, and a data-center-suffixed API key.

---

### Communication & Notifications

#### 18. WooCommerce New Order Alert via Telegram (`wc_order_telegram_alert`)

- **Purpose**: Sends an instant Telegram Bot notification to a chat or group whenever a new WooCommerce order is created.
- **Business problem it solves**: Gives store owners and fulfillment teams real-time mobile order visibility without refreshing wp-admin.
- **Trigger**: `wc_order_created`.
- **Workflow / Actions**:
  1. `telegram_send_message` sends `order_number`, `billing_name`, `billing_email`, `total`, and `status` to the configured `chat_id`.
- **Applications & integrations**: WooCommerce, Telegram (`telegram`).
- **Required credentials**: Telegram Bot Token (created via `@BotFather`, stored as `Bearer Token`).
- **Configuration fields**: Bind your Telegram credential and enter the numeric target `chat_id` (user, group, or channel ID).
- **Example usage**: Fulfillment staff get an immediate Telegram ping as soon as a new order arrives.
- **Limitations & prerequisites**: Requires active WooCommerce and that the bot has been started by the user or added to the target group/channel.

#### 19. WordPress New User Alert via Slack (`wp_new_user_slack_alert`)

- **Purpose**: Posts a Slack channel message whenever a new WordPress user account is registered.
- **Business problem it solves**: Keeps community managers, ops, or sales teams informed of new signups directly in Slack.
- **Trigger**: `wp_user_registered`.
- **Workflow / Actions**:
  1. `slack_post_message` posts `display_name`, `user_login`, `user_email`, and `user_id` to `#general` (configurable).
- **Applications & integrations**: WordPress Core, Slack (`slack`).
- **Required credentials**: Slack Bot User OAuth Token (`xoxb-...`, stored as `Bearer Token` with `chat:write` scope).
- **Configuration fields**: Bind your Slack credential and set the target `channel` (default `#general`).
- **Example usage**: Posting signup alerts to `#signups` or `#community-ops` when a new user registers.
- **Limitations & prerequisites**: The Slack bot app must be invited to private channels (or have `chat:write.public` for public channels).

#### 20. Workflow Failure Notification via Discord (`zappress_failure_discord_alert`)

- **Purpose**: Posts a formatted Discord alert via Incoming Webhook whenever any ZapPress workflow fails.
- **Business problem it solves**: Gives engineering or site-ops teams immediate visibility into broken API keys, expired tokens, or external outages.
- **Trigger**: `zappress_workflow_failed` (includes strict recursion guard so a failure in the alert workflow itself cannot loop).
- **Workflow / Actions**:
  1. `discord_send_message` posts `workflow_name`, `workflow_id`, `step_id`, `step_type`, `error_message`, and `failed_at`.
- **Applications & integrations**: ZapPress Internal Events, Discord (`discord`).
- **Required credentials**: Discord Incoming Webhook URL (saved under **API Credentials** as Discord Webhook).
- **Configuration fields**: Bind your Discord Webhook credential on Step 1.
- **Example usage**: An expired OpenAI key causes a workflow failure, and `#ops-alerts` on Discord receives the exact step and error summary immediately.
- **Limitations & prerequisites**: Requires a valid Discord channel webhook URL.

---

### Forms & Data Management

#### 21. Contact Lead Webhook to Google Sheets (`webhook_google_sheets_lead`)

- **Purpose**: Receives custom inbound JSON webhook payloads and appends each lead as a row in a Google Sheet.
- **Business problem it solves**: Captures leads from landing pages, external apps, or static sites directly into Google Sheets without intermediate paid connectors.
- **Trigger**: `webhook` (auto-generates a 32-character `webhook_token` on import).
- **Workflow / Actions**:
  1. `api_call` (`POST`) sends `name`, `email`, `message`, and `site_url` to your Google Apps Script `/exec` URL.
- **Applications & integrations**: Inbound Webhook, Google Sheets (via Apps Script `/exec`).
- **Required credentials**: None in API Credentials (uses your deployed Google Apps Script Web App `/exec` URL).
- **Configuration fields**: Replace `YOUR_MACRO_ID` with your Apps Script `/exec` URL and configure your sender to POST JSON (`name`, `email`, `message`) to the workflow's webhook URL.
- **Example usage**: Forwarding lead captures from a custom Webflow/Next.js microsite into a shared Google Sheet.
- **Limitations & prerequisites**: Requires deploying a Google Apps Script Web App (instructions available in-app via **API Credentials → Google Sheets setup**).

#### 22. Contact Form 7 to Google Sheets (`cf7_google_sheets`)

- **Purpose**: Appends a new row to a Google Sheet every time a visitor submits a Contact Form 7 form.
- **Business problem it solves**: Turns Contact Form 7 submissions into a structured, shareable spreadsheet log automatically.
- **Trigger**: `cf7_form_submitted` (default `form_id: 0` matches all forms).
- **Workflow / Actions**:
  1. `api_call` (`POST`) sends `Submitted at`, `Form`, `Name` (`your-name`), `Email` (`your-email`), `Subject` (`your-subject`), `Message` (`your-message`), and `Page` (`page_url`) to your Apps Script `/exec` URL.
- **Applications & integrations**: Contact Form 7, Google Sheets (via Apps Script `/exec`).
- **Required credentials**: None in API Credentials (uses your deployed Google Apps Script `/exec` URL).
- **Configuration fields**: Replace `YOUR_MACRO_ID` with your Apps Script `/exec` URL; optionally set `form_id` to filter to one specific CF7 form.
- **Example usage**: Logging all contact inquiries with timestamps and referring page URLs into a Google Sheet for your support team.
- **Limitations & prerequisites**: Requires Contact Form 7 active; default payload assumes standard CF7 field names (`your-name`, `your-email`, `your-subject`, `your-message`).

#### 23. WooCommerce Order to Google Sheets (`wc_order_google_sheets`)

- **Purpose**: Appends a row to a Google Sheet via Apps Script whenever a new WooCommerce order is created.
- **Business problem it solves**: Gives non-technical operations or accounting staff a live spreadsheet view of incoming store orders.
- **Trigger**: `wc_order_created` (`dedup_window: 300`).
- **Workflow / Actions**:
  1. `api_call` (`POST`) sends `order_id`, `order_number`, `customer_name`, `customer_email`, `customer_phone`, `total`, `currency`, and `status` to your Apps Script `/exec` URL.
- **Applications & integrations**: WooCommerce, Google Sheets (via Apps Script `/exec`).
- **Required credentials**: None in API Credentials (uses your deployed Google Apps Script `/exec` URL).
- **Configuration fields**: Replace `YOUR_MACRO_ID` with your deployed Google Apps Script `/exec` URL.
- **Example usage**: Maintaining a live daily fulfillment tracker in Google Sheets for warehouse staff.
- **Limitations & prerequisites**: Requires active WooCommerce and a deployed Google Apps Script Web App; includes a 300-second deduplication window.

#### 24. WooCommerce Order to Airtable (`wc_order_airtable`)

- **Purpose**: Creates a new record in an Airtable base table whenever a WooCommerce order is created.
- **Business problem it solves**: Feeds e-commerce orders into Airtable for custom fulfillment boards, production tracking, or reporting.
- **Trigger**: `wc_order_created` (`dedup_window: 300`).
- **Workflow / Actions**:
  1. `airtable_create_record` (`POST https://api.airtable.com/v0/{baseId}/{tableName}`) writes `Order ID`, `Order Number`, `Customer Name`, `Customer Email`, `Total`, `Currency`, and `Status` into the `Orders` table.
- **Applications & integrations**: WooCommerce, Airtable (`airtable`).
- **Required credentials**: Airtable Personal Access Token (`Bearer Token` with `data.records:write` scope).
- **Configuration fields**: Bind your Airtable credential, replace `YOUR_BASE_ID` with your `app...` Base ID, and ensure your Airtable table (`Orders` by default) has matching column names.
- **Example usage**: Syncing custom print-on-demand or made-to-order WooCommerce orders into an Airtable production pipeline.
- **Limitations & prerequisites**: Requires active WooCommerce and matching Airtable field names/types.

#### 25. WordPress Form to Notion Database (`cf7_notion_database`)

- **Purpose**: Creates a new page in a Notion database whenever someone submits a Contact Form 7 form.
- **Business problem it solves**: Captures form submissions directly into a team's Notion CRM, bug tracker, or editorial inbox.
- **Trigger**: `cf7_form_submitted` (default `form_id: 0`).
- **Workflow / Actions**:
  1. `notion_create_page` (`POST https://api.notion.com/v1/pages`, `Notion-Version: 2022-06-28`) populates `Name` (title), `Email` (email), and `Message` (rich_text) properties.
- **Applications & integrations**: Contact Form 7, Notion (`notion`).
- **Required credentials**: Notion Internal Integration Token (`Bearer Token`).
- **Configuration fields**: Bind your Notion credential, enter your `database_id`, share the target Notion database with your integration, and verify property names (`Name`, `Email`, `Message`).
- **Example usage**: Routing Contact Form 7 project inquiries into a Notion "Client Leads" database.
- **Limitations & prerequisites**: Requires Contact Form 7 active and explicit database sharing with the Notion integration in Notion's UI.

---

## Workflow Builder

The **Workflows** screen lists all your saved automations with live **Active / Paused** toggles, step summaries, **Run now** manual testing, quick **Logs** access, and search/status filtering.

![ZapPress Workflows List](assets/screenshots/workflows.png)

Clicking **Create Workflow** or **Edit** opens the visual **Workflow Builder**, where you configure a single Trigger card at the top and chain **Condition** filters and **Action** steps below it—with a dynamic **Variables** picker for `{{trigger.*}}`, `{{steps.*}}`, `{{connections.*}}`, and `{{site.*}}` placeholders.

![ZapPress Workflow Editor](assets/screenshots/workflow-editor.png)

---

## Triggers, Conditions, and Actions

### Available Triggers

| Category | Trigger ID | WordPress / Plugin Hook |
|---|---|---|
| **WordPress Core** | `wp_user_registered` | `user_register` |
| **WordPress Core** | `wp_user_login` | `wp_login` |
| **WordPress Core** | `wp_post_published` | `transition_post_status` (non-`publish` → `publish`) |
| **WordPress Core** | `wp_post_updated` | `post_updated` |
| **WordPress Core** | `wp_comment_added` | `comment_post` |
| **Contact Form 7** | `cf7_form_submitted` | `wpcf7_before_send_mail` (optional `form_id` filter) |
| **WooCommerce** | `wc_order_created` | `woocommerce_new_order` |
| **WooCommerce** | `wc_order_paid` | `woocommerce_payment_complete` |
| **WooCommerce** | `wc_order_completed` | `woocommerce_order_status_completed` |
| **WooCommerce** | `wc_order_refunded` | `woocommerce_order_status_refunded` |
| **WooCommerce** | `wc_product_created` | `woocommerce_new_product` |
| **WooCommerce** | `wc_product_updated` | `woocommerce_update_product` |
| **WooCommerce** | `wc_product_review_added` | `comment_post` (product review filter) |
| **WooCommerce** | `wc_low_stock` | `woocommerce_low_stock` & `woocommerce_no_stock` |
| **ZapPress Internal** | `zappress_workflow_failed` | `zappress_workflow_failed` (with recursion guard) |
| **Scheduler** | `scheduler` | WP-Cron 1-minute heartbeat (`zappress_scheduler_cron_event`) |
| **Inbound Webhook** | `webhook` | `POST/GET /wp-json/zappress/v1/webhook/{token}` |

### Conditional Logic (`condition`)

Place a `condition` step anywhere in a workflow to halt execution cleanly when criteria are not met. Supported operators:
`equals`, `not_equals`, `contains`, `starts_with`, `ends_with`, `greater_than`, `less_than`, `is_empty`, `is_not_empty`.

### Core Step Types

- **`api_call`**: Outbound HTTP (`GET`, `POST`, `PUT`, `PATCH`, `DELETE`) with connection auth injection, inline step testing, and SSRF protection.
- **`send_email`**: Sends email via `wp_mail()`.
- **`create_post`**: Inserts WordPress posts/pages/custom post types (templates default to `draft`).
- **`response_mapping`**: Writes step outputs to `user_meta`, `post_meta`, `wc_order_meta` (HPOS & Legacy CPT compatible), or `acf` fields.
- **Native Action Steps**: `openai_ai_action`, `linkedin_create_post`, `wc_update_product`, `telegram_send_message`, `whatsapp_send_template`, `slack_post_message`, `discord_send_message`, `airtable_create_record`, `mailchimp_add_subscriber`, `brevo_create_contact`, `razorpay_fetch_payment`, `notion_create_page`, `zoho_crm_upsert_lead`.

---

## Integration Connections & Credential Setup

Under **API Credentials** (and **Help & Docs**), ZapPress provides guided setup instructions, required OAuth scopes/permissions, and 5 authentication types:

- **Bearer Token (`bearer`)** — OpenAI, HubSpot, Telegram, WhatsApp, Slack, Discord, Airtable, Mailchimp, Notion
- **OAuth 2.0 Authorization Code (`oauth2`)** — LinkedIn (`openid`, `profile`, `w_member_social`) and Zoho CRM (with explicit region selector: `zoho.com`, `zoho.eu`, `zoho.in`, `zoho.com.au`)
- **API Key (`apikey`)** — Brevo (`api-key` header) and query/header API keys
- **Basic Auth (`basic`)** — Razorpay (`Key ID` / `Key Secret`) and HTTP Basic endpoints
- **Custom HTTP Headers (`custom`)** — Arbitrary key-value header pairs

![ZapPress Help & Documentation](assets/screenshots/help.png)

---

## Installation Instructions

### Option A — Upload Plugin ZIP (Recommended)

1. Download or build `zappress-v1.0.0.zip` (using `.\package-plugin.ps1`).
2. In WordPress Admin, go to **Plugins → Add New → Upload Plugin**.
3. Select the ZIP file, click **Install Now**, and then **Activate Plugin**.

### Option B — Manual Installation

1. Copy the `zappress` folder into `/wp-content/plugins/zappress/`.
2. Activate **ZapPress** from **Plugins → Installed Plugins**.

On activation, ZapPress creates 4 custom tables (`wp_zappress_workflows`, `wp_zappress_connections`, `wp_zappress_logs`, `wp_zappress_retries`) and registers its top-level **ZapPress** admin menu (`manage_options` capability required).

---

## Initial Configuration

1. Open **ZapPress → Settings** to review:
   - **Max Retry Attempts**: `1`, `3` (default), `5`, or `10` (API accepts `0–10`).
   - **Retry Delay Interval**: `1m`, `5m` (default), or `1h`.
   - **Failure Notifications**: Toggle **Email notifications** (defaults to enabled, sent to site admin email) and optional **Webhook notifications** (with SSRF-validated URL).
2. Open **ZapPress → API Credentials** to add credentials for the external services you plan to use, or follow **ZapPress → Help & Docs** for step-by-step app creation guides.

---

## Creating an Automation from a Template

1. Navigate to **ZapPress → Templates**.
2. Filter by category or search by keyword, and click **Preview** to inspect the trigger and steps.
3. Click **Import Template**. ZapPress creates a new workflow in **`paused`** status (and generates a unique `webhook_token` if the template uses a `webhook` trigger).
4. Open the imported workflow in the **Workflow Builder**, bind your saved credential(s) and required IDs (such as `list_id`, `chat_id`, `database_id`, or Apps Script `/exec` URL), click **Save Workflow**, test with **Run now**, and toggle it **Active**.

---

## Creating a Custom Workflow

1. Navigate to **ZapPress → Workflows** and click **+ Create Workflow**.
2. Name your workflow and choose a **Trigger Event** (WordPress, WooCommerce, Contact Form 7, Scheduler, or Inbound Webhook).
3. Click **+ Add First Step** (and **+ Add Step** for subsequent steps) to add Conditions, Native Actions, Emails, Posts, Response Mappings, or `api_call` HTTP requests.
4. Use the **Variables** picker to insert dynamic values like `{{trigger.billing_email}}` or `{{steps.step_1.text}}`.
5. Click **Save Workflow** and switch the workflow toggle to **Active** when ready.

---

## Execution History & Logs

Open **ZapPress → Execution Logs** to monitor every run:

- Filter by **Workflow** or **Outcome** (`All Outcomes`, `Success Only`, `Failed Only`), paginated at 25 runs per page.
- Click **Inspect** on any row to open the detail drawer with:
  - Plain-language summary ("What happened") and retry status.
  - Sanitized technical error message.
  - Per-step request/response payloads and `context_snapshot` JSON (with secrets automatically redacted).

---

## Scheduled Automations

Selecting the **Clock-based Scheduler** (`scheduler`) trigger lets you run workflows automatically on:

- Preset intervals: `every_minute`, `every_5_minutes`, `hourly`, `daily`, `weekly`, `monthly` (with visual time/day selectors).
- Custom **5-field cron expressions** (e.g., `*/15 * * * *`), validated server-side (`ZapPress_Scheduler::validate_trigger_config()`) and in the UI.
- Built-in atomic token-owned cron locking, 60-minute catch-up window, and DST fall-back occurrence protection.

> **Note:** WP-Cron triggers when your site receives traffic. For exact-minute timing on low-traffic sites, configure a real system cron job to ping `wp-cron.php` every minute.

---

## Security & Credential Handling

- **Encryption at Rest**: Credentials are encrypted with authenticated `AES-256-GCM` using `HKDF-SHA256` keys derived from WordPress's `AUTH_KEY`/`SECURE_AUTH_KEY` salts (with read fallback for legacy `AES-256-CTR` records).
- **Zero Secret Exposure**: Credentials are never returned unmasked to the frontend, never embedded in templates, and redacted from logs (`/bot[REDACTED]`, `/api/webhooks/[REDACTED]`, Authorization headers, and JSON/form secret keys).
- **OAuth 2.0 Protection**: Single-use SHA-256-hashed `state` tokens bound to the initiating WordPress user, exact redirect URI validation, and allowlisted regional endpoints for Zoho CRM.
- **Outbound SSRF Protection**: `ZapPress_API_Action::validate_outbound_url()` blocks loopback, private, link-local, and cloud-metadata IPv4/IPv6 ranges, rejects URL-embedded credentials, and validates redirects (up to 5 hops).
- **Webhook Verification**: Inbound webhooks support optional `HMAC-SHA256` raw-body signature verification and `X-Idempotency-Key` deduplication.

---

## Requirements & Compatibility

- **WordPress**: `5.8` or higher (tested locally on WordPress `7.2`)
- **PHP**: `7.4` or higher (with OpenSSL extension for `AES-256-GCM`)
- **Optional Plugins**:
  - **WooCommerce** (verified locally with WooCommerce `11.3.2` across Legacy CPT, HPOS-only, and HPOS + Sync order storage)
  - **Contact Form 7** (required for `cf7_form_submitted` templates)
  - **Advanced Custom Fields (ACF)** (optional for `acf` `response_mapping` targets)

---

## Known Limitations

- **External Accounts Required**: ZapPress does not bundle API credits or third-party accounts; you must supply your own API keys, OAuth apps, or deployed Apps Script URLs.
- **WP-Cron Dependency**: Scheduled automations rely on WordPress Cron unless an external/system cron triggers `wp-cron.php`.
- **VIP Spending Guest Limitation**: In `wc_vip_spending_alert`, guest orders (`customer_id = 0`) default `customer_total_spent` to `0` so a single guest order cannot falsely trigger a lifetime VIP alert.

---

## Frequently Asked Questions

**Do I need a paid ZapPress subscription or per-task plan?**  
No. ZapPress runs on your own WordPress server with no per-task fees. You only need accounts/API keys for the external services you choose to connect.

**Will importing a template immediately start sending emails or API requests?**  
No. Every imported template is created in **Paused** status so you can connect your credentials, review field mappings, and test before activating it.

**Does ZapPress work with WooCommerce High-Performance Order Storage (HPOS)?**  
Yes. WooCommerce order triggers and `wc_order_meta` response mappings use WooCommerce CRUD APIs (`wc_get_order()`, `update_meta_data()`, `save()`) and have been locally verified with Legacy CPT, HPOS-only, and HPOS + Sync modes.

**What happens if WordPress security salts in `wp-config.php` change?**  
ZapPress detects decryption failures via `zappress_decryption_failed` and displays an admin notice prompting you to re-enter affected credentials under **ZapPress → API Credentials**.

---

## Support & Contributing

- **Author**: Aashish Kumar Jangid ([GitHub](https://github.com/a4ashishjangid))
- **Repository**: [github.com/a4ashishjangid/zappress](https://github.com/a4ashishjangid/zappress/)
- **Custom Integrations & Support**: [a4ashishjangid@gmail.com](mailto:a4ashishjangid@gmail.com)
- **License**: GPL-2.0+ ([www.gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html))
