import React, { useState } from 'react';
import { X, Copy, Check, ExternalLink, Lock, AlertCircle, ArrowRight } from 'lucide-react';
import { getServiceGuides } from '../data/serviceGuides';

function StepBlock({ n, title, children }) {
  return (
    <div className="flex gap-3">
      <div
        className="w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold shrink-0 mt-0.5"
        style={{ background: '#EFF6FF', color: '#2563EB', border: '1px solid #BFDBFE' }}
      >
        {n}
      </div>
      <div className="flex-1 text-sm leading-relaxed" style={{ color: '#374151' }}>
        <p className="font-semibold" style={{ color: '#0F172A' }}>{title}</p>
        <div className="mt-1.5 space-y-1.5 text-xs">{children}</div>
      </div>
    </div>
  );
}

/**
 * Reusable step-by-step setup guide modal for any service/app (matching GoogleSheetSetup UX).
 */
export default function ServiceSetupModal({ serviceId, onClose, onGoToCredentials }) {
  const [copied, setCopied] = useState(false);
  const guides = getServiceGuides();
  const guide = guides.find((g) => g.id === serviceId) || guides[0];

  const handleCopy = async (text) => {
    try {
      await navigator.clipboard.writeText(text);
    } catch (_) {
      const ta = document.createElement('textarea');
      ta.value = text;
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); } catch (__) {}
      document.body.removeChild(ta);
    }
    setCopied(true);
    setTimeout(() => setCopied(false), 1800);
  };

  if (!guide) return null;

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4" style={{ background: 'rgba(15,23,42,0.5)', backdropFilter: 'blur(4px)' }}>
      <div className="zappress-modal w-full max-w-2xl p-0 overflow-hidden flex flex-col" style={{ maxHeight: '92vh' }} role="dialog" aria-label={`Set up ${guide.name}`}>
        {/* Modal Header */}
        <div className="flex justify-between items-center px-6 py-4" style={{ borderBottom: '1px solid #E2E8F0' }}>
          <div className="flex items-center gap-2.5 flex-wrap">
            <span
              className="text-xs font-bold px-2.5 py-0.5 rounded-full"
              style={{ background: guide.badgeBg, color: guide.badgeColor }}
            >
              {guide.name}
            </span>
            <h3 className="font-bold text-base" style={{ color: '#0F172A' }}>Step-by-Step Setup</h3>
            <span className="text-xs text-slate-500">({guide.authType})</span>
          </div>
          <button type="button" onClick={onClose} aria-label="Close" className="w-8 h-8 rounded-lg flex items-center justify-center cursor-pointer border-0 bg-transparent" style={{ color: '#94A3B8' }}>
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Modal Body */}
        <div className="px-6 py-5 space-y-5 overflow-y-auto">
          <p className="text-xs text-slate-600 leading-relaxed">{guide.overview}</p>

          {/* Clickable External Portal Links */}
          {guide.links && guide.links.length > 0 && (
            <div className="flex flex-wrap gap-2">
              {guide.links.map((lnk) => (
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

          {/* Copyable Redirect URI (LinkedIn etc.) */}
          {guide.copyValue && (
            <div className="rounded-lg p-3 bg-blue-50 border border-blue-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
              <div className="min-w-0">
                <p className="text-[10px] font-bold uppercase tracking-wider text-blue-700">{guide.copyLabel}</p>
                <code className="text-xs font-mono text-blue-900 break-all">{guide.copyValue}</code>
              </div>
              <button
                type="button"
                onClick={() => handleCopy(guide.copyValue)}
                className="zappress-btn-secondary px-2.5 py-1.5 text-xs flex items-center gap-1.5 shrink-0"
              >
                {copied ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5" />}
                {copied ? 'Copied!' : 'Copy URI'}
              </button>
            </div>
          )}

          {/* Required Permissions */}
          <div className="rounded-lg p-3.5 bg-indigo-50 border border-indigo-200">
            <p className="text-[10px] font-bold uppercase tracking-wider text-indigo-700 mb-1.5 flex items-center gap-1">
              <Lock className="w-3 h-3" /> Required Permissions / Scopes
            </p>
            <ul className="list-disc list-inside space-y-1 text-xs text-indigo-900 font-medium">
              {guide.permissions.map((perm, idx) => (
                <li key={idx}>{perm}</li>
              ))}
            </ul>
          </div>

          <StepBlock n={1} title="Create App & Get External Credentials">
            <ol className="list-decimal list-inside space-y-1.5 text-slate-600">
              {guide.getCredentialSteps.map((s, idx) => (
                <li key={idx} className="break-words">{s}</li>
              ))}
            </ol>
          </StepBlock>

          <StepBlock n={2} title="Save in ZapPress → API Credentials">
            <ol className="list-decimal list-inside space-y-1.5 text-slate-600">
              {guide.zappressCredentialSteps.map((s, idx) => (
                <li key={idx}>{s}</li>
              ))}
            </ol>
            {onGoToCredentials && guide.zappressServiceValue && (
              <div className="pt-1">
                <button
                  type="button"
                  onClick={() => { onClose(); onGoToCredentials(); }}
                  className="inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg bg-slate-900 text-white hover:bg-slate-800 transition-colors cursor-pointer border-0"
                >
                  Open API Credentials <ArrowRight className="w-3 h-3" />
                </button>
              </div>
            )}
          </StepBlock>

          <StepBlock n={3} title="Configure & Activate Template">
            <ol className="list-decimal list-inside space-y-1.5 text-slate-600">
              {guide.templateConfigSteps.map((s, idx) => (
                <li key={idx}>{s}</li>
              ))}
            </ol>
          </StepBlock>

          <div className="rounded-lg p-3 bg-amber-50 border border-amber-200 flex items-start gap-2 text-xs text-amber-900">
            <AlertCircle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
            <div>
              <span className="font-semibold">Troubleshooting: </span>
              <span>{guide.troubleshooting}</span>
            </div>
          </div>
        </div>

        {/* Footer */}
        <div className="flex justify-end px-6 py-3.5 border-t border-slate-200 bg-slate-50">
          <button type="button" onClick={onClose} className="zappress-btn-secondary px-4 py-1.5 text-xs">
            Close
          </button>
        </div>
      </div>
    </div>
  );
}
