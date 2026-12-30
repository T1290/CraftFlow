// CraftFlow — Manager ("Arch-Mage") dashboard shell.
// Sections: overview, orders, appointments, workers, tasks, inventory,
// services, payments, deliveries, reports, customers, audit, profile.

import { initShell } from './shell-base.js';
import { apiRequest } from '../core/api-client.js';
import { VERIFIED_ENDPOINTS } from '../core/endpoints.js';
import { renderProfileEdit } from '../ui/profile-edit.js';
import {
  escapeHtml, formatMoney, formatDate, formatTime, formatDateTime,
  statusBadge, statusLabel, todayLocalISO,
} from '../core/utils.js';
import { openModal, confirmAction, toast } from '../ui/overlays.js';
import { clearFormErrors, showFormError, showFormMessage, withButtonLoading } from '../ui/form-feedback.js';
import { purposeSuggestionsForService } from '../core/service-purposes.js';

const SECTIONS = {
  overview: { title: 'Overview', subtitle: 'Live workshop operations and summaries' },
  orders: { title: 'Orders', subtitle: 'Review, price and progress custom orders' },
  appointments: { title: 'Appointments', subtitle: 'Approve, schedule and manage appointments' },
  workers: { title: 'Workers', subtitle: 'Manage workshop staff accounts' },
  tasks: { title: 'Tasks', subtitle: 'Production task management' },
  inventory: { title: 'Inventory', subtitle: 'Materials and stock levels' },
  services: { title: 'Services', subtitle: 'Manage bookable workshop services' },
  payments: { title: 'Payments', subtitle: 'Verify submissions and record payments' },
  deliveries: { title: 'Deliveries', subtitle: 'Delivery tracking' },
  reports: { title: 'Reports', subtitle: 'Workshop performance reporting' },
  customers: { title: 'Customers', subtitle: 'Registered customers and activity' },
  audit: { title: 'Audit Logs', subtitle: 'System activity history' },
  profile: { title: 'Profile', subtitle: 'Your manager account' },
};

const shell = await initShell({ role: 'MANAGER', sections: SECTIONS, onRefresh: loadAll });
if (!shell) throw new Error('unauthenticated');

const { user, showBanner, hideBanner } = shell;
const $ = (id) => document.getElementById(id);

let services = [];
let servicesMap = {};
let workers = [];
let appointments = [];
let orders = [];
let payments = [];
let dashData = {};

function el(tag, cls, text) {
  const n = document.createElement(tag);
  if (cls) n.className = cls;
  if (text !== undefined) n.textContent = text;
  return n;
}

function emptyRow(tbody, colspan, text) {
  tbody.replaceChildren();
  const tr = el('tr');
  const td = el('td', 'muted', text);
  td.colSpan = colspan; td.style.textAlign = 'center'; td.style.padding = '28px 14px';
  tr.appendChild(td); tbody.appendChild(tr);
}

function errorRow(tbody, colspan, text) {
  emptyRow(tbody, colspan, text);
}

/* ==============================
   Loaders
   ============================== */

async function loadDashboard() {
  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.dashboard.manager);
    dashData = res.data || {};
    const stats = dashData.appointment_stats || {};
    const orderStats = dashData.order_stats || {};
    const userStats = dashData.user_stats || {};
    const set = (id, v) => { const n = $(id); if (n) n.textContent = String(v); };
    set('kpi-appointments', (Number(stats.pending) || 0) + (Number(stats.confirmed) || 0));
    set('kpi-pending-appts', stats.pending ?? 0);
    set('kpi-orders-total', orderStats.total ?? 0);
    set('kpi-orders-pending', orderStats.pending ?? 0);
    set('kpi-orders-progress', orderStats.in_progress ?? 0);
    set('kpi-orders-done', orderStats.completed ?? 0);
    set('kpi-customers', userStats.customers ?? 0);
    set('kpi-workers', userStats.workers ?? 0);
    renderTodayAppointments(dashData.today_appointments || []);
    renderPendingRequests(dashData.pending_requests || []);
    renderLowStock(dashData.low_stock_alerts || []);
  } catch (err) {
    showBanner(err?.message || 'Unable to load manager dashboard.', true);
  }
}

function renderTodayAppointments(list) {
  const wrap = $('today-appointments');
  if (!wrap) return;
  wrap.replaceChildren();
  if (!list.length) { wrap.appendChild(el('p', 'muted small', 'No appointments scheduled today.')); return; }
  const tbl = el('table', 'data-table');
  tbl.innerHTML = '<thead><tr><th>Time</th><th>Customer</th><th>Service</th><th>Status</th></tr></thead>';
  const tb = document.createElement('tbody');
  list.forEach((a) => {
    const tr = document.createElement('tr');
    [`${formatTime(a.start_time)}–${formatTime(a.end_time)}`, a.customer_name || `#${a.customer_id}`, a.service_name || serviceName(a.service_id), statusBadge(a.status)]
      .forEach((c) => { const td = document.createElement('td'); if (c instanceof Node) td.appendChild(c); else td.textContent = c; tr.appendChild(td); });
    tb.appendChild(tr);
  });
  tbl.appendChild(tb); wrap.appendChild(tbl);
}

function renderPendingRequests(list) {
  const wrap = $('pending-requests');
  if (!wrap) return;
  wrap.replaceChildren();
  if (!list.length) { wrap.appendChild(el('p', 'muted small', 'No pending appointment requests.')); return; }
  list.slice(0, 6).forEach((a) => {
    const card = el('div', 'card card-pad');
    card.style.padding = '14px 16px';
    card.style.marginBottom = '10px';
    card.append(
      el('div', null, `${a.customer_name || `Customer #${a.customer_id}`} — ${a.service_name || serviceName(a.service_id)}`),
      el('div', 'small muted mt-2', `${formatDate(a.appointment_date)} · ${formatTime(a.start_time)} · ${a.purpose || ''}`),
    );
    const badgeWrap = el('div', 'mt-2'); badgeWrap.appendChild(statusBadge(a.status));
    card.appendChild(badgeWrap);
    wrap.appendChild(card);
  });
  if (list.length > 6) wrap.appendChild(el('p', 'small faint', `+${list.length - 6} more in Appointments`));
}

function renderLowStock(list) {
  const wrap = $('low-stock-alerts');
  if (!wrap) return;
  wrap.replaceChildren();
  if (!list.length) { wrap.appendChild(el('p', 'muted small', 'All materials are above minimum stock.')); return; }
  list.forEach((m) => {
    const card = el('div', 'card card-pad');
    card.style.padding = '12px 16px';
    card.style.marginBottom = '10px';
    card.style.borderLeft = '3px solid var(--color-danger)';
    card.append(
      el('div', null, m.material_name || `Material #${m.material_id}`),
      el('div', 'small muted mt-2', `Available: ${m.quantity_available} ${m.unit || ''} · Minimum: ${m.minimum_stock_level}`),
    );
    wrap.appendChild(card);
  });
}

async function loadServices() {
  try {
    const res = await apiRequest(`${VERIFIED_ENDPOINTS.services.list}?include_inactive=true`);
    services = Array.isArray(res.data) ? res.data : [];
    servicesMap = Object.fromEntries(services.map((s) => [s.id, s.service_name || s.name || `Service #${s.id}`]));
    renderServicesTable();
  } catch (err) {
    errorRow($('services-tbody'), 6, err?.message || 'Unable to load services.');
  }
}
function serviceName(id) { return servicesMap[id] || `Service #${id}`; }

async function loadWorkers() {
  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.workers.list);
    workers = Array.isArray(res.data) ? res.data : [];
    renderWorkersTable();
    refreshWorkerFilterOptions();
  } catch (err) {
    errorRow($('workers-tbody'), 7, err?.message || 'Unable to load workers.');
  }
}

// The tasks toolbar is built before workers finish loading — repopulate it.
function refreshWorkerFilterOptions() {
  const sel = $('tasks-worker');
  if (!sel) return;
  const current = sel.value;
  sel.innerHTML = '<option value="">All workers</option>' +
    workers.filter((w) => w.account_status === 'ACTIVE')
      .map((w) => `<option value="${w.user_id}">${escapeHtml(w.full_name || w.username)}</option>`).join('');
  sel.value = current;
}

async function loadAppointments() {
  try {
    const params = {};
    const st = $('appointments-status')?.value;
    const dt = $('appointments-date')?.value;
    if (st) params.status = st;
    if (dt) params.date = dt;
    const res = await apiRequest(VERIFIED_ENDPOINTS.appointments.list, { params });
    const data = res.data;
    appointments = Array.isArray(data) ? data : (data?.appointments || []);
    renderAppointmentsTable();
  } catch (err) {
    errorRow($('appointments-tbody'), 9, err?.message || 'Unable to load appointments.');
  }
}

async function loadOrders() {
  try {
    const params = {};
    const st = $('orders-status')?.value;
    if (st) params.status = st;
    const res = await apiRequest(VERIFIED_ENDPOINTS.orders.list, { params });
    const data = res.data;
    orders = Array.isArray(data) ? data : (data?.orders || []);
    renderOrdersTable();
  } catch (err) {
    errorRow($('orders-tbody'), 8, err?.message || 'Unable to load orders.');
  }
}

async function loadPayments() {
  try {
    const params = {};
    const st = $('payments-status')?.value;
    if (st) params.status = st;
    const res = await apiRequest(VERIFIED_ENDPOINTS.payments.list, { params });
    const data = res.data;
    payments = Array.isArray(data) ? data : (data?.submissions || []);
    renderPaymentsTable();
    renderPaymentOrderOptions();
  } catch (err) {
    errorRow($('payments-tbody'), 9, err?.message || 'Unable to load payments.');
  }
}

async function loadAll() {
  hideBanner();
  await Promise.allSettled([
    loadDashboard(), loadServices(), loadWorkers(), loadAppointments(),
    loadOrders(), loadPayments(), loadTasks(), loadInventory(),
    loadDeliveries(), loadReports(), loadAuditLogs(), loadCustomers(),
  ]);
}

/* ==============================
   Appointments table + actions
   ============================== */

const APPT_ACTIONS = {
  PENDING: ['approve', 'reject', 'reschedule', 'assign', 'cancel'],
  CONFIRMED: ['reschedule', 'assign', 'complete', 'noShow', 'cancel'],
  RESCHEDULE_REQUESTED: ['reschedule', 'assign', 'cancel'],
};

function workerOptions(selectedId = '') {
  const active = workers.filter((w) => w.account_status === 'ACTIVE');
  return active.map((w) =>
    `<option value="${w.user_id}" ${Number(selectedId) === Number(w.user_id) ? 'selected' : ''}>${escapeHtml(w.full_name || w.username)} (#${w.user_id})</option>`
  ).join('');
}

function renderAppointmentsTable() {
  const tbody = $('appointments-tbody');
  tbody.replaceChildren();
  if (!appointments.length) { emptyRow(tbody, 10, 'No appointments found.'); return; }

  appointments.forEach((a) => {
    const tr = document.createElement('tr');
    const workerName = a.assigned_user_id
      ? (workers.find((w) => Number(w.user_id) === Number(a.assigned_user_id))?.full_name || `Worker #${a.assigned_user_id}`)
      : '—';
    [
      `#${a.id}`,
      `${formatDate(a.appointment_date)} ${formatTime(a.start_time)}`,
      a.customer_name || `Customer #${a.customer_id}`,
      serviceName(a.service_id),
      `${formatTime(a.start_time)}–${formatTime(a.end_time)}`,
      a.purpose || '—',
      statusBadge(a.status),
      workerName,
    ].forEach((c) => {
      const td = document.createElement('td');
      if (c instanceof Node) td.appendChild(c); else td.textContent = c;
      tr.appendChild(td);
    });

    const actions = document.createElement('td');
    actions.style.whiteSpace = 'nowrap';

    const viewBtn = el('button', 'btn btn-secondary btn-sm', 'View');
    viewBtn.type = 'button';
    viewBtn.addEventListener('click', () => showAppointmentDetails(a));
    actions.appendChild(viewBtn);

    const allowed = APPT_ACTIONS[String(a.status || '').toUpperCase()] || [];
    if (allowed.includes('approve')) {
      const b = el('button', 'btn btn-success btn-sm', 'Approve');
      b.type = 'button';
      b.addEventListener('click', () => appointmentActionModal(a, 'approve'));
      actions.appendChild(b);
    }
    if (allowed.includes('complete')) {
      const b = el('button', 'btn btn-primary btn-sm', 'Complete');
      b.type = 'button';
      b.addEventListener('click', () => appointmentActionModal(a, 'complete'));
      actions.appendChild(b);
    }
    if (allowed.length > 2 || (allowed.length && !['approve', 'complete'].some((x) => allowed.includes(x)))) {
      const more = el('button', 'btn btn-ghost btn-sm', 'More');
      more.type = 'button';
      more.addEventListener('click', () => appointmentActionModal(a, 'menu'));
      actions.appendChild(more);
    } else if (allowed.length) {
      const more = el('button', 'btn btn-ghost btn-sm', 'More');
      more.type = 'button';
      more.addEventListener('click', () => appointmentActionModal(a, 'menu'));
      actions.appendChild(more);
    }
    tr.appendChild(actions);
    tbody.appendChild(tr);
  });
}

