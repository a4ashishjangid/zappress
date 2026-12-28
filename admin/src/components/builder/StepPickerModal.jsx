import React, { useState, useEffect, useRef } from 'react';
import { Search, X, ArrowRight, Sparkles, GitBranch } from 'lucide-react';
import { IntegrationBadge, resolveStepIntegration } from '../../data/integrationLogos';
import { CORE_ACTIONS, INTEGRATION_ACTION_META, PICKER_CATEGORIES } from './builderMeta';

const AUTH_LABELS = {
  oauth2: 'OAuth 2.0',
  bearer: 'API Key / Token',
  basic: 'Basic Auth',
  none: 'No Auth Needed',
};

/**
 * StepPickerModal
 * Searchable, categorized step & integration picker powered by core actions and /integrations registry.
 */
export default function StepPickerModal({ isOpen, onClose, onSelect, integrationsRegistry = [] }) {
  const [query, setQuery] = useState('');
  const [category, setCategory] = useState('all');
  const inputRef = useRef(null);

  useEffect(() => {
    if (!isOpen) return;
    setQuery('');
    setCategory('all');
    const timer = setTimeout(() => inputRef.current?.focus(), 40);
    const onKeyDown = (e) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', onKeyDown);
    return () => {
      clearTimeout(timer);
      window.removeEventListener('keydown', onKeyDown);
    };
  }, [isOpen, onClose]);

  if (!isOpen) return null;

  // Build registered integration actions from the backend /integrations registry.
  const integrationItems = [];
  if (Array.isArray(integrationsRegistry) && integrationsRegistry.length > 0) {
    integrationsRegistry.forEach((provider) => {
      const actionsMap = provider.actions || {};
      Object.entries(actionsMap).forEach(([actionType, actionMeta]) => {
        const uiMeta = INTEGRATION_ACTION_META[actionType] || {};
        integrationItems.push({
          type: actionType,
          label: actionMeta.label || actionType.replace(/_/g, ' '),
          providerName: provider.name || provider.id,
          description: uiMeta.description || `${provider.name || 'Integration'} native action.`,
          category: uiMeta.category || 'commerce',
          kind: 'Integration',
          authLabel: AUTH_LABELS[provider.auth_type] || 'Credential',
        });
      });
    });
  } else {
    // Fallback if /integrations has not finished loading yet.
    Object.entries(INTEGRATION_ACTION_META).forEach(([actionType, uiMeta]) => {
      integrationItems.push({
        type: actionType,
        label: actionType.replace(/_/g, ' '),
        providerName: actionType.split('_')[0],
        description: uiMeta.description,
        category: uiMeta.category,
        kind: 'Integration',
        authLabel: 'Integration',
      });
    });
  }

  const allItems = [...CORE_ACTIONS, ...integrationItems];
  const q = query.trim().toLowerCase();

  const filtered = allItems.filter((item) => {
    if (category !== 'all' && item.category !== category) return false;
    if (!q) return true;
    return (
      item.label.toLowerCase().includes(q) ||
      item.description.toLowerCase().includes(q) ||
      item.type.toLowerCase().includes(q) ||
      (item.providerName || '').toLowerCase().includes(q)
    );
  });

  const coreFiltered = filtered.filter((i) => i.category === 'core');
  const integrationFiltered = filtered.filter((i) => i.category !== 'core');

  const renderItemCard = (item) => {
    const isCondition = item.type === 'condition';
    return (
      <button
        key={item.type}
        type="button"
        onClick={() => {
          onSelect(item.type);
          onClose();
        }}
        className="group text-left p-3.5 rounded-xl border border-slate-200 bg-white hover:border-indigo-400 hover:bg-indigo-50/30 transition-all cursor-pointer flex items-start gap-3"
      >
        <div className="shrink-0 mt-0.5">
          {isCondition ? (
            <div className="w-9 h-9 rounded-lg flex items-center justify-center bg-amber-50 border border-amber-200 text-amber-600">
              <GitBranch className="w-4 h-4" />
            </div>
          ) : (
            <IntegrationBadge integration={resolveStepIntegration({ type: item.type })} size="md" />
          )}
        </div>
        <div className="min-w-0 flex-1">
          <div className="flex items-center justify-between gap-2">
            <p className="text-sm font-semibold text-slate-900 group-hover:text-indigo-700 truncate capitalize">
              {item.label}
            </p>
            <ArrowRight className="w-3.5 h-3.5 text-slate-300 group-hover:text-indigo-500 shrink-0 transition-transform group-hover:translate-x-0.5" />
          </div>
          <p className="text-xs text-slate-500 mt-1 line-clamp-2 leading-relaxed">
            {item.description}
          </p>
          <div className="flex items-center gap-1.5 mt-2">
            <span
              className={`text-[10px] font-semibold px-1.5 py-0.5 rounded border ${
                item.category === 'core'
                  ? 'bg-slate-100 text-slate-600 border-slate-200'
                  : 'bg-indigo-50 text-indigo-700 border-indigo-200/80'
              }`}
            >
              {item.kind}
            </span>
            <span className="text-[10px] font-medium text-slate-400">
              {item.authLabel}
            </span>
          </div>
        </div>
      </button>
    );
  };

  return (
    <div
      className="fixed inset-0 z-[100] !mt-0 flex items-center justify-center p-4 bg-slate-950/55 backdrop-blur-xs"
      role="dialog"
      aria-modal="true"
      aria-labelledby="zappress-step-picker-title"
    >
      <div className="fixed inset-0 !mt-0" onClick={onClose} />
      <div className="relative z-10 w-full max-w-3xl max-h-[85vh] bg-white rounded-2xl border border-slate-200 shadow-2xl flex flex-col overflow-hidden">
        {/* Header */}
        <div className="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-3 bg-white">
          <div className="flex items-center gap-2.5">
            <div className="w-8 h-8 rounded-lg bg-indigo-50 border border-indigo-200/80 flex items-center justify-center text-indigo-600">
              <Sparkles className="w-4 h-4" />
            </div>
            <div>
              <h2 id="zappress-step-picker-title" className="text-sm font-bold text-slate-900">
                Add Workflow Step
              </h2>
              <p className="text-xs text-slate-500">
                Choose a ZapPress logic/core step or a connected integration action.
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close step picker"
            className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 bg-transparent border-0 cursor-pointer"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Search & Categories */}
        <div className="px-5 py-3.5 bg-slate-50/80 border-b border-slate-200 space-y-3">
          <div className="relative">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              ref={inputRef}
              type="text"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder="Search actions or apps (e.g. Condition, OpenAI, Slack, Zoho, Email)..."
              className="w-full pl-9 pr-8"
            />
            {query && (
              <button
                type="button"
                onClick={() => setQuery('')}
                aria-label="Clear search"
                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 bg-transparent border-0 cursor-pointer p-0"
              >
                <X className="w-3.5 h-3.5" />
              </button>
            )}
          </div>
          <div className="flex flex-wrap gap-1.5">
            {PICKER_CATEGORIES.map((cat) => (
              <button
                key={cat.id}
                type="button"
                onClick={() => setCategory(cat.id)}
                className={`px-3 py-1 rounded-full text-xs font-semibold transition-all cursor-pointer border ${
                  category === cat.id
                    ? 'bg-indigo-600 text-white border-indigo-600'
                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'
                }`}
              >
                {cat.label}
              </button>
            ))}
          </div>
        </div>

        {/* Results */}
        <div className="p-5 overflow-y-auto space-y-6 flex-1 bg-slate-50/40">
          {filtered.length === 0 ? (
            <div className="text-center py-12 space-y-2">
              <p className="text-sm font-semibold text-slate-700">No matching steps found</p>
              <p className="text-xs text-slate-500">Try a different keyword or reset the category filter.</p>
            </div>
          ) : (
            <>
              {coreFiltered.length > 0 && (
                <div className="space-y-2.5">
                  <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                    Native ZapPress Core & Logic
                  </p>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    {coreFiltered.map(renderItemCard)}
                  </div>
                </div>
              )}

              {integrationFiltered.length > 0 && (
                <div className="space-y-2.5">
                  <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                    Supported Native Integrations ({integrationFiltered.length})
                  </p>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    {integrationFiltered.map(renderItemCard)}
                  </div>
                </div>
              )}
            </>
          )}
        </div>
      </div>
    </div>
  );
}
