import { csrfToken, escapeHtml, getInitials, requestJson, type ApiEnvelope } from './utils';

interface AdminUser {
    id: number;
    full_name: string;
    email: string;
    role: string;
}

const navigation = [
    { label: 'الرئيسية', path: '/admin', icon: 'dashboard' },
    { label: 'المستخدمون', path: '/admin/users', icon: 'users' },
    { label: 'العقارات', path: '/admin/properties', icon: 'home' },
    { label: 'الحجوزات', path: '/admin/bookings', icon: 'calendar' },
    { label: 'مراجعة الطلاب', path: '/admin/student-documents', icon: 'file' },
    { label: 'البلاغات', path: '/admin/reports', icon: 'flag' },
    { label: 'المرافق', path: '/admin/amenities', icon: 'list' },
];

const iconPaths: Record<string, string> = {
    dashboard: 'M3 3h7v7H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 14h7v7H3z',
    users: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM20 8v6m3-3h-6',
    home: 'm3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z',
    calendar: 'M7 2v4m10-4v4M3 9h18M5 4h14a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z',
    file: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8',
    flag: 'M5 21V5m0 0c5-4 9 4 14 0v11c-5 4-9-4-14 0',
    list: 'M4 7h16M4 12h16M4 17h16M2 7h.01M2 12h.01M2 17h.01',
};

function renderIcon(name: string): string {
    const path = iconPaths[name] ?? iconPaths.list;

    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"'
        + ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'
        + path + '"></path></svg>';
}

function currentDateLabel(): string {
    return new Intl.DateTimeFormat('ar-EG', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        timeZone: 'Africa/Cairo',
    }).format(new Date());
}

export function renderAdminLayout(root: HTMLElement, title: string, content: string): void {
    const currentPath = window.location.pathname.replace(/\/+$/, '') || '/admin';
    const links = navigation.map((item) => {
        const active = item.path === '/admin'
            ? currentPath === '/admin'
            : currentPath.startsWith(item.path);

        return '<a href="' + item.path + '" class="nav-link' + (active ? ' nav-link-active' : '') + '"'
            + (active ? ' aria-current="page"' : '') + '>'
            + '<span class="nav-icon">' + renderIcon(item.icon) + '</span>'
            + '<span>' + escapeHtml(item.label) + '</span>'
            + (active ? '<span class="nav-active-mark" aria-hidden="true"></span>' : '') + '</a>';
    }).join('');

    root.innerHTML = '<div class="admin-shell">'
        + '<aside class="sidebar" id="admin-sidebar" aria-label="القائمة الجانبية">'
        + '<div class="sidebar-brand"><div class="brand-mark brand-mark-light" aria-hidden="true">S</div>'
        + '<div class="sidebar-brand-copy"><strong>SMS Ark</strong><span>لوحة الإدارة</span></div>'
        + '<button class="mobile-close" type="button" data-action="close-menu" aria-label="إغلاق القائمة">×</button></div>'
        + '<div class="sidebar-section-label">القائمة الرئيسية</div>'
        + '<nav class="sidebar-nav" aria-label="التنقل الرئيسي">' + links + '</nav>'
        + '<div class="sidebar-bottom"><div class="sidebar-user">'
        + '<div class="user-avatar" data-admin-avatar>م</div>'
        + '<div class="sidebar-user-copy"><strong data-admin-name>مشرف SMS Ark</strong><span>مدير النظام</span></div></div>'
        + '<button class="logout-button" type="button" data-action="logout"><span aria-hidden="true">↪</span>'
        + '<span data-logout-label>تسجيل الخروج</span></button></div></aside>'
        + '<button class="sidebar-scrim" type="button" data-action="close-menu" aria-label="إغلاق القائمة" hidden></button>'
        + '<main class="main-panel"><header class="topbar"><div class="topbar-leading">'
        + '<button class="mobile-menu-button" type="button" data-action="open-menu" aria-label="فتح القائمة" aria-controls="admin-sidebar" aria-expanded="false">☰</button>'
        + '<div><p class="topbar-overline">SMS ARK / ADMIN</p><h1>' + escapeHtml(title) + '</h1></div></div>'
        + '<div class="topbar-actions"><span class="topbar-date"><span class="topbar-date-label">اليوم</span>'
        + '<strong>' + escapeHtml(currentDateLabel()) + '</strong></span>'
        + '<div class="topbar-avatar" data-admin-top-avatar aria-label="حساب المشرف">م</div></div></header>'
        + '<section class="page-content">' + content + '</section>'
        + '<footer class="admin-footer"><span>SMS Ark</span><span>لوحة إدارة المنصة</span></footer></main></div>';

    root.addEventListener('click', (event) => {
        const target = event.target;

        if (!(target instanceof HTMLElement)) {
            return;
        }

        const actionElement = target.closest<HTMLElement>('[data-action]');
        const action = actionElement?.dataset.action;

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

        if (action === 'logout') {
            void logout(actionElement as HTMLButtonElement);
        }
    });

    void loadAdminUser(root);
}

async function loadAdminUser(root: HTMLElement): Promise<void> {
    try {
        const response = await requestJson<ApiEnvelope<{ user: AdminUser }>>('/admin/session/me');
        const user = response.data.user;
        const name = root.querySelector<HTMLElement>('[data-admin-name]');
        const initials = getInitials(user.full_name);

        if (name) name.textContent = user.full_name;
        root.querySelectorAll<HTMLElement>('[data-admin-avatar], [data-admin-top-avatar]')
            .forEach((element) => {
                element.textContent = initials;
            });
    } catch {
        // The Laravel web middleware is the source of truth for administrator access.
    }
}

async function logout(button: HTMLButtonElement): Promise<void> {
    if (button.disabled) return;

    button.disabled = true;
    const label = button.querySelector<HTMLElement>('[data-logout-label]');
    if (label) label.textContent = 'جارٍ تسجيل الخروج...';

    try {
        await requestJson<ApiEnvelope<null>>('/admin/session/logout', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken() },
        });
        window.location.assign('/admin/login');
    } catch (error) {
        button.disabled = false;
        if (label) label.textContent = 'تسجيل الخروج';
        window.alert(error instanceof Error ? error.message : 'تعذر تسجيل الخروج.');
    }
}
