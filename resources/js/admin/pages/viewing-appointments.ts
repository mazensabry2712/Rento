import { renderAdminLayout } from '../layout';
import { adminApiRequest, escapeHtml } from '../utils';

type R = Record<string, any>;

interface ViewingPage {
    data: R[];
    meta?: {
        current_page?: number;
        last_page?: number;
        total?: number;
    };
}

interface ViewingEnvelope {
    success: boolean;
    data: R[] | ViewingPage;
    meta?: ViewingPage['meta'];
}

const statusLabels: Record<string, string> = {
    pending: 'بانتظار رد المالك',
    confirmed: 'مؤكد',
    rejected: 'مرفوض',
    cancelled: 'ملغي',
    completed: 'تمت المعاينة',
};

const roleLabels: Record<string, string> = {
    student: 'طالب',
    tenant: 'مستأجر',
    owner: 'مالك',
    broker: 'سمسار',
};

const rescheduleLabels: Record<string, string> = {
    pending: 'بانتظار قرار الإدارة',
    approved: 'تم قبول التغيير',
    rejected: 'تم رفض التغيير',
    cancelled: 'تم سحب الطلب',
};

function esc(value: unknown): string {
    return escapeHtml(value ?? '—');
}

function dateTime(value: unknown): string {
    if (!value) return '—';
    const parsed = new Date(String(value));
    if (Number.isNaN(parsed.getTime())) return '—';

    return new Intl.DateTimeFormat('ar-EG', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Africa/Cairo',
    }).format(parsed);
}

function statusBadge(value: unknown): string {
    const status = String(value ?? '');
    const tone = status === 'confirmed' || status === 'completed' ? 'good'
        : status === 'pending' ? 'warn'
            : status === 'rejected' || status === 'cancelled' ? 'bad' : 'neutral';

    return '<span class="admin-status ' + tone + '">' + esc(statusLabels[status] ?? status) + '</span>';
}

function detail(label: string, value: unknown): string {
    return '<div><span class="admin-detail-label">' + esc(label)
        + '</span><strong class="admin-detail-value">' + esc(value) + '</strong></div>';
}

function slotLabel(slot: R | null | undefined): string {
    if (!slot) return '—';
    return dateTime(slot.starts_at) + ' – ' + dateTime(slot.ends_at);
}