function appointmentActionModal(a, mode) {
  const st = String(a.status || '').toUpperCase();
  const allowed = APPT_ACTIONS[st] || [];

  if (mode === 'menu') {
    const items = [
      { key: 'reschedule', label: 'Reschedule', show: allowed.includes('reschedule') },
      { key: 'assign', label: 'Assign Worker', show: allowed.includes('assign') },
      { key: 'reject', label: 'Reject', show: allowed.includes('reject'), danger: true },
      { key: 'noShow', label: 'Mark No-Show', show: allowed.includes('noShow'), danger: true },
      { key: 'cancel', label: 'Cancel Appointment', show: allowed.includes('cancel'), danger: true },
      { key: 'history', label: 'Status History', show: true },
    ].filter((i) => i.show);

    const body = el('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:8px;';
    items.forEach((item) => {
      const b = el('button', `btn ${item.danger ? 'btn-danger' : 'btn-secondary'} btn-block`, item.label);
      b.type = 'button';
      b.addEventListener('click', () => {
        modalRef.close();
        if (item.key === 'history') showAppointmentHistory(a);
        else runAppointmentAction(a, item.key);
      });
      body.appendChild(b);
    });
    var modalRef = openModal({ title: `Appointment #${a.id} — Actions`, sub: `${serviceName(a.service_id)} · ${statusLabel(a.status)}`, body });
    return;
  }

  runAppointmentAction(a, mode);
}

async function runAppointmentAction(a, action) {
  const id = a.id;
  try {
    switch (action) {
      case 'approve': {
        const { close } = reasonModal('Approve Appointment', 'Manager notes (optional):', 'Approve', async (reason) => {
          await apiRequest(VERIFIED_ENDPOINTS.appointments.approve(id), { method: 'PUT', body: { reason } });
        });
        close._done = true;
        break;
      }
      case 'reject': {
        reasonModal('Reject Appointment', 'Rejection reason (required):', 'Reject', async (reason) => {
          if (!reason.trim()) throw new Error('Rejection reason is required.');
          await apiRequest(VERIFIED_ENDPOINTS.appointments.reject(id), { method: 'PUT', body: { reason } });
        }, true);
        break;
      }
      case 'complete': {
        const ok = await confirmAction({
          title: 'Complete Appointment',
          message: `Mark appointment #${id} as completed?`,
          confirmLabel: 'Mark Completed',
        });
        if (!ok) return;
        await apiRequest(VERIFIED_ENDPOINTS.appointments.complete(id), { method: 'PUT' });
        toast('Appointment marked completed.', 'success');
        break;
      }
      case 'noShow': {
        const ok = await confirmAction({
          title: 'Record No-Show',
          message: `Record customer no-show for appointment #${id}?`,
          confirmLabel: 'Record No-Show', danger: true,
        });
        if (!ok) return;
        await apiRequest(VERIFIED_ENDPOINTS.appointments.noShow(id), { method: 'PUT' });
        toast('No-show recorded.', 'success');
        break;
      }
      case 'cancel': {
        const ok = await confirmAction({
          title: 'Cancel Appointment',
          message: `Cancel appointment #${id}? The record is preserved with status CANCELLED.`,
          confirmLabel: 'Cancel Appointment', danger: true,
        });
        if (!ok) return;
        await apiRequest(VERIFIED_ENDPOINTS.appointments.cancel(id), { method: 'PUT', body: { reason: 'Cancelled by manager' } });
        toast('Appointment cancelled.', 'success');
        break;
      }
      case 'reschedule': openRescheduleModal(a); return;
      case 'assign': openAssignModal(a); return;
      default: return;
    }
    await Promise.all([loadAppointments(), loadDashboard()]);
  } catch (err) {
    toast(err?.message || `Unable to ${action} appointment.`, 'error');
  }
}

function reasonModal(title, label, confirmText, onSubmit, required = false) {
  const body = document.createElement('div');
  body.innerHTML = `<div class="field"><label for="action-reason">${escapeHtml(label)}</label><textarea class="input" id="action-reason" rows="3" ${required ? 'required' : ''}></textarea></div>`;
  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  footer.innerHTML = `<button type="button" class="btn btn-secondary" data-close>Back</button>`;
  const okBtn = el('button', 'btn btn-primary', confirmText);
  okBtn.type = 'button';
  footer.appendChild(okBtn);

  const { close } = openModal({ title, body, footer });
  okBtn.addEventListener('click', async () => {
    okBtn.disabled = true;
    try {
      await onSubmit(body.querySelector('#action-reason').value || '');
      close();
      toast(`${title} completed.`, 'success');
      await Promise.all([loadAppointments(), loadDashboard()]);
    } catch (err) {
      toast(err?.message || 'Action failed.', 'error');
      okBtn.disabled = false;
    }
  });
  return { close };
}

function openRescheduleModal(a) {
  const body = document.createElement('form');
  body.innerHTML = `
    <div class="form-row">
      <div class="field"><label>New Date</label><input class="input" type="date" id="mres-date" required /></div>
      <div class="field"><label>Start Time</label><input class="input" type="time" id="mres-start" required /></div>
    </div>
    <div class="field"><label>End Time</label><input class="input" type="time" id="mres-end" required /></div>`;
  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  footer.innerHTML = `<button type="button" class="btn btn-secondary" data-close>Cancel</button><button type="submit" class="btn btn-primary">Reschedule</button>`;
  const { close } = openModal({ title: `Reschedule Appointment #${a.id}`, body, footer });
  body.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      await apiRequest(VERIFIED_ENDPOINTS.appointments.reschedule(a.id), {
        method: 'PUT',
        body: {
          appointment_date: $('mres-date').value,
          start_time: `${$('mres-start').value}:00`,
          end_time: `${$('mres-end').value}:00`,
        },
      });
      close(); toast('Appointment rescheduled.', 'success');
      await Promise.all([loadAppointments(), loadDashboard()]);
    } catch (err) { toast(err?.message || 'Reschedule failed.', 'error'); }
  });
}

function openAssignModal(a) {
  const active = workers.filter((w) => w.account_status === 'ACTIVE');
  if (!active.length) {
    toast('No active workers available. Add a worker first.', 'warning');
    return;
  }
  const body = document.createElement('div');
  body.innerHTML = `
    <div class="field"><label for="assign-worker">Assign Worker</label>
      <select class="input" id="assign-worker">${workerOptions(a.assigned_user_id)}</select>
    </div>`;
  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  footer.innerHTML = `<button type="button" class="btn btn-secondary" data-close>Cancel</button>`;
  const okBtn = el('button', 'btn btn-primary', 'Assign');
  okBtn.type = 'button'; footer.appendChild(okBtn);
  const { close } = openModal({ title: `Assign Worker — Appointment #${a.id}`, body, footer });
  okBtn.addEventListener('click', async () => {
    okBtn.disabled = true;
    try {
      await apiRequest(VERIFIED_ENDPOINTS.appointments.assignWorker(a.id), {
        method: 'PUT', body: { assigned_user_id: Number($('assign-worker').value) },
      });
      close(); toast('Worker assigned.', 'success');
      await Promise.all([loadAppointments(), loadDashboard()]);
    } catch (err) { toast(err?.message || 'Assignment failed.', 'error'); okBtn.disabled = false; }
  });
}

async function showAppointmentHistory(a) {
  const body = el('div');
  body.innerHTML = '<p class="small muted">Loading…</p>';
  openModal({ title: `Status History — Appointment #${a.id}`, body });
  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.appointments.history(a.id));
    const rows = Array.isArray(res.data) ? res.data : [];
    body.replaceChildren();
    if (!rows.length) { body.appendChild(el('p', 'small muted', 'No history recorded.')); return; }
    const tbl = el('table', 'data-table');
    tbl.innerHTML = '<thead><tr><th>When</th><th>From</th><th>To</th><th>Reason</th></tr></thead>';
    const tb = document.createElement('tbody');
    rows.forEach((h) => {
      const tr = document.createElement('tr');
      [formatDateTime(h.created_at), h.old_status || '—', h.new_status || '—', h.change_reason || '—']
        .forEach((v) => { const td = document.createElement('td'); td.textContent = v; tr.appendChild(td); });
      tb.appendChild(tr);
    });
    tbl.appendChild(tb); body.appendChild(tbl);
  } catch { body.replaceChildren(el('p', 'small muted', 'History unavailable.')); }
}

