import { renderAdminLayout } from '../layout';
import { adminApiRequest, appPath, escapeHtml } from '../utils';

type R = Record<string, any>;

interface RentalRecord {
    id: number;
    booking_id: number;
    status: string;
    starts_on: string;
    ends_on: string | null;
    rent: R | null;
    deposit: R | null;
    notes: string | null;
    created_at: string;
    confirmed_at: string | null;
    checked_in_at?: string | null;
    checked_out_at?: string | null;
    handovers?: Array<{
        id: number;
        type: string;
        status: string;
        recorded_at: string;
        checklist: Record<string, unknown>;
        notes: string | null;
        confirmation_notes: string | null;
        dispute_reason: string | null;
        submitted_by?: { id: number; full_name: string } | null;
        confirmed_by?: { id: number; full_name: string } | null;
        attachments?: Array<{ id: number; name: string; mime_type: string; size_bytes: number; checksum_sha256: string }>;
    }>;
    cancellation_requests?: Array<{
        id: number;
        status: string;
        reason: string;
        response_notes: string | null;
        requested_by?: { id: number; full_name: string } | null;
        responded_by?: { id: number; full_name: string } | null;
        created_at: string;
        responded_at: string | null;
        withdrawn_at: string | null;
    }>;
    renewal_requests?: Array<{
        id: number;
        status: string;
        previous_ends_on: string;
        proposed_ends_on: string;
        notes: string | null;
        response_notes: string | null;
        requested_by?: { id: number; full_name: string } | null;
        responded_by?: { id: number; full_name: string } | null;
        created_at: string;
        responded_at: string | null;
        withdrawn_at: string | null;
    }>;
    property?: { id: number; code: string; title: string; governorate: string; city: string; district: string } | null;
    tenant?: { id: number; full_name: string; role: string } | null;
    owner?: { id: number; full_name: string } | null;
    room?: { id: number; name: string; beds_count: number } | null;
}

interface RentalPage {
    data: RentalRecord[];
    current_page: number;
    last_page: number;
    total: number;
}

interface RentalEnvelope<T> {
    success: boolean;
    data: T;
    summary?: Record<string, number>;
}

const statuses: Record<string, string> = {
    pending_confirmation: 'بانتظار تأكيد المستأجر',
    confirmed: 'مؤكد — بانتظار الاستلام',
    active: 'إقامة جارية — تم الاستلام',
    completed: 'مكتمل — تم التسليم',
    declined: 'رفضه المستأجر',
    cancelled: 'ملغي',
};

function esc(value: unknown): string {
    return escapeHtml(value ?? '—');
}

function dateLabel(value: unknown): string {
    if (!value) return '—';
    const date = new Date(String(value));
    if (Number.isNaN(date.getTime())) return '—';

    return new Intl.DateTimeFormat('ar-EG', { dateStyle: 'medium' }).format(date);
}

function money(value: unknown): string {
    const amount = Number(value);
    if (!Number.isFinite(amount)) return '—';

    return new Intl.NumberFormat('ar-EG', {
        style: 'currency',
        currency: 'EGP',
        maximumFractionDigits: 2,
    }).format(amount);
}

function badge(status: string): string {
    const tone = status === 'confirmed' ? 'good'
        : status === 'pending_confirmation' ? 'warn'
            : status === 'declined' || status === 'cancelled' ? 'bad' : 'neutral';

    return '<span class="admin-status ' + tone + '">' + esc(statuses[status] ?? status) + '</span>';
}

function detail(label: string, value: unknown): string {
    return '<div><span class="admin-detail-label">' + esc(label)
        + '</span><strong class="admin-detail-value">' + esc(value) + '</strong></div>';
}