export function renderViewingAppointmentsPage(root: HTMLElement): void {
    renderAdminLayout(root, 'مواعيد المعاينة',
        '<div class="admin-page-heading"><div><p class="admin-eyebrow">متابعة المعاينات</p>'
        + '<p class="admin-description">عرض طلبات معاينة العقارات وحالات التأكيد والإلغاء وطلبات تغيير الموعد. هذه الشاشة للمتابعة فقط ولا تنفذ قرارات نيابة عن المالك أو إدارة الشركة.</p></div>'
        + '<button class="admin-button" type="button" data-refresh-viewings>تحديث</button></div>'
        + '<section class="admin-card"><form id="viewing-filters" class="admin-toolbar">'
        + '<input class="admin-input" type="search" name="search" placeholder="اسم العقار أو كوده أو اسم مقدم الطلب أو هاتفه">'
        + '<select class="admin-select" name="status"><option value="all">كل الحالات</option>'
        + Object.entries(statusLabels).map(([value, label]) => '<option value="' + esc(value) + '">' + esc(label) + '</option>').join('')
        + '</select><input class="admin-input" type="number" min="1" name="property_id" placeholder="رقم العقار">'
        + '<input class="admin-input" type="number" min="1" name="requester_id" placeholder="رقم مقدم الطلب">'
        + '<input class="admin-input" type="date" name="from" aria-label="من تاريخ">'
        + '<input class="admin-input" type="date" name="to" aria-label="إلى تاريخ">'
        + '<button class="admin-button admin-button-primary" type="submit">تصفية</button>'
        + '<button class="admin-button" type="reset">مسح الفلاتر</button></form>'
        + '<div id="viewing-records" class="admin-loading">جارٍ تحميل مواعيد المعاينة...</div>'
        + '<div id="viewing-pager" class="admin-pager"></div></section>');

    const form = root.querySelector<HTMLFormElement>('#viewing-filters');
    const list = root.querySelector<HTMLElement>('#viewing-records');
    const pager = root.querySelector<HTMLElement>('#viewing-pager');
    if (!form || !list || !pager) return;

    let page = 1;
    let busy = false;
    let filters = {
        search: '',
        status: 'all',
        property_id: '',
        requester_id: '',
        from: '',
        to: '',
    };
    let currentItems = new Map<number, R>();

    const renderDetails = (item: R): string => {
        const property = item.property ?? {};
        const requester = item.requester ?? {};
        const slot = item.slot ?? {};
        const reschedules = Array.isArray(item.reschedule_requests) ? item.reschedule_requests as R[] : [];

        const rescheduleMarkup = reschedules.length
            ? reschedules.map(change => {
                const requestedSlot = change.requested_slot ?? {};
                return '<article class="admin-card"><div class="admin-page-heading"><div><strong>'
                    + 'طلب تغيير موعد #' + esc(change.id) + '</strong><p class="admin-muted">'
                    + esc(rescheduleLabels[String(change.status)] ?? change.status) + '</p></div></div>'
                    + '<div class="admin-detail-grid">'
                    + detail('الموعد البديل', slotLabel(requestedSlot))
                    + detail('مقدم طلب التغيير', change.requested_by_user_id)
                    + detail('صاحب القرار', change.decided_by_user_id)
                    + detail('تاريخ القرار', dateTime(change.decided_at))
                    + '</div><p class="admin-note">' + esc(change.notes || 'لا توجد ملاحظات.') + '</p></article>';
            }).join('')
            : '<div class="admin-empty">لا توجد طلبات تغيير موعد.</div>';

        return '<section class="admin-dialog-section"><h3 class="admin-subheading">بيانات المعاينة</h3>'
            + '<div class="admin-detail-grid">'
            + detail('رقم الطلب', '#' + item.id)
            + detail('الحالة', statusLabels[String(item.status)] ?? item.status)
            + detail('الموعد الحالي', slotLabel(slot))
            + detail('تاريخ إنشاء الطلب', dateTime(item.created_at))
            + detail('تاريخ آخر قرار', dateTime(item.decided_at))
            + detail('تاريخ الإلغاء', dateTime(item.cancelled_at))
            + detail('تاريخ إتمام المعاينة', dateTime(item.completed_at))
            + '</div><p class="admin-note">' + esc(item.notes || 'لم يضف مقدم الطلب ملاحظات.') + '</p></section>'
            + '<section class="admin-dialog-section"><h3 class="admin-subheading">العقار ومقدم الطلب</h3>'
            + '<div class="admin-detail-grid">'
            + detail('العقار', property.title)
            + detail('كود العقار', property.code)
            + detail('رقم العقار', property.id)
            + detail('المحافظة', property.governorate)
            + detail('المدينة', property.city)
            + detail('المنطقة', property.district)
            + detail('الاسم', requester.full_name)
            + detail('الدور', roleLabels[String(requester.role)] ?? requester.role)
            + detail('المحافظة المسجلة', requester.governorate)
            + detail('رقم المستخدم', requester.id)
            + '</div></section>'
            + '<section class="admin-dialog-section"><h3 class="admin-subheading">طلبات تغيير الموعد</h3>'
            + rescheduleMarkup + '</section>';
    };

    const load = async (): Promise<void> => {
        if (busy) return;
        busy = true;
        list.innerHTML = '<div class="admin-loading">جارٍ تحميل مواعيد المعاينة...</div>';

        try {
            const params = new URLSearchParams({ page: String(page) });
            Object.entries(filters).forEach(([key, value]) => {
                if (value !== '' && value !== 'all') params.set(key, value);
            });

            const response = await adminApiRequest<ViewingEnvelope>(
                '/api/v1/admin/viewing-appointments?' + params.toString(),
            );
            const payload = response.data;
            const records = Array.isArray(payload) ? payload : Array.isArray(payload?.data) ? payload.data : [];
            const meta = response.meta ?? (!Array.isArray(payload) ? payload.meta : undefined) ?? {};
            const currentPage = Number(meta.current_page ?? page);
            const lastPage = Math.max(1, Number(meta.last_page ?? 1));
            const total = Number(meta.total ?? records.length);

            currentItems = new Map(records.map(item => [Number(item.id), item]));

            if (!records.length) {
                list.innerHTML = '<div class="admin-empty">لا توجد مواعيد معاينة تطابق عوامل التصفية الحالية.</div>';
            } else {
                list.innerHTML = '<div class="admin-table-wrap"><table class="admin-table">'
                    + '<thead><tr><th>رقم الطلب</th><th>العقار</th><th>مقدم الطلب</th><th>الموعد</th><th>الحالة</th><th>تاريخ الطلب</th><th>التفاصيل</th></tr></thead>'
                    + '<tbody>' + records.map(item => {
                        const property = item.property ?? {};
                        const requester = item.requester ?? {};
                        return '<tr><td><strong>#' + esc(item.id) + '</strong></td>'
                            + '<td><strong class="admin-table-primary">' + esc(property.title) + '</strong>'
                            + '<small class="admin-table-secondary" dir="ltr">' + esc(property.code) + '</small></td>'
                            + '<td>' + esc(requester.full_name) + '<small class="admin-table-secondary">'
                            + esc(roleLabels[String(requester.role)] ?? requester.role) + ' · ' + esc(requester.governorate) + '</small></td>'
                            + '<td>' + esc(slotLabel(item.slot)) + '</td>'
                            + '<td>' + statusBadge(item.status) + '</td>'
                            + '<td>' + esc(dateTime(item.created_at)) + '</td>'
                            + '<td><button type="button" class="admin-button admin-button-small" data-viewing-details="'
                            + esc(item.id) + '">التفاصيل</button></td></tr>';
                    }).join('') + '</tbody></table></div>';
            }

            pager.innerHTML = '<span>إجمالي النتائج: ' + esc(total)
                + (lastPage > 1 ? ' · صفحة ' + esc(currentPage) + ' من ' + esc(lastPage) : '') + '</span>'
                + (lastPage > 1 ? '<div><button type="button" class="admin-button" data-viewing-page="'
                    + Math.max(1, currentPage - 1) + '" ' + (currentPage <= 1 ? 'disabled' : '') + '>السابق</button>'
                    + '<button type="button" class="admin-button" data-viewing-page="' + Math.min(lastPage, currentPage + 1)
                    + '" ' + (currentPage >= lastPage ? 'disabled' : '') + '>التالي</button></div>' : '');
        } catch (error) {
            list.innerHTML = '<div class="admin-empty admin-error">'
                + esc(error instanceof Error ? error.message : 'تعذر تحميل مواعيد المعاينة.') + '</div>';
            pager.innerHTML = '';
        } finally {
            busy = false;
        }
    };

    form.addEventListener('submit', event => {
        event.preventDefault();
        const values = new FormData(form);
        filters = {
            search: String(values.get('search') ?? '').trim(),
            status: String(values.get('status') ?? 'all'),
            property_id: String(values.get('property_id') ?? '').trim(),
            requester_id: String(values.get('requester_id') ?? '').trim(),
            from: String(values.get('from') ?? ''),
            to: String(values.get('to') ?? ''),
        };
        page = 1;
        void load();
    });

    form.addEventListener('reset', () => {
        window.setTimeout(() => {
            filters = { search: '', status: 'all', property_id: '', requester_id: '', from: '', to: '' };
            page = 1;
            void load();
        }, 0);
    });

    root.addEventListener('click', event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        if (target.closest('[data-refresh-viewings]')) {
            void load();
            return;
        }

        const pageButton = target.closest<HTMLButtonElement>('[data-viewing-page]');
        if (pageButton && !pageButton.disabled) {
            page = Number(pageButton.dataset.viewingPage ?? 1);
            void load();
            return;
        }

        const detailsButton = target.closest<HTMLButtonElement>('[data-viewing-details]');
        if (!detailsButton) return;

        const item = currentItems.get(Number(detailsButton.dataset.viewingDetails));
        if (!item) return;

        const dialog = document.createElement('dialog');
        dialog.className = 'admin-dialog';
        dialog.innerHTML = '<header><div><h2>معاينة #' + esc(item.id) + '</h2>'
            + '<p class="admin-muted">سجل متابعة للقراءة فقط</p></div>'
            + '<button type="button" data-close aria-label="إغلاق">×</button></header>'
            + '<div class="admin-dialog-body">' + renderDetails(item) + '</div>';
        dialog.addEventListener('click', click => {
            const dialogTarget = click.target;
            if (dialogTarget === dialog || (dialogTarget instanceof HTMLElement && dialogTarget.closest('[data-close]'))) {
                dialog.close();
            }
        });
        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        dialog.showModal();
    });

    void load();
}
