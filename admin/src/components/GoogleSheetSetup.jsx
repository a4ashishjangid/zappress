import React, { useState, useRef, useEffect } from 'react';
import { X, Copy, Check, ExternalLink, RefreshCw, CheckCircle, AlertCircle } from 'lucide-react';
import sheetScript from '../assets/google-sheet-script.gs?raw';

const URL_OK = /^https:\/\/script\.google\.com\/macros\/s\/[A-Za-z0-9_-]+\/exec$/;

function Step({ n, title, children }) {
  return (
    <div className="flex gap-3">
      <div className="w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold shrink-0 mt-0.5" style={{ background: '#EFF6FF', color: '#2563EB', border: '1px solid #BFDBFE' }}>{n}</div>
      <div className="flex-1 text-sm leading-relaxed" style={{ color: '#374151' }}>
        <p className="font-semibold" style={{ color: '#0F172A' }}>{title}</p>
        <div className="mt-1 space-y-1.5">{children}</div>
      </div>
    </div>
  );
}

const kbd = { background: '#F1F5F9', border: '1px solid #E2E8F0', borderRadius: '4px', padding: '0 5px', fontSize: '12px', fontWeight: 600 };

/**
 * Step-by-step guide to connect a Google Sheet (via a small Google Apps Script web app).
 * Ends with a live "send test row" check that explains failures in plain words.
 *
 * @param {object}   props
 * @param {function} props.apiRequest  REST helper
 * @param {function} props.onClose     Close the guide
 * @param {function} [props.onDone]    Called with the verified web app address ("Use this address")
 * @param {string}   [props.initialUrl]
 */
