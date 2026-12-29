"use strict";

/* =========================================
   WORKSHOP - WELCOME & AUTHENTICATION
   ========================================= */

const API_BASE = "../backend/index.php/api";

const welcomeScreen = document.getElementById("welcome-screen");
const authScreen = document.getElementById("auth-screen");
const materialsImg = document.querySelector(".welcome-materials-img");

const getStartedBtn = document.getElementById("get-started-btn");
const goLoginBtn = document.getElementById("go-login-btn");
const backToWelcomeBtn = document.getElementById("back-to-welcome");
const mobileBackToWelcomeBtn = document.getElementById("mobile-back-to-welcome");

const loginForm = document.getElementById("login-form");
const registerForm = document.getElementById("register-form");
const forgotPasswordForm = document.getElementById("forgot-password-form");
const resetPasswordForm = document.getElementById("reset-password-form");

/* -----------------------------------------
   LOGIN PASSWORD VISIBILITY
----------------------------------------- */

const loginPassword = document.getElementById("login-password");
const loginPasswordToggle = document.getElementById("login-password-toggle");

loginPasswordToggle?.addEventListener("click", () => {
    if (!loginPassword) return;

    const isPasswordHidden = loginPassword.type === "password";

    loginPassword.type = isPasswordHidden ? "text" : "password";

    loginPasswordToggle.setAttribute(
        "aria-label",
        isPasswordHidden ? "Hide password" : "Show password"
    );

    loginPasswordToggle.setAttribute(
        "aria-pressed",
        String(isPasswordHidden)
    );
});
/* -----------------------------------------
   REGISTRATION PASSWORD VISIBILITY
----------------------------------------- */

const registerPassword = document.getElementById("register-password");
const registerPasswordToggle = document.getElementById("register-password-toggle");

registerPasswordToggle?.addEventListener("click", () => {
    if (!registerPassword) return;

    const isPasswordHidden = registerPassword.type === "password";

    registerPassword.type = isPasswordHidden ? "text" : "password";

    registerPasswordToggle.setAttribute(
        "aria-label",
        isPasswordHidden ? "Hide password" : "Show password"
    );

    registerPasswordToggle.setAttribute(
        "aria-pressed",
        String(isPasswordHidden)
    );
});
const registerConfirmPassword = document.getElementById(
    "register-confirm-password"
);

const registerConfirmPasswordToggle = document.getElementById(
    "register-confirm-password-toggle"
);

registerConfirmPasswordToggle?.addEventListener("click", () => {
    if (!registerConfirmPassword) return;

    const isPasswordHidden = registerConfirmPassword.type === "password";

    registerConfirmPassword.type = isPasswordHidden ? "text" : "password";

    registerConfirmPasswordToggle.setAttribute(
        "aria-label",
        isPasswordHidden
            ? "Hide confirmation password"
            : "Show confirmation password"
    );

    registerConfirmPasswordToggle.setAttribute(
        "aria-pressed",
        String(isPasswordHidden)
    );
});

const authTitle = document.getElementById("auth-title");
const authDescription = document.getElementById("auth-description");

const showRegisterBtn = document.getElementById("show-register");
const showLoginBtn = document.getElementById("show-login");
const showForgotPasswordBtn = document.getElementById("show-forgot-password");
const forgotBackToLoginBtn = document.getElementById("forgot-back-to-login");
const resetBackToLoginBtn = document.getElementById("reset-back-to-login");
const resetRequestNewBtn = document.getElementById("reset-request-new-btn");
const resetFieldsWrap = document.getElementById("reset-fields-wrap");

const loginMessage = document.getElementById("login-message");
const registerMessage = document.getElementById("register-message");
const forgotMessage = document.getElementById("forgot-message");
const resetMessage = document.getElementById("reset-message");

const resetNewPassword = document.getElementById("reset-new-password");
const resetConfirmPassword = document.getElementById("reset-confirm-password");

let activeResetToken = null;

function setupPasswordToggle(inputEl, toggleEl, fieldLabel) {
    if (!inputEl || !toggleEl) return;

    toggleEl.addEventListener("click", () => {
        const isPasswordHidden = inputEl.type === "password";
        inputEl.type = isPasswordHidden ? "text" : "password";
        toggleEl.setAttribute(
            "aria-label",
            `${isPasswordHidden ? "Hide" : "Show"} ${fieldLabel}`
        );
        toggleEl.setAttribute("aria-pressed", String(isPasswordHidden));
    });
}

