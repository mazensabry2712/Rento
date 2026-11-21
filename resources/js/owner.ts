import '../css/app.css';
import '../css/owner.css';

type ApiEnvelope<T = any> = {
    success: boolean;
    message?: string;
    code?: string;
    data: T;
    meta?: { current_page?: number; last_page?: number; total?: number };
};

interface OwnerUser {
    id: number;
    full_name: string;
    email: string;
    role: 'owner' | 'broker';
    phone?: string | null;
}

interface PropertyItem {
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
    capacity?: number | null;
    housing_type?: string | null;
    is_hidden?: boolean;
    views_count?: number;
    available_spots?: number;
    cancellation_reason?: string | null;
    governorate?: string;
    city?: string;
    district: string;
    notes?: string | null;
    photos?: Array<{ id: number; category: string; url: string; is_cover: boolean }>;
}

interface RoomItem {
    id: number;
    room_number: number;
    name: string;
    monthly_price: number;
    pricing_unit: 'bed' | 'room';
    beds_count: number;
    whole_room: { base_price: number; discount_percent: number; discount_amount: number; final_price: number };
    deposit: { per_bed_amount: number | null; currency: string; terms: string | null; is_configured: boolean };
    beds: Array<{ id: number; bed_number: number; status: string; is_available: boolean }>;
    available_beds: number;
    reserved_beds: number;
    occupied_beds: number;
    has_ac: boolean;
    has_window: boolean;
    has_balcony: boolean;
    has_fan: boolean;
    has_private_bathroom: boolean;
    has_desk: boolean;
    has_wardrobe: boolean;
    is_active: boolean;
    notes: string | null;
}

interface BookingItem {
    id: number;
    status: string;
    booking_mode?: string | null;
    beds?: Array<{ id: number; bed_number: number }>;
    room?: { id: number; room_number: number; name: string; pricing_unit: string; monthly_price: number; beds_count: number } | null;
    rent?: Record<string, any>;
    notes: string | null;
    created_at: string;
    tenant: {
        id: number;
        full_name: string;
        phone: string | null;
        secondary_phone: string | null;
        role: string;
        gender: string | null;
        religion?: string | null;
        governorate?: string | null;
        college?: string | null;
        university?: string | null;
        academic_year?: string | null;
    } | null;
    property: { id: number; title: string; code: string; governorate?: string; city?: string; deposit?: { amount: number | null } } | null;
}

interface RentalItem {
    id: number;
    booking_id: number;
    status: string;
    starts_on: string;
    ends_on: string | null;
    rent?: Record<string, any>;
    deposit?: Record<string, any>;
    notes?: string | null;
    property: { id: number; title: string; code: string; district?: string } | null;
    room?: { id: number; name: string; beds_count: number } | null;
    tenant: { id: number; full_name: string; role: string } | null;
    handovers: HandoverItem[];
}

interface HandoverItem {
    id: number;
    type: 'check-in' | 'check-out';
    status: string;
    recorded_at: string;
    checklist: Record<string, any>;
    notes: string | null;
    dispute_reason?: string | null;
    submitted_by?: { id: number; full_name: string; role?: string } | null;
    attachments?: Array<{ id: number; name: string; mime_type: string; size_bytes: number }>;
}

interface ViewingSlot {
    id: number;
    property_id: number;
    starts_at: string;
    ends_at: string;
    status: string;
    is_available: boolean;
    active_appointments_count?: number;
    pending_reschedules_count?: number;
}

interface ViewingAppointment {
    id: number;
    property: { id: number; title: string; code: string; district?: string } | null;
    slot: ViewingSlot;
    requester: { id: number; full_name: string; role: string; governorate?: string } | null;
    status: string;
    notes: string | null;
    reschedule_requests?: Array<{ id: number; status: string; requested_slot?: { starts_at: string; ends_at: string } }>;
}

interface EnvelopePropertyList {
    data?: PropertyItem[];
    statistics?: Record<string, number>;
    filter_counts?: Record<string, number>;
}

interface LookupItem {
    value: string;
    label?: string;
}

const tokenKey = 'rento_owner_dashboard_token';
const root = (() => {
    const element = document.querySelector<HTMLElement>('#owner-app');
    if (!element) throw new Error('Owner dashboard root not found.');
    return element;
})();

let currentUser: OwnerUser | null = null;
let currentPage: 'dashboard' | 'properties' | 'rooms' | 'bookings' | 'viewings' | 'rentals' = 'dashboard';
let propertyFilter = 'all';
let properties: PropertyItem[] = [];
let rooms: RoomItem[] = [];
let bookings: BookingItem[] = [];
let rentals: RentalItem[] = [];
let viewingSlots: ViewingSlot[] = [];
let viewingAppointments: ViewingAppointment[] = [];
let selectedPropertyId: number | null = null;

function basePath(path: string): string {
    return path.startsWith('/') ? path : '/' + path;
}

function escapeHtml(value: unknown): string {
    return String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    })[char] ?? char);
}

function token(): string | null {
    return sessionStorage.getItem(tokenKey);
}

async function api<T = any>(path: string, options: RequestInit = {}): Promise<ApiEnvelope<T>> {
    const headers = new Headers(options.headers);
    headers.set('Accept', 'application/json');
    const bearer = token();
    if (bearer) headers.set('Authorization', 'Bearer ' + bearer);
    if (options.body && !(options.body instanceof FormData) && !headers.has('Content-Type')) {
        headers.set('Content-Type', 'application/json');
    }

    const response = await fetch('/api/v1' + basePath(path), {
        ...options,
        headers,
        credentials: 'omit',
        cache: 'no-store',
    });
    const payload = await response.json().catch(() => null) as ApiEnvelope<T> | null;
    if (!response.ok || payload === null) {
        const validation = (payload as any)?.errors
            ? Object.values((payload as any).errors).flat()[0] : undefined;
        const message = validation ?? payload?.message ?? 'تعذر تنفيذ الطلب.';
        if (response.status === 401 && token()) {
            sessionStorage.removeItem(tokenKey);
            renderLogin('انتهت الجلسة. سجّل الدخول مرة أخرى.');
        }
        throw new Error(String(message));
    }
    return payload;
}

function records<T>(response: ApiEnvelope<any>): T[] {
    if (Array.isArray(response.data)) return response.data as T[];
    if (Array.isArray(response.data?.data)) return response.data.data as T[];
    return [];
}

function total(response: ApiEnvelope<any>, fallback: number): number {
    return Number(response.meta?.total ?? response.data?.meta?.total ?? fallback);
}

function money(value: unknown): string {
    const amount = Number(value);
    return Number.isFinite(amount)
        ? new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP', maximumFractionDigits: 0 }).format(amount)
        : '—';
}

