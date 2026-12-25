import React, { useState, useEffect } from 'react';
import { Plus, Trash, Shield, ShieldCheck, ShieldAlert, RefreshCw, Key, X, Edit } from 'lucide-react';
import { useUI } from '../context/UIContext';
import GoogleSheetSetup from './GoogleSheetSetup';
import { IntegrationBadge, INTEGRATION_LOGOS } from '../data/integrationLogos';

const SERVICE_STYLES = {
  openai:     { accent: '#EC4899', bg: '#FDF2F8', label: 'OpenAI' },
  hubspot:    { accent: '#F59E0B', bg: '#FFFBEB', label: 'HubSpot' },
  linkedin:   { accent: '#0A66C2', bg: '#EFF6FF', label: 'LinkedIn' },
  telegram:   { accent: '#0EA5E9', bg: '#F0F9FF', label: 'Telegram' },
  whatsapp:   { accent: '#22C55E', bg: '#F0FDF4', label: 'WhatsApp' },
  slack:      { accent: '#7C3AED', bg: '#F5F3FF', label: 'Slack' },
  discord:    { accent: '#5865F2', bg: '#EEF2FF', label: 'Discord' },
  airtable:   { accent: '#D97706', bg: '#FFFBEB', label: 'Airtable' },
  mailchimp:  { accent: '#CA8A04', bg: '#FEF9C3', label: 'Mailchimp' },
  brevo:      { accent: '#0B996E', bg: '#ECFDF5', label: 'Brevo' },
  razorpay:   { accent: '#2563EB', bg: '#EFF6FF', label: 'Razorpay' },
  notion:     { accent: '#0F172A', bg: '#F1F5F9', label: 'Notion' },
  zoho:       { accent: '#E11D48', bg: '#FFF1F2', label: 'Zoho CRM' },
  salesforce: { accent: '#06B6D4', bg: '#ECFEFF', label: 'Salesforce' },
  twilio:     { accent: '#EF4444', bg: '#FEF2F2', label: 'Twilio' },
  stripe:     { accent: '#4F46E5', bg: '#EEF2FF', label: 'Stripe' },
  custom:     { accent: '#2563EB', bg: '#EFF6FF', label: 'Custom' },
};

// Services with a built-in test endpoint; others ask for a URL to call.
const TESTABLE_SERVICES = ['openai', 'stripe', 'hubspot', 'twilio', 'zoho'];

const AUTH_LABELS = {
  bearer: 'Bearer Token',
  apikey: 'API Key',
  basic:  'Basic Auth',
  custom: 'Custom Headers',
  oauth2: 'OAuth 2.0',
};

/**
 * Connections Component
 * Admin UI for managing encrypted third-party credentials (API keys, oauth headers, custom configs).
 * Handles adding new auth credentials and deleting existing ones.
 *
 * @param {object} props
 * @param {function} props.apiRequest REST client request helper
 */
