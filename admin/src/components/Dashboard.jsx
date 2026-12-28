import React, { useState, useEffect } from 'react';
import {
  Play,
  AlertCircle,
  CheckCircle,
  RefreshCw,
  Layers,
  Calendar,
  PauseCircle,
  Rocket,
  X,
  Plus,
  LayoutGrid,
  Shield,
  FileText,
  ArrowRight,
  Activity,
  Clock,
  CheckCircle2,
} from 'lucide-react';
import { describeSchedule } from '../utils/schedule';
import { logOutcome } from '../utils/explain';
import {
  INTEGRATION_LOGOS,
  IntegrationBadge,
  resolveSourceIntegration,
  resolveStepIntegration,
} from '../data/integrationLogos';

const ONBOARDING_KEY = 'zappress_onboarding_dismissed';

/**
 * Dashboard Component
 * Automation Control Center rendering key metrics, workflow overview,
 * recent execution activity, connected integrations, and scheduled jobs.
 *
 * @param {object} props
 * @param {function} props.apiRequest REST client request helper
 * @param {function} props.setActiveTab Sidebar tab router switcher
 */
export default function Dashboard({ apiRequest, setActiveTab }) {
  const [stats, setStats] = useState({
    workflows: { total: 0, active: 0, paused: 0, failed: 0 },
    executions: { success: 0, failed: 0 },
  });
  const [recentLogs, setRecentLogs] = useState([]);
  const [connections, setConnections] = useState([]);
  const [scheduled, setScheduled] = useState([]);
  const [workflows, setWorkflows] = useState([]);
  const [dismissed, setDismissed] = useState(() => {
    try {
      return window.localStorage.getItem(ONBOARDING_KEY) === '1';
    } catch (e) {
      return false;
    }
  });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const fetchDashboardData = async () => {
    setLoading(true);
    setError('');
    try {
      const [statsData, logsData, connData, wfData] = await Promise.all([
        apiRequest('/stats'),
        apiRequest('/logs?limit=5'),
        apiRequest('/connections'),
        apiRequest('/workflows'),
      ]);
      if (statsData) setStats(statsData);
      if (logsData) setRecentLogs(logsData);
      if (connData) setConnections(connData);
      if (wfData) {
        setWorkflows(wfData);
        setScheduled(wfData.filter((w) => w.trigger_type === 'scheduler' && w.status === 'active'));
      }
    } catch (err) {
      console.error('Dashboard error:', err);
      setError(err?.message || 'Unable to load dashboard data.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    fetchDashboardData();
  }, []);

  if (loading) {
    return (
      <div className="flex flex-col justify-center items-center py-24 gap-3">
        <RefreshCw className="animate-spin w-7 h-7 text-indigo-600" />
        <p className="text-xs font-medium text-slate-500">Loading Automation Control Center…</p>
      </div>
    );
  }

  const totalExecutions = (stats.executions?.success || 0) + (stats.executions?.failed || 0);
  const successRate =
    totalExecutions > 0 ? Math.round(((stats.executions?.success || 0) / totalExecutions) * 100) : null;

  const statCards = [
    {
      label: 'Total Workflows',
      value: stats.workflows?.total || 0,
      hint: `${stats.workflows?.paused || 0} paused`,
      icon: Layers,
      iconClass: 'text-slate-700 bg-slate-100 border-slate-200/80',
    },
    {
      label: 'Active Workflows',
      value: stats.workflows?.active || 0,
      hint: (stats.workflows?.active || 0) > 0 ? 'Listening for triggers' : 'None active yet',
      icon: Play,
      iconClass: 'text-indigo-600 bg-indigo-50 border-indigo-200/80',
    },
    {
      label: 'Successful Executions',
      value: stats.executions?.success || 0,
      hint: successRate !== null ? `${successRate}% success rate` : 'No runs recorded',
      icon: CheckCircle2,
      iconClass: 'text-emerald-600 bg-emerald-50 border-emerald-200/80',
    },
    {
      label: 'Failed Executions',
      value: stats.executions?.failed || 0,
      hint: (stats.executions?.failed || 0) > 0 ? 'Check Execution Logs' : 'Zero failures',
      icon: AlertCircle,
      iconClass:
        (stats.executions?.failed || 0) > 0
          ? 'text-rose-600 bg-rose-50 border-rose-200/80'
          : 'text-slate-500 bg-slate-100 border-slate-200/80',
    },
  ];

  const activeWorkflowsFirst = [...workflows].sort((a, b) => {
    if (a.status === b.status) return 0;
    return a.status === 'active' ? -1 : 1;
  });

  const renderLogBadge = (log) => {
    if (log.status === 'running') {
      return (
        <span className="zappress-badge bg-blue-50 text-blue-700 border border-blue-200">
          <RefreshCw className="w-3 h-3 mr-1 animate-spin" /> Running
        </span>
      );
    }
    const outcome = logOutcome(log);
    if (outcome === 'success') {
      return (
        <span className="zappress-badge zappress-badge-success">
          <CheckCircle className="w-3 h-3 mr-1" /> Success
        </span>
      );
    }
    if (outcome === 'stopped') {
      return (
        <span className="zappress-badge bg-amber-50 text-amber-700 border border-amber-200">
          <PauseCircle className="w-3 h-3 mr-1" /> Stopped
        </span>
      );
    }
    return (
      <span className="zappress-badge zappress-badge-danger">
        <AlertCircle className="w-3 h-3 mr-1" /> Failed
      </span>
    );
  };

  return (
    <div className="space-y-6">
      {/* A. Overview Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-slate-900">Automation Control Center</h1>
          <p className="text-sm mt-1 text-slate-500">
            Monitor active workflows, recent execution health, and connected integrations.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2.5 shrink-0">
          <button
            type="button"
            onClick={fetchDashboardData}
            aria-label="Refresh dashboard"
            title="Refresh dashboard"
            className="zappress-btn-secondary inline-flex items-center gap-1.5 px-3 py-2 text-xs whitespace-nowrap"
          >
            <RefreshCw className="w-3.5 h-3.5" /> Refresh
          </button>
          <button
            type="button"
            onClick={() => setActiveTab('templates')}
            className="zappress-btn-secondary inline-flex items-center gap-1.5 px-3.5 py-2 text-xs sm:text-sm whitespace-nowrap"
          >
            <LayoutGrid className="w-3.5 h-3.5 text-slate-500" /> Browse Templates
          </button>
          <button
            type="button"
            onClick={() => setActiveTab('workflows')}
            className="zappress-btn-primary inline-flex items-center gap-1.5 px-4 py-2 text-xs sm:text-sm whitespace-nowrap"
          >
            <Plus className="w-4 h-4" /> Create Workflow
          </button>
        </div>
      </div>

      {/* Error State Banner */}
      {error && (
        <div className="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 flex items-center justify-between gap-3">
          <div className="flex items-center gap-2 text-xs sm:text-sm text-rose-800 font-medium">
            <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
            <span>{error}</span>
          </div>
          <button
            type="button"
            onClick={fetchDashboardData}
            className="text-xs font-semibold text-rose-700 hover:text-rose-900 bg-white border border-rose-200 rounded-lg px-2.5 py-1 cursor-pointer shrink-0"
          >
            Retry
          </button>
        </div>
      )}

      {/* B. Key Automation Metrics */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        {statCards.map((card) => {
          const Icon = card.icon;
          return (
            <div key={card.label} className="zappress-card p-4 sm:p-5 flex flex-col justify-between gap-3">
              <div className="flex items-center justify-between gap-2">
                <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                  {card.label}
                </p>
                <div className={`w-8 h-8 rounded-lg border flex items-center justify-center shrink-0 ${card.iconClass}`}>
                  <Icon className="w-4 h-4" />
                </div>
              </div>
              <div>
                <p className="text-2xl sm:text-3xl font-bold tabular-nums text-slate-900 tracking-tight">
                  {card.value}
                </p>
                <p className="text-xs text-slate-500 mt-1">{card.hint}</p>
              </div>
            </div>
          );
        })}
      </div>

      {/* F. Quick Actions Strip */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
        {[
          { label: 'Create Workflow', desc: 'Build from trigger & steps', icon: Plus, tab: 'workflows' },
          { label: 'Browse Templates', desc: 'One-click prebuilt flows', icon: LayoutGrid, tab: 'templates' },
          { label: 'Manage Connections', desc: 'OAuth & API credentials', icon: Shield, tab: 'connections' },
          { label: 'View Execution Logs', desc: 'Inspect run payloads', icon: FileText, tab: 'logs' },
        ].map((qa) => {
          const QIcon = qa.icon;
          return (
            <button
              key={qa.label}
              type="button"
              onClick={() => setActiveTab(qa.tab)}
              className="bg-white hover:bg-slate-50/90 border border-slate-200 hover:border-indigo-300 rounded-xl px-3.5 py-3 flex items-center gap-3 text-left cursor-pointer group transition-all shadow-2xs"
            >
              <div className="w-8 h-8 rounded-lg bg-slate-100 group-hover:bg-indigo-50 border border-slate-200/80 group-hover:border-indigo-200 flex items-center justify-center shrink-0 text-slate-600 group-hover:text-indigo-600 transition-colors">
                <QIcon className="w-4 h-4" />
              </div>
              <div className="min-w-0 flex-1">
                <p className="text-xs font-semibold text-slate-900 group-hover:text-indigo-700 truncate">
                  {qa.label}
                </p>
                <p className="text-[11px] text-slate-500 truncate">{qa.desc}</p>
              </div>
              <ArrowRight className="w-3.5 h-3.5 text-slate-300 group-hover:text-indigo-500 shrink-0 transition-transform group-hover:translate-x-0.5" />
            </button>
          );
        })}
      </div>

      {/* Onboarding Checklist (shown until complete or dismissed) */}
      {(() => {
        const runs = totalExecutions;
        const steps = [
          {
            done: workflows.length > 0,
            title: 'Create a workflow',
            text: 'Start from a ready-made template or build from scratch with a trigger and steps.',
            actions: [
              { label: 'Browse templates', tab: 'templates' },
              { label: 'Build from scratch', tab: 'workflows' },
            ],
          },
          {
            done: connections.length > 0,
            title: 'Add API credentials (only if calling external apps)',
            text: 'Connect OpenAI, HubSpot, LinkedIn, Slack, or other services under API Credentials.',
            actions: [{ label: 'Add credentials', tab: 'connections' }],
          },
          {
            done: workflows.some((w) => w.status === 'active'),
            title: 'Activate a workflow',
            text: 'Imported and new workflows start paused. Enable one when ready to respond to triggers.',
            actions: [{ label: 'Open Workflows', tab: 'workflows' }],
          },
          {
            done: runs > 0,
            title: 'Verify an execution',
            text: 'Use "Run now" on a workflow, then inspect step payloads and outcomes in Execution Logs.',
            actions: [{ label: 'View logs', tab: 'logs' }],
          },
        ];
        const doneCount = steps.filter((s) => s.done).length;
        const allDone = doneCount === steps.length;
        if (dismissed || allDone) return null;
        const dismiss = () => {
          setDismissed(true);
          try {
            window.localStorage.setItem(ONBOARDING_KEY, '1');
          } catch (e) {
            /* ignore */
          }
        };
        return (
          <div className="zappress-card p-5 space-y-4" style={{ borderLeft: '3px solid #4F46E5' }}>
            <div className="flex justify-between items-start gap-3">
              <div className="flex items-center gap-3">
                <div className="w-8 h-8 rounded-lg bg-indigo-50 border border-indigo-200/80 flex items-center justify-center text-indigo-600 shrink-0">
                  <Rocket className="w-4 h-4" />
                </div>
                <div>
                  <h3 className="font-semibold text-sm text-slate-900">Get started with ZapPress</h3>
                  <p className="text-xs text-slate-500">
                    {doneCount} of {steps.length} setup steps complete
                  </p>
                </div>
              </div>
              <button
                type="button"
                onClick={dismiss}
                aria-label="Hide this guide"
                title="Hide this guide"
                className="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 cursor-pointer border-0 bg-transparent"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
              <div
                className="h-full bg-indigo-600 transition-all duration-300"
                style={{ width: `${(doneCount / steps.length) * 100}%` }}
              />
            </div>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
              {steps.map((s, i) => (
                <div
                  key={s.title}
                  className={`p-3 rounded-xl border ${
                    s.done ? 'bg-slate-50/70 border-slate-200/70' : 'bg-white border-slate-200'
                  } flex gap-3`}
                >
                  <span
                    className={`w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0 mt-0.5 ${
                      s.done
                        ? 'bg-emerald-100 text-emerald-700'
                        : 'bg-indigo-50 text-indigo-700 border border-indigo-200'
                    }`}
                  >
                    {s.done ? '✓' : i + 1}
                  </span>
                  <div className="min-w-0 flex-1">
                    <p
                      className={`text-xs font-semibold ${
                        s.done ? 'text-slate-400 line-through' : 'text-slate-900'
                      }`}
                    >
                      {s.title}
                    </p>
                    {!s.done && (
                      <>
                        <p className="text-[11px] mt-0.5 text-slate-500 leading-relaxed">{s.text}</p>
                        <div className="flex flex-wrap gap-3 mt-1.5">
                          {s.actions.map((a) => (
                            <button
                              key={a.label}
                              type="button"
                              onClick={() => setActiveTab(a.tab)}
                              className="text-[11px] font-semibold text-indigo-600 hover:text-indigo-800 cursor-pointer border-0 bg-transparent p-0"
                            >
                              {a.label} →
                            </button>
                          ))}
                        </div>
                      </>
                    )}
                  </div>
                </div>
              ))}
            </div>
          </div>
        );
      })()}

      {/* Main Control Room Grid */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">
        {/* Left Primary Column: Activity + Workflow Overview */}
        <div className="lg:col-span-2 space-y-5">
          {/* C. Workflow Activity (Recent Executions) */}
          <div className="zappress-card overflow-hidden">
            <div className="flex justify-between items-center px-5 py-4 border-b border-slate-100">
              <div className="flex items-center gap-2">
                <Activity className="w-4 h-4 text-indigo-600" />
                <h2 className="font-semibold text-sm text-slate-900">Workflow Activity</h2>
              </div>
              <button
                type="button"
                onClick={() => setActiveTab('logs')}
                className="text-xs font-semibold text-indigo-600 hover:text-indigo-800 cursor-pointer border-0 bg-transparent p-0"
              >
                Execution Logs →
              </button>
            </div>

            {recentLogs.length === 0 ? (
              <div className="px-5 py-10 text-center space-y-2.5">
                <div className="w-10 h-10 rounded-xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto">
                  <Clock className="w-5 h-5" />
                </div>
                <p className="text-sm font-semibold text-slate-800">No workflow activity yet</p>
                <p className="text-xs text-slate-500 max-w-sm mx-auto">
                  Activate a workflow or trigger a manual test run from Workflows to see live execution status and timing here.
                </p>
                <button
                  type="button"
                  onClick={() => setActiveTab('workflows')}
                  className="zappress-btn-secondary inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs mt-1"
                >
                  Open Workflows
                </button>
              </div>
            ) : (
              <div className="divide-y divide-slate-100">
                {recentLogs.map((log) => (
                  <div
                    key={log.id}
                    className="flex items-center justify-between gap-3 px-5 py-3.5 hover:bg-slate-50/80 transition-colors"
                  >
                    <div className="min-w-0">
                      <p className="text-sm font-medium text-slate-900 truncate">
                        {log.workflow_name || 'Deleted Workflow'}
                      </p>
                      <p className="text-[11px] mt-0.5 font-mono text-slate-400">
                        {log.created_at} · {log.duration_ms}ms
                      </p>
                    </div>
                    <div className="shrink-0">{renderLogBadge(log)}</div>
                  </div>
                ))}
              </div>
            )}
          </div>

          {/* D. Workflow Overview */}
          <div className="zappress-card overflow-hidden">
            <div className="flex justify-between items-center px-5 py-4 border-b border-slate-100">
              <div className="flex items-center gap-2">
                <Layers className="w-4 h-4 text-slate-600" />
                <h2 className="font-semibold text-sm text-slate-900">Workflow Overview</h2>
              </div>
              <button
                type="button"
                onClick={() => setActiveTab('workflows')}
                className="text-xs font-semibold text-indigo-600 hover:text-indigo-800 cursor-pointer border-0 bg-transparent p-0"
              >
                Manage all →
              </button>
            </div>

            {activeWorkflowsFirst.length === 0 ? (
              <div className="px-5 py-10 text-center space-y-2.5">
                <p className="text-sm font-semibold text-slate-800">No workflows created yet</p>
                <p className="text-xs text-slate-500 max-w-sm mx-auto">
                  Create a custom workflow or import one of the 25 prebuilt templates to start automating.
                </p>
                <div className="flex justify-center gap-2 pt-1">
                  <button
                    type="button"
                    onClick={() => setActiveTab('templates')}
                    className="zappress-btn-secondary px-3.5 py-1.5 text-xs"
                  >
                    Browse Templates
                  </button>
                  <button
                    type="button"
                    onClick={() => setActiveTab('workflows')}
                    className="zappress-btn-primary px-3.5 py-1.5 text-xs"
                  >
                    Create Workflow
                  </button>
                </div>
              </div>
            ) : (
              <div className="divide-y divide-slate-100">
                {activeWorkflowsFirst.slice(0, 5).map((wf) => {
                  const sourceLogo = resolveSourceIntegration({ trigger_type: wf.trigger_type });
                  const lastStep = Array.isArray(wf.steps) && wf.steps.length > 0 ? wf.steps[wf.steps.length - 1] : null;
                  const destLogo = lastStep ? resolveStepIntegration(lastStep) : null;
                  return (
                    <div
                      key={wf.id}
                      className="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-50/80 transition-colors"
                    >
                      <div className="flex items-center gap-3 min-w-0">
                        <div className="flex items-center gap-1 shrink-0">
                          <IntegrationBadge integration={sourceLogo} size="xs" />
                          {destLogo && (
                            <>
                              <ArrowRight className="w-3 h-3 text-slate-300" aria-hidden="true" />
                              <IntegrationBadge integration={destLogo} size="xs" />
                            </>
                          )}
                        </div>
                        <div className="min-w-0">
                          <p className="text-sm font-medium text-slate-900 truncate">{wf.name}</p>
                          <p className="text-[11px] text-slate-500 truncate capitalize">
                            {String(wf.trigger_type || '').replace(/_/g, ' ')} · {(wf.steps || []).length}{' '}
                            {(wf.steps || []).length === 1 ? 'step' : 'steps'}
                          </p>
                        </div>
                      </div>
                      <div className="flex items-center gap-3 shrink-0">
                        <span
                          className={`zappress-badge ${
                            wf.status === 'active'
                              ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                              : 'bg-slate-100 text-slate-600 border border-slate-200'
                          }`}
                        >
                          <span
                            className={`w-1.5 h-1.5 rounded-full mr-1.5 ${
                              wf.status === 'active' ? 'bg-emerald-500' : 'bg-slate-400'
                            }`}
                          />
                          {wf.status === 'active' ? 'Active' : 'Paused'}
                        </span>
                        <button
                          type="button"
                          onClick={() => setActiveTab('workflows')}
                          className="text-xs font-semibold text-indigo-600 hover:text-indigo-800 bg-transparent border-0 cursor-pointer p-0"
                        >
                          Open →
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            )}
          </div>
        </div>

        {/* Right Secondary Column: Integrations + Scheduled */}
        <div className="space-y-5">
          {/* E. Integration Overview */}
          <div className="zappress-card overflow-hidden">
            <div className="flex justify-between items-center px-5 py-4 border-b border-slate-100">
              <div className="flex items-center gap-2">
                <Shield className="w-4 h-4 text-slate-600" />
                <h2 className="font-semibold text-sm text-slate-900">Integration Overview</h2>
              </div>
              <button
                type="button"
                onClick={() => setActiveTab('connections')}
                className="text-xs font-semibold text-indigo-600 hover:text-indigo-800 cursor-pointer border-0 bg-transparent p-0"
              >
                API Credentials →
              </button>
            </div>
            <div className="px-5 py-4">
              {connections.length === 0 ? (
                <div className="text-center py-5 space-y-2">
                  <p className="text-sm font-medium text-slate-700">No integrations connected</p>
                  <p className="text-xs text-slate-500">
                    Add OAuth connections or API keys to authenticate external apps.
                  </p>
                  <button
                    type="button"
                    onClick={() => setActiveTab('connections')}
                    className="zappress-btn-secondary inline-flex items-center gap-1.5 px-3 py-1.5 text-xs mt-1"
                  >
                    <Plus className="w-3.5 h-3.5" /> Add Credentials
                  </button>
                </div>
              ) : (
                <div className="space-y-3">
                  {connections.map((conn) => {
                    const logo =
                      INTEGRATION_LOGOS[String(conn.service || '').toLowerCase()] || INTEGRATION_LOGOS.http;
                    return (
                      <div key={conn.id} className="flex justify-between items-center gap-2">
                        <span className="flex items-center gap-2.5 text-sm font-medium text-slate-700 min-w-0">
                          <IntegrationBadge integration={logo} size="xs" />
                          <span className="truncate">{conn.name || conn.service}</span>
                        </span>
                        <span
                          className={`zappress-badge shrink-0 ${
                            conn.status === 'connected'
                              ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                              : conn.status === 'disconnected'
                              ? 'bg-amber-50 text-amber-700 border border-amber-200'
                              : 'bg-rose-50 text-rose-700 border border-rose-200'
                          }`}
                        >
                          {conn.status}
                        </span>
                      </div>
                    );
                  })}
                </div>
              )}
            </div>
          </div>

          {/* Scheduled Workflows */}
          <div className="zappress-card overflow-hidden">
            <div className="flex items-center gap-2 px-5 py-4 border-b border-slate-100">
              <Calendar className="w-4 h-4 text-cyan-600" />
              <h2 className="font-semibold text-sm text-slate-900">Scheduled Automations</h2>
            </div>
            <div className="px-5 py-4 space-y-3">
              {scheduled.length === 0 ? (
                <p className="text-xs text-center py-3 text-slate-400">No active scheduled workflows.</p>
              ) : (
                scheduled.map((job) => (
                  <div key={job.id} className="flex justify-between items-center gap-2">
                    <span className="text-xs font-medium text-slate-700 truncate">{job.name}</span>
                    <span className="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 border border-slate-200 shrink-0">
                      {describeSchedule(job.trigger_config)}
                    </span>
                  </div>
                ))
              )}
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