function dateTime(value: unknown): string {
    if (!value) return '—';
    const parsed = new Date(String(value));
    if (Number.isNaN(parsed.getTime())) return '—';
    return new Intl.DateTimeFormat('ar-EG', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Africa/Cairo' }).format(parsed);
}

function statusLabel(value: string): string {
    const labels: Record<string, string> = {
        pending: 'قيد المراجعة', approved: 'معتمد', cancelled: 'مرفوض / ملغي', rejected: 'مرفوض',
        available: 'متاح', rented: 'مؤجر', pending_confirmation: 'بانتظار تأكيد المستأجر',
        confirmed: 'مؤكد', active: 'إيجار نشط', completed: 'مكتمل', declined: 'مرفوض',
        open: 'مفتوح', closed: 'مغلق', disputed: 'عليه اعتراض',
    };
    return labels[value] ?? value;
}

function badge(value: string): string {
    const tone = ['approved', 'available', 'confirmed', 'active', 'completed', 'open'].includes(value)
        ? 'owner-badge-success'
        : ['pending', 'pending_confirmation', 'disputed'].includes(value) ? 'owner-badge-warning' : 'owner-badge-muted';
    return '<span class="owner-badge ' + tone + '">' + escapeHtml(statusLabel(value)) + '</span>';
}

function metric(label: string, value: unknown, note = ''): string {
    return '<article class="owner-metric"><span>' + escapeHtml(label) + '</span><strong>' + escapeHtml(value) + '</strong>'
        + (note ? '<small>' + escapeHtml(note) + '</small>' : '') + '</article>';
}

function toast(message: string, bad = false): void {
    if (!root) return;
    let element = root.querySelector<HTMLElement>('.owner-toast');
    if (!element) {
        element = document.createElement('div');
        element.className = 'owner-toast';
        root.append(element);
    }
    element.textContent = message;
    element.classList.toggle('is-error', bad);
    element.hidden = false;
    window.setTimeout(() => { if (element) element.hidden = true; }, 3500);
}

function renderLogin(message = ''): void {
    if (!root) return;
    root.className = 'owner-app owner-login-view';
    root.innerHTML = '<main class="owner-login-shell"><section class="owner-login-card">'
        + '<a class="owner-brand" href="/owner"><span class="owner-brand-mark">R</span><span><strong>RENTO</strong><small>لوحة المالك</small></span></a>'
        + '<p class="owner-eyebrow">RENTO / OWNER</p><h1>إدارة عقاراتك من مكان واحد</h1>'
        + '<p class="owner-muted">سجّل الدخول لمتابعة العقارات والحجوزات والغرف والإيجارات.</p>'
        + '<form id="owner-login-form" class="owner-form"><label>البريد الإلكتروني<input name="email" type="email" autocomplete="username" required></label>'
        + '<label>كلمة المرور<input name="password" type="password" autocomplete="current-password" required></label>'
        + '<label class="owner-check"><input name="remember_me" type="checkbox" checked> تذكرني لمدة أطول</label>'
        + '<p id="owner-login-error" class="owner-error" ' + (message ? '' : 'hidden') + '>' + escapeHtml(message) + '</p>'
        + '<button class="owner-button owner-button-primary" type="submit">تسجيل الدخول</button></form>'
        + '<p class="owner-muted owner-login-footnote">هذه اللوحة مخصصة لحسابات المالك والسمسار المعتمدة.</p>'
        + '</section></main>';

    const form = root.querySelector<HTMLFormElement>('#owner-login-form');
    form?.addEventListener('submit', async event => {
        event.preventDefault();
        if (!form) return;
        const values = new FormData(form);
        const email = String(values.get('email') ?? '').trim();
        const password = String(values.get('password') ?? '');
        const rememberMe = values.get('remember_me') === 'on';
        const button = form.querySelector<HTMLButtonElement>('button[type="submit"]');
        const error = root.querySelector<HTMLElement>('#owner-login-error');
        if (button) { button.disabled = true; button.textContent = 'جارٍ تسجيل الدخول...'; }
        if (error) error.hidden = true;
        try {
            const response = await api<{ user: OwnerUser; token: string }>('/auth/login', {
                method: 'POST',
                body: JSON.stringify({
                    email,
                    password,
                    remember_me: rememberMe,
                    device_name: 'RENTO Owner Web Dashboard',
                }),
            });
            if (!response.data?.token || !response.data?.user) throw new Error('لم يتم إنشاء جلسة صالحة.');
            if (!['owner', 'broker'].includes(response.data.user.role)) {
                throw new Error('هذا الحساب ليس حساب مالك أو سمسار.');
            }
            sessionStorage.setItem(tokenKey, response.data.token);
            currentUser = response.data.user;
            window.history.replaceState(null, '', '/owner');
            await boot();
        } catch (exception) {
            if (error) { error.textContent = exception instanceof Error ? exception.message : 'تعذر تسجيل الدخول.'; error.hidden = false; }
            if (button) { button.disabled = false; button.textContent = 'تسجيل الدخول'; }
        }
    });
}

function renderLayout(): void {
    if (!root || !currentUser) return;
    root.className = 'owner-app owner-dashboard-view';
    const pages: Array<[typeof currentPage, string]> = [
        ['dashboard', 'الرئيسية'],
        ['properties', 'عقاراتي'],
        ['rooms', 'الغرف والأسِرّة'],
        ['bookings', 'الحجوزات'],
        ['viewings', 'المعاينات'],
        ['rentals', 'دورة الإيجار'],
    ];
    root.innerHTML = '<div class="owner-shell"><aside class="owner-sidebar">'
        + '<a class="owner-brand" href="/owner"><span class="owner-brand-mark">R</span><span><strong>RENTO</strong><small>لوحة المالك</small></span></a>'
        + '<div class="owner-account"><strong>' + escapeHtml(currentUser.full_name) + '</strong><small>'
        + (currentUser.role === 'broker' ? 'سمسار' : 'مالك عقار') + '</small></div>'
        + '<nav class="owner-navigation">' + pages.map(([page, label]) =>
            '<button type="button" data-owner-page="' + page + '" class="' + (page === currentPage ? 'active' : '') + '">' + label + '</button>',
        ).join('') + '</nav>'
        + '<div class="owner-sidebar-bottom"><button type="button" class="owner-text-button" data-owner-action="logout">تسجيل الخروج</button></div>'
        + '</aside><main class="owner-main"><header class="owner-topbar"><div class="owner-topbar-leading">'
        + '<button type="button" class="owner-mobile-menu" data-owner-action="toggle-menu">☰</button>'
        + '<div><p class="owner-eyebrow">RENTO / OWNER PORTAL</p><h1>' + escapeHtml(currentUser.full_name) + '</h1></div></div>'
        + '<span class="owner-date">' + escapeHtml(new Intl.DateTimeFormat('ar-EG', { dateStyle: 'full', timeZone: 'Africa/Cairo' }).format(new Date())) + '</span></header>'
        + '<div id="owner-notice" class="owner-notice" role="status" hidden></div>'
        + '<section id="owner-content" class="owner-content"><div class="owner-loading">جارٍ تحميل لوحة التحكم...</div></section>'
        + '<footer class="owner-footer"><span>RENTO</span><span>إدارة العقارات والإيجارات</span></footer></main></div>';
}

async function loadDashboard(): Promise<void> {
    const target = root.querySelector<HTMLElement>('#owner-content');
    if (!target) return;
    target.innerHTML = '<div class="owner-loading">جارٍ تحميل الإحصائيات...</div>';
    try {
        const [summaryResponse, propertiesResponse, pendingResponse, rentalsResponse] = await Promise.all([
            api<any>('/owner/dashboard'),
            api<PropertyItem[]>('/owner/dashboard/properties?per_page=10'),
            api<BookingItem[]>('/owner/bookings?status=pending'),
            api<RentalItem[]>('/owner/rentals?status=active'),
        ]);
        const summary = summaryResponse.data?.statistics ?? {};
        const counts = summaryResponse.data?.filter_counts ?? {};
        properties = records<PropertyItem>(propertiesResponse);
        const pendingBookings = records<BookingItem>(pendingResponse);
        const activeRentals = records<RentalItem>(rentalsResponse);
        const occupancy = Number(summary.occupancy_percentage ?? 0);

        target.innerHTML = '<div class="owner-welcome"><div><p class="owner-eyebrow">نظرة عامة</p>'
            + '<h2>مساحة إدارة عقاراتك</h2><p>راقب الإشغال والحجوزات وحالة كل عقار.</p></div>'
            + '<div class="owner-heading-actions"><button class="owner-button owner-button-secondary" data-owner-action="refresh">تحديث</button>'
            + '<button class="owner-button owner-button-primary" data-owner-action="create-property">+ إضافة عقار</button></div></div>'
            + '<div class="owner-metrics">'
            + metric('إجمالي العقارات', summary.properties_count ?? total(propertiesResponse, properties.length))
            + metric('طلبات حجز معلقة', summary.pending_booking_requests_count ?? total(pendingResponse, pendingBookings.length))
            + metric('طلاب لديهم حجز معتمد', summary.students_with_approved_bookings_count ?? 0)
            + metric('أماكن مشغولة', (summary.occupied_beds_or_units ?? 0) + ' / ' + (summary.total_beds_or_units ?? 0))
            + '</div><section class="owner-panel owner-occupancy"><div class="owner-panel-heading"><div><h3>نسبة الإشغال</h3>'
            + '<p>تعتمد على الحجوزات المعتمدة التي لم يتم تحرير إشغالها بمحضر تسليم مؤكد.</p></div><strong>'
            + occupancy.toLocaleString('en-US', { maximumFractionDigits: 1 }) + '%</strong></div>'
            + '<div class="owner-progress"><span style="width:' + Math.max(0, Math.min(100, occupancy)) + '%"></span></div></section>'
            + '<section class="owner-panel"><div class="owner-panel-heading"><div><h3>حالة العقارات</h3><p>ملخص حالات الإعلانات التابعة لحسابك.</p></div>'
            + '<button class="owner-text-button" data-owner-page="properties">عرض الكل</button></div>'
            + '<div class="owner-status-counts">' + metric('الكل', counts.all ?? 0) + metric('سكن طلاب', counts.student_housing ?? 0)
            + metric('قيد المراجعة', counts.pending_review ?? 0) + metric('مخفية / مؤجرة', counts.hidden ?? 0)
            + metric('مرفوضة', counts.rejected ?? 0) + '</div></section>'
            + '<div class="owner-dashboard-grid"><section class="owner-panel"><div class="owner-panel-heading"><div><h3>طلبات الحجز الجديدة</h3>'
            + '<p>طلبات تحتاج قرارًا منك.</p></div><button class="owner-text-button" data-owner-page="bookings">إدارة الحجوزات</button></div>'
            + (pendingBookings.length ? pendingBookings.slice(0, 5).map(bookingCard).join('') : '<div class="owner-empty">لا توجد طلبات حجز معلقة.</div>')
            + '</section><section class="owner-panel"><div class="owner-panel-heading"><div><h3>إيجارات نشطة</h3><p>الوحدات التي تم تأكيد استلامها.</p></div>'
            + '<button class="owner-text-button" data-owner-page="rentals">دورة الإيجار</button></div>'
            + (activeRentals.length ? activeRentals.slice(0, 5).map(rentalCard).join('') : '<div class="owner-empty">لا توجد إيجارات نشطة حاليًا.</div>')
            + '</section></div>';
    } catch (error) {
        target.innerHTML = '<div class="owner-empty owner-error">' + escapeHtml(error instanceof Error ? error.message : 'تعذر تحميل لوحة التحكم.') + '</div>';
    }
}

function propertyCard(property: PropertyItem): string {
    const actions = '<div class="owner-card-actions">'
        + '<button class="owner-button owner-button-secondary" data-owner-action="edit-property" data-property-id="' + property.id + '">تعديل البيانات</button>'
        + '<button class="owner-button owner-button-secondary" data-owner-action="open-photos" data-property-id="' + property.id + '">الصور (' + (property.photos?.length ?? 0) + ')</button>'
        + '<button class="owner-button owner-button-secondary" data-owner-action="open-rooms" data-property-id="' + property.id + '">الغرف والأسِرّة</button>'
        + '<button class="owner-button owner-button-secondary" data-owner-action="toggle-visibility" data-property-id="' + property.id + '" data-hidden="' + (property.is_hidden ? '1' : '0') + '">'
        + (property.is_hidden ? 'إظهار الإعلان' : 'إخفاء الإعلان') + '</button>'
        + (property.status === 'pending' && !property.submitted_at
            ? '<button class="owner-button owner-button-primary" data-owner-action="submit-property" data-property-id="' + property.id + '">إرسال للمراجعة</button>' : '')
        + '</div>';
    return '<article class="owner-record-card"><div class="owner-record-main"><div class="owner-record-avatar">⌂</div>'
        + '<div class="owner-record-copy"><strong>' + escapeHtml(property.title) + '</strong><span dir="ltr">' + escapeHtml(property.code) + '</span>'
        + '<small>' + escapeHtml((property.governorate ?? '') + ' · ' + (property.city ?? '') + ' · ' + property.district) + '</small></div>'
        + badge(property.status) + '</div><div class="owner-record-meta"><span>' + money(property.monthly_price) + ' / شهر</span>'
        + '<span>' + property.rooms_count + ' غرف</span>'
        + (property.air_conditioning ? '<span>' + (property.air_conditioning === 'air_conditioned' ? 'مكيفة' : 'عادية') + '</span>' : '')
        + '<span>' + (property.available_spots ?? 0) + ' مكان متاح</span>'
        + '<span>' + (property.views_count ?? 0) + ' مشاهدة</span></div>'
        + (property.cancellation_reason ? '<p class="owner-error">' + escapeHtml(property.cancellation_reason) + '</p>' : '')
        + actions + '</article>';
}

async function loadProperties(filter = propertyFilter): Promise<void> {
    const target = root.querySelector<HTMLElement>('#owner-content');
    if (!target) return;
    propertyFilter = filter;
    target.innerHTML = '<div class="owner-loading">جارٍ تحميل العقارات...</div>';
    try {
        const response = await api<PropertyItem[]>('/owner/dashboard/properties?filter=' + encodeURIComponent(filter) + '&per_page=50');
        properties = records<PropertyItem>(response);
        const choices: Array<[string, string]> = [
            ['all', 'كل العقارات'], ['student_housing', 'سكن الطلاب'], ['hidden', 'المخفية / المؤجرة'],
            ['pending_review', 'قيد المراجعة'], ['rejected', 'المرفوضة'],
        ];
        target.innerHTML = '<div class="owner-page-heading"><div><p class="owner-eyebrow">إعلاناتك</p><h2>عقاراتي</h2>'
            + '<p>إدارة العقارات وحالات النشر والإتاحة.</p></div><div class="owner-heading-actions">'
            + '<button class="owner-button owner-button-secondary" data-owner-action="refresh-properties">تحديث</button>'
            + '<button class="owner-button owner-button-primary" data-owner-action="create-property">+ إضافة عقار</button></div></div>'
            + '<div class="owner-filter-row">' + choices.map(([value, label]) =>
                '<button type="button" class="owner-filter ' + (value === filter ? 'active' : '') + '" data-property-filter="' + value + '">' + label + '</button>',
            ).join('') + '</div>'
            + '<div class="owner-record-list">' + (properties.length
                ? properties.map(propertyCard).join('')
                : '<div class="owner-empty">لا توجد عقارات في هذا التصنيف.</div>') + '</div>';
    } catch (error) {
        target.innerHTML = '<div class="owner-empty owner-error">' + escapeHtml(error instanceof Error ? error.message : 'تعذر تحميل العقارات.') + '</div>';
    }
}

async function editProperty(propertyId: number): Promise<void> {
    const property = properties.find(item => item.id === propertyId);
    if (!property) { toast('العقار غير موجود في القائمة.', true); return; }
    const dialog = openDialog('تعديل بيانات العقار',
        '<label class="owner-field">عنوان العقار<input name="title" minlength="5" maxlength="255" required value="' + escapeHtml(property.title) + '"></label>'
        + '<label class="owner-field">المنطقة / الحي<input name="district" maxlength="255" required value="' + escapeHtml(property.district) + '"></label>'
        + (property.property_type === 'tenant'
            ? '<label class="owner-field">حالة التكييف<select name="air_conditioning" required><option value="">اختر حالة التكييف</option><option value="normal" ' + (property.air_conditioning === 'normal' ? 'selected' : '') + '>عادية بدون تكييف</option><option value="air_conditioned" ' + (property.air_conditioning === 'air_conditioned' ? 'selected' : '') + '>مكيفة</option></select></label>'
            : '')
        + '<label class="owner-field">ملاحظات<textarea name="notes" maxlength="5000">' + escapeHtml(property.notes ?? '') + '</textarea></label>',
        'حفظ التعديلات');
    dialog.querySelector<HTMLFormElement>('form')?.addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget as HTMLFormElement;
        if (!form.reportValidity()) return;
        const values = new FormData(form);
        try {
            const payload: Record<string, unknown> = {
                title: String(values.get('title')).trim(),
                district: String(values.get('district')).trim(),
                notes: String(values.get('notes') ?? '').trim() || null,
            };
            if (property.property_type === 'tenant') {
                payload.air_conditioning = String(values.get('air_conditioning') ?? '');
            }
            await api('/owner/properties/' + propertyId, {
                method: 'PATCH',
                body: JSON.stringify(payload),
            });
            dialog.close();
            toast('تم تحديث بيانات العقار.');
            await loadProperties(propertyFilter);
        } catch (error) {
            const place = form.querySelector<HTMLElement>('.owner-error');
            if (place) { place.textContent = error instanceof Error ? error.message : 'تعذر التحديث.'; place.hidden = false; }
        }
    });
}

