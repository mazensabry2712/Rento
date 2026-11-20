import { renderAdminLayout } from '../layout';
import { adminApiRequest, appPath, escapeHtml } from '../utils';
import { renderFirebasePage } from './firebase';
import { renderCompaniesPage } from './companies';
import { renderPlatformStaffPage } from './platform-staff';
import { renderPlatformAuditPage } from './platform-audit';
import { renderSupportTicketsPage } from './support';
import { renderIdentityDocumentsPage } from './identity-documents';
import { renderContactSettingsPage } from './contact-settings';
import { renderPaymentsPage } from './payments';
import { renderRentalsPage } from './rentals';
import { renderViewingAppointmentsPage } from './viewing-appointments';
import { renderBrokerOffersPage } from './broker-offers';
import { renderLookupManagementPage } from './lookups';

type R = Record<string, any>;
const role: R = { student: 'طالب', tenant: 'مستأجر', owner: 'مالك', broker: 'سمسار' };
const state: R = { pending: 'قيد الانتظار', approved: 'معتمد', blocked: 'محظور', rejected: 'مرفوض', cancelled: 'ملغي', open: 'مفتوح', under_review: 'قيد المراجعة', resolved: 'تم الحل', dismissed: 'مستبعد', estimated: 'تقديري', due: 'مستحق', paid: 'محصّل', waived: 'معفى' };
const accountState: R = { pending: 'قيد المراجعة', approved: 'مفعّل', blocked: 'محظور' };
const statusTone: R = { pending: 'warn', approved: 'good', blocked: 'bad', rejected: 'bad', cancelled: 'bad', open: 'warn', under_review: 'warn', resolved: 'good', dismissed: 'neutral', estimated: 'neutral', due: 'warn', paid: 'good', waived: 'neutral' };
const genderLabels: R = { male: 'ذكر', female: 'أنثى' };

function api<T = R>(path: string, method = 'GET', data?: R): Promise<T> {
    const options: RequestInit = { method };
    if (data !== undefined) options.body = JSON.stringify(data);
    return adminApiRequest<T>('/api/v1' + path, options);
}
function query(values: R): string {
    const p = new URLSearchParams();
    Object.entries(values).forEach(([key, value]) => { if (value !== '' && value !== null && value !== undefined) p.set(key, String(value)); });
    return p.toString() ? '?' + p.toString() : '';
}
function rows(payload: R): R[] { return Array.isArray(payload.data) ? payload.data : Array.isArray(payload.data?.data) ? payload.data.data : []; }
function pagination(payload: R): R { return payload.meta ?? payload.data?.meta ?? (payload.data?.current_page ? payload.data : {}); }
function esc(value: unknown): string { return escapeHtml(value ?? '—'); }
function date(value: unknown): string {
    if (!value) return '—';
    const d = new Date(String(value));
    return Number.isNaN(d.getTime()) ? '—' : new Intl.DateTimeFormat('ar-EG', { dateStyle: 'medium', timeStyle: 'short' }).format(d);
}

function dateTimeLocal(value: unknown): string {
    if (!value) return '';
    const d = new Date(String(value));
    if (Number.isNaN(d.getTime())) return '';
    const pad = (part: number): string => String(part).padStart(2, '0');
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate())
        + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
}
function money(value: unknown): string {
    const n = Number(value); return Number.isFinite(n) ? new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(n) : '—';
}
function bytesLabel(value: unknown): string {
    const bytes = Number(value);
    if (!Number.isFinite(bytes) || bytes < 0) return '—';
    if (bytes < 1024) return bytes + ' بايت';
    if (bytes < 1024 * 1024) return new Intl.NumberFormat('ar-EG', { maximumFractionDigits: 1 }).format(bytes / 1024) + ' كيلوبايت';
    return new Intl.NumberFormat('ar-EG', { maximumFractionDigits: 1 }).format(bytes / (1024 * 1024)) + ' ميجابايت';
}
function documentTypeLabel(mimeType: unknown): string {
    return mimeType === 'application/pdf' ? 'PDF' : String(mimeType ?? '').startsWith('image/') ? 'صورة' : 'ملف';
}
function badge(value: string): string { return '<span class="admin-status ' + esc(statusTone[value] ?? '') + '">' + esc(state[value] ?? value) + '</span>'; }
function bookingStatusLabel(value: unknown): string {
    const labels: R = { pending: 'قيد الانتظار', approved: 'مقبول', rejected: 'مرفوض', cancelled: 'ملغي' };
    return labels[String(value ?? '')] ?? '—';
}
function bookingBadge(value: string): string {
    return '<span class="admin-status ' + esc(statusTone[value] ?? '') + '">' + esc(bookingStatusLabel(value)) + '</span>';
}
function genderLabel(value: unknown): string { return esc(genderLabels[String(value ?? '')] ?? '—'); }
function accountBadge(value: string): string { return '<span class="admin-status ' + esc(statusTone[value] ?? '') + '">' + esc(accountState[value] ?? value) + '</span>'; }
function verificationBadge(value: string): string {
    const labels: R = { pending: 'قيد المراجعة', approved: 'معتمد', rejected: 'مرفوض' };
    return '<span class="admin-status ' + esc(statusTone[value] ?? '') + '">' + esc(labels[value] ?? value ?? '—') + '</span>';
}
function propertyStatusLabel(property: R): string {
    if (property.status === 'pending' && !property.submitted_at) return 'مسودة غير مرسلة';
    if (property.status === 'pending') return 'قيد المراجعة';
    if (property.status === 'approved') return 'معتمد';
    if (property.status === 'cancelled') return 'مرفوض';
    return state[String(property.status ?? '')] ?? '—';
}
function propertyBadge(property: R): string {
    const draft = property.status === 'pending' && !property.submitted_at;
    const tone = draft ? 'neutral' : statusTone[String(property.status ?? '')] ?? '';
    return '<span class="admin-status ' + esc(tone) + '">' + esc(propertyStatusLabel(property)) + '</span>';
}
function propertyTypeLabel(value: unknown): string {
    return value === 'student' ? 'سكن طلاب' : value === 'tenant' ? 'شقة عادية' : '—';
}
function housingTypeLabel(value: unknown): string {
    return value === 'boys' ? 'شباب' : value === 'girls' ? 'بنات' : '—';
}
function availabilityLabel(value: unknown): string {
    return value === 'available' ? 'متاح' : value === 'rented' ? 'مؤجر' : '—';
}
function photoCategoryLabel(value: unknown): string {
    const labels: R = { main: 'صورة رئيسية', bedroom: 'غرفة نوم', bathroom: 'حمام', kitchen: 'مطبخ', elevator: 'مصعد', other: 'صورة إضافية' };
    return labels[String(value ?? '')] ?? 'صورة إضافية';
}
function table(headers: string[], items: string[], empty: string): string {
    return items.length ? '<div class="admin-table-wrap"><table class="admin-table"><thead><tr>' + headers.map(h => '<th>' + esc(h) + '</th>').join('')
        + '</tr></thead><tbody>' + items.join('') + '</tbody></table></div>' : '<div class="admin-empty">' + esc(empty) + '</div>';
}
function pager(meta: R, page: number): string {
    const last = Number(meta.last_page ?? 1);
    const total = Number(meta.total ?? 0);
    const summary = 'إجمالي النتائج: ' + total;
    if (last <= 1) return '<div class="admin-pager"><span>' + summary + '</span></div>';
    return '<div class="admin-pager"><span>صفحة ' + page + ' من ' + last + ' · ' + summary + '</span>'
        + '<div><button class="admin-button" data-page="' + Math.max(1, page - 1) + '" ' + (page <= 1 ? 'disabled' : '') + '>السابق</button>'
        + '<button class="admin-button" data-page="' + Math.min(last, page + 1) + '" ' + (page >= last ? 'disabled' : '') + '>التالي</button></div></div>';
}
function shell(root: HTMLElement, title: string, description: string, body: string): void {
    renderAdminLayout(root, title, '<div class="admin-page-heading"><div><p class="admin-eyebrow">إدارة RENTO</p><p class="admin-description">' + esc(description) + '</p></div></div>' + body);
}
function toast(root: HTMLElement, message: string, bad = false): void {
    let item = root.querySelector<HTMLElement>('.admin-toast');
    if (!item) { item = document.createElement('div'); item.className = 'admin-toast'; root.append(item); }
    item.textContent = message; item.classList.toggle('bad', bad); item.hidden = false;
    window.setTimeout(() => { if (item) item.hidden = true; }, 3500);
}
function modal(title: string, body: string): HTMLDialogElement {
    document.querySelector('#rento-modal')?.remove();
    const d = document.createElement('dialog'); d.id = 'rento-modal'; d.className = 'admin-dialog';
    d.innerHTML = '<header><h2>' + esc(title) + '</h2><button data-close aria-label="إغلاق">×</button></header><div class="admin-dialog-body">' + body + '</div>';
    d.addEventListener('click', e => { if (e.target === d || (e.target instanceof HTMLElement && e.target.closest('[data-close]'))) d.close(); });
    d.addEventListener('close', () => d.remove()); document.body.append(d); d.showModal(); return d;
}
async function protectedFile(url: string): Promise<void> {
    const token = sessionStorage.getItem('rento_admin_token');
    const tab = window.open('', '_blank');

    if (!tab) {
        throw new Error('المتصفح منع فتح المستند. اسمح بالنوافذ المنبثقة ثم حاول مرة أخرى.');
    }

    tab.opener = null;
    tab.document.title = 'جارٍ تحميل المستند...';

    try {
        const response = await fetch(appPath(url), {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Authorization: 'Bearer ' + token },
        });

        if (response.status === 401) {
            sessionStorage.removeItem('rento_admin_token');
            window.location.assign(appPath('/admin/login'));
            throw new Error('انتهت صلاحية جلسة الإدارة. سجّل الدخول مرة أخرى.');
        }

        if (!response.ok) throw new Error('تعذر فتح المستند. تحقق من صلاحية الجلسة ووجود الملف.');

        const objectUrl = URL.createObjectURL(await response.blob());
        tab.location.replace(objectUrl);
        window.setTimeout(() => URL.revokeObjectURL(objectUrl), 120000);
    } catch (error) {
        tab.close();
        throw error;
    }
}

async function loadProtectedImage(url: string): Promise<string> {
    const token = sessionStorage.getItem('rento_admin_token');
    const response = await fetch(appPath(url), { headers: { Authorization: 'Bearer ' + token } });
    if (!response.ok) throw new Error('تعذر تحميل صورة العقار.');
    return URL.createObjectURL(await response.blob());
}
async function loadPrivateDocument(url: string): Promise<string> {
    const token = sessionStorage.getItem('rento_admin_token');
    if (!token) throw new Error('انتهت جلسة الإدارة. سجّل الدخول مرة أخرى.');

    const response = await fetch(appPath(url), {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Authorization: 'Bearer ' + token },
    });

    if (response.status === 401) {
        sessionStorage.removeItem('rento_admin_token');
        window.location.assign(appPath('/admin/login'));
        throw new Error('انتهت جلسة الإدارة. سجّل الدخول مرة أخرى.');
    }
    if (!response.ok) throw new Error('تعذر تحميل بطاقة الهوية أو أن الملف لم يعد متاحًا.');

    return URL.createObjectURL(await response.blob());
}
function detail(label: string, value: unknown): string {
    return '<div><span class="admin-detail-label">' + esc(label) + '</span><strong class="admin-detail-value">' + esc(value) + '</strong></div>';
}
function detailGrid(parts: string[]): string { return '<div class="admin-detail-grid">' + parts.join('') + '</div>'; }

function floorLabel(value: unknown, label?: unknown): string {
    if (typeof label === 'string' && label.trim() !== '') return label;
    if (value === null || value === undefined || value === '') return 'غير محدد';

    const floor = Number(value);
    if (!Number.isInteger(floor)) return 'غير محدد';

    const labels: Record<number, string> = {
        [-2]: 'بدروم ثاني',
        [-1]: 'بدروم',
        0: 'أرضي',
        1: 'أول علوي',
        2: 'تاني علوي',
        3: 'تالت علوي',
        4: 'رابع علوي',
        5: 'خامس علوي',
        6: 'سادس علوي',
        7: 'سابع علوي',
        8: 'ثامن علوي',
        9: 'تاسع علوي',
        10: 'عاشر علوي',
    };

    return labels[floor] ?? String(floor) + ' علوي';
}

function elevatorLabel(value: unknown): string {
    if (value === true || value === 1) return 'متوفر';
    if (value === false || value === 0) return 'غير متوفر';
    return 'غير محدد';
}

function depositDetailsMarkup(deposit: R | null | undefined, missingMessage: string): string {
    const heading = '<h3 class="admin-subheading">تفاصيل التأمين</h3>';

    if (!deposit || typeof deposit !== 'object') {
        return heading + '<p class="admin-muted">' + esc(missingMessage) + '</p>';
    }

    const amount = deposit.amount === null || deposit.amount === undefined
        ? 'غير مسجل'
        : money(deposit.amount);
    const details = [detail('قيمة التأمين', amount)];
    const terms = typeof deposit.terms === 'string' && deposit.terms.trim() !== ''
        ? '<p class="admin-note"><strong>شروط التأمين:</strong> ' + esc(deposit.terms) + '</p>'
        : '<p class="admin-muted">لا توجد شروط إضافية مسجلة للتأمين.</p>';

    return heading + detailGrid(details) + terms;
}

export function renderSectionPage(root: HTMLElement, path: string): void {
    const key = path.split('/').filter(Boolean)[1] ?? '';
    const pages: Record<string, [string, string, string]> = {
        users: ['إدارة المستخدمين', 'طلبات التسجيل والحالات والحظر.', 'users'],
        properties: ['إدارة العقارات', 'مراجعة الإعلانات وحالة توافرها.', 'properties'],
        bookings: ['إدارة الحجوزات', 'متابعة طلبات الحجز وبيانات مقدم الطلب والمالك.', 'bookings'],
        'student-documents': ['مراجعة الطلاب', 'فحص مستندات إثبات قيد الطلاب.', 'student-documents'],
        reports: ['إدارة البلاغات', 'تسجيل قرارات الإدارة على بلاغات العقارات.', 'reports'],
        amenities: ['إدارة المرافق', 'إضافة وتعديل وحذف المرافق.', 'amenities'],
        activity: ['سجل نشاط الإدارة', 'مراجعة عمليات المشرفين الناجحة.', 'activity'],
    };
    if (key === 'companies') return renderCompaniesPage(root);
    if (key === 'platform-staff') return renderPlatformStaffPage(root);
    if (key === 'platform-audit') return renderPlatformAuditPage(root);
    if (key === 'commissions') return commissions(root);
    if (key === 'content') return contentManager(root);
    if (key === 'amenities') return amenitiesPage(root);
    if (key === 'reviews') return reviewsPage(root);
    if (key === 'broker-offers') return renderBrokerOffersPage(root);
    if (key === 'payments') return renderPaymentsPage(root);
    if (key === 'rentals') return renderRentalsPage(root);
    if (key === 'viewing-appointments') return renderViewingAppointmentsPage(root);
    if (key === 'contact-settings') return renderContactSettingsPage(root);
    if (key === 'identity-documents') return renderIdentityDocumentsPage(root);
    if (key === 'lookups') return renderLookupManagementPage(root);
    if (key === 'support-tickets') return renderSupportTicketsPage(root);
    if (key === 'integrations' || key === 'firebase') return renderFirebasePage(root);
    const config = pages[key];
    if (!config) return shell(root, 'القسم غير موجود', '', '<section class="admin-card">القسم المطلوب غير متاح.</section>');
    genericPage(root, key, config[0], config[1]);
}


