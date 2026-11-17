import { renderAdminLayout } from '../layout';
import { adminApiRequest, escapeHtml } from '../utils';

type R = Record<string, any>;

interface PaymentRecord {
    id: number;
    user_id: number;
    booking_id: number | null;
    provider: string;
    purpose: string;
    status: string;
    base_amount: string | number;
    discount_amount: string | number;
    amount: string | number;
    refunded_amount: string | number;
    currency: string;
    mode: string;
    merchant_order_id: string;
    provider_session_id: string | null;
    provider_order_id: string | null;
    transaction_id: string | null;
    payment_method: string | null;
    provider_status: string | null;
    paid_at: string | null;
    expires_at: string | null;
    created_at: string;
    user?: { id: number; full_name: string; email: string; phone: string } | null;
    booking?: { id: number; property_id: number; status: string } | null;
}

interface PaymentEvent {
    id: number;
    event_fingerprint: string;
    event_type: string | null;
    merchant_order_id: string | null;
    processed_at: string | null;
    created_at: string;
}

interface PaymentPage {
    data: PaymentRecord[];
    current_page: number;
    last_page: number;
    total: number;
}

interface PaymentEnvelope<T> {
    success: boolean;
    message?: string;
    data: T;
}

const paymentStatuses: Record<string, string> = {
    initiated: 'بدأت',
    pending: 'بانتظار الدفع',
    paid: 'تم الدفع',
    failed: 'فشلت',
    cancelled: 'ألغيت',
    expired: 'انتهت',
    refund_pending: 'استرداد قيد التنفيذ',
    partially_refunded: 'استرداد جزئي',
    refunded: 'مستردة',
    review_required: 'تحتاج مراجعة',
};

const purposes: Record<string, string> = {
    student_service_fee: 'رسوم خدمة الطالب',
};

function esc(value: unknown): string {
    return escapeHtml(value ?? '—');
}

