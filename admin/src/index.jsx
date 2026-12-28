import React, { useState, useEffect } from 'react';
import { createRoot } from 'react-dom/client';
import Dashboard from './components/Dashboard';
import Workflows from './components/Workflows';
import Connections from './components/Connections';
import Logs from './components/Logs';
import Settings from './components/Settings';
import Help from './components/Help';
import Templates from './components/Templates';
import { UIProvider } from './context/UIContext';
import './tailwind.css';

import { LayoutDashboard, Share2, LayoutGrid, Shield, FileText, Settings as SettingsIcon, HelpCircle, LogOut, Zap, Menu, X, Plus, Maximize2, Minimize2 } from 'lucide-react';

/**
 * Main Application Shell Component
 * Acts as the entry point and sidebar layout router for ZapPress admin.
 * Provides global toast/modal UI notifications context.
 */
function App() {
  const [logsWorkflowId, setLogsWorkflowId] = useState('');
  const [activeTab, setActiveTab] = useState(window.zapPressSettings?.current_tab || 'dashboard');
  const [mobileNavOpen, setMobileNavOpen] = useState(false);
  const [isFullView, setIsFullView] = useState(() => {
    try {
      return window.localStorage.getItem('zappress_full_view') === 'true';
    } catch (e) {
      return false;
    }
  });

  useEffect(() => {
    document.body.classList.toggle('zappress-full-view', isFullView);
    document.documentElement.classList.toggle('zappress-full-view-html', isFullView);
    try {
      window.localStorage.setItem('zappress_full_view', String(isFullView));
    } catch (e) { /* ignore storage errors */ }
    return () => {
      document.body.classList.remove('zappress-full-view');
      document.documentElement.classList.remove('zappress-full-view-html');
    };
  }, [isFullView]);

  const apiRequest = async (path, options = {}) => {
    const rootUrl = window.zapPressSettings?.root || '/wp-json/';
    const nonce = window.zapPressSettings?.nonce;
    const url = `${rootUrl}zappress/v1${path}`;
    const headers = {
      'Content-Type': 'application/json',
      'X-WP-Nonce': nonce,
      ...(options.headers || {})
    };
    const response = await fetch(url, { ...options, headers });
    if (!response.ok) {
      // Errors are usually JSON, but a server/proxy failure can return HTML.
      let message = '';
      try {
        const errorData = await response.json();
        message = errorData.message || '';
      } catch (e) { /* non-JSON body */ }
      if (!message) {
        message = response.status === 403
          ? 'You do not have permission to do that, or your session expired. Reload the page and try again.'
          : `The server returned an error (HTTP ${response.status}). Please try again.`;
      }
      throw new Error(message);
    }
    if (response.status === 204) return null;
    return response.json();
  };

  const menuItems = [
    { id: 'dashboard',   name: 'Dashboard',       icon: LayoutDashboard },
    { id: 'workflows',   name: 'Workflows',        icon: Share2 },
    { id: 'templates',   name: 'Templates',        icon: LayoutGrid },
    { id: 'connections', name: 'API Credentials',  icon: Shield },
    { id: 'logs',        name: 'Execution Logs',   icon: FileText },
    { id: 'settings',   name: 'Settings',          icon: SettingsIcon },
    { id: 'help',        name: 'Help & Docs',      icon: HelpCircle },
  ];

  const navigateTo = (tab) => {
    if (tab === 'logs') setLogsWorkflowId('');
    setActiveTab(tab);
    setMobileNavOpen(false);
    const url = new URL(window.location.href);
    url.searchParams.set('tab', tab);
    window.history.replaceState({}, '', url.toString());
  };

  const activeItem = menuItems.find((m) => m.id === activeTab) || menuItems[0];
  const pluginBase = window.zapPressSettings?.plugin_url || '';
  const logoDarkSrc = pluginBase ? `${pluginBase}assets/brand/zappress-logo-dark.png` : '';
  const symbolSrc = pluginBase ? `${pluginBase}assets/brand/zappress-symbol.png` : '';

  return (
    <div className="w-full flex-1 flex flex-col lg:flex-row overflow-hidden bg-slate-50">

      {/* ── Mobile / Tablet Top Bar ── */}
      <header className="lg:hidden flex items-center justify-between px-4 py-3 bg-slate-900 text-white border-b border-slate-800 shrink-0">
        <div className="flex items-center gap-2.5">
          {symbolSrc ? (
            <img src={symbolSrc} alt="ZapPress" className="w-7 h-7 object-contain shrink-0" />
          ) : (
            <div className="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 bg-indigo-500">
              <Zap className="w-4 h-4 text-white" strokeWidth={2.5} />
            </div>
          )}
          <span className="font-bold text-sm text-white tracking-tight">ZapPress</span>
        </div>
        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => setIsFullView((v) => !v)}
            aria-label={isFullView ? 'Exit Full View' : 'Full View'}
            title={isFullView ? 'Return to WordPress View' : 'Switch to Full View'}
            className="p-2 rounded-lg text-slate-200 bg-slate-800 border border-slate-700 cursor-pointer"
          >
            {isFullView ? <Minimize2 className="w-4 h-4" /> : <Maximize2 className="w-4 h-4" />}
          </button>
          <button
            type="button"
            onClick={() => setMobileNavOpen(true)}
            aria-label="Open navigation menu"
            className="p-2 rounded-lg text-slate-200 bg-slate-800 border border-slate-700 cursor-pointer"
          >
            <Menu className="w-4 h-4" />
          </button>
        </div>
      </header>

      {/* Mobile Backdrop */}
      {mobileNavOpen && (
        <div
          className="fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-xs lg:hidden"
          onClick={() => setMobileNavOpen(false)}
          aria-hidden="true"
        />
      )}

      {/* ── Deep Navy SaaS Sidebar ── */}
      <aside
        className={`fixed inset-y-0 left-0 z-50 lg:static w-64 min-w-[248px] flex flex-col justify-between select-none bg-slate-900 text-slate-300 border-r border-slate-800 transition-transform duration-200 lg:translate-x-0 ${
          mobileNavOpen ? 'translate-x-0' : '-translate-x-full'
        }`}
      >
        {/* Brand */}
        <div>
          <div className="px-4 py-3.5 border-b border-slate-800 flex items-center justify-between gap-2">
            {logoDarkSrc ? (
              <img
                src={logoDarkSrc}
                alt="ZapPress — WP Automation Engine"
                className="w-full max-w-[216px] h-auto object-contain object-left block"
              />
            ) : (
              <div className="flex items-center gap-3">
                <div className="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 bg-indigo-500 shadow-sm">
                  <Zap className="w-4 h-4 text-white" strokeWidth={2.5} />
                </div>
                <div>
                  <p className="font-bold text-sm leading-none text-white tracking-tight">
                    ZapPress
                  </p>
                  <p className="text-[11px] mt-1 font-medium text-slate-400">
                    Automation Engine
                  </p>
                </div>
              </div>
            )}
            <button
              type="button"
              onClick={() => setMobileNavOpen(false)}
              aria-label="Close navigation menu"
              className="lg:hidden p-1.5 rounded-lg text-slate-400 hover:text-white bg-transparent border-0 cursor-pointer"
            >
              <X className="w-4 h-4" />
            </button>
          </div>

          {/* Nav */}
          <nav className="p-3 space-y-1" aria-label="Primary navigation">
            <p className="px-3 pt-2 pb-1.5 text-[10px] font-bold uppercase tracking-widest text-slate-500">
              Workspace
            </p>
            {menuItems.map((item) => {
              const Icon = item.icon;
              const isActive = activeTab === item.id;
              return (
                <button
                  key={item.id}
                  onClick={() => navigateTo(item.id)}
                  aria-current={isActive ? 'page' : undefined}
                  className={`w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm transition-all duration-150 text-left cursor-pointer border-0 ${
                    isActive
                      ? 'bg-indigo-500/15 text-white font-semibold'
                      : 'bg-transparent text-slate-400 font-medium hover:bg-slate-800/70 hover:text-slate-100'
                  }`}
                >
                  <Icon
                    className={`w-4 h-4 shrink-0 ${isActive ? 'text-indigo-400' : 'text-slate-500'}`}
                  />
                  <span className="flex-1">{item.name}</span>
                  {isActive && <span className="w-1.5 h-1.5 rounded-full bg-indigo-400" />}
                </button>
              );
            })}
          </nav>
        </div>

        {/* Footer */}
        <div className="p-3 border-t border-slate-800 space-y-2">
          <a
            href={window.zapPressSettings?.admin_url || '/wp-admin/'}
            className="w-full flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition-all duration-150 cursor-pointer border-0 no-underline text-slate-400 bg-transparent hover:bg-slate-800/70 hover:text-slate-100"
          >
            <LogOut className="w-3.5 h-3.5 text-slate-500" />
            Back to WordPress Admin
          </a>
          <div className="px-3 py-1.5 rounded-lg text-[10px] flex items-center justify-between font-medium bg-slate-800/60 text-slate-400 border border-slate-800">
            <span>ZapPress Engine</span>
            <span className="font-mono text-slate-300">v{window.zapPressSettings?.version || '1.0.0'}</span>
          </div>
        </div>
      </aside>

      {/* ── Main Content ── */}
      <main className="flex-1 overflow-y-auto bg-slate-50 min-w-0 flex flex-col">
        {/* Sticky Top App Bar */}
        <div className="hidden lg:flex items-center justify-between px-8 h-14 bg-white border-b border-slate-200 shrink-0 sticky top-0 z-20">
          <div className="flex items-center gap-2 text-xs text-slate-500">
            <span className="font-semibold text-slate-400">ZapPress</span>
            <span>/</span>
            <span className="font-semibold text-slate-900">{activeItem.name}</span>
          </div>
          <div className="flex items-center gap-2.5">
            {activeTab !== 'templates' && (
              <button
                type="button"
                onClick={() => navigateTo('templates')}
                className="zappress-btn-secondary flex items-center gap-1.5 px-3 py-1.5 text-xs"
              >
                <LayoutGrid className="w-3.5 h-3.5 text-indigo-600" /> Browse Templates
              </button>
            )}
            {activeTab !== 'workflows' && (
              <button
                type="button"
                onClick={() => navigateTo('workflows')}
                className="zappress-btn-primary flex items-center gap-1.5 px-3 py-1.5 text-xs"
              >
                <Plus className="w-3.5 h-3.5" /> Workflows
              </button>
            )}
            <button
              type="button"
              onClick={() => setIsFullView((v) => !v)}
              aria-pressed={isFullView}
              title={isFullView ? 'Return to WordPress View' : 'Switch to Full View'}
              className="zappress-btn-secondary flex items-center gap-1.5 px-3 py-1.5 text-xs"
            >
              {isFullView ? (
                <>
                  <Minimize2 className="w-3.5 h-3.5 text-slate-600" /> Exit Full View
                </>
              ) : (
                <>
                  <Maximize2 className="w-3.5 h-3.5 text-slate-600" /> Full View
                </>
              )}
            </button>
          </div>
        </div>

        <div className="w-full max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 flex-1">
          {activeTab === 'dashboard'   && <Dashboard   apiRequest={apiRequest} setActiveTab={setActiveTab} />}
          {activeTab === 'workflows'   && <Workflows   apiRequest={apiRequest} openLogs={(id) => { setLogsWorkflowId(String(id)); setActiveTab('logs'); }} />}
          {activeTab === 'templates'   && <Templates   apiRequest={apiRequest} setActiveTab={setActiveTab} />}
          {activeTab === 'connections' && <Connections apiRequest={apiRequest} />}
          {activeTab === 'logs'        && <Logs        apiRequest={apiRequest} initialWorkflowId={logsWorkflowId} />}
          {activeTab === 'settings'    && <Settings apiRequest={apiRequest} />}
          {activeTab === 'help'        && <Help apiRequest={apiRequest} />}
        </div>
      </main>
    </div>
  );
}

const rootElement = document.getElementById('zappress-admin-root');
if (rootElement) {
  createRoot(rootElement).render(
    <UIProvider>
      <App />
    </UIProvider>
  );
}
