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

        if (!["MANAGER", "Administrator"].includes(user.role)) {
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

function renderServices(services) {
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
        actionsCell.textContent = "--";
        row.appendChild(actionsCell);

        tbody.appendChild(row);
    });
}

async function loadServices() {
    try {
        const result = await apiRequest("/services?include_inactive=true");
        renderServices(result.data || []);
    } catch (error) {
        renderServices([]);
        console.error("Unable to load services:", error);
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

function renderAppointmentsTable(appointments) {
    const tbody = document.getElementById("appointments-tbody");
    if (!tbody) return;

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

        const viewBtn = document.createElement("button");
        viewBtn.textContent = 'View';
        viewBtn.className = 'mgr-btn mgr-btn-outline';
        viewBtn.style.fontSize = '11px';
        viewBtn.style.padding = '4px 8px';
        viewBtn.onclick = () => viewAppointmentDetails(apt.id);
        actionsCell.appendChild(viewBtn);

        if (apt.status === 'PENDING') {
            const approveBtn = document.createElement("button");
            approveBtn.textContent = 'Approve';
            approveBtn.className = 'mgr-btn mgr-btn-primary';
            approveBtn.style.fontSize = '11px';
            approveBtn.style.padding = '4px 8px';
            approveBtn.onclick = () => openApproveModal(apt.id);
            actionsCell.appendChild(approveBtn);

            const rejectBtn = document.createElement("button");
            rejectBtn.textContent = 'Reject';
            rejectBtn.className = 'mgr-btn mgr-btn-outline';
            rejectBtn.style.fontSize = '11px';
            rejectBtn.style.padding = '4px 8px';
            rejectBtn.onclick = () => openRejectModal(apt.id);
            actionsCell.appendChild(rejectBtn);
        }

        const rescheduleBtn = document.createElement("button");
        rescheduleBtn.textContent = 'Reschedule';
        rescheduleBtn.className = 'mgr-btn mgr-btn-outline';
        rescheduleBtn.style.fontSize = '11px';
        rescheduleBtn.style.padding = '4px 8px';
        rescheduleBtn.onclick = () => openRescheduleModal(apt.id);
        actionsCell.appendChild(rescheduleBtn);

        const assignBtn = document.createElement("button");
        assignBtn.textContent = 'Assign Worker';
        assignBtn.className = 'mgr-btn mgr-btn-outline';
        assignBtn.style.fontSize = '11px';
        assignBtn.style.padding = '4px 8px';
        assignBtn.onclick = () => openAssignWorkerModal(apt.id);
        actionsCell.appendChild(assignBtn);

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
        }
    } else {
        modalTitle.textContent = "Add Worker";
        modalSave.textContent = "Save Worker";
        // Show password field for add (required)
        document.getElementById("worker-modal-password").required = true;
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
        showStatus("Full name, username, and password are required.", "error");
        return;
    }

    if (password.length < 6) {
        showStatus("Password must be at least 6 characters.", "error");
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
        showStatus("Worker created successfully.", "success");
        closeWorkerModal();
        await loadWorkers();
    } catch (error) {
        showStatus(error.message || "Failed to create worker.", "error");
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
        showStatus("Full name and username are required.", "error");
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
        showStatus("Worker updated successfully.", "success");
        closeWorkerModal();
        await loadWorkers();
    } catch (error) {
        showStatus(error.message || "Failed to update worker.", "error");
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
        showStatus(`Worker ${newStatus === 'ACTIVE' ? 'activated' : 'deactivated'} successfully.`, "success");
        await loadWorkers();
    } catch (error) {
        showStatus(error.message || `Failed to ${actionLabel} worker.`, "error");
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

function openActionModal(title, contentHtml, confirmText, confirmHandler) {
    if (!modal || !modalTitle || !modalBody) return;

    modalTitle.textContent = title;
    modalBody.replaceChildren();

    const container = document.createElement('div');
    container.innerHTML = contentHtml;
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

    const detailsHtml = `
        <table style="width:100%; border-collapse: collapse; margin-top: 8px;">
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">ID</td><td style="padding:4px; border-bottom:1px solid var(--border);">${apt.id}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Customer</td><td style="padding:4px; border-bottom:1px solid var(--border);">Customer #${apt.customer_id}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Service</td><td style="padding:4px; border-bottom:1px solid var(--border);">${servicesMap[apt.service_id] || `Service #${apt.service_id}`}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Date</td><td style="padding:4px; border-bottom:1px solid var(--border);">${apt.appointment_date || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Start Time</td><td style="padding:4px; border-bottom:1px solid var(--border);">${apt.start_time || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">End Time</td><td style="padding:4px; border-bottom:1px solid var(--border);">${apt.end_time || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Purpose</td><td style="padding:4px; border-bottom:1px solid var(--border);">${apt.purpose || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Description</td><td style="padding:4px; border-bottom:1px solid var(--border);">${apt.description || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Status</td><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">${apt.status || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Assigned Worker</td><td style="padding:4px; border-bottom:1px solid var(--border);">${apt.assigned_user_id ? `Worker #${apt.assigned_user_id}` : '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Creation Source</td><td style="padding:4px; border-bottom:1px solid var(--border);">${apt.creation_source || '--'}</td></tr>
        </table>
    `;

    openActionModal('Appointment Details', detailsHtml, 'Close', () => {});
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
        showSection("services");
        openNoticeModal(
            "Add Service",
            "Service creation requires connecting the backend POST /services endpoint."
        );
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

document.getElementById("create-service-btn")?.addEventListener("click", () => {
    openNoticeModal(
        "Add Service",
        "Service creation requires a backend POST /services endpoint."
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

// Order management event listeners
const ordersSearchInput = document.getElementById("orders-search");
const ordersStatusSelect = document.getElementById("orders-status");
const ordersDateInput = document.getElementById("orders-date");
const orderDetailsModal = document.getElementById("order-details-modal");
const orderModalClose = document.getElementById("order-modal-close");
const orderPricingModal = document.getElementById("order-pricing-modal");
const orderPricingClose = document.getElementById("order-pricing-modal-close");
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

    modalContent.innerHTML = `
        <table style="width:100%; border-collapse: collapse; margin-top: 8px;">
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Order ID</td><td style="padding:4px; border-bottom:1px solid var(--border);">#${order.order_id}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Customer</td><td style="padding:4px; border-bottom:1px solid var(--border);">${order.customer_name || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Product</td><td style="padding:4px; border-bottom:1px solid var(--border);">${order.product_name || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Quantity</td><td style="padding:4px; border-bottom:1px solid var(--border);">${order.quantity || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Order Date</td><td style="padding:4px; border-bottom:1px solid var(--border);">${order.order_date || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Due Date</td><td style="padding:4px; border-bottom:1px solid var(--border);">${order.expected_delivery_date || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Agreed Price</td><td style="padding:4px; border-bottom:1px solid var(--border);">${agreedPrice}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Total Paid</td><td style="padding:4px; border-bottom:1px solid var(--border);">${totalPaid}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Remaining Balance</td><td style="padding:4px; border-bottom:1px solid var(--border);">${remainingBalance}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Status</td><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">${order.order_status || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Delivery Status</td><td style="padding:4px; border-bottom:1px solid var(--border);">${order.delivery_status || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Purpose</td><td style="padding:4px; border-bottom:1px solid var(--border);">${order.order_description || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Design Details</td><td style="padding:4px; border-bottom:1px solid var(--border);">${order.design_details || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Dimensions</td><td style="padding:4px; border-bottom:1px solid var(--border);">${order.dimensions || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Material Requirements</td><td style="padding:4px; border-bottom:1px solid var(--border);">${order.material_requirements || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Color</td><td style="padding:4px; border-bottom:1px solid var(--border);">${order.color || '--'}</td></tr>
            <tr><td style="padding:4px; border-bottom:1px solid var(--border); font-weight:600;">Special Requests</td><td style="padding:4px; border-bottom:1px solid var(--border);">${order.special_requests || '--'}</td></tr>
        </table>
    `;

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
    const modalTitle = document.getElementById("order-modal-title");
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