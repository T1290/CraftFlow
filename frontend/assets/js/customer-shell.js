
"use strict";

document.addEventListener("DOMContentLoaded", () => {
    const navigation = document.getElementById("customer-nav");
    const pageTitle = document.getElementById("customer-page-title");
    const sections = document.querySelectorAll(".mgr-section");
   const menuButton = document.getElementById("customer-menu-btn");
const sidebar = document.querySelector(".mgr-sidebar");
const sidebarToggle = document.getElementById("customer-sidebar-toggle");
    const refreshButton = document.getElementById("customer-refresh-btn");
    const logoutButton = document.getElementById("customer-logout-btn");
    const quickBookButton = document.getElementById("customer-quick-book-btn");
    const statusBanner = document.getElementById("customer-status-banner");
    const customerPaymentsTable = document.getElementById("customer-payments-tbody");

    const bookingForm = document.getElementById("customer-booking-form");
    const serviceSelect = document.getElementById("booking-service");
    const dateInput = document.getElementById("booking-date");
    const startTimeInput = document.getElementById("booking-start-time");
    const endTimeInput = document.getElementById("booking-end-time");
    const purposeInput = document.getElementById("booking-purpose");
    const descriptionInput = document.getElementById("booking-description");
    const availabilityButton = document.getElementById("check-availability-btn");
    const submitBookingButton = document.getElementById("submit-booking-btn");
    const availabilityResult = document.getElementById("booking-availability-result");

    const API_BASE = "../../../backend/index.php/api";

    let services = [];
    let customerAppointments = [];
    let customerId = null;
    let availabilityConfirmed = false;
    
const pageInformation = {
    overview: "Overview",
    booking: "Book Appointment",
    appointments: "My Appointments",
    history: "Appointment History",
    orders: "My Orders",
    payments: "My Payments",
    profile: "My Profile"
};
    navigation?.querySelectorAll(".mgr-nav-item").forEach((item) => {
    const label = item.textContent.trim().replace(/\s+/g, " ");
    const words = label.split(" ");

    const shortLabel = words.length > 1
        ? words.map((word) => word[0]).join("").slice(0, 2).toUpperCase()
        : label.slice(0, 1).toUpperCase();

    item.dataset.shortLabel = shortLabel;
    item.title = label;
    item.setAttribute("aria-label", label);
});
    function showBanner(message, isError = false) {
        if (!statusBanner) return;

        statusBanner.textContent = message;
        statusBanner.classList.remove("hidden");
        statusBanner.dataset.state = isError ? "error" : "info";
    }

    function showBookingMessage(message, isError = false) {
        if (!availabilityResult) return;

        availabilityResult.textContent = message;
        availabilityResult.dataset.state = isError ? "error" : "success";
    }

    async function apiRequest(endpoint, options = {}) {
const response = await fetch(`${API_BASE}${endpoint}`, {
    ...options,
    cache: options.cache || "no-store",
    credentials: "include",
    headers: {
        Accept: "application/json",
        ...options.headers
    }
});

        const result = await response.json();

        if (!response.ok || result.success !== true) {
            throw new Error(result.message || "Request failed.");
        }

        return result;
    }

    function showSection(sectionName) {
        const targetSection = document.getElementById(`section-${sectionName}`);

        if (!targetSection) return;

        navigation?.querySelectorAll(".mgr-nav-item").forEach((item) => {
            item.classList.toggle(
                "active",
                item.dataset.section === sectionName
            );
        });

        sections.forEach((section) => {
            section.classList.toggle(
                "active",
                section.id === `section-${sectionName}`
            );
        });

        if (pageTitle) {
            pageTitle.textContent =
                pageInformation[sectionName] || "Customer Dashboard";
        }

        sidebar?.classList.remove("open");
    }

    function renderNextAppointment(appointment) {
        const container = document.getElementById("customer-next-appointment");

        if (!container) return;

        container.replaceChildren();

        if (!appointment) {
            const message = document.createElement("p");
            message.textContent =
                "You do not have any upcoming appointments.";

            const hint = document.createElement("small");
            hint.className = "cust-hint";
            hint.textContent =
                "Book an appointment to consult with a workshop.";

            container.append(message, hint);
            return;
        }

        const service = document.createElement("h4");
        service.textContent = appointment.service_name || "Appointment";

        const date = document.createElement("p");
        date.textContent =
            `Date: ${appointment.appointment_date || "Not available"}`;

        const time = document.createElement("p");
        time.textContent =
            `Time: ${appointment.start_time || "Not available"} - ${appointment.end_time || "Not available"}`;

        const status = document.createElement("p");
        status.textContent =
            `Status: ${appointment.status || "Not available"}`;

        container.append(service, date, time, status);
    }

    async function loadCustomerDashboard() {
        try {
            const result = await apiRequest("/dashboard/customer");

            const data = result.data || {};
            const stats = data.appointment_stats || {};

            const statElements = {
                pending: "customer-pending-count",
                confirmed: "customer-confirmed-count",
                completed: "customer-completed-count",
                cancelled: "customer-cancelled-count"
            };

            Object.entries(statElements).forEach(([key, elementId]) => {
                const element = document.getElementById(elementId);

                if (element) {
                    element.textContent = Number(stats[key] ?? 0);
                }
            });

            renderNextAppointment(data.next_appointment);

        } catch (error) {
            console.error("Customer dashboard error:", error);
            showBanner(error.message || "Unable to load dashboard information.", true);
        }
    }

    async function loadCustomerProfile() {
        try {
            const result = await apiRequest("/auth/me");
            const user = result.data?.user;

            if (!user?.user_id) {
                throw new Error("Unable to identify the logged-in customer.");
            }

            customerId = Number(user.user_id);

        } catch (error) {
            console.error("Customer profile error:", error);
            showBanner(error.message, true);
        }
    }

    async function loadServices() {
        if (!serviceSelect) return;

        try {
            serviceSelect.disabled = true;

            const result = await apiRequest("/services");
            services = result.data || [];

            serviceSelect.replaceChildren();

            const placeholder = document.createElement("option");
            placeholder.value = "";
            placeholder.textContent = "Select a service";
            serviceSelect.appendChild(placeholder);

            services.forEach((service) => {
                if (Number(service.is_active) !== 1) return;

                const option = document.createElement("option");
                option.value = String(service.id);
               option.textContent =
                        `${service.name || service.service_name} (${service.duration_minutes} minutes)`;
                serviceSelect.appendChild(option);
            });

            if (serviceSelect.options.length === 1) {
                showBookingMessage("No active services are currently available.", true);
            }

        } catch (error) {
            console.error("Service loading error:", error);
            showBookingMessage("Unable to load available services. Please refresh.", true);
        } finally {
            serviceSelect.disabled = false;
        }
    }
    function getSelectedService() {
        return services.find(
            (service) => Number(service.id) === Number(serviceSelect?.value)
        );
    }

    function calculateEndTime() {
        const service = getSelectedService();
        const startTime = startTimeInput?.value;

        if (!service || !startTime || !endTimeInput) return;

        const [hours, minutes] = startTime.split(":").map(Number);

        const totalMinutes =
            hours * 60 + minutes + Number(service.duration_minutes);

        const endHours = Math.floor(totalMinutes / 60);
        const endMinutes = totalMinutes % 60;

        if (endHours >= 24) {
            endTimeInput.value = "";
            showBookingMessage("The appointment cannot extend beyond midnight.", true);
            return;
        }

        endTimeInput.value =
            `${String(endHours).padStart(2, "0")}:${String(endMinutes).padStart(2, "0")}`;

        invalidateAvailability();
    }

    function invalidateAvailability() {
        availabilityConfirmed = false;

        if (availabilityResult) {
            availabilityResult.textContent =
                "Appointment details changed. Check availability again.";
            availabilityResult.dataset.state = "info";
        }
    }

    function validateBooking() {
        if (!serviceSelect?.value) {
            throw new Error("Please select a service.");
        }

        if (!dateInput?.value) {
            throw new Error("Please select an appointment date.");
        }

        if (!startTimeInput?.value || !endTimeInput?.value) {
            throw new Error("Please select a start time and valid end time.");
        }

        if (!purposeInput?.value.trim()) {
            throw new Error("Please enter the purpose of your appointment.");
        }

        if (purposeInput.value.trim().length > 200) {
            throw new Error("Purpose cannot exceed 200 characters.");
        }

        if (!customerId) {
            throw new Error("Customer authentication could not be verified. Please sign in again.");
        }

        const today = new Date();
        const localToday =
            `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, "0")}-${String(today.getDate()).padStart(2, "0")}`;

        if (dateInput.value < localToday) {
            throw new Error("Appointment date cannot be in the past.");
        }

        if (endTimeInput.value <= startTimeInput.value) {
            throw new Error("End time must be later than start time.");
        }
    }

    function getBookingTimes() {
        return {
            appointment_date: dateInput.value,
            start_time: `${startTimeInput.value}:00`,
            end_time: `${endTimeInput.value}:00`
        };
    }

    async function checkAvailability() {
        try {
            validateBooking();

            availabilityButton.disabled = true;
            showBookingMessage("Checking appointment availability...");

            const times = getBookingTimes();
            console.log("BOOKING TIMES SENT:", times);

            const query = new URLSearchParams(times);

            const result = await apiRequest(
                `/appointments/availability?${query.toString()}`
            );

            const data = result.data;
            console.log("AVAILABILITY RESPONSE:", data);

            if (data.available) {
                availabilityConfirmed = true;
                showBookingMessage(
                    "This appointment time is available. You can submit your request."
                );
            } else {
                availabilityConfirmed = false;
                showBookingMessage(
                    data.reason || "This appointment time is unavailable. Please choose another time.",
                    true
                );
            }

        } catch (error) {
            availabilityConfirmed = false;
            showBookingMessage(error.message, true);
        } finally {
            availabilityButton.disabled = false;
        }
    }

    async function submitBooking(event) {
        event.preventDefault();

        try {
            validateBooking();

            if (!availabilityConfirmed) {
                throw new Error("Please check appointment availability before submitting.");
            }

            submitBookingButton.disabled = true;
            submitBookingButton.textContent = "Submitting...";

            const bookingData = {
                customer_id: customerId,
                service_id: Number(serviceSelect.value),
                appointment_date: getBookingTimes().appointment_date,
                start_time: getBookingTimes().start_time,
                end_time: getBookingTimes().end_time,
                purpose: purposeInput.value.trim(),
                description: descriptionInput?.value.trim() || ""
            };

            const result = await apiRequest("/appointments", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify(bookingData)
            });

            availabilityConfirmed = false;
            bookingForm.reset();

           showBookingMessage(
                result.message || "Appointment request submitted successfully."
            );

            await Promise.all([
                loadCustomerDashboard(),
                loadAppointments()
            ]);

            showSection("appointments");

        } catch (error) {
            availabilityConfirmed = false;
            showBookingMessage(error.message, true);
        } finally {
            submitBookingButton.disabled = false;
            submitBookingButton.textContent = "Submit Request";
        }
    }



async function loadAppointments() {
    try {
        const result = await apiRequest("/appointments");

        const appointments = Array.isArray(result.data)
            ? result.data
            : result.data?.appointments || [];

        customerAppointments = appointments;

        const tableBody = document.getElementById(
            "customer-appointments-tbody"
        );

        const historyBody = document.getElementById(
            "customer-history-tbody"
        );

        const terminalStatuses = ["COMPLETED", "CANCELLED", "NO_SHOW"];

        const activeAppointments = appointments.filter((appointment) => {
            const status = String(appointment.status || "").toUpperCase();
            return !terminalStatuses.includes(status);
        });

        const historyAppointments = appointments.filter((appointment) => {
            const status = String(appointment.status || "").toUpperCase();
            return terminalStatuses.includes(status);
        });

        // Render My Appointments
        if (tableBody) {
            tableBody.replaceChildren();

            if (activeAppointments.length === 0) {
                const row = document.createElement("tr");
                const cell = document.createElement("td");

                cell.colSpan = 6;
                cell.className = "mgr-empty";
                cell.textContent = "You have no active appointments.";

                row.appendChild(cell);
                tableBody.appendChild(row);
            } else {
                activeAppointments.forEach((appointment) => {
                    const row = document.createElement("tr");

                    const service = services.find(
                        (item) =>
                            Number(item.id) === Number(appointment.service_id)
                    );

                    const serviceName = service
                        ? service.name || service.service_name
                        : "Service #" + appointment.service_id;

                    const values = [
                        serviceName,
                        appointment.appointment_date || "—",
                        appointment.start_time || "—",
                        appointment.end_time || "—",
                        appointment.status || "—"
                    ];

                    values.forEach((value) => {
                        const cell = document.createElement("td");
                        cell.textContent = value;
                        row.appendChild(cell);
                    });

                    // Actions column
                    const actionsCell = document.createElement("td");

                    // View Details button
                    const viewButton = document.createElement("button");
                    viewButton.type = "button";
                    viewButton.className = "mgr-btn mgr-btn-primary";
                    viewButton.textContent = "View Details";
                    viewButton.dataset.viewAppointment = appointment.id;

                    actionsCell.appendChild(viewButton);

                    // Cancel button
                    const status = String(
                        appointment.status || ""
                    ).toUpperCase();

                    if (!["COMPLETED", "NO_SHOW", "CANCELLED"].includes(status)) {
                        const cancelButton = document.createElement("button");

                        cancelButton.type = "button";
                        cancelButton.className = "mgr-btn mgr-btn-outline";
                        cancelButton.textContent = "Cancel";
                        cancelButton.dataset.cancelAppointment = appointment.id;

                        actionsCell.appendChild(cancelButton);
                    }

                    row.appendChild(actionsCell);
                    tableBody.appendChild(row);
                });
            }
        }

        // Render Appointment History
        if (historyBody) {
            historyBody.replaceChildren();

            if (historyAppointments.length === 0) {
                const row = document.createElement("tr");
                const cell = document.createElement("td");

                cell.colSpan = 4;
                cell.className = "mgr-empty";
                cell.textContent = "No appointment history available.";

                row.appendChild(cell);
                historyBody.appendChild(row);
            } else {
                historyAppointments.forEach((appointment) => {
                    const row = document.createElement("tr");

                    const service = services.find(
                        (item) =>
                            Number(item.id) === Number(appointment.service_id)
                    );

                    const serviceName = service
                        ? service.name || service.service_name
                        : "Service #" + appointment.service_id;

const values = [
    serviceName,
    appointment.appointment_date || "—",
    appointment.purpose || "—",
    appointment.status || "—"
];

values.forEach((value) => {
    const cell = document.createElement("td");
    cell.textContent = value;
    row.appendChild(cell);
});

// Actions column
const actionsCell = document.createElement("td");

const viewButton = document.createElement("button");
viewButton.type = "button";
viewButton.className = "mgr-btn mgr-btn-primary";
viewButton.textContent = "View Details";
viewButton.dataset.viewAppointment = appointment.id;

actionsCell.appendChild(viewButton);
row.appendChild(actionsCell);

historyBody.appendChild(row);

                });
            }
        }

} catch (error) {
    console.error("Appointment loading error:", error);

    showBanner(
        error.message || "Unable to load appointments. Please refresh.",
        true
    );
}
}

// ============================================================
// CUSTOMER ORDER MANAGEMENT
// ============================================================

const customerOrderForm = document.getElementById(
    "customer-order-form"
);

const customerOrdersTable = document.getElementById(
    "customer-orders-tbody"
);

const customerOrderMessage = document.getElementById(
    "customer-order-message"
);

const customerOrderSubmit = document.getElementById(
    "customer-order-submit"
);

function showCustomerOrderMessage(message, isError = false) {
    if (!customerOrderMessage) return;

    customerOrderMessage.textContent = message;
    customerOrderMessage.dataset.state = isError ? "error" : "success";
}

function formatOrderMoney(value) {
    if (value === null || value === undefined || value === "") {
        return "Not priced";
    }

    const amount = Number(value);

    if (!Number.isFinite(amount)) {
        return "Not available";
    }

    return `ETB ${amount.toLocaleString("en-ET", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    })}`;
}

async function loadCustomerOrders() {
    if (!customerOrdersTable) return;

    try {
        const result = await apiRequest("/orders");

        const orders = Array.isArray(result.data)
            ? result.data
            : result.data?.orders || [];

        customerOrdersTable.replaceChildren();

        if (orders.length === 0) {
            const row = document.createElement("tr");
            const cell = document.createElement("td");

            cell.colSpan = 7;
            cell.className = "mgr-empty";
            cell.textContent = "You have not submitted any custom orders.";

            row.appendChild(cell);
            customerOrdersTable.appendChild(row);
            return;
        }

        orders.forEach((order) => {
            const row = document.createElement("tr");

            const values = [
                `#${order.order_id}`,
                order.product_name || "Unnamed product",
                String(order.quantity ?? 0),
                formatOrderMoney(order.agreed_price),
                formatOrderMoney(order.total_paid ?? 0),
                order.remaining_balance === null
                    ? "Awaiting price"
                    : formatOrderMoney(order.remaining_balance),
                order.order_status || "Pending"
            ];

            values.forEach((value) => {
                const cell = document.createElement("td");
                cell.textContent = value;
                row.appendChild(cell);
            });

            customerOrdersTable.appendChild(row);
        });

    } catch (error) {
        console.error("Customer orders loading error:", error);

        customerOrdersTable.replaceChildren();

        const row = document.createElement("tr");
        const cell = document.createElement("td");

        cell.colSpan = 7;
        cell.className = "mgr-empty";
        cell.textContent = "Unable to load your orders. Please refresh.";

        row.appendChild(cell);
        customerOrdersTable.appendChild(row);
    }
}
async function loadCustomerPayments() {
    if (!customerPaymentsTable) return;

    try {
        const result = await apiRequest("/payments");

        const payments = Array.isArray(result.data)
            ? result.data
            : result.data?.submissions || [];

        customerPaymentsTable.replaceChildren();

        if (payments.length === 0) {
            const row = document.createElement("tr");
            const cell = document.createElement("td");

            cell.colSpan = 7;
            cell.className = "mgr-empty";
            cell.textContent = "No payment submissions found.";

            row.appendChild(cell);
            customerPaymentsTable.appendChild(row);
            return;
        }

        payments.forEach((payment) => {
            const row = document.createElement("tr");

            const submittedDate = payment.submitted_at
                ? new Date(payment.submitted_at).toLocaleDateString("en-ET")
                : "Not available";

            const values = [
                `#${payment.submission_id}`,
                `${payment.product_name || "Unnamed product"} (#${payment.order_id})`,
                formatOrderMoney(payment.amount),
                payment.payment_method || "Not specified",
                payment.payment_type || "Not specified",
                payment.status || "Pending",
                submittedDate
            ];

            values.forEach((value) => {
                const cell = document.createElement("td");
                cell.textContent = value;
                row.appendChild(cell);
            });

            customerPaymentsTable.appendChild(row);
        });

    } catch (error) {
        console.error("Customer payments loading error:", error);

        customerPaymentsTable.replaceChildren();

        const row = document.createElement("tr");
        const cell = document.createElement("td");

        cell.colSpan = 7;
        cell.className = "mgr-empty";
        cell.textContent = "Unable to load payment history. Please refresh.";

        row.appendChild(cell);
        customerPaymentsTable.appendChild(row);
    }
}
async function submitCustomerOrder(event) {
    event.preventDefault();

    if (!customerOrderForm || !customerOrderSubmit) return;

    const formData = new FormData(customerOrderForm);

    const payload = {
        product_name: String(formData.get("product_name") || "").trim(),
        quantity: Number(formData.get("quantity")),
        order_description: String(
            formData.get("order_description") || ""
        ).trim(),
        design_details: String(
            formData.get("design_details") || ""
        ).trim(),
        dimensions: String(
            formData.get("dimensions") || ""
        ).trim(),
        material_requirements: String(
            formData.get("material_requirements") || ""
        ).trim(),
        color: String(formData.get("color") || "").trim(),
        special_requests: String(
            formData.get("special_requests") || ""
        ).trim()
    };

    if (!payload.product_name || !Number.isInteger(payload.quantity)
        || payload.quantity < 1) {
        showCustomerOrderMessage(
            "Enter a product name and a valid quantity.",
            true
        );
        return;
    }

    customerOrderSubmit.disabled = true;
    customerOrderSubmit.textContent = "Submitting...";

    try {
        const result = await apiRequest("/orders", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify(payload)
        });

        customerOrderForm.reset();

        const successMessage =
            result.message || "Your custom order was submitted successfully.";

        showCustomerOrderMessage(successMessage);

        await loadCustomerOrders();

    } catch (error) {
        console.error("Customer order submission error:", error);

        showCustomerOrderMessage(
            error.message || "Unable to submit your custom order.",
            true
        );

    } finally {
        customerOrderSubmit.disabled = false;
        customerOrderSubmit.textContent = "Submit Custom Order";
    }
}