export default function Connections({ apiRequest }) {
  const { showSuccess, showError, showInfo, confirm } = useUI();
  const [connections, setConnections]     = useState([]);
  const [loading, setLoading]             = useState(true);
  const [showForm, setShowForm]           = useState(false);
  const [showSheetGuide, setShowSheetGuide] = useState(false);
  const [name, setName]                   = useState('');
  const [service, setService]             = useState('openai');
  const [authType, setAuthType]           = useState('bearer');
  const [apiKey, setApiKey]               = useState('');
  const [bearerToken, setBearerToken]     = useState('');
  const [username, setUsername]           = useState('');
  const [password, setPassword]           = useState('');
  const [customHeaders, setCustomHeaders] = useState([{ key: '', value: '' }]);
  const [clientId, setClientId]           = useState('');
  const [clientSecret, setClientSecret]   = useState('');
  const [dataCenter, setDataCenter]       = useState('zoho.com');
  const [editingId, setEditingId]         = useState(null);
  const [origAuthType, setOrigAuthType]   = useState('bearer');
  const [testingId, setTestingId]         = useState(null);
  const [testUrlFor, setTestUrlFor]       = useState(null);
  const [testUrl, setTestUrl]             = useState('');

  const isEditing   = editingId !== null;
  // Secrets are never sent back to the browser, so credential fields can stay blank when editing.
  const secretRequired = !isEditing || authType !== origAuthType;

  const fetchConnections = async () => {
    setLoading(true);
    try {
      const data = await apiRequest('/connections');
      if (data) setConnections(data);
    } catch (err) { console.error(err); }
    finally { setLoading(false); }
  };

  useEffect(() => {
    fetchConnections();
    const params = new URLSearchParams(window.location.search);
    if (params.get('oauth_status') === 'connected') {
      showSuccess('OAuth account connected successfully!');
      params.delete('oauth_status');
      params.delete('connection');
      const nextUrl = `${window.location.pathname}${params.toString() ? `?${params.toString()}` : ''}`;
      window.history.replaceState({}, '', nextUrl);
    }
  }, []);

  const handleSave = async (e) => {
    e.preventDefault();
    if (!name.trim()) return;
    let credentials;
    if (authType === 'apikey' && (secretRequired || apiKey))      credentials = { api_key: apiKey };
    if (authType === 'bearer' && (secretRequired || bearerToken)) credentials = { token: bearerToken };
    if (authType === 'basic' && (secretRequired || username || password)) {
      if (!username || !password) { showError('Enter both a username and a password, or leave both blank to keep the current ones.'); return; }
      credentials = { username, password };
    }
    // Existing header values come back masked; the server keeps the stored value for unchanged ones.
    if (authType === 'custom')  credentials = { headers: customHeaders.filter(h => h.key.trim()) };
    if (authType === 'oauth2' && (secretRequired || clientId || clientSecret || service === 'zoho')) {
      credentials = {
        client_id: clientId.trim(),
        ...(clientSecret ? { client_secret: clientSecret } : {}),
        ...(service === 'zoho' ? { data_center: dataCenter } : {}),
      };
    }
    try {
      const payload = { name, service, auth_type: authType };
      if (!isEditing && authType === 'oauth2') payload.status = 'disconnected';
      if (credentials) payload.credentials = credentials;
      await apiRequest(isEditing ? `/connections/${editingId}` : '/connections', {
        method: isEditing ? 'PUT' : 'POST',
        body: JSON.stringify(payload)
      });
      setShowForm(false);
      resetForm();
      showSuccess(isEditing ? 'Credentials updated.' : 'Credentials saved successfully!');
      fetchConnections();
    } catch (err) {
      showError('Error saving: ' + (err.message || err));
    }
  };

  const handleDelete = async (id) => {
    try {
      const response = await apiRequest(`/connections/${id}`, { method: 'DELETE' });
      if (response?.status === 'conflict') {
        const ok = await confirm({
          title: 'Credential In Use',
          message: `This credential is used by the following workflows:\n\n• ${response.workflows.join('\n• ')}\n\nDelete anyway? Those workflows may stop working.`,
          confirmLabel: 'Delete Anyway',
          cancelLabel: 'Keep It',
          danger: true,
        });
        if (ok) {
          await apiRequest(`/connections/${id}?force=true`, { method: 'DELETE' });
          showSuccess('Credential deleted.');
          fetchConnections();
        }
      } else {
        showSuccess('Credential deleted.');
        fetchConnections();
      }
    } catch (err) { showError('Error: ' + err.message); }
  };

  const openEdit = (conn) => {
    resetForm();
    setEditingId(conn.id);
    setName(conn.name);
    setService(conn.service);
    setAuthType(conn.auth_type);
    setOrigAuthType(conn.auth_type);
    const headers = conn.credentials?.headers;
    if (conn.auth_type === 'custom' && Array.isArray(headers) && headers.length) {
      setCustomHeaders(headers.map(h => ({ key: h.key, value: h.value })));
    }
    if (conn.auth_type === 'oauth2') {
      setClientId(conn.credentials?.client_id || '');
      setDataCenter(conn.credentials?.data_center || 'zoho.com');
    }
    setShowForm(true);
  };

  const runTest = async (conn, url) => {
    setTestingId(conn.id);
    try {
      const res = await apiRequest(`/connections/${conn.id}/test`, {
        method: 'POST',
        body: JSON.stringify(url ? { url } : {})
      });
      if (res.success) showSuccess(`${conn.name}: ${res.message}`);
      else showError(`${conn.name}: ${res.message}`);
      fetchConnections();
    } catch (err) {
      showError(err.message);
    } finally {
      setTestingId(null);
    }
  };

  const handleTest = (conn) => {
    if (TESTABLE_SERVICES.includes(conn.service)) {
      runTest(conn);
    } else {
      setTestUrl('');
      setTestUrlFor(conn);
    }
  };

  const handleOAuthAuthorize = async (conn) => {
    setTestingId(conn.id);
    try {
      const res = await apiRequest(`/oauth/connections/${conn.id}/authorize`, { method: 'POST' });
      if (res?.authorize_url) {
        window.location.assign(res.authorize_url);
      }
    } catch (err) {
      showError(err.message || 'Could not start OAuth authorization.');
    } finally {
      setTestingId(null);
    }
  };

  const handleOAuthDisconnect = async (conn) => {
    setTestingId(conn.id);
    try {
      await apiRequest(`/oauth/connections/${conn.id}/disconnect`, { method: 'POST' });
      showSuccess(`${conn.name} disconnected.`);
      fetchConnections();
    } catch (err) {
      showError(err.message || 'Failed to disconnect.');
    } finally {
      setTestingId(null);
    }
  };

  const resetForm = () => {
    setEditingId(null); setOrigAuthType('bearer');
    setName(''); setService('openai'); setAuthType('bearer');
    setApiKey(''); setBearerToken(''); setUsername(''); setPassword('');
    setClientId(''); setClientSecret(''); setDataCenter('zoho.com');
    setCustomHeaders([{ key: '', value: '' }]);
  };

  if (loading) return (
    <div className="flex justify-center items-center py-24">
      <RefreshCw className="animate-spin w-8 h-8" style={{ color: '#2563EB' }} />
    </div>
  );

  return (
    <div className="space-y-6">

      {/* Header */}
      <div className="flex justify-between items-center">
        <div>
          <h1 className="text-xl font-bold" style={{ color: '#0F172A' }}>API Credentials</h1>
          <p className="text-sm mt-0.5" style={{ color: '#64748B' }}>
            Securely store authentication credentials for external service integrations.
          </p>
        </div>
        <div className="flex gap-2.5">
          <button
            onClick={() => setShowSheetGuide(true)}
            className="zappress-btn-secondary flex items-center gap-2 px-4 py-2.5"
            title="Step-by-step guide to send data to a Google Sheet"
          >
            Google Sheets setup
          </button>
          <button
            onClick={() => setShowForm(true)}
            className="zappress-btn-primary flex items-center gap-2 px-4 py-2.5"
          >
            <Plus className="w-4 h-4" /> Add Credentials
          </button>
        </div>
      </div>

      {showSheetGuide && <GoogleSheetSetup apiRequest={apiRequest} onClose={() => setShowSheetGuide(false)} />}

      {/* Modal Form */}
      {showForm && (
        <div
          className="fixed inset-0 z-[100] !mt-0 flex items-center justify-center p-4"
          style={{ background: 'rgba(15,23,42,0.5)', backdropFilter: 'blur(4px)' }}
        >
          <div className="zappress-modal w-full max-w-lg p-0 overflow-hidden">
            {/* Modal Header */}
            <div
              className="flex justify-between items-center px-6 py-5"
              style={{ borderBottom: '1px solid #E2E8F0' }}
            >
              <div className="flex items-center gap-2.5">
                <div className="w-8 h-8 rounded-lg flex items-center justify-center" style={{ background: '#EFF6FF' }}>
                  <Shield className="w-4 h-4" style={{ color: '#2563EB' }} />
                </div>
                <h3 className="font-bold text-base" style={{ color: '#0F172A' }}>{isEditing ? 'Edit API Credentials' : 'New API Credentials'}</h3>
              </div>
              <button
                onClick={() => { setShowForm(false); resetForm(); }}
                aria-label="Close"
                title="Close"
                className="w-8 h-8 rounded-lg flex items-center justify-center cursor-pointer border-0 bg-transparent"
                style={{ color: '#94A3B8' }}
                onMouseEnter={e => { e.currentTarget.style.background = '#F1F5F9'; }}
                onMouseLeave={e => { e.currentTarget.style.background = 'transparent'; }}
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleSave} className="px-6 py-5 space-y-4">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-semibold uppercase tracking-wide mb-1.5" style={{ color: '#64748B' }}>
                    Name *
                  </label>
                  <input type="text" required placeholder="e.g. OpenAI Production" value={name} onChange={e => setName(e.target.value)} className="w-full" />
                </div>
                <div>
                  <label className="block text-xs font-semibold uppercase tracking-wide mb-1.5" style={{ color: '#64748B' }}>
                    Service
                  </label>
                  <select value={service} onChange={e => setService(e.target.value)} className="w-full">
                    <option value="openai">OpenAI (ChatGPT)</option>
                    <option value="hubspot">HubSpot</option>
                    <option value="linkedin">LinkedIn</option>
                    <option value="telegram">Telegram Bot</option>
                    <option value="whatsapp">WhatsApp Cloud API</option>
                    <option value="slack">Slack</option>
                    <option value="discord">Discord Webhook</option>
                    <option value="airtable">Airtable</option>
                    <option value="mailchimp">Mailchimp</option>
                    <option value="brevo">Brevo</option>
                    <option value="razorpay">Razorpay</option>
                    <option value="notion">Notion</option>
                    <option value="zoho">Zoho CRM</option>
                    <option value="salesforce">Salesforce</option>
                    <option value="twilio">Twilio SMS</option>
                    <option value="stripe">Stripe</option>
                    <option value="custom">Custom API Endpoint</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold uppercase tracking-wide mb-1.5" style={{ color: '#64748B' }}>
                  Authentication Type
                </label>
                <select value={authType} onChange={e => setAuthType(e.target.value)} className="w-full">
                  <option value="bearer">Bearer Token</option>
                  <option value="oauth2">OAuth 2.0 (Authorization Code)</option>
                  <option value="apikey">API Key</option>
                  <option value="basic">Basic Auth (Username / Password)</option>
                  <option value="custom">Custom HTTP Headers</option>
                </select>
              </div>

              {authType === 'bearer' && (
                <div>
                  <label className="block text-xs font-semibold uppercase tracking-wide mb-1.5" style={{ color: '#64748B' }}>Bearer Token</label>
                  <input type="password" required={secretRequired} placeholder={isEditing && !secretRequired ? 'Leave blank to keep the current token' : 'Paste bearer token…'} autoComplete="new-password" value={bearerToken} onChange={e => setBearerToken(e.target.value)} className="w-full" style={{ fontFamily: 'monospace' }} />
                </div>
              )}
              {authType === 'apikey' && (
                <div>
                  <label className="block text-xs font-semibold uppercase tracking-wide mb-1.5" style={{ color: '#64748B' }}>API Key</label>
                  <input type="password" required={secretRequired} placeholder={isEditing && !secretRequired ? 'Leave blank to keep the current key' : 'Paste API key…'} autoComplete="new-password" value={apiKey} onChange={e => setApiKey(e.target.value)} className="w-full" style={{ fontFamily: 'monospace' }} />
                </div>
              )}
              {authType === 'basic' && (
                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <label className="block text-xs font-semibold uppercase tracking-wide mb-1.5" style={{ color: '#64748B' }}>Username</label>
                    <input type="text" required={secretRequired} placeholder={isEditing && !secretRequired ? 'Leave blank to keep' : ''} value={username} onChange={e => setUsername(e.target.value)} className="w-full" />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold uppercase tracking-wide mb-1.5" style={{ color: '#64748B' }}>Password</label>
                    <input type="password" required={secretRequired} placeholder={isEditing && !secretRequired ? 'Leave blank to keep' : ''} autoComplete="new-password" value={password} onChange={e => setPassword(e.target.value)} className="w-full" />
                  </div>
                </div>
              )}
              {authType === 'oauth2' && (
                <div className="space-y-3">
                  {service === 'zoho' && (
                    <div>
                      <label className="block text-xs font-semibold uppercase tracking-wide mb-1.5" style={{ color: '#64748B' }}>Zoho Data Center</label>
                      <select value={dataCenter} onChange={e => setDataCenter(e.target.value)} className="w-full">
                        <option value="zoho.com">United States (zoho.com)</option>
                        <option value="zoho.eu">Europe (zoho.eu)</option>
                        <option value="zoho.in">India (zoho.in)</option>
                        <option value="zoho.com.au">Australia (zoho.com.au)</option>
                      </select>
                    </div>
                  )}
                  <div>
                    <label className="block text-xs font-semibold uppercase tracking-wide mb-1.5" style={{ color: '#64748B' }}>Client ID</label>
                    <input type="text" required={secretRequired} placeholder="OAuth Client ID" value={clientId} onChange={e => setClientId(e.target.value)} className="w-full" style={{ fontFamily: 'monospace' }} />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold uppercase tracking-wide mb-1.5" style={{ color: '#64748B' }}>Client Secret</label>
                    <input type="password" required={secretRequired} placeholder={isEditing && !secretRequired ? 'Leave blank to keep current secret' : 'OAuth Client Secret'} autoComplete="new-password" value={clientSecret} onChange={e => setClientSecret(e.target.value)} className="w-full" style={{ fontFamily: 'monospace' }} />
                  </div>
                </div>
              )}
              {authType === 'custom' && (
                <div className="space-y-2">
                  <div className="flex justify-between items-center">
                    <label className="text-xs font-semibold uppercase tracking-wide" style={{ color: '#64748B' }}>Custom Headers</label>
                    <button type="button" onClick={() => setCustomHeaders([...customHeaders, { key: '', value: '' }])}
                      className="text-xs font-semibold cursor-pointer border-0 bg-transparent" style={{ color: '#2563EB' }}>
                      + Add Header
                    </button>
                  </div>
                  {customHeaders.map((h, i) => (
                    <div key={i} className="flex gap-2">
                      <input type="text" placeholder="Header Name" value={h.key} onChange={e => { const u=[...customHeaders]; u[i].key=e.target.value; setCustomHeaders(u); }} className="flex-1" />
                      <input type="password" placeholder="Value" value={h.value} onChange={e => { const u=[...customHeaders]; u[i].value=e.target.value; setCustomHeaders(u); }} className="flex-1" />
                      {customHeaders.length > 1 && (
                        <button type="button" onClick={() => setCustomHeaders(customHeaders.filter((_,idx)=>idx!==i))}
                          className="cursor-pointer border-0 bg-transparent" style={{ color: '#EF4444' }}>
                          <Trash className="w-4 h-4" />
                        </button>
                      )}
                    </div>
                  ))}
                </div>
              )}

              <div className="flex justify-end gap-2.5 pt-2" style={{ borderTop: '1px solid #F1F5F9', marginTop: '8px', paddingTop: '16px' }}>
                <button type="button" onClick={() => { setShowForm(false); resetForm(); }}
                  className="zappress-btn-secondary px-4 py-2 text-sm">
                  Cancel
                </button>
                <button type="submit" className="zappress-btn-primary px-5 py-2 text-sm">
                  {isEditing ? 'Save Changes' : 'Save Credentials'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Test URL prompt for services without a built-in test endpoint */}
      {testUrlFor && (
        <div className="fixed inset-0 z-[100] !mt-0 flex items-center justify-center p-4" style={{ background: 'rgba(15,23,42,0.5)', backdropFilter: 'blur(4px)' }}>
          <form
            className="zappress-modal w-full max-w-md p-6 space-y-4"
            onSubmit={(e) => { e.preventDefault(); const c = testUrlFor; setTestUrlFor(null); runTest(c, testUrl.trim()); }}
          >
            <h3 className="font-bold text-base" style={{ color: '#0F172A' }}>Test {testUrlFor.name}</h3>
            <p className="text-sm" style={{ color: '#64748B' }}>
              Enter an API URL that returns data only when the credential is valid, such as a "who am I" or "list" endpoint. A GET request is sent with this credential applied.
            </p>
            <input type="url" required autoFocus placeholder="https://api.example.com/v1/me" value={testUrl} onChange={(e) => setTestUrl(e.target.value)} className="w-full" />
            <div className="flex justify-end gap-2.5">
              <button type="button" onClick={() => setTestUrlFor(null)} className="zappress-btn-secondary px-4 py-2 text-sm">Cancel</button>
              <button type="submit" className="zappress-btn-primary px-5 py-2 text-sm">Run Test</button>
            </div>
          </form>
        </div>
      )}

      {/* Cards Grid */}
      {connections.length === 0 ? (
        <div className="zappress-card p-14 text-center">
          <div className="w-14 h-14 rounded-xl mx-auto mb-4 flex items-center justify-center" style={{ background: '#F1F5F9' }}>
            <Shield className="w-7 h-7" style={{ color: '#94A3B8' }} />
          </div>
          <p className="font-semibold text-base" style={{ color: '#0F172A' }}>No API Credentials</p>
          <p className="text-sm mt-1.5 max-w-sm mx-auto" style={{ color: '#64748B' }}>
            Add credentials to use in outbound API call steps inside your workflows.
          </p>
          <button onClick={() => setShowForm(true)} className="zappress-btn-primary mt-5 px-5 py-2.5 text-sm inline-flex items-center gap-2">
            <Plus className="w-4 h-4" /> Add First Credential
          </button>
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          {connections.map((conn) => {
            const style = SERVICE_STYLES[conn.service] || SERVICE_STYLES.custom;
            return (
              <div
                key={conn.id}
                className="zappress-card p-5 space-y-4"
                style={{ borderLeft: `3px solid ${style.accent}` }}
              >
                <div className="flex justify-between items-start">
                  <div className="flex gap-3 items-center">
                    <IntegrationBadge integration={INTEGRATION_LOGOS[conn.service] || INTEGRATION_LOGOS.webhook} size="md" />
                    <div>
                      <h3 className="font-semibold text-sm leading-tight text-slate-900">
                        {conn.name}
                      </h3>
                      <p className="text-[11px] font-semibold uppercase tracking-wider mt-0.5" style={{ color: style.accent }}>
                        {style.label}
                      </p>
                    </div>
                  </div>
                  <div className="flex items-center gap-1">
                  <button
                    onClick={() => openEdit(conn)}
                    aria-label={`Edit credential ${conn.name}`}
                    title="Edit credential"
                    className="w-7 h-7 rounded-lg flex items-center justify-center cursor-pointer border-0 bg-transparent"
                    style={{ color: '#94A3B8' }}
                  >
                    <Edit className="w-3.5 h-3.5" />
                  </button>
                  <button
                    onClick={() => handleDelete(conn.id)}
                    aria-label={`Delete credential ${conn.name}`}
                    title="Delete credential"
                    className="w-7 h-7 rounded-lg flex items-center justify-center cursor-pointer border-0 bg-transparent transition-colors"
                    style={{ color: '#94A3B8' }}
                    onMouseEnter={e => { e.currentTarget.style.background = '#FEF2F2'; e.currentTarget.style.color = '#EF4444'; }}
                    onMouseLeave={e => { e.currentTarget.style.background = 'transparent'; e.currentTarget.style.color = '#94A3B8'; }}
                  >
                    <Trash className="w-3.5 h-3.5" />
                  </button>
                  </div>
                </div>

                {conn.auth_type === 'oauth2' && (conn.credentials?.account_label || conn.credentials?.author_urn || conn.credentials?.last_error) && (
                  <div className="text-xs space-y-1">
                    {conn.credentials?.account_label && (
                      <p style={{ color: '#475569' }}>Account: {conn.credentials.account_label}</p>
                    )}
                    {conn.credentials?.author_urn && (
                      <p style={{ color: '#64748B', fontFamily: 'monospace', fontSize: '11px' }}>{conn.credentials.author_urn}</p>
                    )}
                    {conn.credentials?.last_error && (
                      <p style={{ color: '#B91C1C' }}>{conn.credentials.last_error}</p>
                    )}
                  </div>
                )}

                <div
                  className="pt-3 space-y-2.5"
                  style={{ borderTop: '1px solid #F1F5F9' }}
                >
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-medium whitespace-nowrap" style={{ color: '#64748B' }}>
                      {AUTH_LABELS[conn.auth_type] || conn.auth_type}
                    </span>
                    <span
                      className="zappress-badge whitespace-nowrap"
                      style={conn.status === 'connected'
                        ? { background: '#ECFDF5', color: '#047857', border: '1px solid #A7F3D0' }
                        : conn.status === 'pending'
                          ? { background: '#FFFBEB', color: '#B45309', border: '1px solid #FDE68A' }
                          : { background: '#FEF2F2', color: '#B91C1C', border: '1px solid #FECACA' }}
                      title={conn.status === 'connected' ? 'Saved. Use Test connection to verify it.' : conn.status === 'pending' ? 'Authorization pending' : 'The last test failed'}
                    >
                      {conn.status === 'connected'
                        ? <ShieldCheck className="w-3 h-3 mr-1" />
                        : <ShieldAlert className="w-3 h-3 mr-1" />}{' '}
                      {conn.status === 'connected' ? 'Connected' : conn.status === 'pending' ? 'Pending' : 'Attention'}
                    </span>
                  </div>
                  <div className="flex items-center justify-end flex-wrap gap-3">
                    {conn.auth_type === 'oauth2' ? (
                      <>
                        <button
                          onClick={() => handleOAuthAuthorize(conn)}
                          disabled={testingId === conn.id}
                          className="text-xs font-semibold cursor-pointer border-0 bg-transparent p-0 whitespace-nowrap"
                          style={{ color: '#2563EB' }}
                        >
                          {conn.status === 'connected' ? 'Reconnect' : 'Connect'}
                        </button>
                        {conn.status === 'connected' && TESTABLE_SERVICES.includes(conn.service) && (
                          <button
                            onClick={() => handleTest(conn)}
                            disabled={testingId === conn.id}
                            className="text-xs font-semibold cursor-pointer border-0 bg-transparent p-0 whitespace-nowrap"
                            style={{ color: '#2563EB' }}
                            title="Check that this OAuth credential is accepted by the service"
                          >
                            {testingId === conn.id ? 'Testing…' : 'Test'}
                          </button>
                        )}
                        {conn.status === 'connected' && (
                          <button
                            onClick={() => handleOAuthDisconnect(conn)}
                            disabled={testingId === conn.id}
                            className="text-xs font-semibold cursor-pointer border-0 bg-transparent p-0 whitespace-nowrap"
                            style={{ color: '#64748B' }}
                          >
                            Disconnect
                          </button>
                        )}
                      </>
                    ) : (
                      <button
                        onClick={() => handleTest(conn)}
                        disabled={testingId === conn.id}
                        className="text-xs font-semibold cursor-pointer border-0 bg-transparent p-0 whitespace-nowrap"
                        style={{ color: '#2563EB' }}
                        title="Check that this credential is accepted by the service"
                      >
                        {testingId === conn.id ? 'Testing…' : 'Test connection'}
                      </button>
                    )}
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
}
