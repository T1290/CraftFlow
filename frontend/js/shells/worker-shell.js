// CraftFlow — Worker ("Forge Hearth") dashboard shell.
// Sections: overview, appointments, today, completed, tasks, profile.
// Workers only see appointments assigned to them (enforced by the backend).

import { initShell } from './shell-base.js';
import { apiRequest } from '../core/api-client.js';
import { VERIFIED_ENDPOINTS } from '../core/endpoints.js';
import { renderProfileEdit } from '../ui/profile-edit.js';
import {
  formatMoney, formatDate, formatTime, formatDateTime,
  statusBadge, statusLabel, todayLocalISO, isTerminalAppointment,
} from '../core/utils.js';
import { openModal, confirmAction, toast } from '../ui/overlays.js';
import { withButtonLoading } from '../ui/form-feedback.js';

const SECTIONS = {
  overview: { title: 'Overview', subtitle: 'Your assigned workshop work' },
  appointments: { title: 'My Appointments', subtitle: 'All appointments assigned to you' },
  today: { title: "Today's Schedule", subtitle: 'Appointments scheduled for today' },
  completed: { title: 'Completed Work', subtitle: 'Finished appointments' },
  tasks: { title: 'Tasks', subtitle: 'Production task management' },
  profile: { title: 'My Profile', subtitle: 'Your worker account' },
};

const shell = await initShell({ role: 'WORKER', sections: SECTIONS, onRefresh: loadAll });
if (!shell) throw new Error('unauthenticated');

const { user, showBanner, hideBanner } = shell;
const $ = (id) => document.getElementById(id);

let appointments = [];
let servicesMap = {};

function el(tag, cls, text) {
  const n = document.createElement(tag);
  if (cls) n.className = cls;
  if (text !== undefined) n.textContent = text;
  return n;
}

function serviceName(id) { return servicesMap[id] || `Service #${id}`; }

async function loadServices() {
  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.services.list);
    const list = Array.isArray(res.data) ? res.data : [];
    servicesMap = Object.fromEntries(list.map((s) => [s.id, s.service_name || s.name || `Service #${s.id}`]));
  } catch { servicesMap = {}; }
}

async function loadDashboard() {
  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.dashboard.worker);
    const data = res.data || {};
    const set = (id, v) => { const n = $(id); if (n) n.textContent = String(v); };
    set('kpi-today', (data.today_appointments || []).length);
    set('kpi-upcoming', (data.upcoming_appointments || []).length);
    set('kpi-completed', data.completed_count ?? 0);
    set('kpi-total', appointments.length || (data.today_appointments || []).length + (data.upcoming_appointments || []).length);
    renderTodayList(data.today_appointments || []);
    renderUpcomingList(data.upcoming_appointments || []);
  } catch (err) {
    showBanner(err?.message || 'Unable to load worker dashboard.', true);
  }
}

async function loadAppointments() {
  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.appointments.list);
    const data = res.data;
    appointments = Array.isArray(data) ? data : (data?.appointments || []);
    renderAllTables();
  } catch (err) {
    showBanner(err?.message || 'Unable to load appointments.', true);
  }
}

function apptCells(a) {
  return [
    `#${a.id}`,
    serviceName(a.service_id),
    a.customer_name || `Customer #${a.customer_id}`,
    `${formatDate(a.appointment_date)} ${formatTime(a.start_time)}`,
    `${formatTime(a.start_time)}–${formatTime(a.end_time)}`,
    a.purpose || '—',
    statusBadge(a.status),
  ];
}

function actionButtons(a, { allowComplete = true } = {}) {
  const td = document.createElement('td');
  td.style.whiteSpace = 'nowrap';
  const view = el('button', 'btn btn-secondary btn-sm', 'Details');
  view.type = 'button';
  view.addEventListener('click', () => showDetails(a));
  td.appendChild(view);
  const st = String(a.status || '').toUpperCase();
  if (allowComplete && ['CONFIRMED', 'RESCHEDULE_REQUESTED'].includes(st)) {
    const done = el('button', 'btn btn-success btn-sm', 'Complete');
    done.type = 'button';
    done.addEventListener('click', () => completeAppointment(a));
    td.appendChild(done);
  }
  return td;
}

