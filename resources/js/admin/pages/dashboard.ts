import { renderAdminLayout } from '../layout';
import { appPath, escapeHtml, HttpError, requestJson, type ApiEnvelope } from '../utils';

type StatKey = 'users' | 'pending_users' | 'approved_users' | 'blocked_users' | 'properties'
    | 'pending_properties' | 'approved_properties' | 'rented_properties' | 'bookings'
    | 'pending_bookings' | 'approved_bookings' | 'pending_documents' | 'pending_reviews'
    | 'open_reports' | 'property_views' | 'favorites' | 'overdue_bookings_24h'
    | 'overdue_properties_48h' | 'properties_missing_deposit';

interface PropertyRow {
    id: number;
    title: string;
    code: string;
    district: string | null;
    monthly_price: string | number;
    status: string;
    owner_name: string | null;
    created_at: string | null;
}

interface BookingRow {
    id: number;
    status: string;
    tenant_name: string | null;
    property_title: string | null;
    created_at: string | null;
}

interface AnalyticsRow {
    key: string;
    label: string;
    total: number;
}

interface MonthlyBookingRow {
    key: string;
    label: string;
    total: number;
}

interface DailyActivityRow {
    key: string;
    label: string;
    users: number;
    properties: number;
    bookings: number;
}

interface CommissionSummary {
    records: number;
    estimated_records: number;
    due_records: number;
    paid_records: number;
    waived_records: number;
    cancelled_records: number;
    gross_amount: number;
    discount_amount: number;
    net_amount: number;
    estimated_amount: number;
    due_amount: number;
    paid_amount: number;
    ledger_ready: boolean;
    ledger_note: string;
}

interface Overview {
    stats: Record<StatKey, number>;
    recent_properties: PropertyRow[];
    recent_bookings: BookingRow[];
    charts: {
        user_roles: AnalyticsRow[];
        property_types: AnalyticsRow[];
        booking_statuses: AnalyticsRow[];
        booking_months: MonthlyBookingRow[];
        daily_activity: DailyActivityRow[];
    };
    commission_summary: CommissionSummary;
    generated_at: string;
}

const statCards: Array<{
    key: StatKey;
    label: string;
    icon: string;
    tone: string;
    note: (stats: Record<StatKey, number>) => string;
}> = [
    {
        key: 'users',
        label: 'إجمالي المستخدمين',
        icon: 'users',
        tone: 'tone-neutral',
        note: (stats) => formatNumber(stats.pending_users) + ' حساب بانتظار الموافقة',
    },
    {
        key: 'properties',
        label: 'إجمالي العقارات',
        icon: 'home',
        tone: 'tone-neutral',
        note: (stats) => formatNumber(stats.pending_properties) + ' عقار قيد المراجعة',
    },
    {
        key: 'bookings',
        label: 'طلبات الحجز',
        icon: 'calendar',
        tone: 'tone-neutral',
        note: (stats) => formatNumber(stats.pending_bookings) + ' طلب بانتظار رد المالك',
    },
    {
        key: 'overdue_bookings_24h',
        label: 'طلبات حجز متأخرة',
        icon: 'calendar',
        tone: 'tone-danger',
        note: () => 'طلبات معلقة لأكثر من 24 ساعة',
    },
    {
        key: 'overdue_properties_48h',
        label: 'عقارات متأخرة في المراجعة',
        icon: 'home',
        tone: 'tone-warning',
        note: () => 'عقارات مقدمة منذ أكثر من 48 ساعة',
    },
    {
        key: 'properties_missing_deposit',
        label: 'إعلانات بدون مبلغ تأمين',
        icon: 'shield',
        tone: 'tone-warning',
        note: () => 'تحتاج متابعة المالك لاستكمال بيانات التأمين',
    },
    {
        key: 'approved_properties',
        label: 'العقارات المعتمدة',
        icon: 'check',
        tone: 'tone-success',
        note: (stats) => formatNumber(stats.rented_properties) + ' عقار مؤجر',
    },
    {
        key: 'approved_users',
        label: 'الحسابات المفعّلة',
        icon: 'user-check',
        tone: 'tone-success',
        note: (stats) => formatNumber(stats.blocked_users) + ' حساب محظور',
    },
    {
        key: 'blocked_users',
        label: 'الحسابات المحظورة',
        icon: 'shield',
        tone: 'tone-danger',
        note: () => 'حسابات تم إيقافها إداريًا',
    },
    {
        key: 'approved_bookings',
        label: 'طلبات وافق عليها المالك',
        icon: 'calendar-check',
        tone: 'tone-success',
        note: () => 'موافقة المالك على طلب الحجز',
    },
    {
        key: 'pending_documents',
        label: 'مستندات الطلاب',
        icon: 'file',
        tone: 'tone-warning',
        note: () => 'مستندات تنتظر مراجعة الإدارة',
    },
    {
        key: 'pending_reviews',
        label: 'تقييمات تنتظر المراجعة',
        icon: 'star',
        tone: 'tone-warning',
        note: () => 'تقييمات لا تظهر للعامة قبل الاعتماد',
    },
    {
        key: 'open_reports',
        label: 'البلاغات المفتوحة',
        icon: 'flag',
        tone: 'tone-danger',
        note: () => 'بلاغات مفتوحة أو قيد المراجعة',
    },
    {
        key: 'property_views',
        label: 'مشاهدات العقارات',
        icon: 'eye',
        tone: 'tone-neutral',
        note: () => 'إجمالي المشاهدات المسجلة',
    },
    {
        key: 'favorites',
        label: 'مرات الحفظ بالمفضلة',
        icon: 'heart',
        tone: 'tone-neutral',
        note: () => 'إجمالي مرات حفظ العقارات',
    },
];

