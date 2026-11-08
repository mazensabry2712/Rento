import '../css/app.css';
import '../css/admin.css';
import '../css/admin-theme.css';

import { renderDashboardPage } from './admin/pages/dashboard';
import { renderLoginPage } from './admin/pages/login';
import { renderSectionPage } from './admin/pages/sections';

const root = document.querySelector<HTMLElement>('#admin-app');

if (!root) {
    throw new Error('The admin application root element was not found.');
}

const currentPath = window.location.pathname.replace(/\/+$/, '') || '/admin';
const hasApiToken = Boolean(sessionStorage.getItem('rento_admin_token'));

if (currentPath === '/admin/login' || !hasApiToken) {
    renderLoginPage(root);
} else if (currentPath === '/admin') {
    renderDashboardPage(root);
} else if (currentPath.startsWith('/admin/')) {
    renderSectionPage(root, currentPath);
} else {
    window.location.replace('/admin');
}