async function openPropertyPhotos(propertyId: number): Promise<void> {
    const property = properties.find(item => item.id === propertyId);
    if (!property) { toast('العقار غير موجود في القائمة.', true); return; }

    let propertyRooms: RoomItem[] = [];
    try {
        const roomsResponse = await api<{ rooms: RoomItem[] }>('/owner/properties/' + propertyId + '/rooms');
        propertyRooms = roomsResponse.data?.rooms ?? [];
    } catch {
        // Property-level photo upload remains available when room inventory cannot be loaded.
    }

    const roomOptions = propertyRooms.map(room =>
        '<option value="' + room.id + '">' + escapeHtml('غرفة ' + room.room_number + ' · ' + room.name) + '</option>',
    ).join('');

    const photoCards = (property.photos ?? []).map(photo =>
        '<article class="owner-photo-card"><img alt="' + escapeHtml(photo.category) + '" data-private-photo="' + escapeHtml(photo.url) + '">'
        + '<div><strong>' + escapeHtml(photo.category) + (photo.is_cover ? ' · رئيسية' : '') + '</strong>'
        + '<button type="button" class="owner-button owner-button-quiet" data-delete-photo="' + photo.id + '">حذف الصورة</button></div></article>',
    ).join('');

    const dialog = openDialog('صور العقار',
        '<div class="owner-photo-grid">' + (photoCards || '<div class="owner-empty">لا توجد صور للعقار.</div>') + '</div>'
        + '<label class="owner-field">نوع الصور<select name="category"><option value="main">صورة رئيسية</option><option value="bedroom">غرفة نوم</option>'
        + '<option value="bathroom">حمام</option><option value="kitchen">مطبخ</option><option value="elevator">مصعد</option><option value="other">أخرى</option></select></label>'
        + '<label class="owner-field">ربط الصور بغرفة (اختياري)<select name="room_id"><option value="">صور عامة للعقار</option>' + roomOptions + '</select></label>'
        + '<label class="owner-field">اختيار الصور<input name="photos" type="file" accept="image/jpeg,image/png,image/webp" multiple></label>'
        + '<p class="owner-muted">من صورة إلى 30 صورة، بحد أقصى 5 ميجابايت للصورة و30 صورة إجمالًا للعقار.</p>',
        'رفع الصور');

    const previewUrls: string[] = [];
    dialog.addEventListener('close', () => previewUrls.forEach(url => URL.revokeObjectURL(url)));

    const bearer = token();
    if (bearer) {
        for (const image of Array.from(dialog.querySelectorAll<HTMLImageElement>('[data-private-photo]'))) {
            const photoUrl = image.dataset.privatePhoto;
            if (!photoUrl) continue;
            try {
                const response = await fetch(photoUrl, {
                    headers: { Authorization: 'Bearer ' + bearer, Accept: 'image/*' },
                    credentials: 'omit',
                    cache: 'no-store',
                });
                if (!response.ok) continue;
                const url = URL.createObjectURL(await response.blob());
                previewUrls.push(url);
                image.src = url;
            } catch {
                image.alt = 'تعذر تحميل معاينة الصورة';
            }
        }
    }

    const form = dialog.querySelector<HTMLFormElement>('form');
    form?.addEventListener('click', async event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;
        const photoId = Number(target.closest<HTMLElement>('[data-delete-photo]')?.dataset.deletePhoto ?? 0);
        if (!photoId) return;
        if (!window.confirm('حذف الصورة؟')) return;
        try {
            await api('/owner/properties/' + propertyId + '/photos/' + photoId, { method: 'DELETE' });
            toast('تم حذف الصورة.');
            dialog.close();
            await loadProperties(propertyFilter);
            await openPropertyPhotos(propertyId);
        } catch (error) {
            toast(error instanceof Error ? error.message : 'تعذر حذف الصورة.', true);
        }
    });

    form?.addEventListener('submit', async event => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        const values = new FormData(form);
        const files = Array.from(form.querySelector<HTMLInputElement>('input[name="photos"]')?.files ?? []);
        if (!files.length || files.length > 30 || files.some(file => file.size > 5 * 1024 * 1024)) {
            toast('اختر من صورة واحدة إلى 30 صورة، وكل صورة أقل من 5 ميجابايت.', true);
            return;
        }

        const data = new FormData();
        data.set('category', String(values.get('category') ?? 'other'));
        const roomId = String(values.get('room_id') ?? '');
        if (roomId) data.set('room_id', roomId);
        files.forEach((file, index) => data.append('photos[' + index + ']', file));

        try {
            await api('/owner/properties/' + propertyId + '/photos', { method: 'POST', body: data });
            dialog.close();
            toast('تم رفع الصور بنجاح.');
            await loadProperties(propertyFilter);
        } catch (error) {
            const place = form.querySelector<HTMLElement>('.owner-error');
            if (place) { place.textContent = error instanceof Error ? error.message : 'تعذر رفع الصور.'; place.hidden = false; }
        }
    });
}

async function loadBookings(): Promise<void> {
    const target = root.querySelector<HTMLElement>('#owner-content');
    if (!target) return;
    target.innerHTML = '<div class="owner-loading">جارٍ تحميل الحجوزات...</div>';
    try {
        const response = await api<BookingItem[]>('/owner/bookings');
        bookings = records<BookingItem>(response);
        target.innerHTML = '<div class="owner-page-heading"><div><p class="owner-eyebrow">طلبات العملاء</p><h2>الحجوزات</h2>'
            + '<p>راجع بيانات مقدم الطلب وتفاصيل الغرفة والأسرة ثم اتخذ القرار.</p></div>'
            + '<button class="owner-button owner-button-secondary" data-owner-action="refresh-bookings">تحديث</button></div>'
            + '<div class="owner-metrics">' + metric('إجمالي الطلبات', total(response, bookings.length))
            + metric('معلقة', bookings.filter(item => item.status === 'pending').length)
            + metric('مقبولة', bookings.filter(item => item.status === 'approved').length) + '</div>'
            + '<div class="owner-record-list">' + (bookings.length
                ? bookings.map(bookingCard).join('')
                : '<div class="owner-empty">لا توجد طلبات حجز حتى الآن.</div>') + '</div>';
    } catch (error) {
        target.innerHTML = '<div class="owner-empty owner-error">' + escapeHtml(error instanceof Error ? error.message : 'تعذر تحميل الحجوزات.') + '</div>';
    }
}

