import '../css/app.css';
import '../css/company.css';

interface Workspace {
    id: number;
    name: string;
    slug: string;
    membership_id: number;
}

interface StaffUser {
    id: number;
    full_name: string;
    email: string;
    phone: string | null;
    status: string;
}

interface StaffMember {
    membership_id: number;
    user: StaffUser;
    job_title: string | null;
    status: 'active' | 'suspended';
    joined_at: string | null;
    permissions: string[];
    roles: string[];
}

interface Capabilities {
    staff_view: boolean;
    staff_create: boolean;
    permissions_delegate: boolean;
    staff_suspend: boolean;
    is_platform_super_admin: boolean;
}

interface StaffPayload {
    staff: StaffMember[];
    permissions_catalog: string[];
    capabilities: Capabilities;
    meta: { current_page: number; last_page: number; per_page: number; total: number };
}

interface Envelope<T> {
    success: boolean;
    message?: string;
    data: T;
    errors?: Record<string, string[]>;
}

const tokenKey = 'rento_company_token';
const permissionLabels: Record<string, string> = {
    'company.workspace.view': 'عرض مساحة العمل',
    'company.staff.view': 'عرض الموظفين',
    'company.staff.create': 'إضافة موظفين',
    'company.staff.permissions.delegate': 'تفويض صلاحيات الموظفين',
    'company.staff.suspend': 'إيقاف وإعادة تفعيل الموظفين',
    'company.properties.view': 'عرض العقارات',
    'company.properties.create': 'إضافة عقارات',
    'company.properties.update': 'تعديل العقارات',
    'company.properties.delete': 'حذف العقارات',
    'company.properties.submit': 'إرسال العقارات للمراجعة',
    'company.bookings.view': 'عرض الحجوزات',
    'company.bookings.respond': 'الرد على طلبات الحجز',
    'company.settings.view': 'عرض إعدادات الشركة',
    'company.settings.update': 'تعديل إعدادات الشركة',
    'company.audit.view': 'عرض سجل نشاط الشركة',
};

let activeWorkspace: Workspace | null = null;
let currentStaff: StaffMember[] = [];
let currentCapabilities: Capabilities | null = null;
let availablePermissions: string[] = [];
let totalMemberships = 0;

const rootElement = document.querySelector<HTMLElement>('#company-app');
if (!rootElement) throw new Error('The company dashboard root was not found.');
const root: HTMLElement = rootElement;

function applicationBase(): string {
    const path = window.location.pathname;
    const marker = path.lastIndexOf('/company');
    return marker >= 0 ? path.slice(0, marker).replace(/\/$/, '') : '';
}

function appPath(path: string): string {
    return applicationBase() + path;
}

function currentCompanySlug(): string | null {
    const path = window.location.pathname;
    const marker = path.lastIndexOf('/company');
    if (marker < 0) return null;
    const rest = path.slice(marker + '/company'.length).split('/').filter(Boolean);
    if (rest.length === 0 || rest[0] === 'login') return null;
    return rest[0];
}

function escapeHtml(value: unknown): string {
    return String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    })[char] ?? char);
}

class CompanyHttpError extends Error {
    constructor(message: string, public readonly status: number) {
        super(message);
        this.name = 'CompanyHttpError';
    }
}

async function api<T>(path: string, options: RequestInit = {}): Promise<Envelope<T>> {
    const headers = new Headers(options.headers);
    headers.set('Accept', 'application/json');

    const token = sessionStorage.getItem(tokenKey);
    if (token) headers.set('Authorization', 'Bearer ' + token);
    if (options.body && !(options.body instanceof FormData) && !headers.has('Content-Type')) {
        headers.set('Content-Type', 'application/json');
    }

    const response = await fetch(appPath(path), {
        ...options,
        headers,
        credentials: 'same-origin',
        cache: 'no-store',
    });

    const payload = await response.json().catch(() => null) as Envelope<T> | null;
    if (!response.ok || payload === null) {
        const validation = payload?.errors ? Object.values(payload.errors).flat()[0] : undefined;
        const message = validation ?? payload?.message ?? 'تعذر تنفيذ الطلب. حاول مرة أخرى.';

        if (response.status === 401) {
            sessionStorage.removeItem(tokenKey);
            window.location.assign(appPath('/company/login'));
        }

        throw new CompanyHttpError(message, response.status);
    }

    return payload;
}