function reviewsPage(root: HTMLElement): void {
    const filters: R = { status: 'pending', search: '', property_id: '', rating: '', from: '', to: '', page: 1 };
    shell(root, 'إدارة التقييمات', 'مراجعة تقييمات الطلاب والمستأجرين قبل ظهورها للعامة.',
        '<div id="review-summary" class="admin-metric-grid"><div class="admin-loading">جارٍ تحميل ملخص التقييمات...</div></div>'
        + '<section class="admin-card"><form id="review-filters" class="admin-toolbar">'
        + '<input class="admin-input" type="search" name="search" placeholder="رقم التقييم أو الحجز أو اسم المراجع أو بريده أو العقار أو نص التقييم">'
        + '<select class="admin-select" name="status"><option value="pending">بانتظار المراجعة</option><option value="approved">معتمدة</option><option value="rejected">مرفوضة</option><option value="all">كل الحالات</option></select>'
        + '<input class="admin-input" type="number" name="property_id" min="1" placeholder="رقم العقار">'
        + '<select class="admin-select" name="rating"><option value="">كل التقييمات</option><option value="5">5 نجوم</option><option value="4">4 نجوم</option><option value="3">3 نجوم</option><option value="2">نجمتان</option><option value="1">نجمة واحدة</option></select>'
        + '<input class="admin-input" type="date" name="from" aria-label="تاريخ التقييم من">'
        + '<input class="admin-input" type="date" name="to" aria-label="تاريخ التقييم إلى">'
        + '<button class="admin-button admin-button-primary" type="submit">تصفية</button>'
        + '<button class="admin-button" type="reset">مسح الفلاتر</button></form>'
        + '<div id="review-records" class="admin-loading">جارٍ تحميل التقييمات...</div></section>');

    const form = root.querySelector<HTMLFormElement>('#review-filters');
    const box = root.querySelector<HTMLElement>('#review-records');
    const summaryBox = root.querySelector<HTMLElement>('#review-summary');
    const fromInput = form?.querySelector<HTMLInputElement>('[name="from"]');
    const toInput = form?.querySelector<HTMLInputElement>('[name="to"]');
    if (!form || !box) return;

    let requestSequence = 0;

    const renderDetails = (item: R): string => {
        const reviewer = item.reviewer ?? {};
        const property = item.property ?? {};
        const booking = item.booking ?? {};
        const moderator = item.moderator ?? {};
        const reviewerRole = role[String(reviewer.role ?? '')] ?? reviewer.role ?? '—';

        return '<section class="admin-dialog-section"><h3 class="admin-subheading">بيانات التقييم</h3>'
            + detailGrid([
                detail('رقم التقييم', '#' + item.id),
                detail('الدرجة', String(item.rating ?? '—') + ' / 5'),
                detail('الحالة', state[String(item.status ?? '')] ?? item.status ?? '—'),
                detail('تاريخ الإرسال', date(item.created_at)),
                detail('نص التقييم', item.comment || 'لم يكتب المستخدم تعليقًا'),
            ]) + '</section>'
            + '<section class="admin-dialog-section"><h3 class="admin-subheading">صاحب التقييم</h3>'
            + detailGrid([
                detail('الاسم', reviewer.full_name ?? 'مستخدم محذوف'),
                detail('البريد الإلكتروني', reviewer.email ?? '—'),
                detail('الدور', reviewerRole),
                detail('رقم المستخدم', reviewer.id ?? '—'),
            ]) + '</section>'
            + '<section class="admin-dialog-section"><h3 class="admin-subheading">العقار والحجز</h3>'
            + detailGrid([
                detail('العقار', property.title ?? 'عقار محذوف'),
                detail('كود العقار', property.code ?? '—'),
                detail('رقم العقار', property.id ?? '—'),
                detail('رقم الحجز', booking.id ?? '—'),
                detail('حالة الحجز', bookingStatusLabel(booking.status)),
            ]) + '</section>'
            + '<section class="admin-dialog-section"><h3 class="admin-subheading">قرار الإدارة</h3>'
            + detailGrid([
                detail('المشرف المراجع', moderator.full_name ?? 'لم تتم المراجعة بعد'),
                detail('تاريخ القرار', date(item.reviewed_at)),
                detail('سبب الرفض', item.rejection_reason ?? '—'),
            ]) + '</section>';
    };

    const load = async (): Promise<void> => {
        const sequence = ++requestSequence;
        box.innerHTML = '<div class="admin-loading">جارٍ تحميل التقييمات...</div>';

        try {
            const payload = await api('/admin/reviews' + query(filters));
            if (sequence !== requestSequence) return;

            const summary = payload.summary ?? {};
            if (summaryBox) {
                summaryBox.innerHTML = metric('إجمالي التقييمات', String(summary.total ?? 0))
                    + metric('بانتظار المراجعة', String(summary.pending ?? 0))
                    + metric('معتمدة', String(summary.approved ?? 0))
                    + metric('مرفوضة', String(summary.rejected ?? 0))
                    + metric('متوسط الدرجات', summary.average_rating === null || summary.average_rating === undefined
                        ? '—' : Number(summary.average_rating).toFixed(1) + ' / 5');
            }

            const resultRows = rows(payload).map(item => {
                const reviewer = item.reviewer ?? {};
                const property = item.property ?? {};
                const moderator = item.moderator ?? {};
                const reviewerRole = role[String(reviewer.role ?? '')] ?? reviewer.role ?? '—';
                const comment = String(item.comment ?? '').trim();
                const decision = item.reviewed_at
                    ? '<strong>' + esc(moderator.full_name ?? 'مشرف محذوف') + '</strong><small>' + esc(date(item.reviewed_at)) + '</small>'
                        + (item.rejection_reason ? '<small class="admin-error">سبب الرفض: ' + esc(String(item.rejection_reason).slice(0, 120)) + '</small>' : '')
                    : '<span class="admin-note">لم يُتخذ قرار</span>';
                const actions = '<button type="button" class="admin-button" data-review-view="' + esc(item.id) + '">التفاصيل</button>'
                    + (item.status === 'pending'
                        ? ' <button type="button" class="admin-button admin-button-primary" data-review-approve="' + esc(item.id) + '">اعتماد</button>'
                            + ' <button type="button" class="admin-button admin-button-danger" data-review-reject="' + esc(item.id) + '">رفض</button>'
                        : '');

                return '<tr><td><strong>' + esc(property.title ?? 'عقار محذوف') + '</strong><small>الكود: ' + esc(property.code ?? '—') + ' · #' + esc(property.id ?? '—') + '</small></td>'
                    + '<td><strong>' + esc(reviewer.full_name ?? 'مستخدم محذوف') + '</strong><small>' + esc(reviewerRole) + '</small><small dir="ltr">' + esc(reviewer.email ?? '—') + '</small></td>'
                    + '<td><strong>' + esc(item.rating) + ' / 5</strong></td>'
                    + '<td>' + esc(comment ? comment.slice(0, 140) + (comment.length > 140 ? '…' : '') : 'بدون تعليق') + '</td>'
                    + '<td>' + badge(String(item.status)) + '</td>'
                    + '<td>' + decision + '</td>'
                    + '<td>' + esc(date(item.created_at)) + '</td>'
                    + '<td class="admin-actions">' + actions + '</td></tr>';
            });

            box.innerHTML = table(['العقار', 'صاحب التقييم', 'الدرجة', 'التعليق', 'الحالة', 'قرار الإدارة', 'تاريخ الإرسال', 'الإجراءات'], resultRows, 'لا توجد تقييمات مطابقة.')
                + pager(pagination(payload), filters.page);
        } catch (error) {
            if (sequence !== requestSequence) return;
            box.innerHTML = '<p class="admin-error">' + esc(error instanceof Error ? error.message : 'تعذر تحميل التقييمات.') + '</p>';
        }
    };

    fromInput?.addEventListener('change', () => {
        if (toInput) toInput.min = fromInput.value;
    });

    form.addEventListener('submit', event => {
        event.preventDefault();
        const values = new FormData(form);
        filters.search = String(values.get('search') ?? '').trim();
        filters.status = String(values.get('status') ?? 'pending');
        filters.property_id = String(values.get('property_id') ?? '');
        filters.rating = String(values.get('rating') ?? '');
        filters.from = String(values.get('from') ?? '');
        filters.to = String(values.get('to') ?? '');
        filters.page = 1;
        void load();
    });

    form.addEventListener('reset', () => {
        window.setTimeout(() => {
            Object.assign(filters, { status: 'pending', search: '', property_id: '', rating: '', from: '', to: '', page: 1 });
            if (toInput) toInput.min = '';
            void load();
        }, 0);
    });

    root.addEventListener('click', async event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        const page = target.closest<HTMLElement>('[data-page]');
        if (page && box.contains(page)) {
            const nextPage = Number(page.dataset.page);
            if (Number.isInteger(nextPage) && nextPage > 0) {
                filters.page = nextPage;
                await load();
            }
            return;
        }

        const view = target.closest<HTMLElement>('[data-review-view]');
        if (view && box.contains(view)) {
            const dialog = modal('تفاصيل التقييم', '<div class="admin-loading">جارٍ تحميل بيانات التقييم...</div>');
            try {
                const payload = await api('/admin/reviews/' + view.dataset.reviewView);
                const item = payload.data?.review;
                if (!item) throw new Error('لم يتم العثور على بيانات التقييم.');
                const body = dialog.querySelector<HTMLElement>('.admin-dialog-body');
                if (body) body.innerHTML = renderDetails(item);
            } catch (error) {
                dialog.querySelector<HTMLElement>('.admin-dialog-body')!.textContent =
                    error instanceof Error ? error.message : 'تعذر تحميل تفاصيل التقييم.';
            }
            return;
        }

        const approve = target.closest<HTMLButtonElement>('[data-review-approve]');
        if (approve && box.contains(approve)) {
            approve.disabled = true;
            try {
                await api('/admin/reviews/' + approve.dataset.reviewApprove + '/approve', 'POST', {});
                toast(root, 'تم اعتماد التقييم ونشره.');
                await load();
            } catch (error) {
                approve.disabled = false;
                toast(root, error instanceof Error ? error.message : 'تعذر اعتماد التقييم.', true);
            }
            return;
        }

        const reject = target.closest<HTMLElement>('[data-review-reject]');
        if (reject && box.contains(reject)) {
            const dialog = modal('رفض التقييم', '<form id="review-reject-form" class="admin-form">'
                + '<label>سبب الرفض<textarea class="admin-textarea" name="reason" minlength="3" maxlength="1000" required></textarea></label>'
                + '<button class="admin-button admin-button-danger" type="submit">تأكيد الرفض</button></form>');
            dialog.querySelector<HTMLFormElement>('#review-reject-form')?.addEventListener('submit', async formEvent => {
                formEvent.preventDefault();
                const rejectForm = formEvent.currentTarget as HTMLFormElement;
                const values = new FormData(rejectForm);
                const submit = rejectForm.querySelector<HTMLButtonElement>('button[type="submit"]');
                if (submit) submit.disabled = true;

                try {
                    await api('/admin/reviews/' + reject.dataset.reviewReject + '/reject', 'POST', {
                        reason: String(values.get('reason') ?? '').trim(),
                    });
                    dialog.close();
                    toast(root, 'تم رفض التقييم وتسجيل السبب.');
                    await load();
                } catch (error) {
                    if (submit) submit.disabled = false;
                    toast(root, error instanceof Error ? error.message : 'تعذر رفض التقييم.', true);
                }
            });
        }
    });

    void load();
}
function genericPage(root: HTMLElement, key: string, title: string, description: string): void {
    const filters: R = { page: 1, status: ['users', 'properties', 'student-documents'].includes(key) ? 'pending' : '', search: '', role: '', login_state: '', gender: '', governorate: '', city: '', property_type: '', housing_type: '', availability_status: '', min_price: '', max_price: '', from: '', to: '', action: '', admin_user_id: '', property_id: '' };
    const filterMarkup = key === 'users'
        ? '<input class="admin-input" type="search" name="search" aria-label="البحث عن مستخدم" placeholder="الاسم أو البريد أو الهاتف أو رقم المستخدم"><select class="admin-select" name="status" aria-label="حالة الحساب"><option value="pending">بانتظار المراجعة</option><option value="approved">مفعّل</option><option value="blocked">محظور</option><option value="all">كل الحالات</option></select><select class="admin-select" name="role" aria-label="دور المستخدم"><option value="">كل الأدوار</option><option value="student">طالب</option><option value="tenant">مستأجر</option><option value="owner">مالك</option><option value="broker">سمسار</option></select><select class="admin-select" name="gender" aria-label="النوع الاجتماعي"><option value="">كل الأنواع</option><option value="male">ذكر</option><option value="female">أنثى</option></select><select class="admin-select" name="governorate" aria-label="المحافظة"><option value="">كل المحافظات</option></select><select class="admin-select" name="login_state" aria-label="حالة الدخول"><option value="">كل حالات الدخول</option><option value="entered">سبق له الدخول</option><option value="never_entered">لم يسجل دخول</option></select><input class="admin-input" type="date" name="from" aria-label="تاريخ التسجيل من"><input class="admin-input" type="date" name="to" aria-label="تاريخ التسجيل إلى">'
        : key === 'properties'
        ? '<input class="admin-input" type="search" name="search" placeholder="العنوان أو الكود أو رقم العقار أو المالك"><select class="admin-select" name="status"><option value="pending">بانتظار المراجعة</option><option value="draft">مسودات غير مرسلة</option><option value="approved">معتمدة</option><option value="cancelled">مرفوضة</option><option value="all">كل الحالات</option></select><select class="admin-select" name="property_type"><option value="">كل أنواع العقارات</option><option value="student">سكن طلاب</option><option value="tenant">شقق عادية</option></select><select class="admin-select" name="housing_type"><option value="">شباب / بنات</option><option value="boys">شباب</option><option value="girls">بنات</option></select><select class="admin-select" name="availability_status"><option value="">كل حالات التوافر</option><option value="available">متاح</option><option value="rented">مؤجر</option></select><select class="admin-select" name="governorate"><option value="">كل المحافظات</option></select><select class="admin-select" name="city" disabled><option value="">اختر المحافظة أولاً</option></select><input class="admin-input" type="number" name="min_price" min="0" step="0.01" placeholder="أقل إيجار شهري"><input class="admin-input" type="number" name="max_price" min="0" step="0.01" placeholder="أعلى إيجار شهري"><input class="admin-input" type="date" name="from" aria-label="تاريخ الإضافة من"><input class="admin-input" type="date" name="to" aria-label="تاريخ الإضافة إلى">'
        : key === 'student-documents'
        ? '<input class="admin-input" type="search" name="search" placeholder="اسم الطالب أو رقم المستخدم أو رقم المستند أو الهاتف أو الكلية أو اسم الملف"><select class="admin-select" name="status"><option value="pending">قيد المراجعة</option><option value="approved">معتمد</option><option value="rejected">مرفوض</option><option value="all">كل الحالات</option></select><select class="admin-select" name="governorate" aria-label="محافظة الطالب"><option value="">كل المحافظات</option></select><input class="admin-input" type="date" name="from" aria-label="تاريخ الرفع من"><input class="admin-input" type="date" name="to" aria-label="تاريخ الرفع إلى">'
        : key === 'bookings'
        ? '<input class="admin-input" type="search" name="search" placeholder="رقم الطلب أو الاسم أو الهاتف أو كود العقار أو المالك"><select class="admin-select" name="status"><option value="all">كل الحالات</option><option value="pending">قيد الانتظار</option><option value="approved">مقبول</option><option value="rejected">مرفوض</option><option value="cancelled">ملغي</option></select><select class="admin-select" name="role"><option value="">كل أنواع مقدمي الطلب</option><option value="student">طالب</option><option value="tenant">مستأجر</option><option value="owner">مالك أو سمسار</option><option value="broker">سمسار فقط</option></select><select class="admin-select" name="governorate" aria-label="محافظة العقار"><option value="">كل المحافظات</option></select><select class="admin-select" name="city" aria-label="مدينة العقار" disabled><option value="">اختر المحافظة أولاً</option></select><input class="admin-input" type="date" name="from" aria-label="تاريخ الطلب من"><input class="admin-input" type="date" name="to" aria-label="تاريخ الطلب إلى">'
        : key === 'reports'
        ? '<input class="admin-input" type="search" name="search" placeholder="رقم البلاغ أو العقار أو الكود أو اسم المبلّغ أو هاتفه أو سبب البلاغ"><select class="admin-select" name="status"><option value="all">كل الحالات</option><option value="open">مفتوح</option><option value="under_review">قيد المراجعة</option><option value="resolved">تم الحل</option><option value="dismissed">مستبعد</option></select><input class="admin-input" name="property_id" type="number" min="1" placeholder="رقم العقار"><select class="admin-select" name="governorate" aria-label="محافظة العقار"><option value="">كل المحافظات</option></select><input class="admin-input" type="date" name="from" aria-label="تاريخ البلاغ من"><input class="admin-input" type="date" name="to" aria-label="تاريخ البلاغ إلى">'
        : key === 'activity'
        ? '<input class="admin-input" type="search" name="search" placeholder="رقم العملية أو اسم المشرف أو البريد أو المسار أو IP">'
            + '<select class="admin-select" name="admin_user_id"><option value="">كل المشرفين</option></select>'
            + '<select class="admin-select" name="action"><option value="">كل العمليات</option><option value="post">إنشاء / إرسال (POST)</option><option value="patch">تعديل جزئي (PATCH)</option><option value="put">تحديث (PUT)</option><option value="delete">حذف (DELETE)</option></select>'
            + '<input class="admin-input" name="from" type="date" aria-label="من تاريخ">'
            + '<input class="admin-input" name="to" type="date" aria-label="إلى تاريخ">'
        : '';
    const manualFlagMarkup = key === 'reports'
        ? '<section class="admin-card"><h2>تسجيل بلاغ / إشارة إدارية</h2><p class="admin-note">استخدمها لتسجيل ملاحظة داخلية على إعلان عند ورود بلاغ خارج التطبيق.</p>'
            + '<form id="manual-report-form" class="admin-form-grid">'
            + '<label>رقم العقار<input class="admin-input" type="number" name="property_id" min="1" required></label>'
            + '<label>سبب البلاغ<input class="admin-input" name="reason" minlength="3" maxlength="120" required placeholder="مثال: بيانات غير دقيقة"></label>'
            + '<label style="grid-column:1/-1">التفاصيل<textarea class="admin-textarea" name="description" maxlength="2000"></textarea></label>'
            + '<button class="admin-button admin-button-primary">تسجيل الإشارة</button></form></section>'
        : '';
    const filterClass = key === 'users' ? 'admin-toolbar admin-user-filters' : key === 'properties' ? 'admin-toolbar admin-property-filters' : key === 'bookings' ? 'admin-toolbar admin-booking-filters' : key === 'student-documents' ? 'admin-toolbar admin-student-document-filters' : key === 'reports' ? 'admin-toolbar admin-report-filters' : 'admin-toolbar';
    const summaryMarkup = key === 'users'
        ? '<div id="user-summary" class="admin-metric-grid admin-user-summary"><div class="admin-loading">جارٍ تحميل الملخص...</div></div>'
        : key === 'properties'
            ? '<div id="property-summary" class="admin-metric-grid admin-property-summary"><div class="admin-loading">جارٍ تحميل ملخص العقارات...</div></div>'
            : key === 'bookings'
                ? '<div id="booking-summary" class="admin-metric-grid admin-booking-summary"><div class="admin-loading">جارٍ تحميل ملخص الحجوزات...</div></div>'
                : key === 'student-documents'
                    ? '<div id="student-document-summary" class="admin-metric-grid admin-student-document-summary"><div class="admin-loading">جارٍ تحميل ملخص مستندات الطلاب...</div></div>'
                    : key === 'reports'
                        ? '<div id="report-summary" class="admin-metric-grid admin-report-summary"><div class="admin-loading">جارٍ تحميل ملخص البلاغات...</div></div>'
                        : key === 'activity'
                            ? '<div id="activity-summary" class="admin-metric-grid admin-activity-summary"><div class="admin-loading">جارٍ تحميل سجل النشاط...</div></div>'
                            : '';
    const filterActions = ['users', 'properties', 'bookings', 'student-documents', 'reports', 'activity'].includes(key) ? '<button type="reset" class="admin-button">مسح الفلاتر</button>' : '';
    shell(root, title, description, manualFlagMarkup + summaryMarkup
        + '<section class="admin-card"><form id="filters" class="' + filterClass + '">' + filterMarkup + '<button type="submit" class="admin-button admin-button-primary">تصفية</button>' + filterActions + '</form><div id="records" class="admin-loading">جارٍ التحميل...</div></section>');
    const form = root.querySelector<HTMLFormElement>('#filters'); const box = root.querySelector<HTMLElement>('#records');
    if (!form || !box) return;
    if (key === 'users') {
        const governorateSelect = form.querySelector<HTMLSelectElement>('[name="governorate"]');
        if (governorateSelect) {
            void api('/lookups/governorates').then(payload => {
                const selected = governorateSelect.value;
                const options = rows(payload).map(item => '<option value="' + esc(item.value) + '">' + esc(item.label) + '</option>').join('');
                governorateSelect.innerHTML = '<option value="">كل المحافظات</option>' + options;
                governorateSelect.value = selected;
            }).catch(() => undefined);
        }
    }
    if (key === 'properties') {
        const governorateSelect = form.querySelector<HTMLSelectElement>('[name="governorate"]');
        const citySelect = form.querySelector<HTMLSelectElement>('[name="city"]');
        const loadCities = async (governorate: string, selectedCity = ''): Promise<void> => {
            if (!citySelect) return;
            if (!governorate) {
                citySelect.innerHTML = '<option value="">اختر المحافظة أولاً</option>';
                citySelect.disabled = true;
                return;
            }

            citySelect.disabled = true;
            citySelect.innerHTML = '<option value="">جارٍ تحميل المدن...</option>';

            try {
                const payload = await api('/lookups/cities' + query({ governorate }));
                citySelect.innerHTML = '<option value="">كل المدن والمراكز</option>'
                    + rows(payload).map(item => '<option value="' + esc(item.value) + '">' + esc(item.label) + '</option>').join('');
                citySelect.value = selectedCity;
                citySelect.disabled = false;
            } catch (error) {
                citySelect.innerHTML = '<option value="">تعذر تحميل المدن</option>';
                toast(root, error instanceof Error ? error.message : 'تعذر تحميل المدن.', true);
            }
        };

        if (governorateSelect) {
            void api('/lookups/governorates').then(payload => {
                governorateSelect.innerHTML = '<option value="">كل المحافظات</option>'
                    + rows(payload).map(item => '<option value="' + esc(item.value) + '">' + esc(item.label) + '</option>').join('');
                governorateSelect.value = filters.governorate;
                if (governorateSelect.value) void loadCities(governorateSelect.value, filters.city);
            }).catch(error => toast(root, error instanceof Error ? error.message : 'تعذر تحميل المحافظات.', true));

            governorateSelect.addEventListener('change', () => {
                filters.governorate = governorateSelect.value;
                filters.city = '';
                void loadCities(governorateSelect.value);
            });
        }
    }
    if (key === 'reports') {
        const governorateSelect = form.querySelector<HTMLSelectElement>('[name="governorate"]');
        if (governorateSelect) {
            void api('/lookups/governorates').then(payload => {
                governorateSelect.innerHTML = '<option value="">كل المحافظات</option>'
                    + rows(payload).map(item => '<option value="' + esc(item.value) + '">' + esc(item.label) + '</option>').join('');
                governorateSelect.value = filters.governorate;
            }).catch(error => toast(root, error instanceof Error ? error.message : 'تعذر تحميل المحافظات.', true));
        }
    }
    if (key === 'student-documents') {
        const governorateSelect = form.querySelector<HTMLSelectElement>('[name="governorate"]');
        if (governorateSelect) {
            void api('/lookups/governorates').then(payload => {
                governorateSelect.innerHTML = '<option value="">كل المحافظات</option>'
                    + rows(payload).map(item => '<option value="' + esc(item.value) + '">' + esc(item.label) + '</option>').join('');
                governorateSelect.value = filters.governorate;
            }).catch(error => toast(root, error instanceof Error ? error.message : 'تعذر تحميل المحافظات.', true));
        }
    }
    if (key === 'bookings') {
        const governorateSelect = form.querySelector<HTMLSelectElement>('[name="governorate"]');
        const citySelect = form.querySelector<HTMLSelectElement>('[name="city"]');
        const loadCities = async (governorate: string, selectedCity = ''): Promise<void> => {
            if (!citySelect) return;
            if (!governorate) {
                citySelect.innerHTML = '<option value="">اختر المحافظة أولاً</option>';
                citySelect.disabled = true;
                return;
            }

            citySelect.disabled = true;
            citySelect.innerHTML = '<option value="">جارٍ تحميل المدن...</option>';

            try {
                const payload = await api('/lookups/cities' + query({ governorate }));
                citySelect.innerHTML = '<option value="">كل المدن والمراكز</option>'
                    + rows(payload).map(item => '<option value="' + esc(item.value) + '">' + esc(item.label) + '</option>').join('');
                citySelect.value = selectedCity;
                citySelect.disabled = false;
            } catch (error) {
                citySelect.innerHTML = '<option value="">تعذر تحميل المدن</option>';
                toast(root, error instanceof Error ? error.message : 'تعذر تحميل المدن.', true);
            }
        };

        if (governorateSelect) {
            void api('/lookups/governorates').then(payload => {
                governorateSelect.innerHTML = '<option value="">كل المحافظات</option>'
                    + rows(payload).map(item => '<option value="' + esc(item.value) + '">' + esc(item.label) + '</option>').join('');
                governorateSelect.value = filters.governorate;
                if (governorateSelect.value) void loadCities(governorateSelect.value, filters.city);
            }).catch(error => toast(root, error instanceof Error ? error.message : 'تعذر تحميل المحافظات.', true));

            governorateSelect.addEventListener('change', () => {
                filters.governorate = governorateSelect.value;
                filters.city = '';
                void loadCities(governorateSelect.value);
            });
        }
    }
    const endpoint: Record<string, string> = { users: '/admin/users', properties: '/admin/properties', bookings: '/admin/bookings', 'student-documents': '/admin/student-documents', reports: '/admin/reports', amenities: '/admin/amenities', activity: '/admin/activity' };
    const load = async (): Promise<void> => {
        try {
            const p = await api(endpoint[key] + query(filters));
            if (key === 'activity') {
                const adminSelect = form.querySelector<HTMLSelectElement>('[name="admin_user_id"]');
                if (adminSelect) {
                    const selectedAdmin = String(filters.admin_user_id ?? '');
                    adminSelect.innerHTML = '<option value="">كل المشرفين</option>'
                        + (Array.isArray(p.admins) ? p.admins : []).map((admin: R) => '<option value="' + esc(admin.id) + '">' + esc(admin.name) + '</option>').join('');
                    adminSelect.value = selectedAdmin;
                }

                const summary = p.summary ?? {};
                const summaryBox = root.querySelector<HTMLElement>('#activity-summary');
                if (summaryBox) {
                    summaryBox.innerHTML = metric('إجمالي العمليات', String(summary.total ?? 0))
                        + metric('عدد المشرفين', String(summary.admins ?? 0))
                        + metric('آخر نشاط', summary.latest_at ? date(summary.latest_at) : 'لا يوجد');
                }
            } else if (key === 'users') {
                const summary = p.summary ?? {};
                const summaryBox = root.querySelector<HTMLElement>('#user-summary');
                if (summaryBox) {
                    summaryBox.innerHTML = metric('إجمالي المستخدمين', String(summary.total ?? 0))
                        + metric('بانتظار الاعتماد', String(summary.pending ?? 0))
                        + metric('حسابات مفعّلة', String(summary.approved ?? 0))
                        + metric('حسابات محظورة', String(summary.blocked ?? 0));
                }
            } else if (key === 'properties') {
                const summary = p.summary ?? {};
                const summaryBox = root.querySelector<HTMLElement>('#property-summary');
                if (summaryBox) {
                    summaryBox.innerHTML = metric('إجمالي العقارات', String(summary.total ?? 0))
                        + metric('مسودات غير مرسلة', String(summary.drafts ?? 0))
                        + metric('بانتظار المراجعة', String(summary.pending ?? 0))
                        + metric('عقارات معتمدة', String(summary.approved ?? 0))
                        + metric('عقارات مرفوضة', String(summary.cancelled ?? 0))
                        + metric('متاحة للإيجار', String(summary.available ?? 0));
                }
            } else if (key === 'bookings') {
                const summary = p.summary ?? {};
                const summaryBox = root.querySelector<HTMLElement>('#booking-summary');
                if (summaryBox) {
                    summaryBox.innerHTML = metric('إجمالي الطلبات', String(summary.total ?? 0))
                        + metric('قيد الانتظار', String(summary.pending ?? 0))
                        + metric('مقبولة', String(summary.approved ?? 0))
                        + metric('مرفوضة', String(summary.rejected ?? 0))
                        + metric('ملغاة', String(summary.cancelled ?? 0));
                }
            } else if (key === 'student-documents') {
                const summary = p.summary ?? {};
                const summaryBox = root.querySelector<HTMLElement>('#student-document-summary');
                if (summaryBox) {
                    summaryBox.innerHTML = metric('إجمالي المستندات', String(summary.total ?? 0))
                        + metric('بانتظار المراجعة', String(summary.pending ?? 0))
                        + metric('مستندات معتمدة', String(summary.approved ?? 0))
                        + metric('مستندات مرفوضة', String(summary.rejected ?? 0));
                }
            } else if (key === 'reports') {
                const summary = p.summary ?? {};
                const summaryBox = root.querySelector<HTMLElement>('#report-summary');
                if (summaryBox) {
                    summaryBox.innerHTML = metric('إجمالي البلاغات', String(summary.total ?? 0))
                        + metric('مفتوحة', String(summary.open ?? 0))
                        + metric('قيد المراجعة', String(summary.under_review ?? 0))
                        + metric('تم حلها', String(summary.resolved ?? 0))
                        + metric('مستبعدة', String(summary.dismissed ?? 0));
                }
            }
            const resultRows = rows(p).map(item => rowFor(key, item));
            const headers: Record<string, string[]> = {
                users: ['المستخدم', 'الدور', 'النوع الاجتماعي', 'الهاتف', 'المحافظة', 'تاريخ التسجيل', 'الحالة', 'آخر دخول', 'إجراء'],
                properties: ['العقار', 'المالك', 'الموقع', 'التصنيف', 'السعة', 'الإيجار الشهري', 'الحالة', 'التوافر', 'المشاهدات', 'تاريخ الإضافة', 'إجراء'],
                bookings: ['رقم الطلب وتاريخه', 'مقدم الطلب', 'العقار والموقع', 'الإيجار الشهري', 'المالك', 'حالة الطلب', 'التفاصيل'],
                'student-documents': ['رقم المستند وتاريخ الرفع', 'بيانات الطالب', 'الكلية والمحافظة', 'الملف', 'حالة المراجعة', 'إجراء'],
                reports: ['رقم البلاغ وتاريخه', 'العقار وموقعه', 'المبلّغ / منشئ الإشارة', 'سبب البلاغ', 'الحالة', 'إجراء'],
                amenities: ['العربية', 'English', 'الأيقونة', 'الحالة'],
                activity: ['رقم العملية', 'المشرف', 'العملية', 'المسار', 'النتيجة', 'IP', 'التاريخ'],
            };
            box.innerHTML = table(headers[key], resultRows, 'لا توجد نتائج مطابقة.') + pager(pagination(p), filters.page);
        } catch (error) { box.innerHTML = '<p class="admin-error">' + esc(error instanceof Error ? error.message : 'تعذر تحميل البيانات.') + '</p>'; }
    };
    form.addEventListener('submit', e => { e.preventDefault(); const d = new FormData(form); d.forEach((v, k) => { filters[k] = String(v); }); filters.page = 1; void load(); });
    if (key === 'users') {
        form.addEventListener('reset', () => {
            window.setTimeout(() => {
                Object.assign(filters, { page: 1, status: 'pending', search: '', role: '', login_state: '', gender: '', governorate: '', from: '', to: '' });
                void load();
            }, 0);
        });
    }
    if (key === 'reports') {
        form.addEventListener('reset', () => {
            window.setTimeout(() => {
                Object.assign(filters, {
                    page: 1,
                    status: 'all',
                    search: '',
                    property_id: '',
                    governorate: '',
                    from: '',
                    to: '',
                });
                void load();
            }, 0);
        });
    }
    if (key === 'student-documents') {
        form.addEventListener('reset', () => {
            window.setTimeout(() => {
                Object.assign(filters, {
                    page: 1,
                    status: 'pending',
                    search: '',
                    governorate: '',
                    from: '',
                    to: '',
                });
                void load();
            }, 0);
        });
    }
    if (key === 'bookings') {
        form.addEventListener('reset', () => {
            window.setTimeout(() => {
                Object.assign(filters, {
                    page: 1,
                    status: 'all',
                    search: '',
                    role: '',
                    governorate: '',
                    city: '',
                    from: '',
                    to: '',
                });
                const citySelect = form.querySelector<HTMLSelectElement>('[name="city"]');
                if (citySelect) {
                    citySelect.innerHTML = '<option value="">اختر المحافظة أولاً</option>';
                    citySelect.disabled = true;
                }
                void load();
            }, 0);
        });
    }

    if (key === 'activity') {
        form.addEventListener('reset', () => {
            window.setTimeout(() => {
                Object.assign(filters, {
                    page: 1,
                    search: '',
                    admin_user_id: '',
                    action: '',
                    from: '',
                    to: '',
                });
                void load();
            }, 0);
        });
    }
    if (key === 'properties') {
        form.addEventListener('reset', () => {
            window.setTimeout(() => {
                Object.assign(filters, {
                    page: 1,
                    status: 'pending',
                    search: '',
                    governorate: '',
                    city: '',
                    property_type: '',
                    housing_type: '',
                    availability_status: '',
                    min_price: '',
                    max_price: '',
                    from: '',
                    to: '',
                });
                const citySelect = form.querySelector<HTMLSelectElement>('[name="city"]');
                if (citySelect) {
                    citySelect.innerHTML = '<option value="">اختر المحافظة أولاً</option>';
                    citySelect.disabled = true;
                }
                void load();
            }, 0);
        });
    }
    const manualFlagForm = root.querySelector<HTMLFormElement>('#manual-report-form');
    manualFlagForm?.addEventListener('submit', async event => {
        event.preventDefault();
        const values = new FormData(manualFlagForm);
        const propertyId = Number(values.get('property_id'));
        const reason = String(values.get('reason') ?? '').trim();
        const description = String(values.get('description') ?? '').trim();
        const submit = manualFlagForm.querySelector<HTMLButtonElement>('button[type="submit"],button:not([type])');
        if (submit) submit.disabled = true;
        try {
            await api('/admin/reports', 'POST', {
                property_id: propertyId,
                reason,
                description: description || null,
            });
            manualFlagForm.reset();
            Object.assign(filters, {
                page: 1,
                status: 'all',
                search: '',
                property_id: String(propertyId),
                governorate: '',
                from: '',
                to: '',
            });
            const statusInput = form.querySelector<HTMLSelectElement>('[name="status"]');
            const propertyInput = form.querySelector<HTMLInputElement>('[name="property_id"]');
            const searchInput = form.querySelector<HTMLInputElement>('[name="search"]');
            const governorateInput = form.querySelector<HTMLSelectElement>('[name="governorate"]');
            const fromInput = form.querySelector<HTMLInputElement>('[name="from"]');
            const toInput = form.querySelector<HTMLInputElement>('[name="to"]');
            if (statusInput) statusInput.value = 'all';
            if (propertyInput) propertyInput.value = String(propertyId);
            if (searchInput) searchInput.value = '';
            if (governorateInput) governorateInput.value = '';
            if (fromInput) fromInput.value = '';
            if (toInput) toInput.value = '';
            toast(root, 'تم تسجيل الإشارة الإدارية.');
            await load();
        } catch (error) {
            toast(root, error instanceof Error ? error.message : 'تعذر تسجيل الإشارة.', true);
        } finally {
            if (submit) submit.disabled = false;
        }
    });
    root.addEventListener('click', async e => {
        const t = e.target; if (!(t instanceof HTMLElement)) return;
        const pg = t.closest<HTMLElement>('[data-page]'); if (pg && box.contains(pg)) { filters.page = Number(pg.dataset.page); await load(); return; }
        await action(root, key, t, load);
    });
    void load();
}

