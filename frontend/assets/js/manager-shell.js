"use strict";

/* =========================================
   CRAFTFLOW - MANAGER DASHBOARD
   ========================================= */

const API_BASE = "../../../backend/index.php/api";
const DASHBOARD_URL = "../../index.html";

const nav = document.getElementById("mgr-nav");
const sidebar = document.querySelector(".mgr-sidebar");
const sidebarToggle = document.getElementById("manager-sidebar-toggle");

const pageTitle = document.getElementById("mgr-page-title");
const pageSubtitle = document.getElementById("mgr-page-subtitle");

const statusBanner = document.getElementById("mgr-status-banner");

const refreshButton = document.getElementById("mgr-refresh-btn");
const logoutButton = document.getElementById("mgr-logout-btn");
const menuButton = document.getElementById("mgr-menu-btn");
const primaryAction = document.getElementById("mgr-primary-action");

const modal = document.getElementById("mgr-modal");
const modalTitle = document.getElementById("mgr-modal-title");
const modalBody = document.getElementById("mgr-modal-body");
const modalCancel = document.getElementById("mgr-modal-cancel");

const pageInformation = {
    overview: {
        title: "Dashboard Overview",
        subtitle: "Live workshop operations and summaries"
    },
    orders: {
        title: "Order Management",
        subtitle: "Review and manage customer orders"
    },
    appointments: {
        title: "Appointment Management",
        subtitle: "Manage workshop appointments"
    },
    workers: {
        title: "Worker Management",
        subtitle: "Manage workshop workers"
    },
    tasks: {
        title: "Task Management",
        subtitle: "Monitor and assign workshop tasks"
    },
    inventory: {
        title: "Inventory Management",
        subtitle: "Monitor workshop materials and stock"
    },
    services: {
        title: "Service Management",
        subtitle: "Manage available workshop services"
    },
    payments: {
        title: "Payment Management",
        subtitle: "Review customer payments"
    },
    deliveries: {
        title: "Delivery Management",
        subtitle: "Monitor customer deliveries"
    },
    reports: {
        title: "Reports",
        subtitle: "Review workshop performance"
    },
    customers: {
        title: "Customer Management",
        subtitle: "View registered customers"
    },
    audit: {
        title: "Activity History",
        subtitle: "Review system activities"
    }
};

let currentUser = null;
let activeSection = "overview";

nav?.querySelectorAll(".mgr-nav-item").forEach((item) => {
    const label = item.textContent.trim().replace(/\s+/g, " ");
    const words = label.split(" ");

    const shortLabel = words.length > 1
        ? words.map((word) => word[0]).join("").slice(0, 2).toUpperCase()
        : label.slice(0, 1).toUpperCase();

    item.dataset.shortLabel = shortLabel;
    item.title = label;
    item.setAttribute("aria-label", label);
});
// Appointment management state
let servicesMap = {};
let appointmentsList = [];
let currentAction = null; // 'approve' | 'reject' | 'reschedule' | 'assign'
let currentAppointmentId = null;

