// CraftFlow — Customer ("Spellseeker") dashboard shell.
// Sections: overview, booking, appointments, orders, history, payments, profile.

import { initShell } from './shell-base.js';
import { apiRequest } from '../core/api-client.js';
import { VERIFIED_ENDPOINTS } from '../core/endpoints.js';
import { renderProfileEdit } from '../ui/profile-edit.js';
import {
  escapeHtml, formatMoney, formatDate, formatTime, formatDateTime,
  statusBadge, statusLabel, todayLocalISO, isTerminalAppointment,
} from '../core/utils.js';
import { openModal, confirmAction, toast } from '../ui/overlays.js';
import { clearFormErrors, showFormError, withButtonLoading } from '../ui/form-feedback.js';
import { purposeSuggestionsForService } from '../core/service-purposes.js';

const SECTIONS = {
  overview: { title: 'Overview', subtitle: 'Your workshop activity at a glance' },
  booking: { title: 'Book Appointment', subtitle: 'Request a consultation or workshop visit' },
  appointments: { title: 'My Appointments', subtitle: 'Active appointment requests and bookings' },
  orders: { title: 'My Orders', subtitle: 'Custom orders and production status' },
  history: { title: 'Appointment History', subtitle: 'Completed, cancelled and past appointments' },
  payments: { title: 'Payments', subtitle: 'Payment submissions and receipts' },
  profile: { title: 'My Profile', subtitle: 'Your account details' },
};

const shell = await initShell({ role: 'CUSTOMER', sections: SECTIONS, onRefresh: loadAll });
if (!shell) throw new Error('unauthenticated');

const { user, showBanner, hideBanner } = shell;

let services = [];
let appointments = [];
let orders = [];
let payments = [];
let availabilityConfirmed = false;

const $ = (id) => document.getElementById(id);

/* ==============================
   Generic render helpers
   ============================== */

function el(tag, cls, text) {
  const node = document.createElement(tag);
  if (cls) node.className = cls;
  if (text !== undefined) node.textContent = text;
  return node;
}

function renderTable(tbody, rows, colspan, emptyText) {
  tbody.replaceChildren();
  if (!rows.length) {
    const tr = el('tr');
    const td = el('td', 'muted', emptyText);
    td.colSpan = colspan;
    td.style.textAlign = 'center';
    td.style.padding = '28px 14px';
    tr.appendChild(td);
    tbody.appendChild(tr);
    return;
  }
  rows.forEach((cells) => {
    const tr = el('tr');
    cells.forEach((cell) => {
      const td = document.createElement('td');
      if (cell instanceof Node) td.appendChild(cell);
      else td.textContent = cell ?? '—';
      tr.appendChild(td);
    });
    tbody.appendChild(tr);
  });
}

function renderErrorRow(tbody, colspan, message) {
  tbody.replaceChildren();
  const tr = el('tr');
  const td = el('td', 'muted', message);
  td.colSpan = colspan;
  td.style.textAlign = 'center';
  td.style.padding = '28px 14px';
  tr.appendChild(td);
  tbody.appendChild(tr);
}

function serviceName(id) {
  const s = services.find((x) => Number(x.id) === Number(id));
  return s ? (s.service_name || s.name || `Service #${id}`) : `Service #${id}`;
}

/* ==============================
   Data loaders
   ============================== */

async function loadDashboard() {
  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.dashboard.customer);
    const data = res.data || {};
    const stats = data.appointment_stats || {};
    const map = { pending: 'stat-pending', confirmed: 'stat-confirmed', completed: 'stat-completed', cancelled: 'stat-cancelled' };
    Object.entries(map).forEach(([k, id]) => { const n = $(id); if (n) n.textContent = String(stats[k] ?? 0); });

    const next = $('next-appointment');
    next.replaceChildren();
    const appt = data.next_appointment;
    if (!appt) {
      next.append(el('p', 'muted', 'No upcoming appointments.'), el('p', 'small faint mt-2', 'Book a consultation to get started.'));
    } else {
      next.append(
        el('h4', null, serviceName(appt.service_id)),
        el('p', 'mt-2', `${formatDate(appt.appointment_date)} · ${formatTime(appt.start_time)} – ${formatTime(appt.end_time)}`),
        el('p', 'small muted mt-2', `Status: ${statusLabel(appt.status)}`),
      );
      const badgeWrap = el('div', 'mt-3');
      badgeWrap.appendChild(statusBadge(appt.status));
      next.appendChild(badgeWrap);
    }
  } catch (err) {
    showBanner(err?.message || 'Unable to load dashboard summary.', true);
  }
}

