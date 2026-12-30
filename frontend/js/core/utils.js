// Small shared helpers: escaping, formatting, status presentation.

export function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[c]));
}

export function formatMoney(value) {
  if (value === null || value === undefined || value === '') return '—';
  const n = Number(value);
  if (!Number.isFinite(n)) return '—';
  return `ETB ${n.toLocaleString('en-ET', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export function formatDate(value) {
  if (!value) return '—';
  const d = new Date(String(value).replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return String(value);
  return d.toLocaleDateString('en-ET', { year: 'numeric', month: 'short', day: 'numeric' });
}

export function formatDateTime(value) {
  if (!value) return '—';
  const d = new Date(String(value).replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return String(value);
  return d.toLocaleString('en-ET', { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export function formatTime(value) {
  if (!value) return '—';
  const parts = String(value).split(':');
  if (parts.length < 2) return String(value);
  let h = Number(parts[0]);
  const m = parts[1];
  const ampm = h >= 12 ? 'PM' : 'AM';
  h = h % 12 || 12;
  return `${h}:${m} ${ampm}`;
}

const STATUS_META = {
  // appointment statuses
  PENDING: { label: 'Pending', cls: 'badge-warning' },
  CONFIRMED: { label: 'Confirmed', cls: 'badge-info' },
  RESCHEDULE_REQUESTED: { label: 'Reschedule Requested', cls: 'badge-secondary' },
  REJECTED: { label: 'Rejected', cls: 'badge-danger' },
  CANCELLED: { label: 'Cancelled', cls: 'badge-neutral' },
  COMPLETED: { label: 'Completed', cls: 'badge-success' },
  NO_SHOW: { label: 'No Show', cls: 'badge-danger' },
  // order & delivery statuses
  pending: { label: 'Pending', cls: 'badge-warning' },
  confirmed: { label: 'Confirmed', cls: 'badge-info' },
  in_progress: { label: 'In Production', cls: 'badge-secondary' },
  completed: { label: 'Completed', cls: 'badge-success' },
  cancelled: { label: 'Cancelled', cls: 'badge-neutral' },
  scheduled: { label: 'Scheduled', cls: 'badge-info' },
  delivered: { label: 'Delivered', cls: 'badge-success' },
  // payment statuses
  APPROVED: { label: 'Approved', cls: 'badge-success' },
  PAID: { label: 'Paid', cls: 'badge-success' },
  PARTIALLY_PAID: { label: 'Partially Paid', cls: 'badge-warning' },
  UNPAID: { label: 'Unpaid', cls: 'badge-warning' },
  UNPRICED: { label: 'Unpriced', cls: 'badge-neutral' },
  // account status
  ACTIVE: { label: 'Active', cls: 'badge-success' },
  INACTIVE: { label: 'Inactive', cls: 'badge-neutral' },
};

export function statusBadge(status) {
  const key = String(status ?? '').toUpperCase();
  const meta = STATUS_META[key] || STATUS_META[String(status ?? '').toLowerCase()] || null;
  const label = meta?.label ?? String(status ?? 'Unknown').replace(/_/g, ' ');
  const cls = meta?.cls ?? 'badge-neutral';
  const span = document.createElement('span');
  span.className = `badge ${cls}`;
  span.textContent = label;
  return span;
}

export function statusLabel(status) {
  const key = String(status ?? '').toUpperCase();
  const meta = STATUS_META[key] || STATUS_META[String(status ?? '').toLowerCase()];
  return meta?.label ?? String(status ?? 'Unknown').replace(/_/g, ' ');
}

export function initials(name = '') {
  return String(name).trim().split(/\s+/).map((w) => w[0]).join('').slice(0, 2).toUpperCase() || '?';
}

export function todayLocalISO() {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export function isTerminalAppointment(status) {
  return ['COMPLETED', 'CANCELLED', 'NO_SHOW', 'REJECTED'].includes(String(status || '').toUpperCase());
}