function trim(str) {
    return (str || '').trim();
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

/* =========================================
   API REQUEST HELPER
   ========================================= */

async function apiRequest(endpoint, options = {}) {
    const response = await fetch(`${API_BASE}${endpoint}`, {
        ...options,
        credentials: "include",
        headers: {
            Accept: "application/json",
            ...(options.body ? { "Content-Type": "application/json" } : {}),
            ...(options.headers || {})
        }
    });

    let result;
    try {
        result = await response.json();
    } catch {
        throw new Error("The server returned an invalid response.");
    }

    if (!response.ok || result.success === false) {
        const error = new Error(
            result.message || `Request failed (${response.status}).`
        );
        error.status = response.status;
        throw error;
    }

    return result;
}

/* =========================================
   STATUS MESSAGE & MODAL
   ========================================= */

function showStatus(message, type = "success") {
    if (!statusBanner) return;

    statusBanner.textContent = message;
    statusBanner.className = `mgr-banner ${type}`;
    statusBanner.classList.remove("hidden");
}

function hideStatus() {
    statusBanner?.classList.add("hidden");
}

function showWorkerStatus(message, type = "success") {
    const workersStatusBanner = document.getElementById("workers-status-banner");
    if (!workersStatusBanner) return;

    workersStatusBanner.textContent = message;
    workersStatusBanner.className = `mgr-banner ${type}`;
    workersStatusBanner.classList.remove("hidden");
}

function openNoticeModal(title, message) {
    if (!modal || typeof modal.showModal !== "function") {
        showStatus(message, "error");
        return;
    }

    if (modalTitle) modalTitle.textContent = title;
    if (modalBody) {
        modalBody.replaceChildren();
        const p = document.createElement("p");
        p.textContent = message;
        modalBody.appendChild(p);
    }

    if (!modal.open) modal.showModal();
}

modalCancel?.addEventListener("click", () => {
    modal?.close();
});

/* =========================================
   NAVIGATION
   ========================================= */

function showSection(sectionName) {
    const information = pageInformation[sectionName];
    if (!information) return;

    activeSection = sectionName;

    document.querySelectorAll(".mgr-section").forEach(section => {
        section.classList.toggle("active", section.id === `section-${sectionName}`);
    });

    document.querySelectorAll(".mgr-nav-item").forEach(button => {
        button.classList.toggle("active", button.dataset.section === sectionName);
    });

    if (pageTitle) pageTitle.textContent = information.title;
    if (pageSubtitle) pageSubtitle.textContent = information.subtitle;

    sidebar?.classList.remove("open");

    // Load data for the section when it becomes active
    if (sectionName === "services") {
        loadServices();
    } else if (sectionName === "customers") {
        loadCustomers();
    }
}

nav?.addEventListener("click", event => {
    const button = event.target.closest(".mgr-nav-item");
    if (!button) return;
    showSection(button.dataset.section);
});

menuButton?.addEventListener("click", () => {
    sidebar?.classList.toggle("open");
});
sidebarToggle?.addEventListener("click", () => {
    const collapsed = sidebar?.classList.toggle("collapsed") ?? false;

    sidebarToggle.textContent = collapsed ? "›" : "‹";

    const label = collapsed ? "Expand sidebar" : "Collapse sidebar";

    sidebarToggle.setAttribute("aria-label", label);
    sidebarToggle.title = label;
});

/* =========================================
   USER SESSION
   ========================================= */

async function verifyManagerSession() {
    try {
        const result = await apiRequest("/auth/me");
        const user = result.data?.user ?? result.data;

        if (!user || !user.role) {
            throw new Error("User information is unavailable.");
        }

        if (!["MANAGER"].includes(user.role)) {
            window.location.replace(DASHBOARD_URL);
            return false;
        }

        currentUser = user;

        const nameElement = document.getElementById("mgr-user-name");
        const emailElement = document.getElementById("mgr-user-email");
        const roleElement = document.getElementById("mgr-role-label");

        if (nameElement) {
            nameElement.textContent = user.full_name || user.username || "Manager";
        }
        if (emailElement) {
            emailElement.textContent = user.email || "";
        }
        if (roleElement) {
            roleElement.textContent = String(user.role).toUpperCase();
        }

        return true;
    } catch {
        window.location.replace(DASHBOARD_URL);
        return false;
    }
}

/* =========================================
   DASHBOARD STATISTICS & RENDERERS
   ========================================= */

function updateStatistics(data) {
    const stats = data.appointment_stats || {};
    const orderStats = data.order_stats || {};
    const userStats = data.user_stats || {};

    const appointmentCount =
        Number(stats.pending || 0) + Number(stats.confirmed || 0);

    const apptEl = document.getElementById("kpi-appointments");
    if (apptEl) apptEl.textContent = String(appointmentCount);

    const totalOrdersEl = document.getElementById("kpi-total-orders");
    if (totalOrdersEl) totalOrdersEl.textContent = String(orderStats.total || 0);

    const pendingOrdersEl = document.getElementById("kpi-pending-orders");
    if (pendingOrdersEl) pendingOrdersEl.textContent = String(orderStats.pending || 0);

    const productionOrdersEl = document.getElementById("kpi-production-orders");
    if (productionOrdersEl) productionOrdersEl.textContent = String(orderStats.in_progress || 0);

    const completedOrdersEl = document.getElementById("kpi-completed-orders");
    if (completedOrdersEl) completedOrdersEl.textContent = String(orderStats.completed || 0);

    const customersEl = document.getElementById("kpi-customers");
    if (customersEl) customersEl.textContent = String(userStats.customers || 0);

    const workersEl = document.getElementById("kpi-workers");
    if (workersEl) workersEl.textContent = String(userStats.workers || 0);
}

function renderEmptyRow(tbody, colSpan, message) {
    const row = document.createElement("tr");
    const cell = document.createElement("td");
    cell.colSpan = colSpan;
    cell.className = "mgr-empty";
    cell.textContent = message;
    row.appendChild(cell);
    tbody.appendChild(row);
}

function renderAppointments(appointments) {
    const tbody = document.getElementById("appointments-tbody");
    if (!tbody) return;

    tbody.replaceChildren();

    if (!Array.isArray(appointments) || !appointments.length) {
        renderEmptyRow(tbody, 5, "No appointments scheduled today.");
        return;
    }

    appointments.forEach(appointment => {
        const row = document.createElement("tr");
        const values = [
            `${appointment.appointment_date || ""} ${appointment.start_time || ""}`.trim() || "--",
            appointment.customer_name || "Unknown customer",
            appointment.service_name || "Appointment",
            appointment.status || "Unknown",
            "--"
        ];

        values.forEach(value => {
            const cell = document.createElement("td");
            cell.textContent = String(value);
            row.appendChild(cell);
        });

        tbody.appendChild(row);
    });
}

function renderLowStockAlerts(materials) {
    const count = Array.isArray(materials) ? materials.length : 0;

    if (count > 0) {
        showStatus(
            `${count} material(s) are currently at or below their minimum stock level.`,
            "error"
        );
    } 
}

async function loadServices() {
    try {
        const result = await apiRequest("/services?include_inactive=true");
        servicesList = result.data || [];
        renderServicesTable(servicesList);
    } catch (error) {
        showStatus("Unable to load services.", "error");
        servicesList = [];
        renderServicesTable([]);
    }
}

async function loadServicesMap() {
    try {
        const result = await apiRequest("/services?include_inactive=true");
        const services = result.data || [];
        servicesMap = {};
        services.forEach(s => {
            servicesMap[s.id] = s.service_name || `Service #${s.id}`;
        });
    } catch (error) {
        servicesMap = {};
        console.error("Unable to load services map:", error);
    }
}

/* =========================================
   SERVICE MANAGEMENT
   ========================================= */

let servicesList = [];
let currentServiceId = null;
let currentServiceAction = null; // 'create' | 'update'

async function loadServicesWithFilters() {
    const searchInput = document.getElementById("services-search");
    const statusSelect = document.getElementById("services-status");
    const searchTerm = searchInput ? searchInput.value.toLowerCase() : '';
    const statusFilter = statusSelect ? statusSelect.value : '';

    const filtered = servicesList.filter(service => {
        const name = (service.service_name || '').toLowerCase();
        const desc = (service.description || '').toLowerCase();
        const matchSearch = name.includes(searchTerm) || desc.includes(searchTerm);

        const isActive = service.is_active === true || Number(service.is_active) === 1;
        const matchStatus = statusFilter === ''
            || (statusFilter === 'ACTIVE' && isActive)
            || (statusFilter === 'INACTIVE' && !isActive);

        return matchSearch && matchStatus;
    });

    renderServicesTable(filtered);
}

function renderServicesTable(services) {
    const tbody = document.getElementById("services-tbody");
    if (!tbody) return;

    tbody.replaceChildren();

    if (!Array.isArray(services) || !services.length) {
        renderEmptyRow(tbody, 5, "No services found.");
        return;
    }

    services.forEach(service => {
        const row = document.createElement("tr");
        const isActive = service.is_active === true || Number(service.is_active) === 1;

        const values = [
            service.service_name || "Unnamed service",
            service.description || "No description",
            service.duration_minutes != null ? `${service.duration_minutes} minutes` : "--",
            isActive ? "Available" : "Unavailable"
        ];

        values.forEach((value, index) => {
            const cell = document.createElement("td");
            cell.textContent = String(value);
            if (index === 3) {
                cell.className = isActive ? "mgr-status-success" : "mgr-status-danger";
            }
            row.appendChild(cell);
        });

        const actionsCell = document.createElement("td");
        actionsCell.style.display = 'flex';
        actionsCell.style.gap = '4px';
        actionsCell.style.flexWrap = 'wrap';
        actionsCell.style.justifyContent = 'center';

        const editBtn = document.createElement("button");
        editBtn.textContent = 'Edit';
        editBtn.className = 'mgr-btn mgr-btn-outline';
        editBtn.style.fontSize = '11px';
        editBtn.style.padding = '4px 8px';
        editBtn.onclick = () => openServiceModal(service.id);
        actionsCell.appendChild(editBtn);

        const statusBtn = document.createElement("button");
        statusBtn.textContent = isActive ? 'Deactivate' : 'Activate';
        statusBtn.className = 'mgr-btn ' + (isActive ? 'mgr-btn-outline' : 'mgr-btn-primary');
        statusBtn.style.fontSize = '11px';
        statusBtn.style.padding = '4px 8px';
        statusBtn.onclick = () => toggleServiceStatus(service.id, isActive);
        actionsCell.appendChild(statusBtn);

        const deleteBtn = document.createElement("button");
        deleteBtn.textContent = 'Delete';
        deleteBtn.className = 'mgr-btn mgr-btn-ghost';
        deleteBtn.style.fontSize = '11px';
        deleteBtn.style.padding = '4px 8px';
        deleteBtn.style.color = 'var(--danger, #dc2626)';
        deleteBtn.onclick = () => deleteService(service.id);
        actionsCell.appendChild(deleteBtn);

        row.appendChild(actionsCell);
        tbody.appendChild(row);
    });
}

async function loadServices() {
    try {
        const result = await apiRequest("/services?include_inactive=true");
        servicesList = result.data || [];
        renderServicesTable(servicesList);
    } catch (error) {
        showStatus("Unable to load services.", "error");
        servicesList = [];
        renderServicesTable([]);
    }
}

function openServiceModal(serviceId) {
    currentServiceId = serviceId;
    currentServiceAction = serviceId ? 'update' : 'create';

    // Build form HTML
    const isCreate = !serviceId;
    const formHtml = `
        <label for="service-modal-name">Service Name</label>
        <input type="text" id="service-modal-name" class="mgr-input" placeholder="Enter service name" ${isCreate ? 'required' : ''} value="${serviceId ? '' : ''}">
        <label for="service-modal-description">Description</label>
        <textarea id="service-modal-description" class="mgr-input" rows="2" placeholder="Service description">${serviceId ? '' : ''}</textarea>
        <label for="service-modal-duration">Duration (minutes)</label>
        <input type="number" id="service-modal-duration" class="mgr-input" min="1" placeholder="60" ${isCreate ? 'required' : ''} value="60">
        <label for="service-modal-status">Availability</label>
        <select id="service-modal-status" class="mgr-input">
            <option value="1" ${serviceId ? '' : 'selected'}>Available</option>
            <option value="0">Unavailable</option>
        </select>
    `;

    if (!modal || !modalTitle || !modalBody) return;

    modalTitle.textContent = isCreate ? "Add Service" : "Edit Service";
    modalBody.replaceChildren();

    const container = document.createElement('div');
    container.innerHTML = formHtml;
    modalBody.appendChild(container);

    // If editing, load existing service data
    if (!isCreate) {
        const service = servicesList.find(s => s.id === serviceId);
        if (service) {
            document.getElementById("service-modal-name").value = service.service_name || "";
            document.getElementById("service-modal-description").value = service.description || "";
            document.getElementById("service-modal-duration").value = service.duration_minutes || 60;
            document.getElementById("service-modal-status").value = service.is_active === true || Number(service.is_active) === 1 ? '1' : '0';
        }
    }

    modalCancel.textContent = 'Cancel';
    modalCancel.onclick = () => { modal?.close(); currentServiceId = null; currentServiceAction = null; };

    // Remove existing confirm button
    const existingConfirm = modalBody.querySelector('.service-confirm-btn');
    if (existingConfirm) existingConfirm.remove();

    const confirmBtn = document.createElement('button');
    confirmBtn.textContent = isCreate ? 'Add Service' : 'Save Changes';
    confirmBtn.className = 'mgr-btn mgr-btn-primary service-confirm-btn';
    confirmBtn.style.marginTop = '16px';
    confirmBtn.onclick = () => {
        if (isCreate) {
            executeCreateService();
        } else {
            executeUpdateService();
        }
        modal?.close();
        currentServiceId = null;
        currentServiceAction = null;
    };
    modalBody.appendChild(confirmBtn);

    if (!modal.open) modal.showModal();
}

async function executeCreateService() {
    const name = document.getElementById("service-modal-name").value;
    const description = document.getElementById("service-modal-description").value;
    const duration = document.getElementById("service-modal-duration").value;
    const isActive = document.getElementById("service-modal-status").value === '1';

    if (!name || trim(name) === '') {
        showStatus("Service name is required.", "error");
        return;
    }

    if (!duration || !/^\d+$/.test(duration) || parseInt(duration, 10) <= 0) {
        showStatus("Duration must be a positive number.", "error");
        return;
    }

    try {
        await apiRequest("/services", {
            method: "POST",
            body: JSON.stringify({
                service_name: name,
                duration_minutes: parseInt(duration, 10),
                description: description || null,
                is_active: isActive,
            }),
        });
        showStatus("Service created successfully.", "success");
        await loadServices();
        await loadServicesMap();
    } catch (error) {
        showStatus(error.message || "Failed to create service.", "error");
    }
}

async function executeUpdateService() {
    if (!currentServiceId) return;

    const name = document.getElementById("service-modal-name").value;
    const description = document.getElementById("service-modal-description").value;
    const duration = document.getElementById("service-modal-duration").value;
    const isActive = document.getElementById("service-modal-status").value === '1';

    if (!name || trim(name) === '') {
        showStatus("Service name is required.", "error");
        return;
    }

    try {
        await apiRequest(`/services/${currentServiceId}`, {
            method: "PUT",
            body: JSON.stringify({
                service_name: name,
                duration_minutes: parseInt(duration, 10),
                description: description || null,
                is_active: isActive,
            }),
        });
        showStatus("Service updated successfully.", "success");
        await loadServices();
        await loadServicesMap();
    } catch (error) {
        showStatus(error.message || "Failed to update service.", "error");
    }
}

async function toggleServiceStatus(serviceId, isActive) {
    const newStatus = !isActive;
    const actionLabel = newStatus ? 'activate' : 'deactivate';

    if (!confirm(`Are you sure you want to ${actionLabel} this service?`)) {
        return;
    }

    try {
        await apiRequest(`/services/${serviceId}`, {
            method: "PUT",
            body: JSON.stringify({
                is_active: newStatus,
            }),
        });
        showStatus(`Service ${newStatus ? 'activated' : 'deactivated'} successfully.`, "success");
        await loadServices();
        await loadServicesMap();
    } catch (error) {
        showStatus(error.message || `Failed to ${actionLabel} service.`, "error");
    }
}

async function deleteService(serviceId) {
    const service = servicesList.find(s => s.id === serviceId);
    const serviceName = service ? service.service_name : 'this service';

    if (!confirm(`Are you sure you want to delete "${serviceName}"? Services with appointment history cannot be deleted.`)) {
        return;
    }

    try {
        await apiRequest(`/services/${serviceId}`, {
            method: "DELETE",
        });
        showStatus("Service deleted successfully.", "success");
        await loadServices();
        await loadServicesMap();
    } catch (error) {
        showStatus(error.message || "Failed to delete service.", "error");
    }
}

/* =========================================
   CUSTOMER MANAGEMENT
   ========================================= */

let customersList = [];
let currentCustomerId = null;

async function loadCustomers() {
    const tbody = document.getElementById("customers-tbody");
    if (!tbody) return;

    try {
        const result = await apiRequest("/customers");
        customersList = result.data || [];
        renderCustomersTable(customersList);
    } catch (error) {
        showStatus("Unable to load customers.", "error");
        customersList = [];
        renderCustomersTable([]);
    }
}

function renderCustomersTable(customers) {
    const tbody = document.getElementById("customers-tbody");
    if (!tbody) return;

    tbody.replaceChildren();

    if (!Array.isArray(customers) || !customers.length) {
        renderEmptyRow(tbody, 5, "No customers found.");
        return;
    }

    customers.forEach(customer => {
        const row = document.createElement("tr");

        const isActive = customer.account_status === 'ACTIVE';
        const statusLabel = isActive ? 'Active' : 'Inactive';
        const statusClass = isActive ? 'mgr-status-success' : 'mgr-status-danger';

        const values = [
            customer.full_name || '--',
            customer.email || customer.phone_number || '--',
            customer.order_count || 0,
            customer.appointment_count || 0,
            statusLabel
        ];

        values.forEach((value, index) => {
            const cell = document.createElement("td");
            cell.textContent = String(value);
            if (index === 4) {
                cell.className = statusClass;
                cell.style.fontWeight = '600';
            }
            row.appendChild(cell);
        });

        const actionsCell = document.createElement("td");
        actionsCell.style.display = 'flex';
        actionsCell.style.gap = '4px';
        actionsCell.style.flexWrap = 'wrap';
        actionsCell.style.justifyContent = 'center';

        const detailsBtn = document.createElement("button");
        detailsBtn.textContent = 'Details';
        detailsBtn.className = 'mgr-btn mgr-btn-outline';
        detailsBtn.style.fontSize = '11px';
        detailsBtn.style.padding = '4px 8px';
        detailsBtn.onclick = () => viewCustomerDetails(customer.user_id);
        actionsCell.appendChild(detailsBtn);

        const statusBtn = document.createElement("button");
        statusBtn.textContent = isActive ? 'Deactivate' : 'Activate';
        statusBtn.className = 'mgr-btn ' + (isActive ? 'mgr-btn-outline' : 'mgr-btn-primary');
        statusBtn.style.fontSize = '11px';
        statusBtn.style.padding = '4px 8px';
        statusBtn.onclick = () => toggleCustomerStatus(customer.user_id, customer.account_status);
        actionsCell.appendChild(statusBtn);

        row.appendChild(actionsCell);
        tbody.appendChild(row);
    });
}

async function loadCustomersWithFilters() {
    const searchInput = document.getElementById("customers-search");
    const searchTerm = searchInput ? searchInput.value.toLowerCase() : '';

    const filtered = customersList.filter(customer => {
        const fullName = (customer.full_name || '').toLowerCase();
        const email = (customer.email || '').toLowerCase();
        const phone = (customer.phone_number || '').toLowerCase();
        return fullName.includes(searchTerm) || email.includes(searchTerm) || phone.includes(searchTerm);
    });

    renderCustomersTable(filtered);
}

async function toggleCustomerStatus(customerId, currentStatus) {
    const newStatus = currentStatus === 'ACTIVE' ? 'INACTIVE' : 'ACTIVE';
    const actionLabel = newStatus === 'ACTIVE' ? 'activate' : 'deactivate';

    if (!confirm(`Are you sure you want to ${actionLabel} this customer?`)) {
        return;
    }

    try {
        await apiRequest(`/customers/${customerId}/status`, {
            method: "PUT",
            body: JSON.stringify({ account_status: newStatus }),
        });
        showStatus(`Customer ${newStatus === 'ACTIVE' ? 'activated' : 'deactivated'} successfully.`, "success");
        await loadCustomers();
    } catch (error) {
        showStatus(error.message || `Failed to ${actionLabel} customer.`, "error");
    }
}

async function viewCustomerDetails(customerId) {
    const customer = customersList.find(c => c.user_id === customerId);
    if (!customer) {
        showStatus('Customer details not available.', 'error');
        return;
    }

    try {
        // Fetch orders and appointments in parallel
        const [ordersResult, appointmentsResult] = await Promise.all([
            apiRequest(`/customers/${customerId}/orders`),
            apiRequest(`/customers/${customerId}/appointments`)
        ]);

        const orders = ordersResult.data || [];
        const appointments = appointmentsResult.data || [];

const ordersHtml = orders.length
    ? orders.map(o => `
        <tr>
            <td>#${o.order_id}</td>
            <td>${o.created_at || '--'}</td>
            <td>${escapeHtml(o.product_name || 'N/A')}</td>
            <td>${o.agreed_price !== null && o.agreed_price !== undefined
                ? parseFloat(o.agreed_price).toFixed(2)
                : '--'}</td>
            <td>${escapeHtml(o.order_status || '--')}</td>
        </tr>
    `).join('')
    : '<tr><td colspan="5">No orders found.</td></tr>';
    const appointmentsHtml = appointments.length
    ? appointments.map(a => `
        <tr>
            <td>#${a.id}</td>
            <td>${a.appointment_date || '--'} ${a.start_time || ''}</td>
            <td>${escapeHtml(a.service_name || 'N/A')}</td>
            <td>${escapeHtml(a.status || '--')}</td>
        </tr>
    `).join('')
    : '<tr><td colspan="4">No appointments found.</td></tr>';

        const detailContent = `
            <div style="margin-bottom: 16px;">
                <strong>Name:</strong> ${escapeHtml(customer.full_name || '--')}<br>
                <strong>Username:</strong> ${escapeHtml(customer.username || '--')}<br>
                <strong>Email:</strong> ${escapeHtml(customer.email || '--')}<br>
                <strong>Phone:</strong> ${escapeHtml(customer.phone_number || '--')}<br>
                <strong>Status:</strong> <span style="font-weight: 600;">${customer.account_status}</span><br>
                <strong>Member since:</strong> ${customer.created_at || '--'}
            </div>
            <h4 style="margin: 16px 0 8px 0; font-size: 14px;">Order History</h4>
            <table style="width: 100%; border-collapse: collapse; margin-bottom: 16px;">
                <thead>
                    <tr>
                        <th style="text-align: left; padding: 4px;">Order</th>
                        <th style="text-align: left; padding: 4px;">Date</th>
                        <th style="text-align: left; padding: 4px;">Product</th>
                        <th style="text-align: left; padding: 4px;">Price</th>
                        <th style="text-align: left; padding: 4px;">Status</th>
                    </tr>
                </thead>
                <tbody>${ordersHtml}</tbody>
            </table>
            <h4 style="margin: 16px 0 8px 0; font-size: 14px;">Appointment History</h4>
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="text-align: left; padding: 4px;">Appointment</th>
                        <th style="text-align: left; padding: 4px;">Date & Time</th>
                        <th style="text-align: left; padding: 4px;">Product</th>
                        <th style="text-align: left; padding: 4px;">Status</th>
                    </tr>
                </thead>
                <tbody>${appointmentsHtml}</tbody>
            </table>
        `;

        openActionModal('Customer Details', detailContent, 'Close', () => {});
    } catch (error) {
        showStatus(error.message || 'Failed to load customer details.', 'error');
    }
}

/* =========================================
   APPOINTMENT MANAGEMENT
   ========================================= */

async function loadAppointments(status = '', date = '') {
    const tbody = document.getElementById("appointments-tbody");
    if (!tbody) return;

    try {
        const params = [];
        if (status) params.push(`status=${encodeURIComponent(status)}`);
        if (date) params.push(`date=${encodeURIComponent(date)}`);
        const query = params.length ? '?' + params.join('&') : '';

        const result = await apiRequest(`/appointments${query}`);
        appointmentsList = result.data || [];
        renderAppointmentsTable(appointmentsList);
        updateAppointmentStats(appointmentsList);
    } catch (error) {
        showStatus("Unable to load appointments.", "error");
        appointmentsList = [];
        renderAppointmentsTable([]);
    }
}

let activeAppointmentDropdown = null;

function closeActiveAppointmentDropdown(restoreFocus = false) {
    if (!activeAppointmentDropdown) return;
    const { toggle, menu } = activeAppointmentDropdown;
    menu.classList.add("hidden");
    menu.style.top = "";
    menu.style.left = "";
    toggle.setAttribute("aria-expanded", "false");
    activeAppointmentDropdown = null;
    if (restoreFocus && toggle.isConnected) {
        toggle.focus();
    }
}

function positionAppointmentOptionsMenu(toggle, menu) {
    const margin = 8;
    const gap = 4;
    const rect = toggle.getBoundingClientRect();

    menu.style.visibility = "hidden";
    menu.classList.remove("hidden");
    const menuWidth = menu.offsetWidth;
    const menuHeight = menu.offsetHeight;

    let left = rect.right - menuWidth;
    if (left < margin) left = margin;
    if (left + menuWidth > window.innerWidth - margin) {
        left = Math.max(margin, window.innerWidth - menuWidth - margin);
    }

    const spaceBelow = window.innerHeight - rect.bottom - margin;
    const spaceAbove = rect.top - margin;
    let top;
    if (spaceBelow >= menuHeight + gap || spaceBelow >= spaceAbove) {
        top = Math.min(rect.bottom + gap, Math.max(margin, window.innerHeight - menuHeight - margin));
    } else {
        top = Math.max(margin, rect.top - menuHeight - gap);
    }

    menu.style.top = `${Math.round(top)}px`;
    menu.style.left = `${Math.round(left)}px`;
    menu.style.visibility = "";
}

function openAppointmentOptionsMenu(dropdown, toggle, menu, focusTarget = null) {
    if (activeAppointmentDropdown && activeAppointmentDropdown.dropdown !== dropdown) {
        closeActiveAppointmentDropdown(false);
    }

    positionAppointmentOptionsMenu(toggle, menu);
    toggle.setAttribute("aria-expanded", "true");
    activeAppointmentDropdown = { dropdown, toggle, menu };

    const items = Array.from(menu.querySelectorAll('[role="menuitem"]'));
    if (focusTarget === "first" && items.length) {
        items[0].focus();
    } else if (focusTarget === "last" && items.length) {
        items[items.length - 1].focus();
    }
}

function createAppointmentOptionsDropdown(apt) {
    const dropdown = document.createElement("div");
    dropdown.className = "mgr-options-dropdown";

    const toggle = document.createElement("button");
    toggle.type = "button";
    toggle.className = "mgr-btn mgr-btn-outline mgr-options-toggle";
    toggle.textContent = "Options";
    toggle.setAttribute("aria-haspopup", "menu");
    toggle.setAttribute("aria-expanded", "false");
    toggle.setAttribute(
        "aria-label",
        apt.id ? `Options for appointment #${apt.id}` : "Appointment options"
    );

    const menu = document.createElement("div");
    menu.className = "mgr-options-menu hidden";
    menu.setAttribute("role", "menu");
    menu.setAttribute(
        "aria-label",
        apt.id ? `Actions for appointment #${apt.id}` : "Appointment actions"
    );

    const actions = [
        { label: "View", handler: () => viewAppointmentDetails(apt.id) },
        { label: "Reschedule", handler: () => openRescheduleModal(apt.id) },
        { label: "Assign Worker", handler: () => openAssignWorkerModal(apt.id) },
    ];

    if (apt.status === 'PENDING') {
        actions.push({ label: "Reject", handler: () => openRejectModal(apt.id) });
    }

    const menuItems = actions.map(({ label, handler }) => {
        const item = document.createElement("button");
        item.type = "button";
        item.className = "mgr-options-item";
        item.setAttribute("role", "menuitem");
        item.textContent = label;
        item.addEventListener("click", () => {
            closeActiveAppointmentDropdown(false);
            handler();
        });
        menu.appendChild(item);
        return item;
    });

    toggle.addEventListener("click", (event) => {
        event.stopPropagation();
        if (activeAppointmentDropdown && activeAppointmentDropdown.dropdown === dropdown) {
            closeActiveAppointmentDropdown(false);
        } else {
            openAppointmentOptionsMenu(dropdown, toggle, menu);
        }
    });

    toggle.addEventListener("keydown", (event) => {
        if (event.key === "ArrowDown") {
            event.preventDefault();
            openAppointmentOptionsMenu(dropdown, toggle, menu, "first");
        } else if (event.key === "ArrowUp") {
            event.preventDefault();
            openAppointmentOptionsMenu(dropdown, toggle, menu, "last");
        } else if (event.key === "Enter" || event.key === " ") {
            event.preventDefault();
            if (activeAppointmentDropdown && activeAppointmentDropdown.dropdown === dropdown) {
                closeActiveAppointmentDropdown(false);
            } else {
                openAppointmentOptionsMenu(dropdown, toggle, menu, "first");
            }
        }
    });

    menu.addEventListener("keydown", (event) => {
        const currentIndex = menuItems.indexOf(document.activeElement);
        if (event.key === "ArrowDown") {
            event.preventDefault();
            const nextIndex = (currentIndex + 1) % menuItems.length;
            menuItems[nextIndex].focus();
        } else if (event.key === "ArrowUp") {
            event.preventDefault();
            const prevIndex = (currentIndex - 1 + menuItems.length) % menuItems.length;
            menuItems[prevIndex].focus();
        } else if (event.key === "Home") {
            event.preventDefault();
            menuItems[0].focus();
        } else if (event.key === "End") {
            event.preventDefault();
            menuItems[menuItems.length - 1].focus();
        } else if (event.key === "Escape") {
            event.preventDefault();
            closeActiveAppointmentDropdown(true);
        } else if (event.key === "Tab") {
            closeActiveAppointmentDropdown(false);
        }
    });

    dropdown.appendChild(toggle);
    dropdown.appendChild(menu);
    return dropdown;
}

document.addEventListener("click", (event) => {
    if (!activeAppointmentDropdown) return;
    if (!activeAppointmentDropdown.dropdown.contains(event.target)) {
        closeActiveAppointmentDropdown(false);
    }
});

document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && activeAppointmentDropdown) {
        event.preventDefault();
        closeActiveAppointmentDropdown(true);
    }
});

