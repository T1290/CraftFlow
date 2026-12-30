import { VERIFIED_ENDPOINTS } from './core/endpoints.js';
import { apiRequest } from './core/api-client.js';
import { getCurrentUser, dashboardPathForRole } from './core/auth.js';

const els = {
  welcomeScreen: document.getElementById('welcome-screen'),
  authScreen: document.getElementById('auth-screen'),
  authTitle: document.getElementById('auth-title'),
  authDescription: document.getElementById('auth-description'),

  loginForm: document.getElementById('login-form'),
  loginUsername: document.getElementById('login-username'),
  loginPassword: document.getElementById('login-password'),
  loginMessage: document.getElementById('login-message'),
  loginBtn: document.getElementById('login-btn'),

  registerForm: document.getElementById('register-form'),
  registerName: document.getElementById('register-name'),
  registerUsername: document.getElementById('register-username'),
  registerEmail: document.getElementById('register-email'),
  registerPhone: document.getElementById('register-phone'),
  registerPassword: document.getElementById('register-password'),
  registerConfirm: document.getElementById('register-confirm-password'),
  registerMessage: document.getElementById('register-message'),
  registerBtn: document.getElementById('register-btn'),

  forgotForm: document.getElementById('forgot-password-form'),
  forgotEmail: document.getElementById('forgot-email'),
  forgotMessage: document.getElementById('forgot-message'),
  forgotBtn: document.getElementById('forgot-btn'),

  resetForm: document.getElementById('reset-password-form'),
  resetFieldsWrap: document.getElementById('reset-fields-wrap'),
  resetNewPassword: document.getElementById('reset-new-password'),
  resetConfirmPassword: document.getElementById('reset-confirm-password'),
  resetMessage: document.getElementById('reset-message'),
  resetBtn: document.getElementById('reset-btn'),
  resetRequestNewBtn: document.getElementById('reset-request-new-btn'),

  verifyPanel: document.getElementById('verify-email-panel'),
  verifyMessage: document.getElementById('verify-message'),
  verifyResendWrap: document.getElementById('verify-resend-wrap'),
  verifyResendEmail: document.getElementById('verify-resend-email'),
  verifyResendBtn: document.getElementById('verify-resend-btn'),
  verifyResendMessage: document.getElementById('verify-resend-message')
};

function setMessage(el, text = '', type = '') {
  if (!el) return;
  el.textContent = text;
  el.className = 'form-message' + (type ? ` ${type}` : '');
}

function showWelcome() {
  els.authScreen?.classList.add('hidden');
  els.welcomeScreen?.classList.remove('hidden');
}

function showAuthMode(mode = 'login') {
  els.welcomeScreen?.classList.add('hidden');
  els.authScreen?.classList.remove('hidden');

  const forms = {
    login: els.loginForm,
    register: els.registerForm,
    forgot: els.forgotForm,
    reset: els.resetForm,
    verify: els.verifyPanel
  };

  Object.entries(forms).forEach(([key, form]) => {
    form?.classList.toggle('hidden', key !== mode);
  });

  const meta = {
    login: ['Sign In', 'Sign in to access your workspace.'],
    register: ['Create Account', 'Register a customer account to track orders and appointments.'],
    forgot: ['Forgot Password', 'Enter your registered email to request a reset link.'],
    reset: ['Reset Password', 'Set a new password for your account.'],
    verify: ['Verify Email', 'Confirm your email address to secure your account.']
  };
  const [title, desc] = meta[mode] || meta.login;
  if (els.authTitle) els.authTitle.textContent = title;
  if (els.authDescription) els.authDescription.textContent = desc;
}

function redirectToRole(user) {
  const role = user?.role ?? user?.role_name ?? user?.type;
  const target = dashboardPathForRole(role);
  if (target) {
    window.location.replace(target);
    return true;
  }
  return false;
}

function wirePasswordToggles() {
  document.querySelectorAll('.password-toggle').forEach((btn) => {
    btn.addEventListener('click', () => {
      const input = btn.parentElement?.querySelector('input');
      if (!input) return;
      const nextVisible = input.type === 'password';
      input.type = nextVisible ? 'text' : 'password';
      btn.setAttribute('aria-pressed', String(nextVisible));
      btn.setAttribute('aria-label', nextVisible ? 'Hide password' : 'Show password');
    });
  });
}

function getResetTokenFromUrl() {
  const params = new URLSearchParams(window.location.search);
  return (params.get('token') || '').trim();
}

function getVerifyTokenFromUrl() {
  const params = new URLSearchParams(window.location.search);
  return (params.get('verify_token') || '').trim();
}

