type ApiEnvelope<T = any> = {
    success: boolean;
    message?: string;
    data: T;
    meta?: { current_page?: number; last_page?: number; per_page?: number; total?: number };
    capabilities?: Record<string, boolean>;
};

type ApiRequest = <T = any>(path: string, options?: RequestInit) => Promise<ApiEnvelope<T>>;
type PermissionCheck = (permission: string) => boolean;
type Notice = (message: string, bad?: boolean) => void;

interface Workspace {
    id: number;
    name: string;
    slug: string;
    user_id?: number;
}

interface PropertyItem {
    id: number;
    code: string;
    title: string;
    status: string;
    availability_status: string;
    property_type: string;
    rooms_count: number;
    monthly_price: number;
}

interface RoomItem {
    id: number;
    room_number: number;
    name: string;
    monthly_price: number;
    pricing_unit: 'bed' | 'room';
    bed_price: number | null;
    beds_count: number;
    whole_room: {
        base_price: number;
        discount_percent: number;
        discount_amount: number;
        final_price: number;
    };
    deposit: { per_bed_amount: number | null; currency: string; terms: string | null; is_configured: boolean };
    beds: Array<{
        id: number;
        bed_number: number;
        status: 'available' | 'reserved';
        is_available: boolean;
    }>;
    occupied_beds: number;
    reserved_beds: number;
    available_beds: number;
    has_window: boolean;
    has_balcony: boolean;
    has_ac: boolean;
    has_fan: boolean;
    has_private_bathroom: boolean;
    has_desk: boolean;
    has_wardrobe: boolean;
    is_active: boolean;
    notes: string | null;
}

interface ViewingSlot {
    id: number;
    property_id: number;
    starts_at: string;
    ends_at: string;
    status: 'open' | 'closed';
    is_available: boolean;
    active_appointments_count?: number;
    pending_reschedules_count?: number;
}

interface ViewingAppointment {
    id: number;
    property: { id: number; code: string; title: string; governorate?: string; city?: string; district?: string };
    slot: ViewingSlot;
    requester: { id: number; full_name: string; role: string; religion?: string; governorate?: string } | null;
    status: 'pending' | 'confirmed' | 'rejected' | 'cancelled' | 'completed';
    notes: string | null;
    reschedule_requests?: Array<{
        id: number;
        status: string;
        requested_slot?: { id: number; starts_at: string; ends_at: string };
    }>;
}

interface RentalItem {
    id: number;
    booking_id: number;
    status: 'pending_confirmation' | 'confirmed' | 'active' | 'completed' | 'declined' | 'cancelled';
    starts_on: string;
    ends_on: string | null;
    confirmed_at?: string | null;
    checked_in_at?: string | null;
    checked_out_at?: string | null;
    rent?: Record<string, any>;
    deposit?: Record<string, any>;
    notes?: string | null;
    property: { id: number; code: string; title: string; governorate?: string; city?: string; district?: string } | null;
    room?: { id: number; name: string; beds_count: number } | null;
    tenant: { id: number; full_name: string; role: string } | null;
    handovers: HandoverItem[];
}

interface HandoverItem {
    id: number;
    rental_id: number;
    type: 'check-in' | 'check-out';
    status: 'pending_confirmation' | 'confirmed' | 'disputed';
    recorded_at: string;
    checklist: Record<string, any>;
    notes: string | null;
    confirmation_notes?: string | null;
    dispute_reason?: string | null;
    confirmed_at?: string | null;
    submitted_by?: { id: number; full_name: string; role?: string } | null;
    confirmed_by?: { id: number; full_name: string } | null;
    attachments?: Array<{ id: number; name: string; mime_type: string; size_bytes: number; uploaded_by: string; created_at: string }>;
}

interface OperationsContext {
    root: HTMLElement;
    workspace: () => Workspace | null;
    request: ApiRequest;
    can: PermissionCheck;
    notice: Notice;
}

let context: OperationsContext | null = null;
let selectedRoomPropertyId: number | null = null;
let roomProperties: PropertyItem[] = [];
let currentRooms: RoomItem[] = [];
let currentViewingSlots: ViewingSlot[] = [];
let currentViewingAppointments: ViewingAppointment[] = [];
let currentRentals: RentalItem[] = [];
let selectedRentalId: number | null = null;
let activeOperationsWorkspaceSlug: string | null = null;

function setContext(ctx: OperationsContext): void {
    const slug = ctx.workspace()?.slug ?? null;
    if (slug !== activeOperationsWorkspaceSlug) {
        activeOperationsWorkspaceSlug = slug;
        selectedRoomPropertyId = null;
        roomProperties = [];
        currentRooms = [];
        currentViewingSlots = [];
        currentViewingAppointments = [];
        currentRentals = [];
        selectedRentalId = null;
    }
    context = ctx;
}

function e(value: unknown): string {
    return String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    })[char] ?? char);
}

function workspacePath(): string {
    const slug = context?.workspace()?.slug;
    if (!slug) throw new Error('لا توجد مساحة عمل نشطة.');
    return '/api/v1/company/workspaces/' + encodeURIComponent(slug);
}

function collection<T>(response: ApiEnvelope<any>): T[] {
    if (Array.isArray(response.data)) return response.data as T[];
    if (Array.isArray(response.data?.data)) return response.data.data as T[];
    if (Array.isArray(response.data?.items)) return response.data.items as T[];
    return [];
}

function total(response: ApiEnvelope<any>, items: unknown[] = []): number {
    return Number(response.meta?.total ?? response.data?.meta?.total ?? response.data?.total ?? items.length);
}

function money(value: unknown): string {
    const amount = Number(value);
    if (!Number.isFinite(amount)) return '—';
    return new Intl.NumberFormat('ar-EG', {
        style: 'currency',
        currency: 'EGP',
        maximumFractionDigits: 0,
    }).format(amount);
}

function dateTime(value: unknown): string {
    if (!value) return '—';
    const date = new Date(String(value));
    if (Number.isNaN(date.getTime())) return '—';
    return new Intl.DateTimeFormat('ar-EG', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Africa/Cairo',
    }).format(date);
}

function statusLabel(status: string): string {
    const labels: Record<string, string> = {
        pending: 'قيد الانتظار',
        approved: 'مقبول',
        rejected: 'مرفوض',
        cancelled: 'ملغي',
        completed: 'مكتمل',
        confirmed: 'مؤكد',
        pending_confirmation: 'بانتظار تأكيد المستأجر',
        active: 'إيجار نشط',
        declined: 'مرفوض من المستأجر',
        open: 'مفتوح',
        closed: 'مغلق',
        disputed: 'عليه اعتراض',
    };
    return labels[status] ?? status;
}

function badge(status: string): string {
    const tone = ['approved', 'confirmed', 'completed', 'active', 'open'].includes(status)
        ? 'company-badge-success'
        : ['pending', 'pending_confirmation', 'disputed'].includes(status)
            ? 'company-badge-warning'
            : 'company-badge-muted';
    return '<span class="company-badge ' + tone + '">' + e(statusLabel(status)) + '</span>';
}

function metric(label: string, value: number | string, hint = ''): string {
    return '<article class="company-metric"><span>' + e(label) + '</span><strong>' + e(value) + '</strong>'
        + (hint ? '<small>' + e(hint) + '</small>' : '') + '</article>';
}