function bookingCard(booking: BookingItem): string {
    const tenant = booking.tenant;
    const property = booking.property;
    const beds = booking.beds?.map(bed => 'سرير ' + bed.bed_number).join('، ') ?? '';
    const contact = tenant?.phone ? '<a href="tel:' + escapeHtml(tenant.phone) + '">' + escapeHtml(tenant.phone) + '</a>' : 'غير متاح';
    const actions = booking.status === 'pending'
        ? '<div class="owner-card-actions"><button class="owner-button owner-button-primary" data-booking-action="approve" data-booking-id="' + booking.id + '">قبول الطلب</button>'
            + '<button class="owner-button owner-button-secondary" data-booking-action="reject" data-booking-id="' + booking.id + '">رفض الطلب</button></div>'
        : booking.status === 'approved'
            ? '<div class="owner-card-actions"><button class="owner-button owner-button-primary" data-owner-action="propose-rental" data-booking-id="' + booking.id + '">إنشاء مقترح إيجار</button></div>'
            : '';
    return '<article class="owner-record-card"><div class="owner-record-main"><div class="owner-record-avatar">⌂</div>'
        + '<div class="owner-record-copy"><strong>' + escapeHtml(tenant?.full_name ?? 'مستخدم') + '</strong><span>' + contact + '</span>'
        + '<small>' + escapeHtml(property?.title ?? 'عقار') + ' · ' + escapeHtml(property?.code ?? '') + '</small></div>'
        + badge(booking.status) + '</div><div class="owner-record-meta"><span>' + escapeHtml(tenant?.role === 'student' ? 'طالب' : 'مستأجر') + '</span>'
        + '<span>' + escapeHtml(tenant?.gender ?? '—') + '</span><span>' + escapeHtml(tenant?.governorate ?? '—') + '</span>'
        + '<span>' + escapeHtml((booking.room?.name ?? 'بدون غرفة') + (beds ? ' · ' + beds : '')) + '</span></div>'
        + (booking.rent?.amount ? '<p class="owner-record-note">الإيجار: ' + money(booking.rent.amount)
            + (booking.rent.discount_percent ? ' · خصم ' + escapeHtml(booking.rent.discount_percent) + '%' : '') + '</p>' : '')
        + (booking.notes ? '<p class="owner-record-note">' + escapeHtml(booking.notes) + '</p>' : '') + actions + '</article>';
}

async function loadRooms(propertyId?: number): Promise<void> {
    const target = root.querySelector<HTMLElement>('#owner-content');
    if (!target) return;
    target.innerHTML = '<div class="owner-loading">جارٍ تحميل الغرف والأسِرّة...</div>';
    try {
        if (!properties.length) {
            const response = await api<PropertyItem[]>('/owner/dashboard/properties?per_page=50');
            properties = records<PropertyItem>(response);
        }
        if (!properties.length) {
            target.innerHTML = '<div class="owner-empty">أضف عقارًا أولًا لإدارة غرفه.</div>';
            return;
        }
        selectedPropertyId = propertyId ?? selectedPropertyId ?? properties[0].id;
        const response = await api<{ rooms: RoomItem[] }>('/owner/properties/' + selectedPropertyId + '/rooms');
        rooms = response.data?.rooms ?? [];
        target.innerHTML = '<div class="owner-page-heading"><div><p class="owner-eyebrow">مخزون الوحدات</p><h2>الغرف والأسِرّة</h2>'
            + '<p>حدد الأسرة وأسعارها وخصم الحجز الكامل، وتابع المتاح والمحجوز.</p></div>'
            + '<button class="owner-button owner-button-primary" data-owner-action="create-room">+ إضافة غرفة</button></div>'
            + '<section class="owner-panel"><label class="owner-field">العقار<select id="owner-room-property">'
            + properties.map(item => '<option value="' + item.id + '" ' + (item.id === selectedPropertyId ? 'selected' : '') + '>'
                + escapeHtml(item.title + ' · ' + item.code) + '</option>').join('')
            + '</select></label></section>'
            + '<div class="owner-room-grid">' + (rooms.length
                ? rooms.map(roomCard).join('')
                : '<div class="owner-empty">لا توجد غرف مسجلة لهذا العقار.</div>') + '</div>';
    } catch (error) {
        target.innerHTML = '<div class="owner-empty owner-error">' + escapeHtml(error instanceof Error ? error.message : 'تعذر تحميل الغرف.') + '</div>';
    }
}

function roomCard(room: RoomItem): string {
    const beds = (room.beds ?? []).map(bed => '<span class="owner-bed ' + (bed.is_available ? 'free' : 'taken') + '">سرير '
        + bed.bed_number + ' · ' + (bed.is_available ? 'متاح' : 'محجوز') + '</span>').join('');
    return '<article class="owner-room-card"><div class="owner-record-main"><div><p class="owner-eyebrow">غرفة ' + room.room_number
        + '</p><strong>' + escapeHtml(room.name) + '</strong></div>' + badge(room.is_active ? 'available' : 'closed') + '</div>'
        + '<div class="owner-room-prices"><span>سعر الوحدة: <strong>' + money(room.monthly_price) + '</strong></span>'
        + '<span>سعر الغرفة: <strong>' + money(room.whole_room?.final_price) + '</strong></span>'
        + '<span>الخصم: <strong>' + room.whole_room?.discount_percent + '%</strong></span>'
        + '<span>تأمين السرير: <strong>' + (room.deposit?.per_bed_amount === null || room.deposit?.per_bed_amount === undefined ? 'حسب تأمين العقار' : money(room.deposit.per_bed_amount)) + '</strong></span></div>'
        + '<div class="owner-record-meta"><span>متاح ' + room.available_beds + '</span><span>محجوز ' + room.reserved_beds + '</span><span>الإجمالي ' + room.beds_count + '</span></div>'
        + '<div class="owner-bed-list">' + beds + '</div>'
        + '<div class="owner-card-actions"><button class="owner-button owner-button-secondary" data-room-action="edit" data-room-id="' + room.id + '">تعديل</button>'
        + '<button class="owner-button owner-button-quiet" data-room-action="delete" data-room-id="' + room.id + '">حذف</button></div></article>';
}

function openDialog(title: string, body: string, submitLabel = 'حفظ'): HTMLDialogElement {
    document.querySelector('#owner-dialog')?.remove();
    const dialog = document.createElement('dialog');
    dialog.id = 'owner-dialog';
    dialog.className = 'owner-dialog';
    dialog.innerHTML = '<header><h2>' + escapeHtml(title) + '</h2><button type="button" data-owner-close>×</button></header>'
        + '<form><div class="owner-dialog-body">' + body + '<p class="owner-error" hidden></p></div>'
        + '<footer><button type="button" class="owner-button owner-button-secondary" data-owner-close>إلغاء</button>'
        + '<button type="submit" class="owner-button owner-button-primary">' + escapeHtml(submitLabel) + '</button></footer></form>';
    dialog.addEventListener('click', event => {
        if (event.target === dialog || (event.target instanceof HTMLElement && event.target.closest('[data-owner-close]'))) dialog.close();
    });
    dialog.addEventListener('close', () => dialog.remove());
    document.body.append(dialog);
    dialog.showModal();
    return dialog;
}

function roomForm(room?: RoomItem): string {
    return '<div class="owner-form-grid"><label>اسم الغرفة<input name="name" required maxlength="120" value="' + escapeHtml(room?.name ?? '') + '"></label>'
        + '<label>عدد الأسرة<input name="beds_count" type="number" min="1" max="50" value="' + (room?.beds_count ?? 2) + '" required></label>'
        + '<label>نظام التسعير<select name="pricing_unit"><option value="bed" ' + (room?.pricing_unit !== 'room' ? 'selected' : '') + '>بالسرير</option>'
        + '<option value="room" ' + (room?.pricing_unit === 'room' ? 'selected' : '') + '>بالغرفة</option></select></label>'
        + '<label>السعر الشهري<input name="monthly_price" type="number" min="0.01" step="0.01" required value="' + (room?.monthly_price ?? 1000) + '"></label>'
        + '<label>خصم الغرفة بالكامل %<input name="whole_room_discount_percent" type="number" min="0" max="100" step="0.01" value="'
        + (room?.whole_room?.discount_percent ?? 0) + '"></label>'
        + '<label>تأمين السرير الواحد بالجنيه<input name="deposit_per_bed_amount" type="number" min="0" step="0.01" value="'
        + (room?.deposit?.per_bed_amount ?? '') + '" placeholder="اتركه فارغًا لاستخدام تأمين العقار"></label></div>'
        + '<label class="owner-field">شروط تأمين السرير<textarea name="deposit_per_bed_terms" maxlength="2000">'
        + escapeHtml(room?.deposit?.terms ?? '') + '</textarea></label>'
        + '<p class="owner-field-note">يمكن أن يساوي التأمين إيجار شهر أو يقل عنه، ولا يجوز أن يزيد على إيجار الشهر المطبق على السرير.</p>'
        + '<div class="owner-check-grid">' + [
            ['has_ac', 'تكييف'], ['has_window', 'شباك'], ['has_balcony', 'بلكونة'], ['has_fan', 'مروحة'],
            ['has_private_bathroom', 'حمام خاص'], ['has_desk', 'مكتب'], ['has_wardrobe', 'دولاب'], ['is_active', 'نشطة'],
        ].map(([key, label]) => '<label><input type="checkbox" name="' + key + '" ' + ((room as any)?.[key] || (!room && key === 'is_active') ? 'checked' : '') + '> ' + label + '</label>').join('')
        + '</div><label class="owner-field">ملاحظات<input name="notes" maxlength="2000" value="' + escapeHtml(room?.notes ?? '') + '"></label>';
}