function showLogin(message = ''): void {
    root.className = 'company-app company-login-view';
    root.innerHTML = '<main class="company-login-layout"><section class="company-login-card">'
        + '<div class="company-brand"><span class="company-brand-mark">R</span><div><strong>RENTO</strong><small>Business Workspace</small></div></div>'
        + '<p class="company-eyebrow">RENTO / BUSINESS</p><h1>تسجيل دخول الشركة</h1>'
        + '<p class="company-muted">ادخل إلى مساحة عمل شركتك لإدارة الموظفين والصلاحيات.</p>'
        + '<form id="company-login-form" class="company-form">'
        + '<label>البريد الإلكتروني<input name="email" type="email" autocomplete="username" required maxlength="255" dir="ltr"></label>'
        + '<label>كلمة المرور<input name="password" type="password" autocomplete="current-password" required maxlength="255"></label>'
        + '<p class="company-error" id="company-login-error" role="alert" ' + (message ? '' : 'hidden') + '>'
        + escapeHtml(message) + '</p>'
        + '<button class="company-button company-button-primary" type="submit">دخول</button></form>'
        + '<p class="company-login-footnote">هذه البوابة مخصصة لموظفي الشركات المعتمدين فقط.</p>'
        + '</section><aside class="company-login-aside"><div class="company-aside-mark">R</div>'
        + '<p>مساحة عمل موحدة لإدارة فرق العقارات.</p><span>إدارة الموظفين · صلاحيات واضحة · بيانات مستقلة</span></aside></main>';

    const form = root.querySelector<HTMLFormElement>('#company-login-form');
    const error = root.querySelector<HTMLElement>('#company-login-error');
    const button = form?.querySelector<HTMLButtonElement>('button[type="submit"]');

    form?.addEventListener('submit', async event => {
        event.preventDefault();
        if (!form || !error || !button || button.disabled) return;
        const values = new FormData(form);
        const email = String(values.get('email') ?? '').trim().toLowerCase();
        const password = String(values.get('password') ?? '');
        error.hidden = true;
        button.disabled = true;
        button.textContent = 'جارٍ تسجيل الدخول...';

        try {
            const response = await api<{ user: { full_name: string }; token: string; workspaces: Workspace[] }>(
                '/api/v1/company/auth/login',
                { method: 'POST', body: JSON.stringify({ email, password }) },
            );
            sessionStorage.setItem(tokenKey, response.data.token);
            await chooseWorkspace(response.data.workspaces);
        } catch (exception) {
            error.textContent = exception instanceof Error ? exception.message : 'تعذر تسجيل الدخول.';
            error.hidden = false;
            button.disabled = false;
            button.textContent = 'دخول';
        }
    });
}

