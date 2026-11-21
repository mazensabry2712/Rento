import '../css/app.css';
import '../css/company.css';
import { loadCompanyOperationsPage, mountCompanyOperations } from './company/operations';

interface Workspace {
    id: number;
    name: string;
    slug: string;
    membership_id: number;
    user_id?: number;
    capabilities: {
        staff_view: boolean;
        staff_create?: boolean;
        permissions_delegate?: boolean;
        staff_suspend?: boolean;
        properties_view: boolean;
        properties_create?: boolean;
        properties_update?: boolean;
        properties_delete?: boolean;
        properties_submit?: boolean;
        bookings_view: boolean;
        bookings_respond?: boolean;
        bookings_view_tenant_contact?: boolean;
        settings_view: boolean;
        settings_update?: boolean;
        audit_view: boolean;
    };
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
    properties_view: boolean;
    bookings_view: boolean;
    settings_view: boolean;
    settings_update: boolean;
    audit_view: boolean;
    is_platform_super_admin: boolean;
}

interface StaffPayload {
    staff: StaffMember[];
    permissions_catalog: string[];
    capabilities: Capabilities;
    meta: { current_page: number; last_page: number; per_page: number; total: number };
}

interface CompanyProperty {
    id: number;
    code: string;
    title: string;
    monthly_price: number | null;
    property_type: 'student' | 'tenant';
    air_conditioning?: 'normal' | 'air_conditioned' | null;
    status: string;
    availability_status: string;
    submitted_at: string | null;
    rooms_count: number;
    bathrooms_count: number;
    district: string;
    notes?: string | null;
    deposit?: { amount: number | null; currency?: string; terms: string | null };
    photos?: Array<{
        id: number;
        category: string;
        url: string;
        sort_order: number;
        is_cover: boolean;
    }>;
}

interface CompanyBooking {
    id: number;
    status: 'pending' | 'approved' | 'rejected' | 'cancelled';
    created_at: string;
    notes: string | null;
    tenant: {
        id: number;
        full_name: string;
        phone: string | null;
        role: string;
        gender: string | null;
        governorate: string | null;
        college?: string | null;
    } | null;
    property: {
        id: number;
        code: string;
        title: string;
        governorate: string | null;
        city: string | null;
        address_description: string | null;
        deposit: { amount: number | null; currency: string; terms: string | null };
    } | null;
}

interface LookupItem {
    value: string;
    label?: string;
}

interface Envelope<T> {
    success: boolean;
    message?: string;
    data: T;
    errors?: Record<string, string[]>;
    capabilities?: Record<string, boolean>;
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
    'company.bookings.view_tenant_contact': 'عرض رقم هاتف المستأجر',
    'company.bookings.respond': 'الرد على طلبات الحجز',
    'company.settings.view': 'عرض إعدادات الشركة',
    'company.settings.update': 'تعديل إعدادات الشركة',
    'company.audit.view': 'عرض سجل نشاط الشركة',
};

let activeWorkspace: Workspace | null = null;
let activePage: 'dashboard' | 'staff' | 'properties' | 'rooms' | 'bookings' | 'viewings' | 'rentals' | 'settings' | 'audit' = 'dashboard';
let currentStaff: StaffMember[] = [];
let currentProperties: CompanyProperty[] = [];
let currentBookings: CompanyBooking[] = [];
let currentCapabilities: Capabilities | null = null;
let auditPage = 1;
let availablePermissions: string[] = [];
let endpointCapabilities: Record<string, boolean> = {};
let totalMemberships = 0;

const rootElement = document.querySelector<HTMLElement>('#company-app');
if (!rootElement) throw new Error('The company dashboard root was not found.');
const root: HTMLElement = rootElement;