async function loadServices() {
  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.services.list);
    services = Array.isArray(res.data) ? res.data : [];
    const select = $('booking-service');
    select.replaceChildren();
    select.appendChild(new Option('Select a service', ''));
    services.filter((s) => Number(s.is_active) === 1).forEach((s) => {
      select.appendChild(new Option(`${s.service_name || s.name} — ${s.duration_minutes} min`, String(s.id)));
    });
    renderServicesCatalog();
  } catch (err) {
    showBanner(err?.message || 'Unable to load services.', true);
  }
}

function renderServicesCatalog() {
  const grid = $('services-grid');
  if (!grid) return;
  grid.replaceChildren();
  const active = services.filter((s) => Number(s.is_active) === 1);
  if (!active.length) {
    grid.appendChild(el('p', 'muted', 'No services are currently available.'));
    return;
  }
  active.forEach((s) => {
    const card = el('div', 'card card-pad');
    card.style.display = 'flex';
    card.style.flexDirection = 'column';
    card.style.gap = '8px';
    card.append(
      el('h3', null, s.service_name || s.name || 'Service'),
      el('p', 'small muted', s.description || 'Workshop service'),
      el('p', 'small', `${s.duration_minutes} minutes`),
    );
    const btn = el('button', 'btn btn-primary btn-sm mt-2', 'Book this service');
    btn.type = 'button';
    btn.addEventListener('click', () => {
      shell.showSection('booking');
      const sel = $('booking-service');
      sel.value = String(s.id);
      sel.dispatchEvent(new Event('change'));
      $('booking-purpose')?.focus();
    });
    card.appendChild(btn);
    grid.appendChild(card);
  });
}

async function loadAppointments() {
  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.appointments.list);
    const data = res.data;
    appointments = Array.isArray(data) ? data : (data?.appointments || []);
    renderAppointmentsTable();
    renderHistoryTable();
  } catch (err) {
    showBanner(err?.message || 'Unable to load appointments.', true);
  }
}

function appointmentRowCells(a, { history = false } = {}) {
  const cells = [
    `#${a.id}`,
    serviceName(a.service_id),
    `${formatDate(a.appointment_date)} · ${formatTime(a.start_time)}–${formatTime(a.end_time)}`,
    a.purpose || '—',
  ];
  if (!history) cells.push(statusBadge(a.status));
  else cells.push(statusBadge(a.status));
  return cells;
}

function renderAppointmentsTable() {
  const tbody = $('appointments-tbody');
  const active = appointments.filter((a) => !isTerminalAppointment(a.status));
  const rows = active.map((a) => {
    const tr = document.createElement('tr');
    const cells = appointmentRowCells(a);
    cells.forEach((c) => {
      const td = document.createElement('td');
      if (c instanceof Node) td.appendChild(c); else td.textContent = c;
      tr.appendChild(td);
    });
    const actions = document.createElement('td');
    actions.style.whiteSpace = 'nowrap';

    const viewBtn = el('button', 'btn btn-secondary btn-sm', 'Details');
    viewBtn.type = 'button';
    viewBtn.addEventListener('click', () => showAppointmentDetails(a));
    actions.appendChild(viewBtn);

    const st = String(a.status || '').toUpperCase();
    if (['PENDING', 'CONFIRMED', 'RESCHEDULE_REQUESTED'].includes(st)) {
      const reschedBtn = el('button', 'btn btn-ghost btn-sm', 'Reschedule');
      reschedBtn.type = 'button';
      reschedBtn.title = 'Request a new time (manager approval required)';
      reschedBtn.addEventListener('click', () => openRescheduleRequest(a));
      actions.appendChild(reschedBtn);
    }
    if (!['COMPLETED', 'NO_SHOW', 'CANCELLED', 'REJECTED'].includes(st)) {
      const cancelBtn = el('button', 'btn btn-danger btn-sm', 'Cancel');
      cancelBtn.type = 'button';
      cancelBtn.addEventListener('click', () => cancelAppointment(a));
      actions.appendChild(cancelBtn);
    }
    tr.appendChild(actions);
    return tr;
  });
  tbody.replaceChildren();
  if (!rows.length) {
    const tr = el('tr');
    const td = el('td', 'muted', 'You have no active appointments.');
    td.colSpan = 6; td.style.textAlign = 'center'; td.style.padding = '28px 14px';
    tr.appendChild(td); tbody.appendChild(tr);
  } else rows.forEach((r) => tbody.appendChild(r));
}