function showDialog(title: string, body: string, submitLabel = 'حفظ'): HTMLDialogElement {
    document.querySelector('#company-operations-dialog')?.remove();
    const dialog = document.createElement('dialog');
    dialog.id = 'company-operations-dialog';
    dialog.className = 'company-dialog';
    dialog.innerHTML = '<header><div><p class="company-eyebrow">RENTO WORKSPACE</p><h2>' + e(title) + '</h2></div>'
        + '<button type="button" data-ops-close aria-label="إغلاق">×</button></header>'
        + '<form class="company-dialog-form" novalidate><div class="company-dialog-body">' + body
        + '<p class="company-dialog-error" role="alert" hidden></p></div>'
        + '<footer><button type="button" class="company-button company-button-secondary" data-ops-close>إلغاء</button>'
        + '<button type="submit" class="company-button company-button-primary">' + e(submitLabel) + '</button></footer></form>';
    dialog.addEventListener('click', event => {
        const target = event.target;
        if (target === dialog || (target instanceof HTMLElement && target.closest('[data-ops-close]'))) {
            dialog.close();
        }
    });
    dialog.addEventListener('close', () => dialog.remove());
    document.body.append(dialog);
    dialog.showModal();
    return dialog;
}

function options(properties: PropertyItem[], selectedId?: number): string {
    return properties.map(property => '<option value="' + property.id + '" '
        + (selectedId === property.id ? 'selected' : '') + '>' + e(property.title + ' · ' + property.code) + '</option>').join('');
}

async function loadProperties(): Promise<PropertyItem[]> {
    if (!context) return [];
    const response = await context.request<PropertyItem[]>(workspacePath() + '/properties');
    roomProperties = collection<PropertyItem>(response);
    return roomProperties;
}

function renderDashboardShell(): void {
    const target = context?.root.querySelector<HTMLElement>('#company-dashboard-content');
    if (!target) return;
    target.innerHTML = '<div class="company-loading">جارٍ تجميع مؤشرات مساحة العمل...</div>';
}

export async function loadCompanyDashboard(ctx: OperationsContext): Promise<void> {
    setContext(ctx);
    renderDashboardShell();
    const target = ctx.root.querySelector<HTMLElement>('#company-dashboard-content');
    if (!target) return;

    const base = workspacePath();
    const calls = await Promise.allSettled([
        ctx.request<PropertyItem[]>(base + '/properties'),
        ctx.request<any[]>(base + '/bookings?status=pending'),
        ctx.request<any[]>(base + '/bookings?status=approved'),
        ctx.request<RentalItem[]>(base + '/rentals?status=confirmed'),
        ctx.request<RentalItem[]>(base + '/rentals?status=active'),
        ctx.request<ViewingAppointment[]>(base + '/viewing-appointments?status=pending'),
    ]);

    const value = <T,>(index: number): ApiEnvelope<T> | null => {
        const result = calls[index];
        return result.status === 'fulfilled' ? result.value as ApiEnvelope<T> : null;
    };

    const propertiesResponse = value<PropertyItem[]>(0);
    const pendingBookingsResponse = value<any[]>(1);
    const approvedBookingsResponse = value<any[]>(2);
    const confirmedRentalsResponse = value<RentalItem[]>(3);
    const activeRentalsResponse = value<RentalItem[]>(4);
    const pendingViewingsResponse = value<ViewingAppointment[]>(5);

    const properties = propertiesResponse ? collection<PropertyItem>(propertiesResponse) : [];
    const pendingBookings = pendingBookingsResponse ? collection<any>(pendingBookingsResponse) : [];
    const approvedBookings = approvedBookingsResponse ? collection<any>(approvedBookingsResponse) : [];
    const confirmedRentals = confirmedRentalsResponse ? collection<RentalItem>(confirmedRentalsResponse) : [];
    const activeRentals = activeRentalsResponse ? collection<RentalItem>(activeRentalsResponse) : [];
    const pendingViewings = pendingViewingsResponse ? collection<ViewingAppointment>(pendingViewingsResponse) : [];

    const failed = calls.filter(result => result.status === 'rejected').length;
    const cards = [
        propertiesResponse ? metric('عقارات الشركة', total(propertiesResponse, properties), 'كل العقارات المسجلة') : '',
        pendingBookingsResponse ? metric('طلبات حجز تنتظر الرد', total(pendingBookingsResponse, pendingBookings)) : '',
        approvedBookingsResponse ? metric('حجوزات معتمدة', total(approvedBookingsResponse, approvedBookings)) : '',
        confirmedRentalsResponse ? metric('إيجارات مؤكدة', total(confirmedRentalsResponse, confirmedRentals)) : '',
        activeRentalsResponse ? metric('وحدات مشغولة حاليًا', total(activeRentalsResponse, activeRentals)) : '',
        pendingViewingsResponse ? metric('طلبات معاينة جديدة', total(pendingViewingsResponse, pendingViewings)) : '',
    ].filter(Boolean).join('');

    const recentPropertyCards = properties.slice(0, 4).map(property =>
        '<article class="company-mini-row"><div><strong>' + e(property.title) + '</strong><small>'
        + e(property.code + ' · ' + statusLabel(property.status)) + '</small></div><span>'
        + money(property.monthly_price) + '</span></article>',
    ).join('');

    const pendingViewingCards = pendingViewings.slice(0, 4).map(item =>
        '<article class="company-mini-row"><div><strong>' + e(item.requester?.full_name ?? 'مستخدم') + '</strong><small>'
        + e(item.property?.title ?? 'عقار') + ' · ' + e(dateTime(item.slot?.starts_at)) + '</small></div>'
        + badge(item.status) + '</article>',
    ).join('');

    target.innerHTML = '<div class="company-dashboard-welcome"><div><p class="company-eyebrow">نظرة عامة</p>'
        + '<h2>مساحة عمل ' + e(ctx.workspace()?.name ?? '') + '</h2>'
        + '<p>متابعة تشغيل العقارات والحجوزات والإيجارات من مكان واحد.</p></div>'
        + '<button type="button" class="company-button company-button-secondary" data-ops-action="refresh-dashboard">تحديث البيانات</button></div>'
        + (failed ? '<p class="company-inline-note">بعض المؤشرات لم تُحمّل بسبب الصلاحيات أو الاتصال. الأرقام المعروضة تخص البيانات التي أمكن قراءتها فقط.</p>' : '')
        + '<div class="company-metrics company-dashboard-metrics">' + cards + '</div>'
        + '<div class="company-dashboard-grid"><section class="company-panel"><div class="company-panel-heading"><div><h3>أحدث العقارات</h3>'
        + '<p>العقارات الظاهرة في أول صفحة من القائمة.</p></div><button class="company-text-button" data-page="properties">فتح العقارات</button></div>'
        + (recentPropertyCards || '<div class="company-empty">لا توجد عقارات لعرضها أو لا تملك صلاحية عرضها.</div>') + '</section>'
        + '<section class="company-panel"><div class="company-panel-heading"><div><h3>طلبات المعاينة الجديدة</h3>'
        + '<p>طلبات تحتاج مراجعة من فريق الشركة.</p></div><button class="company-text-button" data-page="viewings">إدارة المعاينات</button></div>'
        + (pendingViewingCards || '<div class="company-empty">لا توجد معاينات معلقة أو لا تتوفر صلاحية عرضها.</div>') + '</section></div>'
        + '<section class="company-panel"><div class="company-panel-heading"><div><h3>إجراءات سريعة</h3><p>انتقل مباشرة إلى أهم مهام التشغيل.</p></div></div>'
        + '<div class="company-quick-actions">'
        + (ctx.can('company.properties.create') ? '<button class="company-quick-action" data-page="properties"><strong>إضافة عقار</strong><small>إنشاء إعلان جديد للشركة</small></button>' : '')
        + (ctx.can('company.properties.view') ? '<button class="company-quick-action" data-page="rooms"><strong>الغرف والأسِرّة</strong><small>إدارة السعة والأسعار والخصومات</small></button>' : '')
        + (ctx.can('company.bookings.view') ? '<button class="company-quick-action" data-page="bookings"><strong>طلبات الحجز</strong><small>مراجعة الطلبات والرد عليها</small></button>' : '')
        + (ctx.can('company.bookings.view') ? '<button class="company-quick-action" data-page="rentals"><strong>دورة الإيجار</strong><small>متابعة الاستلام والتسليم</small></button>' : '')
        + '</div></section>';
}