export function renderRentalsPage(root: HTMLElement): void {
    renderAdminLayout(root, 'دورة الإيجار',
        '<div class="admin-page-heading"><div><p class="admin-eyebrow">إدارة الإيجارات</p>'
        + '<p class="admin-description">متابعة مقترحات الإيجار وتأكيد المستأجر، مع عرض مستقل عن طلبات الحجز. التأكيد لا يعني أن المستأجر استلم الوحدة فعليًا.</p></div>'
        + '<button class="admin-button" type="button" data-refresh-rentals>تحديث</button></div>'
        + '<section class="admin-card"><form id="rental-filters" class="admin-toolbar">'
        + '<input class="admin-input" type="search" name="search" placeholder="رقم الإيجار أو الحجز أو اسم المستأجر أو العقار">'
        + '<select class="admin-select" name="status"><option value="all">كل الحالات</option>'
        + Object.entries(statuses).map(([key, label]) => '<option value="' + esc(key) + '">' + esc(label) + '</option>').join('')
        + '</select><input class="admin-input" type="date" name="from" aria-label="بداية الإيجار من">'
        + '<input class="admin-input" type="date" name="to" aria-label="بداية الإيجار إلى">'
        + '<button class="admin-button admin-button-primary" type="submit">تصفية</button>'
        + '<button class="admin-button" type="reset">مسح الفلاتر</button></form>'
        + '<div id="rental-summary" class="admin-metric-grid"><div class="admin-loading">جارٍ تحميل الإيجارات...</div></div>'
        + '<div id="rental-list" class="admin-loading">جارٍ تحميل الإيجارات...</div>'
        + '<div id="rental-pager" class="admin-pager"></div></section>');

    const form = root.querySelector<HTMLFormElement>('#rental-filters');
    const list = root.querySelector<HTMLElement>('#rental-list');
    const summary = root.querySelector<HTMLElement>('#rental-summary');
    const pager = root.querySelector<HTMLElement>('#rental-pager');

    if (!form || !list || !summary || !pager) return;

    let page = 1;
    let busy = false;
    let filters = { search: '', status: 'all', from: '', to: '' };

    const load = async (): Promise<void> => {
        if (busy) return;
        busy = true;
        list.innerHTML = '<div class="admin-loading">جارٍ تحميل الإيجارات...</div>';

        try {
            const params = new URLSearchParams({ page: String(page) });
            Object.entries(filters).forEach(([key, value]) => {
                if (value !== '') params.set(key, value);
            });

            const response = await adminApiRequest<RentalEnvelope<RentalPage>>(
                '/api/v1/admin/rentals?' + params.toString(),
            );
            const result = response.data;
            const rentals = Array.isArray(result?.data) ? result.data : [];
            const total = Number(result?.total ?? rentals.length);
            const lastPage = Math.max(1, Number(result?.last_page ?? 1));
            const totals = response.summary ?? {};

            summary.innerHTML = [
                ['إجمالي السجلات', Number(totals.total ?? total)],
                ['بانتظار التأكيد', Number(totals.pending_confirmation ?? 0)],
                ['مؤكدة', Number(totals.confirmed ?? 0)],
                ['مرفوضة / ملغاة', Number(totals.declined ?? 0) + Number(totals.cancelled ?? 0)],
            ].map(([label, value]) => '<article class="admin-metric"><span>'
                + esc(label) + '</span><strong>' + esc(value) + '</strong></article>').join('');

            if (rentals.length === 0) {
                list.innerHTML = '<div class="admin-empty">لا توجد سجلات إيجار تطابق عوامل التصفية الحالية.</div>';
            } else {
                list.innerHTML = '<div class="admin-table-wrap"><table class="admin-table">'
                    + '<thead><tr><th>رقم الإيجار</th><th>العقار</th><th>المستأجر</th><th>المالك / الإدارة</th><th>موعد البداية</th><th>الإيجار الشهري</th><th>الحالة</th><th>التفاصيل</th></tr></thead>'
                    + '<tbody>' + rentals.map(rental => '<tr>'
                        + '<td><strong class="admin-table-primary">#' + esc(rental.id) + '</strong>'
                        + '<small class="admin-table-secondary">حجز #' + esc(rental.booking_id) + '</small></td>'
                        + '<td><strong class="admin-table-primary">' + esc(rental.property?.title) + '</strong>'
                        + '<small class="admin-table-secondary" dir="ltr">' + esc(rental.property?.code) + '</small></td>'
                        + '<td>' + esc(rental.tenant?.full_name) + '</td>'
                        + '<td>' + esc(rental.owner?.full_name) + '</td>'
                        + '<td>' + esc(dateLabel(rental.starts_on)) + '</td>'
                        + '<td><strong>' + esc(money(rental.rent?.amount)) + '</strong></td>'
                        + '<td>' + badge(rental.status) + '</td>'
                        + '<td><button type="button" class="admin-button admin-button-small" data-rental-details="' + esc(rental.id) + '">التفاصيل</button></td>'
                        + '</tr>').join('') + '</tbody></table></div>';
            }

            pager.innerHTML = '<span>إجمالي النتائج: ' + esc(total)
                + (lastPage > 1 ? ' · صفحة ' + esc(page) + ' من ' + esc(lastPage) : '') + '</span>'
                + (lastPage > 1 ? '<div><button type="button" class="admin-button" data-rental-page="'
                    + Math.max(1, page - 1) + '" ' + (page <= 1 ? 'disabled' : '') + '>السابق</button>'
                    + '<button type="button" class="admin-button" data-rental-page="' + Math.min(lastPage, page + 1)
                    + '" ' + (page >= lastPage ? 'disabled' : '') + '>التالي</button></div>' : '');
        } catch (error) {
            list.innerHTML = '<div class="admin-empty admin-error">'
                + esc(error instanceof Error ? error.message : 'تعذر تحميل الإيجارات.') + '</div>';
            summary.innerHTML = '';
            pager.innerHTML = '';
        } finally {
            busy = false;
        }
    };

    const openDetails = async (rentalId: number): Promise<void> => {
        const dialog = document.createElement('dialog');
        dialog.className = 'admin-dialog';
        dialog.innerHTML = '<header><div><h2>تفاصيل الإيجار #' + esc(rentalId) + '</h2>'
            + '<p class="admin-muted">عرض سجل الإيجار والحجز المرتبط به.</p></div>'
            + '<button type="button" data-close aria-label="إغلاق">×</button></header>'
            + '<div class="admin-dialog-body"><div class="admin-loading">جارٍ تحميل التفاصيل...</div></div>';

        dialog.addEventListener('click', event => {
            const target = event.target;
            if (target === dialog || (target instanceof HTMLElement && target.closest('[data-close]'))) dialog.close();
        });
        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        dialog.showModal();

        try {
            const response = await adminApiRequest<RentalEnvelope<{ rental: RentalRecord }>>(
                '/api/v1/admin/rentals/' + rentalId,
            );
            const rental = response.data.rental;
            const body = dialog.querySelector<HTMLElement>('.admin-dialog-body');
            if (!body) return;

            const handovers = Array.isArray(rental.handovers) ? rental.handovers : [];
            const handoverLabels: Record<string, string> = {
                'check-in': 'استلام الوحدة',
                'check-out': 'تسليم الوحدة',
            };
            const handoverStatuses: Record<string, string> = {
                pending_confirmation: 'بانتظار تأكيد الطرف الآخر',
                confirmed: 'تم التأكيد من الطرفين',
                disputed: 'يوجد اعتراض',
            };
            const cancellationRequests = Array.isArray(rental.cancellation_requests) ? rental.cancellation_requests : [];
            const renewalRequests = Array.isArray(rental.renewal_requests) ? rental.renewal_requests : [];
            const requestStatuses: Record<string, string> = {
                pending: 'بانتظار رد الطرف الآخر',
                accepted: 'تمت الموافقة',
                declined: 'تم الرفض',
                withdrawn: 'تم السحب',
            };
            const cancellationMarkup = cancellationRequests.length
                ? cancellationRequests.map(item => '<article class="admin-card"><div class="admin-page-heading"><div><h4 class="admin-subheading">طلب إنهاء #' + esc(item.id) + '</h4>'
                    + '<p class="admin-muted">' + esc(requestStatuses[item.status] ?? item.status) + ' · ' + esc(dateLabel(item.created_at)) + '</p></div></div>'
                    + '<div class="admin-detail-grid">' + detail('مقدم الطلب', item.requested_by?.full_name)
                    + detail('صاحب الرد', item.responded_by?.full_name)
                    + detail('تاريخ الرد', dateLabel(item.responded_at))
                    + detail('تاريخ السحب', dateLabel(item.withdrawn_at)) + '</div>'
                    + '<p class="admin-note">سبب الطلب: ' + esc(item.reason) + '</p>'
                    + (item.response_notes ? '<p class="admin-note">ملاحظات الرد: ' + esc(item.response_notes) + '</p>' : '')
                    + '</article>').join('')
                : '<div class="admin-empty">لا توجد طلبات إنهاء مسجلة.</div>';
            const renewalMarkup = renewalRequests.length
                ? renewalRequests.map(item => '<article class="admin-card"><div class="admin-page-heading"><div><h4 class="admin-subheading">مقترح تمديد #' + esc(item.id) + '</h4>'
                    + '<p class="admin-muted">' + esc(requestStatuses[item.status] ?? item.status) + ' · ' + esc(dateLabel(item.created_at)) + '</p></div></div>'
                    + '<div class="admin-detail-grid">' + detail('مقدم المقترح', item.requested_by?.full_name)
                    + detail('صاحب الرد', item.responded_by?.full_name)
                    + detail('النهاية السابقة', dateLabel(item.previous_ends_on))
                    + detail('النهاية المقترحة', dateLabel(item.proposed_ends_on))
                    + detail('تاريخ الرد', dateLabel(item.responded_at))
                    + detail('تاريخ السحب', dateLabel(item.withdrawn_at)) + '</div>'
                    + (item.notes ? '<p class="admin-note">ملاحظات المقترح: ' + esc(item.notes) + '</p>' : '')
                    + (item.response_notes ? '<p class="admin-note">ملاحظات الرد: ' + esc(item.response_notes) + '</p>' : '')
                    + '</article>').join('')
                : '<div class="admin-empty">لا توجد مقترحات تمديد مسجلة.</div>';

            const handoverMarkup = handovers.length
                ? handovers.map(handover => {
                    const checklist = Object.entries(handover.checklist ?? {})
                        .map(([key, value]) => detail(key, typeof value === 'boolean' ? (value ? 'نعم' : 'لا') : value))
                        .join('');
                    const attachments = (handover.attachments ?? []).map(file =>
                        '<button type="button" class="admin-button admin-button-small" data-rental-attachment="'
                        + esc(rental.id) + '" data-handover-attachment="'
                        + esc(handover.id) + '" data-attachment-id="'
                        + esc(file.id) + '">' + esc(file.name) + ' · تنزيل</button>'
                    ).join(' ');
                    return '<article class="admin-card"><div class="admin-page-heading"><div><h3 class="admin-subheading">'
                        + esc(handoverLabels[handover.type] ?? handover.type) + ' #' + esc(handover.id) + '</h3>'
                        + '<p class="admin-muted">' + esc(handoverStatuses[handover.status] ?? handover.status)
                        + ' · ' + esc(dateLabel(handover.recorded_at)) + '</p></div></div>'
                        + '<div class="admin-detail-grid">' + detail('مقدم المحضر', handover.submitted_by?.full_name)
                        + detail(handover.status === 'disputed' ? 'صاحب الاعتراض' : 'مؤكد المحضر', handover.confirmed_by?.full_name)
                        + '</div><h4 class="admin-subheading">قائمة الفحص والعدادات</h4>'
                        + '<div class="admin-detail-grid">' + checklist + '</div>'
                        + '<p class="admin-note">' + esc(handover.notes || 'لا توجد ملاحظات بالمحضر.') + '</p>'
                        + (handover.confirmation_notes ? '<p class="admin-note">ملاحظات التأكيد: ' + esc(handover.confirmation_notes) + '</p>' : '')
                        + (handover.dispute_reason ? '<p class="admin-note admin-error">سبب الاعتراض: ' + esc(handover.dispute_reason) + '</p>' : '')
                        + '<div class="admin-toolbar">' + (attachments || '<span class="admin-muted">لا توجد صور مرفقة.</span>') + '</div>'
                        + '</article>';
                }).join('')
                : '<div class="admin-empty">لا توجد محاضر استلام أو تسليم مسجلة بعد.</div>';

            body.innerHTML = '<section class="admin-dialog-section"><h3 class="admin-subheading">بيانات الإيجار</h3>'
                + '<div class="admin-detail-grid">'
                + detail('الحالة', statuses[rental.status] ?? rental.status)
                + detail('رقم الإيجار', '#' + rental.id)
                + detail('رقم الحجز', '#' + rental.booking_id)
                + detail('تاريخ البداية المتفق عليه', dateLabel(rental.starts_on))
                + detail('تاريخ النهاية المتوقع', dateLabel(rental.ends_on))
                + detail('تاريخ تأكيد المستأجر', dateLabel(rental.confirmed_at))
                + detail('تاريخ الاستلام الفعلي', dateLabel(rental.checked_in_at))
                + detail('تاريخ التسليم الفعلي', dateLabel(rental.checked_out_at))
                + detail('الإيجار الشهري', money(rental.rent?.amount))
                + detail('وحدة التسعير', rental.rent?.pricing_unit)
                + detail('عدد الأسرة', rental.rent?.beds_count)
                + detail('التأمين المسجل', money(rental.deposit?.amount))
                + '</div></section>'
                + '<section class="admin-dialog-section"><h3 class="admin-subheading">الأطراف والعقار</h3>'
                + '<div class="admin-detail-grid">'
                + detail('المستأجر', rental.tenant?.full_name)
                + detail('المالك / الإدارة', rental.owner?.full_name)
                + detail('العقار', rental.property?.title)
                + detail('كود العقار', rental.property?.code)
                + detail('المحافظة', rental.property?.governorate)
                + detail('المدينة', rental.property?.city)
                + detail('المنطقة', rental.property?.district)
                + detail('الغرفة', rental.room?.name)
                + detail('تاريخ إنشاء السجل', dateLabel(rental.created_at))
                + '</div>'
                + '<p class="admin-note">' + esc(rental.notes || 'لا توجد ملاحظات إضافية.') + '</p>'
                + '<p class="admin-note">حالة الإقامة تعتمد على تأكيد محضري الاستلام والتسليم. سجل التسليم لا ينفذ خصمًا أو ردًا ماليًا تلقائيًا.</p>'
                + '</section>'
                + '<section class="admin-dialog-section"><h3 class="admin-subheading">طلبات إنهاء الإيجار</h3>'
                + cancellationMarkup + '</section>'
                + '<section class="admin-dialog-section"><h3 class="admin-subheading">مقترحات تمديد المدة</h3>'
                + renewalMarkup + '</section>'
                + '<section class="admin-dialog-section"><h3 class="admin-subheading">محاضر الاستلام والتسليم</h3>'
                + handoverMarkup + '</section>';
        } catch (error) {
            const body = dialog.querySelector<HTMLElement>('.admin-dialog-body');
            if (body) body.innerHTML = '<p class="admin-error">'
                + esc(error instanceof Error ? error.message : 'تعذر تحميل تفاصيل الإيجار.') + '</p>';
        }
    };

    form.addEventListener('submit', event => {
        event.preventDefault();
        const values = new FormData(form);
        filters = {
            search: String(values.get('search') ?? ''),
            status: String(values.get('status') ?? 'all'),
            from: String(values.get('from') ?? ''),
            to: String(values.get('to') ?? ''),
        };
        page = 1;
        void load();
    });

    form.addEventListener('reset', () => {
        window.setTimeout(() => {
            filters = { search: '', status: 'all', from: '', to: '' };
            page = 1;
            void load();
        }, 0);
    });

    root.addEventListener('click', event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        if (target.closest('[data-refresh-rentals]')) {
            void load();
            return;
        }

        const pageButton = target.closest<HTMLButtonElement>('[data-rental-page]');
        if (pageButton && !pageButton.disabled) {
            page = Number(pageButton.dataset.rentalPage ?? 1);
            void load();
            return;
        }

        const attachmentButton = target.closest<HTMLButtonElement>('[data-rental-attachment]');
        if (attachmentButton) {
            const rentalId = Number(attachmentButton.dataset.rentalAttachment);
            const handoverId = Number(attachmentButton.dataset.handoverAttachment);
            const attachmentId = Number(attachmentButton.dataset.attachmentId);
            if (rentalId > 0 && handoverId > 0 && attachmentId > 0) {
                void (async () => {
                    const tab = window.open('', '_blank');
                    if (!tab) throw new Error('اسمح بفتح النوافذ المنبثقة لتنزيل صورة المحضر.');
                    tab.opener = null;
                    try {
                        const token = sessionStorage.getItem('rento_admin_token');
                        const response = await fetch(appPath('/api/v1/admin/rentals/' + rentalId
                            + '/handovers/' + handoverId + '/attachments/' + attachmentId), {
                            credentials: 'omit',
                            headers: { Authorization: 'Bearer ' + token, Accept: 'application/octet-stream' },
                        });
                        if (!response.ok) throw new Error('تعذر تنزيل صورة المحضر.');
                        const blob = await response.blob();
                        const url = URL.createObjectURL(blob);
                        tab.location.replace(url);
                        window.setTimeout(() => URL.revokeObjectURL(url), 120000);
                    } catch (error) {
                        tab.close();
                        throw error;
                    }
                })().catch(error => window.alert(error instanceof Error ? error.message : 'تعذر تنزيل الملف.'));
            }
            return;
        }

        const details = target.closest<HTMLButtonElement>('[data-rental-details]');
        if (details) {
            const id = Number(details.dataset.rentalDetails);
            if (id > 0) void openDetails(id);
        }
    });

    void load();
}