function renderRows(tbody, list, { allowComplete = true, emptyText = 'Nothing here yet.' } = {}) {
  tbody.replaceChildren();
  if (!list.length) {
    const tr = el('tr');
    const td = el('td', 'muted', emptyText);
    td.colSpan = 8; td.style.textAlign = 'center'; td.style.padding = '28px 14px';
    tr.appendChild(td); tbody.appendChild(tr);
    return;
  }
  list.forEach((a) => {
    const tr = document.createElement('tr');
    apptCells(a).forEach((c) => {
      const td = document.createElement('td');
      if (c instanceof Node) td.appendChild(c); else td.textContent = c;
      tr.appendChild(td);
    });
    tr.appendChild(actionButtons(a, { allowComplete }));
    tbody.appendChild(tr);
  });
}

function renderAllTables() {
  const active = appointments.filter((a) => !isTerminalAppointment(a.status));
  const completed = appointments.filter((a) => a.status === 'COMPLETED');
  const today = todayLocalISO();
  const todayList = appointments.filter((a) => a.appointment_date === today && !isTerminalAppointment(a.status));
  renderRows($('appointments-tbody'), active, { emptyText: 'No active appointments assigned.' });
  renderRows($('today-tbody'), todayList, { emptyText: 'No appointments today.' });
  renderRows($('completed-tbody'), completed, { allowComplete: false, emptyText: 'No completed appointments yet.' });
}

function renderTodayList(list) {
  const wrap = $('today-schedule');
  if (!wrap) return;
  wrap.replaceChildren();
  if (!list.length) { wrap.appendChild(el('p', 'muted small', 'No appointments scheduled today.')); return; }
  list.forEach((a) => {
    const card = el('div', 'card card-pad');
    card.style.padding = '14px 16px';
    card.style.marginBottom = '10px';
    card.append(
      el('div', null, `${formatTime(a.start_time)} – ${formatTime(a.end_time)} · ${serviceName(a.service_id)}`),
      el('div', 'small muted mt-2', `${a.customer_name || `Customer #${a.customer_id}`} — ${a.purpose || ''}`),
    );
    const bw = el('div', 'mt-2'); bw.appendChild(statusBadge(a.status));
    card.appendChild(bw);
    wrap.appendChild(card);
  });
}

function renderUpcomingList(list) {
  const wrap = $('upcoming-list');
  if (!wrap) return;
  wrap.replaceChildren();
  if (!list.length) { wrap.appendChild(el('p', 'muted small', 'No upcoming appointments.')); return; }
  list.slice(0, 6).forEach((a) => {
    const card = el('div', 'card card-pad');
    card.style.padding = '14px 16px';
    card.style.marginBottom = '10px';
    card.append(
      el('div', null, `${formatDate(a.appointment_date)} · ${serviceName(a.service_id)}`),
      el('div', 'small muted mt-2', `${formatTime(a.start_time)} · ${a.customer_name || `Customer #${a.customer_id}`}`),
    );
    const bw = el('div', 'mt-2'); bw.appendChild(statusBadge(a.status));
    card.appendChild(bw);
    wrap.appendChild(card);
  });
}

async function completeAppointment(a) {
  const ok = await confirmAction({
    title: 'Complete Appointment',
    message: `Mark appointment #${a.id} (${serviceName(a.service_id)} on ${formatDate(a.appointment_date)}) as completed?`,
    confirmLabel: 'Mark Completed',
  });
  if (!ok) return;
  try {
    await apiRequest(VERIFIED_ENDPOINTS.appointments.complete(a.id), { method: 'PUT' });
    toast('Appointment marked completed.', 'success');
    await Promise.all([loadAppointments(), loadDashboard()]);
  } catch (err) {
    toast(err?.message || 'Unable to complete appointment.', 'error');
  }
}

async function showDetails(a) {
  const items = [
    ['Appointment', `#${a.id}`], ['Service', serviceName(a.service_id)],
    ['Customer', a.customer_name || `#${a.customer_id}`],
    ['Date', formatDate(a.appointment_date)],
    ['Time', `${formatTime(a.start_time)} – ${formatTime(a.end_time)}`],
    ['Purpose', a.purpose || '—'], ['Description', a.description || '—'],
    ['Status', statusLabel(a.status)], ['Manager Notes', a.manager_notes || '—'],
    ['Created', formatDateTime(a.created_at)],
  ];
  const grid = el('div', 'detail-grid');
  items.forEach(([l, v]) => {
    const item = el('div', 'detail-item');
    item.append(el('div', 'detail-label', l), el('div', 'detail-value', v));
    grid.appendChild(item);
  });

  const histWrap = el('div', 'mt-4');
  histWrap.appendChild(el('h4', 'small', 'Status History'));
  const histList = el('div', 'mt-2');
  histList.innerHTML = '<p class="small muted">Loading…</p>';
  grid.parentElement; // noop
  const body = el('div');
  body.appendChild(grid); body.appendChild(histWrap); histWrap.appendChild(histList);

  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  const st = String(a.status || '').toUpperCase();
  if (['CONFIRMED', 'RESCHEDULE_REQUESTED'].includes(st)) {
    const done = el('button', 'btn btn-success', 'Mark Completed');
    done.type = 'button';
    done.addEventListener('click', async () => {
      done.disabled = true;
      try {
        await apiRequest(VERIFIED_ENDPOINTS.appointments.complete(a.id), { method: 'PUT' });
        toast('Appointment marked completed.', 'success');
        done.closest('dialog')?.close();
        await Promise.all([loadAppointments(), loadDashboard()]);
      } catch (err) { toast(err?.message || 'Unable to complete.', 'error'); done.disabled = false; }
    });
    footer.appendChild(done);
  }
  footer.insertAdjacentHTML('beforeend', '<button type="button" class="btn btn-secondary" data-close>Close</button>');

  openModal({ title: `Appointment #${a.id}`, sub: serviceName(a.service_id), wide: true, body, footer });

  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.appointments.history(a.id));
    const rows = Array.isArray(res.data) ? res.data : [];
    histList.replaceChildren();
    if (!rows.length) { histList.appendChild(el('p', 'small muted', 'No status changes recorded.')); return; }
    const tbl = el('table', 'data-table');
    tbl.innerHTML = '<thead><tr><th>When</th><th>From</th><th>To</th><th>Reason</th></tr></thead>';
    const tb = document.createElement('tbody');
    rows.forEach((h) => {
      const tr = document.createElement('tr');
      [formatDateTime(h.created_at), h.old_status || '—', h.new_status || '—', h.change_reason || '—']
        .forEach((v) => { const td = document.createElement('td'); td.textContent = v; tr.appendChild(td); });
      tb.appendChild(tr);
    });
    tbl.appendChild(tb); histList.appendChild(tbl);
  } catch { histList.replaceChildren(el('p', 'small muted', 'History unavailable.')); }
}