async function roomsForProperty(propertyId: number): Promise<RoomItem[]> {
    if (!context) return [];
    const response = await context.request<{ rooms: RoomItem[] }>(
        workspacePath() + '/properties/' + propertyId + '/rooms',
    );
    return response.data?.rooms ?? [];
}

function roomCard(room: RoomItem): string {
    const beds = (room.beds ?? []).map(bed =>
        '<span class="company-bed-pill ' + (bed.is_available ? 'is-available' : 'is-reserved') + '">سرير '
        + bed.bed_number + ' · ' + (bed.is_available ? 'متاح' : 'محجوز') + '</span>',
    ).join('');
    const features = [
        room.has_ac ? 'تكييف' : '',
        room.has_window ? 'شباك' : '',
        room.has_balcony ? 'بلكونة' : '',
        room.has_fan ? 'مروحة' : '',
        room.has_private_bathroom ? 'حمام خاص' : '',
        room.has_desk ? 'مكتب' : '',
        room.has_wardrobe ? 'دولاب' : '',
    ].filter(Boolean).join(' · ');
    return '<article class="company-room-card"><div class="company-room-top"><div><p class="company-eyebrow">غرفة رقم '
        + room.room_number + '</p><h3>' + e(room.name) + '</h3></div>' + badge(room.is_active ? 'open' : 'closed') + '</div>'
        + '<div class="company-room-prices"><div><small>' + (room.pricing_unit === 'bed' ? 'سعر السرير' : 'سعر الغرفة') + '</small><strong>'
        + money(room.monthly_price) + '</strong></div><div><small>سعر الغرفة بالكامل</small><strong>'
        + money(room.whole_room?.final_price ?? room.monthly_price) + '</strong></div><div><small>خصم الغرفة بالكامل</small><strong>'
        + e(String(room.whole_room?.discount_percent ?? 0)) + '%</strong></div><div><small>تأمين السرير الواحد</small><strong>'
        + (room.deposit?.per_bed_amount === null || room.deposit?.per_bed_amount === undefined ? 'حسب تأمين العقار' : money(room.deposit.per_bed_amount)) + '</strong></div></div>'
        + '<div class="company-room-counts"><span>الإجمالي ' + room.beds_count + '</span><span>متاح ' + room.available_beds
        + '</span><span>محجوز ' + room.reserved_beds + '</span><span>مشغول ' + room.occupied_beds + '</span></div>'
        + '<div class="company-bed-list">' + (beds || '<span class="company-inline-note">لا توجد بيانات أسِرّة.</span>') + '</div>'
        + (features ? '<p class="company-room-features">' + e(features) + '</p>' : '')
        + (room.notes ? '<p class="company-record-note">' + e(room.notes) + '</p>' : '')
        + '<div class="company-record-actions">'
        + (context?.can('company.properties.update') ? '<button class="company-button company-button-secondary" data-room-action="edit" data-room-id="' + room.id + '">تعديل الغرفة</button>'
            + '<button class="company-button company-button-quiet" data-room-action="delete" data-room-id="' + room.id + '">حذف</button>' : '')
        + '</div></article>';
}

async function renderRooms(propertyId?: number): Promise<void> {
    if (!context) return;
    const target = context.root.querySelector<HTMLElement>('#company-rooms-content');
    if (!target) return;
    target.innerHTML = '<div class="company-loading">جارٍ تحميل الغرف والأسِرّة...</div>';

    try {
        if (roomProperties.length === 0) await loadProperties();
        if (!roomProperties.length) {
            target.innerHTML = '<div class="company-empty">أضف عقارًا أولًا حتى تتمكن من إدارة الغرف والأسِرّة.</div>';
            return;
        }

        selectedRoomPropertyId = propertyId ?? selectedRoomPropertyId ?? roomProperties[0].id;
        const selected = roomProperties.find(item => item.id === selectedRoomPropertyId) ?? roomProperties[0];
        selectedRoomPropertyId = selected.id;
        currentRooms = await roomsForProperty(selected.id);

        target.innerHTML = '<div class="company-page-heading"><div><p class="company-eyebrow">إدارة مخزون الغرف</p>'
            + '<h2>الغرف والأسِرّة</h2><p>إدارة الأسرة المتاحة والمحجوزة، وسعر السرير وخصم حجز الغرفة بالكامل.</p></div>'
            + '<div class="company-heading-actions"><button class="company-button company-button-secondary" data-ops-action="reload-rooms">تحديث</button>'
            + (context.can('company.properties.update') ? '<button class="company-button company-button-primary" data-ops-action="create-room">+ إضافة غرفة</button>' : '')
            + '</div></div>'
            + '<section class="company-panel"><label class="company-ops-filter">العقار'
            + '<select id="company-room-property">' + options(roomProperties, selected.id) + '</select></label>'
            + '<div class="company-room-summary">' + metric('عدد الغرف', currentRooms.length)
            + metric('إجمالي الأسرة', currentRooms.reduce((sum, room) => sum + room.beds_count, 0))
            + metric('الأسرة المتاحة', currentRooms.reduce((sum, room) => sum + room.available_beds, 0))
            + metric('الأسرة المحجوزة', currentRooms.reduce((sum, room) => sum + room.reserved_beds, 0)) + '</div></section>'
            + '<div class="company-room-grid">' + (currentRooms.length
                ? currentRooms.map(roomCard).join('')
                : '<div class="company-empty">لا توجد غرف مسجلة لهذا العقار بعد.</div>') + '</div>';
    } catch (error) {
        target.innerHTML = '<div class="company-empty company-error">' + e(error instanceof Error ? error.message : 'تعذر تحميل الغرف.') + '</div>';
    }
}

function roomForm(room?: RoomItem): string {
    const value = (field: keyof RoomItem, fallback: unknown = ''): string => e(room?.[field] ?? fallback);
    const checked = (field: keyof RoomItem): string => room?.[field] ? 'checked' : '';
    return '<div class="company-form-grid">'
        + '<label>اسم الغرفة<input name="name" maxlength="120" required value="' + value('name') + '"></label>'
        + '<label>عدد الأسرة<input name="beds_count" type="number" min="1" max="50" required value="' + value('beds_count', 2) + '"></label>'
        + '<label>نظام التسعير<select name="pricing_unit"><option value="bed" ' + (room?.pricing_unit !== 'room' ? 'selected' : '') + '>بالسرير</option>'
        + '<option value="room" ' + (room?.pricing_unit === 'room' ? 'selected' : '') + '>بالغرفة بالكامل</option></select></label>'
        + '<label>السعر الشهري بالجنيه<input name="monthly_price" type="number" min="0.01" step="0.01" required value="' + value('monthly_price', 1000) + '"></label>'
        + '<label>خصم حجز الغرفة بالكامل (%)<input name="whole_room_discount_percent" type="number" min="0" max="100" step="0.01" value="'
        + e(room?.whole_room?.discount_percent ?? 0) + '" data-discount-input></label>'
        + '<label>تأمين السرير الواحد بالجنيه<input name="deposit_per_bed_amount" type="number" min="0" step="0.01" value="'
        + e(room?.deposit?.per_bed_amount ?? '') + '" placeholder="اتركه فارغًا لاستخدام تأمين العقار"></label></div>'
        + '<label class="company-full-field">شروط تأمين السرير<textarea name="deposit_per_bed_terms" maxlength="2000">'
        + e(room?.deposit?.terms ?? '') + '</textarea></label>'
        + '<p class="company-inline-note">يمكن أن يساوي التأمين إيجار شهر أو يقل عنه، ولا يجوز أن يزيد على إيجار الشهر المطبق على السرير.</p>'
        + '<p class="company-inline-note">يُطبق الخصم فقط عند اختيار التسعير بالسرير وحجز الغرفة بالكامل.</p>'
        + '<div class="company-feature-checks">'
        + '<label><input type="checkbox" name="has_ac" ' + checked('has_ac') + '> تكييف</label>'
        + '<label><input type="checkbox" name="has_window" ' + checked('has_window') + '> شباك</label>'
        + '<label><input type="checkbox" name="has_balcony" ' + checked('has_balcony') + '> بلكونة</label>'
        + '<label><input type="checkbox" name="has_fan" ' + checked('has_fan') + '> مروحة</label>'
        + '<label><input type="checkbox" name="has_private_bathroom" ' + checked('has_private_bathroom') + '> حمام خاص</label>'
        + '<label><input type="checkbox" name="has_desk" ' + checked('has_desk') + '> مكتب</label>'
        + '<label><input type="checkbox" name="has_wardrobe" ' + checked('has_wardrobe') + '> دولاب</label>'
        + '<label><input type="checkbox" name="is_active" ' + (room ? checked('is_active') : 'checked') + '> الغرفة نشطة</label></div>'
        + '<label class="company-full-field">ملاحظات<input name="notes" maxlength="2000" value="' + value('notes') + '"></label>';
}