function renderStatIcon(name: string): string {
    const paths: Record<string, string> = {
        users: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM20 8v6m3-3h-6',
        home: 'm3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z',
        calendar: 'M7 2v4m10-4v4M3 9h18M5 4h14a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z',
        check: 'm5 12 4 4L19 6',
        'user-check': 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM16 11l2 2 4-4',
        shield: 'M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z',
        'calendar-check': 'M7 2v4m10-4v4M3 9h18M5 4h14a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM9 14l2 2 4-4',
        file: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8',
        flag: 'M5 21V5m0 0c5-4 9 4 14 0v11c-5 4-9-4-14 0',
        star: 'm12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9L12 3z',
        eye: 'M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12zM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z',
        heart: 'M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8z',
    };

    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"'
        + ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'
        + (paths[name] ?? paths.home) + '"></path></svg>';
}

export function renderDashboardPage(root: HTMLElement): void {
    renderAdminLayout(
        root,
        'نظرة عامة',
        '<div class="loading-panel">جارٍ تحميل إحصائيات المنصة...</div>',
    );

    root.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        const refreshButton = target.closest<HTMLButtonElement>('[data-action="refresh"]');
        if (refreshButton) {
            void loadOverview(root, refreshButton);
        }
    });

    void loadOverview(root);
}

async function loadOverview(root: HTMLElement, button?: HTMLButtonElement): Promise<void> {
    const content = root.querySelector<HTMLElement>('.page-content');
    if (!content) return;

    if (button) {
        button.disabled = true;
        button.textContent = 'جارٍ التحديث...';
    }

    try {
        const response = await requestJson<ApiEnvelope<Overview>>('/admin/data/overview');
        content.innerHTML = renderOverview(response.data);
    } catch (error) {
        if (error instanceof HttpError && error.status === 401) {
            window.location.assign(appPath('/admin/login'));
            return;
        }

        const message = error instanceof Error ? error.message : 'حدث خطأ غير متوقع.';
        content.innerHTML = '<div class="alert alert-danger" role="alert">' + escapeHtml(message) + '</div>'
            + '<button class="button button-secondary" type="button" data-action="refresh">إعادة المحاولة</button>';
    }
}