function amenitiesPage(root: HTMLElement): void {
    shell(root, 'إدارة المرافق', 'إدارة المرافق المتاحة في نماذج العقارات، ومراجعة العقارات المرتبطة بكل مرفق قبل الحذف.',
        '<section class="admin-card"><h2>إضافة مرفق جديد</h2><form id="amenity-create" class="admin-form-grid">'
        + '<label>الاسم بالعربية<input class="admin-input" name="name_ar" required maxlength="150" placeholder="مثال: إنترنت"></label>'
        + '<label>الاسم بالإنجليزية<input class="admin-input" name="name_en" maxlength="150" placeholder="Internet"></label>'
        + '<label>اسم الأيقونة<input class="admin-input" name="icon" maxlength="100" placeholder="wifi"></label>'
        + '<label class="admin-check"><input type="checkbox" name="is_active" checked> مرفق نشط</label>'
        + '<button type="submit" class="admin-button admin-button-primary">إضافة المرفق</button>'
        + '<p class="admin-note amenity-form-note">المرفق النشط يظهر عند إضافة أو تعديل العقارات. إيقافه لا يحذف ارتباطه بالعقارات الموجودة.</p></form></section>'
        + '<section class="amenity-metrics" id="amenity-stats" aria-live="polite"><div class="admin-loading">جارٍ تحميل الإحصائيات...</div></section>'
        + '<section class="admin-card"><h2>قائمة المرافق</h2><form id="amenity-filters" class="amenity-filters">'
        + '<label>بحث<input class="admin-input" name="search" placeholder="الاسم العربي أو الإنجليزي أو الأيقونة أو رقم المرفق"></label>'
        + '<label>الحالة<select class="admin-select" name="status"><option value="all">كل الحالات</option><option value="active">نشط</option><option value="inactive">متوقف</option></select></label>'
        + '<label>الاستخدام<select class="admin-select" name="usage"><option value="all">كل المرافق</option><option value="used">مرتبط بعقارات</option><option value="unused">غير مستخدم</option></select></label>'
        + '<div class="amenity-filter-actions"><button type="submit" class="admin-button admin-button-primary">تطبيق</button>'
        + '<button type="button" class="admin-button" id="amenity-reset">إعادة ضبط</button></div></form>'
        + '<div id="amenity-list" class="admin-loading">جارٍ تحميل المرافق...</div></section>');

    const createForm = root.querySelector<HTMLFormElement>('#amenity-create');
    const filterForm = root.querySelector<HTMLFormElement>('#amenity-filters');
    const stats = root.querySelector<HTMLElement>('#amenity-stats');
    const box = root.querySelector<HTMLElement>('#amenity-list');
    const reset = root.querySelector<HTMLButtonElement>('#amenity-reset');
    if (!createForm || !filterForm || !stats || !box) return;

    const filters: R = { page: 1, search: '', status: 'all', usage: 'all' };
    const filterValue = (name: string): string => {
        const input = filterForm.elements.namedItem(name);
        return input instanceof HTMLInputElement || input instanceof HTMLSelectElement ? input.value : '';
    };
    const setFilterValues = (): void => {
        const search = filterForm.elements.namedItem('search');
        const status = filterForm.elements.namedItem('status');
        const usage = filterForm.elements.namedItem('usage');
        if (search instanceof HTMLInputElement) search.value = filters.search;
        if (status instanceof HTMLSelectElement) status.value = filters.status;
        if (usage instanceof HTMLSelectElement) usage.value = filters.usage;
    };
    const renderSummary = (summary: R): void => {
        const cards = [
            { label: 'إجمالي المرافق', value: summary.total ?? 0, note: 'كل المرافق المسجلة' },
            { label: 'مرافق نشطة', value: summary.active ?? 0, note: 'تظهر في نماذج العقارات' },
            { label: 'مرافق متوقفة', value: summary.inactive ?? 0, note: 'مخفية عن الإضافات الجديدة' },
            { label: 'مستخدمة في عقارات', value: summary.used ?? 0, note: 'لها ارتباطات محفوظة' },
        ];
        stats.innerHTML = cards.map(card => '<article class="amenity-metric"><span>' + esc(card.label) + '</span>'
            + '<strong>' + esc(new Intl.NumberFormat('ar-EG').format(Number(card.value))) + '</strong>'
            + '<small>' + esc(card.note) + '</small></article>').join('');
    };

    const load = async (): Promise<void> => {
        box.innerHTML = '<div class="admin-loading">جارٍ تحميل المرافق...</div>';
        try {
            const response = await api('/admin/amenities' + query(filters));
            renderSummary(response.summary ?? {});
            const items = rows(response);
            const resultRows = items.map(item => {
                const usageCount = Number(item.properties_count ?? 0);
                const usageText = new Intl.NumberFormat('ar-EG').format(usageCount);
                const active = Boolean(item.is_active);
                return '<tr><td><strong>' + esc(item.name_ar) + '</strong><small>#' + esc(item.id) + '</small></td>'
                    + '<td>' + esc(item.name_en) + '</td>'
                    + '<td><span class="amenity-icon-name">' + (item.icon ? esc(item.icon) : '—') + '</span></td>'
                    + '<td><strong>' + usageText + '</strong><small>' + (usageCount === 1 ? 'عقار مرتبط' : 'عقارات مرتبطة') + '</small></td>'
                    + '<td><span class="admin-status ' + (active ? 'good' : 'neutral') + '">' + (active ? 'نشط' : 'متوقف') + '</span></td>'
                    + '<td class="admin-actions">'
                    + '<button type="button" class="admin-button" data-amenity-edit="' + esc(item.id) + '"'
                    + ' data-ar="' + esc(item.name_ar) + '" data-en="' + esc(item.name_en) + '"'
                    + ' data-icon="' + esc(item.icon) + '" data-active="' + String(active) + '">تعديل</button>'
                    + '<button type="button" class="admin-button" data-amenity-toggle="' + esc(item.id) + '"'
                    + ' data-ar="' + esc(item.name_ar) + '" data-en="' + esc(item.name_en) + '"'
                    + ' data-icon="' + esc(item.icon) + '" data-active="' + String(active) + '">'
                    + (active ? 'إيقاف' : 'تفعيل') + '</button>'
                    + '<button type="button" class="admin-button admin-button-danger" data-amenity-delete="' + esc(item.id) + '"'
                    + (usageCount > 0 ? ' disabled title="لا يمكن حذف مرفق مرتبط بعقار؛ عطّله بدلًا من ذلك."' : '') + '>حذف</button>'
                    + '</td></tr>';
            });
            box.innerHTML = table(['المرفق', 'الاسم بالإنجليزية', 'الأيقونة', 'الاستخدام', 'الحالة', 'الإجراءات'], resultRows, 'لا توجد مرافق مطابقة للفلاتر.')
                + pager(pagination(response), Number(pagination(response).current_page ?? filters.page));
        } catch (error) {
            stats.innerHTML = '';
            box.innerHTML = '<p class="admin-error">' + esc(error instanceof Error ? error.message : 'تعذر تحميل المرافق.') + '</p>';
        }
    };

    createForm.addEventListener('submit', async event => {
        event.preventDefault();
        const values = new FormData(createForm);
        const submit = createForm.querySelector<HTMLButtonElement>('button[type="submit"]');
        if (submit) submit.disabled = true;
        try {
            await api('/admin/amenities', 'POST', {
                name_ar: String(values.get('name_ar') ?? '').trim(),
                name_en: String(values.get('name_en') ?? '').trim() || null,
                icon: String(values.get('icon') ?? '').trim() || null,
                is_active: values.get('is_active') === 'on',
            });
            createForm.reset();
            const active = createForm.querySelector<HTMLInputElement>('[name="is_active"]');
            if (active) active.checked = true;
            filters.page = 1;
            toast(root, 'تمت إضافة المرفق.');
            await load();
        } catch (error) {
            toast(root, error instanceof Error ? error.message : 'تعذرت إضافة المرفق.', true);
        } finally {
            if (submit) submit.disabled = false;
        }
    });

    filterForm.addEventListener('submit', event => {
        event.preventDefault();
        filters.search = filterValue('search').trim();
        filters.status = filterValue('status') || 'all';
        filters.usage = filterValue('usage') || 'all';
        filters.page = 1;
        void load();
    });

    reset?.addEventListener('click', () => {
        Object.assign(filters, { page: 1, search: '', status: 'all', usage: 'all' });
        filterForm.reset();
        setFilterValues();
        void load();
    });

    root.addEventListener('click', async event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        const pageButton = target.closest<HTMLElement>('[data-page]');
        if (pageButton && box.contains(pageButton)) {
            filters.page = Number(pageButton.dataset.page);
            await load();
            return;
        }

        const edit = target.closest<HTMLElement>('[data-amenity-edit]');
        if (edit) {
            const amenityId = Number(edit.dataset.amenityEdit);
            const dialog = modal('تعديل المرفق', '<form id="amenity-edit-form" class="admin-form">'
                + '<label>الاسم بالعربية<input class="admin-input" name="name_ar" required maxlength="150" value="' + esc(edit.dataset.ar) + '"></label>'
                + '<label>الاسم بالإنجليزية<input class="admin-input" name="name_en" maxlength="150" value="' + esc(edit.dataset.en) + '"></label>'
                + '<label>اسم الأيقونة<input class="admin-input" name="icon" maxlength="100" value="' + esc(edit.dataset.icon) + '"></label>'
                + '<label class="admin-check"><input type="checkbox" name="is_active" ' + (edit.dataset.active === 'true' ? 'checked' : '') + '> مرفق نشط</label>'
                + '<button type="submit" class="admin-button admin-button-primary">حفظ التغييرات</button></form>');
            dialog.querySelector<HTMLFormElement>('#amenity-edit-form')?.addEventListener('submit', async formEvent => {
                formEvent.preventDefault();
                const form = formEvent.currentTarget as HTMLFormElement;
                const values = new FormData(form);
                const submit = form.querySelector<HTMLButtonElement>('button[type="submit"]');
                if (submit) submit.disabled = true;
                try {
                    await api('/admin/amenities/' + amenityId, 'PATCH', {
                        name_ar: String(values.get('name_ar') ?? '').trim(),
                        name_en: String(values.get('name_en') ?? '').trim() || null,
                        icon: String(values.get('icon') ?? '').trim() || null,
                        is_active: values.get('is_active') === 'on',
                    });
                    dialog.close();
                    toast(root, 'تم تحديث المرفق.');
                    await load();
                } catch (error) {
                    toast(root, error instanceof Error ? error.message : 'تعذر تحديث المرفق.', true);
                    if (submit) submit.disabled = false;
                }
            });
            return;
        }

        const toggle = target.closest<HTMLButtonElement>('[data-amenity-toggle]');
        if (toggle) {
            const isActive = toggle.dataset.active === 'true';
            const confirmed = !isActive || window.confirm('سيتم إيقاف المرفق عن الإضافات الجديدة مع الاحتفاظ بارتباطاته بالعقارات. متابعة؟');
            if (!confirmed) return;
            toggle.disabled = true;
            try {
                await api('/admin/amenities/' + toggle.dataset.amenityToggle, 'PATCH', {
                    name_ar: toggle.dataset.ar ?? '',
                    name_en: toggle.dataset.en || null,
                    icon: toggle.dataset.icon || null,
                    is_active: !isActive,
                });
                toast(root, isActive ? 'تم إيقاف المرفق مع الاحتفاظ ببياناته.' : 'تم تفعيل المرفق.');
                await load();
            } catch (error) {
                toast(root, error instanceof Error ? error.message : 'تعذر تغيير حالة المرفق.', true);
                toggle.disabled = false;
            }
            return;
        }

        const remove = target.closest<HTMLButtonElement>('[data-amenity-delete]');
        if (remove && !remove.disabled && window.confirm('حذف هذا المرفق نهائيًا؟ لا يمكن التراجع عن الحذف.')) {
            remove.disabled = true;
            try {
                await api('/admin/amenities/' + remove.dataset.amenityDelete, 'DELETE');
                toast(root, 'تم حذف المرفق.');
                await load();
            } catch (error) {
                toast(root, error instanceof Error ? error.message : 'تعذر حذف المرفق.', true);
                remove.disabled = false;
            }
        }
    });

    setFilterValues();
    void load();
}
function rowFor(key: string, x: R): string {
    if (key === 'users') {
        const activationLabel = x.status === 'blocked' ? 'إعادة تفعيل' : 'اعتماد الحساب';
        const activationButton = x.status !== 'approved'
            ? '<button type="button" class="admin-button admin-button-primary" data-user-approve="' + x.id + '" data-user-status="' + esc(x.status) + '">' + activationLabel + '</button>'
            : '';
        const blockButton = '<button type="button" class="admin-button admin-button-danger" data-user-block="' + x.id
            + '" data-user-status="' + esc(x.status) + '" data-user-block-reason="' + esc(x.blocked_reason ?? '') + '">'
            + (x.status === 'blocked'
                ? (String(x.blocked_reason ?? '').trim() ? 'تعديل سبب الحظر' : 'إضافة سبب الحظر')
                : 'حظر')
            + '</button>';
        return '<tr><td><strong>' + esc(x.full_name) + '</strong><small>#' + esc(x.id) + ' · ' + esc(x.email) + '</small></td>'
            + '<td>' + esc(role[x.role] ?? x.role) + '</td><td>' + genderLabel(x.gender) + '</td>'
            + '<td dir="ltr">' + esc(x.phone) + '</td><td>' + esc(x.governorate) + '</td>'
            + '<td>' + esc(date(x.created_at)) + '</td><td>' + accountBadge(x.status) + '</td>'
            + '<td>' + (x.last_login_at ? esc(date(x.last_login_at)) : '<span class="admin-muted">لم يسجل دخول</span>') + '</td>'
            + '<td class="admin-actions"><button type="button" class="admin-button" data-user-view="' + x.id + '">تفاصيل</button>' + activationButton + blockButton + '</td></tr>';
    }
    if (key === 'properties') {
        const location = [x.city, x.governorate, x.district].filter(Boolean).map(value => esc(value)).join(' · ') || '—';
        const category = propertyTypeLabel(x.property_type)
            + (x.property_type === 'student' && x.housing_type ? '<small>' + esc(housingTypeLabel(x.housing_type)) + '</small>' : '');
        const capacity = x.property_type === 'student' && x.capacity !== null
            ? esc(x.capacity) + ' أماكن' + '<small>المتاح: ' + esc(x.available_spots ?? '—') + '</small>'
            : '—';
        const availability = x.status === 'approved'
            ? '<span class="admin-status ' + (x.availability_status === 'rented' ? 'bad' : 'good') + '">' + esc(availabilityLabel(x.availability_status)) + '</span>'
            : '<span class="admin-muted">—</span>';

        return '<tr><td><strong>' + esc(x.title) + '</strong><small>' + esc(x.code) + ' · #' + esc(x.id) + '</small></td>'
            + '<td>' + esc(x.owner?.full_name) + '<small dir="ltr">' + esc(x.owner?.phone) + '</small></td>'
            + '<td>' + location + '</td><td>' + category + '</td><td>' + capacity + '</td>'
            + '<td>' + esc(money(x.monthly_price)) + '</td><td>' + propertyBadge(x) + '</td>'
            + '<td>' + availability + '</td><td>' + esc(new Intl.NumberFormat('ar-EG').format(Number(x.views_count ?? 0))) + '</td>'
            + '<td>' + esc(date(x.created_at)) + '</td>'
            + '<td><button type="button" class="admin-button" data-property-view="' + esc(x.id) + '">تفاصيل</button></td></tr>';
    }
    if (key === 'bookings') {
        const requester = x.requester ?? {};
        const property = x.property ?? {};
        const owner = x.owner ?? {};
        const location = [property.city, property.governorate, property.district].filter(Boolean).map(value => esc(value)).join(' · ') || '—';
        const category = property.property_type === 'student'
            ? 'سكن طلاب · ' + housingTypeLabel(property.housing_type)
            : propertyTypeLabel(property.property_type);
        return '<tr><td><strong>#' + esc(x.id) + '</strong><small>' + esc(date(x.created_at)) + '</small></td>'
            + '<td><strong>' + esc(requester.name) + '</strong><small>' + esc(role[requester.role] ?? requester.role) + ' · #' + esc(requester.id) + '</small><small dir="ltr">' + esc(requester.phone) + '</small><small>' + esc(requester.governorate) + '</small></td>'
            + '<td><strong>' + esc(property.title) + '</strong><small>' + esc(property.code) + ' · #' + esc(property.id) + '</small><small>' + location + '</small><small>' + esc(category) + '</small></td>'
            + '<td><strong>' + esc(money(property.monthly_price)) + '</strong></td>'
            + '<td><strong>' + esc(owner.name) + '</strong><small dir="ltr">' + esc(owner.phone) + '</small></td>'
            + '<td>' + bookingBadge(String(x.status ?? '')) + '</td>'
            + '<td><button type="button" class="admin-button" data-booking-view="' + esc(x.id) + '">تفاصيل</button></td></tr>';
    }
    if (key === 'student-documents') {
        const student = x.student ?? {};
        const reviewerName = x.reviewed_by_admin?.full_name ?? '';
        const actions = '<div class="admin-actions">'
            + '<button type="button" class="admin-button" data-doc-details="' + esc(x.id) + '"'
            + ' data-student-name="' + esc(student.full_name) + '" data-student-id="' + esc(student.id) + '"'
            + ' data-student-email="' + esc(student.email) + '" data-student-phone="' + esc(student.phone) + '"'
            + ' data-student-gender="' + esc(genderLabels[student.gender] ?? '—') + '"'
            + ' data-student-status="' + esc(accountState[student.status] ?? student.status) + '"'
            + ' data-college="' + esc(student.college) + '" data-governorate="' + esc(student.governorate) + '"'
            + ' data-verification-status="' + esc(state[student.verification_status] ?? student.verification_status) + '"'
            + ' data-student-verified-at="' + esc(date(student.verified_at)) + '"'
            + ' data-file-name="' + esc(x.original_name) + '" data-mime-type="' + esc(x.mime_type) + '"'
            + ' data-file-size="' + esc(bytesLabel(x.size_bytes)) + '" data-file-checksum="' + esc(x.checksum_sha256) + '" data-uploaded-at="' + esc(date(x.created_at)) + '"'
            + ' data-reviewed-at="' + esc(date(x.reviewed_at)) + '" data-reviewer="' + esc(reviewerName) + '"'
            + ' data-rejection-reason="' + esc(x.rejection_reason) + '" data-url="' + esc(x.file_url) + '">تفاصيل</button>'
            + '<button type="button" class="admin-button" data-doc-open="' + esc(x.id) + '" data-url="' + esc(x.file_url) + '" data-file-name="' + esc(x.original_name) + '">فتح الملف</button>'
            + (x.review_status === 'pending'
                ? '<button type="button" class="admin-button admin-button-primary" data-doc-approve="' + esc(x.id) + '" data-student-name="' + esc(student.full_name) + '">اعتماد</button>'
                    + '<button type="button" class="admin-button admin-button-danger" data-doc-reject="' + esc(x.id) + '" data-student-name="' + esc(student.full_name) + '">رفض</button>'
                : '')
            + '</div>';
        const reviewNote = x.review_status === 'rejected' && x.rejection_reason
            ? '<small class="admin-document-rejection">السبب: ' + esc(x.rejection_reason) + '</small>'
            : x.reviewed_at ? '<small>آخر مراجعة: ' + esc(date(x.reviewed_at)) + '</small>' : '';
        return '<tr><td><strong>#' + esc(x.id) + '</strong><small>رفع: ' + esc(date(x.created_at)) + '</small></td>'
            + '<td><strong>' + esc(student.full_name) + '</strong><small>رقم المستخدم: #' + esc(student.id) + '</small><small>' + esc(student.email) + '</small><small dir="ltr">' + esc(student.phone) + '</small><small>حالة التحقق: ' + esc(({ pending: 'قيد المراجعة', approved: 'معتمد', rejected: 'مرفوض' } as R)[student.verification_status] ?? '—') + '</small></td>'
            + '<td><strong>' + esc(student.college) + '</strong><small>' + esc(student.governorate) + '</small></td>'
            + '<td><strong>' + esc(x.original_name) + '</strong><small>' + esc(documentTypeLabel(x.mime_type)) + ' · ' + esc(bytesLabel(x.size_bytes)) + '</small></td>'
            + '<td>' + verificationBadge(String(x.review_status ?? '')) + reviewNote + '</td><td>' + actions + '</td></tr>';
    }
    if (key === 'reports') {
        const property = x.property ?? {};
        const reporter = x.reporter ?? {};
        const manual = !reporter.id;
        const location = [property.city, property.governorate, property.district].filter(Boolean).map(value => esc(value)).join(' · ');
        const snippet = String(x.description ?? '').trim();
        const summary = snippet.length > 110 ? snippet.slice(0, 110) + '…' : snippet;
        const source = manual
            ? '<strong>' + esc(x.created_by_admin?.full_name ?? 'إشارة إدارية') + '</strong><small>بلاغ / إشارة داخلية</small>'
            : '<strong>' + esc(reporter.full_name) + '</strong><small>' + esc(role[reporter.role] ?? reporter.role) + ' · #' + esc(reporter.id) + '</small><small dir="ltr">' + esc(reporter.phone) + '</small>';
        return '<tr><td><strong>#' + esc(x.id) + '</strong><small>' + esc(date(x.created_at)) + '</small></td>'
            + '<td><strong>' + esc(property.title) + '</strong><small>' + esc(property.code) + ' · #' + esc(property.id) + '</small><small>' + (location || '—') + '</small></td>'
            + '<td>' + source + '</td>'
            + '<td><strong>' + esc(x.reason) + '</strong>' + (summary ? '<small>' + esc(summary) + '</small>' : '') + '</td>'
            + '<td>' + badge(String(x.status ?? '')) + '</td>'
            + '<td><button type="button" class="admin-button admin-button-primary" data-report-view="' + esc(x.id) + '">مراجعة التفاصيل</button></td></tr>';
    }
    if (key === 'amenities') return '<tr><td>' + esc(x.name_ar) + '</td><td>' + esc(x.name_en) + '</td><td>' + esc(x.icon) + '</td><td>' + (x.is_active ? 'نشط' : 'متوقف') + '</td></tr>';
    if (key === 'activity') {
        const actions: R = { post: 'إنشاء / إرسال', patch: 'تعديل جزئي', put: 'تحديث', delete: 'حذف' };
        const status = Number(x.status_code);
        const statusTone = status >= 200 && status < 300 ? 'good' : status >= 300 && status < 400 ? 'warn' : 'neutral';
        return '<tr><td>#' + esc(x.id) + '</td>'
            + '<td><strong>' + esc(x.admin?.name ?? 'مشرف محذوف') + '</strong><small>' + esc(x.admin?.email ?? '—') + '</small></td>'
            + '<td><strong>' + esc(actions[String(x.action)] ?? x.action) + '</strong><small>' + esc(x.method) + '</small></td>'
            + '<td dir="ltr">' + esc(x.path) + '</td>'
            + '<td><span class="admin-status ' + statusTone + '">' + esc(status) + '</span></td>'
            + '<td dir="ltr">' + esc(x.ip_address) + '</td>'
            + '<td>' + esc(date(x.created_at)) + '</td></tr>';
    }
    return '';
}