function showRoomDialog(room?: RoomItem): void {
    const propertyId = selectedPropertyId;
    if (propertyId === null) return;
    const dialog = openDialog(room ? 'تعديل الغرفة' : 'إضافة غرفة', '<input type="hidden" name="room_id" value="' + (room?.id ?? '') + '">'
        + roomForm(room), room ? 'حفظ التعديلات' : 'إضافة الغرفة');
    dialog.querySelector<HTMLFormElement>('form')?.addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget as HTMLFormElement;
        if (!form.reportValidity()) return;
        const values = new FormData(form);
        const roomId = Number(values.get('room_id')) || null;
        const payload = {
            name: String(values.get('name') ?? '').trim(),
            beds_count: Number(values.get('beds_count')),
            pricing_unit: String(values.get('pricing_unit')),
            monthly_price: Number(values.get('monthly_price')),
            whole_room_discount_percent: Number(values.get('whole_room_discount_percent') ?? 0),
            deposit_per_bed_amount: String(values.get('deposit_per_bed_amount') ?? '').trim() === '' ? null : Number(values.get('deposit_per_bed_amount')),
            deposit_per_bed_terms: String(values.get('deposit_per_bed_terms') ?? '').trim() || null,
            has_ac: values.has('has_ac'), has_window: values.has('has_window'), has_balcony: values.has('has_balcony'),
            has_fan: values.has('has_fan'), has_private_bathroom: values.has('has_private_bathroom'),
            has_desk: values.has('has_desk'), has_wardrobe: values.has('has_wardrobe'), is_active: values.has('is_active'),
            notes: String(values.get('notes') ?? '').trim() || null,
        };
        const error = form.querySelector<HTMLElement>('.owner-error');
        try {
            await api('/owner/properties/' + propertyId + '/rooms' + (roomId ? '/' + roomId : ''), {
                method: roomId ? 'PATCH' : 'POST',
                body: JSON.stringify(payload),
            });
            dialog.close();
            toast('تم حفظ بيانات الغرفة والأسِرّة.');
            await loadRooms(propertyId);
        } catch (exception) {
            if (error) { error.textContent = exception instanceof Error ? exception.message : 'تعذر حفظ الغرفة.'; error.hidden = false; }
        }
    });
}

async function deleteRoom(roomId: number): Promise<void> {
    if (!selectedPropertyId || !window.confirm('حذف الغرفة؟')) return;
    try {
        await api('/owner/properties/' + selectedPropertyId + '/rooms/' + roomId, { method: 'DELETE' });
        toast('تم حذف الغرفة.');
        await loadRooms(selectedPropertyId);
    } catch (error) {
        toast(error instanceof Error ? error.message : 'تعذر حذف الغرفة.', true);
    }
}

async function loadViewings(): Promise<void> {
    const target = root.querySelector<HTMLElement>('#owner-content');
    if (!target) return;
    target.innerHTML = '<div class="owner-loading">جارٍ تحميل المعاينات...</div>';
    try {
        const [slotsResponse, appointmentsResponse] = await Promise.all([
            api<ViewingSlot[]>('/owner/viewing-slots'),
            api<ViewingAppointment[]>('/owner/viewing-appointments'),
        ]);
        viewingSlots = records<ViewingSlot>(slotsResponse);
        viewingAppointments = records<ViewingAppointment>(appointmentsResponse);
        if (!properties.length) {
            const p = await api<PropertyItem[]>('/owner/dashboard/properties?per_page=50');
            properties = records<PropertyItem>(p);
        }
        target.innerHTML = '<div class="owner-page-heading"><div><p class="owner-eyebrow">مواعيد الزيارة</p><h2>المعاينات</h2>'
            + '<p>إنشاء فترات متاحة وإدارة الطلبات وطلبات تغيير المواعيد.</p></div>'
            + '<button class="owner-button owner-button-primary" data-owner-action="create-slot">+ إضافة فترة</button></div>'
            + '<section class="owner-panel"><h3>الفترات المتاحة</h3><div class="owner-record-list">'
            + (viewingSlots.length ? viewingSlots.map(slot => '<article class="owner-record-card"><div class="owner-record-main"><div><strong>'
                + escapeHtml(properties.find(p => p.id === slot.property_id)?.title ?? ('عقار #' + slot.property_id)) + '</strong><small>'
                + escapeHtml(dateTime(slot.starts_at) + ' — ' + dateTime(slot.ends_at)) + '</small></div>' + badge(slot.status) + '</div>'
                + '<div class="owner-record-meta"><span>' + (slot.active_appointments_count ?? 0) + ' طلب نشط</span><span>'
                + (slot.pending_reschedules_count ?? 0) + ' تغيير معلق</span></div>'
                + '<div class="owner-card-actions"><button class="owner-button owner-button-secondary" data-viewing-action="edit-slot" data-slot-id="' + slot.id + '">تعديل</button>'
                + (slot.status === 'open' ? '<button class="owner-button owner-button-quiet" data-viewing-action="close-slot" data-slot-id="' + slot.id + '">إغلاق</button>' : '')
                + '</div></article>').join('') : '<div class="owner-empty">لا توجد فترات معاينة.</div>') + '</div></section>'
            + '<section class="owner-panel"><h3>طلبات المعاينة</h3><div class="owner-record-list">'
            + (viewingAppointments.length ? viewingAppointments.map(item => viewingCard(item)).join('') : '<div class="owner-empty">لا توجد طلبات معاينة.</div>')
            + '</div></section>';
    } catch (error) {
        target.innerHTML = '<div class="owner-empty owner-error">' + escapeHtml(error instanceof Error ? error.message : 'تعذر تحميل المعاينات.') + '</div>';
    }
}

function editViewingSlot(slotId: number): void {
    const slot = viewingSlots.find(item => item.id === slotId);
    if (!slot) return;
    const localValue = (value: string): string => {
        const date = new Date(value);
        const pad = (part: number) => String(part).padStart(2, '0');
        return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate())
            + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
    };
    const dialog = openDialog('تعديل فترة المعاينة',
        '<div class="owner-form-grid"><label>بداية الموعد<input name="starts_at" type="datetime-local" required value="' + escapeHtml(localValue(slot.starts_at)) + '"></label>'
        + '<label>نهاية الموعد<input name="ends_at" type="datetime-local" required value="' + escapeHtml(localValue(slot.ends_at)) + '"></label></div>'
        + '<label class="owner-field">الحالة<select name="status"><option value="open" ' + (slot.status === 'open' ? 'selected' : '') + '>مفتوح</option>'
        + '<option value="closed" ' + (slot.status === 'closed' ? 'selected' : '') + '>مغلق</option></select></label>',
        'حفظ التعديل');
    dialog.querySelector<HTMLFormElement>('form')?.addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget as HTMLFormElement;
        if (!form.reportValidity()) return;
        const values = new FormData(form);
        try {
            await api('/owner/viewing-slots/' + slot.id, {
                method: 'PATCH',
                body: JSON.stringify({
                    starts_at: new Date(String(values.get('starts_at'))).toISOString(),
                    ends_at: new Date(String(values.get('ends_at'))).toISOString(),
                    status: String(values.get('status') ?? 'open'),
                }),
            });
            dialog.close();
            toast('تم تحديث فترة المعاينة.');
            await loadViewings();
        } catch (error) {
            const place = form.querySelector<HTMLElement>('.owner-error');
            if (place) { place.textContent = error instanceof Error ? error.message : 'تعذر تحديث الموعد.'; place.hidden = false; }
        }
    });
}

function viewingCard(item: ViewingAppointment): string {
    const changes = (item.reschedule_requests ?? []).map(change =>
        change.status === 'pending' ? '<div class="owner-reschedule"><span>تغيير إلى ' + escapeHtml(dateTime(change.requested_slot?.starts_at)) + '</span>'
            + '<button data-viewing-action="approve-reschedule" data-appointment-id="' + item.id + '" data-reschedule-id="' + change.id + '">قبول</button>'
            + '<button data-viewing-action="reject-reschedule" data-appointment-id="' + item.id + '" data-reschedule-id="' + change.id + '">رفض</button></div>' : '',
    ).join('');
    const actions = item.status === 'pending'
        ? '<button class="owner-button owner-button-primary" data-viewing-action="approve" data-appointment-id="' + item.id + '">تأكيد</button>'
            + '<button class="owner-button owner-button-secondary" data-viewing-action="reject" data-appointment-id="' + item.id + '">رفض</button>'
        : item.status === 'confirmed'
            ? '<button class="owner-button owner-button-secondary" data-viewing-action="complete" data-appointment-id="' + item.id + '">اكتملت المعاينة</button>'
            + '<button class="owner-button owner-button-quiet" data-viewing-action="cancel" data-appointment-id="' + item.id + '">إلغاء</button>' : '';
    return '<article class="owner-record-card"><div class="owner-record-main"><div><strong>' + escapeHtml(item.requester?.full_name ?? 'مستخدم') + '</strong>'
        + '<small>' + escapeHtml(item.property?.title ?? 'عقار') + ' · ' + escapeHtml(dateTime(item.slot?.starts_at)) + '</small></div>'
        + badge(item.status) + '</div><div class="owner-record-meta"><span>' + escapeHtml(item.requester?.governorate ?? '—') + '</span></div>'
        + (item.notes ? '<p class="owner-record-note">' + escapeHtml(item.notes) + '</p>' : '')
        + changes + (actions ? '<div class="owner-card-actions">' + actions + '</div>' : '') + '</article>';
}

async function createViewingSlot(): Promise<void> {
    try {
        if (!properties.length) {
            const response = await api<PropertyItem[]>('/owner/dashboard/properties?per_page=50');
            properties = records<PropertyItem>(response);
        }
        const available = properties.filter(item => item.status === 'approved');
        if (!available.length) throw new Error('لا يوجد عقار معتمد لإنشاء فترة معاينة له.');
        const dialog = openDialog('إضافة فترة معاينة',
            '<label>العقار<select name="property_id">' + available.map(item => '<option value="' + item.id + '">' + escapeHtml(item.title + ' · ' + item.code) + '</option>').join('') + '</select></label>'
            + '<div class="owner-form-grid"><label>بداية الموعد<input name="starts_at" type="datetime-local" required></label>'
            + '<label>نهاية الموعد<input name="ends_at" type="datetime-local" required></label></div>',
            'إنشاء الفترة');
        dialog.querySelector<HTMLFormElement>('form')?.addEventListener('submit', async event => {
            event.preventDefault();
            const form = event.currentTarget as HTMLFormElement;
            if (!form.reportValidity()) return;
            const values = new FormData(form);
            const id = Number(values.get('property_id'));
            try {
                await api('/owner/properties/' + id + '/viewing-slots', {
                    method: 'POST',
                    body: JSON.stringify({
                        starts_at: new Date(String(values.get('starts_at'))).toISOString(),
                        ends_at: new Date(String(values.get('ends_at'))).toISOString(),
                    }),
                });
                dialog.close();
                toast('تم إنشاء فترة المعاينة.');
                await loadViewings();
            } catch (error) {
                const place = form.querySelector<HTMLElement>('.owner-error');
                if (place) { place.textContent = error instanceof Error ? error.message : 'تعذر الإنشاء.'; place.hidden = false; }
            }
        });
    } catch (error) {
        toast(error instanceof Error ? error.message : 'تعذر إنشاء الموعد.', true);
    }
}