function renderHistoryTable() {
  const tbody = $('history-tbody');
  const past = appointments.filter((a) => isTerminalAppointment(a.status));
  const rows = past.map((a) => {
    const tr = document.createElement('tr');
    [
      `#${a.id}`,
      serviceName(a.service_id),
      formatDate(a.appointment_date),
      a.purpose || '—',
      statusBadge(a.status),
    ].forEach((c) => {
      const td = document.createElement('td');
      if (c instanceof Node) td.appendChild(c); else td.textContent = c;
      tr.appendChild(td);
    });
    const actions = document.createElement('td');
    const viewBtn = el('button', 'btn btn-secondary btn-sm', 'Details');
    viewBtn.type = 'button';
    viewBtn.addEventListener('click', () => showAppointmentDetails(a));
    actions.appendChild(viewBtn);
    tr.appendChild(actions);
    return tr;
  });
  tbody.replaceChildren();
  if (!rows.length) {
    const tr = el('tr');
    const td = el('td', 'muted', 'No appointment history yet.');
    td.colSpan = 6; td.style.textAlign = 'center'; td.style.padding = '28px 14px';
    tr.appendChild(td); tbody.appendChild(tr);
  } else rows.forEach((r) => tbody.appendChild(r));
}

async function showAppointmentDetails(a) {
  const body = el('div');
  const grid = el('div', 'detail-grid');
  const items = [
    ['Appointment', `#${a.id}`],
    ['Service', serviceName(a.service_id)],
    ['Date', formatDate(a.appointment_date)],
    ['Time', `${formatTime(a.start_time)} – ${formatTime(a.end_time)}`],
    ['Purpose', a.purpose || '—'],
    ['Status', statusLabel(a.status)],
    ['Description', a.description || '—'],
    ['Manager Notes', a.manager_notes || '—'],
    ['Created', formatDateTime(a.created_at)],
  ];
  items.forEach(([label, value]) => {
    const item = el('div', 'detail-item');
    item.append(el('div', 'detail-label', label), el('div', 'detail-value', value));
    grid.appendChild(item);
  });
  body.appendChild(grid);

  const histBox = el('div', 'mt-4');
  histBox.appendChild(el('h4', 'small', 'Status History'));
  const histList = el('div', 'mt-2');
  histList.innerHTML = '<p class="small muted">Loading history…</p>';
  histBox.appendChild(histList);
  body.appendChild(histBox);

  const { close } = openModal({
    title: `Appointment #${a.id}`,
    sub: serviceName(a.service_id),
    wide: true,
    body,
    footer: `<button type="button" class="btn btn-secondary" data-close>Close</button>`,
  });

  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.appointments.history(a.id));
    const rows = Array.isArray(res.data) ? res.data : [];
    histList.replaceChildren();
    if (!rows.length) {
      histList.appendChild(el('p', 'small muted', 'No status changes recorded.'));
    } else {
      const tbl = el('table', 'data-table');
      tbl.innerHTML = `<thead><tr><th>When</th><th>From</th><th>To</th><th>Reason</th></tr></thead>`;
      const tb = document.createElement('tbody');
      rows.forEach((h) => {
        const tr = document.createElement('tr');
        [formatDateTime(h.created_at), h.old_status || '—', h.new_status || '—', h.change_reason || '—']
          .forEach((v) => { const td = document.createElement('td'); td.textContent = v; tr.appendChild(td); });
        tb.appendChild(tr);
      });
      tbl.appendChild(tb);
      histList.appendChild(tbl);
    }
  } catch {
    histList.replaceChildren(el('p', 'small muted', 'History unavailable.'));
  }
}

async function cancelAppointment(a) {
  const ok = await confirmAction({
    title: 'Cancel Appointment',
    message: `Cancel appointment #${a.id} (${serviceName(a.service_id)} on ${formatDate(a.appointment_date)})? This cannot be undone.`,
    confirmLabel: 'Cancel Appointment',
    danger: true,
  });
  if (!ok) return;
  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.appointments.cancel(a.id), {
      method: 'PUT', body: { reason: 'Cancelled by customer' },
    });
    toast(res?.message || 'Appointment cancelled.', 'success');
    await Promise.all([loadAppointments(), loadDashboard()]);
  } catch (err) {
    toast(err?.message || 'Unable to cancel appointment.', 'error');
  }
}