async function action(root: HTMLElement, key: string, t: HTMLElement, reload: () => Promise<void>): Promise<void> {
    const viewUser = t.closest<HTMLElement>('[data-user-view]'); const approveUser = t.closest<HTMLElement>('[data-user-approve]'); const blockUser = t.closest<HTMLElement>('[data-user-block]');
    const viewProperty = t.closest<HTMLElement>('[data-property-view]'); const viewBooking = t.closest<HTMLElement>('[data-booking-view]');
    const docDetails = t.closest<HTMLElement>('[data-doc-details]'); const docOpen = t.closest<HTMLElement>('[data-doc-open]'); const docApprove = t.closest<HTMLElement>('[data-doc-approve]'); const docReject = t.closest<HTMLElement>('[data-doc-reject]');
    const reportView = t.closest<HTMLElement>('[data-report-view]');
    if (viewUser) {
        const d = modal('بيانات المستخدم', '<div class="admin-loading">جارٍ تحميل بيانات المستخدم...</div>');
        try {
            const p = await api('/admin/users/' + viewUser.dataset.userView);
            const x = p.data?.user ?? {};
            const profile = x.student_profile;
            const identityDocument = p.data?.identity_document ?? null;
            const identityMimeType = String(identityDocument?.mime_type ?? '');
            const identityIsImage = identityMimeType.startsWith('image/');
            const identityIsPdf = identityMimeType === 'application/pdf';
            const avatar = x.avatar_url
                ? '<img class="admin-user-avatar-preview" src="' + esc(x.avatar_url) + '" alt="صورة ' + esc(x.full_name) + '">'
                : '';
            const general = '<h3 class="admin-subheading">البيانات الشخصية</h3>' + avatar
                + '<div class="admin-detail-grid">'
                + detail('رقم المستخدم', '#' + x.id)
                + detail('الاسم بالكامل', x.full_name)
                + detail('البريد الإلكتروني', x.email)
                + detail('رقم الهاتف', x.phone)
                + detail('الدور', role[x.role] ?? x.role)
                + detail('النوع الاجتماعي', genderLabels[x.gender] ?? '—')
                + detail('المحافظة', x.governorate)
                + detail('تاريخ التسجيل', date(x.created_at))
                + '</div>';
            const identitySection = identityDocument
                ? '<h3 class="admin-subheading">بطاقة الهوية</h3><div class="admin-detail-grid">'
                    + detail('اسم الملف', identityDocument.original_name)
                    + detail('حالة المراجعة', ({ pending: 'قيد المراجعة', approved: 'معتمدة', rejected: 'مرفوضة' } as R)[identityDocument.review_status] ?? identityDocument.review_status)
                    + detail('تاريخ الرفع', date(identityDocument.created_at))
                    + '</div>'
                    + (identityDocument.rejection_reason ? '<p class="admin-note">سبب الرفض: ' + esc(identityDocument.rejection_reason) + '</p>' : '')
                    + (identityIsImage
                        ? '<div class="admin-card" style="margin-top:12px;text-align:center"><p id="user-identity-loading" class="admin-loading">جارٍ تحميل صورة البطاقة...</p><img id="user-identity-preview" alt="صورة بطاقة الهوية" hidden style="display:block;max-width:100%;max-height:520px;object-fit:contain;margin:auto"></div>'
                        : identityIsPdf
                            ? '<div class="admin-card" style="margin-top:12px"><iframe id="user-identity-preview" title="بطاقة هوية المستخدم" style="width:100%;height:480px;border:0"></iframe></div>'
                            : '<button type="button" class="admin-button" data-user-identity-open>فتح ملف البطاقة</button>')
                : '<h3 class="admin-subheading">بطاقة الهوية</h3><p class="admin-muted">لا توجد بطاقة هوية مرفوعة لهذا الحساب.</p>';
            const account = '<h3 class="admin-subheading">حالة الحساب والنشاط</h3><div class="admin-detail-grid">'
                + detail('حالة الحساب', accountState[x.status] ?? x.status)
                + detail('آخر دخول', x.last_login_at ? date(x.last_login_at) : 'لم يسجل دخول')
                + detail('تاريخ تغيير الحالة', date(p.data?.status_changed_at))
                + detail('المشرف الذي غيّر الحالة', p.data?.status_changed_by_admin ? p.data.status_changed_by_admin.full_name + ' (#' + p.data.status_changed_by_admin.id + ')' : '—')
                + detail('سبب الحظر', p.data?.blocked_reason)
                + '</div>';
            const student = x.role === 'student'
                ? '<h3 class="admin-subheading">التحقق الدراسي</h3><div class="admin-detail-grid">'
                    + detail('الكلية', profile?.college)
                    + detail('حالة التحقق', profile ? state[profile.verification_status] ?? profile.verification_status : 'لا يوجد ملف دراسي')
                    + detail('تاريخ التحقق', date(profile?.verified_at))
                    + '</div>'
                : '';
            d.querySelector('.admin-dialog-body')!.innerHTML = general + identitySection + account + student;

            if (identityDocument?.file_url && (identityIsImage || identityIsPdf)) {
                try {
                    const objectUrl = await loadPrivateDocument(String(identityDocument.file_url));
                    const preview = d.querySelector<HTMLImageElement | HTMLIFrameElement>('#user-identity-preview');
                    if (preview && d.isConnected) {
                        if (preview instanceof HTMLImageElement) {
                            preview.src = objectUrl;
                            preview.alt = 'صورة بطاقة هوية ' + String(x.full_name ?? '');
                            preview.hidden = false;
                            preview.style.cssText = 'display:block;max-width:100%;max-height:520px;object-fit:contain;margin:auto';
                            d.querySelector('#user-identity-loading')?.remove();
                        } else {
                            preview.src = objectUrl;
                        }
                        d.addEventListener('close', () => URL.revokeObjectURL(objectUrl), { once: true });
                    } else {
                        URL.revokeObjectURL(objectUrl);
                    }
                } catch (error) {
                    const preview = d.querySelector<HTMLElement>('#user-identity-preview');
                    if (preview) preview.textContent = error instanceof Error ? error.message : 'تعذر عرض بطاقة الهوية.';
                }
            }

            d.querySelector<HTMLButtonElement>('[data-user-identity-open]')?.addEventListener('click', async buttonEvent => {
                const button = buttonEvent.currentTarget as HTMLButtonElement;
                button.disabled = true;
                try {
                    await protectedFile(String(identityDocument?.file_url ?? ''));
                } catch (error) {
                    toast(root, error instanceof Error ? error.message : 'تعذر فتح ملف البطاقة.', true);
                } finally {
                    button.disabled = false;
                }
            });
        } catch (e) {
            d.querySelector('.admin-dialog-body')!.textContent = e instanceof Error ? e.message : 'تعذر تحميل بيانات المستخدم.';
        }
    }
    if (approveUser) {
        const userId = approveUser.dataset.userApprove;
        const isReactivation = approveUser.dataset.userStatus === 'blocked';
        const actionLabel = isReactivation ? 'إعادة تفعيل الحساب' : 'اعتماد الحساب';
        const d = modal(actionLabel, '<p class="admin-note">' + (isReactivation ? 'سيتم السماح لهذا المستخدم بتسجيل الدخول مرة أخرى وإزالة سبب الحظر.' : 'سيتم اعتماد الحساب والسماح للمستخدم بتسجيل الدخول.') + '</p>'
            + '<form id="user-approve-form" class="admin-form"><button type="submit" class="admin-button admin-button-primary">تأكيد ' + actionLabel + '</button></form>');
        d.querySelector<HTMLFormElement>('#user-approve-form')?.addEventListener('submit', async event => {
            event.preventDefault();
            const button = (event.submitter as HTMLButtonElement | null) ?? d.querySelector<HTMLButtonElement>('button[type="submit"]');
            if (button) button.disabled = true;
            try {
                await api('/admin/users/' + userId + '/approve', 'POST', {});
                d.close();
                toast(root, isReactivation ? 'تمت إعادة تفعيل الحساب.' : 'تم اعتماد الحساب.');
                await reload();
            } catch (error) {
                if (button) button.disabled = false;
                toast(root, error instanceof Error ? error.message : 'تعذر تحديث حالة الحساب.', true);
            }
        });
    }
    if (blockUser) {
        const userId = blockUser.dataset.userBlock;
        const alreadyBlocked = blockUser.dataset.userStatus === 'blocked';
        const previousReason = blockUser.dataset.userBlockReason ?? '';
        const dialogTitle = alreadyBlocked
            ? (previousReason.trim() ? 'تعديل سبب الحظر' : 'إضافة سبب الحظر')
            : 'حظر حساب المستخدم';
        const d = modal(dialogTitle, '<form id="user-block-form" class="admin-form">'
            + '<label>سبب الحظر<textarea class="admin-textarea" name="reason" minlength="3" maxlength="2000" required placeholder="اكتب سببًا واضحًا للحظر">'
            + esc(previousReason) + '</textarea></label>'
            + '<p class="admin-note">' + (alreadyBlocked
                ? 'سيتم تحديث السبب الذي يظهر للمستخدم عند محاولة تسجيل الدخول، دون تغيير حالة الحساب.'
                : 'سيتم إلغاء جلسات الدخول الحالية لهذا المستخدم فور تأكيد الحظر.') + '</p>'
            + '<button type="submit" class="admin-button admin-button-danger">'
            + (alreadyBlocked ? 'حفظ سبب الحظر' : 'تأكيد الحظر') + '</button></form>');
        d.querySelector<HTMLFormElement>('#user-block-form')?.addEventListener('submit', async event => {
            event.preventDefault();
            const form = event.currentTarget as HTMLFormElement;
            const values = new FormData(form);
            const reason = String(values.get('reason') ?? '').trim();
            const button = form.querySelector<HTMLButtonElement>('button[type="submit"]');
            if (reason.length < 3) {
                toast(root, 'سبب الحظر يجب ألا يقل عن 3 أحرف.', true);
                return;
            }
            if (button) button.disabled = true;
            try {
                await api('/admin/users/' + userId + '/block', 'POST', { reason });
                d.close();
                toast(root, alreadyBlocked ? 'تم تحديث سبب الحظر.' : 'تم حظر الحساب وإلغاء جلساته.');
                await reload();
            } catch (error) {
                if (button) button.disabled = false;
                toast(root, error instanceof Error ? error.message : 'تعذر حظر الحساب.', true);
            }
        });
    }
    if (viewProperty) {
        const d = modal('تفاصيل العقار', '<div class="admin-loading">جارٍ تحميل تفاصيل العقار وصوره...</div>');
        try {
            const response = await api('/admin/properties/' + viewProperty.dataset.propertyView);
            const x = response.data?.property ?? {};
            const pending = x.status === 'pending' && Boolean(x.submitted_at);
            const coordinatesAvailable = x.latitude !== null && x.latitude !== undefined
                && x.longitude !== null && x.longitude !== undefined
                && Number.isFinite(Number(x.latitude)) && Number.isFinite(Number(x.longitude));
            const mapMarkup = coordinatesAvailable
                ? '<div class="admin-property-location"><span>موقع العقار على الخريطة</span><a class="admin-button" href="https://www.google.com/maps?q='
                    + encodeURIComponent(String(x.latitude) + ',' + String(x.longitude))
                    + '" target="_blank" rel="noopener noreferrer">فتح خرائط Google</a></div>'
                : '<p class="admin-muted">لم يحدد المالك موقعًا جغرافيًا صالحًا لهذا العقار.</p>';
            const amenities = Array.isArray(x.amenities) && x.amenities.length
                ? '<div class="admin-chip-list">' + x.amenities.map((item: R) => '<span class="admin-chip">' + esc(item.name_ar ?? item.name_en) + '</span>').join('') + '</div>'
                : '<p class="admin-muted">لم تتم إضافة مرافق لهذا العقار.</p>';
            const photos: R[] = Array.isArray(x.photos) ? x.photos : [];
            const gallery = photos.length
                ? '<div class="admin-photo-grid">' + photos.map((photo: R) => '<figure class="admin-photo">'
                    + '<div class="admin-photo-frame"><img alt="' + esc(photoCategoryLabel(photo.category)) + '" data-admin-photo="' + esc(photo.url) + '" loading="lazy"></div>'
                    + '<figcaption>' + (photo.is_cover ? 'صورة الغلاف' : esc(photoCategoryLabel(photo.category))) + '</figcaption></figure>').join('') + '</div>'
                : '<div class="admin-empty">لم يرفع المالك صورًا لهذا العقار.</div>';
            const details = '<div class="admin-detail-grid">'
                + detail('عنوان العقار', x.title)
                + detail('كود الإعلان', x.code)
                + detail('رقم العقار', '#' + x.id)
                + detail('نوع السكن', propertyTypeLabel(x.property_type))
                + detail('الفئة', x.property_type === 'student' ? housingTypeLabel(x.housing_type) : 'شقة عادية')
                + detail('الإيجار الشهري', money(x.monthly_price))
                + detail('المحافظة', x.governorate)
                + detail('المدينة / المركز', x.city)
                + detail('المنطقة / الحي', x.district)
                + detail('وصف العنوان', x.address_description)
                + detail('عدد الغرف', x.rooms_count)
                + detail('عدد الحمامات', x.bathrooms_count)
                + detail('الدور', floorLabel(x.floor_number, x.floor_label))
                + detail('المصعد', elevatorLabel(x.has_elevator))
                + detail('السعة الإجمالية', x.property_type === 'student' ? x.capacity : '—')
                + detail('الأماكن المتاحة', x.property_type === 'student' ? x.available_spots : '—')
                + detail('عدد المشاهدات', x.views_count)
                + detail('المالك', x.owner?.full_name)
                + detail('هاتف المالك', x.owner?.phone)
                + detail('حالة الإعلان', propertyStatusLabel(x))
                + detail('حالة التوافر', availabilityLabel(x.availability_status))
                + detail('تاريخ الإضافة', date(x.created_at))
                + detail('تاريخ الإرسال للمراجعة', date(x.submitted_at))
                + detail('تاريخ المراجعة', date(x.reviewed_at))
                + detail('ملاحظات المالك', x.notes)
                + detail('سبب الرفض', x.cancellation_reason)
                + '</div>';
            const availability = x.status === 'approved'
                ? '<label class="admin-field">حالة التوافر<select class="admin-select" id="property-availability">'
                    + '<option value="available" ' + (x.availability_status === 'available' ? 'selected' : '') + '>متاح</option>'
                    + '<option value="rented" ' + (x.availability_status === 'rented' ? 'selected' : '') + '>مؤجر</option>'
                    + '</select></label>'
                : '';
            const actions = pending
                ? '<div class="admin-dialog-actions"><button type="button" id="approve-property" class="admin-button admin-button-primary">اعتماد ونشر العقار</button>'
                    + '<button type="button" id="reject-property" class="admin-button admin-button-danger">رفض مع ذكر السبب</button></div>'
                : availability;
            d.querySelector('.admin-dialog-body')!.innerHTML = details
                + depositDetailsMarkup(x.deposit, 'لا توجد إعدادات تأمين لهذا العقار.')
                + mapMarkup
                + '<h3 class="admin-subheading">المرافق</h3>' + amenities
                + '<h3 class="admin-subheading">صور العقار (' + photos.length + ')</h3>' + gallery
                + actions;

            d.querySelectorAll<HTMLImageElement>('[data-admin-photo]').forEach(async image => {
                try {
                    const objectUrl = await loadProtectedImage(String(image.dataset.adminPhoto ?? ''));
                    if (!d.open) {
                        URL.revokeObjectURL(objectUrl);
                        return;
                    }
                    image.src = objectUrl;
                    image.addEventListener('click', () => {
                        const opened = window.open(objectUrl, '_blank', 'noopener');
                        if (!opened) image.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    });
                    d.addEventListener('close', () => URL.revokeObjectURL(objectUrl), { once: true });
                } catch {
                    image.replaceWith(document.createTextNode('تعذر تحميل الصورة'));
                }
            });

            d.querySelector<HTMLButtonElement>('#approve-property')?.addEventListener('click', async buttonEvent => {
                const button = buttonEvent.currentTarget as HTMLButtonElement;
                if (!window.confirm('تأكيد اعتماد هذا العقار ونشره للمستخدمين؟')) return;
                button.disabled = true;
                try {
                    await api('/admin/properties/' + x.id + '/approve', 'POST', {});
                    toast(root, 'تم اعتماد العقار ونشره.');
                    d.close();
                    await reload();
                } catch (error) {
                    button.disabled = false;
                    toast(root, error instanceof Error ? error.message : 'تعذر اعتماد العقار.', true);
                }
            });

            d.querySelector<HTMLButtonElement>('#reject-property')?.addEventListener('click', () => {
                const actions = d.querySelector<HTMLElement>('.admin-dialog-actions');
                if (!actions) return;

                const form = document.createElement('form');
                form.className = 'admin-form admin-property-reject-form';
                form.innerHTML = '<label>سبب رفض العقار<textarea class="admin-textarea" name="reason" minlength="3" maxlength="2000" required placeholder="اكتب سببًا واضحًا ليظهر للمالك"></textarea></label>'
                    + '<div class="admin-dialog-actions"><button type="submit" class="admin-button admin-button-danger">تأكيد الرفض</button>'
                    + '<button type="button" class="admin-button" data-cancel-reject>رجوع</button></div>';
                actions.replaceWith(form);

                form.querySelector<HTMLTextAreaElement>('textarea')?.focus();
                form.querySelector<HTMLButtonElement>('[data-cancel-reject]')?.addEventListener('click', () => form.replaceWith(actions));
                form.addEventListener('submit', async event => {
                    event.preventDefault();
                    const reason = String(new FormData(form).get('reason') ?? '').trim();
                    const submit = form.querySelector<HTMLButtonElement>('button[type="submit"]');
                    if (reason.length < 3) {
                        toast(root, 'سبب الرفض يجب ألا يقل عن 3 أحرف.', true);
                        return;
                    }
                    if (submit) submit.disabled = true;
                    try {
                        await api('/admin/properties/' + x.id + '/cancel', 'POST', { reason });
                        toast(root, 'تم رفض العقار وإبلاغ المالك بالسبب.');
                        d.close();
                        await reload();
                    } catch (error) {
                        if (submit) submit.disabled = false;
                        toast(root, error instanceof Error ? error.message : 'تعذر رفض العقار.', true);
                    }
                });
            });

            d.querySelector<HTMLSelectElement>('#property-availability')?.addEventListener('change', async event => {
                const select = event.currentTarget as HTMLSelectElement;
                const previousValue = x.availability_status;
                select.disabled = true;
                try {
                    await api('/admin/properties/' + x.id + '/availability', 'PATCH', { availability_status: select.value });
                    x.availability_status = select.value;
                    toast(root, 'تم تحديث حالة توافر العقار.');
                    await reload();
                } catch (error) {
                    select.value = previousValue;
                    toast(root, error instanceof Error ? error.message : 'تعذر تحديث التوافر.', true);
                } finally {
                    select.disabled = false;
                }
            });
        } catch (error) {
            d.querySelector('.admin-dialog-body')!.textContent = error instanceof Error ? error.message : 'تعذر تحميل العقار.';
        }
    }
    if (viewBooking) {
        const d = modal('تفاصيل طلب الحجز', '<div class="admin-loading">جارٍ تحميل بيانات الطلب...</div>');
        try {
            const response = await api('/admin/bookings/' + viewBooking.dataset.bookingView);
            const x = response.data?.booking ?? {};
            const requester = x.requester ?? {};
            const property = x.property ?? {};
            const owner = x.owner ?? {};
            const requesterDetails = '<h3 class="admin-subheading">بيانات مقدم الطلب</h3><div class="admin-detail-grid">'
                + detail('رقم المستخدم', requester.id ? '#' + requester.id : '—')
                + detail('الاسم بالكامل', requester.name)
                + detail('نوع الحساب', role[requester.role] ?? requester.role)
                + detail('رقم الهاتف', requester.phone)
                + detail('البريد الإلكتروني', requester.email)
                + detail('محافظة مقدم الطلب', requester.governorate)
                + '</div>';
            const propertyDetails = '<h3 class="admin-subheading">بيانات العقار</h3><div class="admin-detail-grid">'
                + detail('رقم العقار', property.id ? '#' + property.id : '—')
                + detail('كود الإعلان', property.code)
                + detail('العنوان', property.title)
                + detail('نوع السكن', propertyTypeLabel(property.property_type))
                + detail('الفئة', property.property_type === 'student' ? housingTypeLabel(property.housing_type) : '—')
                + detail('المحافظة', property.governorate)
                + detail('المدينة / المركز', property.city)
                + detail('المنطقة / الحي', property.district)
                + detail('الدور', floorLabel(property.floor_number))
                + detail('المصعد', elevatorLabel(property.has_elevator))
                + detail('الإيجار الشهري', money(property.monthly_price))
                + detail('السعة الإجمالية', property.property_type === 'student' ? property.capacity : '—')
                + detail('الحجوزات المقبولة', property.property_type === 'student' ? property.approved_bookings_count : '—')
                + detail('الأماكن المتاحة', property.property_type === 'student' ? property.available_spots : '—')
                + detail('حالة الإعلان', state[property.status] ?? property.status)
                + detail('حالة التوافر', availabilityLabel(property.availability_status))
                + detail('عدد المشاهدات', property.views_count)
                + '</div>';
            const ownerDetails = '<h3 class="admin-subheading">بيانات المالك / السمسار</h3><div class="admin-detail-grid">'
                + detail('رقم الحساب', owner.id ? '#' + owner.id : '—')
                + detail('الاسم', owner.name)
                + detail('الهاتف', owner.phone)
                + detail('البريد الإلكتروني', owner.email)
                + '</div>';
            const requestDetails = '<h3 class="admin-subheading">بيانات الطلب</h3><div class="admin-detail-grid">'
                + detail('رقم الطلب', '#' + x.id)
                + detail('حالة الطلب', bookingStatusLabel(x.status))
                + detail('تاريخ الإنشاء', date(x.created_at))
                + detail('آخر تحديث', date(x.updated_at))
                + '</div>';
            const notes = x.notes
                ? '<h3 class="admin-subheading">ملاحظات مقدم الطلب</h3><p class="admin-note">' + esc(x.notes) + '</p>'
                : '<p class="admin-muted">لا توجد ملاحظات مرفقة بطلب الحجز.</p>';
            const policy = '<p class="admin-note">قرار قبول أو رفض طلب الحجز يتم من مالك العقار أو السمسار صاحب الإعلان. تعرض هذه الصفحة الطلبات للمتابعة الإدارية فقط.</p>';
            d.querySelector('.admin-dialog-body')!.innerHTML = requestDetails + requesterDetails + propertyDetails
                + depositDetailsMarkup(property.deposit, 'لا توجد نسخة محفوظة من التأمين مع هذا الطلب.')
                + ownerDetails + notes + policy;
        } catch (error) {
            d.querySelector('.admin-dialog-body')!.textContent = error instanceof Error ? error.message : 'تعذر تحميل بيانات الحجز.';
        }
    }
    if (docDetails) {
        const info = (label: string, value: string | undefined): string => detail(label, value || '—');
        const rejectionReason = docDetails.dataset.rejectionReason
            ? '<h3 class="admin-subheading">سبب الرفض المسجل</h3><p class="admin-document-rejection admin-note">' + esc(docDetails.dataset.rejectionReason) + '</p>'
            : '';
        const reviewInfo = '<h3 class="admin-subheading">بيانات المراجعة</h3><div class="admin-detail-grid">'
            + info('حالة التحقق الحالية', docDetails.dataset.verificationStatus)
            + info('تاريخ اعتماد ملف الطالب', docDetails.dataset.studentVerifiedAt)
            + info('تاريخ مراجعة المستند', docDetails.dataset.reviewedAt)
            + info('المشرف المراجع', docDetails.dataset.reviewer)
            + '</div>';
        const d = modal('تفاصيل مستند إثبات القيد', '<div class="admin-detail-grid">'
            + info('رقم المستند', '#' + docDetails.dataset.docDetails)
            + info('رقم المستخدم', docDetails.dataset.studentId ? '#' + docDetails.dataset.studentId : undefined)
            + info('اسم الطالب', docDetails.dataset.studentName)
            + info('البريد الإلكتروني', docDetails.dataset.studentEmail)
            + info('رقم الهاتف', docDetails.dataset.studentPhone)
            + info('النوع الاجتماعي', docDetails.dataset.studentGender)
            + info('حالة الحساب', docDetails.dataset.studentStatus)
            + info('الكلية', docDetails.dataset.college)
            + info('المحافظة', docDetails.dataset.governorate)
            + info('اسم الملف', docDetails.dataset.fileName)
            + info('نوع الملف', documentTypeLabel(docDetails.dataset.mimeType))
            + info('حجم الملف', docDetails.dataset.fileSize)
            + info('بصمة SHA-256', docDetails.dataset.fileChecksum || 'غير متاحة للسجلات القديمة')
            + info('تاريخ الرفع', docDetails.dataset.uploadedAt)
            + '</div>' + reviewInfo + rejectionReason
            + '<div class="admin-dialog-actions"><button type="button" class="admin-button admin-button-primary" data-detail-doc-open>فتح المستند</button></div>');
        d.querySelector<HTMLButtonElement>('[data-detail-doc-open]')?.addEventListener('click', async buttonEvent => {
            const button = buttonEvent.currentTarget as HTMLButtonElement;
            button.disabled = true;
            try {
                await protectedFile(String(docDetails.dataset.url ?? ''));
            } catch (error) {
                toast(root, error instanceof Error ? error.message : 'تعذر فتح المستند.', true);
            } finally {
                button.disabled = false;
            }
        });
    }
    if (docOpen) {
        try {
            await protectedFile(String(docOpen.dataset.url ?? ''));
        } catch (error) {
            toast(root, error instanceof Error ? error.message : 'تعذر فتح المستند.', true);
        }
    }
    if (docApprove) {
        const documentId = String(docApprove.dataset.docApprove ?? '');
        const studentName = String(docApprove.dataset.studentName ?? 'الطالب');
        const d = modal('اعتماد مستند إثبات القيد', '<p class="admin-note">تأكيد صحة مستند <strong>' + esc(studentName) + '</strong>؟ سيصبح التحقق الدراسي معتمدًا.</p>'
            + '<form id="student-document-approve-form" class="admin-form"><button type="submit" class="admin-button admin-button-primary">تأكيد الاعتماد</button></form>');
        d.querySelector<HTMLFormElement>('#student-document-approve-form')?.addEventListener('submit', async event => {
            event.preventDefault();
            const button = d.querySelector<HTMLButtonElement>('button[type="submit"]');
            if (button) button.disabled = true;
            try {
                await api('/admin/student-documents/' + documentId + '/approve', 'POST', {});
                d.close();
                toast(root, 'تم اعتماد مستند الطالب وتحديث حالة التحقق.');
                await reload();
            } catch (error) {
                if (button) button.disabled = false;
                toast(root, error instanceof Error ? error.message : 'تعذر اعتماد المستند.', true);
            }
        });
    }
    if (docReject) {
        const documentId = String(docReject.dataset.docReject ?? '');
        const studentName = String(docReject.dataset.studentName ?? 'الطالب');
        const d = modal('رفض مستند إثبات القيد', '<form id="student-document-reject-form" class="admin-form">'
            + '<p class="admin-note">اكتب سببًا واضحًا للطالب <strong>' + esc(studentName) + '</strong> حتى يعرف ما المطلوب تعديله عند إعادة الرفع.</p>'
            + '<label>سبب الرفض<textarea class="admin-textarea" name="reason" minlength="3" maxlength="2000" required placeholder="مثال: الصورة غير واضحة أو بيانات الكلية غير ظاهرة"></textarea></label>'
            + '<div class="admin-dialog-actions"><button type="submit" class="admin-button admin-button-danger">تأكيد الرفض</button></div></form>');
        const form = d.querySelector<HTMLFormElement>('#student-document-reject-form');
        form?.querySelector<HTMLTextAreaElement>('textarea')?.focus();
        form?.addEventListener('submit', async event => {
            event.preventDefault();
            const reason = String(new FormData(form).get('reason') ?? '').trim();
            const button = form.querySelector<HTMLButtonElement>('button[type="submit"]');
            if (reason.length < 3) {
                toast(root, 'سبب الرفض يجب ألا يقل عن 3 أحرف.', true);
                return;
            }
            if (button) button.disabled = true;
            try {
                await api('/admin/student-documents/' + documentId + '/reject', 'POST', { reason });
                d.close();
                toast(root, 'تم رفض المستند وحفظ السبب في ملف الطالب.');
                await reload();
            } catch (error) {
                if (button) button.disabled = false;
                toast(root, error instanceof Error ? error.message : 'تعذر رفض المستند.', true);
            }
        });
    }
    if (reportView) {
        const reportId = String(reportView.dataset.reportView ?? '');
        const d = modal('مراجعة بلاغ عقار', '<div class="admin-loading">جارٍ تحميل بيانات البلاغ...</div>');
        try {
            const response = await api('/admin/reports/' + reportId);
            const x = response.data?.report ?? {};
            const property = x.property ?? {};
            const owner = property.owner ?? {};
            const reporter = x.reporter ?? {};
            const manual = !reporter.id;
            const propertyDetails = '<h3 class="admin-subheading">العقار محل البلاغ</h3><div class="admin-detail-grid">'
                + detail('رقم العقار', property.id ? '#' + property.id : '—')
                + detail('كود الإعلان', property.code)
                + detail('العنوان', property.title)
                + detail('حالة الإعلان', state[property.status] ?? property.status)
                + detail('المحافظة', property.governorate)
                + detail('المدينة / المركز', property.city)
                + detail('المنطقة / الحي', property.district)
                + detail('الإيجار الشهري', property.monthly_price ? money(property.monthly_price) : '—')
                + detail('المالك', owner.full_name)
                + detail('هاتف المالك', owner.phone)
                + '</div>';
            const reporterDetails = manual
                ? '<h3 class="admin-subheading">مصدر الإشارة الإدارية</h3><div class="admin-detail-grid">'
                    + detail('أنشأها المشرف', x.created_by_admin?.full_name)
                    + detail('رقم المشرف', x.created_by_admin?.id ? '#' + x.created_by_admin.id : '—')
                    + '</div>'
                : '<h3 class="admin-subheading">بيانات المبلّغ (للمشرفين فقط)</h3><div class="admin-detail-grid">'
                    + detail('رقم الحساب', reporter.id ? '#' + reporter.id : '—')
                    + detail('الاسم', reporter.full_name)
                    + detail('نوع الحساب', role[reporter.role] ?? reporter.role)
                    + detail('الهاتف', reporter.phone)
                    + detail('البريد الإلكتروني', reporter.email)
                    + detail('المحافظة', reporter.governorate)
                    + '</div>';
            const reportDetails = '<h3 class="admin-subheading">بيانات البلاغ</h3><div class="admin-detail-grid">'
                + detail('رقم البلاغ', '#' + x.id)
                + detail('سبب البلاغ', x.reason)
                + detail('تاريخ البلاغ', date(x.created_at))
                + detail('آخر تحديث', date(x.updated_at))
                + detail('الحالة الحالية', state[x.status] ?? x.status)
                + '</div>'
                + (x.description ? '<h3 class="admin-subheading">تفاصيل المبلّغ</h3><p class="admin-note">' + esc(x.description) + '</p>' : '<p class="admin-muted">لا توجد تفاصيل إضافية مرفقة.</p>');
            const audit = '<h3 class="admin-subheading">سجل القرار السابق</h3><div class="admin-detail-grid">'
                + detail('المشرف الذي أغلق البلاغ', x.resolved_by_admin?.full_name)
                + detail('تاريخ الإغلاق / الاستبعاد', date(x.resolved_at))
                + detail('الملاحظة الإدارية السابقة', x.admin_note)
                + '</div>';
            const reviewForm = '<h3 class="admin-subheading">تحديث قرار البلاغ</h3><form id="report-form" class="admin-form">'
                + '<label>الحالة<select class="admin-select" name="status">'
                + '<option value="open"' + (x.status === 'open' ? ' selected' : '') + '>مفتوح</option>'
                + '<option value="under_review"' + (x.status === 'under_review' ? ' selected' : '') + '>قيد المراجعة</option>'
                + '<option value="resolved"' + (x.status === 'resolved' ? ' selected' : '') + '>تم الحل</option>'
                + '<option value="dismissed"' + (x.status === 'dismissed' ? ' selected' : '') + '>استبعاد البلاغ</option>'
                + '</select></label>'
                + '<label>ملاحظة الإدارة<textarea class="admin-textarea" name="admin_note" maxlength="4000" placeholder="ما الإجراء الذي تم اتخاذه؟">' + esc(x.admin_note) + '</textarea></label>'
                + '<button type="submit" class="admin-button admin-button-primary">حفظ القرار</button></form>';
            d.querySelector('.admin-dialog-body')!.innerHTML = reportDetails + propertyDetails + reporterDetails + audit + reviewForm;
            d.querySelector<HTMLFormElement>('#report-form')?.addEventListener('submit', async event => {
                event.preventDefault();
                const form = event.currentTarget as HTMLFormElement;
                const values = new FormData(form);
                const button = form.querySelector<HTMLButtonElement>('button[type="submit"]');
                if (button) button.disabled = true;
                try {
                    await api('/admin/reports/' + reportId + '/status', 'PATCH', {
                        status: String(values.get('status') ?? ''),
                        admin_note: String(values.get('admin_note') ?? '').trim() || null,
                    });
                    d.close();
                    toast(root, 'تم حفظ قرار البلاغ وتحديث سجل المعالجة.');
                    await reload();
                } catch (error) {
                    if (button) button.disabled = false;
                    toast(root, error instanceof Error ? error.message : 'تعذر تحديث البلاغ.', true);
                }
            });
        } catch (error) {
            d.querySelector('.admin-dialog-body')!.textContent = error instanceof Error ? error.message : 'تعذر تحميل تفاصيل البلاغ.';
        }
    }
}
function commissions(root: HTMLElement): void {
    shell(root, 'العمولات والعروض', 'مراجعة سياسة العمولة والعروض والحسابات التوضيحية وسجل القيود.',
        '<div id="commission-page" class="admin-stack"><div class="admin-loading">جارٍ التحميل...</div></div>');
    const host = root.querySelector<HTMLElement>('#commission-page');
    if (!host) return;

    let ledgerPage = 1;
    let ledgerStatus = '';
    let ledgerSearch = '';
    let ledgerFrom = '';
    let ledgerTo = '';
    let campaignPage = 1;
    let campaignSearch = '';
    let campaignStatus = 'all';

    const loadLedger = async (): Promise<void> => {
        const ledgerBox = host.querySelector<HTMLElement>('#ledger');
        if (!ledgerBox) return;

        ledgerBox.innerHTML = '<div class="admin-loading">جارٍ تحميل السجل...</div>';
        try {
            const ledger = await api('/admin/commissions/entries' + query({
                status: ledgerStatus || 'all',
                search: ledgerSearch,
                from: ledgerFrom,
                to: ledgerTo,
                page: ledgerPage,
            }));
            const entries = rows(ledger).map(entry => (
                '<tr><td><strong>#' + esc(entry.id) + '</strong><small>حجز #' + esc(entry.booking_id) + '</small></td>'
                + '<td><strong>' + esc(entry.property_title) + '</strong><small>' + esc(entry.property_code) + ' · #' + esc(entry.property_id) + '</small></td>'
                + '<td><strong>' + esc(entry.payer_name) + '</strong><small dir="ltr">' + esc(entry.payer_phone) + '</small></td>'
                + '<td>' + money(entry.rent_amount) + '</td>'
                + '<td>' + money(entry.commission_base) + '<small>' + esc(entry.commission_rate) + '</small></td>'
                + '<td>' + money(entry.gross_amount) + '</td>'
                + '<td>' + esc(entry.discount_percentage) + '% · ' + money(entry.discount_amount) + '</td>'
                + '<td><strong>' + money(entry.net_amount) + '</strong></td>'
                + '<td>' + badge(String(entry.status)) + '</td>'
                + '<td>' + date(entry.accrued_at ?? entry.created_at) + '<small>التحصيل: ' + date(entry.paid_at) + '</small></td></tr>'
            ));
            const meta = pagination(ledger);
            ledgerBox.innerHTML = table(
                ['رقم القيد', 'العقار', 'المتحمل', 'الإيجار', 'أساس الحساب · المعدل', 'العمولة', 'الخصم', 'الصافي', 'الحالة', 'تاريخ القيد · التحصيل'],
                entries,
                'لا توجد قيود تطابق البحث. لا يُنشأ قيد تلقائيًا عند قبول الحجز.',
            ) + pager(meta, Number(meta.current_page ?? ledgerPage));
        } catch (error) {
            ledgerBox.innerHTML = '<p class="admin-error">' + esc(error instanceof Error ? error.message : 'تعذر تحميل سجل العمولات.') + '</p>';
        }
    };

    const load = async (): Promise<void> => {
        try {
            const p = await api('/admin/commissions' + query({
                campaign_search: campaignSearch,
                campaign_status: campaignStatus,
                campaign_page: campaignPage,
            }));
            const x = p.data ?? {};
            const s = x.settings ?? {};
            const campaignsPaginator: R = x.campaigns ?? {};
            const campaigns: R[] = Array.isArray(campaignsPaginator.data) ? campaignsPaginator.data : [];
            const summary: R = x.summary ?? {};
            const audienceLabels: R = { all: 'كل المستخدمين', student: 'الطلاب', tenant: 'المستأجرون', owner: 'الملاك والسماسرة' };
            const campaignRows = campaigns.map(c => {
                const startsAt = c.starts_at ? new Date(String(c.starts_at)) : null;
                const endsAt = c.ends_at ? new Date(String(c.ends_at)) : null;
                const now = Date.now();
                const windowState = !c.is_active ? 'متوقف'
                    : startsAt && startsAt.getTime() > now ? 'لم يبدأ بعد'
                    : endsAt && endsAt.getTime() < now ? 'انتهى'
                    : 'مجدول / ساري';
                return '<tr><td><strong>' + esc(c.name) + '</strong><small>#' + esc(c.id) + ' · ' + date(c.starts_at) + ' — ' + date(c.ends_at) + '</small></td>'
                    + '<td><strong>' + esc(c.discount_percentage) + '%</strong></td>'
                    + '<td>' + esc(audienceLabels[c.audience] ?? c.audience) + '</td>'
                    + '<td><span class="admin-status ' + (c.is_active && windowState === 'مجدول / ساري' ? 'good' : 'neutral') + '">' + windowState + '</span></td>'
                    + '<td class="admin-actions"><button type="button" class="admin-button" data-edit-campaign="' + esc(c.id) + '">تعديل</button>'
                    + '<button type="button" class="admin-button" data-campaign="' + esc(c.id) + '" data-active="' + String(Boolean(c.is_active)) + '">'
                    + (c.is_active ? 'إيقاف' : 'تفعيل') + '</button></td></tr>';
            });

            const campaignLastPage = Number(campaignsPaginator.last_page ?? 1);
            const campaignCurrentPage = Number(campaignsPaginator.current_page ?? campaignPage);
            const campaignPagination = campaignLastPage > 1
                ? '<div class="admin-pager"><span>صفحة ' + campaignCurrentPage + ' من ' + campaignLastPage
                    + ' · إجمالي العروض: ' + Number(campaignsPaginator.total ?? 0) + '</span><div>'
                    + '<button type="button" class="admin-button" data-campaign-page="' + Math.max(1, campaignCurrentPage - 1) + '" ' + (campaignCurrentPage <= 1 ? 'disabled' : '') + '>السابق</button>'
                    + '<button type="button" class="admin-button" data-campaign-page="' + Math.min(campaignLastPage, campaignCurrentPage + 1) + '" ' + (campaignCurrentPage >= campaignLastPage ? 'disabled' : '') + '>التالي</button>'
                    + '</div></div>'
                : '<div class="admin-pager"><span>إجمالي العروض: ' + Number(campaignsPaginator.total ?? 0) + '</span></div>';

            host.innerHTML = '<section class="admin-card"><h2>ملخص القيود المالية</h2><div class="admin-metric-grid">'
                + metric('عدد القيود', new Intl.NumberFormat('ar-EG').format(Number(summary.records ?? 0)))
                + metric('إجمالي قبل الخصم', money(summary.gross_amount))
                + metric('إجمالي الخصومات', money(summary.discount_amount))
                + metric('صافي القيود', money(summary.net_amount))
                + metric('مبالغ تقديرية · ليست مستحقة', money(summary.estimated_amount))
                + metric('مستحقات مسجلة', money(summary.due_amount))
                + metric('تم تحصيله', money(summary.paid_amount))
                + '</div><p class="admin-note">التقديرات لا تُعد مديونية. قيمة المستحقات هنا تخص القيود المسجلة بحالة «مستحق» فقط.</p></section>'
                + '<section class="admin-card"><h2>إعدادات العمولة الأساسية</h2>'
                + '<p class="admin-note">الإعدادات لا تنشئ تحصيلًا بذاتها. العمولة معطلة افتراضيًا؛ ولا يبدأ الاستحقاق الفعلي قبل اعتماد إتمام الإيجار ووسيلة التحصيل. في التكرار الشهري يُحسب المبلغ على الإيجار الشهري عن كل شهر؛ وفي المرة الواحدة يحدد الأساس هل هو إيجار أول شهر أم قيمة العقد.</p>'
                + '<form id="settings" class="admin-form-grid">'
                + '<label>التفعيل<select name="is_enabled" class="admin-select"><option value="0" ' + (!s.is_enabled ? 'selected' : '') + '>متوقفة</option><option value="1" ' + (s.is_enabled ? 'selected' : '') + '>مفعّلة</option></select></label>'
                + '<label>طريقة الحساب<select name="calculation_type" class="admin-select"><option value="percentage" ' + (s.calculation_type === 'percentage' ? 'selected' : '') + '>نسبة مئوية</option><option value="fixed" ' + (s.calculation_type === 'fixed' ? 'selected' : '') + '>مبلغ ثابت بالجنيه</option></select></label>'
                + '<label>القيمة<input name="rate" class="admin-input" type="number" min="0" max="' + (s.calculation_type === 'percentage' ? '100' : '1000000') + '" step=".01" value="' + esc(s.rate ?? 0) + '" required></label>'
                + '<label>أساس الحساب<select name="basis" class="admin-select"><option value="first_month_rent" ' + (s.basis === 'first_month_rent' ? 'selected' : '') + '>إيجار شهر واحد</option><option value="contract_value" ' + (s.basis === 'contract_value' ? 'selected' : '') + '>قيمة العقد بالكامل</option></select></label>'
                + '<label>التكرار<select name="frequency" class="admin-select"><option value="one_time" ' + (s.frequency === 'one_time' ? 'selected' : '') + '>مرة واحدة</option><option value="monthly" ' + (s.frequency === 'monthly' ? 'selected' : '') + '>شهريًا</option></select></label>'
                + '<label>المتحمل<select name="payer" class="admin-select"><option value="owner" ' + (s.payer === 'owner' ? 'selected' : '') + '>المالك</option><option value="tenant" ' + (s.payer === 'tenant' ? 'selected' : '') + '>المستأجر</option><option value="split" ' + (s.payer === 'split' ? 'selected' : '') + '>حسب اتفاق الطرفين</option></select></label>'
                + '<div class="admin-form-actions"><button type="submit" class="admin-button admin-button-primary">حفظ الإعدادات</button></div></form></section>'
                + '<section class="admin-card"><h2>العروض والخصومات</h2>'
                + '<p class="admin-note">العروض لا تتجمع؛ الحاسبة تطبق أعلى نسبة خصم متاحة للفئة والفترة المحددتين فقط. راجع الفترات المتداخلة قبل تفعيل أكثر من عرض للفئة نفسها.</p>'
                + '<form id="campaign" class="admin-form-grid"><label>اسم العرض<input class="admin-input" name="name" value="عرض ترويجي جديد" required maxlength="150"></label>'
                + '<label>الخصم %<input class="admin-input" name="discount_percentage" type="number" min="0" max="100" step=".01" value="100" required></label>'
                + '<label>الفئة المستهدفة<select class="admin-select" name="audience"><option value="all">كل المستخدمين</option><option value="student">الطلاب</option><option value="tenant">المستأجرون</option><option value="owner">الملاك والسماسرة</option></select></label>'
                + '<label>بداية العرض<input class="admin-input" name="starts_at" type="datetime-local"></label>'
                + '<label>نهاية العرض<input class="admin-input" name="ends_at" type="datetime-local"></label>'
                + '<label class="admin-check"><input name="is_active" type="checkbox" checked> تفعيل العرض</label>'
                + '<div class="admin-form-actions"><button type="submit" class="admin-button admin-button-primary">إضافة عرض</button></div></form>'
                + '<form id="campaign-filters" class="admin-toolbar"><input class="admin-input" name="search" value="' + esc(campaignSearch) + '" placeholder="ابحث باسم العرض أو رقمه أو الفئة">'
                + '<select class="admin-select" name="status"><option value="all" ' + (campaignStatus === 'all' ? 'selected' : '') + '>كل الحالات</option>'
                + '<option value="active" ' + (campaignStatus === 'active' ? 'selected' : '') + '>مفعّل</option><option value="inactive" ' + (campaignStatus === 'inactive' ? 'selected' : '') + '>متوقف</option></select>'
                + '<button type="submit" class="admin-button admin-button-primary">بحث / تصفية</button>'
                + '<button type="button" class="admin-button" id="campaign-reset">إعادة ضبط</button></form>'
                + table(['العرض والفترة', 'الخصم', 'الفئة', 'حالة العرض', 'الإجراءات'], campaignRows, 'لا توجد عروض تطابق البحث.')
                + '<div id="campaign-pagination">' + campaignPagination + '</div></section>'
                + '<section class="admin-card"><h2>حاسبة العمولة التوضيحية</h2>'
                + '<p class="admin-note">الحاسبة تحسب قيمة افتراضية فقط ولا تحفظ سجلًا ولا تنشئ مطالبة أو عملية دفع.</p>'
                + '<form id="preview" class="admin-form-grid"><label>الإيجار الشهري بالجنيه<input class="admin-input" name="monthly_rent" type="number" min="0" max="100000000" step=".01" value="5000" required></label>'
                + '<label>المدة بالشهور<input class="admin-input" name="duration_months" type="number" min="1" max="120" value="12" required></label>'
                + '<label>الفئة<select class="admin-select" name="role"><option value="tenant">مستأجر</option><option value="student">طالب</option><option value="owner">مالك</option><option value="broker">سمسار</option></select></label>'
                + '<div class="admin-form-actions"><button type="submit" class="admin-button admin-button-primary">احسب</button></div></form><div id="preview-result"></div></section>'
                + '<section class="admin-card"><h2>سجل العمولات</h2><p class="admin-note">' + esc(x.ledger_note) + '</p>'
                + '<form id="ledger-filters" class="admin-toolbar"><input class="admin-input" name="search" value="' + esc(ledgerSearch) + '" placeholder="رقم القيد أو الحجز أو العقار أو اسم / هاتف المتحمل">'
                + '<select class="admin-select" name="status"><option value="all" ' + (!ledgerStatus || ledgerStatus === 'all' ? 'selected' : '') + '>كل الحالات</option>'
                + '<option value="estimated" ' + (ledgerStatus === 'estimated' ? 'selected' : '') + '>تقديري</option><option value="due" ' + (ledgerStatus === 'due' ? 'selected' : '') + '>مستحق</option>'
                + '<option value="paid" ' + (ledgerStatus === 'paid' ? 'selected' : '') + '>محصّل</option><option value="waived" ' + (ledgerStatus === 'waived' ? 'selected' : '') + '>معفى</option><option value="cancelled" ' + (ledgerStatus === 'cancelled' ? 'selected' : '') + '>ملغي</option>'
                + '</select><input class="admin-input" name="from" type="date" value="' + esc(ledgerFrom) + '" aria-label="من تاريخ">'
                + '<input class="admin-input" name="to" type="date" value="' + esc(ledgerTo) + '" aria-label="إلى تاريخ">'
                + '<button type="submit" class="admin-button admin-button-primary">تصفية السجل</button><button type="button" class="admin-button" id="ledger-reset">إعادة ضبط</button></form><div id="ledger"></div></section>';

            host.querySelector<HTMLFormElement>('#settings')?.addEventListener('submit', async event => {
                event.preventDefault();
                const form = event.currentTarget as HTMLFormElement;
                const values = new FormData(form);
                const submit = form.querySelector<HTMLButtonElement>('button[type="submit"]');
                if (submit) submit.disabled = true;
                try {
                    await api('/admin/commissions/settings', 'PUT', {
                        is_enabled: values.get('is_enabled') === '1',
                        calculation_type: values.get('calculation_type'),
                        rate: Number(values.get('rate')),
                        basis: values.get('basis'),
                        frequency: values.get('frequency'),
                        payer: values.get('payer'),
                        currency: 'EGP',
                    });
                    toast(root, 'تم حفظ إعدادات العمولة.');
                    await load();
                } catch (error) {
                    toast(root, error instanceof Error ? error.message : 'تعذر حفظ الإعدادات.', true);
                    if (submit) submit.disabled = false;
                }
            });

            const settingsForm = host.querySelector<HTMLFormElement>('#settings');
            const calculationType = settingsForm?.elements.namedItem('calculation_type');
            const rateInput = settingsForm?.elements.namedItem('rate');
            if (calculationType instanceof HTMLSelectElement) {
                calculationType.addEventListener('change', () => {
                    if (rateInput instanceof HTMLInputElement) {
                        rateInput.max = calculationType.value === 'percentage' ? '100' : '1000000';
                    }
                });
            }

            host.querySelector<HTMLFormElement>('#campaign')?.addEventListener('submit', async event => {
                event.preventDefault();
                const form = event.currentTarget as HTMLFormElement;
                const submit = form.querySelector<HTMLButtonElement>('button[type="submit"]');
                if (submit) submit.disabled = true;
                try {
                    await api('/admin/commissions/campaigns', 'POST', campaignPayload(new FormData(form)));
                    toast(root, 'تم إنشاء العرض.');
                    campaignPage = 1;
                    await load();
                } catch (error) {
                    toast(root, error instanceof Error ? error.message : 'تعذر إنشاء العرض.', true);
                    if (submit) submit.disabled = false;
                }
            });

            host.querySelector<HTMLFormElement>('#campaign-filters')?.addEventListener('submit', event => {
                event.preventDefault();
                const values = new FormData(event.currentTarget as HTMLFormElement);
                campaignSearch = String(values.get('search') ?? '').trim();
                campaignStatus = String(values.get('status') ?? 'all');
                campaignPage = 1;
                void load();
            });
            host.querySelector<HTMLButtonElement>('#campaign-reset')?.addEventListener('click', () => {
                campaignSearch = '';
                campaignStatus = 'all';
                campaignPage = 1;
                void load();
            });

            host.querySelectorAll<HTMLElement>('[data-edit-campaign]').forEach(button => {
                button.addEventListener('click', () => {
                    const item = campaigns.find(campaign => campaign.id === Number(button.dataset.editCampaign));
                    if (item) commissionCampaignModal(root, item, load);
                });
            });

            host.querySelectorAll<HTMLButtonElement>('[data-campaign]').forEach(button => {
                button.addEventListener('click', async () => {
                    button.disabled = true;
                    try {
                        await api('/admin/commissions/campaigns/' + button.dataset.campaign, 'PATCH', {
                            is_active: button.dataset.active !== 'true',
                        });
                        toast(root, 'تم تحديث حالة العرض.');
                        await load();
                    } catch (error) {
                        button.disabled = false;
                        toast(root, error instanceof Error ? error.message : 'تعذر تحديث العرض.', true);
                    }
                });
            });

            host.querySelector<HTMLFormElement>('#preview')?.addEventListener('submit', async event => {
                event.preventDefault();
                const form = event.currentTarget as HTMLFormElement;
                const submit = form.querySelector<HTMLButtonElement>('button[type="submit"]');
                const resultBox = host.querySelector<HTMLElement>('#preview-result');
                if (submit) submit.disabled = true;
                try {
                    const result = (await api('/admin/commissions/preview', 'POST', {
                        monthly_rent: Number(new FormData(form).get('monthly_rent')),
                        duration_months: Number(new FormData(form).get('duration_months')),
                        role: new FormData(form).get('role'),
                    })).data;
                    if (resultBox) resultBox.innerHTML = '<div class="admin-detail-grid">'
                        + detail('أساس الحساب', money(result.commission_base))
                        + detail('عدد مرات الحساب', result.calculation_units)
                        + detail('قبل الخصم', money(result.gross_commission))
                        + detail('الخصم', result.discount_percentage + '% · ' + money(result.discount_amount))
                        + detail('الصافي', money(result.net_commission))
                        + detail('العرض', result.campaign?.name ?? 'لا يوجد')
                        + detail('المتحمل', ({ owner: 'المالك', tenant: 'المستأجر', split: 'حسب اتفاق الطرفين' } as R)[result.payer] ?? result.payer)
                        + '</div><p class="admin-note">' + esc(result.note) + ' ' + esc(result.campaign_note ?? '') + '</p>';
                } catch (error) {
                    toast(root, error instanceof Error ? error.message : 'تعذر حساب العمولة.', true);
                } finally {
                    if (submit) submit.disabled = false;
                }
            });

            host.querySelector<HTMLFormElement>('#ledger-filters')?.addEventListener('submit', event => {
                event.preventDefault();
                const values = new FormData(event.currentTarget as HTMLFormElement);
                ledgerSearch = String(values.get('search') ?? '').trim();
                ledgerStatus = String(values.get('status') ?? 'all');
                ledgerFrom = String(values.get('from') ?? '');
                ledgerTo = String(values.get('to') ?? '');
                ledgerPage = 1;
                void loadLedger();
            });
            host.querySelector<HTMLButtonElement>('#ledger-reset')?.addEventListener('click', () => {
                ledgerSearch = '';
                ledgerStatus = '';
                ledgerFrom = '';
                ledgerTo = '';
                ledgerPage = 1;
                void loadLedger();
            });

            await loadLedger();
        } catch (error) {
            host.innerHTML = '<p class="admin-error">' + esc(error instanceof Error ? error.message : 'تعذر تحميل إعدادات العمولة.') + '</p>';
        }
    };

    host.addEventListener('click', event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        const campaignPageButton = target.closest<HTMLElement>('[data-campaign-page]');
        if (campaignPageButton && host.querySelector('#campaign-pagination')?.contains(campaignPageButton)) {
            campaignPage = Number(campaignPageButton.dataset.campaignPage ?? 1);
            void load();
            return;
        }

        const page = target.closest<HTMLElement>('[data-page]');
        if (!page || !host.querySelector('#ledger')?.contains(page)) return;
        ledgerPage = Number(page.dataset.page ?? 1);
        void loadLedger();
    });

    void load();
}
function campaignPayload(values: FormData): R {
    const startsAt = String(values.get('starts_at') ?? '');
    const endsAt = String(values.get('ends_at') ?? '');
    return {
        name: String(values.get('name') ?? '').trim(),
        discount_percentage: Number(values.get('discount_percentage')),
        audience: values.get('audience'),
        is_active: values.get('is_active') === 'on',
        starts_at: startsAt ? new Date(startsAt).toISOString() : null,
        ends_at: endsAt ? new Date(endsAt).toISOString() : null,
    };
}

