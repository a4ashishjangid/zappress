import React, { useState, useEffect } from 'react';
import { LayoutGrid, Search, ArrowRight, Download, Eye, CheckCircle, HelpCircle, RefreshCw, X, Sparkles, Lock } from 'lucide-react';
import { useUI } from '../context/UIContext';
import GoogleSheetSetup from './GoogleSheetSetup';
import ServiceSetupModal from './ServiceSetupModal';
import { IntegrationBadge, resolveTemplateFlow } from '../data/integrationLogos';

// Templates whose API step posts to a Google Apps Script web app need the guided Sheet setup.
const usesGoogleSheet = (t) => (t.steps || []).some((st) => st.type === 'api_call' && /script\.google\.com/i.test(st.config?.url || ''));
// AI-related templates are currently grayed out and read-only with a Coming Soon badge.
const isAiComingSoon = (t) =>
  Boolean(t) && (t.category_id === 'ai_content' || (t.steps || []).some((st) => st.type === 'openai_ai_action'));

/**
 * Templates Component
 * Displays a library of pre-built workflow templates that can be reviewed,
 * previewed, and deployed with a single click.
 *
 * @param {object} props
 * @param {function} props.apiRequest REST client request helper
 * @param {function} props.setActiveTab Sidebar tab router switcher
 */