window.addEventListener("resize", () => {
    if (activeAppointmentDropdown) closeActiveAppointmentDropdown(false);
}, { passive: true });

window.addEventListener("scroll", () => {
    if (activeAppointmentDropdown) closeActiveAppointmentDropdown(false);
}, { passive: true, capture: true });

function renderAppointmentsTable(appointments) {
    const tbody = document.getElementById("appointments-tbody");
    if (!tbody) return;

    closeActiveAppointmentDropdown(false);
    tbody.replaceChildren();

    if (!Array.isArray(appointments) || !appointments.length) {
        renderEmptyRow(tbody, 10, "No appointments found.");
        return;
    }

    appointments.forEach(apt => {
        const row = document.createElement("tr");

        const dateTime = `${apt.appointment_date || ''} ${apt.start_time || ''}`.trim() || '--';
        const serviceName = servicesMap[apt.service_id] || `Service #${apt.service_id}`;
        const statusClass = `status-${(apt.status || 'unknown').toLowerCase()}`;

        const cells = [
            apt.id || '--',
            dateTime,
            apt.customer_id ? `Customer #${apt.customer_id}` : '--',
            serviceName,
            apt.start_time || '--',
            apt.end_time || '--',
            apt.purpose || '--',
            apt.status || '--',
            apt.assigned_user_id ? `Worker #${apt.assigned_user_id}` : '--',
        ];

        cells.forEach((text, index) => {
            const cell = document.createElement("td");
            cell.textContent = text;
            if (index === 7) {
                cell.className = statusClass;
                cell.style.fontWeight = '600';
            }
            row.appendChild(cell);
        });

        // Actions cell
        const actionsCell = document.createElement("td");
        actionsCell.style.display = 'flex';
        actionsCell.style.gap = '4px';
        actionsCell.style.flexWrap = 'wrap';
        actionsCell.style.justifyContent = 'center';

        if (apt.status === 'PENDING') {
            const approveBtn = document.createElement("button");
            approveBtn.textContent = 'Approve';
            approveBtn.className = 'mgr-btn mgr-btn-primary';
            approveBtn.style.fontSize = '11px';
            approveBtn.style.padding = '4px 8px';
            approveBtn.onclick = () => openApproveModal(apt.id);
            actionsCell.appendChild(approveBtn);
        }

        actionsCell.appendChild(createAppointmentOptionsDropdown(apt));

        row.appendChild(actionsCell);
        tbody.appendChild(row);
    });
}