function dateLabel(value: unknown): string {
    if (!value) return '—';
    const date = new Date(String(value));
    if (Number.isNaN(date.getTime())) return '—';

    return new Intl.DateTimeFormat('ar-EG', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
}

function money(value: unknown, currency = 'EGP'): string {
    const amount = Number(value);
    if (!Number.isFinite(amount)) return '—';

    return new Intl.NumberFormat('ar-EG', {
        style: 'currency',
        currency: /^[A-Z]{3}$/.test(currency) ? currency : 'EGP',
    }).format(amount);
}

function statusTone(status: string): string {
    if (status === 'paid' || status === 'refunded') return 'good';
    if (status === 'failed' || status === 'cancelled' || status === 'expired') return 'bad';
    if (status === 'review_required' || status === 'refund_pending' || status === 'partially_refunded') return 'warn';
    return 'neutral';
}

function badge(status: string): string {
    return '<span class="admin-status ' + esc(statusTone(status)) + '">'
        + esc(paymentStatuses[status] ?? status) + '</span>';
}

function showNotice(root: HTMLElement, message: string, bad = false): void {
    const notice = root.querySelector<HTMLElement>('#payment-monitor-notice');
    if (!notice) return;
    notice.textContent = message;
    notice.classList.toggle('bad', bad);
    notice.hidden = false;
    window.setTimeout(() => { notice.hidden = true; }, 4500);
}

function detail(label: string, value: unknown): string {
    return '<div><span class="admin-detail-label">' + esc(label)
        + '</span><strong class="admin-detail-value">' + esc(value) + '</strong></div>';
}

export function renderPaymentsPage(root: HTMLElement): void {
    renderAdminLayout(root, 'مدفوعات Kashier',
        '<div class="admin-page-heading"><div><p class="admin-eyebrow">المعاملات المالية</p>'
        + '<p class="admin-description">متابعة جلسات الدفع وحالاتها وأحداث إشعارات Kashier. هذه الشاشة للعرض والمراجعة فقط؛ لا تنشئ تحصيلًا أو استردادًا.</p></div>'
        + '<button class="admin-button" type="button" data-refresh-payments>تحديث</button></div>'
        + '<div id="payment-monitor-notice" class="admin-toast" role="status" hidden></div>'
        + '<section class="admin-card"><form id="payment-monitor-filters" class="admin-toolbar">'
        + '<select class="admin-select" name="status"><option value="all">كل الحالات</option>'
        + Object.entries(paymentStatuses).map(([key, label]) => '<option value="' + esc(key) + '">' + esc(label) + '</option>').join('')
        + '</select><input class="admin-input" type="date" name="from" aria-label="من تاريخ">'
        + '<input class="admin-input" type="date" name="to" aria-label="إلى تاريخ">'
        + '<button class="admin-button admin-button-primary" type="submit">تصفية</button>'
        + '<button class="admin-button" type="reset">مسح الفلاتر</button></form>'
        + '<div id="payment-monitor-summary" class="admin-metric-grid"><div class="admin-loading">جارٍ تحميل المدفوعات...</div></div>'
        + '<div id="payment-monitor-list" class="admin-loading">جارٍ تحميل المدفوعات...</div>'
        + '<div id="payment-monitor-pager" class="admin-pager"></div></section>');

    const form = root.querySelector<HTMLFormElement>('#payment-monitor-filters');
    const list = root.querySelector<HTMLElement>('#payment-monitor-list');
    const summary = root.querySelector<HTMLElement>('#payment-monitor-summary');
    const pager = root.querySelector<HTMLElement>('#payment-monitor-pager');

    if (!form || !list || !summary || !pager) return;

    let page = 1;
    let busy = false;
    let filters = { status: 'all', from: '', to: '' };

    const load = async (): Promise<void> => {
        if (busy) return;
        busy = true;
        list.innerHTML = '<div class="admin-loading">جارٍ تحميل المدفوعات...</div>';

        try {
            const params = new URLSearchParams({ page: String(page) });
            Object.entries(filters).forEach(([key, value]) => {
                if (value !== '') params.set(key, value);
            });

            const response = await adminApiRequest<PaymentEnvelope<PaymentPage>>(
                '/api/v1/admin/payments?' + params.toString(),
            );
            const result = response.data;
            const payments = Array.isArray(result?.data) ? result.data : [];
            const total = Number(result?.total ?? payments.length);
            const lastPage = Math.max(1, Number(result?.last_page ?? 1));

            summary.innerHTML = [
                ['إجمالي النتائج', total],
                ['المعروض في الصفحة', payments.length],
                ['الصفحة الحالية', page + ' / ' + lastPage],
            ].map(([label, value]) => '<article class="admin-metric"><span>'
                + esc(label) + '</span><strong>' + esc(value) + '</strong></article>').join('');

            if (payments.length === 0) {
                list.innerHTML = '<div class="admin-empty">لا توجد عمليات دفع تطابق عوامل التصفية الحالية.</div>';
            } else {
                list.innerHTML = '<div class="admin-table-wrap"><table class="admin-table">'
                    + '<thead><tr><th>العملية</th><th>صاحب العملية</th><th>الغرض</th><th>المبلغ</th><th>الحالة</th><th>الوضع</th><th>تاريخ الإنشاء</th><th>التفاصيل</th></tr></thead>'
                    + '<tbody>' + payments.map(payment => '<tr>'
                        + '<td><strong class="admin-table-primary">#' + esc(payment.id) + '</strong>'
                        + '<small class="admin-table-secondary" dir="ltr">' + esc(payment.merchant_order_id) + '</small></td>'
                        + '<td><strong class="admin-table-primary">' + esc(payment.user?.full_name ?? '—') + '</strong>'
                        + '<small class="admin-table-secondary" dir="ltr">' + esc(payment.user?.email ?? '—') + '</small></td>'
                        + '<td>' + esc(purposes[payment.purpose] ?? payment.purpose) + '</td>'
                        + '<td><strong>' + esc(money(payment.amount, payment.currency)) + '</strong></td>'
                        + '<td>' + badge(payment.status) + '</td>'
                        + '<td>' + esc(payment.mode === 'live' ? 'Live' : 'Test') + '</td>'
                        + '<td>' + esc(dateLabel(payment.created_at)) + '</td>'
                        + '<td><button type="button" class="admin-button admin-button-small" data-payment-details="' + esc(payment.id) + '">التفاصيل</button></td>'
                        + '</tr>').join('') + '</tbody></table></div>';
            }

            pager.innerHTML = '<span>إجمالي النتائج: ' + esc(total)
                + (lastPage > 1 ? ' · صفحة ' + esc(page) + ' من ' + esc(lastPage) : '') + '</span>'
                + (lastPage > 1 ? '<div><button type="button" class="admin-button" data-payment-page="'
                    + Math.max(1, page - 1) + '" ' + (page <= 1 ? 'disabled' : '') + '>السابق</button>'
                    + '<button type="button" class="admin-button" data-payment-page="' + Math.min(lastPage, page + 1)
                    + '" ' + (page >= lastPage ? 'disabled' : '') + '>التالي</button></div>' : '');
        } catch (error) {
            list.innerHTML = '<div class="admin-empty admin-error">'
                + esc(error instanceof Error ? error.message : 'تعذر تحميل المدفوعات.') + '</div>';
            summary.innerHTML = '';
            pager.innerHTML = '';
        } finally {
            busy = false;
        }
    };

    const openDetails = async (paymentId: number): Promise<void> => {
        const dialog = document.createElement('dialog');
        dialog.className = 'admin-dialog payment-monitor-dialog';
        dialog.innerHTML = '<header><div><h2>تفاصيل عملية الدفع #' + esc(paymentId) + '</h2>'
            + '<p class="admin-muted">تفاصيل العملية وأحداث Kashier المسجلة.</p></div>'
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
            const response = await adminApiRequest<PaymentEnvelope<{
                payment: PaymentRecord & { checkout_url?: string | null; provider_metadata?: R | null };
                events: PaymentEvent[];
            }>>('/api/v1/admin/payments/' + paymentId);

            const payment = response.data.payment;
            const events = Array.isArray(response.data.events) ? response.data.events : [];
            const body = dialog.querySelector<HTMLElement>('.admin-dialog-body');
            if (!body) return;

            const user = payment.user;
            const booking = payment.booking;
            const safeEvents = events.map(event => '<tr><td>#' + esc(event.id) + '</td>'
                + '<td>' + esc(event.event_type || 'غير محدد') + '</td>'
                + '<td dir="ltr">' + esc(String(event.event_fingerprint || '').slice(0, 16)) + '</td>'
                + '<td>' + esc(dateLabel(event.created_at)) + '</td>'
                + '<td>' + (event.processed_at ? '<span class="admin-status good">تمت المعالجة</span>' : '<span class="admin-status warn">بانتظار المعالجة</span>') + '</td></tr>');

            body.innerHTML = '<section class="admin-dialog-section"><h3 class="admin-subheading">المبلغ والحالة</h3>'
                + '<div class="admin-detail-grid">'
                + detail('الحالة', paymentStatuses[payment.status] ?? payment.status)
                + detail('المبلغ المطلوب', money(payment.amount, payment.currency))
                + detail('المبلغ الأساسي', money(payment.base_amount, payment.currency))
                + detail('الخصم', money(payment.discount_amount, payment.currency))
                + detail('المبلغ المسترد', money(payment.refunded_amount, payment.currency))
                + detail('الوضع', payment.mode === 'live' ? 'Live' : 'Test')
                + detail('الغرض', purposes[payment.purpose] ?? payment.purpose)
                + detail('مزود الدفع', payment.provider)
                + '</div><h3 class="admin-subheading">المرجع ومعرّفات المزود</h3><div class="admin-detail-grid">'
                + detail('رقم RENTO', '#' + payment.id)
                + detail('Merchant Order ID', payment.merchant_order_id)
                + detail('Provider Session ID', payment.provider_session_id)
                + detail('Provider Order ID', payment.provider_order_id)
                + detail('Transaction ID', payment.transaction_id)
                + detail('طريقة الدفع', payment.payment_method)
                + detail('حالة المزود', payment.provider_status)
                + detail('تاريخ الدفع', dateLabel(payment.paid_at))
                + detail('انتهاء الجلسة', dateLabel(payment.expires_at))
                + '</div><h3 class="admin-subheading">صاحب العملية والحجز</h3><div class="admin-detail-grid">'
                + detail('المستخدم', user?.full_name)
                + detail('البريد', user?.email)
                + detail('الهاتف', user?.phone)
                + detail('رقم الحجز', booking?.id ? '#' + booking.id : '—')
                + detail('رقم العقار', booking?.property_id ? '#' + booking.property_id : '—')
                + detail('حالة الحجز', booking?.status)
                + detail('تاريخ الإنشاء', dateLabel(payment.created_at))
                + '</div></section>'
                + '<section class="admin-dialog-section"><h3 class="admin-subheading">أحداث Webhook</h3>'
                + table(['رقم الحدث', 'نوع الحدث', 'بصمة الحدث', 'تاريخ الاستلام', 'المعالجة'], safeEvents, 'لا توجد أحداث Webhook مسجلة لهذه العملية.')
                + '<p class="admin-note">يعرض النظام بيانات وصفية محدودة عن الأحداث فقط. لا يتم عرض محتوى Webhook الخام أو التوقيعات أو مفاتيح المزود في لوحة الإدارة.</p></section>';
        } catch (error) {
            const body = dialog.querySelector<HTMLElement>('.admin-dialog-body');
            if (body) body.innerHTML = '<p class="admin-error">' + esc(error instanceof Error ? error.message : 'تعذر تحميل تفاصيل الدفع.') + '</p>';
        }
    };

    form.addEventListener('submit', event => {
        event.preventDefault();
        const values = new FormData(form);
        filters = {
            status: String(values.get('status') ?? 'all'),
            from: String(values.get('from') ?? ''),
            to: String(values.get('to') ?? ''),
        };
        page = 1;
        void load();
    });

    form.addEventListener('reset', () => {
        window.setTimeout(() => {
            filters = { status: 'all', from: '', to: '' };
            page = 1;
            void load();
        }, 0);
    });

    root.addEventListener('click', event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        if (target.closest('[data-refresh-payments]')) {
            void load();
            return;
        }

        const pageButton = target.closest<HTMLButtonElement>('[data-payment-page]');
        if (pageButton && !pageButton.disabled) {
            page = Number(pageButton.dataset.paymentPage ?? 1);
            void load();
            return;
        }

        const details = target.closest<HTMLButtonElement>('[data-payment-details]');
        if (details) {
            const id = Number(details.dataset.paymentDetails);
            if (id > 0) void openDetails(id);
        }
    });

    void load();
}

function table(headers: string[], items: string[], empty: string): string {
    return items.length
        ? '<div class="admin-table-wrap"><table class="admin-table"><thead><tr>'
            + headers.map(header => '<th>' + esc(header) + '</th>').join('')
            + '</tr></thead><tbody>' + items.join('') + '</tbody></table></div>'
        : '<div class="admin-empty">' + esc(empty) + '</div>';
}