function openRescheduleRequest(a) {
  const body = document.createElement('form');
  body.innerHTML = `
    <div class="form-row">
      <div class="field"><label for="rs-date">New Date</label><input class="input" type="date" id="rs-date" required placeholder="Select new date" /></div>
      <div class="field"><label for="rs-start">Start Time</label><input class="input" type="time" id="rs-start" required placeholder="Select start time" /></div>
    </div>
    <div class="form-row">
      <div class="field"><label for="rs-end">End Time</label><input class="input" type="time" id="rs-end" required placeholder="Select end time" /></div>
      <div class="field"><label for="rs-note">Note (optional)</label><input class="input" type="text" id="rs-note" maxlength="300" placeholder="Reason for rescheduling" /></div>
    </div>
    <p class="small faint">Reschedule requests require manager approval. Status becomes “Reschedule Requested”.</p>`;

  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  footer.innerHTML = `<button type="button" class="btn btn-secondary" data-close>Cancel</button><button type="submit" form="rs-form" class="btn btn-primary">Send Request</button>`;
  body.id = 'rs-form';

  const { close } = openModal({ title: `Reschedule Appointment #${a.id}`, body, footer });
  const btn = footer.querySelector('button[type="submit"]');
  body.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearFormErrors(body);
    const dateEl = $('rs-date');
    const startEl = $('rs-start');
    const endEl = $('rs-end');
    if (!dateEl.value) { showFormError(body, 'Please select a new appointment date.', dateEl); return; }
    if (!startEl.value) { showFormError(body, 'Please select a start time.', startEl); return; }
    if (!endEl.value || endEl.value <= startEl.value) { showFormError(body, 'End time must be later than start time.', endEl); return; }
    const payload = {
      appointment_date: dateEl.value,
      start_time: `${startEl.value}:00`,
      end_time: `${endEl.value}:00`,
    };
    await withButtonLoading(btn, 'Sending…', async () => {
      try {
        await apiRequest(VERIFIED_ENDPOINTS.appointments.reschedule(a.id), { method: 'PUT', body: payload });
        close();
        toast('Reschedule request submitted for manager approval.', 'success');
        await Promise.all([loadAppointments(), loadDashboard()]);
      } catch (err) {
        showFormError(body, err?.message || 'Unable to submit reschedule request.');
      }
    });
  });
}

/* ==============================
   Orders
   ============================== */

async function loadOrders() {
  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.orders.list);
    const data = res.data;
    orders = Array.isArray(data) ? data : (data?.orders || []);
    renderOrdersTable();
    renderOverviewRecentOrders();
    renderPaymentOrderOptions();
  } catch (err) {
    renderErrorRow($('orders-tbody'), 8, err?.message || 'Unable to load orders.');
  }
}

function renderOrdersTable() {
  const tbody = $('orders-tbody');
  const rows = orders.map((o) => {
    const tr = document.createElement('tr');
    [
      `#${o.order_id}`,
      o.product_name || '—',
      String(o.quantity ?? '—'),
      formatDate(o.created_at),
      formatMoney(o.agreed_price),
      formatMoney(o.remaining_balance ?? o.remaining_balance === 0 ? 0 : null),
      statusBadge(o.order_status),
      o.payment_status ? statusBadge(o.payment_status) : '—',
    ].forEach((c) => {
      const td = document.createElement('td');
      if (c instanceof Node) td.appendChild(c); else td.textContent = c;
      tr.appendChild(td);
    });
    const actions = document.createElement('td');
    const viewBtn = el('button', 'btn btn-secondary btn-sm', 'Details');
    viewBtn.type = 'button';
    viewBtn.addEventListener('click', () => showOrderDetails(o));
    actions.appendChild(viewBtn);
    tr.appendChild(actions);
    return tr;
  });
  tbody.replaceChildren();
  if (!rows.length) {
    const tr = el('tr');
    const td = el('td', 'muted', 'You have not submitted any custom orders.');
    td.colSpan = 9; td.style.textAlign = 'center'; td.style.padding = '28px 14px';
    tr.appendChild(td); tbody.appendChild(tr);
  } else rows.forEach((r) => tbody.appendChild(r));
}