function updateAppointmentStats(appointments) {
    const stats = {};
    appointments.forEach(apt => {
        const status = apt.status || 'UNKNOWN';
        stats[status] = (stats[status] || 0) + 1;
    });

    // Update KPI cards if they exist
    const statusMap = {
        'PENDING': 'kpi-pending-orders',
        'CONFIRMED': null,
        'COMPLETED': 'kpi-completed-orders',
    };

    // Update appointment KPI
    const total = appointments.length;
    const apptEl = document.getElementById("kpi-appointments");
    if (apptEl) apptEl.textContent = String(total);

    const pendingEl = document.getElementById("kpi-pending-orders");
    if (pendingEl) pendingEl.textContent = String(stats['PENDING'] || 0);

    const completedEl = document.getElementById("kpi-completed-orders");
    if (completedEl) completedEl.textContent = String(stats['COMPLETED'] || 0);
}

/* =========================================
   WORKER MANAGEMENT
   ========================================= */

let workersList = [];
let currentWorkerId = null;
let currentWorkerAction = null; // 'create' | 'update'

async function loadWorkers() {
    const tbody = document.getElementById("workers-tbody");
    if (!tbody) return;

    try {
       const result = await apiRequest("/workers");
        workersList = result.data || [];
        renderWorkersTable(workersList);
    } catch (error) {
        showStatus("Unable to load workers.", "error");
        workersList = [];
        renderWorkersTable([]);
    }
}