function showAppointmentDetails(a) {
  const workerName = a.assigned_user_id
    ? (workers.find((w) => Number(w.user_id) === Number(a.assigned_user_id))?.full_name || `Worker #${a.assigned_user_id}`)
    : '—';
  const items = [
    ['ID', `#${a.id}`], ['Customer', `${a.customer_name || `Customer #${a.customer_id}`}`],
    ['Service', serviceName(a.service_id)], ['Date', formatDate(a.appointment_date)],
    ['Time', `${formatTime(a.start_time)} – ${formatTime(a.end_time)}`],
    ['Purpose', a.purpose || '—'], ['Description', a.description || '—'],
    ['Status', statusLabel(a.status)], ['Assigned Worker', workerName],
    ['Created By', a.creation_source || '—'], ['Manager Notes', a.manager_notes || '—'],
    ['Created', formatDateTime(a.created_at)],
  ];
  const grid = el('div', 'detail-grid');
  items.forEach(([l, v]) => {
    const item = el('div', 'detail-item');
    item.append(el('div', 'detail-label', l), el('div', 'detail-value', v));
    grid.appendChild(item);
  });
  openModal({ title: `Appointment #${a.id}`, sub: serviceName(a.service_id), wide: true, body: grid,
    footer: `<button type="button" class="btn btn-secondary" data-close>Close</button>` });
}

async function openCreateAppointmentModal() {
  if (!customers.length) await loadCustomers();
  if (!services.length) await loadServices();
  if (!workers.length) await loadWorkers();

  const activeCustomers = customers.filter((c) => c.account_status === 'ACTIVE');
  const activeServices = services.filter((s) => Number(s.is_active) === 1 || s.is_active === true);
  const activeWorkers = workers.filter((w) => w.account_status === 'ACTIVE');

  const body = document.createElement('form');
  body.noValidate = true;
  body.innerHTML = `
    <div class="form-row">
      <div class="field">
        <label for="ma-customer">Customer *</label>
        <select class="input" id="ma-customer" required>
          <option value="">Select a customer…</option>
          ${activeCustomers.map((c) => `<option value="${c.user_id}">${escapeHtml(c.full_name || c.username)}${c.phone_number ? ` (${escapeHtml(c.phone_number)})` : ''}</option>`).join('')}
        </select>
      </div>
      <div class="field">
        <label for="ma-service">Service *</label>
        <select class="input" id="ma-service" required>
          <option value="">Select a service…</option>
          ${activeServices.map((s) => `<option value="${s.id}" data-duration="${s.duration_minutes ?? 60}">${escapeHtml(s.service_name || s.name)} — ${s.duration_minutes ?? 60} min</option>`).join('')}
        </select>
      </div>
    </div>
    <div class="form-row">
      <div class="field">
        <label for="ma-date">Appointment Date *</label>
        <input class="input" type="date" id="ma-date" min="${todayLocalISO()}" value="${todayLocalISO()}" required />
      </div>
      <div class="field">
        <label for="ma-worker">Assign Worker (optional)</label>
        <select class="input" id="ma-worker">
          <option value="">Unassigned (workshop slot)</option>
          ${activeWorkers.map((w) => `<option value="${w.user_id}">${escapeHtml(w.full_name || w.username)}</option>`).join('')}
        </select>
      </div>
    </div>
    <div class="form-row">
      <div class="field">
        <label for="ma-start">Start Time *</label>
        <input class="input" type="time" id="ma-start" required />
      </div>
      <div class="field">
        <label for="ma-end">End Time *</label>
        <input class="input" type="time" id="ma-end" readonly />
        <p class="small faint" style="margin:4px 0 0;">Automatically calculated from the selected service duration.</p>
      </div>
    </div>
    <div class="field">
      <label for="ma-purpose">Purpose *</label>
      <input class="input" type="text" id="ma-purpose" maxlength="200" placeholder="Briefly explain what the customer needs (e.g. Walk-in wardrobe consultation)" required /><select class="input" id="ma-purpose-suggestions"><option value="">Purpose suggestions…</option></select>
      <p class="small faint" style="margin:4px 0 0;">Select a suggestion or type your own.</p>
    </div>
    <div class="field">
      <label for="ma-desc">Description / Notes</label>
      <textarea class="input" id="ma-desc" rows="2" maxlength="2000" placeholder="Add any additional details or manager notes"></textarea>
    </div>
    <div class="form-message" role="alert" aria-live="polite"></div>`;

  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:space-between;align-items:center;gap:10px;width:100%;';
  const checkBtn = el('button', 'btn btn-secondary', 'Check Availability');
  checkBtn.type = 'button';
  const rightBtns = document.createElement('div');
  rightBtns.style.cssText = 'display:flex;gap:10px;';
  rightBtns.innerHTML = '<button type="button" class="btn btn-secondary" data-close>Cancel</button><button type="submit" class="btn btn-primary">Create Appointment</button>';
  footer.append(checkBtn, rightBtns);

  const { close } = openModal({ title: 'Create Appointment', sub: 'Schedule a walk-in or phone appointment for a customer', wide: true, body, footer });

  const custEl = body.querySelector('#ma-customer');
  const svcEl = body.querySelector('#ma-service');
  const dateEl = body.querySelector('#ma-date');
  const startEl = body.querySelector('#ma-start');
  const endEl = body.querySelector('#ma-end');
  const workerEl = body.querySelector('#ma-worker');
  const purposeEl = body.querySelector('#ma-purpose');
  const purposeSuggestionsEl = body.querySelector('#ma-purpose-suggestions');
  const descEl = body.querySelector('#ma-desc');
  const submitBtn = footer.querySelector('button[type="submit"]');

  function recalcEnd() {
    const opt = svcEl.selectedOptions[0];
    const dur = Number(opt?.dataset?.duration || 0);
    if (!dur || !startEl.value) { endEl.value = ''; return; }
    const [h, m] = startEl.value.split(':').map(Number);
    const total = h * 60 + m + dur;
    const eh = Math.floor(total / 60);
    const em = total % 60;
    if (eh >= 24) {
      endEl.value = '';
      showFormError(body, 'Appointment cannot extend beyond midnight.', startEl);
      return;
    }
    endEl.value = `${String(eh).padStart(2, '0')}:${String(em).padStart(2, '0')}`;
  }
  function renderManagerPurposeSuggestions() {
    if (!purposeSuggestionsEl) return;
    purposeSuggestionsEl.replaceChildren();
    purposeSuggestionsEl.appendChild(new Option('Purpose suggestions…', ''));
    for (const suggestion of purposeSuggestionsForService(svcEl.selectedOptions[0]?.text || svcEl.value)) {
      purposeSuggestionsEl.appendChild(new Option(suggestion, suggestion));
    }
    // Do not clear purposeEl.value: keep whatever the user has already typed.
  }

  svcEl.addEventListener('change', recalcEnd);
  svcEl.addEventListener('change', renderManagerPurposeSuggestions);
  startEl.addEventListener('change', recalcEnd);
  purposeSuggestionsEl.addEventListener('change', () => {
    if (purposeSuggestionsEl.value) {
      purposeEl.value = purposeSuggestionsEl.value;
    }
  });
  renderManagerPurposeSuggestions();

  function validateInputs() {
    clearFormErrors(body);
    if (!custEl.value) { showFormError(body, 'Please select a customer.', custEl); return false; }
    if (!svcEl.value) { showFormError(body, 'Please select a service.', svcEl); return false; }
    if (!dateEl.value) { showFormError(body, 'Please select an appointment date.', dateEl); return false; }
    if (dateEl.value < todayLocalISO()) { showFormError(body, 'Appointment date cannot be in the past.', dateEl); return false; }
    if (!startEl.value) { showFormError(body, 'Please select a start time.', startEl); return false; }
    if (!endEl.value || endEl.value <= startEl.value) { showFormError(body, 'End time must be later than start time.', startEl); return false; }
    if (!purposeEl.value.trim()) { showFormError(body, 'Please enter the appointment purpose.', purposeEl); return false; }
    return true;
  }

  checkBtn.addEventListener('click', async () => {
    if (!validateInputs()) return;
    await withButtonLoading(checkBtn, 'Checking…', async () => {
      try {
        const params = {
          appointment_date: dateEl.value,
          start_time: `${startEl.value}:00`,
          end_time: `${endEl.value}:00`,
        };
        if (workerEl.value) params.worker_id = workerEl.value;
        const res = await apiRequest(VERIFIED_ENDPOINTS.appointments.availability, { params });
        const data = res.data || {};
        showFormMessage(
          body,
          data.available ? 'This time slot is available.' : (data.reason || 'This time slot is no longer available.'),
          data.available ? 'success' : 'error'
        );
      } catch (err) {
        showFormError(body, err?.message || 'Unable to check availability.');
      }
    });
  });

  body.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!validateInputs()) return;
    await withButtonLoading(submitBtn, 'Creating…', async () => {
      try {
        const payload = {
          customer_id: Number(custEl.value),
          service_id: Number(svcEl.value),
          appointment_date: dateEl.value,
          start_time: `${startEl.value}:00`,
          end_time: `${endEl.value}:00`,
          purpose: purposeEl.value.trim(),
          description: descEl.value.trim() || null,
        };
        if (workerEl.value) payload.assigned_user_id = Number(workerEl.value);
        await apiRequest(VERIFIED_ENDPOINTS.appointments.create, { method: 'POST', body: payload });
        close();
        toast('Appointment created successfully.', 'success');
        await Promise.all([loadAppointments(), loadDashboard()]);
      } catch (err) {
        showFormError(body, err?.message || 'Unable to create the appointment. Please try again.');
      }
    });
  });
}

$('create-appointment-btn')?.addEventListener('click', openCreateAppointmentModal);

$('appointments-status')?.addEventListener('change', loadAppointments);
$('appointments-date')?.addEventListener('change', loadAppointments);
$('orders-status')?.addEventListener('change', loadOrders);
$('payments-status')?.addEventListener('change', loadPayments);
$('services-search')?.addEventListener('input', () => {
  const q = $('services-search').value.toLowerCase();
  renderServicesTable(services.filter((s) =>
    (s.service_name || s.name || '').toLowerCase().includes(q) ||
    (s.description || '').toLowerCase().includes(q)));
});
$('workers-search')?.addEventListener('input', () => {
  const q = $('workers-search').value.toLowerCase();
  renderWorkersTable(workers.filter((w) =>
    [w.full_name, w.username, w.email, w.phone_number].some((v) => String(v || '').toLowerCase().includes(q))));
});
$('orders-search')?.addEventListener('input', () => {
  const q = $('orders-search').value.toLowerCase();
  renderOrdersTable(orders.filter((o) =>
    [o.product_name, o.customer_name, String(o.order_id)].some((v) => String(v || '').toLowerCase().includes(q))));
});
$('payments-search')?.addEventListener('input', () => {
  const q = $('payments-search').value.toLowerCase();
  renderPaymentsTable(payments.filter((p) =>
    [p.product_name, p.customer_name, p.payment_method, p.transaction_reference, String(p.order_id)]
      .some((v) => String(v || '').toLowerCase().includes(q))));
});

/* ==============================
   Services CRUD
   ============================== */

function renderServicesTable(list = services) {
  const tbody = $('services-tbody');
  tbody.replaceChildren();
  if (!list.length) { emptyRow(tbody, 6, 'No services found.'); return; }
  list.forEach((s) => {
    const tr = document.createElement('tr');
    const active = Number(s.is_active) === 1 || s.is_active === true;
    [s.service_name || s.name || '—', s.description || '—', `${s.duration_minutes ?? '—'} min`,
      statusBadge(active ? 'ACTIVE' : 'INACTIVE')]
      .forEach((c) => { const td = document.createElement('td'); if (c instanceof Node) td.appendChild(c); else td.textContent = c; tr.appendChild(td); });
    const actions = document.createElement('td');
    actions.style.whiteSpace = 'nowrap';
    const edit = el('button', 'btn btn-secondary btn-sm', 'Edit');
    edit.type = 'button'; edit.addEventListener('click', () => openServiceModal(s));
    const toggle = el('button', `btn ${active ? 'btn-ghost' : 'btn-success'} btn-sm`, active ? 'Deactivate' : 'Activate');
    toggle.type = 'button';
    toggle.addEventListener('click', () => toggleService(s, active));
    const del = el('button', 'btn btn-danger btn-sm', 'Delete');
    del.type = 'button'; del.addEventListener('click', () => deleteService(s));
    actions.append(edit, toggle, del);
    tr.appendChild(actions); tbody.appendChild(tr);
  });
}

function openServiceModal(s = null) {
  const isEdit = !!s;
  const body = document.createElement('form');
  body.noValidate = true;
  body.innerHTML = `
    <div class="field"><label>Service Name *</label><input class="input" id="svc-name" required maxlength="100" value="${isEdit ? escapeHtml(s.service_name || s.name || '') : ''}" placeholder="e.g. Custom Wardrobe" /></div>
    <div class="field"><label>Description</label><textarea class="input" id="svc-desc" rows="2" maxlength="2000" placeholder="Describe what this service includes">${isEdit ? escapeHtml(s.description || '') : ''}</textarea></div>
    <div class="form-row">
      <div class="field"><label>Duration (minutes) *</label><input class="input" type="number" id="svc-duration" min="1" required value="${isEdit ? s.duration_minutes ?? 60 : 60}" placeholder="Service duration in minutes" /></div>
      <div class="field"><label>Availability</label><select class="input" id="svc-active"><option value="1" ${!isEdit || Number(s.is_active) === 1 ? 'selected' : ''}>Available</option><option value="0" ${isEdit && Number(s.is_active) !== 1 ? 'selected' : ''}>Unavailable</option></select></div>
    </div>
    <div class="form-message" role="alert" aria-live="polite"></div>`;
  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  footer.innerHTML = `<button type="button" class="btn btn-secondary" data-close>Cancel</button><button type="submit" class="btn btn-primary">${isEdit ? 'Save Changes' : 'Add Service'}</button>`;
  const { close } = openModal({ title: isEdit ? 'Edit Service' : 'Add Service', body, footer });
  const btn = footer.querySelector('button[type="submit"]');
  body.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearFormErrors(body);
    const nameEl = $('svc-name');
    const durEl = $('svc-duration');
    const payload = {
      service_name: nameEl.value.trim(),
      description: $('svc-desc').value.trim() || null,
      duration_minutes: Number(durEl.value),
      is_active: $('svc-active').value === '1',
    };
    if (!payload.service_name) { showFormError(body, 'Please enter a service name.', nameEl); return; }
    if (!Number.isInteger(payload.duration_minutes) || payload.duration_minutes <= 0) {
      showFormError(body, 'Please enter a positive duration in minutes.', durEl); return;
    }
    await withButtonLoading(btn, isEdit ? 'Saving…' : 'Adding…', async () => {
      try {
        if (isEdit) await apiRequest(VERIFIED_ENDPOINTS.services.detail(s.id), { method: 'PUT', body: payload });
        else await apiRequest(VERIFIED_ENDPOINTS.services.create, { method: 'POST', body: payload });
        close(); toast(isEdit ? 'Service updated successfully.' : 'Service created successfully.', 'success');
        await Promise.all([loadServices(), loadDashboard()]);
      } catch (err) {
        showFormError(body, err?.message || 'Unable to save service. Please try again.');
      }
    });
  });
}