customerOrderForm?.addEventListener(
    "submit",
    submitCustomerOrder
);

const appointmentsTable = document.getElementById(
    "customer-appointments-tbody"
);
const handleAppointmentTableClick = async (event) => {

    // View appointment details
    const viewButton = event.target.closest("[data-view-appointment]");

    if (viewButton) {
        const appointmentId = Number(viewButton.dataset.viewAppointment);

        const appointment = customerAppointments.find(
            (item) => Number(item.id) === appointmentId
        );

        if (!appointment) {
            alert("Appointment details could not be found.");
            return;
        }

        const service = services.find(
            (item) => Number(item.id) === Number(appointment.service_id)
        );

        document.getElementById("detail-appointment-id").value =
            appointment.id ?? "";

        document.getElementById("detail-appointment-service").value =
            service?.name || service?.service_name || "Unknown service";

        document.getElementById("detail-appointment-date").value =
            appointment.appointment_date || "—";

        document.getElementById("detail-appointment-start").value =
            appointment.start_time || "—";

        document.getElementById("detail-appointment-end").value =
            appointment.end_time || "—";

        document.getElementById("detail-appointment-purpose").value =
            appointment.purpose || "Not provided";

        document.getElementById("detail-appointment-description").value =
            appointment.description || "Not provided";

        document.getElementById("detail-appointment-status").value =
            appointment.status || "Unknown";

        document.getElementById("detail-appointment-manager-notes").value =
            appointment.manager_notes || "No manager notes";

        const detailsDialog = document.getElementById(
            "customer-appointment-details-modal"
        );

        detailsDialog?.showModal();
        return;
    }

    // Cancel appointment
    const button = event.target.closest("[data-cancel-appointment]");

    if (!button) return;

    const appointmentId = button.dataset.cancelAppointment;

    const confirmed = window.confirm(
        "Are you sure you want to cancel this appointment?"
    );

    if (!confirmed) return;

    button.disabled = true;
    button.textContent = "Cancelling...";

    try {
        const result = await apiRequest(
            `/appointments/${appointmentId}/cancel`,
            {
                method: "PUT",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify({
                    reason: "Cancelled by customer"
                })
            }
        );

        alert(result.message || "Appointment cancelled successfully.");

        await Promise.all([
            loadAppointments(),
            loadCustomerDashboard()
        ]);

    } catch (error) {
        alert(error.message || "Unable to cancel appointment.");

        button.disabled = false;
        button.textContent = "Cancel";
    }
};