async function initResetFlowIfTokenPresent() {
  const token = getResetTokenFromUrl();
  if (!token) return false;

  showAuthMode('reset');
  setMessage(els.resetMessage, 'Validating reset token…');

  try {
    await apiRequest(VERIFIED_ENDPOINTS.auth.validateResetToken, { body: { token } });
    setMessage(els.resetMessage, '');
    els.resetFieldsWrap?.classList.remove('hidden');
    els.resetRequestNewBtn?.classList.add('hidden');
  } catch (err) {
    els.resetFieldsWrap?.classList.add('hidden');
    els.resetRequestNewBtn?.classList.remove('hidden');
    setMessage(els.resetMessage, err?.message || 'Reset link is invalid or expired.', 'error');
  }
  return true;
}

async function initVerifyFlowIfTokenPresent() {
  const token = getVerifyTokenFromUrl();
  if (!token) return false;

  showAuthMode('verify');
  setMessage(els.verifyMessage, 'Verifying your email…');

  try {
    const res = await apiRequest(VERIFIED_ENDPOINTS.auth.verifyEmail, { body: { token } });
    setMessage(els.verifyMessage, res?.message || 'Your email address has been verified.', 'success');
    els.verifyResendWrap?.classList.add('hidden');
  } catch (err) {
    setMessage(els.verifyMessage, err?.message || 'Verification link is invalid or expired.', 'error');
    els.verifyResendWrap?.classList.remove('hidden');
  }
  return true;
}

function wireNavigation() {
  document.getElementById('get-started-btn')?.addEventListener('click', () => showAuthMode('register'));
  document.getElementById('go-login-btn')?.addEventListener('click', () => showAuthMode('login'));
  document.getElementById('nav-login-btn')?.addEventListener('click', () => showAuthMode('login'));
  document.getElementById('nav-register-btn')?.addEventListener('click', () => showAuthMode('register'));
  document.getElementById('footer-login-btn')?.addEventListener('click', () => showAuthMode('login'));
  document.getElementById('footer-register-btn')?.addEventListener('click', () => showAuthMode('register'));
  document.getElementById('back-to-welcome')?.addEventListener('click', showWelcome);
  document.getElementById('mobile-back-to-welcome')?.addEventListener('click', showWelcome);

  document.getElementById('show-register')?.addEventListener('click', () => showAuthMode('register'));
  document.getElementById('show-login')?.addEventListener('click', () => showAuthMode('login'));
  document.getElementById('show-forgot-password')?.addEventListener('click', () => showAuthMode('forgot'));
  document.getElementById('forgot-back-to-login')?.addEventListener('click', () => showAuthMode('login'));
  document.getElementById('reset-back-to-login')?.addEventListener('click', () => showAuthMode('login'));
  document.getElementById('reset-request-new-btn')?.addEventListener('click', () => showAuthMode('forgot'));
  document.getElementById('show-verify')?.addEventListener('click', () => {
    setMessage(els.verifyMessage);
    setMessage(els.verifyResendMessage);
    els.verifyResendWrap?.classList.remove('hidden');
    showAuthMode('verify');
  });
  document.getElementById('verify-back-to-login')?.addEventListener('click', () => showAuthMode('login'));
}

