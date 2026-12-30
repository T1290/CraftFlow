"use strict";

/* =========================================
   CRAFTFLOW - SHARED PROFILE MODAL CONTROLLER
   Works with Customer, Manager, and Worker dashboards.
   Reads role from data-role on .mgr-shell and builds element IDs accordingly.
   ========================================= */

(function () {
    const shell = document.querySelector(".mgr-shell");
    const role = shell ? shell.dataset.role : "customer";
    const apiBase = shell ? shell.dataset.apiBase : "";

    // Build role-specific element IDs
    const id = (suffix) => `${role}-${suffix}`;

    const editBtn = document.getElementById(id("edit-profile-btn"));
    const modal = document.getElementById(id("profile-modal"));
    const modalClose = document.getElementById(id("profile-modal-close"));
    const modalCancel = document.getElementById(id("profile-modal-cancel"));
    const modalSave = document.getElementById(id("profile-modal-save"));

    // Profile summary card elements (read-only preview)
    const nameEl = document.getElementById(id("profile-name"));
    const usernameEl = document.getElementById(id("profile-username"));
    const roleEl = document.getElementById(id("profile-role"));

    // Modal input fields
    const modalNameEl = document.getElementById(id("profile-name-input"));
    const modalUsernameEl = document.getElementById(id("profile-username-input"));
    const modalEmailEl = document.getElementById(id("profile-email-input"));
    const modalPhoneEl = document.getElementById(id("profile-phone-input"));
    const modalRoleEl = document.getElementById(id("profile-role-input"));
    // Password change fields
const currentPasswordEl = document.getElementById(id("profile-current-password"));
const newPasswordEl = document.getElementById(id("profile-new-password"));
const confirmPasswordEl = document.getElementById(id("profile-confirm-password"));
const passwordChangeBtn = document.getElementById(id("profile-password-change"));
    const sidebarProfileBtn = document.getElementById(id("nav-profile"));

    let currentUser = null;
    // Password visibility toggles
function setupPasswordToggle(fieldSuffix, label) {
    const input = document.getElementById(id(fieldSuffix));
    const toggle = document.getElementById(id(`${fieldSuffix}-toggle`));

    if (!input || !toggle) return;

    toggle.addEventListener("click", () => {
        const showing = input.type === "password";

        input.type = showing ? "text" : "password";
        toggle.setAttribute(
            "aria-label",
            `${showing ? "Hide" : "Show"} ${label}`
        );
        toggle.setAttribute("aria-pressed", String(showing));
    });
}

setupPasswordToggle("profile-current-password", "current password");
setupPasswordToggle("profile-new-password", "new password");
setupPasswordToggle("profile-confirm-password", "confirmation password");

    async function loadProfile() {
        try {
            const response = await fetch(`${apiBase}/auth/me`, {
                method: "GET",
                credentials: "include",
                headers: { Accept: "application/json" }
            });
            if (!response.ok) return;
            const result = await response.json();
            currentUser = result.data?.user ?? result.data;
            if (!currentUser) return;

            const displayName = currentUser.full_name || currentUser.username || "--";
            const displayUsername = currentUser.username || "--";
            const displayRole = String(currentUser.role || "").toUpperCase();
            const displayEmail = currentUser.email || "--";
            const displayPhone = currentUser.phone_number || "--";

            // Profile summary card (read-only preview)
            if (nameEl) nameEl.textContent = displayName;
            if (usernameEl) usernameEl.textContent = displayUsername;
            if (roleEl) roleEl.textContent = displayRole;

            // Modal input fields
            if (modalNameEl) modalNameEl.value = currentUser.full_name || "";
            if (modalUsernameEl) modalUsernameEl.value = currentUser.username || "";
            if (modalEmailEl) modalEmailEl.value = currentUser.email || "";
            if (modalPhoneEl) modalPhoneEl.value = currentUser.phone_number || "";
            if (modalRoleEl) modalRoleEl.value = displayRole;
        } catch (_) {
            // Profile data is non-critical; fail silently
        }
    }

    function openModal() {
        if (modal && typeof modal.showModal === "function") {
            modal.showModal();
        }
    }

    function closeModal() {
        if (modal && typeof modal.close === "function") {
            modal.close();
        }
    }

    // Event listeners — all null-guarded
    editBtn?.addEventListener("click", openModal);
    modalClose?.addEventListener("click", closeModal);
    modalCancel?.addEventListener("click", closeModal);
    modalSave?.addEventListener("click", () => {
        closeModal();
    });

    // Change account password
passwordChangeBtn?.addEventListener("click", async () => {
    const currentPassword = currentPasswordEl?.value ?? "";
    const newPassword = newPasswordEl?.value ?? "";
    const confirmPassword = confirmPasswordEl?.value ?? "";

    if (!currentPassword || !newPassword || !confirmPassword) {
        alert("Please complete all password fields.");
        return;
    }

    if (newPassword.length < 6) {
        alert("New password must be at least 6 characters.");
        return;
    }

    if (newPassword !== confirmPassword) {
        alert("New password and confirmation do not match.");
        return;
    }

    const originalText = passwordChangeBtn.textContent;
    passwordChangeBtn.disabled = true;
    passwordChangeBtn.textContent = "Changing...";

    try {
        const response = await fetch(`${apiBase}/auth/change-password`, {
            method: "POST",
            credentials: "include",
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                current_password: currentPassword,
                new_password: newPassword
            })
        });

        const result = await response.json();

        if (!response.ok || result.success !== true) {
            throw new Error(result.message || "Password change failed.");
        }

        alert(result.message || "Password changed successfully.");

        currentPasswordEl.value = "";
        newPasswordEl.value = "";
        confirmPasswordEl.value = "";

    } catch (error) {
        alert(error.message || "Unable to change password.");
    } finally {
        passwordChangeBtn.disabled = false;
        passwordChangeBtn.textContent = originalText;
    }
});

    // Click backdrop to close
    modal?.addEventListener("click", (event) => {
        if (event.target === modal) closeModal();
    });

    // Profile nav item click (handles Manager, whose shell has no "profile" entry)
    if (sidebarProfileBtn) {
        sidebarProfileBtn.addEventListener("click", () => {
            const section = document.getElementById("section-profile");
            if (!section) return;
            document.querySelectorAll(".mgr-section").forEach((s) => s.classList.remove("active"));
            section.classList.add("active");
            document.querySelectorAll(".mgr-nav-item").forEach((n) => n.classList.remove("active"));
            sidebarProfileBtn.classList.add("active");
            const pageTitle =
                document.getElementById(`${role}-page-title`) ||
                document.getElementById("mgr-page-title") ||
                document.getElementById("worker-page-title");
            if (pageTitle) pageTitle.textContent = "My Profile";
        });
    }

    loadProfile();
})();