function commissionCampaignModal(root: HTMLElement, item: R, reload: () => Promise<void>): void {
    const dialog = modal('تعديل العرض الترويجي',
        '<form id="campaign-edit-form" class="admin-form">'
        + '<label>اسم العرض<input class="admin-input" name="name" maxlength="150" required value="' + esc(item.name) + '"></label>'
        + '<label>الخصم %<input class="admin-input" name="discount_percentage" type="number" min="0" max="100" step=".01" required value="' + esc(item.discount_percentage) + '"></label>'
        + '<label>الفئة<select class="admin-select" name="audience">'
        + '<option value="all" ' + (item.audience === 'all' ? 'selected' : '') + '>كل المستخدمين</option>'
        + '<option value="student" ' + (item.audience === 'student' ? 'selected' : '') + '>الطلاب</option>'
        + '<option value="tenant" ' + (item.audience === 'tenant' ? 'selected' : '') + '>المستأجرون</option>'
        + '<option value="owner" ' + (item.audience === 'owner' ? 'selected' : '') + '>الملاك والسماسرة</option>'
        + '</select></label>'
        + '<label>بداية العرض<input class="admin-input" name="starts_at" type="datetime-local" value="' + dateTimeLocal(item.starts_at) + '"></label>'
        + '<label>نهاية العرض<input class="admin-input" name="ends_at" type="datetime-local" value="' + dateTimeLocal(item.ends_at) + '"></label>'
        + '<label class="admin-check"><input type="checkbox" name="is_active" ' + (item.is_active ? 'checked' : '') + '> العرض نشط</label>'
        + '<button class="admin-button admin-button-primary">حفظ التعديلات</button></form>');

    dialog.querySelector<HTMLFormElement>('#campaign-edit-form')?.addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget as HTMLFormElement;
        const button = form.querySelector<HTMLButtonElement>('button[type="submit"],button:not([type])');
        if (button) button.disabled = true;
        try {
            await api('/admin/commissions/campaigns/' + item.id, 'PATCH', campaignPayload(new FormData(form)));
            dialog.close();
            toast(root, 'تم تعديل بيانات العرض.');
            await reload();
        } catch (error) {
            toast(root, error instanceof Error ? error.message : 'تعذر تعديل العرض.', true);
            if (button) button.disabled = false;
        }
    });
}

