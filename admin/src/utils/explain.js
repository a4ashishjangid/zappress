// Turns raw execution-log data into plain-language explanations.

const RETRYABLE = ['api_call', 'openai_ai_action', 'send_email'];

const label = (type) => (type || 'step').replace(/_/g, ' ');

function host(url) {
  try { return new URL(url).host; } catch (e) { return url || 'the service'; }
}

function httpHint(code, what = 'the service') {
  if (code === 401 || code === 403) return `${what} rejected the credentials. Check the key or token under API Credentials (use "Test connection"), and that the account has permission for this action.`;
  if (code === 404) return `${what} could not find that address. Check the URL, and any ID inside it, for typos.`;
  if (code === 400 || code === 422) return `${what} did not accept the data that was sent. Open the request below and check the body fields are filled in correctly.`;
  if (code === 429) return `${what} says too many requests were sent. Wait a while, or run the workflow less often.`;
  if (code >= 500) return `${what} is having problems on its side. This is usually temporary, so a retry often succeeds.`;
  return '';
}

function networkHint(err) {
  const e = String(err || '');
  if (/could not resolve host|cURL error 6/i.test(e)) return 'The server name in the URL could not be found. Check the URL for typos.';
  if (/timed out|cURL error 28/i.test(e)) return 'The service took too long to answer. It may be slow or down; try again later.';
  if (/ssl|certificate|cURL error 60/i.test(e)) return 'A secure (HTTPS) connection could not be verified. Check the URL uses the right domain.';
  if (/valid URL was not provided/i.test(e)) return 'The URL was rejected. Check it is complete and starts with https://. Addresses on this server\'s own network (localhost, 192.168.x.x) are blocked for safety.';
  return '';
}

// One log step -> { tone: ok | fail | stop | skip, headline, hint }
export function explainStep(step) {
  const type = step.type;
  const failed = step.status === 'failed';

  if (step.status === 'ignored') {
    return { tone: 'skip', headline: `Skipped an unknown step type (${label(type)}).`, hint: 'This step is not supported by this version of ZapPress.' };
  }

  switch (type) {
    case 'condition':
      if (step.status === 'passed') return { tone: 'ok', headline: 'Condition was met, so the workflow continued.', hint: '' };
      return {
        tone: 'stop',
        headline: 'Stopped here because the condition was not met.',
        hint: 'This is normal, not an error. The remaining steps only run when the condition is true.',
      };

    case 'api_call': {
      const code = step.response?.code;
      const where = host(step.request?.url);
      if (!failed) return { tone: 'ok', headline: `Called ${where} (${step.request?.method || 'GET'}) and it answered HTTP ${code}.`, hint: '' };
      if (/Google Apps Script error/i.test(step.error || '')) {
        const msg = String(step.error).replace(/^.*Google Apps Script error:\s*/i, '');
        const hint = /function not found/i.test(msg)
          ? 'Your Google script has no doPost function, or the web app was not re-deployed after you changed it. In Apps Script use Deploy > Manage deployments > Edit > New version > Deploy.'
          : /permission|authoriz|access/i.test(msg)
            ? 'Deploy the web app with "Execute as: Me" and "Who has access: Anyone", and authorize it once.'
            : 'Open the script in Google Apps Script (Executions page) to see the exact failure.';
        return { tone: 'fail', headline: `Google rejected the data: ${msg}`, hint };
      }
      if (code) return { tone: 'fail', headline: `${where} answered with an error (HTTP ${code}).`, hint: httpHint(code, where) };
      return { tone: 'fail', headline: `Could not reach ${where}.`, hint: networkHint(step.error) || step.error || '' };
    }

    case 'openai_ai_action': {
      if (!failed) return { tone: 'ok', headline: `OpenAI generated the ${step.task || 'text'} result.`, hint: '' };
      const err = String(step.error || '');
      let hint = 'Open the step details for the exact message from OpenAI.';
      if (/Missing valid OpenAI/i.test(err)) hint = 'Pick an OpenAI credential in this step (add one under API Credentials first).';
      else if (/status 401|incorrect api key/i.test(err)) hint = 'OpenAI rejected the API key. Re-check it under API Credentials.';
      else if (/status 429|quota|rate limit/i.test(err)) hint = 'OpenAI reports the account is out of credit or sending too many requests.';
      else if (/status 5\d\d/i.test(err)) hint = 'OpenAI is having problems on its side; a retry often succeeds.';
      return { tone: 'fail', headline: 'The OpenAI step failed.', hint: `${hint}${err ? ' (' + err + ')' : ''}` };
    }

    case 'send_email':
      if (!failed) return { tone: 'ok', headline: `Sent an email to ${step.to}.`, hint: '' };
      return {
        tone: 'fail',
        headline: `WordPress could not send the email to ${step.to || 'the recipient'}.`,
        hint: 'This usually means the site is not set up to send mail. Installing an SMTP plugin normally fixes it. Also check the recipient address is valid.',
      };

    case 'create_post':
      if (!failed) return { tone: 'ok', headline: `Created a post (ID ${step.post_id}).`, hint: '' };
      return { tone: 'fail', headline: 'Could not create the post.', hint: step.error || 'Check the title and post type.' };

    case 'response_mapping':
      if (!failed) return { tone: 'ok', headline: `Saved a value to "${step.destination_key}" (${label(step.destination_type)} #${step.target_id}).`, hint: '' };
      return {
        tone: 'fail',
        headline: `Could not save the value to "${step.destination_key || 'the chosen field'}".`,
        hint: 'Check the field name is filled in and is not a protected WordPress field, and that the Target ID points at a real post or user.',
      };

    default:
      return failed
        ? { tone: 'fail', headline: `The ${label(type)} step failed.`, hint: step.error || '' }
        : { tone: 'ok', headline: `The ${label(type)} step completed.`, hint: '' };
  }
}

// Whole run -> 'success' | 'failed' | 'stopped'  (stopped = a condition ended it normally)
export function logOutcome(log) {
  if (log.status !== 'success') return 'failed';
  const steps = log.request_response_data || [];
  return steps.some((s) => s.type === 'condition' && s.status === 'failed') ? 'stopped' : 'success';
}

// Whole run -> { outcome, headline, hint, retryNote }
export function explainLog(log) {
  const steps = Array.isArray(log.request_response_data) ? log.request_response_data : [];
  const outcome = logOutcome(log);

  if (outcome === 'failed') {
    const failed = steps.find((s) => s.status === 'failed');
    if (failed) {
      const e = explainStep(failed);
      const retry = RETRYABLE.includes(failed.type)
        ? 'ZapPress retries this kind of failure automatically (see Settings for how often).'
        : 'This kind of failure is not retried automatically, because it would fail the same way again.';
      return { outcome, headline: e.headline, hint: e.hint, retryNote: retry };
    }
    return { outcome, headline: log.error_message || 'The run failed.', hint: '', retryNote: '' };
  }

  if (outcome === 'stopped') {
    const e = explainStep(steps.find((s) => s.type === 'condition' && s.status === 'failed'));
    return { outcome, headline: e.headline, hint: e.hint, retryNote: '' };
  }

  const n = steps.length;
  return { outcome, headline: n ? `All ${n} step${n === 1 ? '' : 's'} completed.` : 'Completed (the workflow had no steps).', hint: '', retryNote: '' };
}
