// Drop-in Customers loader & renderer for frontend/manager/dashboard.html
import { VERIFIED_ENDPOINTS, UNVERIFIED_MODULES } from '../assets/js/core/endpoints.js';
import { apiRequest } from '../assets/js/core/api-client.js';

export async function loadCustomers(state, safeLoad) {
  const rows = await safeLoad(VERIFIED_ENDPOINTS.customers.list, ['customers', 'items']);
  if (rows) state.customers = rows;
}

export function renderCustomers(state, statusBadge, onInspect) {
  const tbody = document.getElementById('customersTbody');
  if (!tbody) return;
  tbody.textContent = '';

  for (const c of state.customers) {
    const tr = document.createElement('tr');

    const tdId = document.createElement('td');
    tdId.textContent = `#${c.id}`;

    const tdName = document.createElement('td');
    tdName.textContent = c.name || c.full_name || c.email || '—';

    const tdEmail = document.createElement('td');
    tdEmail.textContent = c.email || '—';

    const tdStatus = document.createElement('td');
    tdStatus.appendChild(statusBadge(c.status || 'ACTIVE'));

    const tdAct = document.createElement('td');
    tdAct.style.display = 'flex';
    tdAct.style.gap = '6px';

    const toggleBtn = document.createElement('button');
    toggleBtn.className = 'btn btn-sm';
    toggleBtn.textContent = 'Toggle Status';
    toggleBtn.onclick = async () => {
      const next = String(c.status || '').toUpperCase() === 'ACTIVE' ? 'INACTIVE' : 'ACTIVE';
      if (!state.previewMode) {
        await apiRequest(VERIFIED_ENDPOINTS.customers.status, {
          params: { id: c.id },
          body: { status: next }
        });
      }
      c.status = next;
      renderCustomers(state, statusBadge, onInspect);
    };

    const inspectBtn = document.createElement('button');
    inspectBtn.className = 'btn btn-sm';
    inspectBtn.textContent = 'Orders & Appts';
    inspectBtn.onclick = () => onInspect(c);

    tdAct.append(toggleBtn, inspectBtn);
    tr.append(tdId, tdName, tdEmail, tdStatus, tdAct);
    tbody.appendChild(tr);
  }
}

export async function inspectCustomerActivity(customerId) {
  const [orders, appointments] = await Promise.all([
    apiRequest(VERIFIED_ENDPOINTS.customers.orders, { params: { id: customerId } }),
    apiRequest(VERIFIED_ENDPOINTS.customers.appointments, { params: { id: customerId } })
  ]);
  return { orders, appointments };
}