function renderWorkersTable(workers) {
    const tbody = document.getElementById("workers-tbody");
    if (!tbody) return;

    tbody.replaceChildren();

    if (!Array.isArray(workers) || !workers.length) {
        renderEmptyRow(tbody, 6, "No workers found.");
        return;
    }

    workers.forEach(worker => {
        const row = document.createElement("tr");

        const statusClass = `status-${(worker.account_status || 'unknown').toLowerCase()}`;
        const statusLabel = worker.account_status === 'ACTIVE' ? 'Active' : 'Inactive';
        const actionLabel = worker.account_status === 'ACTIVE' ? 'Deactivate' : 'Activate';
        const actionClass = worker.account_status === 'ACTIVE' ? 'mgr-btn-outline' : 'mgr-btn-primary';

        const cells = [
            worker.full_name || '--',
            worker.role || 'WORKER',
            worker.email || '--',
            worker.phone_number || '--',
            worker.account_status || '--',
        ];

        cells.forEach((text, index) => {
            const cell = document.createElement("td");
            cell.textContent = text;
            if (index === 4) {
                cell.className = statusClass;
                cell.style.fontWeight = '600';
            }
            row.appendChild(cell);
        });

        // Actions cell
        const actionsCell = document.createElement("td");
        actionsCell.style.display = 'flex';
        actionsCell.style.gap = '4px';
        actionsCell.style.flexWrap = 'wrap';
        actionsCell.style.justifyContent = 'center';

        const editBtn = document.createElement("button");
        editBtn.textContent = 'Edit';
        editBtn.className = 'mgr-btn mgr-btn-outline';
        editBtn.style.fontSize = '11px';
        editBtn.style.padding = '4px 8px';
        editBtn.onclick = () => openWorkerModal(worker.user_id);
        actionsCell.appendChild(editBtn);

        const statusBtn = document.createElement("button");
        statusBtn.textContent = actionLabel;
        statusBtn.className = 'mgr-btn ' + actionClass;
        statusBtn.style.fontSize = '11px';
        statusBtn.style.padding = '4px 8px';
        statusBtn.onclick = () => toggleWorkerStatus(worker.user_id, worker.account_status);
        actionsCell.appendChild(statusBtn);

        row.appendChild(actionsCell);
        tbody.appendChild(row);
    });
}

function openWorkerModal(workerId) {
    currentWorkerId = workerId;
    currentWorkerAction = workerId ? 'update' : 'create';
    const modal = document.getElementById("worker-modal");
    const modalTitle = document.getElementById("worker-modal-title");
    const modalSave = document.getElementById("worker-modal-save");

    if (!modal || !modalTitle || !modalSave) return;

    // Reset form
    document.getElementById("worker-modal-id").value = "";
    document.getElementById("worker-modal-full-name").value = "";
    document.getElementById("worker-modal-username").value = "";
    document.getElementById("worker-modal-email").value = "";
    document.getElementById("worker-modal-phone").value = "";
    document.getElementById("worker-modal-password").value = "";
    document.getElementById("worker-modal-status").value = "ACTIVE";

    if (currentWorkerAction === 'update') {
        modalTitle.textContent = "Edit Worker";
        modalSave.textContent = "Save Worker";
        const worker = workersList.find(w => w.user_id === workerId);
        if (worker) {
            document.getElementById("worker-modal-id").value = worker.user_id;
            document.getElementById("worker-modal-full-name").value = worker.full_name || "";
            document.getElementById("worker-modal-username").value = worker.username || "";
            document.getElementById("worker-modal-email").value = worker.email || "";
            document.getElementById("worker-modal-phone").value = worker.phone_number || "";
            document.getElementById("worker-modal-status").value = worker.account_status || 'ACTIVE';
            // Hide password field for edit (no password change via this form)
            document.getElementById("worker-modal-password").value = "";
            document.getElementById("worker-modal-password").required = false;
            document.getElementById("worker-modal-password").placeholder = "Leave blank to keep current password";
            document.getElementById("worker-modal-password").style.display = "none";
            const pwLabel = document.querySelector('label[for="worker-modal-password"]');
            if (pwLabel) pwLabel.style.display = "none";
        }
    } else {
        modalTitle.textContent = "Add Worker";
        modalSave.textContent = "Save Worker";
        // Show password field for add (required)
        document.getElementById("worker-modal-password").required = true;
        document.getElementById("worker-modal-password").style.display = "block";
        document.querySelector('label[for="worker-modal-password"]').style.display = "block";
    }

    if (!modal.open) modal.showModal();
}

async function executeCreateWorker() {
    const fullName = document.getElementById("worker-modal-full-name").value;
    const username = document.getElementById("worker-modal-username").value;
    const email = document.getElementById("worker-modal-email").value;
    const phone = document.getElementById("worker-modal-phone").value;
    const password = document.getElementById("worker-modal-password").value;
    const status = document.getElementById("worker-modal-status").value;

    if (!fullName || !username || !password) {
        showWorkerStatus("Full name, username, and password are required.", "error");
        return;
    }

    if (password.length < 6) {
        showWorkerStatus("Password must be at least 6 characters.", "error");
        return;
    }

    const saveBtn = document.getElementById("worker-modal-save");
    saveBtn.disabled = true;
    saveBtn.textContent = "Saving...";

    try {
       await apiRequest("/workers", {
            method: "POST",
            body: JSON.stringify({
                full_name: fullName,
                username: username,
                email: email || null,
                phone_number: phone || null,
                password: password,
                account_status: status,
            }),
        });
        showWorkerStatus("Worker created successfully.", "success");
        closeWorkerModal();
        await loadWorkers();
    } catch (error) {
        showWorkerStatus(error.message || "Failed to create worker.", "error");
    } finally {
        saveBtn.disabled = false;
        saveBtn.textContent = "Save Worker";
    }
}