export default function Templates({ apiRequest, setActiveTab }) {
  const { showSuccess, showError, confirm } = useUI();
  const [templates, setTemplates] = useState([]);
  const [loading, setLoading] = useState(true);
  const [searchQuery, setSearchQuery] = useState('');
  const [activeCategory, setActiveCategory] = useState('all');
  const [installingId, setInstallingId] = useState(null);
  const [successId, setSuccessId] = useState(null);
  const [previewTemplate, setPreviewTemplate] = useState(null);
  const [showSheetGuide, setShowSheetGuide] = useState(false);
  const [guideServiceId, setGuideServiceId] = useState('');
  const [connections, setConnections] = useState([]);

  const slugify = (s) => String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
  // A requirement is met by a credential whose service or name matches its slug.
  const findConnection = (slug) => connections.find(c => (c.service || '').toLowerCase() === slug || slugify(c.name) === slug);

  const categories = [
    { id: 'all', label: 'All Templates' },
    ...Array.from(
      templates.reduce((map, t) => {
        const id = t.category_id || t.category || 'other';
        const label = t.category || id;
        if (!map.has(id)) map.set(id, { id, label });
        return map;
      }, new Map()).values()
    ),
  ];

  useEffect(() => {
    let active = true;
    const fetchTemplates = async () => {
      try {
        const data = await apiRequest('/templates');
        if (active) {
          setTemplates(data || []);
        }
      } catch (err) {
        showError('Failed to load templates: ' + err.message);
      } finally {
        if (active) {
          setLoading(false);
        }
      }
    };
    fetchTemplates();
    apiRequest('/connections').then(d => { if (active && d) setConnections(d); }).catch(() => {});
    return () => { active = false; };
  }, []);

  const filteredTemplates = templates.filter(t => {
    const q = searchQuery.toLowerCase();
    const matchesSearch = t.name.toLowerCase().includes(q) || 
                          t.description.toLowerCase().includes(q) ||
                          (t.category || '').toLowerCase().includes(q);
    const matchesCategory = activeCategory === 'all' || (t.category_id || t.category) === activeCategory;
    return matchesSearch && matchesCategory;
  });

  const handleInstall = async (template) => {
    if (isAiComingSoon(template)) {
      return;
    }
    setInstallingId(template.id);
    try {
      const payload = {
        template_id: template.id,
        name: `${template.name} (Installed)`,
        description: template.description,
        trigger_type: template.trigger_type,
        trigger_config: template.trigger_config,
        steps: (template.steps || []).map(step => {
          // Pre-select matching OpenAI or LinkedIn credential when one exists.
          if (step.type === 'openai_ai_action' && !step.config.connection_id) {
            const match = findConnection('openai');
            if (match) return { ...step, config: { ...step.config, connection_id: String(match.id) } };
          }
          if (step.type === 'linkedin_create_post' && !step.config.connection_id) {
            const match = findConnection('linkedin');
            if (match) return { ...step, config: { ...step.config, connection_id: String(match.id) } };
          }
          return step;
        }),
      };

      let res = await apiRequest('/templates/import', {
        method: 'POST',
        body: JSON.stringify(payload),
      });

      if (res?.status === 'duplicate' && res.existing_workflow) {
        const proceed = await confirm({
          title: 'Template already imported',
          message: `An equivalent workflow ("${res.existing_workflow.name}", status: ${res.existing_workflow.status}) already exists. Import another paused copy anyway?`,
          confirmLabel: 'Import Another Copy',
          cancelLabel: 'Cancel',
        });
        if (!proceed) {
          return;
        }
        res = await apiRequest('/templates/import', {
          method: 'POST',
          body: JSON.stringify({ ...payload, force: true }),
        });
      }

      setSuccessId(template.id);
      showSuccess(`"${template.name}" installed as a paused workflow.`);
      const go = await confirm({
        title: 'Template installed (paused)',
        message: 'The workflow was added as paused so nothing runs yet. Before activating it, open it to check the steps and choose the API credentials it needs (add them under API Credentials first if you have not).'
          + (usesGoogleSheet(template) ? ' It saves to a Google Sheet: on its API step, click "Saving to Google Sheets? Set it up step by step" to connect your sheet.' : ''),
        confirmLabel: 'Open Workflows',
        cancelLabel: 'Stay Here',
      });
      setSuccessId(null);
      if (go) {
        setActiveTab('workflows');
      }
    } catch (err) {
      showError('Failed to install template: ' + err.message);
    } finally {
      setInstallingId(null);
    }
  };

  if (loading) {
    return (
      <div className="flex flex-col items-center justify-center py-20 space-y-4">
        <RefreshCw className="w-8 h-8 animate-spin text-blue-600" />
        <p className="text-sm text-slate-500">Loading templates library...</p>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-slate-900">Template Library</h1>
          <p className="text-sm mt-1 text-slate-500">Deploy pre-built automation workflows with one click.</p>
        </div>
        {/* Search */}
        <div className="relative w-full md:w-72">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400 pointer-events-none" />
          <input
            type="text"
            placeholder="Search templates..."
            aria-label="Search templates"
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            className="w-full pl-9 pr-8"
          />
          {searchQuery && (
            <button
              type="button"
              onClick={() => setSearchQuery('')}
              aria-label="Clear template search"
              className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 bg-transparent border-0 p-0 cursor-pointer"
            >
              <X className="w-3.5 h-3.5" />
            </button>
          )}
        </div>
      </div>

      {/* Category Filter */}
      <div className="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-200">
        <div className="flex flex-wrap gap-2">
          {categories.map((cat) => (
            <button
              key={cat.id}
              onClick={() => setActiveCategory(cat.id)}
              className={`px-3.5 py-1.5 rounded-full text-xs font-semibold transition-all cursor-pointer border ${
                activeCategory === cat.id
                  ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                  : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50 hover:text-slate-900'
              }`}
            >
              {cat.label}
            </button>
          ))}
        </div>
        <span className="text-xs font-medium text-slate-400 shrink-0">
          Showing {filteredTemplates.length} of {templates.length}
        </span>
      </div>

      {/* Grid / Empty State */}
      {filteredTemplates.length === 0 ? (
        <div className="zappress-card p-10 text-center space-y-3">
          <LayoutGrid className="w-8 h-8 text-slate-300 mx-auto" />
          <h3 className="text-sm font-semibold text-slate-800">No matching templates found</h3>
          <p className="text-xs text-slate-500 max-w-md mx-auto">
            Try clearing your search or switching back to All Templates to browse all {templates.length} prebuilt workflows.
          </p>
          <button
            type="button"
            onClick={() => { setSearchQuery(''); setActiveCategory('all'); }}
            className="zappress-btn-secondary inline-flex items-center gap-1.5 px-3.5 py-2 text-xs"
          >
            Reset filters
          </button>
        </div>
      ) : (
      <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
        {filteredTemplates.map((template) => {
          const isInstalling = installingId === template.id;
          const isSuccess = successId === template.id;
          const comingSoon = isAiComingSoon(template);
          const flow = resolveTemplateFlow(template);

          return (
            <div
              key={template.id}
              aria-disabled={comingSoon ? 'true' : undefined}
              className={`zappress-card group flex flex-col justify-between p-5 transition-all ${
                comingSoon
                  ? 'bg-slate-100/80 border-slate-200/90 select-none'
                  : 'hover:border-indigo-300/80'
              }`}
            >
              <div className="space-y-4">
                {/* Header */}
                <div className="space-y-2">
                  <div className="flex justify-between items-center gap-2">
                    <div className={`flex items-center gap-2 min-w-0 ${comingSoon ? 'grayscale opacity-60' : ''}`}>
                      <IntegrationBadge integration={flow.source} />
                      <ArrowRight className="w-4 h-4 text-slate-400 shrink-0" aria-hidden="true" />
                      <IntegrationBadge integration={flow.destination} />
                      {flow.extraCount > 0 && (
                        <span
                          title={`Also uses: ${flow.extraNames.join(', ')}`}
                          className="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 border border-slate-200 shrink-0"
                        >
                          +{flow.extraCount}
                        </span>
                      )}
                    </div>
                    <div className="flex items-center gap-1.5 shrink-0">
                      {comingSoon && (
                        <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold tracking-wide uppercase bg-gradient-to-r from-amber-500/15 via-orange-500/15 to-rose-500/15 text-amber-700 border border-amber-300/80 shadow-2xs">
                          <Sparkles className="w-3 h-3 text-amber-500" />
                          Coming Soon
                        </span>
                      )}
                      <span className={`zappress-badge border shrink-0 ${comingSoon ? 'bg-slate-200/70 text-slate-500 border-slate-300/80' : 'bg-slate-100 text-slate-600 border-slate-200'}`}>
                        {template.category}
                      </span>
                    </div>
                  </div>
                  <p className={`text-[11px] font-medium flex items-center gap-1 ${comingSoon ? 'text-slate-400' : 'text-slate-400'}`}>
                    <span className={comingSoon ? 'text-slate-500' : 'text-slate-600'}>{flow.source?.name || 'Trigger'}</span>
                    <span aria-hidden="true">→</span>
                    <span className={comingSoon ? 'text-slate-500' : 'text-slate-600'}>{flow.destination?.name || 'Action'}</span>
                  </p>
                </div>

                <div className={comingSoon ? 'opacity-70' : ''}>
                  <h3 className={`font-semibold text-base leading-snug ${comingSoon ? 'text-slate-600' : 'text-slate-900'}`}>
                    {template.name}
                  </h3>
                  <p className="text-xs mt-1.5 leading-relaxed text-slate-500">
                    {template.description}
                  </p>
                </div>

                {/* Setup checklist */}
                {template.requires && template.requires.length > 0 && (
                  <div className={`space-y-1 ${comingSoon ? 'grayscale opacity-65' : ''}`}>
                    <p className="text-[10px] font-bold uppercase tracking-wider text-slate-400">Needs</p>
                    {template.requires.map((req) => {
                      const ok = !!findConnection(req.slug);
                      return (
                        <p key={req.slug} className={`text-xs flex items-start gap-1.5 ${comingSoon ? 'text-slate-500' : ok ? 'text-emerald-700' : 'text-amber-700'}`}>
                          <span className="font-bold">{ok ? '✓' : '○'}</span>
                          <span>
                            {req.label}{ok ? ' — ready' : ' — add it under API Credentials'}.{' '}
                            {!comingSoon && (
                              <button
                                type="button"
                                onClick={() => setGuideServiceId(req.slug)}
                                className="font-semibold underline bg-transparent border-0 cursor-pointer p-0 text-blue-600"
                              >
                                Set it up step by step
                              </button>
                            )}
                          </span>
                        </p>
                      );
                    })}
                  </div>
                )}

                {usesGoogleSheet(template) && (
                  <div className={`space-y-1 ${comingSoon ? 'grayscale opacity-65' : ''}`}>
                    <p className="text-[10px] font-bold uppercase tracking-wider text-slate-400">Needs</p>
                    <p className={`text-xs flex items-start gap-1.5 ${comingSoon ? 'text-slate-500' : 'text-amber-700'}`}>
                      <span className="font-bold">○</span>
                      <span>
                        A Google Sheet connection.{' '}
                        {!comingSoon && (
                          <button type="button" onClick={() => setShowSheetGuide(true)} className="font-semibold underline bg-transparent border-0 cursor-pointer p-0" style={{ color: '#047857' }}>
                            Set it up step by step
                          </button>
                        )}
                      </span>
                    </p>
                  </div>
                )}

                {(!template.requires || template.requires.length === 0) && !usesGoogleSheet(template) && (
                  <div className={`space-y-1 ${comingSoon ? 'grayscale opacity-65' : ''}`}>
                    <p className="text-[10px] font-bold uppercase tracking-wider text-slate-400">Setup</p>
                    <p className="text-xs flex items-start gap-1.5 text-slate-600">
                      <span className={`font-bold ${comingSoon ? 'text-slate-400' : 'text-blue-600'}`}>○</span>
                      <span>
                        Built-in WordPress / WooCommerce trigger.{' '}
                        {!comingSoon && (
                          <button
                            type="button"
                            onClick={() => setGuideServiceId('wordpress_builtin')}
                            className="font-semibold underline bg-transparent border-0 cursor-pointer p-0 text-blue-600"
                          >
                            Set it up step by step
                          </button>
                        )}
                      </span>
                    </p>
                  </div>
                )}

                {/* Trigger Preview */}
                <div className={`flex items-center gap-2 p-2.5 rounded-lg border ${comingSoon ? 'bg-slate-200/50 border-slate-200 opacity-75' : 'bg-slate-50 border-slate-200'}`}>
                  <span className="text-[10px] font-bold uppercase tracking-wider text-slate-400">Trigger:</span>
                  <span className={`text-xs font-semibold capitalize ${comingSoon ? 'text-slate-500' : 'text-slate-700'}`}>
                    {template.trigger_type.replace(/_/g, ' ')}
                  </span>
                </div>
              </div>

              {/* Actions */}
              <div className={`flex gap-2.5 mt-5 pt-4 border-t ${comingSoon ? 'border-slate-200/80' : 'border-slate-100'}`}>
                <button
                  onClick={() => setPreviewTemplate(template)}
                  className="zappress-btn-secondary flex items-center gap-1.5 px-3 py-2"
                >
                  <Eye className="w-3.5 h-3.5" /> Preview
                </button>
                {comingSoon ? (
                  <button
                    type="button"
                    disabled
                    aria-disabled="true"
                    className="flex-1 flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg text-xs font-semibold bg-slate-200 text-slate-500 border border-slate-300 cursor-not-allowed"
                  >
                    <Lock className="w-3.5 h-3.5" /> Coming Soon
                  </button>
                ) : (
                  <button
                    disabled={isInstalling || isSuccess}
                    onClick={() => handleInstall(template)}
                    className={`zappress-btn-primary flex-1 flex items-center justify-center gap-1.5 px-4 py-2 ${
                      isSuccess ? 'bg-emerald-500 border-emerald-500' : ''
                    }`}
                  >
                    {isSuccess ? (
                      <><CheckCircle className="w-3.5 h-3.5" /> Installed!</>
                    ) : isInstalling ? (
                      <><RefreshCw className="w-3.5 h-3.5 animate-spin" /> Installing...</>
                    ) : (
                      <><Download className="w-3.5 h-3.5" /> Import Template</>
                    )}
                  </button>
                )}
              </div>
            </div>
          );
        })}
      </div>
      )}

      {showSheetGuide && <GoogleSheetSetup apiRequest={apiRequest} onClose={() => setShowSheetGuide(false)} />}

      {/* Preview Modal */}
      {previewTemplate && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
          <div className="zappress-modal w-full max-w-lg overflow-hidden">
            <div className="flex justify-between items-center px-6 py-5 border-b border-slate-200">
              <h3 className="font-bold text-base flex items-center gap-2 text-slate-900">
                <LayoutGrid className="w-4 h-4 text-blue-600" /> Template Preview
              </h3>
              <button
                onClick={() => setPreviewTemplate(null)}
                aria-label="Close template preview"
                className="w-8 h-8 rounded-lg flex items-center justify-center cursor-pointer border-0 bg-transparent text-lg font-bold text-slate-400 hover:text-slate-600"
              >
                &times;
              </button>
            </div>

            <div className="px-6 py-5 space-y-4 max-h-96 overflow-y-auto">
              <div>
                <div className="flex items-center gap-2 flex-wrap">
                  <h4 className="font-semibold text-sm text-slate-900">{previewTemplate.name}</h4>
                  {isAiComingSoon(previewTemplate) && (
                    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold tracking-wide uppercase bg-gradient-to-r from-amber-500/15 via-orange-500/15 to-rose-500/15 text-amber-700 border border-amber-300/80">
                      <Sparkles className="w-3 h-3 text-amber-500" />
                      Coming Soon
                    </span>
                  )}
                </div>
                <p className="text-xs mt-1 leading-relaxed text-slate-500">{previewTemplate.description}</p>
              </div>

              <div className="space-y-3">
                <h5 className="text-[11px] font-bold uppercase tracking-widest text-slate-400">Workflow Nodes</h5>

                {/* Trigger Node */}
                <div className="relative pl-6 pb-2 border-l-2 border-blue-200">
                  <div className="absolute -left-[7px] top-1 w-3 h-3 rounded-full bg-blue-600" />
                  <div className="rounded-lg p-3 bg-blue-50 border border-blue-200">
                    <p className="text-[11px] font-bold uppercase tracking-wider text-blue-600">Trigger</p>
                    <p className="text-sm font-semibold capitalize mt-0.5 text-blue-800">{previewTemplate.trigger_type.replace(/_/g, ' ')}</p>
                  </div>
                </div>

                {/* Steps */}
                {previewTemplate.steps.map((step, idx) => (
                  <div
                    key={step.id}
                    className={`relative pl-6 pb-2 ${
                      idx === previewTemplate.steps.length - 1 ? 'border-l-0' : 'border-l-2 border-slate-200'
                    }`}
                  >
                    <div className="absolute -left-[7px] top-1 w-3 h-3 rounded-full bg-slate-300" />
                    <div className="rounded-lg p-3 bg-slate-50 border border-slate-200">
                      <div className="flex justify-between items-center">
                        <span className="text-[11px] font-bold uppercase tracking-wider text-slate-500">Step {idx + 1}: {step.type.replace(/_/g, ' ')}</span>
                        <span className="text-[10px] font-mono text-slate-400">#{step.id}</span>
                      </div>
                      <div className="mt-2 space-y-1">
                        {step.type === 'api_call' && (
                          <>
                            <div className="text-xs"><span className="font-semibold text-slate-500">Method:</span> <code className="bg-blue-50 text-blue-600 px-1.5 py-0.5 rounded text-[10px]">{step.config.method}</code></div>
                            <div className="text-xs truncate"><span className="font-semibold text-slate-500">URL:</span> <code className="text-[10px] text-slate-700">{step.config.url}</code></div>
                          </>
                        )}
                        {step.type === 'openai_ai_action' && (
                          <>
                            <div className="text-xs"><span className="font-semibold text-slate-500">Task:</span> <span className="capitalize font-semibold text-slate-900">{step.config.ai_task}</span></div>
                          </>
                        )}
                        {step.type === 'linkedin_create_post' && (
                          <div className="text-xs"><span className="font-semibold text-slate-500">Visibility:</span> <span className="font-semibold text-slate-900">{step.config.visibility || 'PUBLIC'}</span></div>
                        )}
                        {step.type === 'response_mapping' && (
                          <div className="text-xs"><span className="font-semibold text-slate-500">Destination:</span> <code className="text-[10px] text-slate-700">{step.config.destination_type} ({step.config.destination_key})</code></div>
                        )}
                      </div>
                    </div>
                  </div>
                ))}
              </div>
            </div>

            <div className="flex justify-end gap-2.5 px-6 py-4 border-t border-slate-200">
              <button onClick={() => setPreviewTemplate(null)} className="zappress-btn-secondary px-4 py-2">Close</button>
              {isAiComingSoon(previewTemplate) ? (
                <button
                  type="button"
                  disabled
                  aria-disabled="true"
                  className="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-xs font-semibold bg-slate-200 text-slate-500 border border-slate-300 cursor-not-allowed"
                >
                  <Lock className="w-3.5 h-3.5" /> Coming Soon
                </button>
              ) : (
                <button
                  onClick={() => { setPreviewTemplate(null); handleInstall(previewTemplate); }}
                  className="zappress-btn-primary px-4 py-2"
                >
                  Import Template
                </button>
              )}
            </div>
          </div>
        </div>
      )}

      {guideServiceId && (
        <ServiceSetupModal
          serviceId={guideServiceId}
          onClose={() => setGuideServiceId('')}
          onGoToCredentials={setActiveTab ? () => setActiveTab('connections') : null}
        />
      )}
    </div>
  );
}