function chooseWorkspace(workspaces: Workspace[]): void {
    if (workspaces.length === 1) {
        window.location.assign(appPath('/company/' + encodeURIComponent(workspaces[0].slug)));
        return;
    }

    root.className = 'company-app';
    root.innerHTML = '<main class="company-login-layout"><section class="company-login-card">'
        + '<div class="company-brand"><span class="company-brand-mark">R</span><div><strong>RENTO</strong><small>Business Workspace</small></div></div>'
        + '<h1>اختار مساحة العمل</h1><p class="company-muted">حسابك مرتبط بأكثر من شركة. اختار الشركة التي تريد إدارتها.</p>'
        + '<div class="company-workspace-choices">' + workspaces.map(workspace =>
            '<button type="button" class="company-workspace-choice" data-workspace="' + escapeHtml(workspace.slug) + '">'
            + '<span class="company-workspace-avatar">' + escapeHtml(workspace.name.slice(0, 1)) + '</span>'
            + '<span><strong>' + escapeHtml(workspace.name) + '</strong><small dir="ltr">' + escapeHtml(workspace.slug) + '</small></span>'
            + '<span class="company-choice-arrow">←</span></button>'
        ).join('') + '</div><button type="button" class="company-text-button" data-action="logout">تسجيل الخروج</button></section></main>';

    root.querySelectorAll<HTMLButtonElement>('[data-workspace]').forEach(button => {
        button.addEventListener('click', () => {
            const slug = button.dataset.workspace;
            if (slug) window.location.assign(appPath('/company/' + encodeURIComponent(slug)));
        });
    });
}

function permissionLabel(permission: string): string {
    return permissionLabels[permission] ?? permission;
}

function statusBadge(status: StaffMember['status']): string {
    return status === 'active'
        ? '<span class="company-badge company-badge-success">نشط</span>'
        : '<span class="company-badge company-badge-muted">موقوف</span>';
}

function staffCard(member: StaffMember): string {
    const role = member.roles.includes('company_manager') ? 'مدير الشركة' : 'موظف';
    const canEdit = Boolean(currentCapabilities?.permissions_delegate)
        && !member.roles.includes('company_manager')
        && member.user.id !== undefined;
    const canSuspend = Boolean(currentCapabilities?.staff_suspend)
        && !member.roles.includes('company_manager');

    const permissionSummary = member.permissions.length
        ? member.permissions.slice(0, 3).map(permissionLabel).join('، ')
            + (member.permissions.length > 3 ? ' +' + (member.permissions.length - 3) : '')
        : 'لا توجد صلاحيات ممنوحة';

    return '<article class="company-staff-card"><div class="company-staff-main">'
        + '<div class="company-staff-avatar">' + escapeHtml(member.user.full_name.slice(0, 1)) + '</div>'
        + '<div class="company-staff-copy"><strong>' + escapeHtml(member.user.full_name) + '</strong>'
        + '<span>' + escapeHtml(member.user.email) + '</span>'
        + '<small>' + escapeHtml(member.job_title || role) + ' · ' + escapeHtml(role) + '</small></div>'
        + '<div class="company-staff-state">' + statusBadge(member.status) + '</div></div>'
        + '<div class="company-staff-meta"><span title="' + escapeHtml(member.permissions.map(permissionLabel).join('، ')) + '">'
        + escapeHtml(permissionSummary) + '</span><span>' + escapeHtml(member.user.phone || 'لا يوجد هاتف مسجل') + '</span></div>'
        + '<div class="company-staff-actions">'
        + (canEdit ? '<button class="company-button company-button-secondary" data-action="edit-permissions" data-membership="'
            + member.membership_id + '">إدارة الصلاحيات</button>' : '')
        + (canSuspend ? '<button class="company-button company-button-quiet" data-action="toggle-staff" data-membership="'
            + member.membership_id + '" data-next-status="' + (member.status === 'active' ? 'suspended' : 'active') + '">'
            + (member.status === 'active' ? 'إيقاف الوصول' : 'إعادة التفعيل') + '</button>' : '')
        + '</div></article>';
}