async function toggleService(s, active) {
  const ok = await confirmAction({
    title: active ? 'Deactivate Service' : 'Activate Service',
    message: `Are you sure you want to ${active ? 'deactivate' : 'activate'} "${s.service_name || s.name}"?`,
    confirmLabel: active ? 'Deactivate' : 'Activate',
  });
  if (!ok) return;
  try {
    await apiRequest(VERIFIED_ENDPOINTS.services.detail(s.id), { method: 'PUT', body: { is_active: !active } });
    toast(`Service ${active ? 'deactivated' : 'activated'}.`, 'success');
    await loadServices();
  } catch (err) { toast(err?.message || 'Update failed.', 'error'); }
}

async function deleteService(s) {
  const ok = await confirmAction({
    title: 'Delete Service',
    message: `Delete "${s.service_name || s.name}"? Services with appointment history cannot be deleted.`,
    confirmLabel: 'Delete', danger: true,
  });
  if (!ok) return;
  try {
    await apiRequest(VERIFIED_ENDPOINTS.services.detail(s.id), { method: 'DELETE' });
    toast('Service deleted.', 'success');
    await loadServices();
  } catch (err) { toast(err?.message || 'Delete failed.', 'error'); }
}
$('create-service-btn')?.addEventListener('click', () => openServiceModal(null));

/* ==============================
   Workers CRUD
   ============================== */

function renderWorkersTable(list = workers) {
  const tbody = $('workers-tbody');
  tbody.replaceChildren();
  if (!list.length) { emptyRow(tbody, 8, 'No workers found.'); return; }
  list.forEach((w) => {
    const tr = document.createElement('tr');
    [w.full_name || '—', w.username || '—', w.email || '—', w.phone_number || '—',
      statusBadge(w.account_status), formatDate(w.created_at)]
      .forEach((c) => { const td = document.createElement('td'); if (c instanceof Node) td.appendChild(c); else td.textContent = c; tr.appendChild(td); });
    const actions = document.createElement('td');
    actions.style.whiteSpace = 'nowrap';
    const edit = el('button', 'btn btn-secondary btn-sm', 'Edit');
    edit.type = 'button'; edit.addEventListener('click', () => openWorkerModal(w));
    const active = w.account_status === 'ACTIVE';
    const toggle = el('button', `btn ${active ? 'btn-ghost' : 'btn-success'} btn-sm`, active ? 'Deactivate' : 'Activate');
    toggle.type = 'button';
    toggle.addEventListener('click', () => toggleWorkerStatus(w, active));
    actions.append(edit, toggle);
    tr.appendChild(actions); tbody.appendChild(tr);
  });
}

function openWorkerModal(w = null) {
  const isEdit = !!w;
  const body = document.createElement('form');
  body.noValidate = true;
  body.innerHTML = `
    <div class="form-row">
      <div class="field"><label>Full Name *</label><input class="input" id="wk-name" required value="${isEdit ? escapeHtml(w.full_name || '') : ''}" placeholder="Enter worker's full name" /></div>
      <div class="field"><label>Username *</label><input class="input" id="wk-username" required value="${isEdit ? escapeHtml(w.username || '') : ''}" placeholder="Create a username for this worker" /></div>
    </div>
    <div class="form-row">
      <div class="field"><label>Email</label><input class="input" type="email" id="wk-email" value="${isEdit ? escapeHtml(w.email || '') : ''}" placeholder="Enter the worker's email address" /></div>
      <div class="field"><label>Phone</label><input class="input" type="tel" id="wk-phone" value="${isEdit ? escapeHtml(w.phone_number || '') : ''}" placeholder="e.g. 09XXXXXXXX" /></div>
    </div>
    ${isEdit ? '' : `<div class="field"><label>Password * <span class="faint">(min 6 chars)</span></label><input class="input" type="password" id="wk-password" required minlength="6" autocomplete="new-password" placeholder="Create a password (min 6 characters)" /></div>`}
    <div class="field"><label>Account Status</label><select class="input" id="wk-status"><option value="ACTIVE" ${!isEdit || w.account_status === 'ACTIVE' ? 'selected' : ''}>Active</option><option value="INACTIVE" ${isEdit && w.account_status !== 'ACTIVE' ? 'selected' : ''}>Inactive</option></select></div>
    <div class="form-message" role="alert" aria-live="polite"></div>`;
  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  footer.innerHTML = `<button type="button" class="btn btn-secondary" data-close>Cancel</button><button type="submit" class="btn btn-primary">${isEdit ? 'Save Worker' : 'Add Worker'}</button>`;
  const { close } = openModal({ title: isEdit ? `Edit Worker — ${w.full_name || w.username}` : 'Add Worker', body, footer });
  const btn = footer.querySelector('button[type="submit"]');
  body.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearFormErrors(body);
    const nameEl = $('wk-name');
    const userEl = $('wk-username');
    const emailEl = $('wk-email');
    const payload = {
      full_name: nameEl.value.trim(),
      username: userEl.value.trim(),
      email: emailEl.value.trim() || null,
      phone_number: $('wk-phone').value.trim() || null,
      account_status: $('wk-status').value,
    };
    if (!payload.full_name) { showFormError(body, "Please enter the worker's full name.", nameEl); return; }
    if (!payload.username) { showFormError(body, 'Please enter a username for this worker.', userEl); return; }
    if (payload.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(payload.email)) {
      showFormError(body, 'Please enter a valid email address.', emailEl); return;
    }
    if (!isEdit) {
      const pwEl = $('wk-password');
      const pw = pwEl.value;
      if (pw.length < 6) { showFormError(body, 'Password must be at least 6 characters.', pwEl); return; }
      payload.password = pw;
    }
    await withButtonLoading(btn, isEdit ? 'Saving…' : 'Adding…', async () => {
      try {
        if (isEdit) await apiRequest(VERIFIED_ENDPOINTS.workers.update(w.user_id), { method: 'PUT', body: payload });
        else await apiRequest(VERIFIED_ENDPOINTS.workers.create, { method: 'POST', body: payload });
        close(); toast(isEdit ? 'Worker updated successfully.' : 'Worker added successfully.', 'success');
        await Promise.all([loadWorkers(), loadDashboard()]);
      } catch (err) {
        showFormError(body, err?.message || 'Unable to save worker. Please try again.');
      }
    });
  });
}

async function toggleWorkerStatus(w, active) {
  const ok = await confirmAction({
    title: active ? 'Deactivate Worker' : 'Activate Worker',
    message: `Are you sure you want to ${active ? 'deactivate' : 'activate'} ${w.full_name || w.username}?`,
    confirmLabel: active ? 'Deactivate' : 'Activate',
  });
  if (!ok) return;
  try {
    await apiRequest(VERIFIED_ENDPOINTS.workers.status(w.user_id), { method: 'PUT', body: { account_status: active ? 'INACTIVE' : 'ACTIVE' } });
    toast(`Worker ${active ? 'deactivated' : 'activated'}.`, 'success');
    await Promise.all([loadWorkers(), loadDashboard()]);
  } catch (err) { toast(err?.message || 'Status update failed.', 'error'); }
}
$('worker-add-btn')?.addEventListener('click', () => openWorkerModal(null));

/* ==============================
   Orders table + pricing
   ============================== */

function renderOrdersTable(list = orders) {
  const tbody = $('orders-tbody');
  tbody.replaceChildren();
  if (!list.length) { emptyRow(tbody, 9, 'No orders found.'); return; }
  list.forEach((o) => {
    const tr = document.createElement('tr');
    [`#${o.order_id}`, o.customer_name || `#${o.customer_id}`, o.product_name || '—',
      formatDate(o.created_at), formatDate(o.expected_delivery_date),
      o.agreed_price != null ? formatMoney(o.agreed_price) : '—',
      statusBadge(o.order_status), statusBadge(o.payment_status || 'UNPRICED')]
      .forEach((c) => { const td = document.createElement('td'); if (c instanceof Node) td.appendChild(c); else td.textContent = c; tr.appendChild(td); });
    const actions = document.createElement('td');
    actions.style.whiteSpace = 'nowrap';
    const view = el('button', 'btn btn-secondary btn-sm', 'Details');
    view.type = 'button'; view.addEventListener('click', () => showOrderDetails(o));
    const price = el('button', 'btn btn-primary btn-sm', 'Price / Status');
    price.type = 'button'; price.addEventListener('click', () => openPricingModal(o));
    actions.append(view, price);
    tr.appendChild(actions); tbody.appendChild(tr);
  });
}

function showOrderDetails(o) {
  const items = [
    ['Order', `#${o.order_id}`], ['Customer', `${o.customer_name || '—'} (${o.customer_username || ''})`],
    ['Product', o.product_name || '—'], ['Quantity', String(o.quantity ?? '—')],
    ['Order Date', formatDate(o.created_at)], ['Expected Delivery', formatDate(o.expected_delivery_date)],
    ['Actual Delivery', formatDate(o.actual_delivery_date)],
    ['Agreed Price', o.agreed_price != null ? formatMoney(o.agreed_price) : 'Awaiting price'],
    ['Total Paid', formatMoney(o.total_paid ?? 0)],
    ['Remaining Balance', o.remaining_balance != null ? formatMoney(o.remaining_balance) : '—'],
    ['Order Status', statusLabel(o.order_status)], ['Payment Status', statusLabel(o.payment_status)],
    ['Delivery Status', statusLabel(o.delivery_status)],
    ['Description', o.order_description || '—'], ['Design Details', o.design_details || '—'],
    ['Dimensions', o.dimensions || '—'], ['Materials', o.material_requirements || '—'],
    ['Color', o.color || '—'], ['Special Requests', o.special_requests || '—'],
  ];
  const grid = el('div', 'detail-grid');
  items.forEach(([l, v]) => {
    const item = el('div', 'detail-item');
    item.append(el('div', 'detail-label', l), el('div', 'detail-value', v));
    grid.appendChild(item);
  });
  openModal({ title: `Order #${o.order_id}`, sub: o.product_name || '', wide: true, body: grid,
    footer: `<button type="button" class="btn btn-secondary" data-close>Close</button>` });
}

function openPricingModal(o) {
  const body = document.createElement('form');
  body.noValidate = true;
  body.innerHTML = `
    <div class="field"><label>Agreed Price (ETB) *</label><input class="input" id="ord-price" required placeholder="Enter the agreed price" value="${o.agreed_price ?? ''}" /></div>
    <div class="field"><label>Order Status *</label>
      <select class="input" id="ord-status">
        ${['pending', 'confirmed', 'in_progress', 'completed', 'cancelled'].map((s) =>
          `<option value="${s}" ${o.order_status === s ? 'selected' : ''}>${statusLabel(s)}</option>`).join('')}
      </select>
    </div>
    <div class="form-message" role="alert" aria-live="polite"></div>`;
  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  footer.innerHTML = `<button type="button" class="btn btn-secondary" data-close>Cancel</button><button type="submit" class="btn btn-primary">Save</button>`;
  const { close } = openModal({ title: `Order #${o.order_id} — Price & Status`, sub: o.product_name || '', body, footer });
  const btn = footer.querySelector('button[type="submit"]');
  body.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearFormErrors(body);
    const priceEl = $('ord-price');
    const agreed_price = priceEl.value.trim();
    const order_status = $('ord-status').value;
    if (!/^\d{1,8}(\.\d{1,2})?$/.test(agreed_price) || Number(agreed_price) <= 0) {
      showFormError(body, 'Please enter a valid agreed price greater than zero.', priceEl); return;
    }
    await withButtonLoading(btn, 'Saving…', async () => {
      try {
        await apiRequest(VERIFIED_ENDPOINTS.orders.pricing(o.order_id), { method: 'PUT', body: { agreed_price, order_status } });
        close(); toast('Order pricing and status updated.', 'success');
        await Promise.all([loadOrders(), loadDashboard()]);
      } catch (err) {
        showFormError(body, err?.message || 'Unable to update order.');
      }
    });
  });
}