async function executeUpdateWorker() {
    if (!currentWorkerId) return;

    const fullName = document.getElementById("worker-modal-full-name").value;
    const username = document.getElementById("worker-modal-username").value;
    const email = document.getElementById("worker-modal-email").value;
    const phone = document.getElementById("worker-modal-phone").value;
    const status = document.getElementById("worker-modal-status").value;

    if (!fullName || !username) {
        showWorkerStatus("Full name and username are required.", "error");
        return;
    }

    const saveBtn = document.getElementById("worker-modal-save");
    saveBtn.disabled = true;
    saveBtn.textContent = "Saving...";

    try {
        await apiRequest(`/workers/${currentWorkerId}`, {
            method: "PUT",
            body: JSON.stringify({
                full_name: fullName,
                username: username,
                email: email || null,
                phone_number: phone || null,
                account_status: status,
            }),
        });
        showWorkerStatus("Worker updated successfully.", "success");
        closeWorkerModal();
        await loadWorkers();
    } catch (error) {
        showWorkerStatus(error.message || "Failed to update worker.", "error");
    } finally {
        saveBtn.disabled = false;
        saveBtn.textContent = "Save Worker";
    }
}

async function toggleWorkerStatus(workerId, currentStatus) {
    const newStatus = currentStatus === 'ACTIVE' ? 'INACTIVE' : 'ACTIVE';
    const actionLabel = newStatus === 'ACTIVE' ? 'activate' : 'deactivate';

    if (!confirm(`Are you sure you want to ${actionLabel} this worker?`)) {
        return;
    }

    try {
        await apiRequest(`/workers/${workerId}/status`, {
            method: "PUT",
            body: JSON.stringify({ account_status: newStatus }),
        });
        showWorkerStatus(`Worker ${newStatus === 'ACTIVE' ? 'activated' : 'deactivated'} successfully.`, "success");
        await loadWorkers();
    } catch (error) {
        showWorkerStatus(error.message || `Failed to ${actionLabel} worker.`, "error");
    }
}

function closeWorkerModal() {
    const modal = document.getElementById("worker-modal");
    if (modal && typeof modal.close === "function") {
        modal.close();
    }
    currentWorkerId = null;
    currentWorkerAction = null;
}

function loadWorkersWithFilters() {
    const searchInput = document.getElementById("workers-search");
    const searchTerm = searchInput ? searchInput.value.toLowerCase() : '';
    const filtered = workersList.filter(worker => {
        const fullName = (worker.full_name || '').toLowerCase();
        const username = (worker.username || '').toLowerCase();
        const email = (worker.email || '').toLowerCase();
        const phone = (worker.phone_number || '').toLowerCase();
        return fullName.includes(searchTerm) ||
               username.includes(searchTerm) ||
               email.includes(searchTerm) ||
               phone.includes(searchTerm);
    });
    renderWorkersTable(filtered);
}

/* =========================================
   APPOINTMENT ACTIONS
   ========================================= */

function openApproveModal(appointmentId) {
    currentAppointmentId = appointmentId;
    currentAction = 'approve';
    openActionModal('Approve Appointment',
        `<label for="approve-reason">Manager notes (optional):</label>
         <textarea id="approve-reason" class="mgr-input" rows="2" placeholder="Enter approval notes..."></textarea>`,
        'Approve', executeApprove);
}

function openRejectModal(appointmentId) {
    currentAppointmentId = appointmentId;
    currentAction = 'reject';
    openActionModal('Reject Appointment',
        `<label for="reject-reason">Rejection reason (required):</label>
         <textarea id="reject-reason" class="mgr-input" rows="3" placeholder="Enter rejection reason..."></textarea>`,
        'Reject', executeReject);
}

function openRescheduleModal(appointmentId) {
    currentAppointmentId = appointmentId;
    currentAction = 'reschedule';
    openActionModal('Reschedule Appointment',
        `<label for="reschedule-date">Date:</label>
         <input type="date" id="reschedule-date" class="mgr-input" required>
         <label for="reschedule-start">Start time:</label>
         <input type="time" id="reschedule-start" class="mgr-input" required>
         <label for="reschedule-end">End time:</label>
         <input type="time" id="reschedule-end" class="mgr-input" required>`,
        'Reschedule', executeReschedule);
}

function openAssignWorkerModal(appointmentId) {
    currentAppointmentId = appointmentId;
    currentAction = 'assign';
    openActionModal('Assign Worker',
        `<label for="assign-worker-id">Worker ID:</label>
         <input type="number" id="assign-worker-id" class="mgr-input" placeholder="Enter worker ID" required>`,
        'Assign', executeAssignWorker);
}

function buildDetailTable(rows) {
    const table = document.createElement('table');
    table.style.width = '100%';
    table.style.borderCollapse = 'collapse';
    table.style.marginTop = '8px';

    const tbody = document.createElement('tbody');
    rows.forEach(([label, value, valueFontWeight]) => {
        const tr = document.createElement('tr');

        const labelTd = document.createElement('td');
        labelTd.style.padding = '4px';
        labelTd.style.borderBottom = '1px solid var(--border)';
        labelTd.style.fontWeight = '600';
        labelTd.textContent = String(label);

        const valueTd = document.createElement('td');
        valueTd.style.padding = '4px';
        valueTd.style.borderBottom = '1px solid var(--border)';
        if (valueFontWeight) {
            valueTd.style.fontWeight = valueFontWeight;
        }
        valueTd.textContent = value !== null && value !== undefined && String(value) !== ''
            ? String(value)
            : '--';

        tr.appendChild(labelTd);
        tr.appendChild(valueTd);
        tbody.appendChild(tr);
    });

    table.appendChild(tbody);
    return table;
}

function openActionModal(title, content, confirmText, confirmHandler) {
    if (!modal || !modalTitle || !modalBody) return;

    modalTitle.textContent = title;
    modalBody.replaceChildren();

    const container = document.createElement('div');
    if (content instanceof Node) {
        container.appendChild(content);
    } else {
        container.innerHTML = content;
    }
    modalBody.appendChild(container);

    modalCancel.textContent = 'Cancel';
    modalCancel.onclick = () => { modal?.close(); currentAction = null; currentAppointmentId = null; };

    // Remove existing confirm button if any
    const existingConfirm = modalBody.querySelector('.action-confirm-btn');
    if (existingConfirm) existingConfirm.remove();

    const confirmBtn = document.createElement('button');
    confirmBtn.textContent = confirmText;
    confirmBtn.className = 'mgr-btn mgr-btn-primary action-confirm-btn';
    confirmBtn.style.marginTop = '16px';
    confirmBtn.onclick = () => {
        confirmHandler();
        modal?.close();
        currentAction = null;
        currentAppointmentId = null;
    };
    modalBody.appendChild(confirmBtn);

    if (!modal.open) modal.showModal();
}

async function executeApprove() {
    if (!currentAppointmentId) return;
    const reasonInput = document.getElementById('approve-reason');
    const reason = reasonInput ? reasonInput.value : '';

    try {
        await apiRequest(`/appointments/${currentAppointmentId}/approve`, {
            method: 'PUT',
            body: JSON.stringify({ reason: reason || '' })
        });
        showStatus('Appointment approved successfully.', 'success');
        await loadAppointments();
    } catch (error) {
        showStatus(error.message || 'Failed to approve appointment.', 'error');
    }
}

async function executeReject() {
    if (!currentAppointmentId) return;
    const reasonInput = document.getElementById('reject-reason');
    const reason = reasonInput ? reasonInput.value : '';

    if (!reason || reason.trim() === '') {
        showStatus('Rejection reason is required.', 'error');
        return;
    }

    try {
        await apiRequest(`/appointments/${currentAppointmentId}/reject`, {
            method: 'PUT',
            body: JSON.stringify({ reason })
        });
        showStatus('Appointment rejected successfully.', 'success');
        await loadAppointments();
    } catch (error) {
        showStatus(error.message || 'Failed to reject appointment.', 'error');
    }
}

