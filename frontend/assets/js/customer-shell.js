"use strict";

document.addEventListener("DOMContentLoaded", () => {
    const navigation = document.getElementById("customer-nav");
    const pageTitle = document.getElementById("customer-page-title");
    const sections = document.querySelectorAll(".mgr-section");
    const menuButton = document.getElementById("customer-menu-btn");
    const sidebar = document.querySelector(".mgr-sidebar");
    const refreshButton = document.getElementById("customer-refresh-btn");
    const logoutButton = document.getElementById("customer-logout-btn");
    const quickBookButton = document.getElementById("customer-quick-book-btn");
    const statusBanner = document.getElementById("customer-status-banner");

    const API_BASE = "../../../backend/index.php/api";

    const pageInformation = {
        overview: "Overview",
        booking: "Book Appointment",
        appointments: "My Appointments",
        history: "Appointment History",
        profile: "My Profile"
    };

    function showBanner(message, isError = false) {
        if (!statusBanner) return;
        statusBanner.textContent = message;
        statusBanner.classList.remove("hidden");
        statusBanner.dataset.state = isError ? "error" : "info";
    }

    function showSection(sectionName) {
        const targetSection = document.getElementById(`section-${sectionName}`);
        if (!targetSection) return;

        navigation?.querySelectorAll(".mgr-nav-item").forEach((item) => {
            item.classList.toggle("active", item.dataset.section === sectionName);
        });

        sections.forEach((section) => {
            section.classList.toggle("active", section.id === `section-${sectionName}`);
        });

        if (pageTitle) {
            pageTitle.textContent = pageInformation[sectionName] || "Customer Dashboard";
        }

        sidebar?.classList.remove("open");
    }

    // Dashboard navigation
    navigation?.addEventListener("click", (event) => {
        const button = event.target.closest("[data-section]");
        if (!button) return;
        showSection(button.dataset.section);
    });

    // Overview CTA -> Book Appointment tab
    quickBookButton?.addEventListener("click", () => {
        const targetSection = quickBookButton.dataset.goSection || "booking";
        showSection(targetSection);
    });

    // Mobile sidebar toggle
    menuButton?.addEventListener("click", () => {
        sidebar?.classList.toggle("open");
    });

    // Refresh dashboard
    refreshButton?.addEventListener("click", () => {
        window.location.reload();
    });

    // Sign out (destroys PHP session if available, then redirects)
    logoutButton?.addEventListener("click", async () => {
        logoutButton.disabled = true;
        try {
            await fetch(`${API_BASE}/auth/logout`, {
                method: "POST",
                credentials: "include"
            });
        } catch (_) {
            // Still redirect even if offline or endpoint is not wired yet
            showBanner("Signed out locally. Redirecting...", false);
        } finally {
            window.location.href = "../../index.html";
        }
    });
});