function metric(label: string, value: string): string { return '<article class="admin-metric"><span>' + esc(label) + '</span><strong>' + esc(value) + '</strong></article>'; }

function contentManager(root: HTMLElement): void {
    const f: R = { type: 'ad', search: '', status: 'all', locale: '', page: 1 };
    shell(root, 'الإعلانات والنصائح القانونية', 'إدارة الإعلانات وبنرات التطبيق والنصائح القانونية.',
        '<section class="admin-card">'
        + '<div class="admin-toolbar">'
        + '<button class="admin-button admin-button-primary" data-kind="ad" aria-pressed="true">الإعلانات</button>'
        + '<button class="admin-button" data-kind="legal_tip" aria-pressed="false">النصائح القانونية</button>'
        + '<form id="filters" class="admin-inline-form">'
        + '<input class="admin-input" type="search" name="search" placeholder="العنوان أو نص المحتوى">'
        + '<select class="admin-select" name="locale"><option value="">كل اللغات</option><option value="ar">العربية</option><option value="en">English</option></select>'
        + '<select class="admin-select" name="status"><option value="all">كل الحالات</option><option value="published">منشور الآن</option><option value="scheduled">مجدول</option><option value="expired">انتهى موعده</option><option value="active">مفعّل</option><option value="inactive">متوقف</option></select>'
        + '<button class="admin-button admin-button-primary" type="submit">تصفية</button>'
        + '<button class="admin-button" type="reset">مسح</button>'
        + '</form><button class="admin-button admin-button-primary" id="add">إضافة محتوى</button></div>'
        + '<div id="content-summary" class="admin-metric-grid"><div class="admin-loading">جارٍ تحميل الملخص...</div></div>'
        + '<div id="content-list" class="admin-loading">جارٍ تحميل المحتوى...</div></section>');

    const box = root.querySelector<HTMLElement>('#content-list');
    const form = root.querySelector<HTMLFormElement>('#filters');
    const summaryBox = root.querySelector<HTMLElement>('#content-summary');
    if (!box || !form) return;

    let requestSequence = 0;
    let currentItems = new Map<number, R>();

    const setKindButtons = (): void => {
        root.querySelectorAll<HTMLButtonElement>('[data-kind]').forEach(button => {
            const selected = button.dataset.kind === f.type;
            button.classList.toggle('admin-button-primary', selected);
            button.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });
    };

    const publicationState = (item: R): { label: string; tone: string } => {
        if (!item.is_active) return { label: 'متوقف', tone: 'neutral' };
        const now = Date.now();
        const startsAt = item.starts_at ? new Date(String(item.starts_at)).getTime() : null;
        const endsAt = item.ends_at ? new Date(String(item.ends_at)).getTime() : null;
        if (startsAt !== null && Number.isFinite(startsAt) && startsAt > now) return { label: 'مجدول', tone: 'warn' };
        if (endsAt !== null && Number.isFinite(endsAt) && endsAt < now) return { label: 'منتهي', tone: 'bad' };
        return { label: 'منشور', tone: 'good' };
    };

    const safeHttpUrl = (value: unknown): string => {
        if (typeof value !== 'string' || !value.trim()) return '';
        try {
            const parsed = new URL(value);
            return parsed.protocol === 'https:' || parsed.protocol === 'http:' ? parsed.href : '';
        } catch {
            return '';
        }
    };

    const load = async (): Promise<void> => {
        const sequence = ++requestSequence;
        box.innerHTML = '<div class="admin-loading">جارٍ تحميل المحتوى...</div>';

        try {
            const payload = await api('/admin/content' + query(f));
            if (sequence !== requestSequence) return;

            const items = rows(payload);
            currentItems = new Map(items.map(item => [Number(item.id), item]));
            const summary = payload.summary ?? {};

            if (summaryBox) {
                summaryBox.innerHTML = metric('إجمالي المحتوى', String(summary.total ?? 0))
                    + metric('منشور الآن', String(summary.published ?? 0))
                    + metric('مجدول', String(summary.scheduled ?? 0))
                    + metric('منتهي', String(summary.expired ?? 0))
                    + metric('متوقف', String(summary.inactive ?? 0));
            }

            const resultRows = items.map(item => {
                const state = publicationState(item);
                const imageUrl = safeHttpUrl(item.image_url);
                const language = item.locale === 'ar' ? 'العربية' : item.locale === 'en' ? 'English' : item.locale;
                const bodyPreview = String(item.body ?? '').trim();
                const details = (item.starts_at ? 'من: ' + date(item.starts_at) : 'يبدأ فورًا')
                    + ' · ' + (item.ends_at ? 'إلى: ' + date(item.ends_at) : 'دون تاريخ انتهاء');

                return '<tr><td><strong>' + esc(item.title) + '</strong>'
                    + (bodyPreview ? '<small class="admin-note">' + esc(bodyPreview.slice(0, 110)) + (bodyPreview.length > 110 ? '…' : '') + '</small>' : '')
                    + '</td><td>' + esc(item.content_type === 'ad' ? 'إعلان' : 'نصيحة قانونية') + '</td>'
                    + '<td>' + esc(language) + '</td>'
                    + '<td>' + (imageUrl ? '<a href="' + esc(imageUrl) + '" target="_blank" rel="noopener noreferrer">عرض الصورة</a>' : '—') + '</td>'
                    + '<td><span class="admin-status ' + esc(state.tone) + '">' + esc(state.label) + '</span></td>'
                    + '<td>' + esc(item.sort_order ?? 0) + '</td>'
                    + '<td><small>' + esc(details) + '</small></td>'
                    + '<td><button class="admin-button" data-edit="' + esc(item.id) + '">تعديل</button> '
                    + '<button class="admin-button" data-toggle="' + esc(item.id) + '">' + (item.is_active ? 'إيقاف' : 'تفعيل') + '</button> '
                    + '<button class="admin-button admin-button-danger" data-delete="' + esc(item.id) + '">حذف</button></td></tr>';
            });

            box.innerHTML = table(['العنوان والمحتوى', 'النوع', 'اللغة', 'الصورة', 'حالة النشر', 'الترتيب', 'فترة النشر', 'الإجراءات'], resultRows, 'لا يوجد محتوى مطابق للفلاتر.')
                + pager(payload.meta ?? {}, Number(payload.meta?.current_page ?? f.page));
        } catch (error) {
            if (sequence !== requestSequence) return;
            box.innerHTML = '<p class="admin-error">' + esc(error instanceof Error ? error.message : 'تعذر تحميل المحتوى.') + '</p>';
        }
    };

    form.addEventListener('submit', event => {
        event.preventDefault();
        const values = new FormData(form);
        f.search = String(values.get('search') ?? '').trim();
        f.status = String(values.get('status') ?? 'all');
        f.locale = String(values.get('locale') ?? '');
        f.page = 1;
        void load();
    });

    form.addEventListener('reset', () => {
        window.setTimeout(() => {
            f.search = '';
            f.status = 'all';
            f.locale = '';
            f.page = 1;
            void load();
        }, 0);
    });

    root.querySelectorAll<HTMLButtonElement>('[data-kind]').forEach(button => {
        button.addEventListener('click', () => {
            f.type = button.dataset.kind === 'legal_tip' ? 'legal_tip' : 'ad';
            f.page = 1;
            setKindButtons();
            void load();
        });
    });

    root.querySelector('#add')?.addEventListener('click', () => contentModal(root, f.type, null, load));

    root.addEventListener('click', async event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        const pageButton = target.closest<HTMLElement>('[data-page]');
        if (pageButton && box.contains(pageButton)) {
            const nextPage = Number(pageButton.dataset.page);
            if (Number.isInteger(nextPage) && nextPage > 0) {
                f.page = nextPage;
                await load();
            }
            return;
        }

        const editButton = target.closest<HTMLElement>('[data-edit]');
        if (editButton && box.contains(editButton)) {
            const item = currentItems.get(Number(editButton.dataset.edit));
            if (item) contentModal(root, item.content_type || f.type, item, load);
            return;
        }

        const toggleButton = target.closest<HTMLElement>('[data-toggle]');
        if (toggleButton && box.contains(toggleButton)) {
            const item = currentItems.get(Number(toggleButton.dataset.toggle));
            if (!item) return;

            try {
                await api('/admin/content/' + item.id, 'PATCH', { is_active: !item.is_active });
                toast(root, item.is_active ? 'تم إيقاف المحتوى.' : 'تم تفعيل المحتوى.');
                await load();
            } catch (error) {
                toast(root, error instanceof Error ? error.message : 'تعذر تغيير حالة المحتوى.', true);
            }
            return;
        }

        const deleteButton = target.closest<HTMLElement>('[data-delete]');
        if (deleteButton && box.contains(deleteButton)) {
            if (!window.confirm('سيتم حذف هذا المحتوى نهائيًا. هل تريد المتابعة؟')) return;

            try {
                await api('/admin/content/' + deleteButton.dataset.delete, 'DELETE');
                toast(root, 'تم حذف المحتوى.');
                await load();
            } catch (error) {
                toast(root, error instanceof Error ? error.message : 'تعذر حذف المحتوى.', true);
            }
        }
    });

    setKindButtons();
    void load();
}
async function uploadCmsImage(file: File): Promise<string> {
    const form = new FormData();
    form.append('image', file);
    const response = await adminApiRequest<R>('/api/v1/admin/content/upload-image', {
        method: 'POST',
        body: form,
    });
    const imageUrl = response.data?.image_url;
    if (typeof imageUrl !== 'string' || !imageUrl) {
        throw new Error('لم يرجع الخادم رابط الصورة بعد الرفع.');
    }
    return imageUrl;
}