async function executeReschedule() {
    if (!currentAppointmentId) return;
    const dateInput = document.getElementById('reschedule-date');
    const startInput = document.getElementById('reschedule-start');
    const endInput = document.getElementById('reschedule-end');

    const appointment_date = dateInput ? dateInput.value : '';
    const start_time = startInput ? startInput.value : '';
    const end_time = endInput ? endInput.value : '';

    if (!appointment_date || !start_time || !end_time) {
        showStatus('Date, start time, and end time are required.', 'error');
        return;
    }

    try {
        await apiRequest(`/appointments/${currentAppointmentId}/reschedule`, {
            method: 'PUT',
            body: JSON.stringify({ appointment_date, start_time, end_time })
        });
        showStatus('Appointment rescheduled successfully.', 'success');
        await loadAppointments();
    } catch (error) {
        showStatus(error.message || 'Failed to reschedule appointment.', 'error');
    }
}

async function executeAssignWorker() {
    if (!currentAppointmentId) return;
    const workerInput = document.getElementById('assign-worker-id');
    const workerId = workerInput ? workerInput.value : '';

    if (!workerId || !/^\d+$/.test(workerId)) {
        showStatus('A valid worker ID is required.', 'error');
        return;
    }

    try {
        await apiRequest(`/appointments/${currentAppointmentId}/assign-worker`, {
            method: 'PUT',
            body: JSON.stringify({ assigned_user_id: parseInt(workerId, 10) })
        });
        showStatus('Worker assigned successfully.', 'success');
        await loadAppointments();
    } catch (error) {
        showStatus(error.message || 'Failed to assign worker.', 'error');
    }
}

function viewAppointmentDetails(appointmentId) {
    const apt = appointmentsList.find(a => a.id === appointmentId);
    if (!apt) {
        showStatus('Appointment details not available.', 'error');
        return;
    }

    const table = buildDetailTable([
        ['ID', apt.id],
        ['Customer', `Customer #${apt.customer_id}`],
        ['Service', servicesMap[apt.service_id] || `Service #${apt.service_id}`],
        ['Date', apt.appointment_date],
        ['Start Time', apt.start_time],
        ['End Time', apt.end_time],
        ['Purpose', apt.purpose],
        ['Description', apt.description],
        ['Status', apt.status, '600'],
        ['Assigned Worker', apt.assigned_user_id ? `Worker #${apt.assigned_user_id}` : '--'],
        ['Creation Source', apt.creation_source],
    ]);

    openActionModal('Appointment Details', table, 'Close', () => {});
}

async function loadAppointmentsWithFilters() {
    const statusSelect = document.getElementById("appointments-status");
    const dateInput = document.getElementById("appointments-date");
    const status = statusSelect ? statusSelect.value : '';
    const date = dateInput ? dateInput.value : '';
    await loadAppointments(status, date);
}

/* =========================================
   LOAD MANAGER DASHBOARD
   ========================================= */

async function loadManagerDashboard() {
    if (!currentUser) return;

if (refreshButton) {
    refreshButton.disabled = true;
    refreshButton.innerHTML = `
        <span class="refresh-spinner" aria-hidden="true"></span>
        Refreshing...
    `;
}

    hideStatus();

    try {
        const result = await apiRequest("/dashboard/manager");
        const data = result.data || {};

        updateStatistics(data);
        renderAppointmentsTable(data.today_appointments || []);
        renderLowStockAlerts(data.low_stock_alerts || []);
        await loadServices();
        await loadServicesMap();
        await loadAppointments();
        await loadWorkers();
        await loadOrders();
        await loadCustomers();
    } catch (error) {
        showStatus(
            error.message || "Unable to load manager dashboard.",
            "error"
        );
    } finally {
    await new Promise((resolve) => setTimeout(resolve, 800));

    if (refreshButton) {
        refreshButton.disabled = false;
        refreshButton.textContent = "↻ Refresh";
    }
}
}

/* =========================================
   ACTIONS & INITIALIZATION
   ========================================= */

refreshButton?.addEventListener("click", () => {
    loadManagerDashboard();
});

logoutButton?.addEventListener("click", async () => {
    const confirmed = window.confirm("Are you sure you want to log out?");

    if (!confirmed) {
        return;
    }

    if (logoutButton) {
        logoutButton.disabled = true;
        logoutButton.textContent = "Signing out...";
    }
    
    try {
        await apiRequest("/auth/logout", { method: "POST" });
        window.location.replace(DASHBOARD_URL);
    } catch (error) {
        showStatus(error.message || "Unable to sign out.", "error");
        if (logoutButton) {
            logoutButton.disabled = false;
            logoutButton.textContent = "Sign Out";
        }
    }
});

primaryAction?.addEventListener("click", () => {
    if (activeSection === "services") {
        openServiceModal(null);
        return;
    }

    openNoticeModal(
        "Action Unavailable",
        "This action is not connected to a backend operation yet."
    );
});

document.getElementById("create-task-btn")?.addEventListener("click", () => {
    openNoticeModal(
        "Create Task",
        "Task creation requires a task management API, which is not yet available."
    );
});

document.getElementById("report-print-btn")?.addEventListener("click", () => {
    window.print();
});

// Appointment filters
const appointmentsStatusSelect = document.getElementById("appointments-status");
const appointmentsDateInput = document.getElementById("appointments-date");

appointmentsStatusSelect?.addEventListener("change", () => {
    loadAppointmentsWithFilters();
});

appointmentsDateInput?.addEventListener("change", () => {
    loadAppointmentsWithFilters();
});

async function loadAppointmentsWithFilters() {
    const status = appointmentsStatusSelect ? appointmentsStatusSelect.value : '';
    const date = appointmentsDateInput ? appointmentsDateInput.value : '';
    await loadAppointments(status, date);
}

// Worker management event listeners
const workersSearchInput = document.getElementById("workers-search");
const workerAddBtn = document.getElementById("worker-add-btn");
const workerModal = document.getElementById("worker-modal");
const workerModalClose = document.getElementById("worker-modal-close");
const workerModalCancel = document.getElementById("worker-modal-cancel");
const workerModalSave = document.getElementById("worker-modal-save");

workersSearchInput?.addEventListener("input", () => {
    loadWorkersWithFilters();
});

workerAddBtn?.addEventListener("click", () => {
    openWorkerModal(null);
});

workerModalClose?.addEventListener("click", () => {
    closeWorkerModal();
});

workerModalCancel?.addEventListener("click", () => {
    closeWorkerModal();
});

workerModalSave?.addEventListener("click", () => {
    if (currentWorkerAction === 'create') {
        executeCreateWorker();
    } else {
        executeUpdateWorker();
    }
});

workerModal?.addEventListener("click", (event) => {
    if (event.target === workerModal) closeWorkerModal();
});

// Service management event listeners
const servicesSearchInput = document.getElementById("services-search");
const servicesStatusSelect = document.getElementById("services-status");
const createServiceBtn = document.getElementById("create-service-btn");

servicesSearchInput?.addEventListener("input", () => {
    loadServicesWithFilters();
});

servicesStatusSelect?.addEventListener("change", () => {
    loadServicesWithFilters();
});

createServiceBtn?.addEventListener("click", () => {
    openServiceModal(null);
});

// Primary action button for services section
primaryAction?.addEventListener("click", () => {
    if (activeSection === "services") {
        openServiceModal(null);
        return;
    }

    openNoticeModal(
        "Action Unavailable",
        "This action is not connected to a backend operation yet."
    );
});

// Customer management event listeners
const customersSearchInput = document.getElementById("customers-search");

customersSearchInput?.addEventListener("input", () => {
    loadCustomersWithFilters();
});

// Order management event listeners
const ordersSearchInput = document.getElementById("orders-search");
const ordersStatusSelect = document.getElementById("orders-status");
const ordersDateInput = document.getElementById("orders-date");
const orderDetailsModal = document.getElementById("order-details-modal");
const orderModalClose = document.getElementById("order-modal-close");
const orderPricingModal = document.getElementById("order-pricing-modal");
const orderPricingClose = document.getElementById("order-pricing-modal-close");
const orderPricingCancel = document.getElementById("order-pricing-modal-cancel");
const orderPricingSave = document.getElementById("order-modal-save-pricing");

ordersSearchInput?.addEventListener("input", () => {
    loadOrdersWithFilters();
});

ordersStatusSelect?.addEventListener("change", () => {
    loadOrdersWithFilters();
});

ordersDateInput?.addEventListener("change", () => {
    loadOrdersWithFilters();
});

orderDetailsModal?.addEventListener("click", (event) => {
    if (event.target === orderDetailsModal) closeOrderModal();
});

orderModalClose?.addEventListener("click", () => {
    closeOrderModal();
});

orderPricingModal?.addEventListener("click", (event) => {
    if (event.target === orderPricingModal) closeOrderPricingModal();
});

orderPricingClose?.addEventListener("click", () => {
    closeOrderPricingModal();
});

orderPricingCancel?.addEventListener("click", () => {
    closeOrderPricingModal();
});

