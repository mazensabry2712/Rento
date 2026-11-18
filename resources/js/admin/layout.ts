import { adminRoutePath, appPath, csrfToken, escapeHtml, getInitials, requestJson, adminApiRequest, type ApiEnvelope } from './utils';

interface AdminUser {
    id: number;
    full_name: string;
    email: string;
    role: string;
    is_platform_super_admin: boolean;
    can_access_platform: boolean;
    can_manage_platform_staff: boolean;
    can_view_platform_audit: boolean;
}

interface NavigationItem {
    label: string;
    path: string;
    icon: string;
    platformOnly?: boolean;
    superAdminOnly?: boolean;
    platformAuditOnly?: boolean;
}

const navigation: NavigationItem[] = [
    { label: 'الرئيسية', path: '/admin', icon: 'dashboard' },
    { label: 'الشركات', path: '/admin/companies', icon: 'building', platformOnly: true },
    { label: 'موظفو المنصة', path: '/admin/platform-staff', icon: 'users', superAdminOnly: true },
    { label: 'سجل المنصة', path: '/admin/platform-audit', icon: 'activity', platformAuditOnly: true },
    { label: 'طلبات التسجيل', path: '/admin/users', icon: 'users' },
    { label: 'المحافظات والجامعات والكليات', path: '/admin/lookups', icon: 'list' },
    { label: 'العقارات', path: '/admin/properties', icon: 'home' },
    { label: 'الحجوزات', path: '/admin/bookings', icon: 'calendar' },
    { label: 'دورة الإيجار', path: '/admin/rentals', icon: 'calendar' },
    { label: 'مواعيد المعاينة', path: '/admin/viewing-appointments', icon: 'calendar' },
    { label: 'مراجعة الطلاب', path: '/admin/student-documents', icon: 'file' },
    { label: 'مراجعة الهوية', path: '/admin/identity-documents', icon: 'file' },
    { label: 'البلاغات', path: '/admin/reports', icon: 'flag' },
    { label: 'تذاكر الدعم', path: '/admin/support-tickets', icon: 'message' },
    { label: 'المرافق', path: '/admin/amenities', icon: 'list' },
    { label: 'العمولات والعروض', path: '/admin/commissions', icon: 'wallet' },
    { label: 'مدفوعات Kashier', path: '/admin/payments', icon: 'wallet' },
    { label: 'عروض السماسرة', path: '/admin/broker-offers', icon: 'file' },
    { label: 'الإعلانات والنصائح', path: '/admin/content', icon: 'megaphone' },
    { label: 'بيانات التواصل', path: '/admin/contact-settings', icon: 'phone' },
    { label: 'التكاملات', path: '/admin/integrations', icon: 'plug' },
    { label: 'سجل النشاط', path: '/admin/activity', icon: 'activity' },
    { label: 'التقييمات', path: '/admin/reviews', icon: 'star' },
];

const iconPaths: Record<string, string> = {
    dashboard: 'M3 3h7v7H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 14h7v7H3z',
    users: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM20 8v6m3-3h-6',
    home: 'm3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z',
    calendar: 'M7 2v4m10-4v4M3 9h18M5 4h14a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z',
    file: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8',
    flag: 'M5 21V5m0 0c5-4 9 4 14 0v11c-5 4-9-4-14 0',
    message: 'M21 11.5a8.5 8.5 0 0 1-8.5 8.5 8.4 8.4 0 0 1-4-.99L3 21l1.99-5.5A8.4 8.4 0 0 1 4 11.5 8.5 8.5 0 0 1 12.5 3 8.5 8.5 0 0 1 21 11.5z',
    phone: 'M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.33 1.78.62 2.63a2 2 0 0 1-.45 2.11L8 9.73a16 16 0 0 0 6 6l1.27-1.28a2 2 0 0 1 2.11-.45c.85.29 1.73.5 2.63.62A2 2 0 0 1 22 16.92z',
    list: 'M4 7h16M4 12h16M4 17h16M2 7h.01M2 12h.01M2 17h.01',
    wallet: 'M3 6a2 2 0 0 1 2-2h14v16H5a2 2 0 0 1-2-2zM3 8h16M15 13h.01',
    megaphone: 'm3 11 18-5v12L3 13zM11 14l2 7M5 12v5a2 2 0 0 0 2 2h2',
    activity: 'M3 12h4l3-8 4 16 3-8h4',
    bell: 'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4',
    plug: 'M9 2v6m6-6v6M5 8h14v4a7 7 0 0 1-14 0V8zm7 11v3',
    star: 'm12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z',
    building: 'M3 21h18M5 21V5l7-2 7 2v16M9 9h2m2 0h2m-6 4h2m2 0h2m-6 4h2m2 0h2',
};