/* ==============================
   Payments table + actions
   ============================== */

function renderPaymentsTable(list = payments) {
  const tbody = $('payments-tbody');
  tbody.replaceChildren();
  if (!list.length) { emptyRow(tbody, 10, 'No payment submissions found.'); return; }
  list.forEach((p) => {
    const tr = document.createElement('tr');
    [`#${p.submission_id}`, `${p.product_name || 'Order'} (#${p.order_id})`, p.customer_name || `#${p.customer_id}`,
      formatMoney(p.amount), (p.payment_method || '—').replace(/_/g, ' '), p.payment_type || '—',
      statusBadge(p.status), formatDateTime(p.submitted_at)]
      .forEach((c) => { const td = document.createElement('td'); if (c instanceof Node) td.appendChild(c); else td.textContent = c; tr.appendChild(td); });
    const actions = document.createElement('td');
    actions.style.whiteSpace = 'nowrap';
    if (p.status === 'PENDING') {
      const ok = el('button', 'btn btn-success btn-sm', 'Approve');
      ok.type = 'button'; ok.addEventListener('click', () => reviewPayment(p, 'approve'));
      const no = el('button', 'btn btn-danger btn-sm', 'Reject');
      no.type = 'button'; no.addEventListener('click', () => reviewPayment(p, 'reject'));
      actions.append(ok, no);
    } else {
      actions.appendChild(el('span', 'muted small', '—'));
    }
    tr.appendChild(actions); tbody.appendChild(tr);
  });
}

function reviewPayment(p, decision) {
  const isReject = decision === 'reject';
  const body = document.createElement('div');
  body.innerHTML = `
    <div class="detail-grid mb-3">
      <div class="detail-item"><div class="detail-label">Order</div><div class="detail-value">#${p.order_id} — ${escapeHtml(p.product_name || '')}</div></div>
      <div class="detail-item"><div class="detail-label">Customer</div><div class="detail-value">${escapeHtml(p.customer_name || `#${p.customer_id}`)}</div></div>
      <div class="detail-item"><div class="detail-label">Amount</div><div class="detail-value">${formatMoney(p.amount)}</div></div>
      <div class="detail-item"><div class="detail-label">Method</div><div class="detail-value">${escapeHtml((p.payment_method || '').replace(/_/g, ' '))}</div></div>
      <div class="detail-item"><div class="detail-label">Type</div><div class="detail-value">${escapeHtml(p.payment_type || '')}</div></div>
      <div class="detail-item"><div class="detail-label">Reference</div><div class="detail-value">${escapeHtml(p.transaction_reference || '—')}</div></div>
    </div>
    <div class="field"><label for="pay-notes">Review Notes ${isReject ? '*' : '(optional)'}</label>
      <textarea class="input" id="pay-notes" rows="2" maxlength="5000"></textarea></div>`;
  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  footer.innerHTML = `<button type="button" class="btn btn-secondary" data-close>Cancel</button>`;
  const okBtn = el('button', `btn ${isReject ? 'btn-danger' : 'btn-success'}`, isReject ? 'Reject Payment' : 'Approve Payment');
  okBtn.type = 'button'; footer.appendChild(okBtn);
  openModal({ title: `${isReject ? 'Reject' : 'Approve'} Payment #${p.submission_id}`, body, footer });
  okBtn.addEventListener('click', async () => {
    const notes = $('pay-notes').value.trim();
    if (isReject && !notes) { toast('Rejection notes are required.', 'warning'); return; }
    okBtn.disabled = true;
    try {
      const ep = isReject ? VERIFIED_ENDPOINTS.payments.reject(p.submission_id) : VERIFIED_ENDPOINTS.payments.approve(p.submission_id);
      await apiRequest(ep, { method: 'POST', body: { review_notes: notes } });
      okBtn.closest('dialog')?.close();
      toast(`Payment ${isReject ? 'rejected' : 'approved'}.`, isReject ? 'warning' : 'success');
      await Promise.all([loadPayments(), loadOrders(), loadDashboard()]);
    } catch (err) {
      toast(err?.message || 'Review failed.', 'error');
      okBtn.disabled = false;
    }
  });
}

function renderPaymentOrderOptions() {
  const sel = $('record-order');
  if (!sel) return;
  sel.replaceChildren();
  sel.appendChild(new Option('Select an order', ''));
  orders.forEach((o) => {
    if (o.remaining_balance == null) return;
    sel.appendChild(new Option(`#${o.order_id} — ${o.product_name || 'Order'} (balance ${formatMoney(o.remaining_balance)})`, String(o.order_id)));
  });
}

$('record-payment-form')?.addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = e.target;
  clearFormErrors(form);
  const fd = new FormData(form);
  const payload = {
    order_id: Number(fd.get('order_id')),
    amount: String(fd.get('amount') || '').trim(),
    payment_method: String(fd.get('payment_method') || '').trim(),
    payment_type: String(fd.get('payment_type') || '').trim(),
    notes: String(fd.get('notes') || '').trim(),
  };
  if (!payload.order_id) { showFormError(form, 'Please select an order.', $('record-order')); return; }
  if (!payload.amount || Number(payload.amount) <= 0) { showFormError(form, 'Please enter a payment amount greater than zero.', $('record-amount')); return; }
  if (!payload.payment_type) { showFormError(form, 'Please select a payment type.', $('record-type')); return; }
  if (!payload.payment_method) { showFormError(form, 'Please select a payment method.', $('record-method')); return; }
  await withButtonLoading($('record-payment-submit'), 'Recording…', async () => {
    try {
      const res = await apiRequest(VERIFIED_ENDPOINTS.payments.record, { method: 'POST', body: payload });
      toast(res?.message || 'Payment recorded successfully.', 'success');
      form.reset();
      await Promise.all([loadPayments(), loadOrders(), loadDashboard()]);
    } catch (err) {
      showFormError(form, err?.message || 'Unable to record payment.');
    }
  });
});

/* ==============================
   Customers directory
   ============================== */

let customers = [];

async function loadCustomers() {
  try {
    const params = {};
    const q = document.getElementById('customers-search')?.value?.trim();
    if (q) params.search = q;
    const res = await apiRequest(VERIFIED_ENDPOINTS.customers.list, { params });
    customers = Array.isArray(res.data) ? res.data : [];
    renderCustomersTable(customers);
  } catch (err) {
    errorRow($('customers-tbody'), 7, err?.message || 'Unable to load customers.');
  }
}

function renderCustomersTable(list) {
  const tbody = $('customers-tbody');
  tbody.replaceChildren();
  if (!list.length) { emptyRow(tbody, 7, 'No customers found.'); return; }
  list.forEach((c) => {
    const tr = document.createElement('tr');
    [`#${c.user_id}`, c.full_name || c.username || '—', c.email || c.phone_number || '—',
      String(c.order_count ?? 0), formatMoney(c.total_spent ?? 0),
      statusBadge(c.account_status), formatDate(c.created_at)]
      .forEach((v) => { const td = document.createElement('td'); if (v instanceof Node) td.appendChild(v); else td.textContent = v; tr.appendChild(td); });
    tbody.appendChild(tr);
  });
}

// Inject a search toolbar into the customers card (markup has none).
(function initCustomersToolbar() {
  const card = $('customers-tbody')?.closest('.card');
  if (!card || $('customers-search')) return;
  const body = card.querySelector('.card-body');
  if (!body) return;
  const toolbar = el('div', 'toolbar mb-3');
  const input = el('input', 'input search-input');
  input.type = 'search'; input.id = 'customers-search';
  input.placeholder = 'Search customers…'; input.setAttribute('aria-label', 'Search customers');
  let timer = null;
  input.addEventListener('input', () => {
    clearTimeout(timer);
    timer = setTimeout(loadCustomers, 300);
  });
  toolbar.appendChild(input);
  body.appendChild(toolbar);
})();

/* ==============================
   Tasks
   ============================== */

let tasks = [];
let taskOrders = [];

const TASK_STATUS_LABEL = {
  assigned: 'Assigned', in_progress: 'In Progress', completed: 'Completed',
  delayed: 'Delayed', cancelled: 'Cancelled',
};
const TASK_STATUS_CLS = {
  assigned: 'badge-secondary', in_progress: 'badge-warning', completed: 'badge-success',
  delayed: 'badge-danger', cancelled: 'badge-neutral',
};
const TASK_PRIORITIES = ['low', 'normal', 'high', 'urgent'];
const TASK_PRIORITY_CLS = { urgent: 'badge-danger', high: 'badge-warning', normal: 'badge-info', low: 'badge-neutral' };

function badgeWithLabel(s) {
  return el('span', `badge ${TASK_STATUS_CLS[s] || 'badge-neutral'}`, TASK_STATUS_LABEL[s] || s);
}

async function loadTasks() {
  try {
    const params = {};
    for (const [id, key] of [['tasks-search', 'search'], ['tasks-status', 'status'], ['tasks-priority', 'priority'], ['tasks-worker', 'worker_id']]) {
      const v = document.getElementById(id)?.value;
      if (v) params[key] = v;
    }
    const res = await apiRequest(VERIFIED_ENDPOINTS.tasks.list, { params });
    tasks = Array.isArray(res.data) ? res.data : [];
    renderTasksTable();
  } catch (err) {
    const tb = document.querySelector('#tasks-tbody');
    if (tb) errorRow(tb, 9, err?.message || 'Unable to load tasks.');
  }
}

function renderTasksTable() {
  const tbody = $('tasks-tbody');
  if (!tbody) return;
  tbody.replaceChildren();
  if (!tasks.length) { emptyRow(tbody, 9, 'No production tasks found.'); return; }
  tasks.forEach((t) => {
    const tr = document.createElement('tr');
    [
      `#${t.task_id}`,
      `#${t.order_id} — ${t.order_product || ''}`,
      t.task_description || '—',
      t.worker_name || `Worker #${t.worker_id}`,
      el('span', `badge ${TASK_PRIORITY_CLS[t.priority] || 'badge-neutral'}`, (t.priority || 'normal').toUpperCase()),
      badgeWithLabel(t.task_status),
      `${t.progress_percentage ?? 0}%`,
      formatDate(t.due_date),
    ].forEach((c) => {
      const td = document.createElement('td');
      if (c instanceof Node) td.appendChild(c); else td.textContent = c;
      tr.appendChild(td);
    });
    const actions = document.createElement('td');
    actions.style.whiteSpace = 'nowrap';
    const edit = el('button', 'btn btn-secondary btn-sm', 'Edit');
    edit.type = 'button';
    edit.addEventListener('click', () => openTaskModal(t));
    actions.appendChild(edit);
    tr.appendChild(actions);
    tbody.appendChild(tr);
  });
}