function renderWorkspace(workspace: Workspace): void {
    activeWorkspace = workspace;
    root.className = 'company-app company-workspace-view';
    const navLink = '<a href="' + appPath('/company/' + encodeURIComponent(workspace.slug)) + '" class="company-nav-link active">الموظفون والصلاحيات</a>';
    root.innerHTML = '<div class="company-shell"><aside class="company-sidebar">'
        + '<a class="company-brand" href="' + appPath('/company/' + encodeURIComponent(workspace.slug)) + '">'
        + '<span class="company-brand-mark">R</span><span><strong>RENTO</strong><small>مساحة عمل الشركة</small></span></a>'
        + '<div class="company-workspace-label">مساحة العمل الحالية</div><div class="company-sidebar-company">'
        + '<strong>' + escapeHtml(workspace.name) + '</strong><small dir="ltr">' + escapeHtml(workspace.slug) + '</small></div>'
        + '<nav class="company-navigation">' + navLink + '</nav>'
        + '<div class="company-sidebar-bottom"><div class="company-sidebar-note">كل عمليات الموظفين والصلاحيات تخضع لنطاق الشركة الحالية.</div>'
        + '<button type="button" class="company-text-button" data-action="logout">تسجيل الخروج</button></div></aside>'
        + '<main class="company-main"><header class="company-topbar"><div class="company-topbar-leading">'
        + '<button class="company-mobile-menu" type="button" data-action="toggle-menu" aria-label="فتح القائمة">☰</button>'
        + '<div><p class="company-eyebrow">RENTO / WORKSPACE</p><h1>' + escapeHtml(workspace.name) + '</h1></div></div>'
        + '<div class="company-topbar-meta"><span class="company-badge company-badge-success">مساحة نشطة</span>'
        + '<span>' + escapeHtml(new Intl.DateTimeFormat('ar-EG', { dateStyle: 'full', timeZone: 'Africa/Cairo' }).format(new Date())) + '</span></div></header>'
        + '<section class="company-content"><div id="company-notice" class="company-notice" role="status" hidden></div>'
        + '<div class="company-page-heading"><div><p class="company-eyebrow">إدارة الفريق</p><h2>الموظفون والصلاحيات</h2>'
        + '<p>أنشئ حسابات فريقك وحدد صلاحيات كل موظف في حدود ما هو ممنوح لك.</p></div>'
        + '<div class="company-heading-actions"><button class="company-button company-button-secondary" data-action="reload-staff">تحديث</button>'
        + '<button class="company-button company-button-primary" data-action="create-staff" id="create-staff-button" hidden>+ إضافة موظف</button></div></div>'
        + '<div id="company-metrics" class="company-metrics"><div class="company-metric"><span>إجمالي الموظفين</span><strong>—</strong></div></div>'
        + '<section class="company-panel"><div class="company-panel-heading"><div><h3>فريق الشركة</h3>'
        + '<p>مدير الشركة والموظفون المرتبطون بمساحة العمل.</p></div><span id="staff-count" class="company-panel-count">—</span></div>'
        + '<div id="company-staff-list" class="company-staff-list"><div class="company-loading">جارٍ تحميل أعضاء الفريق...</div></div>'
        + '</section></section><footer class="company-footer"><span>RENTO</span><span>مساحة عمل الشركات</span></footer></main></div>';

    void loadStaff();
}