async function loadRentals(): Promise<void> {
    const target = root.querySelector<HTMLElement>('#owner-content');
    if (!target) return;
    target.innerHTML = '<div class="owner-loading">جارٍ تحميل الإيجارات...</div>';
    try {
        const response = await api<RentalItem[]>('/owner/rentals');
        rentals = records<RentalItem>(response);
        target.innerHTML = '<div class="owner-page-heading"><div><p class="owner-eyebrow">الإشغال الفعلي</p><h2>دورة الإيجار</h2>'
            + '<p>تابع مقترحات الإيجار ومحاضر الاستلام والتسليم.</p></div><button class="owner-button owner-button-secondary" data-owner-action="refresh-rentals">تحديث</button></div>'
            + '<div class="owner-metrics">' + metric('إجمالي الإيجارات', total(response, rentals.length))
            + metric('بانتظار التأكيد', rentals.filter(item => item.status === 'pending_confirmation').length)
            + metric('نشطة', rentals.filter(item => item.status === 'active').length) + '</div>'
            + '<div class="owner-record-list">' + (rentals.length ? rentals.map(rentalCard).join('') : '<div class="owner-empty">لا توجد إيجارات.</div>') + '</div>';
    } catch (error) {
        target.innerHTML = '<div class="owner-empty owner-error">' + escapeHtml(error instanceof Error ? error.message : 'تعذر تحميل الإيجارات.') + '</div>';
    }
}

function rentalCard(rental: RentalItem): string {
    const handovers = rental.handovers ?? [];
    const hasIn = handovers.some(item => item.type === 'check-in');
    const hasOut = handovers.some(item => item.type === 'check-out');
    const next = rental.status === 'confirmed' && !hasIn
        ? '<button class="owner-button owner-button-primary" data-rental-action="submit-handover" data-type="check-in" data-rental-id="' + rental.id + '">تسجيل الاستلام</button>'
        : rental.status === 'active' && !hasOut
            ? '<button class="owner-button owner-button-primary" data-rental-action="submit-handover" data-type="check-out" data-rental-id="' + rental.id + '">تسجيل التسليم</button>' : '';
    return '<article class="owner-record-card"><div class="owner-record-main"><div><strong>' + escapeHtml(rental.property?.title ?? 'عقار') + '</strong>'
        + '<small>' + escapeHtml(rental.tenant?.full_name ?? 'مستأجر') + ' · إيجار #' + rental.id + '</small></div>' + badge(rental.status) + '</div>'
        + '<div class="owner-record-meta"><span>من ' + escapeHtml(rental.starts_on) + '</span><span>إلى ' + escapeHtml(rental.ends_on ?? 'مفتوح') + '</span>'
        + '<span>الإيجار ' + money(rental.rent?.amount) + '</span><span>التأمين ' + money(rental.deposit?.amount) + '</span></div>'
        + handovers.map(item => {
            const isSubmitter = item.submitted_by?.id === currentUser?.id;
            return '<div class="owner-handover"><div><strong>' + (item.type === 'check-in' ? 'محضر استلام' : 'محضر تسليم') + '</strong>'
            + '<small>' + escapeHtml(dateTime(item.recorded_at)) + ' · ' + escapeHtml(item.submitted_by?.full_name ?? '') + '</small></div>' + badge(item.status)
            + '<div class="owner-card-actions">'
            + (item.status === 'pending_confirmation' && !isSubmitter ? '<button data-rental-action="confirm-handover" data-rental-id="' + rental.id + '" data-handover-id="' + item.id + '">تأكيد المحضر</button>'
                + '<button data-rental-action="dispute-handover" data-rental-id="' + rental.id + '" data-handover-id="' + item.id + '">اعتراض</button>' : '')
            + (item.status === 'pending_confirmation' && isSubmitter ? '<span class="owner-muted">في انتظار تأكيد الطرف الآخر</span>' : '')
            + (item.status === 'disputed' && isSubmitter ? '<button data-rental-action="revise-handover" data-rental-id="' + rental.id + '" data-handover-id="' + item.id + '">تعديل المحضر</button>' : '')
            + ((item.status === 'pending_confirmation' || item.status === 'disputed') ? '<button data-rental-action="upload-handover-photos" data-rental-id="' + rental.id + '" data-handover-id="' + item.id + '">رفع صور</button>' : '')
            + (item.attachments ?? []).map(photo => '<button type="button" data-rental-action="download-handover-photo" data-rental-id="' + rental.id
                + '" data-handover-id="' + item.id + '" data-attachment-id="' + photo.id + '" data-attachment-name="' + escapeHtml(photo.name) + '">تنزيل ' + escapeHtml(photo.name) + '</button>').join('')
            + '</div>' + (item.dispute_reason ? '<p class="owner-error">الاعتراض: ' + escapeHtml(item.dispute_reason) + '</p>' : '') + '</div>';
        }).join('')
        + '<div class="owner-card-actions">' + next
        + (rental.status === 'pending_confirmation' ? '<button class="owner-button owner-button-quiet" data-owner-action="cancel-rental" data-rental-id="' + rental.id + '">إلغاء المقترح</button>' : '')
        + '</div></article>';
}

async function uploadHandoverPhotos(rentalId: number, handoverId: number): Promise<void> {
    const dialog = openDialog('رفع صور محضر الاستلام أو التسليم',
        '<label class="owner-field">الصور<input type="file" name="attachments" accept="image/jpeg,image/png,image/webp" multiple required></label>'
        + '<p class="owner-muted">من صورة إلى 5 صور في كل مرة، بحد أقصى 10 ميجابايت للصورة و10 صور للمحضر.</p>',
        'رفع الصور');
    dialog.querySelector<HTMLFormElement>('form')?.addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget as HTMLFormElement;
        const input = form.querySelector<HTMLInputElement>('input[name="attachments"]');
        const files = Array.from(input?.files ?? []);
        if (files.length < 1 || files.length > 5 || files.some(file => file.size > 10 * 1024 * 1024)) {
            toast('اختر من صورة واحدة إلى خمس صور، وكل صورة أقل من 10 ميجابايت.', true);
            return;
        }
        const data = new FormData();
        files.forEach((file, index) => data.append('attachments[' + index + ']', file));
        try {
            await api('/rentals/' + rentalId + '/handovers/' + handoverId + '/attachments', {
                method: 'POST',
                body: data,
            });
            dialog.close();
            toast('تم رفع صور الإثبات بشكل خاص.');
            await loadRentals();
        } catch (error) {
            const place = form.querySelector<HTMLElement>('.owner-error');
            if (place) { place.textContent = error instanceof Error ? error.message : 'تعذر رفع الصور.'; place.hidden = false; }
        }
    });
}

async function downloadHandoverPhoto(rentalId: number, handoverId: number, attachmentId: number, name: string): Promise<void> {
    const bearer = token();
    if (!bearer) { renderLogin('انتهت الجلسة. سجّل الدخول مرة أخرى.'); return; }
    try {
        const response = await fetch('/api/v1/rentals/' + rentalId + '/handovers/' + handoverId
            + '/attachments/' + attachmentId, {
            headers: { Accept: 'application/octet-stream', Authorization: 'Bearer ' + bearer },
            credentials: 'omit',
            cache: 'no-store',
        });
        if (!response.ok) {
            if (response.status === 401) {
                sessionStorage.removeItem(tokenKey);
                renderLogin('انتهت الجلسة. سجّل الدخول مرة أخرى.');
            }
            throw new Error('تعذر تنزيل صورة الإثبات.');
        }
        const blob = await response.blob();
        const url = URL.createObjectURL(blob);
        const anchor = document.createElement('a');
        anchor.href = url;
        anchor.download = name || 'handover-evidence';
        document.body.append(anchor);
        anchor.click();
        anchor.remove();
        URL.revokeObjectURL(url);
    } catch (error) {
        toast(error instanceof Error ? error.message : 'تعذر تنزيل صورة الإثبات.', true);
    }
}

function handoverForm(type: 'check-in' | 'check-out', existing?: HandoverItem): string {
    const checklist = existing?.checklist ?? {};
    const flags = type === 'check-in'
        ? [['keys_handed_over', 'تم تسليم المفاتيح'], ['furniture_present', 'الأثاث موجود'], ['appliances_working', 'الأجهزة تعمل']]
        : [['keys_returned', 'تم استلام المفاتيح'], ['furniture_complete', 'الأثاث مكتمل'], ['damages_reported', 'توجد تلفيات']];
    return '<div class="owner-check-grid">' + flags.map(([key, label]) =>
        '<label><input type="checkbox" name="' + key + '" ' + (checklist[key] ? 'checked' : '') + '> ' + label + '</label>',
    ).join('') + '</div><div class="owner-form-grid"><label>النظافة<select name="cleanliness"><option value="clean">نظيف</option>'
        + '<option value="needs_cleaning" ' + (checklist.cleanliness === 'needs_cleaning' ? 'selected' : '') + '>يحتاج تنظيف</option></select></label>'
        + '<label>عداد الكهرباء<input name="electricity_meter_reading" value="' + escapeHtml(checklist.electricity_meter_reading ?? '') + '"></label>'
        + '<label>عداد المياه<input name="water_meter_reading" value="' + escapeHtml(checklist.water_meter_reading ?? '') + '"></label></div>'
        + '<label class="owner-field">ملاحظات الحالة<textarea name="condition_notes">' + escapeHtml(checklist.condition_notes ?? '') + '</textarea></label>'
        + '<label class="owner-field">ملاحظات إضافية<textarea name="notes">' + escapeHtml(existing?.notes ?? '') + '</textarea></label>';
}