function buildTasksToolbar() {
  const body = $('tasks-body');
  if (!body || $('tasks-toolbar')) return;
  const card = body.closest('.card');
  const toolbar = el('div', 'toolbar mb-3');
  toolbar.id = 'tasks-toolbar';
  toolbar.style.cssText = 'display:flex;gap:10px;flex-wrap:wrap;';

  const search = el('input', 'input search-input');
  search.type = 'search'; search.id = 'tasks-search'; search.placeholder = 'Search tasks…';
  const status = el('select', 'input'); status.id = 'tasks-status';
  status.innerHTML = '<option value="">All statuses</option>' +
    Object.entries(TASK_STATUS_LABEL).map(([v, l]) => `<option value="${v}">${l}</option>`).join('');
  const prio = el('select', 'input'); prio.id = 'tasks-priority';
  prio.innerHTML = '<option value="">All priorities</option>' +
    TASK_PRIORITIES.map((p) => `<option value="${p}">${p[0].toUpperCase() + p.slice(1)}</option>`).join('');
  const worker = el('select', 'input'); worker.id = 'tasks-worker';
  worker.innerHTML = '<option value="">All workers</option>' +
    workers.filter((w) => w.account_status === 'ACTIVE')
      .map((w) => `<option value="${w.user_id}">${escapeHtml(w.full_name || w.username)}</option>`).join('');
  const addBtn = el('button', 'btn btn-primary btn-sm', '+ New Task');
  addBtn.type = 'button';
  addBtn.addEventListener('click', () => openTaskModal(null));

  toolbar.append(search, status, prio, worker, addBtn);
  const wrap = el('div');
  wrap.appendChild(toolbar);
  const tableWrap = el('div', 'table-wrap');
  tableWrap.style.cssText = 'border:none;border-radius:0;';
  const tbl = el('table', 'data-table');
  tbl.innerHTML = '<thead><tr><th>ID</th><th>Order</th><th>Description</th><th>Worker</th><th>Priority</th><th>Status</th><th>Progress</th><th>Due</th><th></th></tr></thead>';
  const tb = document.createElement('tbody');
  tb.id = 'tasks-tbody';
  tb.innerHTML = '<tr><td colspan="9" class="muted" style="text-align:center;padding:28px;">Loading…</td></tr>';
  tbl.appendChild(tb);
  tableWrap.appendChild(tbl);
  wrap.appendChild(tableWrap);
  body.replaceChildren(wrap);

  let timer = null;
  search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(loadTasks, 300); });
  status.addEventListener('change', loadTasks);
  prio.addEventListener('change', loadTasks);
  worker.addEventListener('change', loadTasks);
}

function openTaskModal(t = null) {
  const isEdit = !!t;
  const orderOptions = orders.map((o) =>
    `<option value="${o.order_id}" ${isEdit && Number(t.order_id) === Number(o.order_id) ? 'selected' : ''}>#${o.order_id} — ${escapeHtml(o.product_name || 'Order')}</option>`).join('');
  const workerOptionsHtml = workers.filter((w) => w.account_status === 'ACTIVE')
    .map((w) => `<option value="${w.user_id}" ${isEdit && Number(t.worker_id) === Number(w.user_id) ? 'selected' : ''}>${escapeHtml(w.full_name || w.username)}</option>`).join('');

  const body = document.createElement('form');
  body.innerHTML = `
    <div class="field"><label>Order *</label><select class="input" id="task-order" ${isEdit ? 'disabled' : 'required'}>${isEdit ? `<option value="${t.order_id}">#${t.order_id} — ${escapeHtml(t.order_product || '')}</option>` : '<option value="">Select order…</option>' + orderOptions}</select></div>
    <div class="field"><label>Task Description *</label><textarea class="input" id="task-desc" rows="2" required maxlength="5000" placeholder="Describe the work to be completed">${isEdit ? escapeHtml(t.task_description || '') : ''}</textarea></div>
    <div class="field"><label>Production Instructions</label><textarea class="input" id="task-instr" rows="2" maxlength="5000" placeholder="Add detailed production instructions">${isEdit ? escapeHtml(t.production_instructions || '') : ''}</textarea></div>
    <div class="form-row">
      <div class="field"><label>Worker *</label><select class="input" id="task-worker" required>${workerOptionsHtml}</select></div>
      <div class="field"><label>Priority</label><select class="input" id="task-priority">${TASK_PRIORITIES.map((p) => `<option value="${p}" ${isEdit && t.priority === p ? 'selected' : ''}>${p[0].toUpperCase() + p.slice(1)}</option>`).join('')}</select></div>
    </div>
    <div class="form-row">
      <div class="field"><label>Start Date</label><input class="input" type="date" id="task-start" value="${isEdit ? (t.start_date || '') : ''}" placeholder="Select start date" /></div>
      <div class="field"><label>Due Date</label><input class="input" type="date" id="task-due" value="${isEdit ? (t.due_date || '') : ''}" placeholder="Select due date" /></div>
    </div>
    ${isEdit ? `
    <div class="form-row">
      <div class="field"><label>Status</label><select class="input" id="task-status">${Object.entries(TASK_STATUS_LABEL).map(([v, l]) => `<option value="${v}" ${t.task_status === v ? 'selected' : ''}>${l}</option>`).join('')}</select></div>
      <div class="field"><label>Progress (%)</label><input class="input" type="number" id="task-progress" min="0" max="100" value="${t.progress_percentage ?? 0}" placeholder="Progress percentage" /></div>
    </div>
    <div class="field"><label>Problem Report</label><textarea class="input" id="task-problem" rows="2" maxlength="5000" placeholder="Describe any problem encountered">${escapeHtml(t.problem_report || '')}</textarea></div>` : ''}`;

  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  footer.innerHTML = '<button type="button" class="btn btn-secondary" data-close>Cancel</button><button type="submit" class="btn btn-primary">' + (isEdit ? 'Save Task' : 'Create Task') + '</button>';
  const { close } = openModal({ title: isEdit ? `Edit Task #${t.task_id}` : 'New Production Task', body, footer, wide: true });

  const btn = footer.querySelector('button[type="submit"]');
  body.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearFormErrors(body);
    const descEl = $('task-desc');
    const workerEl = $('task-worker');
    const orderEl = $('task-order');
    const payload = {
      task_description: descEl.value.trim(),
      production_instructions: $('task-instr').value.trim() || null,
      worker_id: Number(workerEl.value),
      priority: $('task-priority').value,
      start_date: $('task-start').value || null,
      due_date: $('task-due').value || null,
    };
    if (!isEdit) payload.order_id = Number(orderEl.value);
    else {
      payload.task_status = $('task-status').value;
      payload.progress_percentage = Number($('task-progress').value);
      payload.problem_report = $('task-problem').value.trim() || null;
    }
    if (!isEdit && !payload.order_id) { showFormError(body, 'Please select an order.', orderEl); return; }
    if (!payload.task_description) { showFormError(body, 'Please enter a task description.', descEl); return; }
    if (!payload.worker_id) { showFormError(body, 'Please select a worker.', workerEl); return; }
    await withButtonLoading(btn, isEdit ? 'Saving…' : 'Creating…', async () => {
      try {
        if (isEdit) await apiRequest(VERIFIED_ENDPOINTS.tasks.update(t.task_id), { method: 'PUT', body: payload });
        else await apiRequest(VERIFIED_ENDPOINTS.tasks.create, { method: 'POST', body: payload });
        close(); toast(isEdit ? 'Task updated successfully.' : 'Task created successfully.', 'success');
        await loadTasks();
      } catch (err) {
        showFormError(body, err?.message || 'Unable to save task. Please try again.');
      }
    });
  });
}

/* ==============================
   Inventory
   ============================== */

let materials = [];
let stockTxns = [];

async function loadInventory() {
  await Promise.allSettled([loadMaterials(), loadStockTransactions()]);
}

async function loadMaterials() {
  try {
    const params = {};
    const q = document.getElementById('mat-search')?.value?.trim();
    if (q) params.search = q;
    if (document.getElementById('mat-filter')?.value) params.is_active = document.getElementById('mat-filter').value;
    if (document.getElementById('mat-lowstock')?.checked) params.low_stock = '1';
    const res = await apiRequest(VERIFIED_ENDPOINTS.inventory.materials, { params });
    materials = Array.isArray(res.data) ? res.data : [];
    renderMaterialsTable();
  } catch (err) {
    const tb = document.querySelector('#materials-tbody');
    if (tb) errorRow(tb, 8, err?.message || 'Unable to load materials.');
  }
}

async function loadStockTransactions() {
  try {
    const params = {};
    const mid = document.getElementById('txn-material')?.value;
    const type = document.getElementById('txn-type')?.value;
    if (mid) params.material_id = mid;
    if (type) params.type = type;
    const res = await apiRequest(VERIFIED_ENDPOINTS.inventory.transactions, { params });
    stockTxns = Array.isArray(res.data) ? res.data : [];
    renderTransactionsTable();
  } catch (err) {
    const tb = document.querySelector('#txn-tbody');
    if (tb) errorRow(tb, 6, err?.message || 'Unable to load stock history.');
  }
}

function isLowStock(m) {
  return m.minimum_stock_level != null && Number(m.quantity_available) <= Number(m.minimum_stock_level);
}

function renderMaterialsTable() {
  const tbody = $('materials-tbody');
  if (!tbody) return;
  tbody.replaceChildren();
  if (!materials.length) { emptyRow(tbody, 8, 'No materials found.'); return; }
  materials.forEach((m) => {
    const tr = document.createElement('tr');
    const low = isLowStock(m);
    const active = Number(m.is_active) === 1;
    [
      m.material_name || '—',
      m.description || '—',
      `${m.quantity_available ?? 0} ${m.unit || ''}`,
      m.minimum_stock_level ?? '—',
      low ? el('span', 'badge badge-danger', 'LOW STOCK') : el('span', 'badge badge-success', 'OK'),
      statusBadge(active ? 'ACTIVE' : 'INACTIVE'),
      formatDateTime(m.last_updated),
    ].forEach((c) => {
      const td = document.createElement('td');
      if (c instanceof Node) td.appendChild(c); else td.textContent = c;
      tr.appendChild(td);
    });
    const actions = document.createElement('td');
    actions.style.whiteSpace = 'nowrap';
    const stock = el('button', 'btn btn-primary btn-sm', 'Stock');
    stock.type = 'button'; stock.addEventListener('click', () => openStockModal(m));
    const edit = el('button', 'btn btn-secondary btn-sm', 'Edit');
    edit.type = 'button'; edit.addEventListener('click', () => openMaterialModal(m));
    const del = el('button', 'btn btn-danger btn-sm', 'Delete');
    del.type = 'button'; del.addEventListener('click', () => deleteMaterial(m));
    actions.append(stock, edit, del);
    tr.appendChild(actions);
    tbody.appendChild(tr);
  });
}

function renderTransactionsTable() {
  const tbody = $('txn-tbody');
  if (!tbody) return;
  tbody.replaceChildren();
  if (!stockTxns.length) { emptyRow(tbody, 6, 'No stock transactions recorded.'); return; }
  stockTxns.forEach((tx) => {
    const tr = document.createElement('tr');
    const isIn = tx.transaction_type === 'STOCK_IN';
    [`#${tx.transaction_id}`, tx.material_name || `Material #${tx.material_id}`,
      el('span', `badge ${isIn ? 'badge-success' : 'badge-warning'}`, isIn ? 'STOCK IN' : 'STOCK OUT'),
      `${isIn ? '+' : '−'}${tx.quantity} ${tx.unit || ''}`,
      tx.manager_name || `Manager #${tx.manager_id}`,
      tx.notes || '—',
      formatDateTime(tx.created_at)]
      .forEach((c) => {
        const td = document.createElement('td');
        if (c instanceof Node) td.appendChild(c); else td.textContent = c;
        tr.appendChild(td);
      });
    tbody.appendChild(tr);
  });
}