appointmentsTable?.addEventListener("click", handleAppointmentTableClick);

const historyTable = document.getElementById("customer-history-tbody");
historyTable?.addEventListener("click", handleAppointmentTableClick);
// Close appointment details dialog
const appointmentDetailsDialog = document.getElementById(
    "customer-appointment-details-modal"
);

const closeAppointmentDetails = () => {
    appointmentDetailsDialog?.close();
};

document.getElementById(
    "customer-appointment-details-close"
)?.addEventListener("click", closeAppointmentDetails);

document.getElementById(
    "customer-appointment-details-close-btn"
)?.addEventListener("click", closeAppointmentDetails);

    navigation?.addEventListener("click", (event) => {
        const button = event.target.closest("[data-section]");

        if (!button) return;

        showSection(button.dataset.section);
    });

    quickBookButton?.addEventListener("click", () => {
        showSection(quickBookButton.dataset.goSection || "booking");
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

refreshButton?.addEventListener("click", async () => {
refreshButton.disabled = true;
refreshButton.innerHTML = `
    <span class="refresh-spinner" aria-hidden="true">⟳</span>
    Refreshing...
`;

try {
await Promise.all([
    loadCustomerDashboard(),
    loadServices(),
    loadAppointments(),
    loadCustomerOrders(),
    loadCustomerPayments()
]);

} catch (error) {
    console.error("Customer dashboard refresh error:", error);

    showBanner(
        error.message || "Unable to refresh customer dashboard.",
        true
    );
} finally {
    refreshButton.disabled = false;
    refreshButton.innerHTML = "↻ Refresh";
    }
});

logoutButton?.addEventListener("click", async () => {
    const confirmed = window.confirm("Are you sure you want to log out?");

    if (!confirmed) {
        return;
    }

    logoutButton.disabled = true;

    try {
        await apiRequest("/auth/logout", {
            method: "POST"
        });
    } catch (error) {
        console.error("Logout error:", error);
    } finally {
        window.location.href = "../../index.html";
    }
});

    serviceSelect?.addEventListener("change", calculateEndTime);
    startTimeInput?.addEventListener("change", calculateEndTime);

    dateInput?.addEventListener("change", invalidateAvailability);
    purposeInput?.addEventListener("input", invalidateAvailability);
    descriptionInput?.addEventListener("input", invalidateAvailability);
    endTimeInput?.addEventListener("change", invalidateAvailability);

    availabilityButton?.addEventListener("click", checkAvailability);
    bookingForm?.addEventListener("submit", submitBooking);

// Initial loading
loadCustomerProfile();
loadCustomerDashboard();

loadServices().then(() => {
    loadAppointments();
});

loadCustomerOrders();
});