setupPasswordToggle(
    resetNewPassword,
    document.getElementById("reset-new-password-toggle"),
    "new password"
);
setupPasswordToggle(
    resetConfirmPassword,
    document.getElementById("reset-confirm-password-toggle"),
    "confirmation password"
);

/* -----------------------------------------
   API REQUEST HELPER
----------------------------------------- */

async function apiRequest(endpoint, options = {}) {
    const response = await fetch(`${API_BASE}${endpoint}`, {
        ...options,
        credentials: "include",
        headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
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

/* -----------------------------------------
   FORM MESSAGE HELPER
----------------------------------------- */

function showMessage(element, message, type = "error") {
    if (!element) return;
    element.textContent = message;
    element.className = `form-message ${type}`;
}

function clearMessage(element) {
    if (!element) return;
    element.textContent = "";
    element.className = "form-message";
}

/* -----------------------------------------
   MATERIALS CLICK ANIMATION
----------------------------------------- */

function animateMaterials() {
    if (!materialsImg) return;
    materialsImg.classList.remove("is-moving");
    void materialsImg.offsetWidth;
    materialsImg.classList.add("is-moving");
}

materialsImg?.addEventListener("click", (event) => {
    event.stopPropagation();
    animateMaterials();
});

welcomeScreen?.addEventListener("click", (event) => {
    if (event.target.closest("button")) return;
    animateMaterials();
});

/* -----------------------------------------
   SCREEN & FORM SWITCHING
----------------------------------------- */

function clearAllAuthMessages() {
    clearMessage(loginMessage);
    clearMessage(registerMessage);
    clearMessage(forgotMessage);
    clearMessage(resetMessage);
}

function hideAllAuthForms() {
    loginForm?.classList.add("hidden");
    registerForm?.classList.add("hidden");
    forgotPasswordForm?.classList.add("hidden");
    resetPasswordForm?.classList.add("hidden");
}

function showWelcome() {
    authScreen?.classList.add("hidden");
    welcomeScreen?.classList.remove("hidden");
    clearAllAuthMessages();
}

function showLogin(preserveLoginMessage = false) {
    welcomeScreen?.classList.add("hidden");
    authScreen?.classList.remove("hidden");

    hideAllAuthForms();
    loginForm?.classList.remove("hidden");

    if (authTitle) authTitle.textContent = "Welcome back";
    if (authDescription) authDescription.textContent = "Sign in to access your workspace.";

    if (!preserveLoginMessage) {
        clearMessage(loginMessage);
    }
    clearMessage(registerMessage);
    clearMessage(forgotMessage);
    clearMessage(resetMessage);
}

function showRegister() {
    welcomeScreen?.classList.add("hidden");
    authScreen?.classList.remove("hidden");

    hideAllAuthForms();
    registerForm?.classList.remove("hidden");

    if (authTitle) authTitle.textContent = "Create your account";
    if (authDescription) authDescription.textContent = "Register to get started.";

    clearAllAuthMessages();
}

function showForgotPassword() {
    welcomeScreen?.classList.add("hidden");
    authScreen?.classList.remove("hidden");

    hideAllAuthForms();
    forgotPasswordForm?.classList.remove("hidden");

    if (authTitle) authTitle.textContent = "Forgot Your Password?";
    if (authDescription) {
        authDescription.textContent =
            "Enter your verified email address and we will send you a password reset link.";
    }

    clearAllAuthMessages();
}

function showResetPassword() {
    welcomeScreen?.classList.add("hidden");
    authScreen?.classList.remove("hidden");

    hideAllAuthForms();
    resetPasswordForm?.classList.remove("hidden");
    resetFieldsWrap?.classList.add("hidden");
    resetRequestNewBtn?.classList.add("hidden");

    if (authTitle) authTitle.textContent = "Reset Your Password";
    if (authDescription) {
        authDescription.textContent =
            "Choose a new password for your CraftFlow account.";
    }

    clearAllAuthMessages();
}

function openAuthWithMotion(mode) {
    animateMaterials();
    setTimeout(() => {
        if (mode === "register") showRegister();
        else showLogin();
    }, 240);
}

getStartedBtn?.addEventListener("click", () => openAuthWithMotion("register"));
goLoginBtn?.addEventListener("click", () => openAuthWithMotion("login"));
backToWelcomeBtn?.addEventListener("click", showWelcome);
mobileBackToWelcomeBtn?.addEventListener("click", showWelcome);

showRegisterBtn?.addEventListener("click", showRegister);
showLoginBtn?.addEventListener("click", () => showLogin());
showForgotPasswordBtn?.addEventListener("click", showForgotPassword);
forgotBackToLoginBtn?.addEventListener("click", () => showLogin());
resetBackToLoginBtn?.addEventListener("click", () => {
    activeResetToken = null;
    showLogin();
});
resetRequestNewBtn?.addEventListener("click", () => {
    activeResetToken = null;
    showForgotPassword();
});

/* -----------------------------------------
   ROLE-BASED DASHBOARD REDIRECTION
----------------------------------------- */

function redirectToDashboard(user) {
    const dashboards = {
        CUSTOMER: "pages/customer/dashboard.html",
        MANAGER: "pages/manager/dashboard.html",
        WORKER: "pages/worker/dashboard.html",
        Administrator: "pages/manager/dashboard.html"
    };

    const destination = dashboards[user.role];

    if (!destination) {
        throw new Error("Your account has an unsupported role.");
    }

    window.location.replace(destination);
}

/* -----------------------------------------
   LOGIN
----------------------------------------- */

loginForm?.addEventListener("submit", async (event) => {
    event.preventDefault();

    const button = document.getElementById("login-btn");
    const username = document.getElementById("login-username")?.value.trim() || "";
    const password = document.getElementById("login-password")?.value || "";

    clearMessage(loginMessage);

    if (button) {
        button.disabled = true;
        button.textContent = "Signing in...";
    }

    try {
        const result = await apiRequest("/auth/login", {
            method: "POST",
            body: JSON.stringify({ username, password })
        });

        const user = result.data?.user ?? result.data;

        if (!user || !user.role) {
            throw new Error("Login succeeded but user information is missing.");
        }

        redirectToDashboard(user);
    } catch (error) {
        showMessage(loginMessage, error.message);
    } finally {
        if (button) {
            button.disabled = false;
            button.innerHTML = "Sign In <span>&rarr;</span>";
        }
    }
});

/* -----------------------------------------
   REGISTRATION
----------------------------------------- */

registerForm?.addEventListener("submit", async (event) => {
    event.preventDefault();

    const button = document.getElementById("register-btn");

    const payload = {
        full_name: document.getElementById("register-name")?.value.trim() || "",
        username: document.getElementById("register-username")?.value.trim() || "",
        email: document.getElementById("register-email")?.value.trim() || "",
        phone_number: document.getElementById("register-phone")?.value.trim() || "",
        password: document.getElementById("register-password")?.value || "",
        password: document.getElementById("register-password")?.value || "",
confirm_password: registerConfirmPassword?.value || ""
    };
    const confirmPassword = registerConfirmPassword?.value || "";

clearMessage(registerMessage);

if (payload.password !== confirmPassword) {
    showMessage(
        registerMessage,
        "Passwords do not match. Please try again."
    );
    return;
}

    clearMessage(registerMessage);

    if (button) {
        button.disabled = true;
        button.textContent = "Creating account...";
    }

    try {
        await apiRequest("/auth/register", {
            method: "POST",
            body: JSON.stringify(payload)
        });

        showMessage(
            registerMessage,
            "Account created successfully. You can now sign in.",
            "success"
        );

        registerForm.reset();

        setTimeout(showLogin, 1800);
    } catch (error) {
        showMessage(registerMessage, error.message);
    } finally {
        if (button) {
            button.disabled = false;
            button.innerHTML = "Create Account <span>&rarr;</span>";
        }
    }
});

/* -----------------------------------------
   FORGOT PASSWORD
----------------------------------------- */

forgotPasswordForm?.addEventListener("submit", async (event) => {
    event.preventDefault();

    const button = document.getElementById("forgot-btn");
    const emailInput = document.getElementById("forgot-email");
    const email = emailInput?.value.trim() || "";

    clearMessage(forgotMessage);

    if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        showMessage(forgotMessage, "Please enter a valid email address.");
        emailInput?.focus();
        return;
    }

    if (button) {
        button.disabled = true;
        button.textContent = "Sending...";
    }

    try {
        const result = await apiRequest("/auth/forgot-password", {
            method: "POST",
            body: JSON.stringify({ email })
        });

        showMessage(
            forgotMessage,
            result.message || "If an eligible account exists for this email address, a password reset link will be sent.",
            "success"
        );
        forgotPasswordForm.reset();
    } catch (error) {
        showMessage(forgotMessage, error.message || "Unable to process your request right now.");
    } finally {
        if (button) {
            button.disabled = false;
            button.textContent = "Send Reset Link";
        }
    }
});

/* -----------------------------------------
   RESET PASSWORD
----------------------------------------- */

async function initializeResetPasswordFlow(token) {
    activeResetToken = token;
    showResetPassword();
    showMessage(resetMessage, "Verifying your password reset link...", "success");

    try {
        await apiRequest("/auth/reset-password/validate", {
            method: "POST",
            body: JSON.stringify({ token })
        });

        clearMessage(resetMessage);
        resetFieldsWrap?.classList.remove("hidden");
        resetNewPassword?.focus();
    } catch (error) {
        activeResetToken = null;
        resetFieldsWrap?.classList.add("hidden");
        resetRequestNewBtn?.classList.remove("hidden");
        showMessage(
            resetMessage,
            error.message || "This password reset link is invalid or has expired. Please request a new one."
        );
    }
}

resetPasswordForm?.addEventListener("submit", async (event) => {
    event.preventDefault();

    const button = document.getElementById("reset-btn");
    const newPassword = resetNewPassword?.value || "";
    const confirmPassword = resetConfirmPassword?.value || "";

    clearMessage(resetMessage);

    if (!activeResetToken) {
        resetFieldsWrap?.classList.add("hidden");
        resetRequestNewBtn?.classList.remove("hidden");
        showMessage(
            resetMessage,
            "This password reset link is invalid or has expired. Please request a new one."
        );
        return;
    }

    if (!newPassword || !confirmPassword) {
        showMessage(resetMessage, "New password and confirmation are required.");
        return;
    }

    if (newPassword.trim() === "") {
        showMessage(resetMessage, "Password cannot contain only whitespace.");
        return;
    }

    if (newPassword.length < 6) {
        showMessage(resetMessage, "Password must be at least 6 characters.");
        return;
    }

    if (newPassword.length > 72) {
        showMessage(resetMessage, "Password must not exceed 72 characters.");
        return;
    }

    if (newPassword !== confirmPassword) {
        showMessage(resetMessage, "Passwords do not match.");
        return;
    }

    if (button) {
        button.disabled = true;
        button.textContent = "Resetting...";
    }

    try {
        const result = await apiRequest("/auth/reset-password", {
            method: "POST",
            body: JSON.stringify({
                token: activeResetToken,
                new_password: newPassword,
                confirm_password: confirmPassword
            })
        });

        activeResetToken = null;
        resetPasswordForm.reset();
        showLogin(true);
        showMessage(
            loginMessage,
            result.message || "Your password has been reset successfully. Please sign in with your new password.",
            "success"
        );
    } catch (error) {
        const message = error.message || "Unable to reset your password right now.";
        showMessage(resetMessage, message);

        if (/link|expired|used|invalid|eligible/i.test(message)) {
            activeResetToken = null;
            resetFieldsWrap?.classList.add("hidden");
            resetRequestNewBtn?.classList.remove("hidden");
        }
    } finally {
        if (button) {
            button.disabled = false;
            button.textContent = "Reset Password";
        }
    }
});

/* -----------------------------------------
   RESTORE EXISTING SESSION
----------------------------------------- */

async function checkExistingSession() {
    try {
        const result = await apiRequest("/auth/me");
        const user = result.data?.user ?? result.data;

        if (user && user.role) {
            redirectToDashboard(user);
        }
    } catch {
        // No active session: remain on the welcome screen.
    }
}

const urlParams = new URLSearchParams(window.location.search);
const resetTokenFromUrl = urlParams.get("reset_token");

if (resetTokenFromUrl !== null) {
    // Remove the raw token from the address bar immediately to limit exposure.
    if (window.history && typeof window.history.replaceState === "function") {
        window.history.replaceState({}, document.title, window.location.pathname);
    }
    initializeResetPasswordFlow(resetTokenFromUrl);
} else {
    checkExistingSession();
}