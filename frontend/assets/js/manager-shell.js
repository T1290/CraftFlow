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
    const appointmentCount =
        Number(stats.pending || 0) + Number(stats.confirmed || 0);

    const apptEl = document.getElementById("kpi-appointments");
    if (apptEl) apptEl.textContent = String(appointmentCount);

    [
        "kpi-total-orders",
        "kpi-pending-orders",
        "kpi-production-orders",
        "kpi-completed-orders",
        "kpi-customers",
        "kpi-workers"
    ].forEach(id => {
        const element = document.getElementById(id);
        if (element) element.textContent = "--";
    });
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
        renderAppointments(data.today_appointments || []);
        renderLowStockAlerts(data.low_stock_alerts || []);
        await loadServices();
        await loadServicesMap();
        await loadAppointments();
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

async function initializeManagerDashboard() {
    const authorized = await verifyManagerSession();
    if (!authorized) return;
    await loadManagerDashboard();
}

initializeManagerDashboard();