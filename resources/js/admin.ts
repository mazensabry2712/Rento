import '../css/app.css';
import '../css/admin.css';
import '../css/admin-responsive.css';

import { adminRoutePath, appPath, csrfToken, HttpError, requestJson, type ApiEnvelope } from './admin/utils';
import { renderDashboardPage } from './admin/pages/dashboard';
import { renderLoginPage } from './admin/pages/login';
import { renderSectionPage } from './admin/pages/sections';

const root = document.querySelector<HTMLElement>('#admin-app');

if (!root) {
    throw new Error('The admin application root element was not found.');
}

interface DashboardTokenPayload {
    token: string;
    token_type: string;
}

const currentPath = adminRoutePath();
const hasApiToken = Boolean(sessionStorage.getItem('rento_admin_token'));

if (currentPath === '/admin/login') {
    sessionStorage.removeItem('rento_admin_token');
    renderLoginPage(root);
} else if (!hasApiToken) {
    root.innerHTML = '<div class="admin-boot">جارٍ استعادة جلسة لوحة الإدارة...</div>';
    void requestJson<ApiEnvelope<DashboardTokenPayload>>('/admin/session/token', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrfToken() },
    }).then(response => {
        sessionStorage.setItem('rento_admin_token', response.data.token);
        window.location.reload();
    }).catch(error => {
        sessionStorage.removeItem('rento_admin_token');
        if (error instanceof HttpError && (error.status === 401 || error.status === 403)) {
            window.location.replace(appPath('/admin/login'));
            return;
        }

        renderLoginPage(root);
        const message = root.querySelector<HTMLElement>('#login-error');
        if (message) {
            message.textContent = error instanceof Error
                ? 'تعذر استعادة الجلسة تلقائيًا. ' + error.message
                : 'تعذر استعادة جلسة لوحة الإدارة. سجّل الدخول مرة أخرى.';
            message.hidden = false;
        }
    });
} else if (currentPath === '/admin') {
    renderDashboardPage(root);
} else if (currentPath.startsWith('/admin/')) {
    renderSectionPage(root, currentPath);
} else {
    window.location.replace(appPath('/admin'));
}