function wireForms() {
  els.loginForm?.addEventListener('submit', async (e) => {
    e.preventDefault();
    setMessage(els.loginMessage);

    const identifier = els.loginUsername.value.trim();
    const password = els.loginPassword.value;
    if (!identifier || !password) {
      return setMessage(els.loginMessage, 'Please enter your username and password.', 'error');
    }

    els.loginBtn.disabled = true;
    try {
      // Backend login payloads can expect either `username` or `email`; adjust if AuthController@login is strict.
      const payload = await apiRequest(VERIFIED_ENDPOINTS.auth.login, {
        body: { username: identifier, email: identifier, password }
      });
      const user = payload?.user ?? payload?.data?.user ?? payload;
      if (!redirectToRole(user)) {
        const me = await getCurrentUser().catch(() => null);
        if (!redirectToRole(me)) {
          setMessage(els.loginMessage, 'Signed in, but role redirect could not be determined.', 'error');
        }
      }
    } catch (err) {
      setMessage(els.loginMessage, err?.message || 'Sign in failed.', 'error');
    } finally {
      els.loginBtn.disabled = false;
    }
  });

  els.registerForm?.addEventListener('submit', async (e) => {
    e.preventDefault();
    setMessage(els.registerMessage);

    const full_name = els.registerName.value.trim();
    const username = els.registerUsername.value.trim();
    const email = els.registerEmail.value.trim();
    const phone_number = els.registerPhone.value.trim();
    const password = els.registerPassword.value;
    const confirmPassword = els.registerConfirm.value;

    if (password.length < 6) {
      return setMessage(els.registerMessage, 'Password must be at least 6 characters.', 'error');
    }
    if (password !== confirmPassword) {
      return setMessage(els.registerMessage, 'Passwords do not match.', 'error');
    }

    els.registerBtn.disabled = true;
    try {
      const payload = await apiRequest(VERIFIED_ENDPOINTS.auth.register, {
        body: {
          name: full_name,
          full_name,
          username,
          email,
          phone: phone_number,
          phone_number,
          password,
          confirm_password: confirmPassword
        }
      });
      const user = payload?.user ?? payload?.data?.user ?? null;
      if (redirectToRole(user)) return;

      els.registerForm.reset();
      const verificationSent = payload?.data?.verification_email_sent === true;
      const successMsg = verificationSent
        ? 'Account created. A verification link has been sent to your email address.'
        : (email
            ? 'Account created. You can sign in now; email verification is currently unavailable.'
            : 'Account created. You can now sign in.');
      setMessage(els.registerMessage, successMsg, 'success');
    } catch (err) {
      setMessage(els.registerMessage, err?.message || 'Registration failed.', 'error');
    } finally {
      els.registerBtn.disabled = false;
    }
  });

  els.forgotForm?.addEventListener('submit', async (e) => {
    e.preventDefault();
    setMessage(els.forgotMessage);

    const email = els.forgotEmail.value.trim();
    if (!email) {
      return setMessage(els.forgotMessage, 'Please enter your registered email.', 'error');
    }

    els.forgotBtn.disabled = true;
    try {
      const res = await apiRequest(VERIFIED_ENDPOINTS.auth.forgotPassword, { body: { email } });
      setMessage(els.forgotMessage, res?.message || 'If that email is registered, a reset link has been sent.', 'success');
    } catch (err) {
      setMessage(els.forgotMessage, err?.message || 'Could not send reset link.', 'error');
    } finally {
      els.forgotBtn.disabled = false;
    }
  });

  els.resetForm?.addEventListener('submit', async (e) => {
    e.preventDefault();
    setMessage(els.resetMessage);

    const token = getResetTokenFromUrl();
    const password = els.resetNewPassword.value;
    const confirmPassword = els.resetConfirmPassword.value;

    if (!token) {
      return setMessage(els.resetMessage, 'Missing reset token in URL.', 'error');
    }
    if (password.length < 6) {
      return setMessage(els.resetMessage, 'Password must be at least 6 characters.', 'error');
    }
    if (password !== confirmPassword) {
      return setMessage(els.resetMessage, 'Passwords do not match.', 'error');
    }

    els.resetBtn.disabled = true;
    try {
      const res = await apiRequest(VERIFIED_ENDPOINTS.auth.resetPassword, {
        body: { token, new_password: password, confirm_password: confirmPassword }
      });
      els.resetForm.reset();
      els.resetFieldsWrap?.classList.add('hidden');
      setMessage(els.resetMessage, res?.message || 'Password reset complete. You can now sign in.', 'success');
    } catch (err) {
      setMessage(els.resetMessage, err?.message || 'Password reset failed.', 'error');
    } finally {
      els.resetBtn.disabled = false;
    }
  });

  els.verifyResendBtn?.addEventListener('click', async () => {
    setMessage(els.verifyResendMessage);

    const email = els.verifyResendEmail.value.trim();
    if (!email) {
      return setMessage(els.verifyResendMessage, 'Please enter your registered email.', 'error');
    }

    els.verifyResendBtn.disabled = true;
    try {
      const res = await apiRequest(VERIFIED_ENDPOINTS.auth.resendVerification, { body: { email } });
      setMessage(els.verifyResendMessage, res?.message || 'If that email is registered, a verification link has been sent.', 'success');
    } catch (err) {
      setMessage(els.verifyResendMessage, err?.message || 'Could not send verification email.', 'error');
    } finally {
      els.verifyResendBtn.disabled = false;
    }
  });
}

wireNavigation();
wirePasswordToggles();
wireForms();

const handledToken = (await initVerifyFlowIfTokenPresent()) || (await initResetFlowIfTokenPresent());
if (!handledToken) {
  const existingUser = await getCurrentUser().catch(() => null);
  if (existingUser) {
    redirectToRole(existingUser);
  }
}