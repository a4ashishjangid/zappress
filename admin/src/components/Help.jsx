import React, { useState } from 'react';
import {
  Database,
  ShieldCheck,
  Zap,
  GitBranch,
  Mail,
  Search,
  CheckCircle2,
  AlertCircle,
  Lock,
  Copy,
  Check,
  Layers,
  BookOpen,
  ExternalLink,
} from 'lucide-react';
import { getServiceGuides } from '../data/serviceGuides';
import { IntegrationBadge, INTEGRATION_LOGOS } from '../data/integrationLogos';

const resolveGuideLogo = (guideId) => {
  const key = guideId === 'wordpress_builtin' ? 'wordpress' : guideId;
  return INTEGRATION_LOGOS[key] || INTEGRATION_LOGOS.http;
};

/**
 * Help Component
 * Clean master-detail documentation for creating apps, obtaining credentials/permissions, and activating templates.
 */
export default function Help() {
  const [search, setSearch] = useState('');
  const [selectedId, setSelectedId] = useState('openai');
  const [copiedKey, setCopiedKey] = useState('');
  const serviceGuides = getServiceGuides();

  const q = search.trim().toLowerCase();
  const filteredGuides = serviceGuides.filter((g) => {
    if (!q) return true;
    return (
      g.name.toLowerCase().includes(q) ||
      g.authType.toLowerCase().includes(q) ||
      g.overview.toLowerCase().includes(q) ||
      g.permissions.some((p) => p.toLowerCase().includes(q)) ||
      g.templates.some((t) => t.toLowerCase().includes(q))
    );
  });

  const activeGuide =
    filteredGuides.find((g) => g.id === selectedId) ||
    filteredGuides[0] ||
    serviceGuides[0];

  const handleCopy = (val, key) => {
    navigator.clipboard.writeText(val);
    setCopiedKey(key);
    setTimeout(() => setCopiedKey(''), 1800);
  };

  return (
    <div className="space-y-6">
      {/* Header matching Templates / Connections */}
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-slate-900">Help & Documentation</h1>
          <p className="text-sm mt-1 text-slate-500">
            Step-by-step setup guides for creating apps, configuring credentials, and activating templates.
          </p>
        </div>
        <div className="relative w-full md:w-72">
          <Search className="absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search service, scope, or template..."
            className="w-full pl-9 pr-4"
          />
        </div>
      </div>

      {/* Compact 4-Step Activation Bar */}
      <div className="zappress-card p-5">
        <div className="flex items-center gap-2.5 mb-3.5">
          <CheckCircle2 className="w-4 h-4 text-emerald-600" />
          <h2 className="text-sm font-semibold text-slate-900">How to Make Any Template Work</h2>
          <span className="text-xs text-slate-400">· Imported templates start Paused for safety</span>
        </div>
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
          {[
            { num: '1', title: 'Create App & Key', desc: 'Follow Part A below to create the app/bot with required scopes.' },
            { num: '2', title: 'Save Credentials', desc: 'Add the token or OAuth app under API Credentials.' },
            { num: '3', title: 'Bind & Configure', desc: 'Import the template, pick your credential, and fill IDs/URLs.' },
            { num: '4', title: 'Test & Activate', desc: 'Run a test, verify Execution Logs, then switch to Active.' },
          ].map((item) => (
            <div key={item.num} className="rounded-lg p-3 bg-slate-50 border border-slate-200 flex items-start gap-2.5">
              <span className="w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold bg-blue-600 text-white shrink-0 mt-0.5">
                {item.num}
              </span>
              <div>
                <p className="text-xs font-bold text-slate-900">{item.title}</p>
                <p className="text-[11px] text-slate-500 mt-0.5 leading-relaxed">{item.desc}</p>
              </div>
            </div>
          ))}
        </div>
      </div>

      {/* Master-Detail Service Documentation */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        {/* Left Service Directory */}
        <div className="lg:col-span-4 zappress-card p-3 space-y-1">
          <div className="px-2.5 py-2 flex items-center gap-2 border-b border-slate-100 mb-1">
            <BookOpen className="w-3.5 h-3.5 text-slate-400" />
            <span className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
              Services ({filteredGuides.length})
            </span>
          </div>
          {filteredGuides.map((guide) => {
            const selected = activeGuide && activeGuide.id === guide.id;
            return (
              <button
                key={guide.id}
                type="button"
                onClick={() => setSelectedId(guide.id)}
                className={`w-full text-left px-3 py-2.5 rounded-lg transition-all cursor-pointer border flex items-center justify-between gap-2 ${
                  selected
                    ? 'bg-blue-50 border-blue-200'
                    : 'bg-transparent border-transparent hover:bg-slate-50'
                }`}
              >
                <div className="min-w-0 flex items-center gap-2.5">
                  <IntegrationBadge integration={resolveGuideLogo(guide.id)} size="sm" />
                  <div className="min-w-0">
                    <span className={`block text-xs font-semibold truncate ${selected ? 'text-blue-700' : 'text-slate-800'}`}>
                      {guide.name}
                    </span>
                    <p className="text-[11px] text-slate-400 truncate mt-0.5">
                      {guide.authType}
                    </p>
                  </div>
                </div>
                <span className="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 shrink-0">
                  {guide.templates.length}
                </span>
              </button>
            );
          })}
          {filteredGuides.length === 0 && (
            <p className="text-xs text-slate-500 py-6 text-center">No matching service found.</p>
          )}
        </div>

        {/* Right Detailed Guide Panel */}
        {activeGuide && (
          <div className="lg:col-span-8 zappress-card p-6 space-y-5">
            {/* Guide Header */}
            <div className="flex flex-wrap items-start justify-between gap-3 pb-4 border-b border-slate-100">
              <div className="flex items-start gap-3.5 min-w-0">
                <IntegrationBadge integration={resolveGuideLogo(activeGuide.id)} size="md" />
                <div className="space-y-1.5 min-w-0">
                  <div className="flex items-center gap-2.5 flex-wrap">
                    <span
                      className="text-xs font-bold px-2.5 py-0.5 rounded-full"
                      style={{ background: activeGuide.badgeBg, color: activeGuide.badgeColor }}
                    >
                      {activeGuide.name}
                    </span>
                    <span className="text-xs font-medium text-slate-500">{activeGuide.authType}</span>
                  </div>
                  <p className="text-xs text-slate-600 leading-relaxed">{activeGuide.overview}</p>
                </div>
              </div>
            </div>

            {/* Clickable External Portal Links */}
            {activeGuide.links && activeGuide.links.length > 0 && (
              <div className="flex flex-wrap gap-2">
                {activeGuide.links.map((lnk) => (
                  <a
                    key={lnk.url}
                    href={lnk.url}
                    target="_blank"
                    rel="noreferrer"
                    className="inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100 transition-colors"
                  >
                    {lnk.label} <ExternalLink className="w-3 h-3" />
                  </a>
                ))}
              </div>
            )}

            {/* Optional Copyable URL (e.g. LinkedIn OAuth Redirect URI) */}
            {activeGuide.copyValue && (
              <div className="rounded-lg p-3 bg-blue-50 border border-blue-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div className="min-w-0">
                  <p className="text-[10px] font-bold uppercase tracking-wider text-blue-700">{activeGuide.copyLabel}</p>
                  <code className="text-xs font-mono text-blue-900 break-all">{activeGuide.copyValue}</code>
                </div>
                <button
                  type="button"
                  onClick={() => handleCopy(activeGuide.copyValue, activeGuide.id)}
                  className="zappress-btn-secondary px-2.5 py-1.5 text-xs flex items-center gap-1.5 shrink-0"
                >
                  {copiedKey === activeGuide.id ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5" />}
                  {copiedKey === activeGuide.id ? 'Copied' : 'Copy URI'}
                </button>
              </div>
            )}

            {/* Prerequisites & Required Permissions */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-3.5">
              <div className="rounded-lg p-3.5 bg-slate-50 border border-slate-200">
                <p className="text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">Prerequisites</p>
                <ul className="list-disc list-inside space-y-1 text-xs text-slate-600 leading-relaxed">
                  {activeGuide.prerequisites.map((p, idx) => (
                    <li key={idx}>{p}</li>
                  ))}
                </ul>
              </div>
              <div className="rounded-lg p-3.5 bg-indigo-50 border border-indigo-200">
                <p className="text-[10px] font-bold uppercase tracking-wider text-indigo-700 mb-1.5 flex items-center gap-1">
                  <Lock className="w-3 h-3" /> Required Permissions / Scopes
                </p>
                <ul className="list-disc list-inside space-y-1 text-xs text-indigo-900 font-medium leading-relaxed">
                  {activeGuide.permissions.map((perm, idx) => (
                    <li key={idx}>{perm}</li>
                  ))}
                </ul>
              </div>
            </div>

            {/* Clean Vertical 3-Part Steps */}
            <div className="space-y-4">
              <div className="rounded-lg p-4 border border-slate-200 space-y-2">
                <p className="text-xs font-bold text-slate-900 flex items-center gap-2">
                  <span className="w-5 h-5 rounded-md bg-slate-100 text-slate-700 flex items-center justify-center text-[11px]">A</span>
                  Create App & Get External Credentials
                </p>
                <ol className="space-y-1.5 list-decimal list-inside text-xs text-slate-600 leading-relaxed pl-1">
                  {activeGuide.getCredentialSteps.map((s, idx) => (
                    <li key={idx} className="break-words">{s}</li>
                  ))}
                </ol>
              </div>

              <div className="rounded-lg p-4 border border-slate-200 space-y-2">
                <p className="text-xs font-bold text-slate-900 flex items-center gap-2">
                  <span className="w-5 h-5 rounded-md bg-blue-50 text-blue-700 flex items-center justify-center text-[11px]">B</span>
                  Save in ZapPress → API Credentials
                </p>
                <ol className="space-y-1.5 list-decimal list-inside text-xs text-slate-600 leading-relaxed pl-1">
                  {activeGuide.zappressCredentialSteps.map((s, idx) => (
                    <li key={idx}>{s}</li>
                  ))}
                </ol>
              </div>

              <div className="rounded-lg p-4 border border-slate-200 space-y-2">
                <p className="text-xs font-bold text-slate-900 flex items-center gap-2">
                  <span className="w-5 h-5 rounded-md bg-emerald-50 text-emerald-700 flex items-center justify-center text-[11px]">C</span>
                  Configure & Activate Template
                </p>
                <ol className="space-y-1.5 list-decimal list-inside text-xs text-slate-600 leading-relaxed pl-1">
                  {activeGuide.templateConfigSteps.map((s, idx) => (
                    <li key={idx}>{s}</li>
                  ))}
                </ol>
              </div>
            </div>

            {/* Troubleshooting */}
            <div className="rounded-lg p-3.5 bg-amber-50 border border-amber-200 flex items-start gap-2.5 text-xs text-amber-900">
              <AlertCircle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
              <div>
                <span className="font-semibold">Troubleshooting: </span>
                <span>{activeGuide.troubleshooting}</span>
              </div>
            </div>

            {/* Compatible Templates */}
            <div className="pt-2 border-t border-slate-100">
              <p className="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2 flex items-center gap-1.5">
                <Layers className="w-3 h-3" /> Templates Using {activeGuide.name}
              </p>
              <div className="flex flex-wrap gap-1.5">
                {activeGuide.templates.map((tpl) => (
                  <span key={tpl} className="text-[11px] px-2.5 py-1 rounded-md bg-slate-100 text-slate-700 border border-slate-200 font-medium">
                    {tpl}
                  </span>
                ))}
              </div>
            </div>
          </div>
        )}
      </div>

      {/* Reference Cards */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
        {/* Variables Reference */}
        <div className="zappress-card p-6 space-y-4">
          <div className="flex items-center gap-3">
            <div className="w-9 h-9 rounded-lg flex items-center justify-center bg-blue-50">
              <Database className="w-4 h-4 text-blue-600" />
            </div>
            <div>
              <h3 className="font-semibold text-sm text-slate-900">Dynamic Variables</h3>
              <p className="text-xs mt-0.5 text-slate-500">Pass trigger data into step fields</p>
            </div>
          </div>
          <div className="space-y-3">
            {[
              {
                label: 'WooCommerce Triggers',
                vars: ['{{trigger.order_id}}', '{{trigger.total}}', '{{trigger.billing_email}}', '{{trigger.billing_phone}}', '{{trigger.refund_amount}}', '{{trigger.product_id}}', '{{trigger.stock_quantity}}', '{{trigger.rating}}'],
                colorClasses: 'bg-amber-100 text-amber-700 border-amber-200',
              },
              {
                label: 'WordPress & ZapPress Triggers',
                vars: ['{{trigger.post_title}}', '{{trigger.post_type}}', '{{trigger.user_email}}', '{{trigger.workflow_name}}', '{{trigger.error_message}}', '{{site.name}}'],
                colorClasses: 'bg-blue-50 text-blue-700 border-blue-200',
              },
              {
                label: 'Webhook & Step Outputs',
                vars: ['{{trigger.body.email}}', '{{trigger.query.user_id}}', '{{steps.step_id.text}}', '{{steps.step_id.post_id}}'],
                colorClasses: 'bg-cyan-50 text-cyan-700 border-cyan-200',
              },
            ].map((group) => (
              <div key={group.label} className="rounded-lg p-3.5 bg-slate-50 border border-slate-200">
                <p className="text-[11px] font-bold uppercase tracking-wider mb-2 text-slate-500">{group.label}</p>
                <div className="flex flex-wrap gap-1.5">
                  {group.vars.map((v) => (
                    <code key={v} className={`text-[11px] px-2 py-0.5 rounded-md font-mono border ${group.colorClasses}`}>
                      {v}
                    </code>
                  ))}
                </div>
              </div>
            ))}
          </div>
        </div>

        {/* Workflow Concepts */}
        <div className="zappress-card p-6 space-y-4">
          <div className="flex items-center gap-3">
            <div className="w-9 h-9 rounded-lg flex items-center justify-center bg-indigo-50">
              <GitBranch className="w-4 h-4 text-indigo-600" />
            </div>
            <div>
              <h3 className="font-semibold text-sm text-slate-900">Workflow Structure</h3>
              <p className="text-xs mt-0.5 text-slate-500">Trigger → Conditions → Actions</p>
            </div>
          </div>
          <div className="space-y-3">
            {[
              { num: '1', label: 'Trigger', desc: 'Events inside WordPress or WooCommerce that launch automation (order, review, low stock, post published, webhook, schedule).', colorClass: 'text-blue-600 bg-blue-50' },
              { num: '2', label: 'Conditions', desc: 'Logical tests to decide whether to continue (e.g. order total > $200).', colorClass: 'text-amber-600 bg-amber-50' },
              { num: '3', label: 'Actions', desc: 'Operations on native integrations (OpenAI, LinkedIn, Telegram, WhatsApp, Slack, Discord, Airtable) or WordPress functions.', colorClass: 'text-emerald-600 bg-emerald-50' },
            ].map((step) => (
              <div key={step.num} className="flex gap-3">
                <div className={`w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold shrink-0 mt-0.5 ${step.colorClass}`}>
                  {step.num}
                </div>
                <div>
                  <p className="text-sm font-semibold text-slate-900">{step.label}</p>
                  <p className="text-xs mt-0.5 leading-relaxed text-slate-500">{step.desc}</p>
                </div>
              </div>
            ))}
          </div>
        </div>

        {/* Authentication Guide */}
        <div className="zappress-card p-6 space-y-4">
          <div className="flex items-center gap-3">
            <div className="w-9 h-9 rounded-lg flex items-center justify-center bg-emerald-50">
              <ShieldCheck className="w-4 h-4 text-emerald-600" />
            </div>
            <div>
              <h3 className="font-semibold text-sm text-slate-900">Authentication Types</h3>
              <p className="text-xs mt-0.5 text-slate-500">All credentials are encrypted with AES-256-GCM at rest</p>
            </div>
          </div>
          <div className="space-y-2.5">
            {[
              { type: 'Bearer Token', desc: 'Adds Authorization: Bearer header automatically (OpenAI, HubSpot, WhatsApp, Slack, Airtable, or bot/webhook tokens).' },
              { type: 'OAuth 2.0', desc: 'Authorization Code flow with CSRF state & encrypted token storage (LinkedIn).' },
              { type: 'API Key', desc: 'Appends api_key parameter to the request.' },
              { type: 'Basic Auth', desc: 'Encodes username:password as Base64 header.' },
              { type: 'Custom', desc: 'Injects any custom key-value HTTP headers.' },
            ].map((auth) => (
              <div key={auth.type} className="flex items-start gap-3 px-3 py-2.5 rounded-lg bg-slate-50 border border-slate-200">
                <code className="text-[11px] font-mono font-bold shrink-0 mt-0.5 px-2 py-0.5 rounded bg-blue-50 text-blue-600">
                  {auth.type}
                </code>
                <p className="text-xs text-slate-500">{auth.desc}</p>
              </div>
            ))}
          </div>
        </div>

        {/* Quick Tips */}
        <div className="zappress-card p-6 space-y-4">
          <div className="flex items-center gap-3">
            <div className="w-9 h-9 rounded-lg flex items-center justify-center bg-fuchsia-50">
              <Zap className="w-4 h-4 text-fuchsia-500" />
            </div>
            <div>
              <h3 className="font-semibold text-sm text-slate-900">Integration Tips</h3>
              <p className="text-xs mt-0.5 text-slate-500">Best practices for reliable workflows</p>
            </div>
          </div>
          <ul className="space-y-2.5">
            {[
              'Use <strong>{{trigger.*}}</strong> variables only in matching trigger categories.',
              'Test API connections under <strong>API Credentials</strong> before activating workflows.',
              'Use <strong>Conditions</strong> to filter unwanted triggers (e.g. order status checks).',
              'Webhook URLs are unique per workflow — regenerate if compromised.',
              'Response Mapping stores API return values as user, post, or WooCommerce order meta.',
            ].map((tip, i) => (
              <li key={i} className="flex gap-2.5 text-xs leading-relaxed text-slate-500">
                <span className="shrink-0 mt-0.5 w-4 h-4 rounded-full flex items-center justify-center text-[9px] font-bold bg-blue-50 text-blue-600">
                  {i + 1}
                </span>
                <span dangerouslySetInnerHTML={{ __html: tip }} />
              </li>
            ))}
          </ul>
        </div>
      </div>

      {/* Support / Contact Banner */}
      <div className="zappress-card p-6 bg-slate-900 border-slate-800 text-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div className="space-y-1">
          <h3 className="font-semibold text-sm text-white flex items-center gap-2">
            <Mail className="w-4 h-4 text-indigo-400" />
            Need Custom Integrations?
          </h3>
          <p className="text-xs text-slate-400 leading-relaxed max-w-xl">
            Whether you require custom trigger events, private action nodes, or proprietary CRM integrations, we can help build them for you.
          </p>
        </div>
        <div className="shrink-0">
          <a
            href="mailto:a4ashishjangid@gmail.com"
            className="inline-flex items-center justify-center px-4 py-2 text-xs font-semibold text-slate-900 bg-white hover:bg-slate-100 transition-colors rounded-lg border border-transparent shadow-sm"
          >
            Contact Developer
          </a>
        </div>
      </div>
    </div>
  );
}