function renderOverview(overview: Overview): string {
    const stats = overview.stats;

    const cards = statCards.map((card) => (
        '<article class="stat-card"><div class="stat-card-top">'
        + '<span class="stat-label">' + escapeHtml(card.label) + '</span>'
        + '<span class="stat-symbol ' + card.tone + '">' + renderStatIcon(card.icon) + '</span></div>'
        + '<strong class="stat-value">' + formatNumber(stats[card.key]) + '</strong>'
        + '<span class="stat-note">' + escapeHtml(card.note(stats)) + '</span></article>'
    )).join('');

    const propertyRows = overview.recent_properties.map((property) => (
        '<tr><td><strong class="table-primary">' + escapeHtml(property.title) + '</strong>'
        + '<span class="table-secondary">' + escapeHtml(property.district || 'منطقة غير محددة') + '</span>'
        + '<span class="table-meta table-code">كود الإعلان: ' + escapeHtml(property.code || '—') + '</span>'
        + '<span class="table-meta">إعلان #' + formatNumber(property.id) + '</span></td>'
        + '<td>' + escapeHtml(property.owner_name || '—') + '</td>'
        + '<td class="table-amount">' + escapeHtml(formatCurrency(property.monthly_price)) + '</td>'
        + '<td><span class="status-badge ' + statusClass(property.status) + '">'
        + escapeHtml(propertyStatus(property.status)) + '</span></td>'
        + '<td class="table-date">' + escapeHtml(formatDate(property.created_at)) + '</td></tr>'
    )).join('');

    const bookingRows = overview.recent_bookings.map((booking) => (
        '<div class="booking-row"><div class="booking-avatar">'
        + escapeHtml((booking.tenant_name || 'م').charAt(0)) + '</div>'
        + '<div class="booking-copy"><strong>' + escapeHtml(booking.tenant_name || 'مستخدم') + '</strong>'
        + '<span>' + escapeHtml(booking.property_title || 'عقار غير متاح') + '</span>'
        + '<small>طلب #' + formatNumber(booking.id) + ' · ' + escapeHtml(formatDate(booking.created_at)) + '</small></div>'
        + '<span class="status-badge ' + statusClass(booking.status) + '">'
        + escapeHtml(bookingStatus(booking.status)) + '</span></div>'
    )).join('');

    const pendingActions = stats.pending_users + stats.pending_properties + stats.pending_bookings
        + stats.pending_documents + stats.pending_reviews + stats.open_reports + stats.properties_missing_deposit;

    return '<div class="welcome-row"><div class="welcome-copy"><p class="eyebrow"><span class="eyebrow-dot"></span>لوحة التحكم</p>'
        + '<h2>مرحبًا بك في إدارة RENTO</h2>'
        + '<p class="section-description">نظرة سريعة على أداء المنصة وآخر العمليات التي تحتاج إلى متابعة.</p></div>'
        + '<button class="button button-secondary refresh-button" type="button" data-action="refresh">'
        + '<span class="refresh-icon" aria-hidden="true">↻</span><span>تحديث البيانات</span></button></div>'
        + '<section class="stats-grid" aria-label="إحصائيات المنصة">' + cards + '</section>'
        + renderAnalytics(overview.charts)
        + renderDailyActivity(overview.charts.daily_activity)
        + renderCommissionSummary(overview.commission_summary)
        + '<section class="dashboard-grid"><article class="panel">'
        + '<div class="panel-heading"><div><h3>العقارات المضافة حديثًا</h3>'
        + '<p>أحدث العقارات المسجلة في المنصة</p></div>'
        + '<a href="' + appPath('/admin/properties') + '" class="text-link">عرض العقارات</a></div>'
        + (propertyRows
            ? '<div class="table-wrap"><table class="data-table"><thead><tr><th>العقار</th><th>المالك</th>'
                + '<th>السعر الشهري</th><th>الحالة</th><th>تاريخ الإضافة</th></tr></thead><tbody>' + propertyRows
                + '</tbody></table></div>'
            : '<div class="empty-state">لا توجد عقارات مسجلة حتى الآن.</div>')
        + '</article><article class="panel"><div class="panel-heading"><div><h3>آخر طلبات الحجز</h3>'
        + '<p>أحدث طلبات الطلاب والمستأجرين</p></div>'
        + '<a href="' + appPath('/admin/bookings') + '" class="text-link">عرض الحجوزات</a></div>'
        + (bookingRows
            ? '<div class="booking-list">' + bookingRows + '</div>'
            : '<div class="empty-state">لا توجد طلبات حجز حتى الآن.</div>')
        + '</article></section>'
        + '<section class="attention-section"><div class="section-heading"><div><p class="eyebrow">مهام الإدارة</p>'
        + '<h3>تحتاج إلى متابعتك</h3><p>طلبات المراجعة والقرارات التي تقع ضمن صلاحيات الإدارة.</p></div>'
        + '<span class="attention-total">' + formatNumber(pendingActions) + ' عناصر</span></div>'
        + '<div class="attention-grid">'
        + attentionCard(appPath('/admin/users'), '◷', formatNumber(stats.pending_users) + ' حساب', 'في انتظار اعتماد الإدارة', 'pending-icon')
        + attentionCard(appPath('/admin/properties'), '⌂', formatNumber(stats.pending_properties) + ' عقار', 'في انتظار مراجعة العقارات', 'pending-icon')
        + attentionCard(appPath('/admin/bookings'), '◷', formatNumber(stats.pending_bookings) + ' طلب حجز', 'طلبات تنتظر رد المالك', 'pending-icon')
        + attentionCard(appPath('/admin/bookings'), '!', formatNumber(stats.overdue_bookings_24h) + ' طلب متأخر', 'طلبات حجز معلقة لأكثر من 24 ساعة', 'danger-icon')
        + attentionCard(appPath('/admin/properties'), '⌂', formatNumber(stats.overdue_properties_48h) + ' عقار متأخر', 'عقارات تنتظر المراجعة لأكثر من 48 ساعة', 'pending-icon')
        + attentionCard(appPath('/admin/properties'), '!', formatNumber(stats.properties_missing_deposit) + ' إعلان', 'بدون مبلغ تأمين مسجل', 'pending-icon')
        + attentionCard(appPath('/admin/student-documents'), '▤', formatNumber(stats.pending_documents) + ' مستند', 'في انتظار مراجعة إثبات الطالب', 'pending-icon')
        + attentionCard(appPath('/admin/reviews'), '☆', formatNumber(stats.pending_reviews) + ' تقييم', 'في انتظار اعتماد الإدارة', 'pending-icon')
        + attentionCard(appPath('/admin/reports'), '⚑', formatNumber(stats.open_reports) + ' بلاغ', 'مفتوح أو قيد المراجعة', 'danger-icon')
        + '</div></section><p class="last-updated"><span class="last-updated-dot"></span>آخر تحديث للبيانات: '
        + escapeHtml(formatDate(overview.generated_at)) + '</p>';
}

