import '../css/app.css';
import '../css/admin.css';

import { renderDashboardPage } from './admin/pages/dashboard';
import { renderLoginPage } from './admin/pages/login';
import { renderModulePage } from './admin/pages/module';

const root = document.querySelector<HTMLElement>('#admin-app');

if (!root) {
    throw new Error('The admin application root element was not found.');
}

const currentPath = window.location.pathname.replace(/\/+$/, '') || '/admin';

if (currentPath === '/admin/login') {
    renderLoginPage(root);
} else if (currentPath === '/admin' || currentPath === '/admin/') {
    renderDashboardPage(root);
} else if (currentPath.startsWith('/admin/')) {
    renderModulePage(root, currentPath);
} else {
    window.location.replace('/admin');
}