orderPricingSave?.addEventListener("click", () => {
    executeUpdateOrderPricing();
});

/* =========================================
   ORDER MANAGEMENT
   ========================================= */

let ordersList = [];
let currentOrderId = null;

async function loadOrders() {
    const tbody = document.getElementById("orders-tbody");
    if (!tbody) return;

    try {
        const params = [];
        const statusInput = document.getElementById("orders-status");
        const dateInput = document.getElementById("orders-date");
        if (statusInput && statusInput.value) params.push(`status=${encodeURIComponent(statusInput.value)}`);
        if (dateInput && dateInput.value) params.push(`date=${encodeURIComponent(dateInput.value)}`);
        const query = params.length ? '?' + params.join('&') : '';

        const result = await apiRequest(`/orders${query}`);
        ordersList = result.data || [];
        renderOrdersTable(ordersList);
    } catch (error) {
        showStatus("Unable to load orders.", "error");
        ordersList = [];
        renderOrdersTable([]);
    }
}

function renderOrdersTable(orders) {
    const tbody = document.getElementById("orders-tbody");
    if (!tbody) return;

    tbody.replaceChildren();

    if (!Array.isArray(orders) || !orders.length) {
        renderEmptyRow(tbody, 7, "No orders found.");
        return;
    }

    orders.forEach(order => {
        const row = document.createElement("tr");

        const orderDate = order.order_date || '--';
        const dueDate = order.expected_delivery_date || '--';
        const totalAmount = order.agreed_price !== null && order.agreed_price !== undefined
            ? parseFloat(order.agreed_price).toFixed(2)
            : '--';
        const statusLabel = order.order_status || '--';
        const statusClass = `status-${(order.order_status || 'unknown').toLowerCase()}`;

        const cells = [
            `#${order.order_id || '--'}`,
            order.customer_name || '--',
            orderDate,
            dueDate,
            totalAmount,
            statusLabel,
        ];

        cells.forEach((text, index) => {
            const cell = document.createElement("td");
            cell.textContent = text;
            if (index === 5) {
                cell.className = statusClass;
                cell.style.fontWeight = '600';
            }
            row.appendChild(cell);
        });

        // Actions cell
        const actionsCell = document.createElement("td");
        actionsCell.style.display = 'flex';
        actionsCell.style.gap = '4px';
        actionsCell.style.flexWrap = 'wrap';
        actionsCell.style.justifyContent = 'center';

        const viewBtn = document.createElement("button");
        viewBtn.textContent = 'View';
        viewBtn.className = 'mgr-btn mgr-btn-outline';
        viewBtn.style.fontSize = '11px';
        viewBtn.style.padding = '4px 8px';
        viewBtn.onclick = () => openOrderDetailsModal(order.order_id);
        actionsCell.appendChild(viewBtn);

        const priceBtn = document.createElement("button");
        priceBtn.textContent = 'Set Price/Status';
        priceBtn.className = 'mgr-btn mgr-btn-primary';
        priceBtn.style.fontSize = '11px';
        priceBtn.style.padding = '4px 8px';
        priceBtn.onclick = () => openOrderPricingModal(order.order_id);
        actionsCell.appendChild(priceBtn);

        row.appendChild(actionsCell);
        tbody.appendChild(row);
    });
}

function openOrderDetailsModal(orderId) {
    const order = ordersList.find(o => o.order_id === orderId);
    if (!order) {
        showStatus("Order details not available.", "error");
        return;
    }

    const modal = document.getElementById("order-details-modal");
    const modalContent = document.getElementById("order-modal-content");
    if (!modal || !modalContent) return;

    const agreedPrice = order.agreed_price !== null && order.agreed_price !== undefined
        ? parseFloat(order.agreed_price).toFixed(2)
        : 'Not set';
    const totalPaid = order.total_paid !== null && order.total_paid !== undefined
        ? parseFloat(order.total_paid).toFixed(2)
        : '0.00';
    const remainingBalance = order.remaining_balance !== null && order.remaining_balance !== undefined
        ? parseFloat(order.remaining_balance).toFixed(2)
        : 'N/A';

    const table = buildDetailTable([
        ['Order ID', `#${order.order_id}`],
        ['Customer', order.customer_name],
        ['Product', order.product_name],
        ['Quantity', order.quantity],
        ['Order Date', order.order_date],
        ['Due Date', order.expected_delivery_date],
        ['Agreed Price', agreedPrice],
        ['Total Paid', totalPaid],
        ['Remaining Balance', remainingBalance],
        ['Status', order.order_status, '600'],
        ['Delivery Status', order.delivery_status],
        ['Purpose', order.order_description],
        ['Design Details', order.design_details],
        ['Dimensions', order.dimensions],
        ['Material Requirements', order.material_requirements],
        ['Color', order.color],
        ['Special Requests', order.special_requests],
    ]);

    modalContent.replaceChildren(table);

    if (!modal.open) modal.showModal();
}

function closeOrderModal() {
    const modal = document.getElementById("order-details-modal");
    if (modal && typeof modal.close === "function") {
        modal.close();
    }
    currentOrderId = null;
}

async function loadOrdersWithFilters() {
    const statusInput = document.getElementById("orders-status");
    const dateInput = document.getElementById("orders-date");
    const params = [];
    if (statusInput && statusInput.value) params.push(`status=${encodeURIComponent(statusInput.value)}`);
    if (dateInput && dateInput.value) params.push(`date=${encodeURIComponent(dateInput.value)}`);
    const query = params.length ? '?' + params.join('&') : '';
    await apiRequest(`/orders${query}`);
    // Reload orders after filter
    await loadOrders();
}

async function openOrderPricingModal(orderId) {
    const order = ordersList.find(o => o.order_id === orderId);
    if (!order) {
        showStatus("Order details not available.", "error");
        return;
    }

    currentOrderId = orderId;
    const modal = document.getElementById("order-pricing-modal");
    const modalTitle = document.getElementById("order-pricing-modal-title");
    const agreedPriceInput = document.getElementById("order-modal-agreed-price");
    const orderStatusSelect = document.getElementById("order-modal-status");

    if (!modal || !modalTitle || !agreedPriceInput || !orderStatusSelect) return;

    modalTitle.textContent = `Order #${orderId} - Price & Status`;
    agreedPriceInput.value = order.agreed_price !== null && order.agreed_price !== undefined
        ? parseFloat(order.agreed_price).toFixed(2)
        : '';
    orderStatusSelect.value = order.order_status || 'pending';

    if (!modal.open) modal.showModal();
}

async function executeUpdateOrderPricing() {
    if (!currentOrderId) return;

    const agreedPriceInput = document.getElementById("order-modal-agreed-price");
    const orderStatusSelect = document.getElementById("order-modal-status");

    const agreedPrice = agreedPriceInput ? agreedPriceInput.value.trim() : '';
    const orderStatus = orderStatusSelect ? orderStatusSelect.value : '';

    if (!agreedPrice || !orderStatus) {
        showStatus("Agreed price and order status are required.", "error");
        return;
    }

    // Validate price format
    if (!/^\d{1,8}(\.\d{1,2})?$/.test(agreedPrice)) {
        showStatus("Agreed price must be a valid amount with at most two decimal places.", "error");
        return;
    }

    const priceCents = parseFloat(agreedPrice) * 100;
    if (priceCents <= 0) {
        showStatus("Agreed price must be greater than zero.", "error");
        return;
    }

    const validStatuses = ['pending', 'confirmed', 'in_progress', 'completed', 'cancelled'];
    if (!validStatuses.includes(orderStatus)) {
        showStatus("Invalid order status.", "error");
        return;
    }

    const saveBtn = document.getElementById("order-modal-save-pricing");
    saveBtn.disabled = true;
    saveBtn.textContent = "Saving...";

    try {
        await apiRequest(`/orders/${currentOrderId}/pricing`, {
            method: "PUT",
            body: JSON.stringify({
                agreed_price: agreedPrice,
                order_status: orderStatus,
            }),
        });
        showStatus("Order pricing and status updated successfully.", "success");
        closeOrderPricingModal();
        await loadOrders();
    } catch (error) {
        showStatus(error.message || "Failed to update order pricing.", "error");
    } finally {
        saveBtn.disabled = false;
        saveBtn.textContent = "Save";
    }
}

function closeOrderPricingModal() {
    const modal = document.getElementById("order-pricing-modal");
    if (modal && typeof modal.close === "function") {
        modal.close();
    }
    currentOrderId = null;
}

/* =========================================
   APPOINTMENT ACTIONS
   ========================================= */

async function initializeManagerDashboard() {
    const authorized = await verifyManagerSession();
    if (!authorized) return;
    await loadManagerDashboard();
}

initializeManagerDashboard();