/* ---- Tasks ---- */
let tasks = [];

const TASK_STATUS_LABEL = {
  assigned: 'Assigned', in_progress: 'In Progress', completed: 'Completed',
  delayed: 'Delayed', cancelled: 'Cancelled',
};
const TASK_STATUS_CLS = {
  assigned: 'badge-secondary', in_progress: 'badge-warning', completed: 'badge-success',
  delayed: 'badge-danger', cancelled: 'badge-neutral',
};
const TASK_PRIORITY_CLS = { urgent: 'badge-danger', high: 'badge-warning', normal: 'badge-info', low: 'badge-neutral' };
const WORKER_TASK_NEXT = {
  assigned: ['in_progress'],
  in_progress: ['completed'],
  delayed: ['in_progress'],
};

function taskBadge(s) {
  return el('span', `badge ${TASK_STATUS_CLS[s] || 'badge-neutral'}`, TASK_STATUS_LABEL[s] || s);
}

function buildTasksBody() {
  const body = $('tasks-body');
  if (!body || $('tasks-tbody')) return;
  body.innerHTML = `
    <div class="table-wrap" style="border:none;border-radius:0;">
      <table class="data-table">
        <thead><tr><th>ID</th><th>Order</th><th>Description</th><th>Priority</th><th>Status</th><th>Progress</th><th>Start</th><th>Due</th><th></th></tr></thead>
        <tbody id="tasks-tbody"><tr><td colspan="9" class="muted" style="text-align:center;padding:28px;">Loading…</td></tr></tbody>
      </table>
    </div>`;
}

async function loadTasks() {
  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.tasks.list);
    tasks = Array.isArray(res.data) ? res.data : [];
    renderTasksTable();
  } catch (err) {
    const tb = $('tasks-tbody');
    if (tb) {
      tb.replaceChildren();
      const tr = el('tr');
      const td = el('td', 'muted', err?.message || 'Unable to load tasks.');
      td.colSpan = 9; td.style.textAlign = 'center'; td.style.padding = '28px 14px';
      tr.appendChild(td); tb.appendChild(tr);
    }
  }
}