function renderOverviewRecentOrders() {
  const wrap = $('recent-orders');
  if (!wrap) return;
  wrap.replaceChildren();
  const recent = [...orders].sort((a, b) => String(b.created_at).localeCompare(String(a.created_at))).slice(0, 5);
  if (!recent.length) {
    wrap.appendChild(el('p', 'muted small', 'No orders yet.'));
    return;
  }
  const tbl = el('table', 'data-table');
  tbl.innerHTML = `<thead><tr><th>Order</th><th>Item</th><th>Status</th><th>Balance</th></tr></thead>`;
  const tb = document.createElement('tbody');
  recent.forEach((o) => {
    const tr = document.createElement('tr');
    [`#${o.order_id}`, o.product_name || '—', statusBadge(o.order_status), o.remaining_balance != null ? formatMoney(o.remaining_balance) : 'Awaiting price']
      .forEach((c) => {
        const td = document.createElement('td');
        if (c instanceof Node) td.appendChild(c); else td.textContent = c;
        tr.appendChild(td);
      });
    tb.appendChild(tr);
  });
  tbl.appendChild(tb);
  wrap.appendChild(tbl);
}

function showOrderDetails(o) {
  const items = [
    ['Order', `#${o.order_id}`], ['Product', o.product_name || '—'], ['Quantity', String(o.quantity ?? '—')],
    ['Order Date', formatDate(o.created_at)], ['Expected Delivery', formatDate(o.expected_delivery_date)],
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
  items.forEach(([label, value]) => {
    const item = el('div', 'detail-item');
    item.append(el('div', 'detail-label', label), el('div', 'detail-value', value));
    grid.appendChild(item);
  });
  openModal({
    title: `Order #${o.order_id}`,
    sub: o.product_name || '', wide: true, body: grid,
    footer: `<button type="button" class="btn btn-secondary" data-close>Close</button>`,
  });
}

$('order-form')?.addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = e.target;
  clearFormErrors(form);
  const fd = new FormData(form);
  const payload = {
    product_name: String(fd.get('product_name') || '').trim(),
    quantity: Number(fd.get('quantity')),
    order_description: String(fd.get('order_description') || '').trim(),
    design_details: String(fd.get('design_details') || '').trim(),
    dimensions: String(fd.get('dimensions') || '').trim(),
    material_requirements: String(fd.get('material_requirements') || '').trim(),
    color: String(fd.get('color') || '').trim(),
    special_requests: String(fd.get('special_requests') || '').trim(),
  };
  if (!payload.product_name) { showFormError(form, 'Please enter the product name.', $('order-product')); return; }
  if (!Number.isInteger(payload.quantity) || payload.quantity < 1) { showFormError(form, 'Please enter a quantity of 1 or more.', $('order-quantity')); return; }
  await withButtonLoading($('order-submit'), 'Submitting…', async () => {
    try {
      const res = await apiRequest(VERIFIED_ENDPOINTS.orders.create, { method: 'POST', body: payload });
      toast(res?.message || 'Custom order submitted successfully.', 'success');
      form.reset();
      await loadOrders();
      shell.showSection('orders');
    } catch (err) {
      showFormError(form, err?.message || 'Unable to submit order. Please try again.');
    }
  });
});

/* ==============================
   Payments
   ============================== */

async function loadPayments() {
  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.payments.list);
    const data = res.data;
    payments = Array.isArray(data) ? data : (data?.submissions || []);
    renderPaymentsTable();
    renderPaymentKpis();
  } catch (err) {
    renderErrorRow($('payments-tbody'), 7, err?.message || 'Unable to load payments.');
  }
}

function renderPaymentsTable() {
  const tbody = $('payments-tbody');
  const rows = payments.map((p) => {
    const tr = document.createElement('tr');
    [
      `#${p.submission_id}`,
      `${p.product_name || 'Order'} (#${p.order_id})`,
      formatMoney(p.amount),
      (p.payment_method || '—').replace(/_/g, ' '),
      (p.payment_type || '—'),
      statusBadge(p.status),
      formatDate(p.submitted_at),
    ].forEach((c) => {
      const td = document.createElement('td');
      if (c instanceof Node) td.appendChild(c); else td.textContent = c;
      tr.appendChild(td);
    });
    return tr;
  });
  tbody.replaceChildren();
  if (!rows.length) {
    const tr = el('tr');
    const td = el('td', 'muted', 'No payment submissions yet.');
    td.colSpan = 7; td.style.textAlign = 'center'; td.style.padding = '28px 14px';
    tr.appendChild(td); tbody.appendChild(tr);
  } else rows.forEach((r) => tbody.appendChild(r));
}