function renderIcon(name: string): string {
    const path = iconPaths[name] ?? iconPaths.list;
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"'
        + ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + path + '"></path></svg>';
}

function currentDateLabel(): string {
    return new Intl.DateTimeFormat('ar-EG', {
        weekday: 'long', day: 'numeric', month: 'long', timeZone: 'Africa/Cairo',
    }).format(new Date());
}

export function renderAdminLayout(root: HTMLElement, title: string, content: string): void {
    root.classList.remove('admin-boot');
    root.classList.add('admin-ready');

    const currentPath = adminRoutePath();
    const links = navigation.map((item) => {
        const active = item.path === '/admin' ? currentPath === '/admin' : currentPath.startsWith(item.path);
        const visibilityAttribute = item.superAdminOnly
            ? ' data-platform-super-only hidden'
            : item.platformAuditOnly
                ? ' data-platform-audit-only hidden'
                : item.platformOnly
                    ? ' data-platform-only hidden'
                    : ' data-admin-only hidden';
        return '<a href="' + appPath(item.path) + '" class="nav-link' + (active ? ' nav-link-active' : '') + '"'
            + (active ? ' aria-current="page"' : '') + visibilityAttribute + '>'
            + '<span class="nav-icon">' + renderIcon(item.icon) + '</span>'
            + '<span>' + escapeHtml(item.label) + '</span>'
            + (active ? '<span class="nav-active-mark" aria-hidden="true"></span>' : '') + '</a>';
    }).join('');

    root.innerHTML = '<div class="admin-shell">'
        + '<aside class="sidebar" id="admin-sidebar" aria-label="القائمة الجانبية">'
        + '<div class="sidebar-brand"><div class="brand-mark brand-mark-light" aria-hidden="true">R</div>'
        + '<div class="sidebar-brand-copy"><strong>RENTO</strong><span>لوحة الإدارة</span></div>'
        + '<button class="mobile-close" type="button" data-action="close-menu" aria-label="إغلاق القائمة">×</button></div>'
        + '<div class="sidebar-section-label">إدارة المنصة</div><nav class="sidebar-nav" aria-label="التنقل الرئيسي">' + links + '</nav>'
        + '<div class="sidebar-bottom"><div class="sidebar-user"><div class="user-avatar" data-admin-avatar>م</div>'
        + '<div class="sidebar-user-copy"><strong data-admin-name>مشرف RENTO</strong><span data-admin-role>مدير النظام</span></div></div>'
        + '<button class="logout-button" type="button" data-action="logout"><span aria-hidden="true">↪</span>'
        + '<span data-logout-label>تسجيل الخروج</span></button></div></aside>'
        + '<button class="sidebar-scrim" type="button" data-action="close-menu" aria-label="إغلاق القائمة" hidden></button>'
        + '<main class="main-panel"><header class="topbar"><div class="topbar-leading">'
        + '<button class="mobile-menu-button" type="button" data-action="open-menu" aria-label="فتح القائمة" aria-controls="admin-sidebar" aria-expanded="false">☰</button>'
        + '<div><p class="topbar-overline">RENTO / ADMIN</p><h1>' + escapeHtml(title) + '</h1></div></div>'
        + '<div class="topbar-actions"><span class="topbar-date"><span class="topbar-date-label">اليوم</span>'
        + '<strong>' + escapeHtml(currentDateLabel()) + '</strong></span>'
        + '<div class="topbar-avatar" data-admin-top-avatar aria-label="حساب المشرف">م</div></div></header>'
        + '<section class="page-content">' + content + '</section>'
        + '<footer class="admin-footer"><span>RENTO</span><span>لوحة إدارة المنصة</span></footer></main></div>';

    root.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;
        const action = target.closest<HTMLElement>('[data-action]')?.dataset.action;

        if (action === 'open-menu') {
            root.querySelector('.sidebar')?.classList.add('sidebar-open');
            const scrim = root.querySelector<HTMLButtonElement>('.sidebar-scrim');
            if (scrim) scrim.hidden = false;
            root.querySelector<HTMLButtonElement>('.mobile-menu-button')?.setAttribute('aria-expanded', 'true');
        }

        if (action === 'close-menu') {
            root.querySelector('.sidebar')?.classList.remove('sidebar-open');
            const scrim = root.querySelector<HTMLButtonElement>('.sidebar-scrim');
            if (scrim) scrim.hidden = true;
            root.querySelector<HTMLButtonElement>('.mobile-menu-button')?.setAttribute('aria-expanded', 'false');
        }

        if (action === 'logout') void logout(action === 'logout' ? target.closest<HTMLButtonElement>('[data-action="logout"]') ?? undefined : undefined);
    });

    void loadAdminUser(root);
}