function openRoomDialog(room?: RoomItem): void {
    if (!context || !selectedRoomPropertyId || !context.can('company.properties.update')) return;
    const dialog = showDialog(room ? 'تعديل بيانات الغرفة' : 'إضافة غرفة جديدة',
        '<input type="hidden" name="room_id" value="' + (room?.id ?? '') + '">'
        + roomForm(room), room ? 'حفظ التعديلات' : 'إضافة الغرفة');
    const form = dialog.querySelector<HTMLFormElement>('form');
    const pricing = form?.querySelector<HTMLSelectElement>('[name="pricing_unit"]');
    const discount = form?.querySelector<HTMLInputElement>('[data-discount-input]');
    const syncDiscountState = (): void => {
        if (pricing && discount) discount.disabled = pricing.value !== 'bed';
    };
    pricing?.addEventListener('change', syncDiscountState);
    syncDiscountState();
    form?.addEventListener('submit', event => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        void saveRoom(form);
    });
}

async function saveRoom(form: HTMLFormElement): Promise<void> {
    if (!context || !selectedRoomPropertyId) return;
    const values = new FormData(form);
    const roomId = Number(values.get('room_id')) || null;
    const payload: Record<string, unknown> = {
        name: String(values.get('name') ?? '').trim(),
        beds_count: Number(values.get('beds_count')),
        pricing_unit: String(values.get('pricing_unit') ?? 'bed'),
        monthly_price: Number(values.get('monthly_price')),
        whole_room_discount_percent: Number(values.get('whole_room_discount_percent') ?? 0),
        deposit_per_bed_amount: String(values.get('deposit_per_bed_amount') ?? '').trim() === '' ? null : Number(values.get('deposit_per_bed_amount')),
        deposit_per_bed_terms: String(values.get('deposit_per_bed_terms') ?? '').trim() || null,
        has_ac: values.has('has_ac'),
        has_window: values.has('has_window'),
        has_balcony: values.has('has_balcony'),
        has_fan: values.has('has_fan'),
        has_private_bathroom: values.has('has_private_bathroom'),
        has_desk: values.has('has_desk'),
        has_wardrobe: values.has('has_wardrobe'),
        is_active: values.has('is_active'),
        notes: String(values.get('notes') ?? '').trim() || null,
    };

    const submit = form.querySelector<HTMLButtonElement>('button[type="submit"]');
    const error = form.querySelector<HTMLElement>('.company-dialog-error');
    if (submit) {
        submit.disabled = true;
        submit.textContent = 'جارٍ الحفظ...';
    }
    if (error) error.hidden = true;

    try {
        await context.request(
            workspacePath() + '/properties/' + selectedRoomPropertyId + '/rooms' + (roomId ? '/' + roomId : ''),
            { method: roomId ? 'PATCH' : 'POST', body: JSON.stringify(payload) },
        );
        document.querySelector<HTMLDialogElement>('#company-operations-dialog')?.close();
        context.notice(roomId ? 'تم تحديث الغرفة ومخزون الأسرة.' : 'تمت إضافة الغرفة ومخزون الأسرة.');
        await renderRooms(selectedRoomPropertyId);
    } catch (exception) {
        if (error) {
            error.textContent = exception instanceof Error ? exception.message : 'تعذر حفظ الغرفة.';
            error.hidden = false;
        }
        if (submit) {
            submit.disabled = false;
            submit.textContent = roomId ? 'حفظ التعديلات' : 'إضافة الغرفة';
        }
    }
}

async function deleteRoom(roomId: number): Promise<void> {
    if (!context || !selectedRoomPropertyId) return;
    if (!window.confirm('حذف الغرفة؟ لا يمكن حذف غرفة لها سجل حجوزات أو صور مرتبطة.')) return;
    try {
        await context.request(
            workspacePath() + '/properties/' + selectedRoomPropertyId + '/rooms/' + roomId,
            { method: 'DELETE' },
        );
        context.notice('تم حذف الغرفة.');
        await renderRooms(selectedRoomPropertyId);
    } catch (error) {
        context.notice(error instanceof Error ? error.message : 'تعذر حذف الغرفة.', true);
    }
}

function viewingSlotCard(slot: ViewingSlot, property: PropertyItem | undefined): string {
    return '<article class="company-record-card"><div class="company-record-main"><div class="company-record-avatar">◷</div>'
        + '<div class="company-record-copy"><strong>' + e(property?.title ?? ('العقار #' + slot.property_id)) + '</strong><span>'
        + e(dateTime(slot.starts_at) + ' — ' + dateTime(slot.ends_at)) + '</span></div>' + badge(slot.status) + '</div>'
        + '<div class="company-record-meta"><span>طلبات نشطة: ' + Number(slot.active_appointments_count ?? 0) + '</span>'
        + '<span>تغييرات معلقة: ' + Number(slot.pending_reschedules_count ?? 0) + '</span>'
        + '<span>' + (slot.is_available ? 'متاح للحجز' : 'غير متاح') + '</span></div>'
        + (context?.can('company.bookings.respond')
            ? '<div class="company-record-actions"><button class="company-button company-button-secondary" data-viewing-action="edit-slot" data-slot-id="'
                + slot.id + '">تعديل الموعد</button>'
                + (slot.status === 'open' ? '<button class="company-button company-button-quiet" data-viewing-action="close-slot" data-slot-id="'
                    + slot.id + '">إغلاق الموعد</button>' : '') + '</div>' : '') + '</article>';
}

function appointmentCard(item: ViewingAppointment): string {
    const reschedules = (item.reschedule_requests ?? []).map(change =>
        '<div class="company-reschedule-row"><span>طلب تغيير: ' + e(dateTime(change.requested_slot?.starts_at)) + '</span>'
        + badge(change.status)
        + (change.status === 'pending' && context?.can('company.bookings.respond')
            ? '<span><button class="company-text-button" data-viewing-action="approve-reschedule" data-appointment-id="' + item.id
                + '" data-reschedule-id="' + change.id + '">قبول</button> · <button class="company-text-button" data-viewing-action="reject-reschedule" data-appointment-id="'
                + item.id + '" data-reschedule-id="' + change.id + '">رفض</button></span>' : '') + '</div>',
    ).join('');

    const actions = item.status === 'pending' && context?.can('company.bookings.respond')
        ? '<button class="company-button company-button-primary" data-viewing-action="approve" data-appointment-id="' + item.id + '">تأكيد</button>'
            + '<button class="company-button company-button-secondary" data-viewing-action="reject" data-appointment-id="' + item.id + '">رفض</button>'
        : item.status === 'confirmed' && context?.can('company.bookings.respond')
            ? '<button class="company-button company-button-secondary" data-viewing-action="complete" data-appointment-id="' + item.id + '">تمت المعاينة</button>'
                + '<button class="company-button company-button-quiet" data-viewing-action="cancel" data-appointment-id="' + item.id + '">إلغاء</button>'
            : '';

    return '<article class="company-record-card"><div class="company-record-main"><div class="company-record-avatar">◷</div>'
        + '<div class="company-record-copy"><strong>' + e(item.requester?.full_name ?? 'مستخدم') + '</strong><span>'
        + e(item.property?.title ?? 'عقار') + ' · ' + e(item.property?.code ?? '') + '</span><small>'
        + e(dateTime(item.slot?.starts_at) + ' — ' + dateTime(item.slot?.ends_at)) + '</small></div>' + badge(item.status) + '</div>'
        + '<div class="company-record-meta"><span>' + e(item.requester?.governorate ?? 'المحافظة غير مسجلة') + '</span>'
        + '<span>' + e(item.requester?.role === 'student' ? 'طالب' : 'مستأجر') + '</span></div>'
        + (item.notes ? '<p class="company-record-note">' + e(item.notes) + '</p>' : '')
        + (reschedules ? '<div class="company-reschedules">' + reschedules + '</div>' : '')
        + (actions ? '<div class="company-record-actions">' + actions + '</div>' : '') + '</article>';
}