function openHandoverDialog(rentalId: number, type: 'check-in' | 'check-out', existing?: HandoverItem): void {
    const dialog = openDialog(existing ? 'تعديل المحضر' : (type === 'check-in' ? 'استلام الوحدة' : 'تسليم الوحدة'),
        handoverForm(type, existing), existing ? 'إعادة الإرسال' : 'إرسال المحضر');
    dialog.querySelector<HTMLFormElement>('form')?.addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget as HTMLFormElement;
        if (!form.reportValidity()) return;
        const values = new FormData(form);
        const fields = type === 'check-in'
            ? ['keys_handed_over', 'furniture_present', 'appliances_working']
            : ['keys_returned', 'furniture_complete', 'damages_reported'];
        const checklist: Record<string, unknown> = {
            cleanliness: String(values.get('cleanliness') ?? 'clean'),
            electricity_meter_reading: String(values.get('electricity_meter_reading') ?? '') || null,
            water_meter_reading: String(values.get('water_meter_reading') ?? '') || null,
            condition_notes: String(values.get('condition_notes') ?? '') || null,
        };
        fields.forEach(key => { checklist[key] = values.has(key); });
        const payload = { checklist, notes: String(values.get('notes') ?? '').trim() || null };
        try {
            await api(existing
                ? '/rentals/' + rentalId + '/handovers/' + existing.id
                : '/rentals/' + rentalId + '/handovers/' + type, {
                method: existing ? 'PATCH' : 'POST',
                body: JSON.stringify(payload),
            });
            dialog.close();
            toast('تم إرسال المحضر للطرف الآخر.');
            await loadRentals();
        } catch (error) {
            const place = form.querySelector<HTMLElement>('.owner-error');
            if (place) { place.textContent = error instanceof Error ? error.message : 'تعذر حفظ المحضر.'; place.hidden = false; }
        }
    });
}

function openCreatePropertyDialog(): void {
    void (async () => {
        try {
            const governoratesResponse = await api<LookupItem[]>('/lookups/governorates');
            const governorates = records<LookupItem>(governoratesResponse);
            if (!governorates.length) throw new Error('لا توجد محافظات متاحة.');
            const citiesResponse = await api<LookupItem[]>('/lookups/cities?governorate=' + encodeURIComponent(governorates[0].value));
            let cities = records<LookupItem>(citiesResponse);
            const opts = (items: LookupItem[]) => items.map(item => '<option value="' + escapeHtml(item.value) + '">' + escapeHtml(item.label ?? item.value) + '</option>').join('');
            const dialog = openDialog('إضافة عقار جديد',
                '<label class="owner-field">عنوان العقار<input name="title" minlength="5" maxlength="255" required></label>'
                + '<div class="owner-form-grid"><label>الإيجار الشهري<input type="number" name="monthly_price" min="1" step="0.01" required></label>'
                + '<label>مبلغ التأمين<input type="number" name="deposit_amount" min="0" step="0.01"></label></div>'
                + '<div class="owner-form-grid"><label>نوع العقار<select name="property_type"><option value="tenant">سكن عادي</option><option value="student">سكن طلاب</option></select></label>'
                + '<label>الدور<input name="floor_number" type="number" min="-2" max="200" value="0" required></label></div>'
                + '<div id="owner-tenant-fields" class="owner-form-grid"><label>حالة التكييف<select name="air_conditioning" required><option value="">اختر حالة التكييف</option><option value="normal">عادية بدون تكييف</option><option value="air_conditioned">مكيفة</option></select></label></div>'
                + '<div class="owner-form-grid"><label>الغرف<input name="rooms_count" type="number" min="0" max="100" value="2" required></label>'
                + '<label>الحمامات<input name="bathrooms_count" type="number" min="0" max="100" value="1" required></label></div>'
                + '<div id="owner-student-fields" class="owner-form-grid" hidden><label>السعة<input name="capacity" type="number" min="1" max="100"></label>'
                + '<label>نوع السكن<select name="housing_type"><option value="boys">شباب</option><option value="girls">بنات</option></select></label></div>'
                + '<div class="owner-form-grid"><label>المحافظة<select name="governorate">' + opts(governorates) + '</select></label>'
                + '<label>المدينة<select name="city">' + opts(cities) + '</select></label></div>'
                + '<label class="owner-field">الحي<input name="district" required maxlength="255"></label>'
                + '<label class="owner-field">العنوان التفصيلي<input name="address_description" minlength="5" maxlength="1000" required></label>'
                + '<div class="owner-form-grid"><label>Latitude<input name="latitude" type="number" step="any" min="-90" max="90" required></label>'
                + '<label>Longitude<input name="longitude" type="number" step="any" min="-180" max="180" required></label></div>'
                + '<label class="owner-field">مصعد<select name="has_elevator"><option value="">غير محدد</option><option value="1">متوفر</option><option value="0">غير متوفر</option></select></label>'
                + '<label class="owner-field">ملاحظات<textarea name="notes" maxlength="5000"></textarea></label>',
                'حفظ العقار');
            const form = dialog.querySelector<HTMLFormElement>('form');
            const governorate = form?.querySelector<HTMLSelectElement>('[name="governorate"]');
            const city = form?.querySelector<HTMLSelectElement>('[name="city"]');
            const type = form?.querySelector<HTMLSelectElement>('[name="property_type"]');
            const studentFields = form?.querySelector<HTMLElement>('#owner-student-fields');
            const tenantFields = form?.querySelector<HTMLElement>('#owner-tenant-fields');
            const airConditioning = form?.querySelector<HTMLSelectElement>('[name="air_conditioning"]');
            const monthlyPrice = form?.querySelector<HTMLInputElement>('[name="monthly_price"]');
            governorate?.addEventListener('change', async () => {
                if (!governorate || !city) return;
                const response = await api<LookupItem[]>('/lookups/cities?governorate=' + encodeURIComponent(governorate.value));
                cities = records<LookupItem>(response);
                city.innerHTML = opts(cities);
            });
            const syncPropertyTypeFields = (): void => {
                if (!type) return;
                const isStudent = type.value === 'student';
                if (studentFields) studentFields.hidden = !isStudent;
                if (tenantFields) tenantFields.hidden = isStudent;
                if (airConditioning) {
                    airConditioning.required = !isStudent;
                    airConditioning.disabled = isStudent;
                }
                if (monthlyPrice) monthlyPrice.required = !isStudent;
            };
            syncPropertyTypeFields();
            type?.addEventListener('change', syncPropertyTypeFields);
            form?.addEventListener('submit', async event => {
                event.preventDefault();
                if (!form.reportValidity()) return;
                const values = new FormData(form);
                const propertyType = String(values.get('property_type'));
                const monthlyPriceValue = String(values.get('monthly_price') ?? '').trim();
                const payload: Record<string, unknown> = {
                    title: String(values.get('title')).trim(),
                    monthly_price: monthlyPriceValue === '' ? null : Number(monthlyPriceValue),
                    floor_number: Number(values.get('floor_number')),
                    rooms_count: Number(values.get('rooms_count')),
                    bathrooms_count: Number(values.get('bathrooms_count')),
                    property_type: propertyType,
                    governorate: String(values.get('governorate')),
                    city: String(values.get('city')),
                    district: String(values.get('district')).trim(),
                    address_description: String(values.get('address_description')).trim(),
                    latitude: Number(values.get('latitude')),
                    longitude: Number(values.get('longitude')),
                    has_elevator: String(values.get('has_elevator') ?? '') === '' ? null : String(values.get('has_elevator')) === '1',
                    notes: String(values.get('notes') ?? '').trim() || null,
                };
                const depositAmount = Number(values.get('deposit_amount') ?? 0);
                if (depositAmount > 0) payload.deposit = { amount: depositAmount };
                if (propertyType === 'student') {
                    payload.capacity = Number(values.get('capacity'));
                    payload.housing_type = String(values.get('housing_type'));
                } else {
                    payload.air_conditioning = String(values.get('air_conditioning') ?? '');
                }
                try {
                    await api('/owner/properties', { method: 'POST', body: JSON.stringify(payload) });
                    dialog.close();
                    toast('تم إنشاء العقار كمسودة. أضف الغرف والصور ثم أرسله للمراجعة.');
                    await loadProperties('all');
                } catch (error) {
                    const place = form.querySelector<HTMLElement>('.owner-error');
                    if (place) { place.textContent = error instanceof Error ? error.message : 'تعذر إنشاء العقار.'; place.hidden = false; }
                }
            });
        } catch (error) {
            toast(error instanceof Error ? error.message : 'تعذر تحميل بيانات نموذج العقار.', true);
        }
    })();
}

function proposeRental(bookingId: number): void {
    const now = new Date();
    const pad = (value: number) => String(value).padStart(2, '0');
    const today = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
    const dialog = openDialog('إنشاء مقترح إيجار',
        '<label class="owner-field">بداية الإيجار<input name="starts_on" type="date" min="' + today + '" value="' + today + '" required></label>'
        + '<label class="owner-field">نهاية الإيجار (اختياري)<input name="ends_on" type="date" min="' + today + '"></label>'
        + '<label class="owner-field">ملاحظات<textarea name="notes"></textarea></label>'
        + '<p class="owner-muted">مقترح الإيجار لا يبدأ الإشغال إلا بعد تأكيد المستأجر ومحضر الاستلام المتبادل.</p>',
        'إرسال المقترح');
    dialog.querySelector<HTMLFormElement>('form')?.addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget as HTMLFormElement;
        const values = new FormData(form);
        if (!form.reportValidity()) return;
        try {
            await api('/owner/bookings/' + bookingId + '/rental', {
                method: 'POST',
                body: JSON.stringify({
                    starts_on: String(values.get('starts_on')),
                    ends_on: String(values.get('ends_on') ?? '') || null,
                    notes: String(values.get('notes') ?? '').trim() || null,
                }),
            });
            dialog.close();
            toast('تم إرسال مقترح الإيجار للمستأجر.');
            await navigate('rentals');
        } catch (error) {
            const place = form.querySelector<HTMLElement>('.owner-error');
            if (place) { place.textContent = error instanceof Error ? error.message : 'تعذر إنشاء المقترح.'; place.hidden = false; }
        }
    });
}