function contentModal(root: HTMLElement, type: string, item: R | null, reload: () => Promise<void>): void {
    const d = modal(item ? 'تعديل المحتوى' : 'إضافة محتوى',
        '<form id="content-form" class="admin-form">'
        + '<label>العنوان<input class="admin-input" name="title" maxlength="180" required value="' + esc(item?.title) + '"></label>'
        + '<label>الوصف<textarea class="admin-textarea" name="body" maxlength="20000">' + esc(item?.body) + '</textarea></label>'
        + '<label>رابط الصورة<input class="admin-input" name="image_url" type="url" value="' + esc(item?.image_url) + '" placeholder="https://..."></label>'
        + '<label>أو ارفع صورة من جهازك<input class="admin-input" name="image_file" type="file" accept="image/jpeg,image/png,image/webp"></label>'
        + '<p class="admin-note">الأنواع المسموحة JPG وPNG وWEBP، بحد أقصى 5 ميجابايت. عند اختيار ملف جديد سيحل محل رابط الصورة الحالي.</p>'
        + '<label>الرابط المستهدف<input class="admin-input" name="target_url" type="url" value="' + esc(item?.target_url) + '" placeholder="https://..."></label>'
        + '<label>اللغة<select name="locale" class="admin-select"><option value="ar" ' + (item?.locale === 'ar' || !item ? 'selected' : '') + '>العربية</option><option value="en" ' + (item?.locale === 'en' ? 'selected' : '') + '>English</option></select></label>'
        + '<label>الترتيب<input class="admin-input" name="sort_order" type="number" min="0" max="65535" step="1" required value="' + esc(item?.sort_order ?? 0) + '"></label>'
        + '<label>بداية النشر<input class="admin-input" name="starts_at" type="datetime-local" value="' + dateTimeLocal(item?.starts_at) + '"></label>'
        + '<label>نهاية النشر<input class="admin-input" name="ends_at" type="datetime-local" value="' + dateTimeLocal(item?.ends_at) + '"></label>'
        + '<label class="admin-check"><input type="checkbox" name="is_active" ' + (item?.is_active ? 'checked' : '') + '> تفعيل المحتوى (يظهر خلال فترة النشر فقط)</label>'
        + '<button class="admin-button admin-button-primary" type="submit">حفظ المحتوى</button></form>'
        + '<section class="admin-content-preview"><h3>معاينة قبل النشر</h3><div id="content-preview-card" class="content-preview-card"></div></section>');

    const preview = d.querySelector<HTMLElement>('#content-preview-card');
    const titleInput = d.querySelector<HTMLInputElement>('[name="title"]');
    const bodyInput = d.querySelector<HTMLTextAreaElement>('[name="body"]');
    const imageInput = d.querySelector<HTMLInputElement>('[name="image_url"]');
    const imageFileInput = d.querySelector<HTMLInputElement>('[name="image_file"]');
    const targetInput = d.querySelector<HTMLInputElement>('[name="target_url"]');
    const startsAtInput = d.querySelector<HTMLInputElement>('[name="starts_at"]');
    const endsAtInput = d.querySelector<HTMLInputElement>('[name="ends_at"]');
    let previewObjectUrl: string | null = null;

    d.addEventListener('close', () => {
        if (previewObjectUrl) URL.revokeObjectURL(previewObjectUrl);
    }, { once: true });

    const updatePreview = (): void => {
        if (!preview) return;
        const title = titleInput?.value.trim() || 'عنوان المحتوى';
        const body = bodyInput?.value.trim() || 'سيظهر نص المحتوى هنا.';
        const target = targetInput?.value.trim() || '';

        if (previewObjectUrl) URL.revokeObjectURL(previewObjectUrl);
        previewObjectUrl = null;

        let image = '';
        const selectedFile = imageFileInput?.files?.[0];
        if (selectedFile) {
            previewObjectUrl = URL.createObjectURL(selectedFile);
            image = previewObjectUrl;
        } else {
            const imageValue = imageInput?.value.trim() || '';
            if (imageValue) {
                try {
                    const parsed = new URL(imageValue);
                    if (parsed.protocol === 'https:' || parsed.protocol === 'http:') image = parsed.href;
                } catch {
                    image = '';
                }
            }
        }

        preview.innerHTML = (image
            ? '<img class="content-preview-image" src="' + esc(image) + '" alt="معاينة صورة المحتوى">'
            : '<div class="content-preview-image content-preview-image-empty">لا توجد صورة</div>')
            + '<div class="content-preview-copy"><strong>' + esc(title) + '</strong>'
            + '<p>' + esc(body) + '</p>'
            + (target ? '<small dir="ltr">' + esc(target) + '</small>' : '')
            + '<span>' + (type === 'ad' ? 'إعلان RENTO' : 'نصيحة قانونية') + '</span></div>';

        const imageElement = preview.querySelector<HTMLImageElement>('img');
        imageElement?.addEventListener('error', () => {
            imageElement.replaceWith(Object.assign(document.createElement('div'), {
                className: 'content-preview-image content-preview-image-empty',
                textContent: 'تعذر تحميل الصورة',
            }));
        }, { once: true });
    };

    [titleInput, bodyInput, imageInput, targetInput].forEach(input => {
        input?.addEventListener('input', updatePreview);
    });
    imageFileInput?.addEventListener('change', updatePreview);
    startsAtInput?.addEventListener('change', () => {
        if (endsAtInput) endsAtInput.min = startsAtInput.value;
    });
    updatePreview();

    d.querySelector<HTMLFormElement>('#content-form')?.addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget as HTMLFormElement;
        const values = new FormData(form);
        const startsAt = String(values.get('starts_at') ?? '');
        const endsAt = String(values.get('ends_at') ?? '');
        const sortOrder = Number(values.get('sort_order') ?? 0);
        const saveButton = form.querySelector<HTMLButtonElement>('button[type="submit"]');

        if (startsAt && endsAt && new Date(endsAt).getTime() < new Date(startsAt).getTime()) {
            toast(root, 'تاريخ نهاية النشر يجب أن يكون بعد تاريخ البداية أو مساويًا له.', true);
            endsAtInput?.focus();
            return;
        }
        if (!Number.isInteger(sortOrder) || sortOrder < 0 || sortOrder > 65535) {
            toast(root, 'الترتيب يجب أن يكون رقمًا صحيحًا بين 0 و65535.', true);
            return;
        }

        if (saveButton) saveButton.disabled = true;

        try {
            let imageUrl = String(values.get('image_url') ?? '').trim();
            const imageFile = imageFileInput?.files?.[0];

            if (imageFile) {
                if (imageFile.size > 5 * 1024 * 1024) {
                    throw new Error('حجم الصورة يجب ألا يتجاوز 5 ميجابايت.');
                }
                if (!['image/jpeg', 'image/png', 'image/webp'].includes(imageFile.type)) {
                    throw new Error('صيغة الصورة يجب أن تكون JPG أو PNG أو WEBP.');
                }
                imageUrl = await uploadCmsImage(imageFile);
            }

            const data = {
                content_type: type,
                title: String(values.get('title') ?? '').trim(),
                body: String(values.get('body') ?? '').trim() || null,
                image_url: imageUrl || null,
                target_url: String(values.get('target_url') ?? '').trim() || null,
                locale: String(values.get('locale') ?? 'ar'),
                sort_order: sortOrder,
                is_active: values.get('is_active') === 'on',
                starts_at: startsAt ? new Date(startsAt).toISOString() : null,
                ends_at: endsAt ? new Date(endsAt).toISOString() : null,
            };

            if (item) await api('/admin/content/' + item.id, 'PATCH', data);
            else await api('/admin/content', 'POST', data);

            d.close();
            toast(root, imageFile ? 'تم رفع الصورة وحفظ المحتوى.' : 'تم حفظ المحتوى.');
            await reload();
        } catch (error) {
            toast(root, error instanceof Error ? error.message : 'تعذر حفظ المحتوى.', true);
            if (saveButton) saveButton.disabled = false;
        }
    });
}
