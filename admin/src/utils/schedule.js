// Helpers for the visual schedule picker. Time-of-day schedules are stored as a cron
// expression (what the scheduler runs) plus a small `schedule` object (what the picker edits).

export const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

export const pad = (n) => String(n).padStart(2, '0');

export function formatTime(hour, minute) {
  const h12 = hour % 12 === 0 ? 12 : hour % 12;
  return `${h12}:${pad(minute)} ${hour < 12 ? 'AM' : 'PM'}`;
}

const ordinal = (n) => {
  const s = ['th', 'st', 'nd', 'rd'];
  const v = n % 100;
  return n + (s[(v - 20) % 10] || s[v] || s[0]);
};

export function defaultSchedule(type) {
  return { type, hour: 9, minute: 0, weekday: 1, day: 1 };
}

export function buildCron(s) {
  const base = `${s.minute} ${s.hour}`;
  if (s.type === 'weekly') return `${base} * * ${s.weekday}`;
  if (s.type === 'monthly') return `${base} ${s.day} * *`;
  return `${base} * * *`;
}

const LEGACY = {
  every_minute: 'Every minute',
  every_5_minutes: 'Every 5 minutes',
  hourly: 'Every hour',
  daily: 'Every 24 hours',
  weekly: 'Every 7 days',
  monthly: 'Every 30 days',
};

const SUPPORTED_INTERVALS = new Set([
  'every_minute',
  'every_5_minutes',
  'hourly',
  'daily',
  'weekly',
  'monthly',
  'custom',
]);

const MONTH_NAMES = { jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6, jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12 };
const DAY_NAMES = { sun: 0, mon: 1, tue: 2, wed: 3, thu: 4, fri: 5, sat: 6 };

function isValidCronField(field, min, max, names = null) {
  if (!field) return false;
  const toInt = (token) => {
    const lower = String(token).toLowerCase();
    if (names && Object.prototype.hasOwnProperty.call(names, lower)) return names[lower];
    return /^\d+$/.test(lower) ? parseInt(lower, 10) : null;
  };

  for (const rawPart of String(field).split(',')) {
    if (!rawPart) return false;
    let part = rawPart;
    if (part.includes('/')) {
      const segments = part.split('/');
      if (segments.length !== 2) return false;
      const [base, stepRaw] = segments;
      if (!base || !/^\d+$/.test(stepRaw) || parseInt(stepRaw, 10) < 1) return false;
      part = base;
    }
    if (part === '*') continue;
    if (part.includes('-')) {
      const bounds = part.split('-');
      if (bounds.length !== 2) return false;
      const lo = toInt(bounds[0]);
      const hi = toInt(bounds[1]);
      if (lo === null || hi === null || lo < min || hi > max || lo > hi) return false;
    } else {
      const val = toInt(part);
      if (val === null || val < min || val > max) return false;
    }
  }
  return true;
}

export function validateScheduleConfig(cfg) {
  const c = cfg || {};
  const interval = c.interval ? String(c.interval) : 'hourly';
  if (!SUPPORTED_INTERVALS.has(interval)) {
    return `Unsupported schedule interval "${interval}".`;
  }
  if (interval !== 'custom') return '';

  const expr = String(c.cron_expression || '').trim();
  if (!expr) {
    return 'The cron expression needs five parts (minute hour day month weekday), or pick a simpler schedule.';
  }
  const parts = expr.split(/\s+/);
  if (parts.length !== 5) {
    return 'Cron expression must have exactly five fields (minute hour day month weekday).';
  }
  const specs = [
    ['minute', parts[0], 0, 59, null],
    ['hour', parts[1], 0, 23, null],
    ['day of month', parts[2], 1, 31, null],
    ['month', parts[3], 1, 12, MONTH_NAMES],
    ['day of week', parts[4], 0, 7, DAY_NAMES],
  ];
  for (const [label, field, min, max, names] of specs) {
    if (!isValidCronField(field, min, max, names)) {
      return `Invalid ${label} field "${field}" in cron expression.`;
    }
  }
  if (c.schedule && typeof c.schedule === 'object') {
    const s = c.schedule;
    if (!['daily', 'weekly', 'monthly'].includes(s.type)) {
      return 'Schedule type must be daily, weekly, or monthly.';
    }
    const hour = Number(s.hour);
    const minute = Number(s.minute);
    if (!Number.isInteger(hour) || hour < 0 || hour > 23) return 'Schedule hour must be between 0 and 23.';
    if (!Number.isInteger(minute) || minute < 0 || minute > 59) return 'Schedule minute must be between 0 and 59.';
    if (s.type === 'weekly' && (!Number.isInteger(Number(s.weekday)) || Number(s.weekday) < 0 || Number(s.weekday) > 6)) {
      return 'Schedule weekday must be between 0 and 6.';
    }
    if (s.type === 'monthly' && (!Number.isInteger(Number(s.day)) || Number(s.day) < 1 || Number(s.day) > 28)) {
      return 'Schedule day must be between 1 and 28.';
    }
    if (expr.replace(/\s+/g, ' ') !== buildCron(s)) {
      return 'Schedule settings do not match the cron expression.';
    }
  }
  return '';
}

// Plain-English description of a scheduler trigger_config.
export function describeSchedule(cfg) {
  const c = cfg || {};
  if (c.interval === 'custom') {
    const s = c.schedule;
    if (s) {
      const t = formatTime(s.hour, s.minute);
      if (s.type === 'weekly') return `Every ${WEEKDAYS[s.weekday]} at ${t}`;
      if (s.type === 'monthly') return `On the ${ordinal(s.day)} of every month at ${t}`;
      return `Every day at ${t}`;
    }
    return c.cron_expression ? `Cron: ${c.cron_expression}` : 'Custom schedule (not set)';
  }
  return LEGACY[c.interval || 'hourly'] || 'Every hour';
}
