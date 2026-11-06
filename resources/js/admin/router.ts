import { createRouter, createWebHistory } from 'vue-router';
import LoginPage from './pages/LoginPage.vue';
import DashboardPage from './pages/DashboardPage.vue';
import ModulePage from './pages/ModulePage.vue';

async function hasAdminSession(): Promise<boolean> {
    try {
        const response = await fetch('/admin/session/me', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        return response.ok;
    } catch {
        return false;
    }
}

const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/admin/login', name: 'admin.login', component: LoginPage },
        { path: '/admin', name: 'admin.dashboard', component: DashboardPage, meta: { requiresAuth: true } },
        { path: '/admin/:section', name: 'admin.module', component: ModulePage, meta: { requiresAuth: true } },
        { path: '/:pathMatch(.*)*', redirect: '/admin' },
    ],
});

router.beforeEach(async (to) => {
    const authenticated = await hasAdminSession();

    if (to.meta.requiresAuth && !authenticated) return { name: 'admin.login' };
    if (to.name === 'admin.login' && authenticated) return { name: 'admin.dashboard' };

    return true;
});

export default router;