async function loadViewings(): Promise<void> {
    if (!context) return;
    const target = context.root.querySelector<HTMLElement>('#company-viewings-content');
    if (!target) return;
    target.innerHTML = '<div class="company-loading">جارٍ تحميل مواعيد المعاينة...</div>';

    try {
        const base = workspacePath();
        const [slotsResponse, appointmentsResponse, propertiesResponse] = await Promise.all([
            context.request<ViewingSlot[]>(base + '/viewing-slots'),
            context.request<ViewingAppointment[]>(base + '/viewing-appointments'),
            loadProperties().then(items => ({ success: true, data: items } as ApiEnvelope<PropertyItem[]>)),
        ]);
        currentViewingSlots = collection<ViewingSlot>(slotsResponse);
        currentViewingAppointments = collection<ViewingAppointment>(appointmentsResponse);
        const properties = collection<PropertyItem>(propertiesResponse);

        target.innerHTML = '<div class="company-page-heading"><div><p class="company-eyebrow">إدارة مواعيد الزيارة</p>'
            + '<h2>المعاينات</h2><p>أنشئ فترات زمنية واضحة، وراجع طلبات المعاينة وطلبات تغيير المواعيد.</p></div>'
            + '<div class="company-heading-actions"><button class="company-button company-button-secondary" data-ops-action="reload-viewings">تحديث</button>'
            + (context.can('company.bookings.respond') ? '<button class="company-button company-button-primary" data-ops-action="create-viewing-slot">+ إضافة موعد متاح</button>' : '')
            + '</div></div>'
            + '<div class="company-metrics">' + metric('المواعيد', total(slotsResponse, currentViewingSlots))
            + metric('طلبات المعاينة', total(appointmentsResponse, currentViewingAppointments))
            + metric('طلبات معلقة', currentViewingAppointments.filter(item => item.status === 'pending').length) + '</div>'
            + '<section class="company-panel"><div class="company-panel-heading"><div><h3>فترات المعاينة</h3>'
            + '<p>الفترات التي أنشأها فريق الشركة للعقارات.</p></div></div>'
            + '<div class="company-record-list">' + (currentViewingSlots.length
                ? currentViewingSlots.map(slot => viewingSlotCard(slot, properties.find(item => item.id === slot.property_id))).join('')
                : '<div class="company-empty">لا توجد فترات معاينة مسجلة.</div>') + '</div></section>'
            + '<section class="company-panel"><div class="company-panel-heading"><div><h3>طلبات المعاينة</h3>'
            + '<p>طلبات العملاء وقرارات فريق الشركة.</p></div></div>'
            + '<div class="company-record-list">' + (currentViewingAppointments.length
                ? currentViewingAppointments.map(appointmentCard).join('')
                : '<div class="company-empty">لا توجد طلبات معاينة.</div>') + '</div></section>';
    } catch (error) {
        target.innerHTML = '<div class="company-empty company-error">' + e(error instanceof Error ? error.message : 'تعذر تحميل المعاينات.') + '</div>';
    }
}

async function openViewingSlotDialog(): Promise<void> {
    if (!context || !context.can('company.bookings.respond')) return;
    try {
        const properties = await loadProperties();
        const eligibleProperties = properties.filter(item => item.status === 'approved');
        if (!eligibleProperties.length) throw new Error('لا يوجد عقار معتمد لإضافة فترة معاينة له.');
        const dialog = showDialog('إضافة فترة معاينة',
            '<label>العقار<select name="property_id" required>' + options(eligibleProperties) + '</select></label>'
            + '<div class="company-form-grid"><label>بداية الموعد<input type="datetime-local" name="starts_at" required></label>'
            + '<label>نهاية الموعد<input type="datetime-local" name="ends_at" required></label></div>'
            + '<p class="company-inline-note">اختر فترة مستقبلية. لا ينشئ النظام مواعيد تلقائية أو ساعات عمل افتراضية.</p>',
            'إنشاء الموعد');
        const form = dialog.querySelector<HTMLFormElement>('form');
        form?.addEventListener('submit', async event => {
            event.preventDefault();
            if (!form || !context) return;
            const values = new FormData(form);
            const propertyId = Number(values.get('property_id'));
            const startsAt = new Date(String(values.get('starts_at'))).toISOString();
            const endsAt = new Date(String(values.get('ends_at'))).toISOString();
            const error = form.querySelector<HTMLElement>('.company-dialog-error');
            const button = form.querySelector<HTMLButtonElement>('button[type="submit"]');
            if (button) { button.disabled = true; button.textContent = 'جارٍ الإنشاء...'; }
            try {
                await context.request(workspacePath() + '/properties/' + propertyId + '/viewing-slots', {
                    method: 'POST',
                    body: JSON.stringify({ starts_at: startsAt, ends_at: endsAt }),
                });
                dialog.close();
                context.notice('تم إنشاء فترة المعاينة.');
                await loadViewings();
            } catch (exception) {
                if (error) { error.textContent = exception instanceof Error ? exception.message : 'تعذر إنشاء الموعد.'; error.hidden = false; }
                if (button) { button.disabled = false; button.textContent = 'إنشاء الموعد'; }
            }
        });
    } catch (error) {
        context.notice(error instanceof Error ? error.message : 'تعذر فتح نموذج المعاينة.', true);
    }
}

function openEditViewingSlotDialog(slot: ViewingSlot): void {
    if (!context || !context.can('company.bookings.respond')) return;
    const asLocal = (value: string): string => {
        const date = new Date(value);
        const pad = (part: number) => String(part).padStart(2, '0');
        return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate())
            + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
    };
    const dialog = showDialog('تعديل فترة المعاينة',
        '<div class="company-form-grid"><label>بداية الموعد<input name="starts_at" type="datetime-local" required value="' + e(asLocal(slot.starts_at)) + '"></label>'
        + '<label>نهاية الموعد<input name="ends_at" type="datetime-local" required value="' + e(asLocal(slot.ends_at)) + '"></label></div>'
        + '<label>الحالة<select name="status"><option value="open" ' + (slot.status === 'open' ? 'selected' : '') + '>مفتوح</option>'
        + '<option value="closed" ' + (slot.status === 'closed' ? 'selected' : '') + '>مغلق</option></select></label>',
        'حفظ التعديل');
    dialog.querySelector<HTMLFormElement>('form')?.addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget as HTMLFormElement;
        if (!form.reportValidity()) return;
        const values = new FormData(form);
        try {
            await context?.request(workspacePath() + '/viewing-slots/' + slot.id, {
                method: 'PATCH',
                body: JSON.stringify({
                    starts_at: new Date(String(values.get('starts_at'))).toISOString(),
                    ends_at: new Date(String(values.get('ends_at'))).toISOString(),
                    status: String(values.get('status') ?? 'open'),
                }),
            });
            dialog.close();
            context?.notice('تم تحديث فترة المعاينة.');
            await loadViewings();
        } catch (error) {
            const place = form.querySelector<HTMLElement>('.company-dialog-error');
            if (place) { place.textContent = error instanceof Error ? error.message : 'تعذر تحديث الموعد.'; place.hidden = false; }
        }
    });
}