export default function GoogleSheetSetup({ apiRequest, onClose, onDone, initialUrl = '' }) {
  const startUrl = URL_OK.test(initialUrl) ? initialUrl : '';
  const [url, setUrl] = useState(startUrl);
  const [copied, setCopied] = useState(false);
  const [copiedUrl, setCopiedUrl] = useState(false);
  const [testing, setTesting] = useState(false);
  const [result, setResult] = useState(null); // { success, message }
  const resultRef = useRef(null);

  // The result appears below the fold of the scrolling body; bring it into view.
  useEffect(() => {
    if (result && resultRef.current) resultRef.current.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }, [result]);

  const copy = async (text, flag) => {
    try {
      await navigator.clipboard.writeText(text);
    } catch (e) {
      const ta = document.createElement('textarea');
      ta.value = text; document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); } catch (err) { /* user can copy from the box below */ }
      document.body.removeChild(ta);
    }
    flag(true);
    setTimeout(() => flag(false), 2000);
  };

  const runTest = async () => {
    setTesting(true);
    setResult(null);
    try {
      const res = await apiRequest('/google-sheet/test', { method: 'POST', body: JSON.stringify({ url: url.trim() }) });
      setResult(res || { success: false, message: 'No answer from the site. Try again.' });
    } catch (err) {
      setResult({ success: false, message: err.message || 'The test could not run. Try again.' });
    } finally {
      setTesting(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4" style={{ background: 'rgba(15,23,42,0.5)', backdropFilter: 'blur(4px)' }}>
      <div className="zappress-modal w-full max-w-2xl p-0 overflow-hidden flex flex-col" style={{ maxHeight: '92vh' }} role="dialog" aria-label="Connect a Google Sheet">
        <div className="flex justify-between items-center px-6 py-4" style={{ borderBottom: '1px solid #E2E8F0' }}>
          <div>
            <h3 className="font-bold text-base" style={{ color: '#0F172A' }}>Connect a Google Sheet</h3>
            <p className="text-xs mt-0.5" style={{ color: '#64748B' }}>About 5 minutes, one time. No coding needed: you copy and paste.</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Close" className="w-8 h-8 rounded-lg flex items-center justify-center cursor-pointer border-0 bg-transparent" style={{ color: '#94A3B8' }}>
            <X className="w-4 h-4" />
          </button>
        </div>

        <div className="px-6 py-5 space-y-5 overflow-y-auto">
          <Step n={1} title="Open the Google Sheet that should receive the data">
            <p>Use an existing sheet, or make a new one.</p>
            <a href="https://sheets.new" target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 font-semibold" style={{ color: '#2563EB' }}>
              Create a new sheet <ExternalLink className="w-3 h-3" />
            </a>
          </Step>

          <Step n={2} title="Open the script editor">
            <p>In the sheet's top menu click <span style={kbd}>Extensions</span> then <span style={kbd}>Apps Script</span>. A new tab opens with a box containing a little code. Select all of it and delete it.</p>
          </Step>

          <Step n={3} title="Paste ZapPress's script">
            <div className="flex items-center gap-2 flex-wrap">
              <button type="button" onClick={() => copy(sheetScript, setCopied)} className="zappress-btn-primary flex items-center gap-1.5 px-3.5 py-1.5 text-sm">
                {copied ? <Check className="w-3.5 h-3.5" /> : <Copy className="w-3.5 h-3.5" />} {copied ? 'Copied!' : 'Copy script'}
              </button>
              <span className="text-xs" style={{ color: '#64748B' }}>Then click in the empty editor, paste (Ctrl+V), and press the Save (disk) icon.</span>
            </div>
            <details className="text-xs" style={{ color: '#64748B' }}>
              <summary className="cursor-pointer font-semibold">Copy button not working? Show the script</summary>
              <textarea readOnly value={sheetScript} onFocus={(e) => e.target.select()} rows={6} className="w-full mt-1.5" style={{ fontFamily: 'monospace', fontSize: '11px' }} />
            </details>
          </Step>

          <Step n={4} title="Publish it as a web app">
            <ol className="list-decimal pl-5 space-y-1">
              <li>Click the blue <span style={kbd}>Deploy</span> button, then <span style={kbd}>New deployment</span>.</li>
              <li>Click the gear icon next to "Select type" and choose <span style={kbd}>Web app</span>.</li>
              <li>Set <strong>Execute as</strong> to <span style={kbd}>Me</span> and <strong>Who has access</strong> to <span style={kbd}>Anyone</span>.</li>
              <li>Click <span style={kbd}>Deploy</span>, then <span style={kbd}>Authorize access</span> and pick your Google account.</li>
              <li>Google shows "Google hasn't verified this app". That is normal because the script is your own. Click <span style={kbd}>Advanced</span>, then <span style={kbd}>Go to … (unsafe)</span>, then <span style={kbd}>Allow</span>.</li>
            </ol>
            <p className="text-xs rounded-lg p-2.5" style={{ background: '#F8FAFC', border: '1px solid #E2E8F0', color: '#64748B' }}>
              Why "Anyone"? It lets your website send rows without logging in. The script can only <em>add rows</em>; nobody can read your sheet through it.
            </p>
          </Step>

          <Step n={5} title="Paste the web app address here and test it">
            <p>Google now shows a <strong>Web app URL</strong> that ends with <code>/exec</code>. Copy it and paste it below.</p>
            <input
              type="url"
              value={url}
              onChange={(e) => { setUrl(e.target.value); setResult(null); }}
              placeholder="https://script.google.com/macros/s/…/exec"
              aria-label="Web app URL"
              className="w-full"
              style={{ fontFamily: 'monospace', fontSize: '12px' }}
            />
            <div className="flex items-center gap-2 flex-wrap pt-1">
              <button type="button" onClick={runTest} disabled={testing || !url.trim()} className="zappress-btn-primary flex items-center gap-1.5 px-3.5 py-1.5 text-sm disabled:opacity-50">
                {testing ? <RefreshCw className="w-3.5 h-3.5 animate-spin" /> : null} {testing ? 'Testing…' : 'Send test row'}
              </button>
              <span className="text-xs" style={{ color: '#64748B' }}>Adds one row marked "ZapPress test" to your sheet. Delete it afterwards.</span>
            </div>

            {result && (
              <div
                role="status"
                ref={resultRef}
                className="rounded-lg p-3 flex gap-2 items-start text-sm"
                style={result.success
                  ? { background: '#F0FDF4', border: '1px solid #BBF7D0', color: '#15803D' }
                  : { background: '#FEF2F2', border: '1px solid #FECACA', color: '#991B1B' }}
              >
                {result.success ? <CheckCircle className="w-4 h-4 shrink-0 mt-0.5" /> : <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />}
                <span>{result.message}</span>
              </div>
            )}
          </Step>
        </div>

        <div className="flex justify-end gap-2.5 px-6 py-4" style={{ borderTop: '1px solid #E2E8F0', background: '#F8FAFC' }}>
          <button type="button" onClick={onClose} className="zappress-btn-secondary px-4 py-2 text-sm">{result?.success ? 'Close' : 'Cancel'}</button>
          {result?.success && onDone && (
            <button type="button" onClick={() => { onDone(url.trim()); onClose(); }} className="zappress-btn-primary px-4 py-2 text-sm">Use this address</button>
          )}
          {result?.success && !onDone && (
            <button type="button" onClick={() => copy(url.trim(), setCopiedUrl)} className="zappress-btn-primary px-4 py-2 text-sm">{copiedUrl ? 'Copied!' : 'Copy address'}</button>
          )}
        </div>
      </div>
    </div>
  );
}