mountCompanyOperations({
    root,
    workspace: () => activeWorkspace,
    request: api,
    can: permission => canWorkspacePermission(permission),
    notice: (message, bad = false) => showNotice(message, bad),
});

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

    // Company APIs use membership-scoped Sanctum bearer tokens only.
    // Omit web-session cookies so a separate browser identity cannot shadow
    // the explicit Company Membership token during Sanctum authentication.
    const response = await fetch(appPath(path), {
        ...options,
        headers,
        credentials: 'omit',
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
        const requestedWorkspaceSlug = new URLSearchParams(window.location.search)
            .get('workspace')?.trim().toLowerCase() ?? '';
        error.hidden = true;
        button.disabled = true;
        button.textContent = 'جارٍ تسجيل الدخول...';

        try {
            const loginPayload: { email: string; password: string; workspace_slug?: string } = { email, password };
            if (requestedWorkspaceSlug) {
                loginPayload.workspace_slug = requestedWorkspaceSlug;
            }

            const response = await api<{ user: { full_name: string }; token: string; workspaces: Workspace[] }>(
                '/api/v1/company/auth/login',
                { method: 'POST', body: JSON.stringify(loginPayload) },
            );

            const selectedWorkspace = requestedWorkspaceSlug
                ? response.data.workspaces.find(workspace => workspace.slug === requestedWorkspaceSlug)
                : undefined;

            if (requestedWorkspaceSlug && !selectedWorkspace) {
                throw new Error('الحساب غير مرتبط بمساحة العمل المحددة.');
            }

            sessionStorage.setItem(tokenKey, response.data.token);

            if (selectedWorkspace) {
                window.location.assign(appPath('/company/' + encodeURIComponent(selectedWorkspace.slug)));
                return;
            }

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

function canWorkspacePermission(permission: string): boolean {
    if (currentCapabilities?.is_platform_super_admin || endpointCapabilities.is_platform_super_admin) {
        return true;
    }

    const capabilityKey: Record<string, string> = {
        'company.properties.create': 'properties_create',
        'company.properties.update': 'properties_update',
        'company.properties.delete': 'properties_delete',
        'company.properties.submit': 'properties_submit',
        'company.bookings.respond': 'bookings_respond',
    };
    const key = capabilityKey[permission];

    if (key && activeWorkspace?.capabilities
        && Object.prototype.hasOwnProperty.call(activeWorkspace.capabilities, key)) {
        return activeWorkspace.capabilities[key as keyof Workspace['capabilities']] === true;
    }

    if (key && Object.prototype.hasOwnProperty.call(endpointCapabilities, key)) {
        return endpointCapabilities[key] === true;
    }

    return availablePermissions.includes(permission);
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
    activePage = 'dashboard';
    currentStaff = [];
    currentProperties = [];
    currentBookings = [];
    currentCapabilities = null;
    auditPage = 1;
    availablePermissions = [];
    endpointCapabilities = {};
    totalMemberships = 0;

    const pageCapabilities: Record<string, boolean> = {
        dashboard: Object.values(workspace.capabilities ?? {}).some(Boolean),
        staff: workspace.capabilities?.staff_view === true,
        properties: workspace.capabilities?.properties_view === true,
        rooms: workspace.capabilities?.properties_view === true,
        bookings: workspace.capabilities?.bookings_view === true,
        viewings: workspace.capabilities?.bookings_view === true,
        rentals: workspace.capabilities?.bookings_view === true,
        settings: workspace.capabilities?.settings_view === true,
        audit: workspace.capabilities?.audit_view === true,
    };
    root.className = 'company-app company-workspace-view';
    const navLink = [
        ['dashboard', 'الرئيسية'],
        ['staff', 'الموظفون والصلاحيات'],
        ['properties', 'العقارات'],
        ['rooms', 'الغرف والأسِرّة'],
        ['bookings', 'الحجوزات'],
        ['viewings', 'المعاينات'],
        ['rentals', 'دورة الإيجار'],
        ['settings', 'إعدادات الشركة'],
        ['audit', 'سجل النشاط'],
    ].map(([page, label]) => '<button type="button" class="company-nav-link company-nav-button '
        + (page === activePage ? 'active' : '') + '" data-page="' + page + '"'
        + (pageCapabilities[page] ? '' : ' hidden') + '>' + label + '</button>').join('');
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
        + '<section id="company-dashboard-page"><div id="company-dashboard-content"></div></section>'
        + '<section id="company-rooms-page" hidden><div id="company-rooms-content"></div></section>'
        + '<section id="company-viewings-page" hidden><div id="company-viewings-content"></div></section>'
        + '<section id="company-rentals-page" hidden><div id="company-rentals-content"></div></section>'
        + '<div id="company-staff-page" hidden>'
        + '<div class="company-page-heading"><div><p class="company-eyebrow">إدارة الفريق</p><h2>الموظفون والصلاحيات</h2>'
        + '<p>أنشئ حسابات فريقك وحدد صلاحيات كل موظف في حدود ما هو ممنوح لك.</p></div>'
        + '<div class="company-heading-actions"><button class="company-button company-button-secondary" data-action="reload-staff">تحديث</button>'
        + '<button class="company-button company-button-primary" data-action="create-staff" id="create-staff-button" hidden>+ إضافة موظف</button></div></div>'
        + '<div id="company-metrics" class="company-metrics"><div class="company-metric"><span>إجمالي الموظفين</span><strong>—</strong></div></div>'
        + '<section class="company-panel"><div class="company-panel-heading"><div><h3>فريق الشركة</h3>'
        + '<p>مدير الشركة والموظفون المرتبطون بمساحة العمل.</p></div><span id="staff-count" class="company-panel-count">—</span></div>'
        + '<div id="company-staff-list" class="company-staff-list"><div class="company-loading">جارٍ تحميل أعضاء الفريق...</div></div>'
        + '</section></div>'
        + '<section id="company-properties-page" hidden><div class="company-page-heading"><div><p class="company-eyebrow">إدارة الوحدات</p>'
        + '<h2>عقارات الشركة</h2><p>أضف وحدات شركتك، وتابع حالة المراجعة قبل ظهورها للعملاء.</p></div>'
        + '<div class="company-heading-actions"><button class="company-button company-button-secondary" data-action="reload-properties">تحديث</button>'
        + '<button class="company-button company-button-primary" data-action="create-property">+ إضافة عقار</button></div></div>'
        + '<div id="company-properties-metrics" class="company-metrics"></div>'
        + '<section class="company-panel"><div class="company-panel-heading"><div><h3>قائمة العقارات</h3>'
        + '<p>العقارات المسجلة داخل مساحة الشركة الحالية.</p></div><span id="properties-count" class="company-panel-count">—</span></div>'
        + '<div id="company-properties-list" class="company-record-list"><div class="company-loading">جارٍ تحميل العقارات...</div></div></section></section>'
        + '<section id="company-bookings-page" hidden><div class="company-page-heading"><div><p class="company-eyebrow">طلبات العملاء</p>'
        + '<h2>حجوزات الشركة</h2><p>تابع طلبات السكن الواردة إلى عقارات الشركة واتخذ قرار القبول أو الرفض.</p></div>'
        + '<div class="company-heading-actions"><button class="company-button company-button-secondary" data-action="reload-bookings">تحديث</button></div></div>'
        + '<div id="company-bookings-metrics" class="company-metrics"></div>'
        + '<section class="company-panel"><div class="company-panel-heading"><div><h3>طلبات الحجز</h3>'
        + '<p>طلبات الحجز المرتبطة بعقارات مساحة العمل الحالية فقط.</p></div><span id="bookings-count" class="company-panel-count">—</span></div>'
        + '<div id="company-bookings-list" class="company-record-list"><div class="company-loading">جارٍ تحميل الحجوزات...</div></div></section></section>'
        + '<section id="company-settings-page" hidden><div class="company-page-heading"><div><p class="company-eyebrow">بيانات مساحة العمل</p>'
        + '<h2>إعدادات الشركة</h2><p>تحديث بيانات الشركة الأساسية ووسائل التواصل، دون تغيير رابط مساحة العمل.</p></div>'
        + '<div class="company-heading-actions"><button class="company-button company-button-secondary" data-action="reload-settings">تحديث</button></div></div>'
        + '<form id="company-settings-form" class="company-panel"><div class="company-form-grid">'
        + '<label>اسم الشركة<input name="name" maxlength="180" minlength="2" required></label>'
        + '<label>البريد الإلكتروني الرسمي<input name="contact_email" type="email" maxlength="255" dir="ltr"></label>'
        + '<label>رقم هاتف الشركة<input name="contact_phone" type="tel" maxlength="32" dir="ltr"></label>'
        + '<label>رابط مساحة العمل<input name="slug" readonly dir="ltr"></label></div>'
        + '<p id="company-settings-status" class="company-inline-note" role="status"></p>'
        + '<div class="company-heading-actions"><button class="company-button company-button-primary" type="submit" id="save-company-settings">حفظ التغييرات</button></div></form></section>'
        + '<section id="company-audit-page" hidden><div class="company-page-heading"><div><p class="company-eyebrow">مراجعة العمليات</p>'
        + '<h2>سجل نشاط الشركة</h2><p>سجل العمليات الإدارية التي تمت داخل مساحة العمل الحالية.</p></div>'
        + '<div class="company-heading-actions"><button class="company-button company-button-secondary" data-action="reload-audit">تحديث</button></div></div>'
        + '<section class="company-panel"><div class="company-panel-heading"><div><h3>آخر الأنشطة</h3>'
        + '<p>يتم إخفاء عناوين الاتصال والبيانات الخاصة من سجل العرض.</p></div><span id="audit-count" class="company-panel-count">—</span></div>'
        + '<div id="company-audit-list" class="company-record-list"><div class="company-loading">جارٍ تحميل سجل النشاط...</div></div>'
        + '<div id="company-audit-pager" class="company-heading-actions"></div></section></section>'
        + '</section><footer class="company-footer"><span>RENTO</span><span>مساحة عمل الشركات</span></footer></main></div>';

    const firstAvailablePage = (['dashboard', 'staff', 'properties', 'rooms', 'bookings', 'viewings', 'rentals', 'settings', 'audit'] as const)
        .find(page => pageCapabilities[page]);
    if (firstAvailablePage) {
        activePage = firstAvailablePage;
        void navigateToPage(firstAvailablePage);
    } else {
        root.querySelector<HTMLElement>('#company-staff-page')!.innerHTML =
            '<div class="company-empty">لا توجد صلاحيات مفعّلة لهذا الحساب داخل مساحة العمل.</div>';
    }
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
        const pageCapabilities: Record<string, boolean> = {
            properties: payload.capabilities.properties_view === true,
            bookings: payload.capabilities.bookings_view === true,
            settings: payload.capabilities.settings_view === true,
            audit: payload.capabilities.audit_view === true,
            staff: payload.capabilities.staff_view === true,
        };
        root.querySelectorAll<HTMLButtonElement>('[data-page]').forEach(button => {
            const page = button.dataset.page ?? '';
            if (page in pageCapabilities) button.hidden = pageCapabilities[page] !== true;
        });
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

    const page = target.closest<HTMLElement>('[data-page]')?.dataset.page;
    if (page === 'dashboard' || page === 'staff' || page === 'properties' || page === 'rooms'
        || page === 'bookings' || page === 'viewings' || page === 'rentals' || page === 'settings' || page === 'audit') {
        await navigateToPage(page);
        return;
    }

    const auditPageButton = target.closest<HTMLButtonElement>('[data-audit-page]');
    if (auditPageButton && !auditPageButton.disabled) {
        const nextPage = Number(auditPageButton.dataset.auditPage);
        if (Number.isInteger(nextPage) && nextPage > 0) {
            auditPage = nextPage;
            await loadAudit();
        }
        return;
    }

    const propertyActionElement = target.closest<HTMLElement>('[data-property-action]');
    const propertyActionId = Number(propertyActionElement?.dataset.propertyId);
    const propertyAction = propertyActionElement?.dataset.propertyAction;
    if (propertyActionId && (propertyAction === 'edit' || propertyAction === 'photos'
        || propertyAction === 'availability' || propertyAction === 'archive')) {
        const property = currentProperties.find(item => item.id === propertyActionId);
        if (propertyAction === 'edit' && property) await openEditCompanyPropertyDialog(property);
        if (propertyAction === 'photos') await openCompanyPropertyPhotosDialog(propertyActionId);
        if (propertyAction === 'availability') {
            const nextStatus = propertyActionElement?.dataset.nextAvailability;
            if (nextStatus === 'available' || nextStatus === 'rented') {
                await changeCompanyPropertyAvailability(propertyActionId, nextStatus);
            }
        }
        if (propertyAction === 'archive') await archiveCompanyProperty(propertyActionId);
        return;
    }

    const propertyId = Number(target.closest<HTMLElement>('[data-property-submit]')?.dataset.propertySubmit);
    if (propertyId) {
        await submitCompanyProperty(propertyId);
        return;
    }

    const bookingActionElement = target.closest<HTMLElement>('[data-booking-action]');
    const bookingId = Number(bookingActionElement?.dataset.bookingId);
    const bookingAction = bookingActionElement?.dataset.bookingAction;
    if (bookingId && (bookingAction === 'approve' || bookingAction === 'reject')) {
        await respondToCompanyBooking(bookingId, bookingAction);
        return;
    }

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
    if (action === 'reload-properties') {
        await loadProperties();
        return;
    }
    if (action === 'create-property') {
        await openCreatePropertyDialog();
        return;
    }
    if (action === 'reload-bookings') {
        await loadBookings();
        return;
    }
    if (action === 'reload-settings') {
        await loadSettings();
        return;
    }
    if (action === 'reload-audit') {
        await loadAudit();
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

interface CompanySettings {
    id: number;
    name: string;
    slug: string;
    status: string;
    contact_email: string | null;
    contact_phone: string | null;
}

interface CompanyAuditEntry {
    id: number;
    event: string;
    created_at: string;
    actor: { full_name: string } | null;
    subject: { full_name: string } | null;
    metadata: Record<string, unknown>;
}

function companyWorkspaceEndpoint(segment: string): string {
    if (!activeWorkspace) throw new Error('لم يتم تحديد مساحة الشركة.');
    return '/api/v1/company/workspaces/' + encodeURIComponent(activeWorkspace.slug) + '/' + segment;
}

async function loadSettings(): Promise<void> {
    const form = root.querySelector<HTMLFormElement>('#company-settings-form');
    const status = root.querySelector<HTMLElement>('#company-settings-status');
    if (!form || !status) return;
    status.textContent = 'جارٍ تحميل إعدادات الشركة...';

    try {
        const response = await api<{ company: CompanySettings }>(companyWorkspaceEndpoint('settings'));
        const company = response.data.company;
        const canUpdate = response.capabilities?.settings_update === true;
        (form.elements.namedItem('name') as HTMLInputElement).value = company.name ?? '';
        (form.elements.namedItem('contact_email') as HTMLInputElement).value = company.contact_email ?? '';
        (form.elements.namedItem('contact_phone') as HTMLInputElement).value = company.contact_phone ?? '';
        (form.elements.namedItem('slug') as HTMLInputElement).value = company.slug ?? '';
        form.querySelectorAll<HTMLInputElement>('input').forEach(input => {
            input.readOnly = input.name === 'slug' || !canUpdate;
        });
        const submit = form.querySelector<HTMLButtonElement>('#save-company-settings');
        if (submit) submit.hidden = !canUpdate;
        status.textContent = canUpdate
            ? 'يمكنك تعديل البيانات الأساسية ووسائل التواصل.'
            : 'حسابك لديه صلاحية العرض فقط.';
    } catch (error) {
        status.textContent = error instanceof Error ? error.message : 'تعذر تحميل إعدادات الشركة.';
        form.querySelectorAll<HTMLInputElement>('input').forEach(input => { input.readOnly = true; });
        const submit = form.querySelector<HTMLButtonElement>('#save-company-settings');
        if (submit) submit.hidden = true;
    }
}

async function saveCompanySettings(form: HTMLFormElement): Promise<void> {
    const submit = form.querySelector<HTMLButtonElement>('#save-company-settings');
    const status = form.querySelector<HTMLElement>('#company-settings-status');
    if (!submit || !status || submit.disabled) return;

    const values = new FormData(form);
    submit.disabled = true;
    submit.textContent = 'جارٍ الحفظ...';
    status.textContent = '';

    try {
        await api<{ company: CompanySettings }>(companyWorkspaceEndpoint('settings'), {
            method: 'PATCH',
            body: JSON.stringify({
                name: String(values.get('name') ?? '').trim(),
                contact_email: String(values.get('contact_email') ?? '').trim() || null,
                contact_phone: String(values.get('contact_phone') ?? '').trim() || null,
            }),
        });
        showNotice('تم حفظ إعدادات الشركة.');
        await loadSettings();
    } catch (error) {
        status.textContent = error instanceof Error ? error.message : 'تعذر حفظ إعدادات الشركة.';
    } finally {
        submit.disabled = false;
        submit.textContent = 'حفظ التغييرات';
    }
}

function auditEventLabel(event: string): string {
    const labels: Record<string, string> = {
        'company.created': 'إنشاء مساحة الشركة',
        'company.status_changed': 'تغيير حالة الشركة',
        'company.settings_updated': 'تحديث إعدادات الشركة',
        'company.staff_created': 'إضافة موظف',
        'company.staff_permissions_updated': 'تحديث صلاحيات موظف',
        'company.staff_status_changed': 'تغيير حالة موظف',
        'company.property_created': 'إضافة عقار',
        'company.property_updated': 'تعديل عقار',
        'company.property_submitted': 'إرسال عقار للمراجعة',
        'company.property_photos_uploaded': 'رفع صور عقار',
        'company.property_photo_deleted': 'حذف صورة عقار',
        'company.property_availability_updated': 'تحديث توافر عقار',
        'company.property_archived': 'أرشفة عقار',
    };
    return labels[event] ?? 'عملية إدارية';
}

function auditCard(entry: CompanyAuditEntry): string {
    const date = new Intl.DateTimeFormat('ar-EG', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Africa/Cairo',
    }).format(new Date(entry.created_at));
    const actor = entry.actor?.full_name ?? 'مستخدم النظام';
    const subject = entry.subject?.full_name;
    const metadata = entry.metadata ?? {};
    const details = [
        metadata.property_code ? 'كود العقار: ' + String(metadata.property_code) : '',
        metadata.status ? 'الحالة: ' + String(metadata.status) : '',
        metadata.availability_status ? 'التوافر: ' + String(metadata.availability_status) : '',
        Array.isArray(metadata.changed_fields) ? 'الحقول المعدلة: ' + metadata.changed_fields.map(String).join('، ') : '',
        Array.isArray(metadata.permissions) ? 'الصلاحيات: ' + metadata.permissions.map(String).join('، ') : '',
    ].filter(Boolean).join(' · ');

    return '<article class="company-record-card"><div class="company-record-main">'
        + '<div class="company-record-avatar">✓</div><div class="company-record-copy">'
        + '<strong>' + escapeHtml(auditEventLabel(entry.event)) + '</strong>'
        + '<span>' + escapeHtml(actor) + (subject ? ' · ' + escapeHtml(subject) : '') + '</span>'
        + '<small>' + escapeHtml(date) + '</small></div></div>'
        + (details ? '<div class="company-record-meta"><span>' + escapeHtml(details) + '</span></div>' : '')
        + '</article>';
}

async function loadAudit(): Promise<void> {
    const list = root.querySelector<HTMLElement>('#company-audit-list');
    const count = root.querySelector<HTMLElement>('#audit-count');
    const pager = root.querySelector<HTMLElement>('#company-audit-pager');
    if (!list || !count || !pager) return;
    list.innerHTML = '<div class="company-loading">جارٍ تحميل سجل النشاط...</div>';

    try {
        const response = await api<{
            items: CompanyAuditEntry[];
            meta: { total: number; current_page: number; last_page: number };
        }>(companyWorkspaceEndpoint('audit?page=' + auditPage));
        const entries = response.data.items ?? [];
        const meta = response.data.meta;
        auditPage = meta?.current_page ?? auditPage;
        count.textContent = String(meta?.total ?? entries.length);
        list.innerHTML = entries.length
            ? entries.map(auditCard).join('')
            : '<div class="company-empty">لا توجد أنشطة مسجلة لهذه الشركة.</div>';

        const lastPage = Math.max(1, Number(meta?.last_page ?? 1));
        pager.innerHTML = (lastPage > 1
            ? '<span class="company-inline-note">صفحة ' + auditPage + ' من ' + lastPage + '</span>'
                + '<button class="company-button company-button-secondary" type="button" data-audit-page="'
                + Math.max(1, auditPage - 1) + '" ' + (auditPage <= 1 ? 'disabled' : '') + '>السابق</button>'
                + '<button class="company-button company-button-secondary" type="button" data-audit-page="'
                + Math.min(lastPage, auditPage + 1) + '" ' + (auditPage >= lastPage ? 'disabled' : '') + '>التالي</button>'
            : '');
    } catch (error) {
        list.innerHTML = '<div class="company-empty company-error">'
            + escapeHtml(error instanceof Error ? error.message : 'تعذر تحميل سجل النشاط.')
            + '<p>تأكد من امتلاك صلاحية عرض سجل نشاط الشركة.</p></div>';
        count.textContent = '—';
        pager.innerHTML = '';
    }
}

root.addEventListener('submit', async event => {
    const target = event.target;
    if (!(target instanceof HTMLFormElement) || target.id !== 'company-settings-form') return;
    event.preventDefault();
    await saveCompanySettings(target);
});

async function navigateToPage(page: 'dashboard' | 'staff' | 'properties' | 'rooms' | 'bookings' | 'viewings' | 'rentals' | 'settings' | 'audit'): Promise<void> {
    activePage = page;
    const pageNames = ['dashboard', 'staff', 'properties', 'rooms', 'bookings', 'viewings', 'rentals', 'settings', 'audit'] as const;
    for (const pageName of pageNames) {
        const section = root.querySelector<HTMLElement>('#company-' + pageName + '-page');
        if (section) section.hidden = pageName !== page;
    }
    root.querySelectorAll<HTMLButtonElement>('[data-page]').forEach(button => {
        button.classList.toggle('active', button.dataset.page === page);
    });
    root.querySelector('.company-sidebar')?.classList.remove('company-sidebar-open');

    if (page === 'dashboard' || page === 'rooms' || page === 'viewings' || page === 'rentals') {
        await loadCompanyOperationsPage(page, {
            root,
            workspace: () => activeWorkspace,
            request: api,
            can: permission => canWorkspacePermission(permission),
            notice: (message, bad = false) => showNotice(message, bad),
        });
    }
    if (page === 'staff') await loadStaff();
    if (page === 'properties') await loadProperties();
    if (page === 'bookings') await loadBookings();
    if (page === 'settings') await loadSettings();
    if (page === 'audit') await loadAudit();
}

function propertyStatusLabel(property: CompanyProperty): string {
    if (property.status === 'approved' && property.availability_status === 'available') return 'منشور ومتاح';
    if (property.status === 'approved' && property.availability_status === 'rented') return 'مؤجر';
    if (property.status === 'cancelled') return 'مرفوض / ملغي';
    if (property.submitted_at) return 'قيد مراجعة RENTO';
    return 'مسودة';
}

function propertyCard(property: CompanyProperty): string {
    const kind = property.property_type === 'student' ? 'سكن طلاب' : 'سكن عادي';
    const canUpdate = canWorkspacePermission('company.properties.update');
    const canDelete = canWorkspacePermission('company.properties.delete');
    const canSubmit = canWorkspacePermission('company.properties.submit') && !property.submitted_at;
    const actions = [
        canUpdate ? '<button type="button" class="company-button company-button-secondary" data-property-action="edit" data-property-id="' + property.id + '">تعديل البيانات</button>' : '',
        canUpdate ? '<button type="button" class="company-button company-button-secondary" data-property-action="photos" data-property-id="' + property.id + '">الصور (' + (property.photos?.length ?? 0) + ')</button>' : '',
        canSubmit ? '<button type="button" class="company-button company-button-secondary" data-property-submit="' + property.id + '">إرسال للمراجعة</button>' : '',
        canUpdate && property.status === 'approved'
            ? '<button type="button" class="company-button company-button-quiet" data-property-action="availability" data-next-availability="' + (property.availability_status === 'available' ? 'rented' : 'available') + '" data-property-id="' + property.id + '">'
                + (property.availability_status === 'available' ? 'تحديد كمؤجر' : 'إعادة إتاحته') + '</button>'
            : '',
        canDelete ? '<button type="button" class="company-button company-button-quiet" data-property-action="archive" data-property-id="' + property.id + '">أرشفة العقار</button>' : '',
    ].filter(Boolean).join('');
    return '<article class="company-record-card"><div class="company-record-main"><div class="company-record-avatar">⌂</div>'
        + '<div class="company-record-copy"><strong>' + escapeHtml(property.title) + '</strong>'
        + '<span dir="ltr">' + escapeHtml(property.code) + '</span><small>'
        + escapeHtml(kind + ' · ' + property.district + ' · ' + property.rooms_count + ' غرف') + '</small></div>'
        + '<span class="company-badge ' + (property.status === 'approved' ? 'company-badge-success' : 'company-badge-muted') + '">'
        + escapeHtml(propertyStatusLabel(property)) + '</span></div>'
        + '<div class="company-record-meta"><strong>' + escapeHtml(Number(property.monthly_price).toLocaleString('en-US')) + ' ج.م / شهر</strong>'
        + '<span>' + escapeHtml(String(property.bathrooms_count)) + ' حمام</span>'
        + '<span>' + escapeHtml(String(property.photos?.length ?? 0)) + ' صورة</span></div>'
        + (actions ? '<div class="company-record-actions">' + actions + '</div>' : '') + '</article>';
}

async function loadProperties(): Promise<void> {
    if (!activeWorkspace) return;
    const list = root.querySelector<HTMLElement>('#company-properties-list');
    const metrics = root.querySelector<HTMLElement>('#company-properties-metrics');
    const count = root.querySelector<HTMLElement>('#properties-count');
    const createButton = root.querySelector<HTMLButtonElement>('[data-action="create-property"]');
    if (!list || !metrics || !count) return;
    if (createButton) createButton.hidden = !canWorkspacePermission('company.properties.create');
    list.innerHTML = '<div class="company-loading">جارٍ تحميل العقارات...</div>';

    try {
        const response = await api<CompanyProperty[]>(
            '/api/v1/company/workspaces/' + encodeURIComponent(activeWorkspace.slug) + '/properties',
        );
        endpointCapabilities = { ...endpointCapabilities, ...(response.capabilities ?? {}) };
        if (createButton) createButton.hidden = !canWorkspacePermission('company.properties.create');
        currentProperties = response.data ?? [];
        const approved = currentProperties.filter(item => item.status === 'approved').length;
        const pending = currentProperties.filter(item => item.status === 'pending').length;
        const rented = currentProperties.filter(item => item.availability_status === 'rented').length;
        metrics.innerHTML = [
            ['إجمالي العقارات', currentProperties.length],
            ['قيد المراجعة', pending],
            ['منشور / مؤجر', approved + ' / ' + rented],
        ].map(([label, value]) => '<article class="company-metric"><span>' + escapeHtml(label)
            + '</span><strong>' + escapeHtml(value) + '</strong></article>').join('');
        count.textContent = String(currentProperties.length);
        list.innerHTML = currentProperties.length
            ? currentProperties.map(propertyCard).join('')
            : '<div class="company-empty">لم تتم إضافة عقارات لهذه الشركة بعد.</div>';
    } catch (error) {
        list.innerHTML = '<div class="company-empty company-error">' + escapeHtml(
            error instanceof Error ? error.message : 'تعذر تحميل العقارات.',
        ) + '<p>تأكد أن حسابك يملك صلاحية عرض عقارات الشركة.</p></div>';
        metrics.innerHTML = '';
    }
}

async function openCreatePropertyDialog(): Promise<void> {
    if (!activeWorkspace) return;

    try {
        const governoratesResponse = await api<LookupItem[]>('/api/v1/lookups/governorates');
        const governorates = governoratesResponse.data ?? [];
        if (governorates.length === 0) throw new Error('لا توجد محافظات متاحة حاليًا.');

        const initialGovernorate = governorates[0].value;
        const citiesResponse = await api<LookupItem[]>(
            '/api/v1/lookups/cities?governorate=' + encodeURIComponent(initialGovernorate),
        );
        let cities = citiesResponse.data ?? [];
        const options = (items: LookupItem[]) => items.map(item =>
            '<option value="' + escapeHtml(item.value) + '">' + escapeHtml(item.label ?? item.value) + '</option>',
        ).join('');

        const dialog = openDialog('إضافة عقار للشركة',
            '<label>اسم / عنوان العقار<input name="title" minlength="5" maxlength="255" required></label>'
            + '<div class="company-form-grid"><label>الإيجار الشهري بالجنيه<input name="monthly_price" type="number" min="1" step="0.01" required></label>'
            + '<label>مبلغ التأمين بالجنيه<input name="deposit_amount" type="number" min="0.01" step="0.01"></label></div>'
            + '<div class="company-form-grid"><label>عدد الغرف<input name="rooms_count" type="number" min="0" max="100" required></label>'
            + '<label>عدد الحمامات<input name="bathrooms_count" type="number" min="0" max="100" required></label></div>'
            + '<label>نوع العقار<select name="property_type"><option value="tenant">سكن عادي</option><option value="student">سكن طلاب</option></select></label>'
            + '<div id="company-tenant-fields" class="company-form-grid"><label>حالة التكييف<select name="air_conditioning" required><option value="">اختر حالة التكييف</option><option value="normal">عادية بدون تكييف</option><option value="air_conditioned">مكيفة</option></select></label></div>'
            + '<div id="company-student-fields" class="company-form-grid" hidden><label>السعة (عدد الأفراد)<input name="capacity" type="number" min="1" max="100"></label>'
            + '<label>نوع السكن الطلابي<select name="housing_type"><option value="boys">طلاب</option><option value="girls">طالبات</option></select></label></div>'
            + '<div class="company-form-grid"><label>المحافظة<select name="governorate">' + options(governorates) + '</select></label>'
            + '<label>المدينة<select name="city">' + options(cities) + '</select></label></div>'
            + '<label>المنطقة / الحي<input name="district" maxlength="255" required></label>'
            + '<div class="company-form-grid"><label>خط العرض Latitude<input name="latitude" type="number" step="any" min="-90" max="90" required></label>'
            + '<label>خط الطول Longitude<input name="longitude" type="number" step="any" min="-180" max="180" required></label></div>'
            + '<label>تفاصيل التأمين (اختياري)<input name="deposit_terms" maxlength="2000"></label>',
            'حفظ العقار');

        const form = dialog.querySelector<HTMLFormElement>('form');
        const error = dialog.querySelector<HTMLElement>('.company-dialog-error');
        const submit = dialog.querySelector<HTMLButtonElement>('button[type="submit"]');
        const governorate = form?.querySelector<HTMLSelectElement>('[name="governorate"]');
        const city = form?.querySelector<HTMLSelectElement>('[name="city"]');
        const propertyType = form?.querySelector<HTMLSelectElement>('[name="property_type"]');
        const studentFields = form?.querySelector<HTMLElement>('#company-student-fields');
        const tenantFields = form?.querySelector<HTMLElement>('#company-tenant-fields');
        const airConditioning = form?.querySelector<HTMLSelectElement>('[name="air_conditioning"]');
        const monthlyPrice = form?.querySelector<HTMLInputElement>('[name="monthly_price"]');

        governorate?.addEventListener('change', async () => {
            if (!governorate || !city) return;
            city.innerHTML = '<option value="">جارٍ تحميل المدن...</option>';
            try {
                const result = await api<LookupItem[]>(
                    '/api/v1/lookups/cities?governorate=' + encodeURIComponent(governorate.value),
                );
                cities = result.data ?? [];
                city.innerHTML = options(cities);
            } catch (exception) {
                city.innerHTML = '<option value="">تعذر تحميل المدن</option>';
            }
        });

        const syncPropertyTypeFields = (): void => {
            if (!propertyType) return;
            const isStudent = propertyType.value === 'student';
            if (studentFields) studentFields.hidden = !isStudent;
            if (tenantFields) tenantFields.hidden = isStudent;
            if (airConditioning) {
                airConditioning.required = !isStudent;
                airConditioning.disabled = isStudent;
            }
            if (monthlyPrice) monthlyPrice.required = !isStudent;
        };
        syncPropertyTypeFields();
        propertyType?.addEventListener('change', syncPropertyTypeFields);

        form?.addEventListener('submit', async event => {
            event.preventDefault();
            if (!form || !error || !submit || !activeWorkspace || submit.disabled) return;
            const values = new FormData(form);
            const type = String(values.get('property_type') ?? 'tenant');
            const monthlyPriceValue = String(values.get('monthly_price') ?? '').trim();
            const payload: Record<string, unknown> = {
                title: String(values.get('title') ?? '').trim(),
                monthly_price: monthlyPriceValue === '' ? null : Number(monthlyPriceValue),
                rooms_count: Number(values.get('rooms_count')),
                bathrooms_count: Number(values.get('bathrooms_count')),
                property_type: type,
                governorate: String(values.get('governorate') ?? ''),
                city: String(values.get('city') ?? ''),
                district: String(values.get('district') ?? '').trim(),
                latitude: Number(values.get('latitude')),
                longitude: Number(values.get('longitude')),
            };
            const depositAmount = Number(values.get('deposit_amount') ?? 0);
            const depositTerms = String(values.get('deposit_terms') ?? '').trim();
            if (depositAmount > 0 || depositTerms !== '') {
                payload.deposit = {
                    ...(depositAmount > 0 ? { amount: depositAmount } : {}),
                    terms: depositTerms || null,
                };
            }
            if (type === 'student') {
                payload.capacity = Number(values.get('capacity'));
                payload.housing_type = String(values.get('housing_type') ?? 'boys');
            } else {
                payload.air_conditioning = String(values.get('air_conditioning') ?? '');
            }

            submit.disabled = true;
            submit.textContent = 'جارٍ حفظ العقار...';
            error.hidden = true;
            try {
                await api(
                    '/api/v1/company/workspaces/' + encodeURIComponent(activeWorkspace.slug) + '/properties',
                    { method: 'POST', body: JSON.stringify(payload) },
                );
                dialog.close();
                showNotice('تم إنشاء العقار كمسودة. راجعه ثم أرسله لمراجعة RENTO.');
                await loadProperties();
            } catch (exception) {
                error.textContent = exception instanceof Error ? exception.message : 'تعذر إنشاء العقار.';
                error.hidden = false;
                submit.disabled = false;
                submit.textContent = 'حفظ العقار';
            }
        });
    } catch (error) {
        showNotice(error instanceof Error ? error.message : 'تعذر تحميل قوائم المحافظات والمدن.', true);
    }
}


function companyPropertyEndpoint(propertyId: number, suffix = ''): string {
    if (!activeWorkspace) throw new Error('لا توجد مساحة عمل نشطة.');
    return '/api/v1/company/workspaces/' + encodeURIComponent(activeWorkspace.slug)
        + '/properties/' + propertyId + suffix;
}

async function openEditCompanyPropertyDialog(property: CompanyProperty): Promise<void> {
    if (!activeWorkspace || !canWorkspacePermission('company.properties.update')) return;

    const dialog = openDialog('تعديل بيانات العقار',
        '<label>اسم / عنوان العقار<input name="title" minlength="5" maxlength="255" required value="' + escapeHtml(property.title) + '"></label>'
        + '<div class="company-form-grid"><label>الإيجار الشهري بالجنيه<input name="monthly_price" type="number" min="1" step="0.01" ' + (property.property_type === 'tenant' ? 'required ' : '') + 'value="' + escapeHtml(property.monthly_price ?? '') + '"></label>'
        + '<label>مبلغ التأمين بالجنيه<input name="deposit_amount" type="number" min="0.01" step="0.01" value="' + escapeHtml(property.deposit?.amount ?? '') + '"></label></div>'
        + '<div class="company-form-grid"><label>عدد الغرف<input name="rooms_count" type="number" min="0" max="100" required value="' + escapeHtml(property.rooms_count) + '"></label>'
        + '<label>عدد الحمامات<input name="bathrooms_count" type="number" min="0" max="100" required value="' + escapeHtml(property.bathrooms_count) + '"></label></div>'
        + '<label>المنطقة / الحي<input name="district" maxlength="255" required value="' + escapeHtml(property.district) + '"></label>'
        + (property.property_type === 'tenant'
            ? '<label>حالة التكييف<select name="air_conditioning" required><option value="">اختر حالة التكييف</option><option value="normal" ' + (property.air_conditioning === 'normal' ? 'selected' : '') + '>عادية بدون تكييف</option><option value="air_conditioned" ' + (property.air_conditioning === 'air_conditioned' ? 'selected' : '') + '>مكيفة</option></select></label>'
            : '')
        + '<label>تفاصيل التأمين (اختياري)<input name="deposit_terms" maxlength="2000" value="' + escapeHtml(property.deposit?.terms ?? '') + '"></label>'
        + '<label>ملاحظات<textarea name="notes" rows="3" maxlength="5000">' + escapeHtml(property.notes ?? '') + '</textarea></label>',
        'حفظ التعديلات');

    const form = dialog.querySelector<HTMLFormElement>('form');
    const error = dialog.querySelector<HTMLElement>('.company-dialog-error');
    const submit = dialog.querySelector<HTMLButtonElement>('button[type="submit"]');
    form?.addEventListener('submit', async event => {
        event.preventDefault();
        if (!form || !error || !submit || submit.disabled) return;
        const values = new FormData(form);
        const monthlyPriceValue = String(values.get('monthly_price') ?? '').trim();
        const depositAmount = Number(values.get('deposit_amount') ?? 0);
        const depositTerms = String(values.get('deposit_terms') ?? '').trim();
        const payload: Record<string, unknown> = {
            title: String(values.get('title') ?? '').trim(),
            monthly_price: monthlyPriceValue === '' ? null : Number(monthlyPriceValue),
            rooms_count: Number(values.get('rooms_count')),
            bathrooms_count: Number(values.get('bathrooms_count')),
            district: String(values.get('district') ?? '').trim(),
            notes: String(values.get('notes') ?? '').trim() || null,
            ...(property.property_type === 'tenant'
                ? { air_conditioning: String(values.get('air_conditioning') ?? '') }
                : {}),
        };
        if (depositAmount > 0 || depositTerms !== '') {
            payload.deposit = {
                ...(depositAmount > 0 ? { amount: depositAmount } : {}),
                terms: depositTerms || null,
            };
        }

        submit.disabled = true;
        submit.textContent = 'جارٍ حفظ التعديلات...';
        error.hidden = true;
        try {
            await api(companyPropertyEndpoint(property.id), {
                method: 'PATCH',
                body: JSON.stringify(payload),
            });
            dialog.close();
            showNotice('تم تحديث العقار. إذا كان منشورًا فسيعود لمراجعة RENTO.');
            await loadProperties();
        } catch (exception) {
            error.textContent = exception instanceof Error ? exception.message : 'تعذر تحديث العقار.';
            error.hidden = false;
            submit.disabled = false;
            submit.textContent = 'حفظ التعديلات';
        }
    });
}

async function loadCompanyPhotoPreview(url: string): Promise<string | null> {
    const token = sessionStorage.getItem(tokenKey);
    if (!token) return null;
    try {
        const response = await fetch(new URL(url, window.location.origin), {
            headers: { Accept: 'image/*', Authorization: 'Bearer ' + token },
            credentials: 'omit',
            cache: 'no-store',
        });
        if (!response.ok) return null;
        return URL.createObjectURL(await response.blob());
    } catch {
        return null;
    }
}

async function openCompanyPropertyPhotosDialog(propertyId: number): Promise<void> {
    if (!activeWorkspace || !canWorkspacePermission('company.properties.update')) return;
    try {
        const response = await api<{ company: { id: number; name: string; slug: string }; property: CompanyProperty }>(
            companyPropertyEndpoint(propertyId),
        );
        const property = response.data.property;
        const photos = property.photos ?? [];
        const photoRows = photos.length
            ? photos.map(photo =>
                '<article class="company-photo-item" data-company-photo-item="' + photo.id + '">'
                + '<div class="company-photo-preview"><span>جارٍ تحميل الصورة...</span></div>'
                + '<div class="company-photo-meta"><strong>' + escapeHtml(photo.category) + '</strong>'
                + '<small>' + (photo.is_cover ? 'الصورة الرئيسية' : 'صورة رقم ' + escapeHtml(photo.sort_order + 1)) + '</small></div>'
                + '<button type="button" class="company-button company-button-quiet" data-company-photo-delete="' + photo.id + '">حذف الصورة</button>'
                + '</article>'
            ).join('')
            : '<div class="company-empty">لا توجد صور مضافة لهذا العقار حتى الآن.</div>';

        const dialog = openDialog('صور ' + property.title,
            '<p class="company-dialog-intro">يمكنك إدارة صور الغرف والمطبخ والحمامات. يجب رفع 6 صور على الأقل في كل عملية رفع، وبحد أقصى 30 صورة للعقار.</p>'
            + '<div class="company-photo-grid">' + photoRows + '</div>'
            + '<div class="company-photo-upload"><label>تصنيف الصور<select name="category">'
            + '<option value="main">صور رئيسية</option><option value="bedroom">غرف النوم</option>'
            + '<option value="bathroom">الحمامات</option><option value="kitchen">المطبخ</option>'
            + '<option value="elevator">المصعد</option><option value="other">أخرى</option></select></label>'
            + '<label>اختيار الصور (6 إلى 30)<input name="photos" type="file" accept="image/jpeg,image/png,image/webp" multiple required></label>'
            + '<p class="company-inline-note">الحد الأقصى 5 ميجابايت للصورة الواحدة.</p></div>',
            'رفع الصور');

        const objectUrls: string[] = [];
        dialog.addEventListener('close', () => objectUrls.forEach(url => URL.revokeObjectURL(url)));
        for (const photo of photos) {
            const preview = dialog.querySelector<HTMLElement>('[data-company-photo-item="' + photo.id + '"] .company-photo-preview');
            if (!preview) continue;
            const objectUrl = await loadCompanyPhotoPreview(photo.url);
            if (objectUrl) {
                objectUrls.push(objectUrl);
                preview.innerHTML = '<img src="' + objectUrl + '" alt="' + escapeHtml(photo.category) + '">';
            } else {
                preview.textContent = 'تعذر تحميل الصورة';
            }
        }

        dialog.addEventListener('click', async event => {
            const target = event.target;
            if (!(target instanceof HTMLElement)) return;
            const deleteButton = target.closest<HTMLButtonElement>('[data-company-photo-delete]');
            const photoId = Number(deleteButton?.dataset.companyPhotoDelete);
            if (!photoId || !window.confirm('حذف هذه الصورة من العقار؟')) return;
            if (deleteButton) {
                deleteButton.disabled = true;
                deleteButton.textContent = 'جارٍ الحذف...';
            }
            try {
                await api(companyPropertyEndpoint(propertyId, '/photos/' + photoId), { method: 'DELETE' });
                dialog.querySelector('[data-company-photo-item="' + photoId + '"]')?.remove();
                showNotice('تم حذف الصورة وإعاد العقار للمراجعة إذا كان منشورًا.');
                await loadProperties();
            } catch (exception) {
                showNotice(exception instanceof Error ? exception.message : 'تعذر حذف الصورة.', true);
                if (deleteButton) {
                    deleteButton.disabled = false;
                    deleteButton.textContent = 'حذف الصورة';
                }
            }
        });

        const form = dialog.querySelector<HTMLFormElement>('form');
        const error = dialog.querySelector<HTMLElement>('.company-dialog-error');
        const submit = dialog.querySelector<HTMLButtonElement>('button[type="submit"]');
        form?.addEventListener('submit', async event => {
            event.preventDefault();
            if (!form || !error || !submit || submit.disabled) return;
            const values = new FormData(form);
            const files = values.getAll('photos').filter((item): item is File => item instanceof File && item.size > 0);
            if (files.length < 6 || files.length > 30) {
                error.textContent = 'اختر من 6 إلى 30 صورة في عملية الرفع الواحدة.';
                error.hidden = false;
                return;
            }
            const payload = new FormData();
            payload.set('category', String(values.get('category') ?? 'other'));
            files.forEach(file => payload.append('photos', file, file.name));
            submit.disabled = true;
            submit.textContent = 'جارٍ رفع الصور...';
            error.hidden = true;
            try {
                await api(companyPropertyEndpoint(propertyId, '/photos'), {
                    method: 'POST',
                    body: payload,
                });
                dialog.close();
                showNotice('تم رفع الصور بنجاح. إذا كان العقار منشورًا فسيعود لمراجعة RENTO.');
                await loadProperties();
            } catch (exception) {
                error.textContent = exception instanceof Error ? exception.message : 'تعذر رفع الصور.';
                error.hidden = false;
                submit.disabled = false;
                submit.textContent = 'رفع الصور';
            }
        });
    } catch (exception) {
        showNotice(exception instanceof Error ? exception.message : 'تعذر تحميل صور العقار.', true);
    }
}

async function changeCompanyPropertyAvailability(propertyId: number, nextStatus: 'available' | 'rented'): Promise<void> {
    if (!canWorkspacePermission('company.properties.update')) return;
    const message = nextStatus === 'rented' ? 'تحديد العقار كمؤجر؟' : 'إعادة إتاحة العقار للعملاء؟';
    if (!window.confirm(message)) return;
    try {
        await api(companyPropertyEndpoint(propertyId, '/availability'), {
            method: 'PATCH',
            body: JSON.stringify({ availability_status: nextStatus }),
        });
        showNotice(nextStatus === 'rented' ? 'تم تحديد العقار كمؤجر.' : 'تمت إعادة إتاحة العقار.');
        await loadProperties();
    } catch (exception) {
        showNotice(exception instanceof Error ? exception.message : 'تعذر تغيير حالة العقار.', true);
    }
}

async function archiveCompanyProperty(propertyId: number): Promise<void> {
    if (!canWorkspacePermission('company.properties.delete')) return;
    if (!window.confirm('أرشفة هذا العقار؟ لن يظهر للعملاء بعد الأرشفة.')) return;
    try {
        await api(companyPropertyEndpoint(propertyId), { method: 'DELETE' });
        showNotice('تمت أرشفة العقار.');
        await loadProperties();
    } catch (exception) {
        showNotice(exception instanceof Error ? exception.message : 'تعذر أرشفة العقار.', true);
    }
}

async function submitCompanyProperty(propertyId: number): Promise<void> {
    if (!activeWorkspace) return;
    if (!window.confirm('إرسال هذا العقار لمراجعة إدارة RENTO؟')) return;
    try {
        await api(
            '/api/v1/company/workspaces/' + encodeURIComponent(activeWorkspace.slug)
                + '/properties/' + propertyId + '/submit',
            { method: 'POST' },
        );
        showNotice('تم إرسال العقار للمراجعة.');
        await loadProperties();
    } catch (error) {
        showNotice(error instanceof Error ? error.message : 'تعذر إرسال العقار للمراجعة.', true);
    }
}

function bookingStatusLabel(status: CompanyBooking['status']): string {
    return ({
        pending: 'بانتظار الرد',
        approved: 'مقبول',
        rejected: 'مرفوض',
        cancelled: 'ملغي',
    })[status];
}

function bookingCard(booking: CompanyBooking): string {
    const tenant = booking.tenant;
    const property = booking.property;
    return '<article class="company-record-card"><div class="company-record-main"><div class="company-record-avatar">⌂</div>'
        + '<div class="company-record-copy"><strong>' + escapeHtml(tenant?.full_name ?? 'مستخدم') + '</strong>'
        + '<span>' + escapeHtml(tenant?.phone ?? (endpointCapabilities.bookings_view_tenant_contact
            ? 'لا يوجد رقم هاتف مسجل' : 'بيانات التواصل غير متاحة')) + '</span><small>'
        + escapeHtml((property?.title ?? 'عقار') + ' · ' + (property?.code ?? '')) + '</small></div>'
        + '<span class="company-badge ' + (booking.status === 'approved' ? 'company-badge-success' : 'company-badge-muted') + '">'
        + escapeHtml(bookingStatusLabel(booking.status)) + '</span></div>'
        + '<div class="company-record-meta"><span>' + escapeHtml(tenant?.governorate ?? 'المحافظة غير مسجلة') + '</span>'
        + '<span>' + escapeHtml(tenant?.college ?? (tenant?.role === 'student' ? 'الكلية غير مسجلة' : 'مستأجر')) + '</span></div>'
        + (booking.notes ? '<p class="company-record-note">' + escapeHtml(booking.notes) + '</p>' : '')
        + (booking.status === 'approved' && canWorkspacePermission('company.bookings.respond')
            ? '<div class="company-record-actions"><button type="button" class="company-button company-button-secondary" data-company-rental-proposal="' + booking.id + '">إنشاء مقترح إيجار</button></div>'
            : '')
        + (booking.status === 'pending' && canWorkspacePermission('company.bookings.respond')
            ? '<div class="company-record-actions"><button type="button" class="company-button company-button-primary" data-booking-action="approve" data-booking-id="'
                + booking.id + '">قبول الطلب</button><button type="button" class="company-button company-button-secondary" data-booking-action="reject" data-booking-id="'
                + booking.id + '">رفض الطلب</button></div>'
            : '') + '</article>';
}

async function loadBookings(): Promise<void> {
    if (!activeWorkspace) return;
    const list = root.querySelector<HTMLElement>('#company-bookings-list');
    const metrics = root.querySelector<HTMLElement>('#company-bookings-metrics');
    const count = root.querySelector<HTMLElement>('#bookings-count');
    if (!list || !metrics || !count) return;
    list.innerHTML = '<div class="company-loading">جارٍ تحميل الحجوزات...</div>';

    try {
        const response = await api<CompanyBooking[]>(
            '/api/v1/company/workspaces/' + encodeURIComponent(activeWorkspace.slug) + '/bookings',
        );
        endpointCapabilities = { ...endpointCapabilities, ...(response.capabilities ?? {}) };
        currentBookings = response.data ?? [];
        const pending = currentBookings.filter(item => item.status === 'pending').length;
        const approved = currentBookings.filter(item => item.status === 'approved').length;
        const rejected = currentBookings.filter(item => item.status === 'rejected').length;
        metrics.innerHTML = [
            ['إجمالي الطلبات', currentBookings.length],
            ['بانتظار الرد', pending],
            ['مقبول / مرفوض', approved + ' / ' + rejected],
        ].map(([label, value]) => '<article class="company-metric"><span>' + escapeHtml(label)
            + '</span><strong>' + escapeHtml(value) + '</strong></article>').join('');
        count.textContent = String(currentBookings.length);
        list.innerHTML = currentBookings.length
            ? currentBookings.map(bookingCard).join('')
            : '<div class="company-empty">لا توجد طلبات حجز لهذه الشركة حتى الآن.</div>';
    } catch (error) {
        list.innerHTML = '<div class="company-empty company-error">' + escapeHtml(
            error instanceof Error ? error.message : 'تعذر تحميل الحجوزات.',
        ) + '<p>تأكد أن حسابك يملك صلاحية عرض حجوزات الشركة.</p></div>';
        metrics.innerHTML = '';
    }
}

async function respondToCompanyBooking(bookingId: number, action: 'approve' | 'reject'): Promise<void> {
    if (!activeWorkspace) return;
    const confirmation = action === 'approve' ? 'قبول طلب الحجز؟' : 'رفض طلب الحجز؟';
    if (!window.confirm(confirmation)) return;
    try {
        await api(
            '/api/v1/company/workspaces/' + encodeURIComponent(activeWorkspace.slug)
                + '/bookings/' + bookingId + '/' + action,
            { method: 'PATCH', body: JSON.stringify({}) },
        );
        showNotice(action === 'approve' ? 'تم قبول طلب الحجز وإخطار العميل.' : 'تم رفض طلب الحجز وإخطار العميل.');
        await loadBookings();
    } catch (error) {
        showNotice(error instanceof Error ? error.message : 'تعذر تحديث طلب الحجز.', true);
    }
}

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