async function viewingAction(action: string, appointmentId: number, rescheduleId?: number, slotId?: number): Promise<void> {
    if (!context) return;
    let path = '';
    let method = 'POST';
    if (action === 'edit-slot' && slotId) {
        const slot = currentViewingSlots.find(item => item.id === slotId);
        if (slot) openEditViewingSlotDialog(slot);
        return;
    } else if (action === 'close-slot' && slotId) {
        path = workspacePath() + '/viewing-slots/' + slotId;
        method = 'DELETE';
    } else if (['approve', 'reject', 'cancel', 'complete'].includes(action)) {
        path = workspacePath() + '/viewing-appointments/' + appointmentId + '/' + action;
    } else if (rescheduleId && ['approve-reschedule', 'reject-reschedule'].includes(action)) {
        const endpoint = action === 'approve-reschedule' ? 'approve' : 'reject';
        path = workspacePath() + '/viewing-appointments/' + appointmentId + '/reschedules/' + rescheduleId + '/' + endpoint;
    } else {
        return;
    }

    const labels: Record<string, string> = {
        approve: 'تأكيد طلب المعاينة؟',
        reject: 'رفض طلب المعاينة؟',
        cancel: 'إلغاء موعد المعاينة؟',
        complete: 'تسجيل المعاينة كمكتملة؟',
        'close-slot': 'إغلاق فترة المعاينة؟',
        'approve-reschedule': 'قبول طلب تغيير الموعد؟',
        'reject-reschedule': 'رفض طلب تغيير الموعد؟',
    };
    if (!window.confirm(labels[action] ?? 'تأكيد العملية؟')) return;

    try {
        await context.request(path, { method, body: method === 'POST' ? JSON.stringify({}) : undefined });
        context.notice('تم تحديث حالة المعاينة.');
        await loadViewings();
    } catch (error) {
        context.notice(error instanceof Error ? error.message : 'تعذر تحديث المعاينة.', true);
    }
}

function rentalCard(rental: RentalItem): string {
    const property = rental.property?.title ?? 'عقار';
    const handovers = rental.handovers ?? [];
    const handoverMarkup = handovers.map(handover => {
        const submittedByCurrentMember = handover.submitted_by?.id === context?.workspace()?.user_id;
        const submittedByCompanySide = handover.submitted_by?.role === 'business';
        return '<div class="company-handover-row"><div><strong>' + (handover.type === 'check-in' ? 'محضر استلام الوحدة' : 'محضر تسليم الوحدة')
        + '</strong><small>' + e(dateTime(handover.recorded_at)) + ' · ' + e(handover.submitted_by?.full_name ?? 'مستخدم') + '</small>'
        + (handover.dispute_reason ? '<small class="company-error-text">سبب الاعتراض: ' + e(handover.dispute_reason) + '</small>' : '')
        + '</div>' + badge(handover.status) + '</div>'
        + '<div class="company-handover-actions">'
        + (handover.status === 'pending_confirmation' && !submittedByCompanySide ? '<button class="company-button company-button-primary" data-rental-action="confirm-handover" data-rental-id="'
            + rental.id + '" data-handover-id="' + handover.id + '">تأكيد المحضر</button>'
            + '<button class="company-button company-button-quiet" data-rental-action="dispute-handover" data-rental-id="' + rental.id
            + '" data-handover-id="' + handover.id + '">اعتراض</button>' : '')
        + (handover.status === 'pending_confirmation' && submittedByCompanySide ? '<span class="company-inline-note">في انتظار تأكيد الطرف الآخر</span>' : '')
        + (handover.status === 'disputed' && submittedByCurrentMember ? '<button class="company-button company-button-secondary" data-rental-action="revise-handover" data-rental-id="'
            + rental.id + '" data-handover-id="' + handover.id + '">تعديل المحضر وإعادة الإرسال</button>' : '')
        + ((handover.status === 'pending_confirmation' || handover.status === 'disputed')
            ? '<button class="company-button company-button-quiet" data-rental-action="upload-handover-photos" data-rental-id="' + rental.id
                + '" data-handover-id="' + handover.id + '">رفع صور إثبات</button>' : '')
        + (handover.attachments ?? []).map(attachment => '<button class="company-text-button" data-rental-action="download-handover-photo" data-rental-id="'
            + rental.id + '" data-handover-id="' + handover.id + '" data-attachment-id="' + attachment.id + '" data-attachment-name="' + e(attachment.name) + '">تنزيل '
            + e(attachment.name) + '</button>').join('')
        + '</div>';
    }).join('');

    const hasCheckIn = handovers.some(item => item.type === 'check-in');
    const hasCheckOut = handovers.some(item => item.type === 'check-out');
    const nextHandover = rental.status === 'confirmed' && !hasCheckIn
        ? '<button class="company-button company-button-primary" data-rental-action="submit-handover" data-rental-type="check-in" data-rental-id="' + rental.id + '">تسجيل استلام الوحدة</button>'
        : rental.status === 'active' && !hasCheckOut
            ? '<button class="company-button company-button-primary" data-rental-action="submit-handover" data-rental-type="check-out" data-rental-id="' + rental.id + '">تسجيل تسليم الوحدة</button>'
            : '';

    return '<article class="company-rental-card"><div class="company-record-main"><div class="company-record-avatar">⌂</div>'
        + '<div class="company-record-copy"><strong>' + e(property) + '</strong><span>' + e(rental.tenant?.full_name ?? 'مستأجر') + '</span>'
        + '<small>' + e(rental.property?.code ?? '') + ' · إيجار #' + rental.id + '</small></div>' + badge(rental.status) + '</div>'
        + '<div class="company-record-meta"><span>البداية: ' + e(rental.starts_on) + '</span><span>النهاية: ' + e(rental.ends_on ?? 'غير محددة') + '</span>'
        + '<span>الإيجار: ' + money(rental.rent?.amount) + '</span><span>التأمين: ' + money(rental.deposit?.amount) + '</span></div>'
        + (rental.notes ? '<p class="company-record-note">' + e(rental.notes) + '</p>' : '')
        + (handovers ? '<div class="company-handover-list">' + handoverMarkup + '</div>' : '')
        + '<div class="company-record-actions">'
        + nextHandover
        + (rental.status === 'pending_confirmation' && context?.can('company.bookings.respond')
            ? '<button class="company-button company-button-quiet" data-rental-action="cancel-rental" data-rental-id="' + rental.id + '">إلغاء مقترح الإيجار</button>' : '')
        + '</div></article>';
}

async function loadRentals(): Promise<void> {
    if (!context) return;
    const target = context.root.querySelector<HTMLElement>('#company-rentals-content');
    if (!target) return;
    target.innerHTML = '<div class="company-loading">جارٍ تحميل دورة الإيجار...</div>';

    try {
        const response = await context.request<RentalItem[]>(workspacePath() + '/rentals');
        currentRentals = collection<RentalItem>(response);
        target.innerHTML = '<div class="company-page-heading"><div><p class="company-eyebrow">من قبول الحجز إلى التسليم</p>'
            + '<h2>دورة الإيجار</h2><p>تابع مقترحات الإيجار وتأكيد المستأجر ومحاضر استلام وتسليم الوحدات.</p></div>'
            + '<div class="company-heading-actions"><button class="company-button company-button-secondary" data-ops-action="reload-rentals">تحديث</button></div></div>'
            + '<div class="company-metrics">' + metric('إجمالي السجلات', total(response, currentRentals))
            + metric('بانتظار تأكيد المستأجر', currentRentals.filter(item => item.status === 'pending_confirmation').length)
            + metric('إيجارات نشطة', currentRentals.filter(item => item.status === 'active').length) + '</div>'
            + '<div class="company-record-list">' + (currentRentals.length
                ? currentRentals.map(rentalCard).join('')
                : '<div class="company-empty">لا توجد إيجارات مسجلة. يمكن إنشاء مقترح إيجار من حجز تمت الموافقة عليه.</div>') + '</div>';
    } catch (error) {
        target.innerHTML = '<div class="company-empty company-error">' + e(error instanceof Error ? error.message : 'تعذر تحميل الإيجارات.') + '</div>';
    }
}