async function loadAdminUser(root: HTMLElement): Promise<void> {
    try {
        const response = await requestJson<ApiEnvelope<{ user: AdminUser }>>('/admin/session/me');
        const user = response.data.user;
        const name = root.querySelector<HTMLElement>('[data-admin-name]');
        const role = root.querySelector<HTMLElement>('[data-admin-role]');
        if (name) name.textContent = user.full_name;
        if (role) role.textContent = user.role === 'business' ? 'موظف المنصة' : 'مدير النظام';
        root.querySelectorAll<HTMLElement>('[data-admin-only]').forEach(link => {
            link.hidden = user.role !== 'admin';
        });
        root.querySelectorAll<HTMLElement>('[data-platform-only]').forEach(link => {
            link.hidden = !user.can_access_platform;
        });
        root.querySelectorAll<HTMLElement>('[data-platform-super-only]').forEach(link => {
            link.hidden = !user.can_manage_platform_staff;
        });
        root.querySelectorAll<HTMLElement>('[data-platform-audit-only]').forEach(link => {
            link.hidden = !user.can_view_platform_audit;
        });
        const initials = getInitials(user.full_name);
        root.querySelectorAll<HTMLElement>('[data-admin-avatar], [data-admin-top-avatar]').forEach((element) => {
            element.textContent = initials;
        });
    } catch {
        // The protected Laravel web route remains the source of truth for page access.
    }
}

async function logout(button?: HTMLButtonElement): Promise<void> {
    if (button?.disabled) return;
    if (button) {
        button.disabled = true;
        const label = button.querySelector<HTMLElement>('[data-logout-label]');
        if (label) label.textContent = 'جارٍ تسجيل الخروج...';
    }

    try {
        const token = sessionStorage.getItem('rento_admin_token');
        if (token) await adminApiRequest('/api/v1/auth/logout', { method: 'POST', body: '{}' }).catch(() => undefined);
        sessionStorage.removeItem('rento_admin_token');
        await requestJson<ApiEnvelope<null>>('/admin/session/logout', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken() },
        });
        window.location.assign(appPath('/admin/login'));
    } catch (error) {
        window.alert(error instanceof Error ? error.message : 'تعذر تسجيل الخروج.');
        if (button) button.disabled = false;
    }
}
