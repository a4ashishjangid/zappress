/**
 * Metadata and concise summary helpers for the Workflow Builder nodes.
 */

export const CORE_ACTIONS = [
  {
    type: 'condition',
    label: 'Condition Filter',
    description: 'Only continue this workflow if a trigger or step value matches your rule.',
    category: 'core',
    kind: 'ZapPress Logic',
    authLabel: 'Built-in',
  },
  {
    type: 'api_call',
    label: 'HTTP / API Request',
    description: 'Send a custom GET, POST, PUT, or PATCH request to any REST API or webhook.',
    category: 'core',
    kind: 'ZapPress Core',
    authLabel: 'Optional Auth',
  },
  {
    type: 'send_email',
    label: 'Send Email',
    description: 'Send a formatted notification or transactional email via WordPress.',
    category: 'core',
    kind: 'ZapPress Core',
    authLabel: 'Built-in',
  },
  {
    type: 'create_post',
    label: 'Create WordPress Post',
    description: 'Publish or draft a new WordPress post, page, or custom post type.',
    category: 'core',
    kind: 'ZapPress Core',
    authLabel: 'Built-in',
  },
  {
    type: 'response_mapping',
    label: 'Map Response to Meta',
    description: 'Save data returned by an earlier step into WordPress user, post, or order meta.',
    category: 'core',
    kind: 'ZapPress Core',
    authLabel: 'Built-in',
  },
];

export const INTEGRATION_ACTION_META = {
  openai_ai_action: {
    description: 'Generate copy, translate posts, summarize text, or analyze sentiment with OpenAI.',
    category: 'ai',
  },
  linkedin_create_post: {
    description: 'Publish a text or link update to a connected LinkedIn member profile.',
    category: 'messaging',
  },
  wc_update_product: {
    description: 'Update WooCommerce product description and short description via CRUD.',
    category: 'commerce',
  },
  telegram_send_message: {
    description: 'Send an instant message to a Telegram chat or channel via Bot API.',
    category: 'messaging',
  },
  whatsapp_send_template: {
    description: 'Send an approved WhatsApp Cloud API template message to a customer.',
    category: 'messaging',
  },
  slack_post_message: {
    description: 'Post a formatted alert or update to a Slack channel.',
    category: 'messaging',
  },
  discord_send_message: {
    description: 'Send a notification message to a Discord channel via webhook.',
    category: 'messaging',
  },
  airtable_create_record: {
    description: 'Insert a new structured record into an Airtable base and table.',
    category: 'commerce',
  },
  mailchimp_add_subscriber: {
    description: 'Add or update a subscriber contact in a Mailchimp audience list.',
    category: 'crm',
  },
  brevo_create_contact: {
    description: 'Create or update a contact and assign lists in Brevo.',
    category: 'crm',
  },
  razorpay_fetch_payment: {
    description: 'Retrieve verified payment details and status from Razorpay.',
    category: 'commerce',
  },
  notion_create_page: {
    description: 'Create a new page entry inside a Notion database.',
    category: 'commerce',
  },
  zoho_crm_upsert_lead: {
    description: 'Create or update a lead record in Zoho CRM.',
    category: 'crm',
  },
};

export const PICKER_CATEGORIES = [
  { id: 'all', label: 'All Steps' },
  { id: 'core', label: 'Core & Logic' },
  { id: 'ai', label: 'AI & Content' },
  { id: 'messaging', label: 'Messaging & Social' },
  { id: 'crm', label: 'CRM & Marketing' },
  { id: 'commerce', label: 'Data & Commerce' },
];

export const TRIGGER_LABELS = {
  wp_post_published: 'WordPress · Post Published',
  wp_post_updated: 'WordPress · Post Updated',
  wp_user_registered: 'WordPress · User Registered',
  wp_user_login: 'WordPress · User Login',
  wp_comment_added: 'WordPress · Comment Added',
  cf7_form_submitted: 'Contact Form 7 · Form Submitted',
  wc_order_created: 'WooCommerce · Order Created',
  wc_order_paid: 'WooCommerce · Order Paid',
  wc_order_completed: 'WooCommerce · Order Completed',
  wc_order_refunded: 'WooCommerce · Order Refunded',
  wc_product_created: 'WooCommerce · Product Created',
  wc_product_updated: 'WooCommerce · Product Updated',
  wc_product_review_added: 'WooCommerce · Product Review Added',
  wc_low_stock: 'WooCommerce · Low Stock',
  zappress_workflow_failed: 'ZapPress · Workflow Failed',
  scheduler: 'Scheduler · Timed Trigger',
  webhook: 'Webhook · Inbound HTTP Request',
};

export function getStepSummary(step) {
  const cfg = step?.config || {};
  switch (step?.type) {
    case 'condition':
      if (!cfg.field_value && !cfg.compare_value) return 'Configure filter rule';
      return `${cfg.field_value || '(value)'} ${(cfg.operator || 'equals').replace(/_/g, ' ')} ${cfg.compare_value || ''}`.trim();
    case 'api_call':
      return cfg.url ? `${cfg.method || 'POST'} ${cfg.url}` : `${cfg.method || 'POST'} request`;
    case 'send_email':
      return cfg.to ? `To: ${cfg.to}${cfg.subject ? ` · ${cfg.subject}` : ''}` : 'Configure recipient & message';
    case 'create_post':
      return cfg.title ? `${cfg.post_status || 'draft'}: ${cfg.title}` : `New ${cfg.post_type || 'post'}`;
    case 'response_mapping':
      return cfg.destination_key ? `${cfg.destination_type || 'user_meta'} → ${cfg.destination_key}` : 'Map previous step output';
    case 'openai_ai_action':
      return cfg.ai_task ? `Task: ${cfg.ai_task.replace(/_/g, ' ')}` : 'OpenAI prompt';
    case 'linkedin_create_post':
      return cfg.visibility ? `Visibility: ${cfg.visibility}` : 'Publish LinkedIn post';
    case 'wc_update_product':
      return cfg.product_id ? `Product: ${cfg.product_id}` : 'Update WooCommerce product';
    case 'telegram_send_message':
      return cfg.chat_id ? `Chat: ${cfg.chat_id}` : 'Send Telegram message';
    case 'whatsapp_send_template':
      return cfg.template_name ? `Template: ${cfg.template_name}` : 'Send WhatsApp template';
    case 'slack_post_message':
      return cfg.channel ? `Channel: ${cfg.channel}` : 'Post to Slack';
    case 'discord_send_message':
      return cfg.content ? cfg.content.slice(0, 60) : 'Send Discord webhook message';
    case 'airtable_create_record':
      return cfg.table_name ? `Table: ${cfg.table_name}` : 'Create Airtable record';
    case 'mailchimp_add_subscriber':
      return cfg.email ? `Subscriber: ${cfg.email}` : 'Add Mailchimp subscriber';
    case 'brevo_create_contact':
      return cfg.email ? `Contact: ${cfg.email}` : 'Create Brevo contact';
    case 'razorpay_fetch_payment':
      return cfg.payment_id ? `Payment: ${cfg.payment_id}` : 'Fetch Razorpay payment';
    case 'notion_create_page':
      return cfg.title_value ? `Page: ${cfg.title_value}` : 'Create Notion database page';
    case 'zoho_crm_upsert_lead':
      return cfg.email ? `Lead: ${cfg.email}` : 'Upsert Zoho CRM lead';
    default:
      return '';
  }
}