function proposalDialog(bookingId: number): void {
    if (!context || !context.can('company.bookings.respond')) return;
    const today = new Date();
    const pad = (value: number) => String(value).padStart(2, '0');
    const min = today.getFullYear() + '-' + pad(today.getMonth() + 1) + '-' + pad(today.getDate());
    const dialog = showDialog('إنشاء مقترح إيجار',
        '<label>تاريخ بداية الإيجار<input name="starts_on" type="date" min="' + min + '" required value="' + min + '"></label>'
        + '<label>تاريخ نهاية الإيجار (اختياري)<input name="ends_on" type="date" min="' + min + '"></label>'
        + '<label>ملاحظات<input name="notes" maxlength="2000"></label>'
        + '<p class="company-inline-note">مقترح الإيجار لا يعني بدء الإشغال. يجب على المستأجر تأكيد المقترح، ثم تأكيد محضر الاستلام لتفعيل الإيجار.</p>',
        'إرسال المقترح');
    const form = dialog.querySelector<HTMLFormElement>('form');
    form?.addEventListener('submit', async event => {
        event.preventDefault();
        if (!context || !form) return;
        const values = new FormData(form);
        const payload = {
            starts_on: String(values.get('starts_on')),
            ends_on: String(values.get('ends_on') ?? '') || null,
            notes: String(values.get('notes') ?? '').trim() || null,
        };
        const error = form.querySelector<HTMLElement>('.company-dialog-error');
        const button = form.querySelector<HTMLButtonElement>('button[type="submit"]');
        if (button) { button.disabled = true; button.textContent = 'جارٍ الإرسال...'; }
        try {
            await context.request(workspacePath() + '/bookings/' + bookingId + '/rental', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
            dialog.close();
            context.notice('تم إرسال مقترح الإيجار للمستأجر.');
            await loadRentals();
        } catch (exception) {
            if (error) { error.textContent = exception instanceof Error ? exception.message : 'تعذر إرسال مقترح الإيجار.'; error.hidden = false; }
            if (button) { button.disabled = false; button.textContent = 'إرسال المقترح'; }
        }
    });
}

function handoverForm(type: 'check-in' | 'check-out', handover?: HandoverItem): string {
    const checklist = handover?.checklist ?? {};
    const fields = type === 'check-in'
        ? [
            ['keys_handed_over', 'تم تسليم المفاتيح'],
            ['furniture_present', 'الأثاث موجود'],
            ['appliances_working', 'الأجهزة تعمل'],
        ]
        : [
            ['keys_returned', 'تم استلام المفاتيح'],
            ['furniture_complete', 'الأثاث مكتمل'],
            ['damages_reported', 'توجد تلفيات'],
        ];
    return '<div class="company-feature-checks">' + fields.map(([name, label]) =>
        '<label><input type="checkbox" name="' + name + '" ' + (checklist[name] ? 'checked' : '') + '> ' + label + '</label>',
    ).join('') + '</div>'
        + '<div class="company-form-grid"><label>حالة النظافة<select name="cleanliness"><option value="clean" '
        + (checklist.cleanliness === 'clean' ? 'selected' : '') + '>نظيف</option><option value="needs_cleaning" '
        + (checklist.cleanliness === 'needs_cleaning' ? 'selected' : '') + '>يحتاج تنظيف</option></select></label>'
        + '<label>قراءة عداد الكهرباء<input name="electricity_meter_reading" maxlength="50" value="' + e(checklist.electricity_meter_reading ?? '') + '"></label>'
        + '<label>قراءة عداد المياه<input name="water_meter_reading" maxlength="50" value="' + e(checklist.water_meter_reading ?? '') + '"></label></div>'
        + '<label>ملاحظات حالة الوحدة<textarea name="condition_notes" maxlength="1500">' + e(checklist.condition_notes ?? '') + '</textarea></label>'
        + '<label>ملاحظات إضافية<textarea name="notes" maxlength="2000">' + e(handover?.notes ?? '') + '</textarea></label>';
}

function openHandoverDialog(rentalId: number, type: 'check-in' | 'check-out', handover?: HandoverItem): void {
    if (!context) return;
    const revise = Boolean(handover);
    const dialog = showDialog(
        revise ? 'تعديل محضر ' + (type === 'check-in' ? 'الاستلام' : 'التسليم') : 'محضر ' + (type === 'check-in' ? 'استلام الوحدة' : 'تسليم الوحدة'),
        handoverForm(type, handover),
        revise ? 'إعادة إرسال المحضر' : 'إرسال المحضر',
    );
    const form = dialog.querySelector<HTMLFormElement>('form');
    form?.addEventListener('submit', async event => {
        event.preventDefault();
        if (!context || !form) return;
        const values = new FormData(form);
        const fields = type === 'check-in'
            ? ['keys_handed_over', 'furniture_present', 'appliances_working']
            : ['keys_returned', 'furniture_complete', 'damages_reported'];
        const checklist: Record<string, unknown> = {
            cleanliness: String(values.get('cleanliness') ?? 'clean'),
            electricity_meter_reading: String(values.get('electricity_meter_reading') ?? '').trim() || null,
            water_meter_reading: String(values.get('water_meter_reading') ?? '').trim() || null,
            condition_notes: String(values.get('condition_notes') ?? '').trim() || null,
        };
        fields.forEach(field => { checklist[field] = values.has(field); });
        const payload = {
            checklist,
            notes: String(values.get('notes') ?? '').trim() || null,
        };
        const error = form.querySelector<HTMLElement>('.company-dialog-error');
        const button = form.querySelector<HTMLButtonElement>('button[type="submit"]');
        if (button) { button.disabled = true; button.textContent = 'جارٍ الإرسال...'; }
        const url = workspacePath() + '/rentals/' + rentalId
            + (revise ? '/handovers/' + handover?.id : '/handovers/' + type);
        try {
            await context.request(url, {
                method: revise ? 'PATCH' : 'POST',
                body: JSON.stringify(payload),
            });
            dialog.close();
            context.notice('تم إرسال المحضر للطرف الآخر للتأكيد.');
            await loadRentals();
        } catch (exception) {
            if (error) { error.textContent = exception instanceof Error ? exception.message : 'تعذر حفظ المحضر.'; error.hidden = false; }
            if (button) { button.disabled = false; button.textContent = revise ? 'إعادة إرسال المحضر' : 'إرسال المحضر'; }
        }
    });
}

async function handoverAction(action: string, rentalId: number, handoverId: number): Promise<void> {
    if (!context) return;
    const base = workspacePath() + '/rentals/' + rentalId + '/handovers/' + handoverId;
    try {
        if (action === 'confirm-handover') {
            if (!window.confirm('تأكيد محضر الاستلام أو التسليم؟ يجب التأكد من البيانات والصور أولًا.')) return;
            await context.request(base + '/confirm', { method: 'POST', body: JSON.stringify({}) });
        } else if (action === 'dispute-handover') {
            const reason = window.prompt('اكتب سبب الاعتراض (5 أحرف على الأقل):');
            if (!reason || reason.trim().length < 5) return;
            await context.request(base + '/dispute', { method: 'POST', body: JSON.stringify({ reason: reason.trim() }) });
        } else if (action === 'revise-handover') {
            const rental = currentRentals.find(item => item.id === rentalId);
            const handover = rental?.handovers.find(item => item.id === handoverId);
            if (handover) openHandoverDialog(rentalId, handover.type, handover);
            return;
        } else if (action === 'upload-handover-photos') {
            openHandoverAttachmentDialog(rentalId, handoverId);
            return;
        }
        context.notice('تم تحديث محضر الاستلام أو التسليم.');
        await loadRentals();
    } catch (error) {
        context.notice(error instanceof Error ? error.message : 'تعذر تحديث المحضر.', true);
    }
}

async function downloadCompanyHandoverAttachment(rentalId: number, handoverId: number, attachmentId: number, name: string): Promise<void> {
    if (!context) return;
    const bearer = sessionStorage.getItem('rento_company_token');
    if (!bearer) { context.notice('انتهت الجلسة. سجّل الدخول مرة أخرى.', true); return; }
    try {
        const response = await fetch(workspacePath() + '/rentals/' + rentalId + '/handovers/' + handoverId
            + '/attachments/' + attachmentId, {
            headers: { Accept: 'application/octet-stream', Authorization: 'Bearer ' + bearer },
            credentials: 'omit',
            cache: 'no-store',
        });
        if (!response.ok) throw new Error('تعذر تنزيل صورة الإثبات.');
        const url = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = url;
        link.download = name || 'handover-evidence';
        document.body.append(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
    } catch (error) {
        context.notice(error instanceof Error ? error.message : 'تعذر تنزيل صورة الإثبات.', true);
    }
}

function openHandoverAttachmentDialog(rentalId: number, handoverId: number): void {
    if (!context) return;
    const dialog = showDialog('رفع صور محضر الاستلام أو التسليم',
        '<label>الصور (JPG / PNG / WEBP)<input type="file" name="attachments" accept="image/jpeg,image/png,image/webp" multiple required></label>'
        + '<p class="company-inline-note">ارفع من 1 إلى 5 صور في كل مرة، بحد أقصى 10 صور للمحضر الواحد. الحد الأقصى 10 ميجابايت للصورة.</p>',
        'رفع الصور');
    const form = dialog.querySelector<HTMLFormElement>('form');
    form?.addEventListener('submit', async event => {
        event.preventDefault();
        if (!context || !form) return;
        const input = form.querySelector<HTMLInputElement>('input[name="attachments"]');
        const files = Array.from(input?.files ?? []);
        if (files.length < 1 || files.length > 5) {
            const error = form.querySelector<HTMLElement>('.company-dialog-error');
            if (error) { error.textContent = 'اختر من صورة واحدة إلى خمس صور.'; error.hidden = false; }
            return;
        }
        const data = new FormData();
        files.forEach((file, index) => data.append('attachments[' + index + ']', file));
        const button = form.querySelector<HTMLButtonElement>('button[type="submit"]');
        const error = form.querySelector<HTMLElement>('.company-dialog-error');
        if (button) { button.disabled = true; button.textContent = 'جارٍ الرفع...'; }
        try {
            await context.request(
                workspacePath() + '/rentals/' + rentalId + '/handovers/' + handoverId + '/attachments',
                { method: 'POST', body: data },
            );
            dialog.close();
            context.notice('تم رفع صور الإثبات بشكل خاص.');
            await loadRentals();
        } catch (exception) {
            if (error) { error.textContent = exception instanceof Error ? exception.message : 'تعذر رفع الصور.'; error.hidden = false; }
            if (button) { button.disabled = false; button.textContent = 'رفع الصور'; }
        }
    });
}

async function rentalClick(
    action: string,
    rentalId: number,
    type?: string,
    handoverId?: number,
    attachmentId?: number,
    attachmentName?: string,
): Promise<void> {
    if (!context) return;
    if (action === 'download-handover-photo' && handoverId && attachmentId) {
        await downloadCompanyHandoverAttachment(rentalId, handoverId, attachmentId, attachmentName ?? 'handover-evidence');
        return;
    }
    if (action === 'submit-handover' && (type === 'check-in' || type === 'check-out')) {
        openHandoverDialog(rentalId, type);
        return;
    }
    if (action === 'confirm-handover' || action === 'dispute-handover'
        || action === 'revise-handover' || action === 'upload-handover-photos') {
        if (handoverId) await handoverAction(action, rentalId, handoverId);
        return;
    }
    if (action === 'cancel-rental') {
        if (!window.confirm('إلغاء مقترح الإيجار المعلق؟')) return;
        try {
            await context.request(workspacePath() + '/rentals/' + rentalId + '/cancel', { method: 'PATCH', body: JSON.stringify({}) });
            context.notice('تم إلغاء مقترح الإيجار.');
            await loadRentals();
        } catch (error) {
            context.notice(error instanceof Error ? error.message : 'تعذر إلغاء المقترح.', true);
        }
    }
}

export async function loadCompanyOperationsPage(
    page: 'dashboard' | 'rooms' | 'viewings' | 'rentals',
    ctx: OperationsContext,
): Promise<void> {
    setContext(ctx);
    if (page === 'dashboard') return loadCompanyDashboard(ctx);
    if (page === 'rooms') return renderRooms();
    if (page === 'viewings') return loadViewings();
    if (page === 'rentals') return loadRentals();
}

export function mountCompanyOperations(ctx: OperationsContext): void {
    setContext(ctx);

    ctx.root.addEventListener('click', async event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        const pageAction = target.closest<HTMLElement>('[data-ops-action]')?.dataset.opsAction;
        if (pageAction === 'refresh-dashboard') return void loadCompanyDashboard(ctx);
        if (pageAction === 'reload-rooms') return void renderRooms();
        if (pageAction === 'create-room') return openRoomDialog();
        if (pageAction === 'reload-viewings') return void loadViewings();
        if (pageAction === 'create-viewing-slot') return void openViewingSlotDialog();
        if (pageAction === 'reload-rentals') return void loadRentals();

        const roomButton = target.closest<HTMLElement>('[data-room-action]');
        if (roomButton) {
            const action = roomButton.dataset.roomAction;
            const roomId = Number(roomButton.dataset.roomId);
            const room = currentRooms.find(item => item.id === roomId);
            if (action === 'edit' && room) openRoomDialog(room);
            if (action === 'delete' && roomId) await deleteRoom(roomId);
            return;
        }

        const viewingButton = target.closest<HTMLElement>('[data-viewing-action]');
        if (viewingButton) {
            await viewingAction(
                viewingButton.dataset.viewingAction ?? '',
                Number(viewingButton.dataset.appointmentId ?? 0),
                Number(viewingButton.dataset.rescheduleId ?? 0) || undefined,
                Number(viewingButton.dataset.slotId ?? 0) || undefined,
            );
            return;
        }

        const rentalButton = target.closest<HTMLElement>('[data-rental-action]');
        if (rentalButton) {
            await rentalClick(
                rentalButton.dataset.rentalAction ?? '',
                Number(rentalButton.dataset.rentalId),
                rentalButton.dataset.rentalType,
                Number(rentalButton.dataset.handoverId ?? 0) || undefined,
                Number(rentalButton.dataset.attachmentId ?? 0) || undefined,
                rentalButton.dataset.attachmentName,
            );
            return;
        }

        const proposalButton = target.closest<HTMLElement>('[data-company-rental-proposal]');
        const bookingId = Number(proposalButton?.dataset.companyRentalProposal);
        if (bookingId) proposalDialog(bookingId);
    });

    ctx.root.addEventListener('change', event => {
        const target = event.target;
        if (!(target instanceof HTMLSelectElement)) return;
        if (target.id === 'company-room-property') {
            const id = Number(target.value);
            if (id) void renderRooms(id);
        }
    });

}