async function ownerAction(action: string, element: HTMLElement): Promise<void> {
    const propertyId = Number(element.dataset.propertyId ?? 0);
    const bookingId = Number(element.dataset.bookingId ?? 0);
    const rentalId = Number(element.dataset.rentalId ?? 0);
    const itemId = Number(element.dataset.handoverId ?? 0);

    if (action === 'refresh') return loadDashboard();
    if (action === 'refresh-properties') return loadProperties();
    if (action === 'refresh-bookings') return loadBookings();
    if (action === 'refresh-rentals') return loadRentals();
    if (action === 'create-property') return openCreatePropertyDialog();
    if (action === 'edit-property' && propertyId) return editProperty(propertyId);
    if (action === 'open-photos' && propertyId) return openPropertyPhotos(propertyId);
    if (action === 'open-rooms') { currentPage = 'rooms'; await loadRooms(propertyId); setActiveNav(); return; }
    if (action === 'create-room') return showRoomDialog();
    if (action === 'propose-rental') return proposeRental(bookingId);
    if (action === 'create-slot') return createViewingSlot();
    if (action === 'logout') {
        try { await api('/auth/logout', { method: 'POST', body: JSON.stringify({}) }); } catch { /* token may already be expired */ }
        sessionStorage.removeItem(tokenKey);
        currentUser = null;
        renderLogin();
        return;
    }
    if (action === 'toggle-menu') { root.querySelector('.owner-sidebar')?.classList.toggle('is-open'); return; }
    if (action === 'submit-property' && propertyId) {
        if (!window.confirm('إرسال العقار إلى مراجعة RENTO؟')) return;
        try { await api('/owner/properties/' + propertyId + '/submit', { method: 'POST' }); toast('تم إرسال العقار للمراجعة.'); await loadProperties(); }
        catch (error) { toast(error instanceof Error ? error.message : 'تعذر الإرسال.', true); }
        return;
    }
    if (action === 'toggle-visibility' && propertyId) {
        const hidden = element.dataset.hidden === '1';
        try {
            await api('/owner/properties/' + propertyId + '/visibility', { method: 'PATCH', body: JSON.stringify({ is_hidden: !hidden }) });
            toast(hidden ? 'تم إظهار الإعلان.' : 'تم إخفاء الإعلان.');
            await loadProperties();
        } catch (error) { toast(error instanceof Error ? error.message : 'تعذر تغيير الظهور.', true); }
        return;
    }
    if (action === 'cancel-rental' && rentalId) {
        if (!window.confirm('إلغاء مقترح الإيجار المعلق؟')) return;
        try { await api('/owner/rentals/' + rentalId + '/cancel', { method: 'PATCH', body: JSON.stringify({}) }); toast('تم إلغاء المقترح.'); await loadRentals(); }
        catch (error) { toast(error instanceof Error ? error.message : 'تعذر الإلغاء.', true); }
        return;
    }
    if (action === 'submit-handover' && rentalId) {
        const type = element.dataset.type;
        if (type === 'check-in' || type === 'check-out') openHandoverDialog(rentalId, type);
        return;
    }
    if (action === 'confirm-handover' && rentalId && itemId) {
        if (!window.confirm('تأكيد محضر الاستلام أو التسليم؟')) return;
        try { await api('/rentals/' + rentalId + '/handovers/' + itemId + '/confirm', { method: 'POST', body: JSON.stringify({}) }); toast('تم تأكيد المحضر.'); await loadRentals(); }
        catch (error) { toast(error instanceof Error ? error.message : 'تعذر التأكيد.', true); }
        return;
    }
    if (action === 'dispute-handover' && rentalId && itemId) {
        const reason = window.prompt('سبب الاعتراض (5 أحرف على الأقل):');
        if (!reason || reason.trim().length < 5) return;
        try { await api('/rentals/' + rentalId + '/handovers/' + itemId + '/dispute', { method: 'POST', body: JSON.stringify({ reason: reason.trim() }) }); toast('تم تسجيل الاعتراض.'); await loadRentals(); }
        catch (error) { toast(error instanceof Error ? error.message : 'تعذر تسجيل الاعتراض.', true); }
        return;
    }
    if (action === 'revise-handover' && rentalId && itemId) {
        const rental = rentals.find(item => item.id === rentalId);
        const handover = rental?.handovers.find(item => item.id === itemId);
        if (handover) openHandoverDialog(rentalId, handover.type, handover);
        return;
    }
    if (action === 'upload-handover-photos' && rentalId && itemId) {
        await uploadHandoverPhotos(rentalId, itemId);
        return;
    }
    if (action === 'download-handover-photo' && rentalId && itemId) {
        await downloadHandoverPhoto(
            rentalId,
            itemId,
            Number(element.dataset.attachmentId),
            element.dataset.attachmentName ?? 'handover-evidence',
        );
    }
}

function setActiveNav(): void {
    root.querySelectorAll<HTMLButtonElement>('[data-owner-page]').forEach(button => {
        button.classList.toggle('active', button.dataset.ownerPage === currentPage);
    });
}

async function navigate(page: typeof currentPage): Promise<void> {
    currentPage = page;
    setActiveNav();
    root.querySelector('.owner-sidebar')?.classList.remove('is-open');
    if (page === 'dashboard') await loadDashboard();
    if (page === 'properties') await loadProperties();
    if (page === 'rooms') await loadRooms();
    if (page === 'bookings') await loadBookings();
    if (page === 'viewings') await loadViewings();
    if (page === 'rentals') await loadRentals();
}

root.addEventListener('click', async event => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) return;
    const pageButton = target.closest<HTMLElement>('[data-owner-page]');
    const page = pageButton?.dataset.ownerPage;
    if (page === 'dashboard' || page === 'properties' || page === 'rooms' || page === 'bookings' || page === 'viewings' || page === 'rentals') {
        await navigate(page);
        return;
    }

    const filter = target.closest<HTMLElement>('[data-property-filter]')?.dataset.propertyFilter;
    if (filter && ['all', 'student_housing', 'hidden', 'pending_review', 'rejected'].includes(filter)) {
        await loadProperties(filter);
        return;
    }

    const bookingButton = target.closest<HTMLElement>('[data-booking-action]');
    if (bookingButton) {
        const bookingId = Number(bookingButton.dataset.bookingId);
        const action = bookingButton.dataset.bookingAction;
        if (bookingId && (action === 'approve' || action === 'reject')) {
            if (!window.confirm(action === 'approve' ? 'قبول طلب الحجز؟' : 'رفض طلب الحجز؟')) return;
            try {
                await api('/owner/bookings/' + bookingId + '/' + action, { method: 'PATCH', body: JSON.stringify({}) });
                toast(action === 'approve' ? 'تم قبول طلب الحجز.' : 'تم رفض طلب الحجز.');
                await loadBookings();
            } catch (error) { toast(error instanceof Error ? error.message : 'تعذر تحديث الحجز.', true); }
        }
        return;
    }

    const viewingButton = target.closest<HTMLElement>('[data-viewing-action]');
    if (viewingButton) {
        const action = viewingButton.dataset.viewingAction;
        const appointmentId = Number(viewingButton.dataset.appointmentId);
        const slotId = Number(viewingButton.dataset.slotId);
        const rescheduleId = Number(viewingButton.dataset.rescheduleId);
        if (action === 'edit-slot') {
            editViewingSlot(slotId);
            return;
        }
        const path = action === 'close-slot' ? '/owner/viewing-slots/' + slotId
            : action === 'approve-reschedule' || action === 'reject-reschedule'
                ? '/owner/viewing-appointments/' + appointmentId + '/reschedules/' + rescheduleId + '/' + (action === 'approve-reschedule' ? 'approve' : 'reject')
                : '/owner/viewing-appointments/' + appointmentId + '/' + action;
        try {
            await api(path, { method: action === 'close-slot' ? 'DELETE' : 'POST', body: action === 'close-slot' ? undefined : JSON.stringify({}) });
            toast('تم تحديث المعاينة.');
            await loadViewings();
        } catch (error) { toast(error instanceof Error ? error.message : 'تعذر تحديث المعاينة.', true); }
        return;
    }

    const roomButton = target.closest<HTMLElement>('[data-room-action]');
    if (roomButton) {
        const roomId = Number(roomButton.dataset.roomId);
        const room = rooms.find(item => item.id === roomId);
        if (roomButton.dataset.roomAction === 'edit' && room) showRoomDialog(room);
        if (roomButton.dataset.roomAction === 'delete' && roomId && selectedPropertyId) {
            if (!window.confirm('حذف الغرفة؟')) return;
            try { await api('/owner/properties/' + selectedPropertyId + '/rooms/' + roomId, { method: 'DELETE' }); toast('تم حذف الغرفة.'); await loadRooms(selectedPropertyId); }
            catch (error) { toast(error instanceof Error ? error.message : 'تعذر حذف الغرفة.', true); }
        }
        return;
    }

    const actionElement = target.closest<HTMLElement>('[data-owner-action]');
    if (actionElement) await ownerAction(actionElement.dataset.ownerAction ?? '', actionElement);
});

root.addEventListener('change', event => {
    const target = event.target;
    if (target instanceof HTMLSelectElement && target.id === 'owner-room-property') {
        const id = Number(target.value);
        if (id) void loadRooms(id);
    }
});

async function boot(): Promise<void> {
    if (!token()) { renderLogin(); return; }
    try {
        const response = await api<{ user: OwnerUser }>('/auth/me');
        const user = (response.data as any)?.user ?? response.data;
        if (!user || !['owner', 'broker'].includes(user.role)) {
            sessionStorage.removeItem(tokenKey);
            renderLogin('الحساب الحالي غير مخصص للوحة المالك.');
            return;
        }
        currentUser = user as OwnerUser;
        if (!currentUser) throw new Error('تعذر قراءة الحساب.');
        currentPage = 'dashboard';
        renderLayout();
        await loadDashboard();
    } catch (error) {
        if (token()) {
            renderLogin(error instanceof Error ? error.message : 'تعذر فتح لوحة المالك.');
        }
    }
}

function rootPage(): boolean {
    return window.location.pathname.startsWith('/owner');
}

if (rootPage()) void boot();