function renderTasksTable() {
  const tbody = $('tasks-tbody');
  if (!tbody) return;
  tbody.replaceChildren();
  if (!tasks.length) {
    const tr = el('tr');
    const td = el('td', 'muted', 'No production tasks assigned to you.');
    td.colSpan = 9; td.style.textAlign = 'center'; td.style.padding = '28px 14px';
    tr.appendChild(td); tbody.appendChild(tr);
    return;
  }
  tasks.forEach((t) => {
    const tr = document.createElement('tr');
    [`#${t.task_id}`, `#${t.order_id} — ${t.order_product || ''}`,
      t.task_description || '—',
      el('span', `badge ${TASK_PRIORITY_CLS[t.priority] || 'badge-neutral'}`, (t.priority || 'normal').toUpperCase()),
      taskBadge(t.task_status),
      `${t.progress_percentage ?? 0}%`,
      formatDate(t.start_date), formatDate(t.due_date)]
      .forEach((c) => {
        const td = document.createElement('td');
        if (c instanceof Node) td.appendChild(c); else td.textContent = c;
        tr.appendChild(td);
      });
    const actions = document.createElement('td');
    actions.style.whiteSpace = 'nowrap';
    const view = el('button', 'btn btn-secondary btn-sm', 'Details');
    view.type = 'button';
    view.addEventListener('click', () => showTaskDetails(t));
    actions.appendChild(view);
    const next = WORKER_TASK_NEXT[t.task_status] || [];
    next.forEach((ns) => {
      const b = el('button', `btn ${ns === 'completed' ? 'btn-success' : 'btn-primary'} btn-sm`,
        ns === 'completed' ? 'Complete' : 'Start');
      b.type = 'button';
      b.addEventListener('click', () => updateTaskStatus(t, ns, b));
      actions.appendChild(b);
    });
    tr.appendChild(actions);
    tbody.appendChild(tr);
  });
}

async function updateTaskStatus(t, newStatus, btn = null) {
  const payload = { task_status: newStatus };
  if (newStatus === 'completed') payload.progress_percentage = 100;
  if (newStatus === 'in_progress' && Number(t.progress_percentage) === 0) payload.progress_percentage = 10;
  await withButtonLoading(btn, 'Updating…', async () => {
    try {
      await apiRequest(VERIFIED_ENDPOINTS.tasks.update(t.task_id), { method: 'PUT', body: payload });
      toast(`Task #${t.task_id} marked ${TASK_STATUS_LABEL[newStatus] || newStatus}.`, 'success');
      await loadTasks();
    } catch (err) {
      toast(err?.message || 'Unable to update task.', 'error');
    }
  });
}

function showTaskDetails(t) {
  const items = [
    ['Task', `#${t.task_id}`], ['Order', `#${t.order_id} — ${t.order_product || ''}`],
    ['Description', t.task_description || '—'],
    ['Instructions', t.production_instructions || '—'],
    ['Priority', (t.priority || 'normal').toUpperCase()],
    ['Status', TASK_STATUS_LABEL[t.task_status] || t.task_status],
    ['Progress', `${t.progress_percentage ?? 0}%`],
    ['Start Date', formatDate(t.start_date)], ['Due Date', formatDate(t.due_date)],
    ['Problem Report', t.problem_report || '—'],
    ['Completed', formatDate(t.completion_date)],
  ];
  const grid = el('div', 'detail-grid');
  items.forEach(([l, v]) => {
    const item = el('div', 'detail-item');
    item.append(el('div', 'detail-label', l), el('div', 'detail-value', v));
    grid.appendChild(item);
  });

  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  const next = WORKER_TASK_NEXT[t.task_status] || [];
  next.forEach((ns) => {
    const b = el('button', `btn ${ns === 'completed' ? 'btn-success' : 'btn-primary'}`, ns === 'completed' ? 'Mark Completed' : 'Start Task');
    b.type = 'button';
    b.addEventListener('click', async () => {
      b.disabled = true;
      try {
        await updateTaskStatus(t, ns);
        b.closest('dialog')?.close();
      } catch { b.disabled = false; }
    });
    footer.appendChild(b);
  });
  footer.insertAdjacentHTML('beforeend', '<button type="button" class="btn btn-secondary" data-close>Close</button>');

  openModal({ title: `Task #${t.task_id}`, sub: t.order_product || '', wide: true, body: grid, footer });
}

/* ---- Profile ---- */
(function renderProfile() {
  const set = (id, v) => { const n = $(id); if (n) n.textContent = v; };
  const paint = () => {
    set('profile-name', user.full_name || user.username || '—');
    set('profile-username', user.username || '—');
    set('profile-email', user.email || '—');
    set('profile-phone', user.phone_number || '—');
    set('profile-role', user.role || '—');
  };
  paint();
  renderProfileEdit($('profile-edit-note'), user, paint);
})();

buildTasksBody();

async function loadAll() {
  hideBanner();
  await Promise.allSettled([loadServices(), loadAppointments(), loadDashboard(), loadTasks()]);
}

await loadAll();
