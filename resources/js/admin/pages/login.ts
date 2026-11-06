import { csrfToken, requestJson, type ApiEnvelope } from '../utils';

export function renderLoginPage(root: HTMLElement): void {
    root.innerHTML = '<main class="login-page"><section class="login-card">'
        + '<div class="login-brand"><div class="brand-mark">S</div><div>'
        + '<p class="brand-name">SMS Ark</p><p class="brand-caption">إدارة المنصة</p></div></div>'
        + '<div class="login-heading"><p class="eyebrow">ADMINISTRATOR ACCESS</p>'
        + '<h1>مرحبًا بعودتك</h1><p>سجّل الدخول لإدارة المنصة ومتابعة عملياتها.</p></div>'
        + '<form class="login-form" id="admin-login-form">'
        + '<label for="email">البريد الإلكتروني</label>'
        + '<input id="email" name="email" type="email" autocomplete="username"'
        + ' placeholder="admin@example.com" required>'
        + '<label for="password">كلمة المرور</label>'
        + '<input id="password" name="password" type="password" autocomplete="current-password"'
        + ' placeholder="أدخل كلمة المرور" required>'
        + '<label class="remember-row"><input name="remember" type="checkbox" checked>'
        + '<span>تذكرني على هذا الجهاز</span></label>'
        + '<p id="login-error" class="form-error" role="alert" hidden></p>'
        + '<button class="button button-primary login-submit" type="submit">'
        + '<span data-login-label>تسجيل الدخول</span><span aria-hidden="true">←</span></button></form>'
        + '<p class="login-footnote">هذه المساحة مخصصة لمشرفي SMS Ark المعتمدين فقط.</p>'
        + '</section><aside class="login-aside"><div class="aside-content">'
        + '<span class="aside-kicker">SMS ARK CONTROL CENTER</span>'
        + '<h2>إدارة أوضح.<br>قرارات أسرع.</h2>'
        + '<p>تابع المستخدمين والعقارات والحجوزات وطلبات المراجعة من مساحة عمل واحدة.</p>'
        + '<div class="aside-footer"><span class="aside-line"></span><span>إدارة منصة SMS Ark</span></div>'
        + '</div></aside></main>';

    const form = root.querySelector<HTMLFormElement>('#admin-login-form');
    const errorElement = root.querySelector<HTMLElement>('#login-error');
    const submitButton = form?.querySelector<HTMLButtonElement>('button[type="submit"]');
    const submitLabel = form?.querySelector<HTMLElement>('[data-login-label]');

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (!form || !submitButton || !errorElement || submitButton.disabled) {
            return;
        }

        errorElement.hidden = true;
        errorElement.textContent = '';
        submitButton.disabled = true;
        if (submitLabel) submitLabel.textContent = 'جارٍ تسجيل الدخول...';

        const formData = new FormData(form);
        const email = String(formData.get('email') ?? '').trim();
        const password = String(formData.get('password') ?? '');
        const remember = formData.get('remember') === 'on';

        try {
            await requestJson<ApiEnvelope<null>>('/admin/session', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({ email, password, remember }),
            });

            window.location.assign('/admin');
        } catch (error) {
            errorElement.textContent = error instanceof Error
                ? error.message
                : 'تعذر تسجيل الدخول. راجع البيانات وحاول مرة أخرى.';
            errorElement.hidden = false;
            submitButton.disabled = false;
            if (submitLabel) submitLabel.textContent = 'تسجيل الدخول';
        }
    });
}
