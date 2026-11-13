import { appPath, csrfToken, requestJson, type ApiEnvelope } from '../utils';

interface LoginPayload {
    token: string;
    token_type: string;
}

export function renderLoginPage(root: HTMLElement): void {
    root.innerHTML = '<main class="login-page"><section class="login-card">'
        + '<div class="login-brand"><span class="brand-mark">R</span><div><strong>RENTO</strong><small>إدارة المنصة</small></div></div>'
        + '<p class="eyebrow">RENTO / ADMIN</p><h1>تسجيل الدخول</h1>'
        + '<p class="section-description">أدخل بيانات حساب المشرف المعتمد للمتابعة.</p>'
        + '<form id="admin-login-form" class="admin-form">'
        + '<label>البريد الإلكتروني<input class="admin-input" name="email" type="email" autocomplete="username" required></label>'
        + '<label>كلمة المرور<input class="admin-input" name="password" type="password" autocomplete="current-password" required></label>'
        + '<label class="admin-check"><input name="remember" type="checkbox"> تذكرني</label>'
        + '<p id="login-error" class="admin-error" role="alert" hidden></p>'
        + '<button class="admin-button admin-button-primary" type="submit">دخول</button></form>'
        + '<p class="admin-muted">هذه الصفحة مخصصة لمشرفي RENTO المعتمدين.</p></section></main>';

    const form = root.querySelector<HTMLFormElement>('#admin-login-form');
    const errorElement = root.querySelector<HTMLElement>('#login-error');
    const button = form?.querySelector<HTMLButtonElement>('button[type="submit"]');

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!form || !errorElement || !button || button.disabled) return;

        const values = new FormData(form);
        const email = String(values.get('email') ?? '').trim();
        const password = String(values.get('password') ?? '');
        const remember = values.get('remember') === 'on';

        errorElement.hidden = true;
        errorElement.textContent = '';
        button.disabled = true;
        button.textContent = 'جارٍ تسجيل الدخول...';

        try {
            await requestJson<ApiEnvelope<null>>('/admin/session', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                body: JSON.stringify({ email, password, remember }),
            });

            try {
                const apiResponse = await requestJson<ApiEnvelope<LoginPayload>>('/api/v1/auth/login', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        email,
                        password,
                        device_name: 'rento-admin-dashboard',
                        remember_me: remember,
                    }),
                });
                sessionStorage.setItem('rento_admin_token', apiResponse.data.token);
            } catch (error) {
                await requestJson('/admin/session/logout', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken() },
                }).catch(() => undefined);
                throw error;
            }

            window.location.assign(appPath('/admin'));
        } catch (error) {
            errorElement.textContent = error instanceof Error ? error.message : 'تعذر تسجيل الدخول.';
            errorElement.hidden = false;
            button.disabled = false;
            button.textContent = 'دخول';
        }
    });
}