function buildInventoryBody() {
  const body = $('inventory-body');
  if (!body || $('mat-toolbar')) return;
  body.innerHTML = `
    <div class="toolbar mb-3" id="mat-toolbar" style="display:flex;gap:10px;flex-wrap:wrap;">
      <input class="input search-input" type="search" id="mat-search" placeholder="Search materials…" style="max-width:240px;" />
      <select class="input" id="mat-filter" style="max-width:160px;">
        <option value="">All materials</option>
        <option value="1">Active only</option>
        <option value="0">Inactive only</option>
      </select>
      <label class="small" style="display:flex;align-items:center;gap:6px;"><input type="checkbox" id="mat-lowstock" /> Low stock only</label>
      <button type="button" class="btn btn-primary btn-sm" id="mat-add-btn" style="margin-left:auto;">+ Add Material</button>
    </div>
    <div class="table-wrap" style="border:none;border-radius:0;margin-bottom:20px;">
      <table class="data-table">
        <thead><tr><th>Name</th><th>Description</th><th>Available</th><th>Min Level</th><th>Stock</th><th>Status</th><th>Updated</th><th></th></tr></thead>
        <tbody id="materials-tbody"><tr><td colspan="8" class="muted" style="text-align:center;padding:28px;">Loading…</td></tr></tbody>
      </table>
    </div>
    <h4 class="mb-2">Stock Transactions</h4>
    <div class="toolbar mb-3" style="display:flex;gap:10px;flex-wrap:wrap;">
      <select class="input" id="txn-material" style="max-width:200px;"><option value="">All materials</option></select>
      <select class="input" id="txn-type" style="max-width:160px;">
        <option value="">All types</option><option value="STOCK_IN">Stock In</option><option value="STOCK_OUT">Stock Out</option>
      </select>
      <button type="button" class="btn btn-primary btn-sm" id="txn-add-btn">+ Record Transaction</button>
    </div>
    <div class="table-wrap" style="border:none;border-radius:0;">
      <table class="data-table">
        <thead><tr><th>ID</th><th>Material</th><th>Type</th><th>Qty</th><th>By</th><th>Notes</th><th>When</th></tr></thead>
        <tbody id="txn-tbody"><tr><td colspan="7" class="muted" style="text-align:center;padding:28px;">Loading…</td></tr></tbody>
      </table>
    </div>`;

  let timer = null;
  $('mat-search').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(loadMaterials, 300); });
  $('mat-filter').addEventListener('change', loadMaterials);
  $('mat-lowstock').addEventListener('change', loadMaterials);
  $('mat-add-btn').addEventListener('click', () => openMaterialModal(null));
  $('txn-material').addEventListener('change', loadStockTransactions);
  $('txn-type').addEventListener('change', loadStockTransactions);
  $('txn-add-btn').addEventListener('click', () => openStockModal(materials[0] || null));
}

function materialOptions(selectedId = '') {
  return materials.filter((m) => Number(m.is_active) === 1)
    .map((m) => `<option value="${m.material_id}" ${Number(selectedId) === Number(m.material_id) ? 'selected' : ''}>${escapeHtml(m.material_name)}</option>`).join('');
}

function openMaterialModal(m = null) {
  const isEdit = !!m;
  const body = document.createElement('form');
  body.innerHTML = `
    <div class="field"><label>Material Name *</label><input class="input" id="mat-name" required maxlength="100" value="${isEdit ? escapeHtml(m.material_name || '') : ''}" placeholder="e.g. Teak Wood" /></div>
    <div class="field"><label>Description</label><textarea class="input" id="mat-desc" rows="2" maxlength="2000" placeholder="Describe the material and its uses">${isEdit ? escapeHtml(m.description || '') : ''}</textarea></div>
    <div class="form-row">
      <div class="field"><label>Unit *</label><input class="input" id="mat-unit" required maxlength="30" placeholder="e.g. pieces, metres, kg, sheets" value="${isEdit ? escapeHtml(m.unit || '') : ''}" /></div>
      <div class="field"><label>Minimum Stock Level</label><input class="input" id="mat-min" type="number" min="0" step="0.01" value="${isEdit ? (m.minimum_stock_level ?? '') : ''}" placeholder="Enter the minimum stock quantity" /></div>
    </div>
    <div class="form-row">
      <div class="field"><label>Unit Cost (ETB)</label><input class="input" id="mat-cost" type="number" min="0" step="0.01" value="${isEdit ? (m.unit_cost ?? '') : ''}" placeholder="Enter the price per unit" /></div>
      <div class="field"><label>Status</label><select class="input" id="mat-active"><option value="1" ${!isEdit || Number(m.is_active) === 1 ? 'selected' : ''}>Active</option><option value="0" ${isEdit && Number(m.is_active) !== 1 ? 'selected' : ''}>Inactive</option></select></div>
    </div>
    ${isEdit ? `<div class="field"><label>Quantity on Hand</label><input class="input" value="${m.quantity_available ?? 0} ${escapeHtml(m.unit || '')}" disabled /><p class="small faint" style="margin:4px 0 0;">Use Record Transaction to change stock — quantities are never edited directly.</p></div>` : ''}`;
  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  footer.innerHTML = '<button type="button" class="btn btn-secondary" data-close>Cancel</button><button type="submit" class="btn btn-primary">' + (isEdit ? 'Save Material' : 'Add Material') + '</button>';
  const { close } = openModal({ title: isEdit ? `Edit ${m.material_name}` : 'Add Material', body, footer });

  const btn = footer.querySelector('button[type="submit"]');
  body.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearFormErrors(body);
    const nameEl = $('mat-name');
    const unitEl = $('mat-unit');
    const payload = {
      material_name: nameEl.value.trim(),
      description: $('mat-desc').value.trim() || null,
      unit: unitEl.value.trim(),
      minimum_stock_level: $('mat-min').value === '' ? null : $('mat-min').value,
      unit_cost: $('mat-cost').value === '' ? null : $('mat-cost').value,
      is_active: $('mat-active').value === '1',
    };
    if (!payload.material_name) { showFormError(body, 'Please enter the material name.', nameEl); return; }
    if (!payload.unit) { showFormError(body, 'Please enter the measurement unit.', unitEl); return; }
    await withButtonLoading(btn, isEdit ? 'Saving…' : 'Adding…', async () => {
      try {
        if (isEdit) await apiRequest(VERIFIED_ENDPOINTS.inventory.material(idSafe(m.material_id)), { method: 'PUT', body: payload });
        else await apiRequest(VERIFIED_ENDPOINTS.inventory.materials, { method: 'POST', body: payload });
        close(); toast(isEdit ? 'Inventory item updated successfully.' : 'Inventory item added successfully.', 'success');
        await loadMaterials();
      } catch (err) {
        showFormError(body, err?.message || 'Unable to save inventory item. Please try again.');
      }
    });
  });
}

function idSafe(v) { return encodeURIComponent(String(v)); }

async function deleteMaterial(m) {
  const ok = await confirmAction({
    title: 'Remove Material',
    message: `Remove "${m.material_name}"? Materials with stock history are deactivated instead of deleted.`,
    confirmLabel: 'Remove', danger: true,
  });
  if (!ok) return;
  try {
    await apiRequest(VERIFIED_ENDPOINTS.inventory.material(idSafe(m.material_id)), { method: 'DELETE' });
    toast('Material removed.', 'success');
    await loadInventory();
  } catch (err) { toast(err?.message || 'Remove failed.', 'error'); }
}

function openStockModal(presetMaterial = null) {
  const body = document.createElement('form');
  body.innerHTML = `
    <div class="field"><label>Material *</label><select class="input" id="txn-mat" required>${materialOptions(presetMaterial?.material_id)}</select></div>
    <div class="form-row">
      <div class="field"><label>Type *</label><select class="input" id="txn-dir"><option value="STOCK_IN">Stock In</option><option value="STOCK_OUT">Stock Out</option></select></div>
      <div class="field"><label>Quantity *</label><input class="input" id="txn-qty" type="number" min="0.01" step="0.01" required placeholder="Enter quantity" /></div>
    </div>
    <div class="field"><label>Notes</label><input class="input" id="txn-notes" maxlength="2000" placeholder="e.g. Initial stock, purchase, or workshop usage" /></div>`;
  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  footer.innerHTML = '<button type="button" class="btn btn-secondary" data-close>Cancel</button><button type="submit" class="btn btn-primary">Record</button>';
  const { close } = openModal({ title: 'Record Stock Transaction', body, footer });

  const btn = footer.querySelector('button[type="submit"]');
  body.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearFormErrors(body);
    const matEl = $('txn-mat');
    const qtyEl = $('txn-qty');
    const payload = {
      material_id: Number(matEl.value),
      transaction_type: $('txn-dir').value,
      quantity: qtyEl.value,
      notes: $('txn-notes').value.trim() || null,
    };
    if (!payload.material_id) { showFormError(body, 'Please select a material.', matEl); return; }
    if (!payload.quantity || Number(payload.quantity) <= 0) { showFormError(body, 'Please enter a quantity greater than zero.', qtyEl); return; }
    await withButtonLoading(btn, 'Recording…', async () => {
      try {
        await apiRequest(VERIFIED_ENDPOINTS.inventory.transactions, { method: 'POST', body: payload });
        close(); toast('Stock transaction recorded successfully.', 'success');
        await loadInventory();
      } catch (err) {
        showFormError(body, err?.message || 'Unable to record stock transaction.');
      }
    });
  });
}

/* ==============================
   Deliveries
   ============================== */

let deliveries = [];

const DELIVERY_STATUSES = ['pending', 'scheduled', 'delivered', 'cancelled'];

async function loadDeliveries() {
  try {
    const params = {};
    const st = document.getElementById('del-status')?.value;
    if (st) params.delivery_status = st;
    const res = await apiRequest(VERIFIED_ENDPOINTS.deliveries.list, { params });
    deliveries = Array.isArray(res.data) ? res.data : [];
    renderDeliveriesTable();
  } catch (err) {
    const tb = document.querySelector('#deliveries-tbody');
    if (tb) errorRow(tb, 8, err?.message || 'Unable to load deliveries.');
  }
}

function renderDeliveriesTable() {
  const tbody = $('deliveries-tbody');
  if (!tbody) return;
  tbody.replaceChildren();
  if (!deliveries.length) { emptyRow(tbody, 8, 'No deliveries found.'); return; }
  deliveries.forEach((d) => {
    const tr = document.createElement('tr');
    [`#${d.order_id}`, d.customer_name || `#${d.customer_id}`, d.product_name || '—',
      formatDate(d.expected_delivery_date), formatDate(d.actual_delivery_date),
      statusBadge(d.delivery_status || 'pending'), statusBadge(d.order_status),
      formatMoney(d.agreed_price ?? 0)]
      .forEach((c) => {
        const td = document.createElement('td');
        if (c instanceof Node) td.appendChild(c); else td.textContent = c;
        tr.appendChild(td);
      });
    const actions = document.createElement('td');
    actions.style.whiteSpace = 'nowrap';
    const upd = el('button', 'btn btn-secondary btn-sm', 'Update');
    upd.type = 'button';
    upd.addEventListener('click', () => openDeliveryModal(d));
    actions.appendChild(upd);
    tr.appendChild(actions);
    tbody.appendChild(tr);
  });
}

function buildDeliveriesBody() {
  const body = $('deliveries-body');
  if (!body || $('del-toolbar')) return;
  body.innerHTML = `
    <div class="toolbar mb-3" id="del-toolbar" style="display:flex;gap:10px;">
      <select class="input" id="del-status" style="max-width:180px;">
        <option value="">All delivery statuses</option>
        ${DELIVERY_STATUSES.map((s) => `<option value="${s}">${statusLabel(s)}</option>`).join('')}
      </select>
    </div>
    <div class="table-wrap" style="border:none;border-radius:0;">
      <table class="data-table">
        <thead><tr><th>Order</th><th>Customer</th><th>Product</th><th>Expected</th><th>Delivered</th><th>Delivery</th><th>Order</th><th>Price</th><th></th></tr></thead>
        <tbody id="deliveries-tbody"><tr><td colspan="9" class="muted" style="text-align:center;padding:28px;">Loading…</td></tr></tbody>
      </table>
    </div>`;
  $('del-status').addEventListener('change', loadDeliveries);
}