async function loadStaff(): Promise<void> {
    if (!activeWorkspace) return;
    const list = root.querySelector<HTMLElement>('#company-staff-list');
    const metrics = root.querySelector<HTMLElement>('#company-metrics');
    const count = root.querySelector<HTMLElement>('#staff-count');
    const createButton = root.querySelector<HTMLButtonElement>('#create-staff-button');
    if (!list || !metrics || !count || !createButton) return;

    list.innerHTML = '<div class="company-loading">جارٍ تحميل أعضاء الفريق...</div>';

    try {
        const response = await api<StaffPayload>(
            '/api/v1/company/workspaces/' + encodeURIComponent(activeWorkspace.slug) + '/staff',
        );
        const payload = response.data;
        currentStaff = payload.staff ?? [];
        currentCapabilities = payload.capabilities;
        availablePermissions = payload.permissions_catalog ?? [];
        totalMemberships = payload.meta?.total ?? currentStaff.length;
        createButton.hidden = !currentCapabilities.staff_create;

        const activeCount = currentStaff.filter(member => member.status === 'active').length;
        const suspendedCount = currentStaff.filter(member => member.status === 'suspended').length;
        metrics.innerHTML = [
            ['إجمالي الموظفين', totalMemberships],
            ['عضويات نشطة', activeCount],
            ['عضويات موقوفة', suspendedCount],
        ].map(([label, value]) => '<article class="company-metric"><span>' + escapeHtml(label)
            + '</span><strong>' + escapeHtml(value) + '</strong></article>').join('');
        count.textContent = String(totalMemberships);

        list.innerHTML = currentStaff.length
            ? currentStaff.map(staffCard).join('')
            : '<div class="company-empty">لم تتم إضافة موظفين إلى هذه الشركة بعد.</div>';
    } catch (error) {
        const message = error instanceof Error ? error.message : 'تعذر تحميل بيانات الفريق.';
        list.innerHTML = '<div class="company-empty company-error">' + escapeHtml(message)
            + '<p>قد لا يكون حسابك حاصلًا على صلاحية عرض الموظفين داخل هذه الشركة.</p></div>';
        metrics.innerHTML = '';
        createButton.hidden = true;
    }
}

function showNotice(message: string, bad = false): void {
    const notice = root.querySelector<HTMLElement>('#company-notice');
    if (!notice) return;
    notice.textContent = message;
    notice.classList.toggle('bad', bad);
    notice.hidden = false;
    window.setTimeout(() => { notice.hidden = true; }, 4000);
}

function openDialog(title: string, body: string, submitLabel: string): HTMLDialogElement {
    document.querySelector('#company-dialog')?.remove();
    const dialog = document.createElement('dialog');
    dialog.id = 'company-dialog';
    dialog.className = 'company-dialog';
    dialog.innerHTML = '<header><div><h2>' + escapeHtml(title) + '</h2>'
        + '<p>تُطبق التغييرات على مساحة الشركة الحالية فقط.</p></div>'
        + '<button type="button" data-close aria-label="إغلاق">×</button></header>'
        + '<form class="company-dialog-form">' + body
        + '<div class="company-dialog-error" role="alert" hidden></div>'
        + '<footer><button type="button" class="company-button company-button-secondary" data-close>إلغاء</button>'
        + '<button type="submit" class="company-button company-button-primary">' + escapeHtml(submitLabel) + '</button></footer></form>';
    dialog.addEventListener('click', event => {
        if (event.target === dialog || (event.target instanceof HTMLElement && event.target.closest('[data-close]'))) {
            dialog.close();
        }
    });
    dialog.addEventListener('close', () => dialog.remove());
    document.body.append(dialog);
    dialog.showModal();
    return dialog;
}

function permissionsMarkup(selected: string[]): string {
    if (!currentCapabilities?.permissions_delegate) {
        return '<p class="company-inline-note">ليس لديك صلاحية تفويض الصلاحيات. سيتم إنشاء الموظف دون صلاحيات إضافية.</p>';
    }

    return '<fieldset class="company-permission-fieldset"><legend>الصلاحيات المسموح لك بتفويضها</legend>'
        + '<div class="company-permission-grid">' + availablePermissions.map(permission =>
            '<label class="company-permission-option"><input type="checkbox" name="permissions" value="'
            + escapeHtml(permission) + '" ' + (selected.includes(permission) ? 'checked' : '') + '>'
            + '<span><strong>' + escapeHtml(permissionLabel(permission)) + '</strong><small dir="ltr">'
            + escapeHtml(permission) + '</small></span></label>'
        ).join('') + '</div></fieldset>';
}

