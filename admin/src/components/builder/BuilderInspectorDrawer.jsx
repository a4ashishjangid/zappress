import React from 'react';
import { X, FileText, Lightbulb } from 'lucide-react';

/**
 * BuilderInspectorDrawer
 * Collapsible contextual panel for Workflow Notes and Variable Tips,
 * keeping the main Workflow Canvas spacious and uncluttered.
 */
export default function BuilderInspectorDrawer({ isOpen, onClose, description, setDescription }) {
  if (!isOpen) return null;

  return (
    <div
      className="fixed inset-0 z-[100] !mt-0 flex justify-end bg-slate-950/45 backdrop-blur-xs"
      role="dialog"
      aria-modal="true"
      aria-label="Workflow Notes and Tips"
    >
      <div className="fixed inset-0 !mt-0" onClick={onClose} />
      <div className="relative z-10 w-full max-w-md h-full bg-white border-l border-slate-200 shadow-2xl flex flex-col">
        <div className="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
          <div className="flex items-center gap-2">
            <FileText className="w-4 h-4 text-indigo-600" />
            <h3 className="text-sm font-bold text-slate-900">Workflow Notes & Tips</h3>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close panel"
            className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 bg-transparent border-0 cursor-pointer"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        <div className="p-6 space-y-6 overflow-y-auto flex-1">
          <div className="space-y-2">
            <label className="block text-xs font-semibold uppercase tracking-wide text-slate-500">
              Workflow Description
            </label>
            <textarea
              rows="5"
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              placeholder="Describe what this automation does, which credentials it uses, or any team notes…"
              className="w-full"
            />
            <p className="text-[11px] text-slate-400">
              Shown on the Workflows listing card to help your team identify this automation.
            </p>
          </div>

          <div className="p-4 rounded-xl bg-amber-50/70 border border-amber-200/80 space-y-2.5">
            <h4 className="text-xs font-bold uppercase tracking-wide text-amber-800 flex items-center gap-1.5">
              <Lightbulb className="w-3.5 h-3.5" /> Variable Tips
            </h4>
            <p className="text-xs leading-relaxed text-amber-900/80">
              Use placeholders that match your selected trigger category:
            </p>
            <ul className="list-disc pl-4 text-xs space-y-1.5 text-amber-900/80">
              <li>
                <code className="px-1.5 py-0.5 rounded bg-white border border-amber-200 text-amber-800 text-[11px]">
                  {`{{trigger.billing_email}}`}
                </code>{' '}
                — WooCommerce orders
              </li>
              <li>
                <code className="px-1.5 py-0.5 rounded bg-white border border-amber-200 text-blue-700 text-[11px]">
                  {`{{trigger.post_title}}`}
                </code>{' '}
                — WordPress posts
              </li>
              <li>
                <code className="px-1.5 py-0.5 rounded bg-white border border-amber-200 text-slate-700 text-[11px]">
                  {`{{site.name}}`}
                </code>{' '}
                — Available in any trigger
              </li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  );
}