function renderAnalytics(charts: Overview['charts']): string {
    const roleLabels = charts?.user_roles ?? [];
    const propertyTypes = charts?.property_types ?? [];
    const bookingStatuses = charts?.booking_statuses ?? [];
    const bookingMonths = charts?.booking_months ?? [];

    return '<section class="analytics-section"><div class="section-heading"><div>'
        + '<p class="eyebrow">تحليلات المنصة</p><h3>توزيع النشاط</h3>'
        + '<p class="section-description">ملخص المستخدمين والعقارات والحجوزات، مع اتجاه الطلبات خلال آخر 6 أشهر.</p>'
        + '</div></div><div class="analytics-grid">'
        + renderBarPanel('توزيع المستخدمين', roleLabels)
        + renderBarPanel('أنواع العقارات', propertyTypes)
        + renderBarPanel('حالات الحجوزات', bookingStatuses)
        + renderBarPanel('الحجوزات خلال 6 أشهر', bookingMonths)
        + '</div></section>';
}

function renderDailyActivity(items: DailyActivityRow[]): string {
    if (!items?.length) return '';

    const maximums = {
        users: Math.max(1, ...items.map((item) => Number(item.users) || 0)),
        properties: Math.max(1, ...items.map((item) => Number(item.properties) || 0)),
        bookings: Math.max(1, ...items.map((item) => Number(item.bookings) || 0)),
    };

    const rows = items.map((item) => {
        const metrics: Array<{ key: 'users' | 'properties' | 'bookings'; label: string }> = [
            { key: 'users', label: 'مستخدمون' },
            { key: 'properties', label: 'عقارات' },
            { key: 'bookings', label: 'حجوزات' },
        ];

        const bars = metrics.map((metric) => {
            const total = Math.max(0, Number(item[metric.key]) || 0);
            const width = Math.round((total / maximums[metric.key]) * 100);

            return '<div class="daily-activity-item"><div class="analytics-row-heading"><span>'
                + metric.label + '</span><strong>' + formatNumber(total) + '</strong></div>'
                + '<div class="analytics-track"><span class="analytics-fill" style="width:' + width + '%"></span></div></div>';
        }).join('');

        return '<div class="daily-activity-day"><strong>' + escapeHtml(item.label) + '</strong>'
            + '<div class="daily-activity-series">' + bars + '</div></div>';
    }).join('');

    return '<section class="analytics-section"><div class="section-heading"><div>'
        + '<p class="eyebrow">النمو اليومي</p><h3>نشاط آخر 7 أيام</h3>'
        + '<p class="section-description">تسجيلات المستخدمين والعقارات وطلبات الحجز حسب يوم الإنشاء.</p>'
        + '</div></div><article class="analytics-panel daily-activity-panel">'
        + '<div class="daily-activity-list">' + rows + '</div></article></section>';
}