function openCreateStaffDialog(): void {
    if (!currentCapabilities?.staff_create) return;

    const dialog = openDialog('إضافة موظف جديد',
        '<div class="company-form-grid"><label>اسم الموظف<input name="full_name" maxlength="255" required></label>'
        + '<label>المسمى الوظيفي<input name="job_title" maxlength="120" placeholder="مسؤول مبيعات"></label></div>'
        + '<label>البريد الإلكتروني<input name="email" type="email" maxlength="255" required dir="ltr"></label>'
        + '<div class="company-form-grid"><label>رقم الهاتف<input name="phone" type="tel" maxlength="32"></label>'
        + '<label>كلمة المرور الابتدائية<input name="password" type="password" minlength="12" maxlength="255" required autocomplete="new-password"></label></div>'
        + permissionsMarkup([]),
        'إنشاء الحساب');

    const form = dialog.querySelector<HTMLFormElement>('form');
    const error = dialog.querySelector<HTMLElement>('.company-dialog-error');
    const submit = dialog.querySelector<HTMLButtonElement>('button[type="submit"]');
    form?.addEventListener('submit', async event => {
        event.preventDefault();
        if (!form || !error || !submit || submit.disabled || !activeWorkspace) return;
        const values = new FormData(form);
        const permissions = currentCapabilities?.permissions_delegate
            ? values.getAll('permissions').map(String)
            : [];

        const payload = {
            full_name: String(values.get('full_name') ?? '').trim(),
            job_title: String(values.get('job_title') ?? '').trim() || null,
            email: String(values.get('email') ?? '').trim().toLowerCase(),
            phone: String(values.get('phone') ?? '').trim() || null,
            password: String(values.get('password') ?? ''),
            permissions,
        };

        submit.disabled = true;
        submit.textContent = 'جارٍ الإنشاء...';
        error.hidden = true;
        try {
            await api(
                '/api/v1/company/workspaces/' + encodeURIComponent(activeWorkspace.slug) + '/staff',
                { method: 'POST', body: JSON.stringify(payload) },
            );
            dialog.close();
            showNotice('تم إنشاء حساب الموظف بنجاح. سلّمه بيانات الدخول عبر قناة آمنة.');
            await loadStaff();
        } catch (exception) {
            error.textContent = exception instanceof Error ? exception.message : 'تعذر إنشاء الموظف.';
            error.hidden = false;
            submit.disabled = false;
            submit.textContent = 'إنشاء الحساب';
        }
    });
}

function openPermissionsDialog(member: StaffMember): void {
    if (!currentCapabilities?.permissions_delegate || !activeWorkspace) return;
    const dialog = openDialog('صلاحيات ' + member.user.full_name,
        '<p class="company-dialog-intro">يمكنك منح هذا الموظف الصلاحيات التي تملكها أنت فقط. لا يمكن تعديل صلاحيات مدير الشركة من هنا.</p>'
        + permissionsMarkup(member.permissions),
        'حفظ الصلاحيات');

    const form = dialog.querySelector<HTMLFormElement>('form');
    const error = dialog.querySelector<HTMLElement>('.company-dialog-error');
    const submit = dialog.querySelector<HTMLButtonElement>('button[type="submit"]');
    form?.addEventListener('submit', async event => {
        event.preventDefault();
        if (!form || !error || !submit) return;
        const permissions = new FormData(form).getAll('permissions').map(String);
        submit.disabled = true;
        submit.textContent = 'جارٍ الحفظ...';
        try {
            await api(
                '/api/v1/company/workspaces/' + encodeURIComponent(activeWorkspace!.slug)
                    + '/staff/' + member.membership_id + '/permissions',
                { method: 'PATCH', body: JSON.stringify({ permissions }) },
            );
            dialog.close();
            showNotice('تم تحديث صلاحيات الموظف.');
            await loadStaff();
        } catch (exception) {
            error.textContent = exception instanceof Error ? exception.message : 'تعذر تحديث الصلاحيات.';
            error.hidden = false;
            submit.disabled = false;
            submit.textContent = 'حفظ الصلاحيات';
        }
    });
}

