import { csrfToken, requestJson, type ApiEnvelope } from '../utils';

const icons = {
    mail: '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="3" stroke="currentColor" stroke-width="1.6"/><path d="m4 7 8 6 8-6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    lock: '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2.5" stroke="currentColor" stroke-width="1.6"/><path d="M8 10V7a4 4 0 1 1 8 0v3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>',
    eye: '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><circle cx="12" cy="12" r="2.5" stroke="currentColor" stroke-width="1.6"/></svg>',
    eyeOff: '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m3 3 18 18M10.6 6.2A9.8 9.8 0 0 1 12 6c6.1 0 9.5 6 9.5 6a14 14 0 0 1-3 3.5M6.2 6.3C3.8 7.8 2.5 12 2.5 12s3.4 6 9.5 6c1 0 2-.2 2.9-.5M9.9 9.9a3 3 0 0 0 4.2 4.2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>',
};

export function renderLoginPage(root: HTMLElement): void {
    root.innerHTML = '<main class="login-page"><div class="login-shell">'
        + '<header class="login-brand-row">'
        + '<a class="login-brand" href="/admin/login" aria-label="SMS Ark">'
        + '<span class="login-brand-mark" aria-hidden="true">S</span>'
        + '<span class="login-brand-copy"><strong>SMS Ark</strong><small>إدارة المنصة</small></span></a>'
        + '</header>'
        + '<section class="login-card" aria-labelledby="login-title">'
        + '<div class="login-card-heading"><span class="login-overline">لوحة الإدارة</span>'
        + '<h1 id="login-title">تسجيل الدخول</h1>'
        + '<p>أدخل بيانات حساب المشرف للمتابعة.</p></div>'
        + '<form class="login-form" id="admin-login-form" novalidate>'
        + '<div class="login-field"><label for="email">البريد الإلكتروني</label>'
        + '<div class="login-input-wrap"><span class="login-input-icon">' + icons.mail + '</span>'
        + '<input id="email" name="email" type="email" inputmode="email" autocomplete="username"'
        + ' placeholder="name@example.com" required></div></div>'
        + '<div class="login-field"><label for="password">كلمة المرور</label>'
        + '<div class="login-input-wrap"><span class="login-input-icon">' + icons.lock + '</span>'
        + '<input id="password" name="password" type="password" autocomplete="current-password"'
        + ' placeholder="أدخل كلمة المرور" required>'
        + '<button class="password-toggle" type="button" data-action="toggle-password"'
        + ' aria-label="إظهار كلمة المرور" aria-pressed="false">' + icons.eye + '</button></div></div>'
        + '<div class="login-options"><label class="remember-row"><input name="remember" type="checkbox">'
        + '<span class="remember-check" aria-hidden="true"></span><span>تذكرني</span></label></div>'
        + '<p id="login-error" class="form-error" role="alert" aria-live="polite" hidden></p>'
        + '<button class="button button-primary login-submit" type="submit">'
        + '<span data-login-label>دخول</span><span class="login-submit-arrow" aria-hidden="true">←</span></button>'
        + '</form>'
        + '<div class="login-card-foot"><span>هذه الصفحة مخصصة لمشرفي SMS Ark المعتمدين.</span></div>'
        + '</section>'
        + '<footer class="login-footer"><span>© ' + String(new Date().getFullYear()) + ' SMS Ark</span>'
        + '<span>جميع الحقوق محفوظة</span></footer>'
        + '</div></main>';

    const form = root.querySelector<HTMLFormElement>('#admin-login-form');
    const errorElement = root.querySelector<HTMLElement>('#login-error');
    const submitButton = form?.querySelector<HTMLButtonElement>('button[type="submit"]');
    const submitLabel = form?.querySelector<HTMLElement>('[data-login-label]');
    const passwordInput = form?.querySelector<HTMLInputElement>('#password');
    const passwordToggle = form?.querySelector<HTMLButtonElement>('[data-action="toggle-password"]');

    passwordToggle?.addEventListener('click', () => {
        if (!passwordInput) return;

        const visible = passwordInput.type === 'password';
        passwordInput.type = visible ? 'text' : 'password';
        passwordToggle.innerHTML = visible ? icons.eyeOff : icons.eye;
        passwordToggle.setAttribute('aria-label', visible ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');
        passwordToggle.setAttribute('aria-pressed', String(visible));
        passwordInput.focus();
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (!form || !submitButton || !errorElement || submitButton.disabled) return;

        errorElement.hidden = true;
        errorElement.textContent = '';

        const formData = new FormData(form);
        const email = String(formData.get('email') ?? '').trim();
        const password = String(formData.get('password') ?? '');

        if (!email || !password) {
            errorElement.textContent = 'أدخل البريد الإلكتروني وكلمة المرور للمتابعة.';
            errorElement.hidden = false;
            (!email ? form.querySelector<HTMLInputElement>('#email') : passwordInput)?.focus();
            return;
        }

        submitButton.disabled = true;
        submitButton.classList.add('is-loading');
        if (submitLabel) submitLabel.textContent = 'جارٍ تسجيل الدخول...';

        try {
            await requestJson<ApiEnvelope<null>>('/admin/session', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({
                    email,
                    password,
                    remember: formData.get('remember') === 'on',
                }),
            });

            window.location.assign('/admin');
        } catch (error) {
            errorElement.textContent = error instanceof Error
                ? error.message
                : 'تعذر تسجيل الدخول. راجع البيانات وحاول مرة أخرى.';
            errorElement.hidden = false;
            submitButton.disabled = false;
            submitButton.classList.remove('is-loading');
            if (submitLabel) submitLabel.textContent = 'دخول';
        }
    });
}
