import React, { useState, useEffect, useRef } from 'react';
import { Plus, Trash, Play, Pause, Edit, ArrowRight, ArrowDown, ChevronUp, ChevronDown, Check, RefreshCw, Send, AlertTriangle, Share2, Search, Zap, GitBranch, FileText, ChevronsUpDown, ArrowLeft } from 'lucide-react';
import VariableSelector from './VariableSelector';
import GoogleSheetSetup from './GoogleSheetSetup';
import StepPickerModal from './builder/StepPickerModal';
import BuilderInspectorDrawer from './builder/BuilderInspectorDrawer';
import { TRIGGER_LABELS, getStepSummary } from './builder/builderMeta';
import { describeSchedule, buildCron, defaultSchedule, validateScheduleConfig, WEEKDAYS, pad } from '../utils/schedule';
import { useUI } from '../context/UIContext';
import { IntegrationBadge, resolveStepIntegration, resolveSourceIntegration } from '../data/integrationLogos';

/**
 * Workflows Component
 * Renders the main workflow manager wizard including trigger choices, execution step logic list,
 * conditional logic gates, API test triggers, status pausing/activation, and workflow deletions.
 *
 * @param {object} props
 * @param {function} props.apiRequest REST client request helper
 */
export default function Workflows({ apiRequest, openLogs }) {
  const { showSuccess, showError, showInfo, confirm } = useUI();
  const [workflows, setWorkflows] = useState([]);
  const [loading, setLoading] = useState(true);
  const [editingWorkflow, setEditingWorkflow] = useState(null);
  const [showWizard, setShowWizard] = useState(false);
  // Filter & Search states
  const [searchTerm, setSearchTerm] = useState('');
  const [filterStatus, setFilterStatus] = useState('all');

  // Wizard State
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [triggerType, setTriggerType] = useState('wp_post_published');
  const [triggerConfig, setTriggerConfig] = useState({});
  const [steps, setSteps] = useState([]);
  // Snapshot of the builder when opened, used to detect unsaved changes.
  const snapshotRef = useRef('');
  const currentSnapshot = () => JSON.stringify({ name, description, triggerType, triggerConfig, steps });
  const isDirty = showWizard && snapshotRef.current !== '' && snapshotRef.current !== currentSnapshot();

  // API Tester logs
  const [testResults, setTestResults] = useState({});
  const [testingStepId, setTestingStepId] = useState(null);
  const [connections, setConnections] = useState([]);
  const [integrationsRegistry, setIntegrationsRegistry] = useState([]);
  const [stepPickerOpen, setStepPickerOpen] = useState(false);
  const [notesOpen, setNotesOpen] = useState(false);
  const [triggerCollapsed, setTriggerCollapsed] = useState(false);
  const [collapsedSteps, setCollapsedSteps] = useState({});
  const [lastTrigger, setLastTrigger] = useState(null);
  const [sheetSetupIdx, setSheetSetupIdx] = useState(null); // step index whose URL the Google Sheet guide fills
  const [cf7, setCf7] = useState(null); // { active, forms } once loaded
  const [runningId, setRunningId] = useState(null);
  const [menuOpenId, setMenuOpenId] = useState(null);
  const importInputRef = useRef(null);

  const toggleStepCollapse = (stepId) => {
    setCollapsedSteps((prev) => ({ ...prev, [stepId]: !prev[stepId] }));
  };

  const allStepsCollapsed = steps.length > 0 && steps.every((s) => !!collapsedSteps[s.id]);
  const toggleAllCollapse = () => {
    if (allStepsCollapsed && triggerCollapsed) {
      setTriggerCollapsed(false);
      setCollapsedSteps({});
    } else {
      setTriggerCollapsed(true);
      const next = {};
      steps.forEach((s) => { next[s.id] = true; });
      setCollapsedSteps(next);
    }
  };

  const fetchWorkflows = async (silent = false) => {
    if (!silent) setLoading(true);
    try {
      const data = await apiRequest('/workflows');
      if (data) setWorkflows(data);
    } catch (err) {
      console.error(err);
    } finally {
      if (!silent) setLoading(false);
    }
  };

  useEffect(() => {
    fetchWorkflows();
    apiRequest('/connections').then(data => {
      if (data) setConnections(data);
    }).catch(err => console.error(err));
    apiRequest('/integrations').then(data => {
      if (Array.isArray(data)) setIntegrationsRegistry(data);
    }).catch(() => {});
  }, []);

  const refreshLastTrigger = async (id) => {
    if (!id) { setLastTrigger(null); return; }
    try {
      const res = await apiRequest(`/workflows/${id}/last-trigger`);
      setLastTrigger(res && res.data ? res : null);
    } catch (err) { setLastTrigger(null); }
  };

  // Contact Form 7 forms, only when that trigger is chosen.
  useEffect(() => {
    if (showWizard && triggerType === 'cf7_form_submitted' && !cf7) {
      apiRequest('/cf7/forms').then((d) => d && setCf7(d)).catch(() => setCf7({ active: false, forms: [] }));
    }
  }, [showWizard, triggerType]);

  useEffect(() => {
    if (showWizard && editingWorkflow) refreshLastTrigger(editingWorkflow);
    else setLastTrigger(null);
  }, [showWizard, editingWorkflow]);

  const handleRunNow = async (w) => {
    const ok = await confirm({
      title: `Run "${w.name}" now?`,
      message: 'This performs the workflow\'s real actions right now (API calls, emails, posts, saved fields). It uses the data from the last time the workflow really ran; if it has not run yet, placeholders such as {{trigger.…}} will be blank.',
      confirmLabel: 'Run Now',
      cancelLabel: 'Cancel',
    });
    if (!ok) return;
    setRunningId(w.id);
    try {
      const res = await apiRequest(`/workflows/${w.id}/run`, { method: 'POST', body: JSON.stringify({}) });
      const note = res.sample === 'none' ? ' (no earlier data was available, so trigger placeholders were blank)' : '';
      if (res.success) {
        showSuccess(`Run finished successfully in ${res.duration_ms} ms${note}. See Execution Logs for details.`);
      } else {
        showError(`Run failed: ${res.error || 'see Execution Logs for details'}${note}`);
      }
    } catch (err) {
      showError('Could not run workflow: ' + err.message);
    } finally {
      setRunningId(null);
    }
  };

  const SECRET_KEY = /auth|token|secret|password|api[-_ ]?key/i;

  const handleDuplicate = async (w) => {
    setMenuOpenId(null);
    try {
      const cfg = { ...(w.trigger_config || {}) };
      delete cfg.webhook_token; // each webhook workflow needs its own URL
      await apiRequest('/workflows', {
        method: 'POST',
        body: JSON.stringify({
          name: `${w.name} (copy)`,
          description: w.description,
          trigger_type: w.trigger_type,
          trigger_config: cfg,
          steps: w.steps || [],
          status: 'paused',
        }),
      });
      showSuccess('Duplicated as a paused copy.');
      fetchWorkflows(true);
    } catch (err) {
      showError('Could not duplicate: ' + err.message);
    }
  };

  const handleExport = (w) => {
    setMenuOpenId(null);
    let strippedSecrets = 0;
    const steps = (w.steps || []).map((st) => {
      const config = JSON.parse(JSON.stringify(st.config || {}));
      if (config.connection_id) config.connection_id = ''; // ids only mean something on this site
      if (Array.isArray(config.headers)) {
        config.headers = config.headers.map((h) => {
          if (SECRET_KEY.test(h.key || '') && h.value && !String(h.value).includes('{{')) {
            strippedSecrets += 1;
            return { ...h, value: '' };
          }
          return h;
        });
      }
      return { ...st, config };
    });
    const cfg = { ...(w.trigger_config || {}) };
    delete cfg.webhook_token;

    const payload = {
      zappress: 'workflow',
      format: 1,
      exported_at: new Date().toISOString(),
      workflow: { name: w.name, description: w.description, trigger_type: w.trigger_type, trigger_config: cfg, steps },
    };
    const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${(w.name || 'workflow').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '') || 'workflow'}.zappress.json`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
    showInfo(
      'Exported. Saved credentials, webhook URL' + (strippedSecrets ? ` and ${strippedSecrets} secret header value${strippedSecrets === 1 ? '' : 's'}` : '') +
      ' were left out. Check request bodies for secrets before sharing the file.'
    );
  };

  const handleImportFile = async (e) => {
    const file = e.target.files && e.target.files[0];
    e.target.value = '';
    if (!file) return;
    if (file.size > 1024 * 1024) { showError('That file is too large to be a workflow export.'); return; }
    let data;
    try {
      data = JSON.parse(await file.text());
    } catch (err) {
      showError('That file is not valid JSON.');
      return;
    }
    const wf = data && data.zappress === 'workflow' ? data.workflow : null;
    if (!wf || typeof wf.name !== 'string' || typeof wf.trigger_type !== 'string' || !Array.isArray(wf.steps)) {
      showError('That does not look like a ZapPress workflow export.');
      return;
    }
    const ok = await confirm({
      title: `Import "${wf.name}"?`,
      message: `It has ${wf.steps.length} step${wf.steps.length === 1 ? '' : 's'} and will be added as a paused workflow. Only import files from sources you trust: review every step, and choose your own API credentials, before activating it.`,
      confirmLabel: 'Import',
      cancelLabel: 'Cancel',
    });
    if (!ok) return;
    try {
      const cfg = { ...(wf.trigger_config || {}) };
      delete cfg.webhook_token;
      await apiRequest('/workflows', {
        method: 'POST',
        body: JSON.stringify({
          name: `${wf.name} (imported)`,
          description: wf.description || '',
          trigger_type: wf.trigger_type,
          trigger_config: cfg,
          steps: wf.steps,
          status: 'paused',
        }),
      });
      showSuccess('Imported as a paused workflow. Open it to pick your credentials, then activate it.');
      fetchWorkflows(true);
    } catch (err) {
      showError('Import failed: ' + err.message);
    }
  };

  const handleCreateNew = () => {
    setName('New Workflow');
    setDescription('');
    setTriggerType('wp_post_published');
    setTriggerConfig({});
    setSteps([]);
    setEditingWorkflow(null);
    setTriggerCollapsed(false);
    setCollapsedSteps({});
    snapshotRef.current = JSON.stringify({ name: 'New Workflow', description: '', triggerType: 'wp_post_published', triggerConfig: {}, steps: [] });
    setShowWizard(true);
  };

  const handleEdit = (w) => {
    setEditingWorkflow(w.id);
    setName(w.name);
    setDescription(w.description);
    setTriggerType(w.trigger_type);
    setTriggerConfig(w.trigger_config);
    setSteps(w.steps || []);
    setTriggerCollapsed(false);
    setCollapsedSteps({});
    snapshotRef.current = JSON.stringify({ name: w.name, description: w.description, triggerType: w.trigger_type, triggerConfig: w.trigger_config, steps: w.steps || [] });
    setShowWizard(true);
  };

  const handleBack = async () => {
    if (isDirty) {
      const ok = await confirm({
        title: 'Discard unsaved changes?',
        message: 'You have changes that have not been saved. If you go back now they will be lost.',
        confirmLabel: 'Discard Changes',
        cancelLabel: 'Keep Editing',
        danger: true,
      });
      if (!ok) return;
    }
    setShowWizard(false);
  };

  // Returns an error message for the first problem found, or '' when the workflow is valid.
  const validateWorkflow = () => {
    if (!name.trim()) return 'Give the workflow a name.';
    if (steps.length === 0) return 'Add at least one step - a workflow with no steps does nothing.';
    if (triggerType === 'scheduler') {
      const scheduleErr = validateScheduleConfig(triggerConfig);
      if (scheduleErr) return scheduleErr;
    }
    for (let i = 0; i < steps.length; i++) {
      const st = steps[i];
      const c = st.config || {};
      const label = `Step ${i + 1} (${st.type.replace(/_/g, ' ')})`;
      if (st.type === 'api_call') {
        if (!/^https?:\/\//i.test((c.url || '').trim())) return `${label}: enter a full request URL starting with http:// or https://.`;
      }
      if (st.type === 'openai_ai_action') {
        if (!c.connection_id) return `${label}: choose an OpenAI credential (add one under API Credentials first).`;
        if (!(c.prompt || '').trim()) return `${label}: enter a prompt.`;
      }
      if (st.type === 'linkedin_create_post') {
        if (!c.connection_id) return `${label}: choose a LinkedIn credential (add one under API Credentials first).`;
        if (!(c.author || '').trim()) return `${label}: enter a LinkedIn author URN (e.g. urn:li:person:...).`;
        if (!(c.text || '').trim()) return `${label}: enter post text.`;
      }
      if (st.type === 'wc_update_product') {
        if (!(c.product_id || '').toString().trim()) return `${label}: enter a product ID or variable (e.g. {{trigger.product_id}}).`;
        if (!(c.description || '').trim() && !(c.short_description || '').trim()) return `${label}: enter a description or short description to update.`;
      }
      if (st.type === 'telegram_send_message') {
        if (!c.connection_id) return `${label}: choose a Telegram Bot credential (add one under API Credentials first).`;
        if (!(c.chat_id || '').trim()) return `${label}: enter a Telegram chat ID.`;
        if (!(c.text || '').trim()) return `${label}: enter message text.`;
      }
      if (st.type === 'whatsapp_send_template') {
        if (!c.connection_id) return `${label}: choose a WhatsApp Cloud API credential (add one under API Credentials first).`;
        if (!(c.phone_number_id || '').trim()) return `${label}: enter your numeric Meta Phone Number ID.`;
        if (!(c.to || '').trim()) return `${label}: enter a recipient phone number or variable.`;
        if (!(c.template_name || '').trim()) return `${label}: enter a Meta-approved template name.`;
      }
      if (st.type === 'slack_post_message') {
        if (!c.connection_id) return `${label}: choose a Slack Bot credential (add one under API Credentials first).`;
        if (!(c.channel || '').trim()) return `${label}: enter a Slack channel (e.g. #general).`;
        if (!(c.text || '').trim()) return `${label}: enter message text.`;
      }
      if (st.type === 'discord_send_message') {
        if (!c.connection_id) return `${label}: choose a Discord Webhook credential (add one under API Credentials first).`;
        if (!(c.content || '').trim()) return `${label}: enter message content.`;
      }
      if (st.type === 'airtable_create_record') {
        if (!c.connection_id) return `${label}: choose an Airtable PAT credential (add one under API Credentials first).`;
        if (!(c.base_id || '').trim()) return `${label}: enter your Airtable Base ID (starts with app).`;
        if (!(c.table_name || '').trim()) return `${label}: enter an Airtable table name.`;
      }
      if (st.type === 'mailchimp_add_subscriber') {
        if (!c.connection_id) return `${label}: choose a Mailchimp credential (add one under API Credentials first).`;
        if (!(c.list_id || '').trim()) return `${label}: enter your Mailchimp Audience / List ID.`;
        if (!(c.email || '').trim()) return `${label}: enter a customer email or variable (e.g. {{trigger.billing_email}}).`;
      }
      if (st.type === 'brevo_create_contact') {
        if (!c.connection_id) return `${label}: choose a Brevo credential (add one under API Credentials first).`;
        if (!(c.email || '').trim()) return `${label}: enter a contact email or variable (e.g. {{trigger.fields.your-email}}).`;
      }
      if (st.type === 'razorpay_fetch_payment') {
        if (!c.connection_id) return `${label}: choose a Razorpay credential (add one under API Credentials first).`;
        if (!(c.payment_id || '').trim()) return `${label}: enter a Razorpay Payment ID or variable (e.g. {{trigger.transaction_id}}).`;
      }
      if (st.type === 'notion_create_page') {
        if (!c.connection_id) return `${label}: choose a Notion credential (add one under API Credentials first).`;
        if (!(c.database_id || '').trim()) return `${label}: enter your Notion Database ID.`;
      }
      if (st.type === 'zoho_crm_upsert_lead') {
        if (!c.connection_id) return `${label}: choose a connected Zoho CRM OAuth credential (add and connect one under API Credentials first).`;
        if (!(c.email || '').trim()) return `${label}: enter a customer email or variable (e.g. {{trigger.billing_email}}).`;
      }
      if (st.type === 'response_mapping' && !(c.destination_key || '').trim()) {
        return `${label}: enter the field name to save the value to.`;
      }
      if (st.type === 'create_post' && !(c.title || '').trim()) return `${label}: enter a post title.`;
      if (st.type === 'send_email' && !(c.subject || '').trim()) return `${label}: enter an email subject.`;
    }
    return '';
  };

  const handleStatusToggle = async (w) => {
    const nextStatus = w.status === 'active' ? 'paused' : 'active';
    // Optimistic UI toggle to avoid reloading/flashing loading indicator
    setWorkflows(prev => prev.map(item => item.id === w.id ? { ...item, status: nextStatus } : item));
    try {
      await apiRequest(`/workflows/${w.id}`, {
        method: 'PUT',
        body: JSON.stringify({ status: nextStatus })
      });
      fetchWorkflows(true);
    } catch (err) {
      // Revert if API request fails
      setWorkflows(prev => prev.map(item => item.id === w.id ? { ...item, status: w.status } : item));
      showError('Error updating status: ' + err.message);
    }
  };

  const handleDelete = async (id) => {
    const ok = await confirm({
      title: 'Delete Workflow',
      message: 'Are you sure you want to delete this workflow? This action cannot be undone.',
      confirmLabel: 'Delete',
      cancelLabel: 'Cancel',
      danger: true,
    });
    if (!ok) return;
    try {
      await apiRequest(`/workflows/${id}`, { method: 'DELETE' });
      showSuccess('Workflow deleted successfully.');
      fetchWorkflows();
    } catch (err) {
      showError('Error deleting: ' + err.message);
    }
  };

  // Variable insertion handler
  const insertVariable = (stepIndex, fieldPath, variable) => {
    const updatedSteps = [...steps];
    const step = updatedSteps[stepIndex];
    
    // Check if fieldPath is nested (like headers.0.key)
    const parts = fieldPath.split('.');
    if (parts.length === 1) {
      step.config[parts[0]] = (step.config[parts[0]] || '') + variable;
    } else if (parts.length === 3 && parts[0] === 'headers') {
      const idx = parseInt(parts[1]);
      step.config.headers[idx][parts[2]] = (step.config.headers[idx][parts[2]] || '') + variable;
    }
    setSteps(updatedSteps);
  };

  const handleSave = async () => {
    const problem = validateWorkflow();
    if (problem) {
      showError(problem);
      return;
    }

    const body = {
      name,
      description,
      trigger_type: triggerType,
      trigger_config: triggerConfig,
      steps
    };

    let created = null;
    try {
      if (editingWorkflow) {
        await apiRequest(`/workflows/${editingWorkflow}`, {
          method: 'PUT',
          body: JSON.stringify(body)
        });
      } else {
        created = await apiRequest('/workflows', {
          method: 'POST',
          body: JSON.stringify({ ...body, status: 'paused' })
        });
      }
      snapshotRef.current = currentSnapshot();
      setShowWizard(false);
      if (editingWorkflow) {
        showSuccess('Workflow updated!');
      } else {
        showSuccess('Workflow created, but it is paused and will not run yet.');
        const activate = await confirm({
          title: 'Activate this workflow now?',
          message: 'New workflows start paused so nothing runs before you are ready. Activate it now so it starts responding to its trigger?',
          confirmLabel: 'Activate Now',
          cancelLabel: 'Keep Paused',
        });
        if (activate && created?.id) {
          try {
            await apiRequest(`/workflows/${created.id}`, { method: 'PUT', body: JSON.stringify({ status: 'active' }) });
            showSuccess('Workflow is now active.');
          } catch (err) {
            showError('Could not activate: ' + err.message);
          }
        }
      }
      fetchWorkflows();
    } catch (err) {
      showError('Save failed: ' + err.message);
    }
  };

  // Step Management
  const addStep = (type) => {
    const stepId = `step_${Date.now()}`;
    let config = {};
    
    if (type === 'api_call') {
      config = { connection_id: '', method: 'POST', url: '', headers: [{ key: 'Content-Type', value: 'application/json' }], body: '' };
    } else if (type === 'condition') {
      config = { field_value: '', operator: 'equals', compare_value: '' };
    } else if (type === 'send_email') {
      config = { to: '{{site.admin_email}}', subject: 'Workflow Notification', message: 'Hello!' };
    } else if (type === 'create_post') {
      config = { title: '', content: '', post_type: 'post', post_status: 'draft' };
    } else if (type === 'response_mapping') {
      config = { source_value: '', destination_type: 'user_meta', destination_key: '', target_id: '' };
    } else if (type === 'openai_ai_action') {
      config = { connection_id: '', ai_task: 'summary', prompt: '' };
    } else if (type === 'linkedin_create_post') {
      config = { connection_id: '', author: 'urn:li:person:YOUR_PERSON_ID', visibility: 'PUBLIC', text: '' };
    } else if (type === 'wc_update_product') {
      config = { product_id: '{{trigger.product_id}}', description: '', short_description: '' };
    } else if (type === 'telegram_send_message') {
      config = { connection_id: '', chat_id: '', text: '' };
    } else if (type === 'whatsapp_send_template') {
      config = { connection_id: '', phone_number_id: '', to: '{{trigger.billing_phone}}', template_name: 'order_payment_confirmation', language_code: 'en_US', body_params: [] };
    } else if (type === 'slack_post_message') {
      config = { connection_id: '', channel: '#general', text: '' };
    } else if (type === 'discord_send_message') {
      config = { connection_id: '', content: '' };
    } else if (type === 'airtable_create_record') {
      config = { connection_id: '', base_id: 'YOUR_BASE_ID', table_name: 'Orders', fields: { 'Order ID': '{{trigger.order_id}}' } };
    } else if (type === 'mailchimp_add_subscriber') {
      config = { connection_id: '', list_id: 'YOUR_LIST_ID', email: '{{trigger.billing_email}}', first_name: '{{trigger.billing_first_name}}', last_name: '{{trigger.billing_last_name}}', status_if_new: 'pending' };
    } else if (type === 'brevo_create_contact') {
      config = { connection_id: '', email: '{{trigger.fields.your-email}}', first_name: '{{trigger.fields.your-name}}', last_name: '', list_ids: '', update_enabled: true };
    } else if (type === 'razorpay_fetch_payment') {
      config = { connection_id: '', payment_id: '{{trigger.transaction_id}}' };
    } else if (type === 'notion_create_page') {
      config = { connection_id: '', database_id: 'YOUR_DATABASE_ID', title_property: 'Name', title_value: '{{trigger.fields.your-name}} — {{trigger.form_title}}', email_property: 'Email', email: '{{trigger.fields.your-email}}', message_property: 'Message', message: '{{trigger.fields.your-message}}' };
    } else if (type === 'zoho_crm_upsert_lead') {
      config = { connection_id: '', email: '{{trigger.billing_email}}', first_name: '{{trigger.billing_first_name}}', last_name: '{{trigger.billing_last_name}}', phone: '{{trigger.billing_phone}}', lead_source: 'WooCommerce' };
    }

    setSteps([...steps, { id: stepId, type, config }]);
  };

  const removeStep = (index) => {
    setSteps(steps.filter((_, i) => i !== index));
  };

  const moveStep = (index, direction) => {
    if (direction === 'up' && index === 0) return;
    if (direction === 'down' && index === steps.length - 1) return;

    const newSteps = [...steps];
    const targetIdx = direction === 'up' ? index - 1 : index + 1;
    const temp = newSteps[index];
    newSteps[index] = newSteps[targetIdx];
    newSteps[targetIdx] = temp;
    setSteps(newSteps);
  };

  const handleTestApi = async (index, config) => {
    setTestingStepId(index);
    try {
      const response = await apiRequest('/api/test', {
        method: 'POST',
        body: JSON.stringify({ config, workflow_id: editingWorkflow || undefined })
      });
      setTestResults({ ...testResults, [index]: response });
    } catch (err) {
      setTestResults({ ...testResults, [index]: { success: false, error: err.message || "Failed request" } });
    } finally {
      setTestingStepId(null);
    }
  };

  if (loading && !showWizard) {
    return (
      <div className="flex justify-center items-center py-24">
        <RefreshCw className="animate-spin w-8 h-8" style={{ color: '#2563EB' }} />
      </div>
    );
  }

  const renderWorkflowPipeline = (w) => {
    const stepsList = w.steps || [];
    const sourceIntegration = resolveSourceIntegration({ trigger_type: w.trigger_type });
    return (
      <div className="flex items-center gap-1.5 flex-wrap text-[11px] px-3 py-2.5 rounded-xl bg-slate-50/90 border border-slate-200/80">
        <span className="inline-flex items-center gap-1.5 font-semibold px-2 py-1 rounded-md bg-white text-slate-800 border border-slate-200 shadow-2xs">
          <IntegrationBadge integration={sourceIntegration} size="xs" />
          <span className="capitalize">{w.trigger_type.replace(/_/g, ' ')}</span>
        </span>
        {stepsList.map((step) => (
          <React.Fragment key={step.id}>
            <ArrowRight className="w-3 h-3 shrink-0 text-slate-400" />
            <span className="inline-flex items-center gap-1.5 font-medium capitalize shrink-0 px-2 py-1 rounded-md bg-white text-slate-700 border border-slate-200/80">
              <IntegrationBadge integration={resolveStepIntegration(step)} size="xs" />
              <span>{step.type.replace(/_/g, ' ')}</span>
            </span>
          </React.Fragment>
        ))}
      </div>
    );
  };

  const filteredWorkflows = workflows.filter(w => {
    const matchesSearch = w.name.toLowerCase().includes(searchTerm.toLowerCase()) || 
                          w.description.toLowerCase().includes(searchTerm.toLowerCase());
    const matchesStatus = filterStatus === 'all' || w.status === filterStatus;
    return matchesSearch && matchesStatus;
  });

  return (
    <div className="space-y-6">
      {!showWizard ? (
        <>
          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
              <h1 className="text-2xl font-bold tracking-tight text-slate-900">Workflows</h1>
              <p className="text-sm mt-1 text-slate-500">Automate business integrations by sequencing triggers, conditions, and actions.</p>
            </div>
            <div className="flex gap-2 shrink-0">
              <input ref={importInputRef} type="file" accept=".json,application/json" className="hidden" onChange={handleImportFile} />
              <button
                onClick={() => importInputRef.current && importInputRef.current.click()}
                className="zappress-btn-secondary flex items-center gap-2 px-4 py-2.5 whitespace-nowrap shrink-0"
                title="Import a workflow exported from ZapPress"
              >
                Import
              </button>
              <button
                onClick={handleCreateNew}
                className="zappress-btn-primary flex items-center gap-2 px-4 py-2.5 whitespace-nowrap shrink-0"
              >
                <Plus className="w-4 h-4 shrink-0" /> Create Workflow
              </button>
            </div>
          </div>

          {/* Search and Filters */}
          <div className="flex flex-col sm:flex-row gap-3 items-center p-3 rounded-xl bg-white border border-slate-200 shadow-xs">
            <div className="relative flex-1 w-full">
              <Search className="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
              <input
                type="text"
                placeholder="Search workflows..."
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                className="w-full pl-9 pr-4"
                style={{ paddingTop: '7px', paddingBottom: '7px' }}
              />
            </div>
            <div className="flex gap-2 w-full sm:w-auto justify-end">
              <select
                value={filterStatus}
                onChange={(e) => setFilterStatus(e.target.value)}
              >
                <option value="all">All Statuses</option>
                <option value="active">Active Only</option>
                <option value="paused">Paused Only</option>
              </select>
            </div>
          </div>

          {filteredWorkflows.length === 0 ? (
            <div className="zappress-card p-14 text-center max-w-xl mx-auto w-full">
              <div className="w-14 h-14 rounded-xl mx-auto mb-4 flex items-center justify-center" style={{ background: '#F1F5F9' }}>
                <Share2 className="w-7 h-7" style={{ color: '#94A3B8' }} />
              </div>
              <p className="font-bold text-base" style={{ color: '#0F172A' }}>No Workflows Found</p>
              <p className="text-sm mt-1.5 max-w-sm mx-auto" style={{ color: '#64748B' }}>
                Automations execute actions on events. Create a new workflow or adjust your search filters to get started.
              </p>
              <button onClick={handleCreateNew} className="zappress-btn-primary mt-5 px-5 py-2.5 inline-flex items-center gap-2">
                <Plus className="w-4 h-4" /> Create First Workflow
              </button>
            </div>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {filteredWorkflows.map((w) => (
                <div key={w.id} className="zappress-card p-5 space-y-4" style={{ borderLeft: '3px solid #2563EB' }}>
                  <div className="flex justify-between items-start">
                    <div>
                      <h3 className="font-semibold text-sm leading-tight" style={{ color: '#0F172A' }}>{w.name}</h3>
                      <p className="text-xs mt-1 line-clamp-2 leading-relaxed" style={{ color: '#64748B' }}>{w.description || 'No description provided.'}</p>
                    </div>
                    {/* Toggle Switch */}
                    <label className="zappress-switch shrink-0 ml-4">
                      <input
                        type="checkbox"
                        checked={w.status === 'active'}
                        aria-label={`${w.status === 'active' ? 'Pause' : 'Activate'} workflow ${w.name}`}
                        onChange={() => handleStatusToggle(w)}
                      />
                      <span className="zappress-slider"></span>
                    </label>
                  </div>

                  {renderWorkflowPipeline(w)}
                  {w.trigger_type === 'scheduler' && (
                    <p className="text-xs font-semibold" style={{ color: '#2563EB' }}>⏰ {describeSchedule(w.trigger_config)}</p>
                  )}

                  <div className="pt-3.5 flex justify-between items-center" style={{ borderTop: '1px solid #F1F5F9' }}>
                    <span className="text-[11px] font-semibold px-2 py-0.5 rounded-md" style={{ background: '#F1F5F9', color: '#64748B', border: '1px solid #E2E8F0' }}>
                      {w.steps ? w.steps.length : 0} Steps
                    </span>
                    <div className="flex gap-3">
                      <button
                        onClick={() => handleRunNow(w)}
                        disabled={runningId === w.id}
                        className="text-sm font-semibold bg-transparent border-0 cursor-pointer"
                        style={{ color: '#16A34A' }}
                        title="Run this workflow immediately"
                      >
                        {runningId === w.id ? 'Running…' : '▶ Run now'}
                      </button>
                      {openLogs && (
                        <button
                          onClick={() => openLogs(w.id)}
                          className="text-sm font-semibold bg-transparent border-0 cursor-pointer"
                          style={{ color: '#64748B' }}
                          title="See the run history of this workflow"
                        >
                          Logs
                        </button>
                      )}
                      <button
                        onClick={() => handleEdit(w)}
                        className="text-sm font-semibold bg-transparent border-0 cursor-pointer"
                        style={{ color: '#2563EB' }}
                      >
                        Edit →
                      </button>
                      <div className="relative">
                        <button
                          onClick={() => setMenuOpenId(menuOpenId === w.id ? null : w.id)}
                          aria-label={`More actions for ${w.name}`}
                          aria-haspopup="menu"
                          aria-expanded={menuOpenId === w.id}
                          className="text-sm font-semibold bg-transparent border-0 cursor-pointer"
                          style={{ color: '#64748B' }}
                        >
                          More ▾
                        </button>
                        {menuOpenId === w.id && (
                          <>
                            <div className="fixed inset-0 z-30" onClick={() => setMenuOpenId(null)} />
                            <div
                              role="menu"
                              className="absolute right-0 z-40 py-1 w-40"
                              style={{ bottom: 'calc(100% + 6px)', background: '#FFFFFF', border: '1px solid #E2E8F0', borderRadius: '10px', boxShadow: '0 10px 30px rgba(15,23,42,0.12)' }}
                            >
                              <button role="menuitem" onClick={() => handleDuplicate(w)} className="w-full text-left px-3 py-2 text-sm bg-transparent border-0 cursor-pointer" style={{ color: '#374151' }}>Duplicate</button>
                              <button role="menuitem" onClick={() => handleExport(w)} className="w-full text-left px-3 py-2 text-sm bg-transparent border-0 cursor-pointer" style={{ color: '#374151' }}>Export to file</button>
                              <button role="menuitem" onClick={() => { setMenuOpenId(null); handleDelete(w.id); }} className="w-full text-left px-3 py-2 text-sm bg-transparent border-0 cursor-pointer" style={{ color: '#EF4444' }}>Delete</button>
                            </div>
                          </>
                        )}
                      </div>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}
        </>
      ) : (
        /* WORKFLOW BUILDER */
        <div className="space-y-5">
          {/* Polished Builder Header */}
          <div className="bg-white rounded-2xl border border-slate-200 px-4 sm:px-5 py-3.5 shadow-2xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div className="flex items-start sm:items-center gap-3 flex-1 min-w-0">
              <button
                type="button"
                onClick={handleBack}
                className="zappress-btn-secondary px-3 py-2 text-xs inline-flex items-center gap-1.5 shrink-0"
                title="Back to Workflows"
              >
                <ArrowLeft className="w-3.5 h-3.5" /> Back
              </button>
              <div className="flex-1 min-w-0">
                <div className="flex items-center gap-2 flex-wrap">
                  <span className="text-[10px] font-bold uppercase tracking-widest text-slate-400">
                    Workflow Builder
                  </span>
                  <span
                    className={`inline-flex items-center gap-1 text-[10px] font-semibold px-2 py-0.5 rounded-full border ${
                      isDirty
                        ? 'bg-amber-50 text-amber-700 border-amber-200'
                        : 'bg-emerald-50 text-emerald-700 border-emerald-200'
                    }`}
                  >
                    <span className={`w-1.5 h-1.5 rounded-full ${isDirty ? 'bg-amber-500' : 'bg-emerald-500'}`} />
                    {isDirty ? 'Unsaved changes' : 'Saved'}
                  </span>
                </div>
                <input
                  type="text"
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  aria-label="Workflow name"
                  className="block text-lg sm:text-xl font-bold bg-transparent p-0 w-full mt-0.5 text-slate-900 focus:outline-none"
                  style={{ border: 'none', outline: 'none', borderBottom: '1px dashed transparent' }}
                  onFocus={e => e.target.style.borderBottomColor = '#4F46E5'}
                  onBlur={e => e.target.style.borderBottomColor = 'transparent'}
                />
              </div>
            </div>

            <div className="flex items-center gap-2 flex-wrap shrink-0">
              {steps.length > 0 && (
                <button
                  type="button"
                  onClick={toggleAllCollapse}
                  className="zappress-btn-secondary px-3 py-2 text-xs inline-flex items-center gap-1.5 whitespace-nowrap"
                >
                  <ChevronsUpDown className="w-3.5 h-3.5 text-slate-500" />
                  {allStepsCollapsed && triggerCollapsed ? 'Expand All' : 'Collapse All'}
                </button>
              )}
              <button
                type="button"
                onClick={() => setNotesOpen(true)}
                className="zappress-btn-secondary px-3 py-2 text-xs inline-flex items-center gap-1.5 whitespace-nowrap relative"
              >
                <FileText className="w-3.5 h-3.5 text-slate-500" />
                Notes & Tips
                {description && description.trim() !== '' && (
                  <span className="w-1.5 h-1.5 rounded-full bg-indigo-500" aria-hidden="true" />
                )}
              </button>
              <button
                type="button"
                onClick={handleSave}
                className="zappress-btn-primary px-4 py-2 text-xs sm:text-sm whitespace-nowrap"
              >
                Save Workflow
              </button>
            </div>
          </div>

          {/* Full-Width Centered Automation Canvas */}
          <div className="zappress-canvas rounded-2xl border border-slate-200 px-3 py-6 sm:p-8">
            <div className="max-w-3xl mx-auto">
              {/* TRIGGER NODE */}
              <div className="zappress-card overflow-hidden" style={{ borderLeft: '3px solid #4F46E5' }}>
                <div className="px-5 py-4 flex items-center justify-between gap-3 bg-white">
                  <div className="flex items-center gap-3 min-w-0">
                    <IntegrationBadge integration={resolveSourceIntegration({ trigger_type: triggerType })} size="md" />
                    <div className="min-w-0">
                      <div className="flex items-center gap-2 flex-wrap">
                        <span className="inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200/80">
                          <Zap className="w-3 h-3" /> Trigger · When this happens
                        </span>
                      </div>
                      <h3 className="font-semibold text-sm sm:text-base mt-1 text-slate-900 truncate">
                        {TRIGGER_LABELS[triggerType] || triggerType.replace(/_/g, ' ')}
                      </h3>
                      {triggerCollapsed && (
                        <p className="text-xs text-slate-500 mt-0.5 truncate">
                          {triggerType === 'scheduler'
                            ? describeSchedule(triggerConfig)
                            : 'Starts automatically when this event fires'}
                        </p>
                      )}
                    </div>
                  </div>
                  <button
                    type="button"
                    onClick={() => setTriggerCollapsed(!triggerCollapsed)}
                    aria-label={triggerCollapsed ? 'Expand trigger' : 'Collapse trigger'}
                    title={triggerCollapsed ? 'Expand trigger' : 'Collapse trigger'}
                    className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 bg-transparent border-0 cursor-pointer shrink-0"
                  >
                    {triggerCollapsed ? <ChevronDown className="w-4 h-4" /> : <ChevronUp className="w-4 h-4" />}
                  </button>
                </div>

                {!triggerCollapsed && (
                <div className="px-5 pb-5 pt-4 border-t border-slate-100 grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Trigger Event</label>
                    <select
                      value={triggerType}
                      onChange={(e) => setTriggerType(e.target.value)}
                      className="w-full border border-slate-300 bg-white text-slate-900 rounded px-3 py-1.5 focus:border-blue-500 focus:outline-none"
                    >
                      <optgroup label="WordPress Core Hooks">
                        <option value="wp_post_published">Post Published</option>
                        <option value="wp_post_updated">Post Updated</option>
                        <option value="wp_user_registered">User Registered</option>
                        <option value="wp_user_login">User Login</option>
                        <option value="wp_comment_added">Comment Added</option>
                      </optgroup>
                      <optgroup label="Contact Form 7">
                        <option value="cf7_form_submitted">Form Submitted</option>
                      </optgroup>
                      <optgroup label="WooCommerce Hooks">
                        <option value="wc_order_created">Order Created</option>
                        <option value="wc_order_paid">Order Payment Completed</option>
                        <option value="wc_order_completed">Order Status Completed</option>
                        <option value="wc_order_refunded">Order Refunded</option>
                        <option value="wc_product_created">Product Created</option>
                        <option value="wc_product_updated">Product Updated</option>
                        <option value="wc_product_review_added">Product Review Added</option>
                        <option value="wc_low_stock">Low Stock / Out of Stock</option>
                      </optgroup>
                      <optgroup label="ZapPress Events">
                        <option value="zappress_workflow_failed">Workflow Failed</option>
                      </optgroup>
                      <optgroup label="Automated Ticker">
                        <option value="scheduler">Clock-based Scheduler</option>
                      </optgroup>
                      <optgroup label="Webhooks Link">
                        <option value="webhook">Incoming Webhook Call</option>
                      </optgroup>
                    </select>
                  </div>

                  {triggerType === 'scheduler' && (() => {
                    const cfg = triggerConfig || {};
                    const sch = cfg.schedule;
                    const freq = cfg.interval === 'custom' ? (sch ? `at_${sch.type}` : 'advanced') : (cfg.interval || 'hourly');
                    const isLegacy = ['daily', 'weekly', 'monthly'].includes(freq);

                    const setFreq = (v) => {
                      if (v.startsWith('at_')) {
                        const schedule = { ...defaultSchedule(v.slice(3)), ...(sch || {}), type: v.slice(3) };
                        setTriggerConfig({ interval: 'custom', schedule, cron_expression: buildCron(schedule) });
                      } else if (v === 'advanced') {
                        setTriggerConfig({ interval: 'custom', cron_expression: cfg.cron_expression || '0 9 * * 1-5' });
                      } else {
                        setTriggerConfig({ interval: v });
                      }
                    };
                    const updateSchedule = (patch) => {
                      const schedule = { ...sch, ...patch };
                      setTriggerConfig({ interval: 'custom', schedule, cron_expression: buildCron(schedule) });
                    };
                    const label = 'block text-xs font-semibold uppercase tracking-wide mb-1.5';

                    return (
                      <div className="md:col-span-2 pt-3 mt-1 space-y-3" style={{ borderTop: '1px solid #F1F5F9' }}>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                          <div>
                            <label className={label} style={{ color: '#64748B' }}>How often</label>
                            <select value={freq} onChange={(e) => setFreq(e.target.value)} className="w-full">
                              <option value="every_minute">Every minute</option>
                              <option value="every_5_minutes">Every 5 minutes</option>
                              <option value="hourly">Every hour</option>
                              <option value="at_daily">Every day at a set time</option>
                              <option value="at_weekly">Every week on a set day</option>
                              <option value="at_monthly">Every month on a set date</option>
                              <option value="advanced">Advanced (cron expression)</option>
                              {isLegacy && <option value={freq}>{describeSchedule({ interval: freq })} (current setting)</option>}
                            </select>
                          </div>

                          {sch && (
                            <div>
                              <label className={label} style={{ color: '#64748B' }}>At what time</label>
                              <input
                                type="time"
                                value={`${pad(sch.hour)}:${pad(sch.minute)}`}
                                onChange={(e) => {
                                  const [h, m] = e.target.value.split(':').map(Number);
                                  if (!Number.isNaN(h) && !Number.isNaN(m)) updateSchedule({ hour: h, minute: m });
                                }}
                                className="w-full"
                              />
                            </div>
                          )}

                          {sch && sch.type === 'weekly' && (
                            <div>
                              <label className={label} style={{ color: '#64748B' }}>On</label>
                              <select value={sch.weekday} onChange={(e) => updateSchedule({ weekday: parseInt(e.target.value, 10) })} className="w-full">
                                {WEEKDAYS.map((d, i) => <option key={d} value={i}>{d}</option>)}
                              </select>
                            </div>
                          )}

                          {sch && sch.type === 'monthly' && (
                            <div>
                              <label className={label} style={{ color: '#64748B' }}>On day of the month</label>
                              <select value={sch.day} onChange={(e) => updateSchedule({ day: parseInt(e.target.value, 10) })} className="w-full">
                                {Array.from({ length: 28 }, (_, i) => i + 1).map((d) => <option key={d} value={d}>{d}</option>)}
                              </select>
                            </div>
                          )}

                          {freq === 'advanced' && (
                            <div>
                              <label className={label} style={{ color: '#64748B' }}>Cron expression</label>
                              <input
                                type="text"
                                placeholder="e.g. 0 7 * * MON"
                                value={cfg.cron_expression || ''}
                                onChange={(e) => setTriggerConfig({ interval: 'custom', cron_expression: e.target.value })}
                                className="w-full"
                                style={{ fontFamily: 'monospace' }}
                              />
                            </div>
                          )}
                        </div>

                        <p className="text-xs font-semibold" style={{ color: '#2563EB' }}>⏰ {describeSchedule(cfg)}</p>
                        {freq === 'advanced' && (
                          <p className="text-[11px] leading-relaxed" style={{ color: '#64748B' }}>
                            Five fields: minute, hour, day of month, month, day of week. Example: <code>0 9 * * 1-5</code> is weekdays at 9:00.
                          </p>
                        )}
                        <p className="text-[11px] leading-relaxed" style={{ color: '#94A3B8' }}>
                          Times use your site's timezone. Schedules are started by WordPress cron, which runs when your site gets visitors, so a quiet site can run a little late. For exact timing, ask your host to call <code>wp-cron.php</code> every minute.
                        </p>
                      </div>
                    );
                  })()}

                  {triggerType === 'cf7_form_submitted' && (
                    <div className="md:col-span-2 pt-3 mt-1 space-y-3" style={{ borderTop: '1px solid #F1F5F9' }}>
                      {cf7 && !cf7.active && (
                        <div className="rounded-lg p-3 text-xs leading-relaxed" style={{ background: '#FFFBEB', border: '1px solid #FDE68A', color: '#92400E' }}>
                          Contact Form 7 does not seem to be active on this site. Install and activate it, then reopen this workflow to choose a form. The workflow can still be saved.
                        </div>
                      )}
                      <div>
                        <label className="block text-xs font-semibold uppercase tracking-wide mb-1.5" style={{ color: '#64748B' }}>Which form?</label>
                        <select
                          value={String(triggerConfig.form_id || 0)}
                          onChange={(e) => setTriggerConfig({ ...triggerConfig, form_id: parseInt(e.target.value, 10) || 0 })}
                          className="w-full"
                        >
                          <option value="0">Any form on this site</option>
                          {(cf7?.forms || []).map((f) => <option key={f.id} value={f.id}>{f.title}</option>)}
                          {triggerConfig.form_id > 0 && !(cf7?.forms || []).some((f) => f.id === triggerConfig.form_id) && (
                            <option value={triggerConfig.form_id}>Form #{triggerConfig.form_id}</option>
                          )}
                        </select>
                      </div>
                      <p className="text-[11px] leading-relaxed" style={{ color: '#64748B' }}>
                        Runs when a visitor submits the form (spam and invalid entries are skipped). Use a field as <code style={{ background: '#EFF6FF', color: '#2563EB', padding: '1px 5px', borderRadius: '4px', fontFamily: 'monospace' }}>{`{{trigger.fields.your-email}}`}</code>, where <code>your-email</code> is the field name in the form. The workflow must be <strong>Active</strong>.
                      </p>
                      {editingWorkflow ? (
                        <div className="rounded-lg p-3 space-y-2" style={{ background: '#F8FAFC', border: '1px solid #E2E8F0' }}>
                          <div className="flex justify-between items-center">
                            <span className="text-[11px] font-bold uppercase tracking-wide" style={{ color: '#64748B' }}>
                              Last submission{lastTrigger?.time ? ` · ${new Date(lastTrigger.time * 1000).toLocaleString()}` : ''}
                            </span>
                            <button type="button" onClick={() => refreshLastTrigger(editingWorkflow)} className="text-xs font-semibold bg-transparent border-0 cursor-pointer" style={{ color: '#2563EB' }}>
                              Refresh
                            </button>
                          </div>
                          {lastTrigger?.data ? (
                            <pre className="zappress-code overflow-x-auto max-h-40 text-[11px]">{JSON.stringify(lastTrigger.data, null, 2)}</pre>
                          ) : (
                            <p className="text-[11px]" style={{ color: '#94A3B8' }}>No submission yet. Activate the workflow, submit your form once, then press Refresh. Your real field names then appear in the Variables menu.</p>
                          )}
                        </div>
                      ) : (
                        <p className="text-[11px]" style={{ color: '#94A3B8' }}>Save the workflow first; after a form is submitted, its fields are shown here and offered in the Variables menu.</p>
                      )}
                    </div>
                  )}

                  {triggerType === 'webhook' && (
                    <div className="md:col-span-2 pt-3 mt-1 space-y-2" style={{ borderTop: '1px solid #F1F5F9' }}>
                      <label className="block text-xs font-semibold uppercase tracking-wide mb-1.5" style={{ color: '#64748B' }}>Inbound Webhook URL</label>
                      <div className="flex gap-2">
                        <input
                          type="text"
                          readOnly
                          value={
                            triggerConfig.webhook_token
                              ? `${window.zapPressSettings?.root || '/wp-json/'}zappress/v1/webhook/${triggerConfig.webhook_token}`
                              : 'Save workflow to generate unique webhook URL'
                          }
                          className="w-full"
                          style={{ fontFamily: 'monospace', fontSize: '11px' }}
                        />
                        <button
                          type="button"
                          onClick={async () => {
                            if (!triggerConfig.webhook_token) {
                              try {
                                const res = await apiRequest('/webhook/generate-token');
                                if (res && res.token) {
                                  setTriggerConfig({ ...triggerConfig, webhook_token: res.token });
                                }
                              } catch (err) {
                                showError('Failed to generate token: ' + err.message);
                              }
                            } else {
                              navigator.clipboard.writeText(`${window.zapPressSettings?.root || '/wp-json/'}zappress/v1/webhook/${triggerConfig.webhook_token}`);
                              showInfo('Webhook URL copied to clipboard!');
                            }
                          }}
                          className="zappress-btn-primary px-3.5 py-1.5 shrink-0"
                        >
                          {triggerConfig.webhook_token ? 'Copy URL' : 'Generate'}
                        </button>
                      </div>
                      <p className="text-[11px] leading-relaxed" style={{ color: '#64748B' }}>POST JSON payloads; access data via <code style={{ background: '#EFF6FF', color: '#2563EB', padding: '1px 5px', borderRadius: '4px', fontFamily: 'monospace' }}>{`{{trigger.body.customer.email}}`}</code>. The workflow must be <strong>Active</strong> to receive requests.</p>
                      {editingWorkflow ? (
                        <div className="rounded-lg p-3 space-y-2" style={{ background: '#F8FAFC', border: '1px solid #E2E8F0' }}>
                          <div className="flex justify-between items-center">
                            <span className="text-[11px] font-bold uppercase tracking-wide" style={{ color: '#64748B' }}>
                              Last received data{lastTrigger?.time ? ` · ${new Date(lastTrigger.time * 1000).toLocaleString()}` : ''}
                            </span>
                            <button type="button" onClick={() => refreshLastTrigger(editingWorkflow)} className="text-xs font-semibold bg-transparent border-0 cursor-pointer" style={{ color: '#2563EB' }}>
                              Refresh
                            </button>
                          </div>
                          {lastTrigger?.data ? (
                            <pre className="zappress-code overflow-x-auto max-h-40 text-[11px]">{JSON.stringify(lastTrigger.data, null, 2)}</pre>
                          ) : (
                            <p className="text-[11px]" style={{ color: '#94A3B8' }}>Nothing received yet. Activate the workflow, send a test request to the URL above, then press Refresh. Fields from it then appear in the Variables menu.</p>
                          )}
                        </div>
                      ) : (
                        <p className="text-[11px]" style={{ color: '#94A3B8' }}>Save the workflow first; after it receives a request, its data is shown here and offered in the Variables menu.</p>
                      )}
                    </div>
                  )}
                </div>
                )}
              </div>

              {/* Connector from Trigger */}
              <div className="flex flex-col items-center py-1">
                <div className="h-6 w-0.5 bg-slate-300" />
                <div className="w-2 h-2 rounded-full bg-slate-300" />
              </div>

              {/* WORKFLOW STEPS LIST */}
              <div className="space-y-0">
                {steps.map((step, idx) => {
                  const isCollapsed = !!collapsedSteps[step.id];
                  const isCondition = step.type === 'condition';
                  const stepSummary = getStepSummary(step);
                  const stepStyles = {
                    api_call:         { accent: '#4F46E5', bg: '#EEF2FF', color: '#4338CA' },
                    condition:        { accent: '#F59E0B', bg: '#FEF3C7', color: '#D97706' },
                    send_email:       { accent: '#10B981', bg: '#DCFCE7', color: '#059669' },
                    create_post:      { accent: '#2563EB', bg: '#EFF6FF', color: '#1D4ED8' },
                    response_mapping: { accent: '#06B6D4', bg: '#CFFAFE', color: '#0E7490' },
                    openai_ai_action:       { accent: '#A855F7', bg: '#F5F3FF', color: '#7C3AED' },
                    linkedin_create_post:   { accent: '#0A66C2', bg: '#EFF6FF', color: '#0A66C2' },
                    wc_update_product:      { accent: '#7C3AED', bg: '#F5F3FF', color: '#6D28D9' },
                    telegram_send_message:  { accent: '#0EA5E9', bg: '#F0F9FF', color: '#0284C7' },
                    whatsapp_send_template: { accent: '#22C55E', bg: '#F0FDF4', color: '#16A34A' },
                    slack_post_message:     { accent: '#7C3AED', bg: '#F5F3FF', color: '#6D28D9' },
                    discord_send_message:   { accent: '#5865F2', bg: '#EEF2FF', color: '#4F46E5' },
                    airtable_create_record:   { accent: '#D97706', bg: '#FFFBEB', color: '#B45309' },
                    mailchimp_add_subscriber: { accent: '#CA8A04', bg: '#FEF9C3', color: '#A16207' },
                    brevo_create_contact:     { accent: '#0B996E', bg: '#ECFDF5', color: '#047857' },
                    razorpay_fetch_payment:   { accent: '#2563EB', bg: '#EFF6FF', color: '#1D4ED8' },
                    notion_create_page:       { accent: '#0F172A', bg: '#F1F5F9', color: '#0F172A' },
                    zoho_crm_upsert_lead:     { accent: '#E11D48', bg: '#FFF1F2', color: '#BE123C' },
                  };
                  const currentStyle = stepStyles[step.type] || { accent: '#64748B', bg: '#F1F5F9', color: '#475569' };

                  return (
                    <React.Fragment key={step.id}>
                      <div className="zappress-card overflow-hidden" style={{ borderLeft: `3px solid ${currentStyle.accent}` }}>
                        
                        {/* Step Header */}
                        <div className="px-5 py-4 flex justify-between items-center gap-3 bg-white">
                          <div className="flex items-center gap-3 min-w-0">
                            <span
                              className="w-6 h-6 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0"
                              style={{ background: currentStyle.bg, color: currentStyle.color }}
                            >
                              {idx + 1}
                            </span>
                            {isCondition ? (
                              <div className="w-8 h-8 rounded-lg flex items-center justify-center bg-amber-50 border border-amber-200 text-amber-600 shrink-0">
                                <GitBranch className="w-4 h-4" />
                              </div>
                            ) : (
                              <IntegrationBadge integration={resolveStepIntegration(step)} size="sm" />
                            )}
                            <div className="min-w-0">
                              <div className="flex items-center gap-2 flex-wrap">
                                <span
                                  className={`inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded border ${
                                    isCondition
                                      ? 'bg-amber-50 text-amber-700 border-amber-200/80'
                                      : 'bg-slate-50 text-slate-600 border-slate-200/80'
                                  }`}
                                >
                                  {isCondition ? (
                                    <>
                                      <GitBranch className="w-2.5 h-2.5" /> Filter · Only continue if
                                    </>
                                  ) : (
                                    'Action · Then do this'
                                  )}
                                </span>
                              </div>
                              <p className="font-semibold text-sm capitalize text-slate-900 mt-1 truncate">
                                {step.type.replace(/_/g, ' ')}
                              </p>
                              {isCollapsed && stepSummary && (
                                <p className="text-xs text-slate-500 mt-0.5 truncate">
                                  {stepSummary}
                                </p>
                              )}
                            </div>
                          </div>
                          <div className="flex items-center gap-1 shrink-0">
                            <button
                              type="button"
                              onClick={() => moveStep(idx, 'up')}
                              aria-label="Move step up"
                              title="Move step up"
                              disabled={idx === 0}
                              className="p-1.5 disabled:opacity-30 transition-colors bg-transparent border-0 cursor-pointer rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                            >
                              <ChevronUp className="w-4 h-4" />
                            </button>
                            <button
                              type="button"
                              onClick={() => moveStep(idx, 'down')}
                              aria-label="Move step down"
                              title="Move step down"
                              disabled={idx === steps.length - 1}
                              className="p-1.5 disabled:opacity-30 transition-colors bg-transparent border-0 cursor-pointer rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                            >
                              <ChevronDown className="w-4 h-4" />
                            </button>
                            <button
                              type="button"
                              onClick={() => toggleStepCollapse(step.id)}
                              aria-label={isCollapsed ? 'Expand step' : 'Collapse step'}
                              title={isCollapsed ? 'Expand step' : 'Collapse step'}
                              className="p-1.5 transition-colors bg-transparent border-0 cursor-pointer rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                            >
                              <ChevronsUpDown className="w-4 h-4" />
                            </button>
                            <button
                              type="button"
                              onClick={() => removeStep(idx)}
                              aria-label="Remove step"
                              title="Remove step"
                              className="p-1.5 ml-0.5 transition-colors bg-transparent border-0 cursor-pointer rounded-lg text-slate-400 hover:text-red-600 hover:bg-red-50"
                            >
                              <Trash className="w-4 h-4" />
                            </button>
                          </div>
                        </div>

                      {!isCollapsed && (
                      <div className="px-5 pb-5 pt-4 border-t border-slate-100 space-y-4">

                      {/* API Call Form */}
                      {step.type === 'api_call' && (
                        <div className="space-y-4">
                          <div>
                            <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">API Credentials (Optional)</label>
                            <select
                              value={step.config.connection_id || ''}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.connection_id = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                            >
                              <option value="">No Credentials (Use Manual Headers)</option>
                              {connections.map(c => {
                                const authLabel = c.auth_type === 'bearer' ? 'Bearer Token' :
                                                  c.auth_type === 'apikey' ? 'API Key' :
                                                  c.auth_type === 'basic' ? 'Basic Auth' :
                                                  c.auth_type === 'custom' ? 'Custom Headers' : c.auth_type;
                                return (
                                  <option key={c.id} value={c.id}>
                                    {c.name} ({c.service} - {authLabel})
                                  </option>
                                );
                              })}
                            </select>
                          </div>
                          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">HTTP Method</label>
                              <select
                                value={step.config.method}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.method = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500"
                              >
                                <option value="GET">GET</option>
                                <option value="POST">POST</option>
                                <option value="PUT">PUT</option>
                                <option value="PATCH">PATCH</option>
                                <option value="DELETE">DELETE</option>
                              </select>
                            </div>

                            <div className="sm:col-span-2 lg:col-span-3">
                              <div className="flex justify-between items-center mb-1">
                                <label className="block text-xs font-semibold text-slate-500 uppercase">Request Endpoint URL</label>
                                {(!step.config.url || /YOUR_MACRO_ID|script\.google\.com/i.test(step.config.url)) && (
                                  <button
                                    type="button"
                                    onClick={() => setSheetSetupIdx(idx)}
                                    className="text-xs font-semibold bg-transparent border-0 cursor-pointer underline"
                                    style={{ color: '#047857' }}
                                  >
                                    Saving to Google Sheets? Set it up step by step
                                  </button>
                                )}
                                {sheetSetupIdx === idx && (
                                  <GoogleSheetSetup
                                    apiRequest={apiRequest}
                                    initialUrl={step.config.url}
                                    onClose={() => setSheetSetupIdx(null)}
                                    onDone={(u) => {
                                      const updated = [...steps];
                                      updated[idx].config.url = u;
                                      setSteps(updated);
                                      showSuccess('Google Sheet address added to this step.');
                                    }}
                                  />
                                )}
                                <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'url', v)} />
                              </div>
                              <input
                                type="url"
                                required
                                placeholder="https://api.crm.com/v1/contacts"
                                value={step.config.url}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.url = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500"
                              />
                            </div>
                          </div>

                          {/* Headers key-value tables */}
                          <div className="space-y-2">
                            <div className="flex justify-between items-center">
                              <label className="block text-xs font-semibold text-slate-500 uppercase">Headers Table</label>
                              <button
                                type="button"
                                onClick={() => {
                                  const updated = [...steps];
                                  updated[idx].config.headers.push({ key: '', value: '' });
                                  setSteps(updated);
                                }}
                                className="text-xs text-blue-600 hover:text-blue-700 hover:underline font-semibold bg-transparent border-0 cursor-pointer"
                              >
                                + Add Header Row
                              </button>
                            </div>
                            {step.config.headers.map((header, hIdx) => (
                              <div key={hIdx} className="flex gap-2 items-center">
                                <div className="w-1/2 flex items-center gap-1.5">
                                  <input
                                    type="text"
                                    placeholder="Header Key"
                                    value={header.key}
                                    onChange={(e) => {
                                      const updated = [...steps];
                                      updated[idx].config.headers[hIdx].key = e.target.value;
                                      setSteps(updated);
                                    }}
                                    className="w-full border border-slate-300 rounded px-2.5 py-1 focus:outline-none text-xs bg-white text-slate-900 focus:border-blue-500"
                                  />
                                  <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, `headers.${hIdx}.key`, v)} />
                                </div>
                                <div className="w-1/2 flex items-center gap-1.5">
                                  <input
                                    type="text"
                                    placeholder="Header Value"
                                    value={header.value}
                                    onChange={(e) => {
                                      const updated = [...steps];
                                      updated[idx].config.headers[hIdx].value = e.target.value;
                                      setSteps(updated);
                                    }}
                                    className="w-full border border-slate-300 rounded px-2.5 py-1 focus:outline-none text-xs bg-white text-slate-900 focus:border-blue-500"
                                  />
                                  <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, `headers.${hIdx}.value`, v)} />
                                </div>
                                {step.config.headers.length > 1 && (
                                  <button
                                    type="button"
                                    onClick={() => {
                                      const updated = [...steps];
                                      updated[idx].config.headers = updated[idx].config.headers.filter((_, i) => i !== hIdx);
                                      setSteps(updated);
                                    }}
                                    className="text-rose-500 hover:text-rose-450 bg-transparent border-0 cursor-pointer"
                                  >
                                    <Trash className="w-4 h-4" />
                                  </button>
                                )}
                              </div>
                            ))}
                          </div>

                          {/* Raw body text editor */}
                          <div>
                            <div className="flex justify-between items-center mb-1">
                              <label className="block text-xs font-semibold text-slate-500 uppercase">JSON Body Builder</label>
                              <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'body', v)} />
                            </div>
                            <textarea
                              rows="4"
                              placeholder={`{\n  "email": "{{trigger.billing_email}}",\n  "name": "{{trigger.billing_name}}"\n}`}
                              value={step.config.body}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.body = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none font-mono text-xs bg-white text-slate-900 focus:border-blue-500"
                            ></textarea>
                          </div>

                          <div className="pt-2 flex justify-between items-center" style={{ borderTop: '1px solid #F1F5F9' }}>
                            <button
                              type="button"
                              onClick={() => handleTestApi(idx, step.config)}
                              disabled={testingStepId === idx}
                              className="zappress-btn-primary flex items-center gap-2 px-3 py-1.5"
                              style={{ background: testingStepId === idx ? '#93C5FD' : undefined }}
                            >
                              <Send className="w-3.5 h-3.5" /> {testingStepId === idx ? 'Testing...' : 'Test API'}
                            </button>
                          </div>

                          {testResults[idx] && (
                            <div className="zappress-code overflow-x-auto max-h-40 space-y-2">
                              <p className="font-bold text-[10px] uppercase tracking-wider" style={{ color: '#64748B' }}>Test Outcome:</p>
                              {testResults[idx].success ? (
                                <>
                                  <p className="font-semibold" style={{ color: '#16A34A' }}>✓ HTTP {testResults[idx].response?.code || 200}</p>
                                  {testResults[idx].request?.url && <p className="text-[11px]" style={{ color: '#64748B' }}>Sent to: {testResults[idx].request.url}</p>}
                                  <pre className="text-[11px]" style={{ color: '#374151' }}>{JSON.stringify(testResults[idx].data, null, 2)}</pre>
                                </>
                              ) : (
                                <>
                                  <p className="font-semibold" style={{ color: '#DC2626' }}>✗ {testResults[idx].error}</p>
                                  {testResults[idx].request?.url && <p className="text-[11px]" style={{ color: '#64748B' }}>Sent to: {testResults[idx].request.url}</p>}
                                </>
                              )}
                              <p className="text-[11px]" style={{ color: '#64748B' }}>
                                {testResults[idx].used_sample
                                  ? 'Placeholders were filled using the data from this workflow\'s last real run, and the selected credential was applied.'
                                  : 'No earlier run data is available yet, so {{trigger.…}} placeholders were sent blank. The selected credential was applied.'}
                              </p>
                            </div>
                          )}
                        </div>
                      )}

                      {/* Logical Condition Form */}
                      {step.type === 'condition' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                            <div className="md:col-span-5 min-w-0">
                              <div className="flex justify-between items-center gap-2 mb-1">
                                <label className="block text-xs font-semibold text-slate-500 uppercase whitespace-nowrap">Input Value Field</label>
                                <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'field_value', v)} />
                              </div>
                              <input
                                type="text"
                                placeholder="e.g. {{trigger.total}}"
                                value={step.config.field_value}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.field_value = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500"
                              />
                            </div>

                            <div className="md:col-span-3 min-w-0">
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1 whitespace-nowrap">Operator</label>
                              <select
                                value={step.config.operator}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.operator = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500"
                              >
                                <option value="equals">Equals</option>
                                <option value="not_equals">Not Equals</option>
                                <option value="contains">Contains</option>
                                <option value="starts_with">Starts With</option>
                                <option value="ends_with">Ends With</option>
                                <option value="greater_than">Greater Than</option>
                                <option value="less_than">Less Than</option>
                                <option value="empty">Is Empty</option>
                                <option value="not_empty">Is Not Empty</option>
                              </select>
                            </div>

                            <div className="md:col-span-4 min-w-0">
                              <div className="flex justify-between items-center gap-2 mb-1">
                                <label className="block text-xs font-semibold text-slate-500 uppercase whitespace-nowrap">Comparison Value</label>
                                <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'compare_value', v)} />
                              </div>
                              <input
                                type="text"
                                placeholder="e.g. 500"
                                value={step.config.compare_value}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.compare_value = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500"
                              />
                            </div>
                          </div>
                        </div>
                      )}

                      {/* Send Email Form */}
                      {step.type === 'send_email' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                              <div className="flex justify-between items-center mb-1">
                                <label className="block text-xs font-semibold text-slate-500 uppercase">To Recipient</label>
                                <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'to', v)} />
                              </div>
                              <input
                                type="text"
                                required
                                value={step.config.to}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.to = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500"
                              />
                            </div>

                            <div>
                              <div className="flex justify-between items-center mb-1">
                                <label className="block text-xs font-semibold text-slate-500 uppercase">Subject</label>
                                <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'subject', v)} />
                              </div>
                              <input
                                type="text"
                                required
                                value={step.config.subject}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.subject = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500"
                              />
                            </div>
                          </div>

                          <div>
                            <div className="flex justify-between items-center mb-1">
                              <label className="block text-xs font-semibold text-slate-500 uppercase">HTML Email Message</label>
                              <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'message', v)} />
                            </div>
                            <textarea
                              rows="3"
                              value={step.config.message}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.message = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none text-xs bg-white text-slate-900 focus:border-blue-500"
                            ></textarea>
                          </div>
                        </div>
                      )}

                      {/* Create Post Form */}
                      {step.type === 'create_post' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                              <div className="flex justify-between items-center mb-1">
                                <label className="block text-xs font-semibold text-slate-500 uppercase">Post Title</label>
                                <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'title', v)} />
                              </div>
                              <input
                                type="text"
                                required
                                value={step.config.title}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.title = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-3 py-1.5 bg-white text-slate-900 focus:outline-none focus:border-blue-500"
                              />
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                              <div>
                                <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Post Type</label>
                                <select
                                  value={step.config.post_type}
                                  onChange={(e) => {
                                    const updated = [...steps];
                                    updated[idx].config.post_type = e.target.value;
                                    setSteps(updated);
                                  }}
                                  className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                                >
                                  <option value="post">Post</option>
                                  <option value="page">Page</option>
                                </select>
                              </div>
                              <div>
                                <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Status</label>
                                <select
                                  value={step.config.post_status}
                                  onChange={(e) => {
                                    const updated = [...steps];
                                    updated[idx].config.post_status = e.target.value;
                                    setSteps(updated);
                                  }}
                                  className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                                >
                                  <option value="draft">Draft</option>
                                  <option value="publish">Published</option>
                                </select>
                              </div>
                            </div>
                          </div>

                          <div>
                            <div className="flex justify-between items-center mb-1">
                              <label className="block text-xs font-semibold text-slate-500 uppercase">Post Body Content</label>
                              <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'content', v)} />
                            </div>
                            <textarea
                              rows="3"
                              value={step.config.content}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.content = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500 text-xs"
                            ></textarea>
                          </div>
                        </div>
                      )}
                      {/* OpenAI AI Action Form */}
                      {step.type === 'openai_ai_action' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">OpenAI API Credentials</label>
                              <select
                                value={step.config.connection_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  const nextConnId = e.target.value;
                                  updated[idx].config.connection_id = nextConnId;
                                  const chosen = connections.find(c => String(c.id) === String(nextConnId));
                                  const currentAuthor = (updated[idx].config.author || '').trim();
                                  if (chosen?.credentials?.author_urn && (!currentAuthor || currentAuthor.includes('YOUR_PERSON_ID'))) {
                                    updated[idx].config.author = chosen.credentials.author_urn;
                                  }
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="">Select Credentials</option>
                                {connections.filter(c => c.service === 'openai').map(c => {
                                  const authLabel = c.auth_type === 'bearer' ? 'Bearer Token' :
                                                    c.auth_type === 'apikey' ? 'API Key' :
                                                    c.auth_type === 'basic' ? 'Basic Auth' :
                                                    c.auth_type === 'custom' ? 'Custom Headers' : c.auth_type;
                                  return (
                                    <option key={c.id} value={c.id}>{c.name} ({authLabel})</option>
                                  );
                                })}
                              </select>
                            </div>

                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">AI Output Task</label>
                              <select
                                value={step.config.ai_task || 'summary'}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.ai_task = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="summary">Generate Summary</option>
                                <option value="blog">Generate Blog Post</option>
                                <option value="tags">Generate Tags list</option>
                                <option value="description">Generate SEO Meta Description</option>
                                <option value="product_description">Generate Product Description + Short</option>
                                <option value="translate">Translate Post Title + Content</option>
                                <option value="social_drafts">Generate Social Media Drafts</option>
                                <option value="review_analysis">Analyze Customer Review</option>
                              </select>
                            </div>
                          </div>

                          {step.config.ai_task === 'translate' && (
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Target Language</label>
                              <input
                                type="text"
                                placeholder="e.g. Spanish, French, German"
                                value={step.config.target_language || 'Spanish'}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.target_language = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              />
                            </div>
                          )}

                          {step.config.ai_task === 'product_description' && (
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Tone</label>
                              <input
                                type="text"
                                placeholder="Clear, helpful, and factual"
                                value={step.config.tone || 'Clear, helpful, and factual'}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.tone = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              />
                            </div>
                          )}

                          {step.config.ai_task === 'social_drafts' && (
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Platforms (comma-separated: linkedin, facebook, x)</label>
                              <input
                                type="text"
                                placeholder="linkedin, facebook, x"
                                value={Array.isArray(step.config.platforms) ? step.config.platforms.join(', ') : (step.config.platforms || 'linkedin, facebook, x')}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.platforms = e.target.value.split(',').map(s => s.trim()).filter(Boolean);
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              />
                            </div>
                          )}

                          <div>
                            <div className="flex justify-between items-center mb-1">
                              <label className="block text-xs font-semibold text-slate-500 uppercase">Input Text / Prompt Content</label>
                              <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'prompt', v)} />
                            </div>
                            <textarea
                              rows="4"
                              placeholder="Insert text or variables (e.g. {{trigger.post_content}})"
                              value={step.config.prompt}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.prompt = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500 text-xs"
                            ></textarea>
                          </div>
                        </div>
                      )}

                      {/* LinkedIn Create Post Form */}
                      {step.type === 'linkedin_create_post' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">LinkedIn Credentials</label>
                              <select
                                value={step.config.connection_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  const nextConnId = e.target.value;
                                  updated[idx].config.connection_id = nextConnId;
                                  const chosen = connections.find(c => String(c.id) === String(nextConnId));
                                  const currentAuthor = (updated[idx].config.author || '').trim();
                                  if (chosen?.credentials?.author_urn && (!currentAuthor || currentAuthor.includes('YOUR_PERSON_ID'))) {
                                    updated[idx].config.author = chosen.credentials.author_urn;
                                  }
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="">Select Credentials</option>
                                {connections.filter(c => c.service === 'linkedin').map(c => {
                                  const authLabel = c.auth_type === 'oauth2' ? 'OAuth 2.0' :
                                                    c.auth_type === 'bearer' ? 'Bearer Token' : c.auth_type;
                                  return (
                                    <option key={c.id} value={c.id}>{c.name} ({authLabel})</option>
                                  );
                                })}
                              </select>
                            </div>

                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Visibility</label>
                              <select
                                value={step.config.visibility || 'PUBLIC'}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.visibility = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="PUBLIC">Public</option>
                                <option value="CONNECTIONS">Connections Only</option>
                              </select>
                            </div>
                          </div>

                          <div>
                            <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Author URN</label>
                            <input
                              type="text"
                              placeholder="urn:li:person:YOUR_PERSON_ID or urn:li:organization:12345"
                              value={step.config.author || ''}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.author = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500 text-xs font-mono"
                            />
                            <p className="text-[11px] text-slate-500 mt-1">
                              Replace <code>YOUR_PERSON_ID</code> with your LinkedIn member ID (from your connected OAuth account or profile <code>sub</code>).
                            </p>
                          </div>

                          <div>
                            <div className="flex justify-between items-center mb-1">
                              <label className="block text-xs font-semibold text-slate-500 uppercase">Post Text (Commentary)</label>
                              <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'text', v)} />
                            </div>
                            <textarea
                              rows="4"
                              placeholder="Write your LinkedIn post or insert variables (e.g. {{steps.step_ai_summary.text}})"
                              value={step.config.text || ''}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.text = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500 text-xs"
                            ></textarea>
                          </div>
                        </div>
                      )}

                      {/* WooCommerce Update Product Form */}
                      {step.type === 'wc_update_product' && (
                        <div className="space-y-4">
                          <div>
                            <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Product ID</label>
                            <input
                              type="text"
                              placeholder="{{trigger.product_id}}"
                              value={step.config.product_id || ''}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.product_id = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                            />
                          </div>
                          <div>
                            <div className="flex justify-between items-center mb-1">
                              <label className="block text-xs font-semibold text-slate-500 uppercase">Full Description</label>
                              <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'description', v)} />
                            </div>
                            <textarea
                              rows="3"
                              placeholder="{{steps.step_ai_product_desc.description}}"
                              value={step.config.description || ''}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.description = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                            ></textarea>
                          </div>
                          <div>
                            <div className="flex justify-between items-center mb-1">
                              <label className="block text-xs font-semibold text-slate-500 uppercase">Short Description</label>
                              <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'short_description', v)} />
                            </div>
                            <textarea
                              rows="2"
                              placeholder="{{steps.step_ai_product_desc.short_description}}"
                              value={step.config.short_description || ''}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.short_description = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                            ></textarea>
                          </div>
                        </div>
                      )}

                      {/* Telegram Send Message Form */}
                      {step.type === 'telegram_send_message' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Telegram Bot Credentials</label>
                              <select
                                value={step.config.connection_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.connection_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="">Select Credentials</option>
                                {connections.filter(c => c.service === 'telegram').map(c => (
                                  <option key={c.id} value={c.id}>{c.name}</option>
                                ))}
                              </select>
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Chat ID</label>
                              <input
                                type="text"
                                placeholder="e.g. -1001234567890 or @channel"
                                value={step.config.chat_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.chat_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                          </div>
                          <div>
                            <div className="flex justify-between items-center mb-1">
                              <label className="block text-xs font-semibold text-slate-500 uppercase">Message Text</label>
                              <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'text', v)} />
                            </div>
                            <textarea
                              rows="4"
                              placeholder="New Order #{{trigger.order_number}}..."
                              value={step.config.text || ''}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.text = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                            ></textarea>
                          </div>
                        </div>
                      )}

                      {/* WhatsApp Send Template Form */}
                      {step.type === 'whatsapp_send_template' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">WhatsApp Cloud Credentials</label>
                              <select
                                value={step.config.connection_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.connection_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="">Select Credentials</option>
                                {connections.filter(c => c.service === 'whatsapp').map(c => (
                                  <option key={c.id} value={c.id}>{c.name}</option>
                                ))}
                              </select>
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Phone Number ID</label>
                              <input
                                type="text"
                                placeholder="Numeric Meta Phone Number ID"
                                value={step.config.phone_number_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.phone_number_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                          </div>
                          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Recipient Phone</label>
                              <input
                                type="text"
                                placeholder="{{trigger.billing_phone}}"
                                value={step.config.to || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.to = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Template Name</label>
                              <input
                                type="text"
                                placeholder="order_payment_confirmation"
                                value={step.config.template_name || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.template_name = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Language Code</label>
                              <input
                                type="text"
                                placeholder="en_US"
                                value={step.config.language_code || 'en_US'}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.language_code = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                          </div>
                          <div>
                            <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Body Parameters (one per line)</label>
                            <textarea
                              rows="3"
                              placeholder="{{trigger.billing_first_name}}&#10;{{trigger.order_number}}&#10;{{trigger.total}}"
                              value={Array.isArray(step.config.body_params) ? step.config.body_params.join('\n') : (step.config.body_params || '')}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.body_params = e.target.value.split('\n');
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                            ></textarea>
                          </div>
                        </div>
                      )}

                      {/* Slack Post Message Form */}
                      {step.type === 'slack_post_message' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Slack Bot Credentials</label>
                              <select
                                value={step.config.connection_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.connection_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="">Select Credentials</option>
                                {connections.filter(c => c.service === 'slack').map(c => (
                                  <option key={c.id} value={c.id}>{c.name}</option>
                                ))}
                              </select>
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Channel</label>
                              <input
                                type="text"
                                placeholder="#general or C0123456"
                                value={step.config.channel || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.channel = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                          </div>
                          <div>
                            <div className="flex justify-between items-center mb-1">
                              <label className="block text-xs font-semibold text-slate-500 uppercase">Message Text</label>
                              <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'text', v)} />
                            </div>
                            <textarea
                              rows="4"
                              placeholder="New WordPress User Registered..."
                              value={step.config.text || ''}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.text = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                            ></textarea>
                          </div>
                        </div>
                      )}

                      {/* Discord Send Message Form */}
                      {step.type === 'discord_send_message' && (
                        <div className="space-y-4">
                          <div>
                            <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Discord Webhook Credentials</label>
                            <select
                              value={step.config.connection_id || ''}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.connection_id = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                            >
                              <option value="">Select Credentials</option>
                              {connections.filter(c => c.service === 'discord').map(c => (
                                <option key={c.id} value={c.id}>{c.name}</option>
                              ))}
                            </select>
                          </div>
                          <div>
                            <div className="flex justify-between items-center mb-1">
                              <label className="block text-xs font-semibold text-slate-500 uppercase">Message Content</label>
                              <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'content', v)} />
                            </div>
                            <textarea
                              rows="4"
                              placeholder="**ZapPress Workflow Failed**..."
                              value={step.config.content || ''}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.content = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                            ></textarea>
                          </div>
                        </div>
                      )}

                      {/* Airtable Create Record Form */}
                      {step.type === 'airtable_create_record' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Airtable Credentials</label>
                              <select
                                value={step.config.connection_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.connection_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="">Select Credentials</option>
                                {connections.filter(c => c.service === 'airtable').map(c => (
                                  <option key={c.id} value={c.id}>{c.name}</option>
                                ))}
                              </select>
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Base ID</label>
                              <input
                                type="text"
                                placeholder="appXXXXXXXXXXXXXX"
                                value={step.config.base_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.base_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Table Name</label>
                              <input
                                type="text"
                                placeholder="Orders"
                                value={step.config.table_name || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.table_name = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                          </div>
                          <div>
                            <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Record Fields (JSON)</label>
                            <textarea
                              rows="5"
                              value={typeof step.config.fields === 'string' ? step.config.fields : JSON.stringify(step.config.fields || {}, null, 2)}
                              onChange={(e) => {
                                const updated = [...steps];
                                try {
                                  updated[idx].config.fields = JSON.parse(e.target.value);
                                } catch (_) {
                                  updated[idx].config.fields = e.target.value;
                                }
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                            ></textarea>
                          </div>
                        </div>
                      )}

                      {/* Mailchimp Add/Upsert Subscriber Form */}
                      {step.type === 'mailchimp_add_subscriber' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Mailchimp Credentials</label>
                              <select
                                value={step.config.connection_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.connection_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="">Select Credentials</option>
                                {connections.filter(c => c.service === 'mailchimp').map(c => (
                                  <option key={c.id} value={c.id}>{c.name}</option>
                                ))}
                              </select>
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Audience / List ID</label>
                              <input
                                type="text"
                                placeholder="e.g. a1b2c3d4e5"
                                value={step.config.list_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.list_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">New Contact Status</label>
                              <select
                                value={step.config.status_if_new || 'pending'}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.status_if_new = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="pending">Pending (Double Opt-In)</option>
                                <option value="subscribed">Subscribed (With Consent)</option>
                                <option value="transactional">Transactional</option>
                                <option value="unsubscribed">Unsubscribed</option>
                              </select>
                            </div>
                          </div>
                          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Email Address</label>
                              <input
                                type="text"
                                placeholder="{{trigger.billing_email}}"
                                value={step.config.email || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.email = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">First Name</label>
                              <input
                                type="text"
                                placeholder="{{trigger.billing_first_name}}"
                                value={step.config.first_name || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.first_name = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Last Name</label>
                              <input
                                type="text"
                                placeholder="{{trigger.billing_last_name}}"
                                value={step.config.last_name || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.last_name = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                          </div>
                        </div>
                      )}

                      {/* Brevo Create Contact Form */}
                      {step.type === 'brevo_create_contact' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Brevo Credentials</label>
                              <select
                                value={step.config.connection_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.connection_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="">— Choose a Brevo API Key credential —</option>
                                {connections.filter(c => c.service === 'brevo').map(c => (
                                  <option key={c.id} value={c.id}>{c.name}</option>
                                ))}
                              </select>
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">List IDs (optional, comma-separated)</label>
                              <input
                                type="text"
                                placeholder="e.g. 12, 34"
                                value={step.config.list_ids || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.list_ids = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                          </div>
                          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                              <div className="flex justify-between items-center mb-1">
                                <label className="block text-xs font-semibold text-slate-500 uppercase">Email</label>
                                <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'email', v)} />
                              </div>
                              <input
                                type="text"
                                placeholder="{{trigger.fields.your-email}}"
                                value={step.config.email || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.email = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">First Name</label>
                              <input
                                type="text"
                                placeholder="{{trigger.fields.your-name}}"
                                value={step.config.first_name || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.first_name = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Last Name</label>
                              <input
                                type="text"
                                value={step.config.last_name || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.last_name = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                          </div>
                        </div>
                      )}

                      {/* Razorpay Fetch Payment Form */}
                      {step.type === 'razorpay_fetch_payment' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Razorpay Credentials</label>
                              <select
                                value={step.config.connection_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.connection_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="">— Choose a Razorpay Basic Auth credential —</option>
                                {connections.filter(c => c.service === 'razorpay').map(c => (
                                  <option key={c.id} value={c.id}>{c.name}</option>
                                ))}
                              </select>
                            </div>
                            <div>
                              <div className="flex justify-between items-center mb-1">
                                <label className="block text-xs font-semibold text-slate-500 uppercase">Payment ID</label>
                                <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'payment_id', v)} />
                              </div>
                              <input
                                type="text"
                                placeholder="{{trigger.transaction_id}}"
                                value={step.config.payment_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.payment_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                          </div>
                        </div>
                      )}

                      {/* Notion Create Database Page Form */}
                      {step.type === 'notion_create_page' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Notion Credentials</label>
                              <select
                                value={step.config.connection_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.connection_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="">— Choose a Notion Bearer credential —</option>
                                {connections.filter(c => c.service === 'notion').map(c => (
                                  <option key={c.id} value={c.id}>{c.name}</option>
                                ))}
                              </select>
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Notion Database ID</label>
                              <input
                                type="text"
                                placeholder="32-char Notion Database ID"
                                value={step.config.database_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.database_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                          </div>
                          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Title ({step.config.title_property || 'Name'})</label>
                              <input
                                type="text"
                                value={step.config.title_value || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.title_value = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Email ({step.config.email_property || 'Email'})</label>
                              <input
                                type="text"
                                value={step.config.email || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.email = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Message ({step.config.message_property || 'Message'})</label>
                              <input
                                type="text"
                                value={step.config.message || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.message = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                          </div>
                        </div>
                      )}

                      {/* Zoho CRM Upsert Lead Form */}
                      {step.type === 'zoho_crm_upsert_lead' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Zoho CRM Connection (OAuth 2.0)</label>
                              <select
                                value={step.config.connection_id || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.connection_id = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                              >
                                <option value="">— Choose a connected Zoho CRM credential —</option>
                                {connections.filter(c => c.service === 'zoho').map(c => (
                                  <option key={c.id} value={c.id}>{c.name}{c.credentials?.data_center ? ` (${c.credentials.data_center})` : ''}</option>
                                ))}
                              </select>
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Lead Source</label>
                              <input
                                type="text"
                                placeholder="WooCommerce"
                                value={step.config.lead_source || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.lead_source = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                          </div>
                          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <div>
                              <div className="flex justify-between items-center mb-1">
                                <label className="block text-xs font-semibold text-slate-500 uppercase">Email</label>
                                <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'email', v)} />
                              </div>
                              <input
                                type="text"
                                placeholder="{{trigger.billing_email}}"
                                value={step.config.email || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.email = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">First Name</label>
                              <input
                                type="text"
                                placeholder="{{trigger.billing_first_name}}"
                                value={step.config.first_name || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.first_name = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Last Name</label>
                              <input
                                type="text"
                                placeholder="{{trigger.billing_last_name}}"
                                value={step.config.last_name || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.last_name = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Phone</label>
                              <input
                                type="text"
                                placeholder="{{trigger.billing_phone}}"
                                value={step.config.phone || ''}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.phone = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs font-mono"
                              />
                            </div>
                          </div>
                        </div>
                      )}

                      {/* Response Mapping Form */}
                      {step.type === 'response_mapping' && (
                        <div className="space-y-4">
                          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                              <div className="flex justify-between items-center mb-1">
                                <label className="block text-xs font-semibold text-slate-500 uppercase">Source Value</label>
                                <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'source_value', v)} />
                              </div>
                              <input
                                type="text"
                                required
                                placeholder="e.g. {{steps.step_1.customer_id}}"
                                value={step.config.source_value}
                                onChange={(e) => {
                                  const updated = [...steps];
                                  updated[idx].config.source_value = e.target.value;
                                  setSteps(updated);
                                }}
                                className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500"
                              />
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                              <div>
                                <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Destination Type</label>
                                <select
                                  value={step.config.destination_type}
                                  onChange={(e) => {
                                    const updated = [...steps];
                                    updated[idx].config.destination_type = e.target.value;
                                    setSteps(updated);
                                  }}
                                  className="w-full border border-slate-300 rounded px-2.5 py-1.5 focus:outline-none bg-white text-slate-900 text-xs"
                                >
                                  <option value="user_meta">User Meta</option>
                                  <option value="post_meta">Post Meta</option>
                                  <option value="wc_order_meta">WooCommerce Order Meta</option>
                                  <option value="acf">ACF Field</option>
                                </select>
                              </div>
                              <div>
                                <label className="block text-xs font-semibold text-slate-500 uppercase mb-1">Destination Key</label>
                                <input
                                  type="text"
                                  required
                                  placeholder="e.g. crm_user_id"
                                  value={step.config.destination_key}
                                  onChange={(e) => {
                                    const updated = [...steps];
                                    updated[idx].config.destination_key = e.target.value;
                                    setSteps(updated);
                                  }}
                                  className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500"
                                />
                              </div>
                            </div>
                          </div>

                          <div>
                            <div className="flex justify-between items-center mb-1">
                              <label className="block text-xs font-semibold text-slate-500 uppercase">Target Object ID (Optional)</label>
                              <VariableSelector sampleData={lastTrigger?.data} onSelect={(v) => insertVariable(idx, 'target_id', v)} />
                            </div>
                            <input
                              type="text"
                              placeholder="Defaults to active Trigger User ID / Post ID"
                              value={step.config.target_id}
                              onChange={(e) => {
                                const updated = [...steps];
                                updated[idx].config.target_id = e.target.value;
                                setSteps(updated);
                              }}
                              className="w-full border border-slate-300 rounded px-3 py-1.5 focus:outline-none bg-white text-slate-900 focus:border-blue-500"
                            />
                          </div>
                        </div>
                      )}

                      </div>
                      )}

                      </div>

                      {/* Connector */}
                      <div className="flex flex-col items-center py-1">
                        <div className="h-6 w-0.5 bg-slate-300" />
                        <div className="w-2 h-2 rounded-full bg-slate-300" />
                      </div>
                    </React.Fragment>
                  );
                })}
              </div>

              {/* Clean Add Step Interaction */}
              {steps.length === 0 ? (
                <div className="bg-white/90 rounded-2xl border-2 border-dashed border-slate-300 p-8 text-center space-y-3">
                  <p className="text-sm font-semibold text-slate-800">
                    Add your first Condition or Action
                  </p>
                  <p className="text-xs text-slate-500 max-w-md mx-auto">
                    Connect WordPress, WooCommerce, OpenAI, Slack, Zoho CRM, or any custom API to run automatically after this trigger.
                  </p>
                  <button
                    type="button"
                    onClick={() => setStepPickerOpen(true)}
                    className="zappress-btn-primary inline-flex items-center gap-2 px-5 py-2.5 text-sm"
                  >
                    <Plus className="w-4 h-4" /> Add First Step
                  </button>
                </div>
              ) : (
                <div className="flex justify-center pt-1">
                  <button
                    type="button"
                    onClick={() => setStepPickerOpen(true)}
                    className="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-white border border-slate-300 text-slate-700 hover:border-indigo-500 hover:text-indigo-700 hover:bg-indigo-50/40 font-semibold text-sm shadow-xs transition-all cursor-pointer"
                  >
                    <Plus className="w-4 h-4 text-indigo-600" /> Add Step
                  </button>
                </div>
              )}
            </div>
          </div>

          <StepPickerModal
            isOpen={stepPickerOpen}
            onClose={() => setStepPickerOpen(false)}
            onSelect={addStep}
            integrationsRegistry={integrationsRegistry}
          />

          <BuilderInspectorDrawer
            isOpen={notesOpen}
            onClose={() => setNotesOpen(false)}
            description={description}
            setDescription={setDescription}
          />
        </div>
  )}
</div>
  );
}