function renderPaymentKpis() {
  const approved = payments.filter((p) => p.status === 'APPROVED');
  const totalPaid = approved.reduce((s, p) => s + Number(p.amount || 0), 0);
  const pending = payments.filter((p) => p.status === 'PENDING');
  const pendingAmt = pending.reduce((s, p) => s + Number(p.amount || 0), 0);
  const set = (id, v) => { const n = $(id); if (n) n.textContent = v; };
  set('pay-total-paid', formatMoney(totalPaid));
  set('pay-pending-amount', pending.length ? formatMoney(pendingAmt) : '—');
  set('pay-receipts', String(approved.length));
}

function renderPaymentOrderOptions() {
  const sel = $('payment-order');
  if (!sel) return;
  sel.replaceChildren();
  sel.appendChild(new Option('Select an order', ''));
  orders.forEach((o) => {
    if (o.remaining_balance == null) return;
    sel.appendChild(new Option(`#${o.order_id} — ${o.product_name || 'Order'} (balance ${formatMoney(o.remaining_balance)})`, String(o.order_id)));
  });
}

$('payment-form')?.addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = e.target;
  clearFormErrors(form);
  const fd = new FormData(form);
  const payload = {
    order_id: Number(fd.get('order_id')),
    amount: String(fd.get('amount') || '').trim(),
    payment_method: String(fd.get('payment_method') || '').trim(),
    payment_type: String(fd.get('payment_type') || '').trim(),
    transaction_reference: String(fd.get('transaction_reference') || '').trim(),
  };
  if (!payload.order_id) { showFormError(form, 'Please select an order.', $('payment-order')); return; }
  if (!payload.amount || Number(payload.amount) <= 0) { showFormError(form, 'Please enter a valid payment amount.', $('payment-amount')); return; }
  if (!payload.payment_type) { showFormError(form, 'Please select a payment type.', $('payment-type')); return; }
  if (!payload.payment_method) { showFormError(form, 'Please select a payment method.', $('payment-method')); return; }
  await withButtonLoading($('payment-submit'), 'Submitting…', async () => {
    try {
      const res = await apiRequest(VERIFIED_ENDPOINTS.payments.create, { method: 'POST', body: payload });
      toast(res?.message || 'Payment submitted successfully.', 'success');
      form.reset();
      await Promise.all([loadPayments(), loadOrders()]);
    } catch (err) {
      showFormError(form, err?.message || 'Unable to submit payment. Please try again.');
    }
  });
});

/* ==============================
   Booking
   ============================== */

const bookingForm = $('booking-form');
const serviceSelect = $('booking-service');
const dateInput = $('booking-date');
const startInput = $('booking-start-time');
const endInput = $('booking-end-time');
const purposeInput = $('booking-purpose');
const bookingMsg = $('booking-message');
const purposeSuggestionsSelect = $('booking-purpose-suggestions');

function renderPurposeSuggestions(serviceName, selectEl, purposeEl) {
  if (!selectEl) return;
  selectEl.replaceChildren();
  selectEl.appendChild(new Option('Purpose suggestions…', ''));
  for (const suggestion of purposeSuggestionsForService(serviceName)) {
    selectEl.appendChild(new Option(suggestion, suggestion));
  }
  // Do not clear purposeEl.value: keep whatever the user has already typed.
}

function selectedServiceName() {
  const svc = selectedService();
  return svc ? (svc.service_name || svc.name || '') : '';
}

function bookingMsg2(text, type = 'info') {
  if (!bookingMsg) return;
  bookingMsg.textContent = text;
  bookingMsg.dataset.state = type;
  bookingMsg.className = `form-message ${type === 'error' ? 'error' : type === 'success' ? 'success' : 'info'}`;
}

function selectedService() {
  return services.find((s) => Number(s.id) === Number(serviceSelect?.value));
}