function openDeliveryModal(d) {
  const cur = d.delivery_status || 'pending';
  const allowed = { pending: ['scheduled', 'cancelled'], scheduled: ['delivered', 'cancelled'], delivered: [], cancelled: ['scheduled'] }[cur] || [];
  const body = document.createElement('form');
  body.innerHTML = `
    <div class="detail-grid mb-3">
      <div class="detail-item"><div class="detail-label">Order</div><div class="detail-value">#${d.order_id} — ${escapeHtml(d.product_name || '')}</div></div>
      <div class="detail-item"><div class="detail-label">Customer</div><div class="detail-value">${escapeHtml(d.customer_name || `#${d.customer_id}`)}</div></div>
      <div class="detail-item"><div class="detail-label">Current Status</div><div class="detail-value">${statusLabel(cur)}</div></div>
    </div>
    <div class="field"><label>Delivery Status *</label>
      <select class="input" id="del-new-status" required>
        <option value="${cur}">${statusLabel(cur)} (unchanged)</option>
        ${allowed.map((s) => `<option value="${s}">${statusLabel(s)}</option>`).join('')}
      </select></div>
    <div class="field"><label>Expected Delivery Date</label><input class="input" type="date" id="del-expected" value="${d.expected_delivery_date || ''}" /></div>
    ${cur === 'scheduled' ? '<div class="field"><label>Actual Delivery Date (defaults to today)</label><input class="input" type="date" id="del-actual" /></div>' : ''}`;
  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  footer.innerHTML = '<button type="button" class="btn btn-secondary" data-close>Cancel</button><button type="submit" class="btn btn-primary">Save</button>';
  const { close } = openModal({ title: `Delivery — Order #${d.order_id}`, body, footer });

  const btn = footer.querySelector('button[type="submit"]');
  body.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearFormErrors(body);
    const payload = {
      delivery_status: $('del-new-status').value,
      expected_delivery_date: $('del-expected').value || null,
    };
    const actual = document.getElementById('del-actual');
    if (actual && payload.delivery_status === 'delivered' && actual.value) {
      payload.actual_delivery_date = actual.value;
    }
    await withButtonLoading(btn, 'Saving…', async () => {
      try {
        await apiRequest(VERIFIED_ENDPOINTS.orders.delivery(d.order_id), { method: 'PUT', body: payload });
        close(); toast('Delivery updated successfully.', 'success');
        await Promise.all([loadDeliveries(), loadOrders(), loadDashboard()]);
      } catch (err) {
        showFormError(body, err?.message || 'Unable to update delivery.');
      }
    });
  });
}

/* ==============================
   Reports
   ============================== */

let reportData = null;

async function loadReports() {
  try {
    const params = {};
    const from = document.getElementById('report-from')?.value;
    const to = document.getElementById('report-to')?.value;
    if (from) params.from = from;
    if (to) params.to = to;
    const res = await apiRequest(VERIFIED_ENDPOINTS.reports.summary, { params });
    reportData = res.data || {};
    renderReports();
  } catch (err) {
    const body = $('reports-content') || $('reports-body');
    if (body) body.replaceChildren(el('p', 'small muted', err?.message || 'Unable to load report.'));
  }
}

function statCard(label, value, sub = '') {
  const card = el('div', 'card card-pad');
  card.style.padding = '14px 16px';
  card.append(el('div', 'kpi-label', label), el('div', 'kpi-value', String(value)), el('div', 'kpi-sub', sub));
  return card;
}

function cardHeader(title, sub = '') {
  const h = el('div', 'card-header');
  const inner = el('div');
  inner.appendChild(el('h3', null, title));
  if (sub) inner.appendChild(el('div', 'card-sub', sub));
  h.appendChild(inner);
  return h;
}

function renderReports() {
  const body = $('reports-content');
  if (!body || !reportData) return;
  const r = reportData;
  body.replaceChildren();

  const range = el('div', 'small muted mb-3',
    `Range: ${r.range?.from || '—'} → ${r.range?.to || '—'}`);
  body.appendChild(range);

  const grid = el('div', 'dash-grid');
  grid.style.gridTemplateColumns = 'repeat(auto-fit,minmax(220px,1fr))';

  // Orders
  const ordersCard = el('div', 'card');
  ordersCard.appendChild(cardHeader('Orders', 'Order pipeline in range'));
  const oBody = el('div', 'card-body');
  oBody.append(
    statCard('Created in range', r.orders?.created_in_range ?? 0),
    statCard('Priced total', formatMoney(r.orders?.priced_total_in_range ?? 0), 'Agreed prices, not revenue'),
    statCard('Outstanding balance', formatMoney(r.orders?.outstanding_balance ?? 0)),
  );
  const byStatus = el('div', 'mt-2');
  Object.entries(r.orders?.by_status || {}).forEach(([s, n]) => {
    byStatus.appendChild(el('div', 'small', `${statusLabel(s)}: ${n}`));
  });
  oBody.appendChild(byStatus);
  ordersCard.appendChild(oBody);
  grid.appendChild(ordersCard);

  // Revenue — only recorded payments count
  const revCard = el('div', 'card');
  revCard.appendChild(cardHeader('Revenue', 'Recorded payments only — unpaid orders are not revenue'));
  const rBody = el('div', 'card-body');
  rBody.append(
    statCard('Received in range', formatMoney(r.revenue?.received_in_range ?? 0)),
    statCard('Pending submissions', r.revenue?.pending_submissions ?? 0, formatMoney(r.revenue?.pending_submissions_amount ?? 0) + ' awaiting review'),
  );
  const payTypes = el('div', 'mt-2');
  Object.entries(r.revenue?.by_type || {}).forEach(([t, v]) => {
    payTypes.appendChild(el('div', 'small', `${t}: ${v.count} payment(s) — ${formatMoney(v.total)}`));
  });
  rBody.appendChild(payTypes);
  revCard.appendChild(rBody);
  grid.appendChild(revCard);

  // Tasks
  const tCard = el('div', 'card');
  tCard.appendChild(cardHeader('Production Tasks'));
  const tBody = el('div', 'card-body');
  tBody.append(
    statCard('Completed in range', r.tasks?.completed_in_range ?? 0),
  );
  const tStatus = el('div', 'mt-2');
  Object.entries(r.tasks?.by_status || {}).forEach(([s, n]) => {
    tStatus.appendChild(el('div', 'small', `${TASK_STATUS_LABEL[s] || s}: ${n}`));
  });
  tBody.appendChild(tStatus);
  tCard.appendChild(tBody);
  grid.appendChild(tCard);

  // Inventory
  const iCard = el('div', 'card');
  iCard.appendChild(cardHeader('Inventory'));
  const iBody = el('div', 'card-body');
  iBody.append(
    statCard('Materials (active/total)', `${r.inventory?.materials_active ?? 0} / ${r.inventory?.materials_total ?? 0}`),
    statCard('Low stock', r.inventory?.low_stock_count ?? 0),
    statCard('Transactions in range', r.inventory?.transactions_in_range ?? 0,
      `In: ${r.inventory?.stock_in_in_range ?? 0} · Out: ${r.inventory?.stock_out_in_range ?? 0}`),
  );
  iCard.appendChild(iBody);
  grid.appendChild(iCard);

  // Deliveries & appointments
  const dCard = el('div', 'card');
  dCard.appendChild(cardHeader('Deliveries & Appointments'));
  const dBody = el('div', 'card-body');
  const dList = el('div', 'mt-2');
  Object.entries(r.deliveries?.by_status || {}).forEach(([s, n]) => {
    dList.appendChild(el('div', 'small', `Delivery ${statusLabel(s)}: ${n}`));
  });
  Object.entries(r.appointments?.by_status || {}).forEach(([s, n]) => {
    dList.appendChild(el('div', 'small', `Appointment ${statusLabel(s)}: ${n}`));
  });
  dBody.appendChild(dList);
  dCard.appendChild(dBody);
  grid.appendChild(dCard);

  body.appendChild(grid);
}

function buildReportsBody() {
  const body = $('reports-body');
  if (!body || $('report-from')) return;
  body.innerHTML = `
    <div class="toolbar mb-3" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;">
      <div class="field" style="margin:0;"><label for="report-from">From</label><input class="input" type="date" id="report-from" /></div>
      <div class="field" style="margin:0;"><label for="report-to">To</label><input class="input" type="date" id="report-to" /></div>
      <button type="button" class="btn btn-primary btn-sm" id="report-apply">Apply</button>
    </div>
    <div id="reports-content"><p class="small muted">Loading report…</p></div>`;
  $('report-apply').addEventListener('click', loadReports);
}

/* ==============================
   Audit logs
   ============================== */

let auditLogs = [];

async function loadAuditLogs() {
  try {
    const params = {};
    const q = document.getElementById('audit-search')?.value?.trim();
    const action = document.getElementById('audit-action')?.value;
    if (q) params.search = q;
    if (action) params.action = action;
    params.limit = 200;
    const res = await apiRequest(VERIFIED_ENDPOINTS.auditLogs.list, { params });
    auditLogs = Array.isArray(res.data) ? res.data : [];
    renderAuditTable();
  } catch (err) {
    const tb = document.querySelector('#audit-tbody');
    if (tb) errorRow(tb, 7, err?.message || 'Unable to load audit logs.');
  }
}

function renderAuditTable() {
  const tbody = $('audit-tbody');
  if (!tbody) return;
  tbody.replaceChildren();
  if (!auditLogs.length) { emptyRow(tbody, 7, 'No audit events found.'); return; }
  auditLogs.forEach((l) => {
    const tr = document.createElement('tr');
    let summary = '—';
    try {
      const nv = l.new_values ? JSON.parse(l.new_values) : null;
      if (nv && typeof nv === 'object') summary = Object.keys(nv).slice(0, 4).join(', ') + (Object.keys(nv).length > 4 ? '…' : '');
    } catch { summary = '—'; }
    [formatDateTime(l.created_at), l.actor_name || l.actor_username || `User #${l.user_id}`,
      l.action || '—', l.entity_type || '—', l.entity_id ?? '—', summary]
      .forEach((v) => { const td = document.createElement('td'); td.textContent = v ?? '—'; tr.appendChild(td); });
    tbody.appendChild(tr);
  });
}

function buildAuditBody() {
  const body = $('audit-body');
  if (!body || $('audit-toolbar')) return;
  body.innerHTML = `
    <div class="toolbar mb-3" id="audit-toolbar" style="display:flex;gap:10px;">
      <input class="input search-input" type="search" id="audit-search" placeholder="Search audit log…" style="max-width:260px;" />
      <select class="input" id="audit-action" style="max-width:180px;">
        <option value="">All actions</option>
        <option value="LOGIN">Login</option><option value="LOGOUT">Logout</option>
        <option value="CREATE">Create</option><option value="UPDATE">Update</option><option value="DELETE">Delete</option>
        <option value="PAYMENT_APPROVE">Payment approve</option><option value="PAYMENT_REJECT">Payment reject</option>
      </select>
    </div>
    <div class="table-wrap" style="border:none;border-radius:0;">
      <table class="data-table">
        <thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Entity</th><th>ID</th><th>Summary</th></tr></thead>
        <tbody id="audit-tbody"><tr><td colspan="7" class="muted" style="text-align:center;padding:28px;">Loading…</td></tr></tbody>
      </table>
    </div>`;
  let timer = null;
  $('audit-search').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(loadAuditLogs, 300); });
  $('audit-action').addEventListener('change', loadAuditLogs);
}

/* ---- wire section builders before first load ---- */
buildTasksToolbar();
buildInventoryBody();
buildDeliveriesBody();
buildReportsBody();
buildAuditBody();
// populate transaction material filter after materials load
const origLoadInventory = loadInventory;
loadInventory = async function () {
  await origLoadInventory();
  const sel = $('txn-material');
  if (sel && sel.options.length <= 1) {
    materials.forEach((m) => sel.appendChild(new Option(`${m.material_name} (${m.quantity_available} ${m.unit || ''})`, String(m.material_id))));
  }
};

/* ==============================
   Profile
   ============================== */

(function renderProfile() {
  const set = (id, v) => { const n = $(id); if (n) n.textContent = v; };
  const paint = () => {
    set('profile-name', user.full_name || user.username || '—');
    set('profile-username', user.username || '—');
    set('profile-email', user.email || '—');
    set('profile-role', user.role || '—');
    set('profile-status', user.account_status || '—');
  };
  paint();
  renderProfileEdit($('profile-edit-note'), user, paint);
})();

await loadAll();