function renderCommissionSummary(summary: CommissionSummary): string {
    const metrics = [
        { label: 'مسجل كمدفوع', records: summary.paid_records, amount: summary.paid_amount },
        { label: 'مستحق مسجل', records: summary.due_records, amount: summary.due_amount },
        { label: 'تقديري غير مستحق', records: summary.estimated_records, amount: summary.estimated_amount },
    ];

    const cards = metrics.map((metric) => (
        '<article class="analytics-panel"><h4>' + escapeHtml(metric.label) + '</h4>'
        + '<strong class="commission-amount">' + escapeHtml(formatCurrency(metric.amount)) + '</strong>'
        + '<p class="section-description">' + formatNumber(metric.records) + ' قيد</p></article>'
    )).join('');

    return '<section class="analytics-section"><div class="section-heading"><div>'
        + '<p class="eyebrow">ملخص مالي</p><h3>سجل العمولات</h3>'
        + '<p class="section-description">' + escapeHtml(summary.ledger_note) + '</p>'
        + '</div><a href="' + appPath('/admin/commissions') + '" class="text-link">فتح سجل العمولات</a></div>'
        + '<div class="analytics-grid">' + cards + '</div></section>';
}

function renderBarPanel(title: string, items: Array<{ key: string; label: string; total: number }>): string {
    if (!items.length) {
        return '<article class="analytics-panel"><h4>' + escapeHtml(title) + '</h4><p class="empty-state">لا توجد بيانات كافية بعد.</p></article>';
    }

    const maximum = Math.max(1, ...items.map(item => Number(item.total) || 0));
    const rows = items.map(item => {
        const total = Math.max(0, Number(item.total) || 0);
        const width = Math.round((total / maximum) * 100);
        return '<div class="analytics-row"><div class="analytics-row-heading"><span>'
            + escapeHtml(item.label) + '</span><strong>' + formatNumber(total) + '</strong></div>'
            + '<div class="analytics-track" role="img" aria-label="' + escapeHtml(item.label) + ': ' + formatNumber(total) + '">'
            + '<span class="analytics-fill" style="width:' + width + '%"></span></div></div>';
    }).join('');

    return '<article class="analytics-panel"><h4>' + escapeHtml(title) + '</h4>'
        + '<div class="analytics-rows">' + rows + '</div></article>';
}

function attentionCard(path: string, symbol: string, title: string, description: string, tone: string): string {
    return '<a href="' + path + '" class="attention-card"><span class="attention-icon ' + tone + '">'
        + symbol + '</span><span class="attention-copy"><strong>' + escapeHtml(title) + '</strong>'
        + '<small>' + escapeHtml(description) + '</small></span><span class="attention-arrow">←</span></a>';
}

function formatNumber(value: number | null | undefined): string {
    return new Intl.NumberFormat('ar-EG').format(value ?? 0);
}

function formatCurrency(value: string | number | null | undefined): string {
    const amount = Number(value);
    return Number.isFinite(amount) ? new Intl.NumberFormat('ar-EG').format(amount) + ' ج.م' : '—';
}

function formatDate(value: string | null | undefined): string {
    if (!value) return '—';

    const date = new Date(value);
    return Number.isNaN(date.getTime())
        ? '—'
        : new Intl.DateTimeFormat('ar-EG', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

function statusClass(status: string): string {
    if (['approved', 'available'].includes(status)) return 'status-success';
    if (status === 'pending') return 'status-pending';
    if (['cancelled', 'rejected', 'blocked'].includes(status)) return 'status-danger';
    return 'status-neutral';
}

function propertyStatus(status: string): string {
    return ({
        approved: 'معتمد',
        pending: 'قيد المراجعة',
        cancelled: 'ملغي',
    } as Record<string, string>)[status] ?? status;
}

function bookingStatus(status: string): string {
    return ({
        pending: 'قيد الانتظار',
        approved: 'مقبول',
        rejected: 'مرفوض',
        cancelled: 'ملغي',
    } as Record<string, string>)[status] ?? status;
}