async function toggleStaffStatus(member: StaffMember, nextStatus: 'active' | 'suspended'): Promise<void> {
    if (!activeWorkspace || !currentCapabilities?.staff_suspend) return;
    const question = nextStatus === 'suspended'
        ? 'هل تريد إيقاف وصول هذا الموظف إلى مساحة الشركة؟'
        : 'هل تريد إعادة تفعيل وصول هذا الموظف؟';
    if (!window.confirm(question)) return;

    try {
        await api(
            '/api/v1/company/workspaces/' + encodeURIComponent(activeWorkspace.slug)
                + '/staff/' + member.membership_id + '/status',
            { method: 'PATCH', body: JSON.stringify({ status: nextStatus }) },
        );
        showNotice(nextStatus === 'suspended' ? 'تم إيقاف وصول الموظف.' : 'تمت إعادة تفعيل الموظف.');
        await loadStaff();
    } catch (error) {
        showNotice(error instanceof Error ? error.message : 'تعذر تحديث حالة الموظف.', true);
    }
}

async function logout(): Promise<void> {
    try {
        await api('/api/v1/company/auth/logout', { method: 'POST' });
    } catch {
        // The token may have expired; always clear local state.
    }
    sessionStorage.removeItem(tokenKey);
    window.location.assign(appPath('/company/login'));
}

root.addEventListener('click', async event => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) return;

    const action = target.closest<HTMLElement>('[data-action]')?.dataset.action;
    if (action === 'logout') {
        await logout();
        return;
    }
    if (action === 'toggle-menu') {
        root.querySelector('.company-sidebar')?.classList.toggle('company-sidebar-open');
        return;
    }
    if (action === 'reload-staff') {
        await loadStaff();
        return;
    }
    if (action === 'create-staff') {
        openCreateStaffDialog();
        return;
    }

    const membershipId = Number(target.closest<HTMLElement>('[data-membership]')?.dataset.membership);
    if (!membershipId) return;
    const member = currentStaff.find(item => item.membership_id === membershipId);
    if (!member) return;

    if (action === 'edit-permissions') {
        openPermissionsDialog(member);
        return;
    }
    if (action === 'toggle-staff') {
        const nextStatus = target.closest<HTMLElement>('[data-next-status]')?.dataset.nextStatus;
        if (nextStatus === 'active' || nextStatus === 'suspended') {
            await toggleStaffStatus(member, nextStatus);
        }
    }
});

async function boot(): Promise<void> {
    const isLogin = window.location.pathname.endsWith('/company/login');
    const token = sessionStorage.getItem(tokenKey);

    if (isLogin || !token) {
        if (!isLogin) window.history.replaceState(null, '', appPath('/company/login'));
        showLogin();
        return;
    }

    try {
        const response = await api<{ workspaces: Workspace[] }>('/api/v1/company/workspaces');
        const workspaces = response.data.workspaces ?? [];
        const slug = currentCompanySlug();
        if (!slug) {
            chooseWorkspace(workspaces);
            return;
        }

        const workspace = workspaces.find(item => item.slug === slug);
        if (!workspace) {
            root.className = 'company-app';
            root.innerHTML = '<main class="company-login-card"><h1>لا توجد صلاحية لمساحة العمل</h1>'
                + '<p>الحساب الحالي غير مرتبط بهذه الشركة أو أن العضوية غير نشطة.</p>'
                + '<button class="company-button company-button-secondary" data-action="logout">تسجيل الخروج</button></main>';
            return;
        }

        renderWorkspace(workspace);
    } catch (error) {
        root.className = 'company-app';
        root.innerHTML = '<main class="company-login-card"><h1>تعذر فتح مساحة العمل</h1><p>'
            + escapeHtml(error instanceof Error ? error.message : 'حدث خطأ غير متوقع.')
            + '</p><a class="company-button company-button-secondary" href="' + appPath('/company/login') + '">العودة لتسجيل الدخول</a></main>';
    }
}

void boot();