function calcEndTime() {
  const svc = selectedService();
  const start = startInput?.value;
  if (!svc || !start || !endInput) return;
  const [h, m] = start.split(':').map(Number);
  const total = h * 60 + m + Number(svc.duration_minutes);
  const eh = Math.floor(total / 60); const em = total % 60;
  if (eh >= 24) { endInput.value = ''; bookingMsg2('Appointment cannot extend beyond midnight.', 'error'); return; }
  endInput.value = `${String(eh).padStart(2, '0')}:${String(em).padStart(2, '0')}`;
  availabilityConfirmed = false;
}

function invalidateAvailability() {
  availabilityConfirmed = false;
  bookingMsg2('Details changed — check availability again before submitting.');
}

function validateBooking() {
  if (!serviceSelect?.value) throw new Error('Please select a service.');
  if (!dateInput?.value) throw new Error('Please select a date.');
  if (!startInput?.value || !endInput?.value) throw new Error('Please select start and end times.');
  if (!purposeInput?.value.trim()) throw new Error('Please enter the purpose of your appointment.');
  if (purposeInput.value.trim().length > 200) throw new Error('Purpose cannot exceed 200 characters.');
  if (dateInput.value < todayLocalISO()) throw new Error('Appointment date cannot be in the past.');
  if (endInput.value <= startInput.value) throw new Error('End time must be later than start time.');
}

$('check-availability-btn')?.addEventListener('click', async () => {
  try {
    validateBooking();
    const btn = $('check-availability-btn');
    btn.disabled = true;
    bookingMsg2('Checking availability…');
    const res = await apiRequest(VERIFIED_ENDPOINTS.appointments.availability, {
      params: {
        appointment_date: dateInput.value,
        start_time: `${startInput.value}:00`,
        end_time: `${endInput.value}:00`,
      },
    });
    const data = res.data || {};
    availabilityConfirmed = !!data.available;
    bookingMsg2(data.available
      ? 'This time slot is available. You can submit your request.'
      : (data.reason || 'This time is unavailable. Please choose another.'),
      data.available ? 'success' : 'error');
  } catch (err) {
    availabilityConfirmed = false;
    bookingMsg2(err?.message || 'Availability check failed.', 'error');
  } finally {
    $('check-availability-btn').disabled = false;
  }
});

bookingForm?.addEventListener('submit', async (e) => {
  e.preventDefault();
  try {
    validateBooking();
    if (!availabilityConfirmed) throw new Error('Please check appointment availability before submitting.');
    const btn = $('submit-booking-btn');
    btn.disabled = true; btn.textContent = 'Submitting…';
    const res = await apiRequest(VERIFIED_ENDPOINTS.appointments.create, {
      method: 'POST',
      body: {
        service_id: Number(serviceSelect.value),
        appointment_date: dateInput.value,
        start_time: `${startInput.value}:00`,
        end_time: `${endInput.value}:00`,
        purpose: purposeInput.value.trim(),
        description: String($('booking-description')?.value || '').trim(),
      },
    });
    bookingForm.reset();
    availabilityConfirmed = false;
    bookingMsg2(res?.message || 'Appointment request submitted.', 'success');
    await Promise.all([loadAppointments(), loadDashboard()]);
    shell.showSection('appointments');
  } catch (err) {
    availabilityConfirmed = false;
    bookingMsg2(err?.message || 'Unable to submit booking.', 'error');
  } finally {
    const btn = $('submit-booking-btn');
    btn.disabled = false; btn.textContent = 'Submit Request';
  }
});

serviceSelect?.addEventListener('change', () => {
  calcEndTime();
  renderPurposeSuggestions(selectedServiceName(), purposeSuggestionsSelect, purposeInput);
});
startInput?.addEventListener('change', calcEndTime);
purposeSuggestionsSelect?.addEventListener('change', () => {
  if (purposeSuggestionsSelect.value) {
    purposeInput.value = purposeSuggestionsSelect.value;
    purposeInput.dispatchEvent(new Event('input'));
  }
});
[dateInput, startInput, endInput, purposeInput, $('booking-description')].forEach((n) => n?.addEventListener('input', invalidateAvailability));
renderPurposeSuggestions(selectedServiceName(), purposeSuggestionsSelect, purposeInput);

/* ==============================
   Profile
   ============================== */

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

/* ==============================
   Init
   ============================== */

async function loadAll() {
  hideBanner();
  await Promise.allSettled([loadDashboard(), loadServices(), loadAppointments(), loadOrders(), loadPayments()]);
}

await loadAll();
