import { renderAdminLayout } from '../layout';
import { adminApiRequest, escapeHtml } from '../utils';

interface BrokerOffer {
    id: number;
    broker_user_id: number;
    property_id: number | null;
    offered_percentage: string | number;
    terms: string | null;
    review_status: 'pending' | 'approved' | 'rejected' | string;
    reviewed_by_admin_id: number | null;
    reviewed_at: string | null;
    review_notes: string | null;
    created_at: string;
    updated_at: string;
    broker?: { id: number; full_name: string; email: string; phone: string } | null;
    property?: { id: number; title: string; code: string } | null;
    reviewer?: { id: number; full_name: string } | null;
}

interface BrokerOfferPage {
    data: BrokerOffer[];
    current_page: number;
    last_page: number;
    total: number;
}

interface OfferEnvelope<T> {
    success: boolean;
    message?: string;
    data: T;
}

const statusLabels: Record<string, string> = {
    pending: 'بانتظار المراجعة',
    approved: 'معتمد للحالة المعروضة',
    rejected: 'مرفوض',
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

function statusTone(status: string): string {
    if (status === 'approved') return 'good';
    if (status === 'rejected') return 'bad';
    return 'warn';
}

function badge(status: string): string {
    return '<span class="admin-status ' + esc(statusTone(status)) + '">'
        + esc(statusLabels[status] ?? status) + '</span>';
}

function showNotice(root: HTMLElement, message: string, bad = false): void {
    const notice = root.querySelector<HTMLElement>('#broker-offers-notice');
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

function table(headers: string[], items: string[], empty: string): string {
    return items.length
        ? '<div class="admin-table-wrap"><table class="admin-table"><thead><tr>'
            + headers.map(header => '<th>' + esc(header) + '</th>').join('')
            + '</tr></thead><tbody>' + items.join('') + '</tbody></table></div>'
        : '<div class="admin-empty">' + esc(empty) + '</div>';
}

export function renderBrokerOffersPage(root: HTMLElement): void {
    renderAdminLayout(root, 'عروض عمولة السماسرة',
        '<div class="admin-page-heading"><div><p class="admin-eyebrow">مراجعة العروض</p>'
        + '<p class="admin-description">مراجعة النسبة والشروط التي يقترحها السمسار للحالة المحددة، وتسجيل قرار الأدمن.</p></div>'
        + '<button type="button" class="admin-button" data-refresh-broker-offers>تحديث</button></div>'
        + '<div id="broker-offers-notice" class="admin-toast" role="status" hidden></div>'
        + '<section class="admin-card"><p class="admin-note">اعتماد العرض يوافق على المقترح للحالة المعروضة فقط. لا ينشئ الاعتماد مديونية أو قيدًا ماليًا أو فاتورة أو عملية تحصيل، ولا يفعّل نموذج العمولات المستقبلي.</p>'
        + '<form id="broker-offers-filters" class="admin-toolbar">'
        + '<select class="admin-select" name="status"><option value="pending">بانتظار المراجعة</option><option value="approved">معتمدة</option><option value="rejected">مرفوضة</option><option value="all">كل الحالات</option></select>'
        + '<button type="submit" class="admin-button admin-button-primary">تصفية</button>'
        + '<button type="reset" class="admin-button">مسح الفلاتر</button></form>'
        + '<div id="broker-offers-summary" class="admin-metric-grid"><div class="admin-loading">جارٍ تحميل العروض...</div></div>'
        + '<div id="broker-offers-list" class="admin-loading">جارٍ تحميل العروض...</div>'
        + '<div id="broker-offers-pager" class="admin-pager"></div></section>');

    const form = root.querySelector<HTMLFormElement>('#broker-offers-filters');
    const list = root.querySelector<HTMLElement>('#broker-offers-list');
    const summary = root.querySelector<HTMLElement>('#broker-offers-summary');
    const pager = root.querySelector<HTMLElement>('#broker-offers-pager');

    if (!form || !list || !summary || !pager) return;

    let status = 'pending';
    let page = 1;
    let busy = false;
    let currentOffers: BrokerOffer[] = [];

    const load = async (): Promise<void> => {
        if (busy) return;
        busy = true;
        list.innerHTML = '<div class="admin-loading">جارٍ تحميل عروض السماسرة...</div>';

        try {
            const params = new URLSearchParams({ status, page: String(page) });
            const response = await adminApiRequest<OfferEnvelope<BrokerOfferPage>>(
                '/api/v1/admin/broker-commission-offers?' + params.toString(),
            );
            const result = response.data;
            currentOffers = Array.isArray(result?.data) ? result.data : [];
            const total = Number(result?.total ?? currentOffers.length);
            const lastPage = Math.max(1, Number(result?.last_page ?? 1));

            summary.innerHTML = [
                ['إجمالي النتائج', total],
                ['المعروض في الصفحة', currentOffers.length],
                ['الصفحة الحالية', page + ' / ' + lastPage],
            ].map(([label, value]) => '<article class="admin-metric"><span>'
                + esc(label) + '</span><strong>' + esc(value) + '</strong></article>').join('');

            const rows = currentOffers.map(offer => {
                const actions = '<div class="admin-actions">'
                    + '<button type="button" class="admin-button admin-button-small" data-broker-offer-details="' + esc(offer.id) + '">تفاصيل</button>'
                    + (offer.review_status === 'pending'
                        ? '<button type="button" class="admin-button admin-button-small admin-button-primary" data-broker-offer-approve="' + esc(offer.id) + '">اعتماد</button>'
                            + '<button type="button" class="admin-button admin-button-small admin-button-danger" data-broker-offer-reject="' + esc(offer.id) + '">رفض</button>'
                        : '')
                    + '</div>';

                return '<tr><td><strong class="admin-table-primary">#' + esc(offer.id) + '</strong>'
                    + '<small class="admin-table-secondary">' + esc(dateLabel(offer.created_at)) + '</small></td>'
                    + '<td><strong class="admin-table-primary">' + esc(offer.broker?.full_name) + '</strong>'
                    + '<small class="admin-table-secondary" dir="ltr">' + esc(offer.broker?.email) + '</small>'
                    + '<small class="admin-table-secondary" dir="ltr">' + esc(offer.broker?.phone) + '</small></td>'
                    + '<td><strong class="admin-table-primary">' + esc(offer.property?.title ?? 'عرض عام') + '</strong>'
                    + '<small class="admin-table-secondary">' + esc(offer.property?.code ?? '—') + ' · #' + esc(offer.property?.id ?? '—') + '</small></td>'
                    + '<td><strong>' + esc(offer.offered_percentage) + '%</strong></td>'
                    + '<td>' + badge(offer.review_status) + '</td>'
                    + '<td>' + esc(offer.reviewer?.full_name ?? '—') + '</td>'
                    + '<td>' + actions + '</td></tr>';
            });

            list.innerHTML = table(
                ['رقم العرض', 'السمسار', 'العقار', 'النسبة المقترحة', 'الحالة', 'المراجع', 'الإجراءات'],
                rows,
                'لا توجد عروض عمولة تطابق عوامل التصفية.',
            );

            pager.innerHTML = '<span>إجمالي النتائج: ' + esc(total)
                + (lastPage > 1 ? ' · صفحة ' + esc(page) + ' من ' + esc(lastPage) : '') + '</span>'
                + (lastPage > 1 ? '<div><button type="button" class="admin-button" data-broker-offer-page="'
                    + Math.max(1, page - 1) + '" ' + (page <= 1 ? 'disabled' : '') + '>السابق</button>'
                    + '<button type="button" class="admin-button" data-broker-offer-page="' + Math.min(lastPage, page + 1)
                    + '" ' + (page >= lastPage ? 'disabled' : '') + '>التالي</button></div>' : '');
        } catch (error) {
            list.innerHTML = '<div class="admin-empty admin-error">'
                + esc(error instanceof Error ? error.message : 'تعذر تحميل عروض السماسرة.') + '</div>';
            summary.innerHTML = '';
            pager.innerHTML = '';
        } finally {
            busy = false;
        }
    };

    const offerById = (id: number): BrokerOffer | undefined => currentOffers.find(offer => offer.id === id);

    const openDetails = (offer: BrokerOffer): void => {
        const dialog = document.createElement('dialog');
        dialog.className = 'admin-dialog';
        dialog.innerHTML = '<header><div><h2>تفاصيل عرض العمولة #' + esc(offer.id) + '</h2>'
            + '<p class="admin-muted">' + esc(dateLabel(offer.created_at)) + '</p></div>'
            + '<button type="button" data-close aria-label="إغلاق">×</button></header>'
            + '<div class="admin-dialog-body"><div class="admin-detail-grid">'
            + detail('السمسار', offer.broker?.full_name)
            + detail('البريد', offer.broker?.email)
            + detail('الهاتف', offer.broker?.phone)
            + detail('العقار', offer.property?.title ?? 'عرض عام')
            + detail('كود العقار', offer.property?.code)
            + detail('النسبة المقترحة', String(offer.offered_percentage) + '%')
            + detail('حالة المراجعة', statusLabels[offer.review_status] ?? offer.review_status)
            + detail('المراجع', offer.reviewer?.full_name)
            + detail('تاريخ المراجعة', dateLabel(offer.reviewed_at))
            + '</div><h3 class="admin-subheading">الشروط المقترحة</h3>'
            + '<p class="support-ticket-message">' + esc(offer.terms || 'لم يضف السمسار شروطًا إضافية.') + '</p>'
            + (offer.review_notes ? '<p class="admin-note">ملاحظات المراجعة: ' + esc(offer.review_notes) + '</p>' : '')
            + '<p class="admin-note">هذا عرض تفاوضي للحالة المحددة. الاعتماد لا ينشئ استحقاقًا أو تحصيلًا تلقائيًا.</p></div>';

        dialog.addEventListener('click', event => {
            const target = event.target;
            if (target === dialog || (target instanceof HTMLElement && target.closest('[data-close]'))) dialog.close();
        });
        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        dialog.showModal();
    };

    const approve = (offer: BrokerOffer): void => {
        const dialog = document.createElement('dialog');
        dialog.className = 'admin-dialog';
        dialog.innerHTML = '<header><h2>اعتماد عرض العمولة</h2><button type="button" data-close aria-label="إغلاق">×</button></header>'
            + '<div class="admin-dialog-body"><p class="admin-note">تأكيد اعتماد نسبة <strong>' + esc(offer.offered_percentage) + '%</strong> التي قدمها السمسار '
            + '<strong>' + esc(offer.broker?.full_name) + '</strong> للحالة <strong>#' + esc(offer.id) + '</strong> فقط؟'
            + ' الاعتماد لا ينشئ قيدًا ماليًا أو مديونية أو عملية دفع.</p>'
            + '<div class="admin-dialog-actions"><button type="button" class="admin-button" data-close>إلغاء</button>'
            + '<button type="button" class="admin-button admin-button-primary" data-confirm-broker-approve>تأكيد الاعتماد</button></div></div>';

        dialog.addEventListener('click', event => {
            const target = event.target;
            if (target === dialog || (target instanceof HTMLElement && target.closest('[data-close]'))) {
                dialog.close();
                return;
            }
            const button = target instanceof HTMLElement ? target.closest<HTMLButtonElement>('[data-confirm-broker-approve]') : null;
            if (!button) return;
            button.disabled = true;
            void adminApiRequest<OfferEnvelope<{ offer: BrokerOffer }>>(
                '/api/v1/admin/broker-commission-offers/' + offer.id + '/approve',
                { method: 'POST', body: '{}' },
            ).then(async () => {
                dialog.close();
                showNotice(root, 'تم اعتماد العرض للحالة المعروضة فقط.');
                await load();
            }).catch(error => {
                button.disabled = false;
                showNotice(root, error instanceof Error ? error.message : 'تعذر اعتماد العرض.', true);
            });
        });

        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        dialog.showModal();
    };

    const reject = (offer: BrokerOffer): void => {
        const dialog = document.createElement('dialog');
        dialog.className = 'admin-dialog';
        dialog.innerHTML = '<header><h2>رفض عرض العمولة</h2><button type="button" data-close aria-label="إغلاق">×</button></header>'
            + '<div class="admin-dialog-body"><form id="broker-offer-reject-form" class="admin-form">'
            + '<p class="admin-note">سيتم حفظ سبب الرفض ليكون واضحًا عند مراجعة العرض.</p>'
            + '<label>سبب الرفض<textarea class="admin-textarea" name="reason" minlength="3" maxlength="1000" required placeholder="اكتب سببًا واضحًا للرفض"></textarea></label>'
            + '<div class="admin-dialog-actions"><button type="button" class="admin-button" data-close>إلغاء</button>'
            + '<button type="submit" class="admin-button admin-button-danger">تأكيد الرفض</button></div></form></div>';

        dialog.addEventListener('click', event => {
            const target = event.target;
            if (target === dialog || (target instanceof HTMLElement && target.closest('[data-close]'))) dialog.close();
        });

        const rejectForm = dialog.querySelector<HTMLFormElement>('#broker-offer-reject-form');
        rejectForm?.addEventListener('submit', event => {
            event.preventDefault();
            const reason = String(new FormData(rejectForm).get('reason') ?? '').trim();
            const button = rejectForm.querySelector<HTMLButtonElement>('button[type="submit"]');
            if (reason.length < 3) {
                showNotice(root, 'سبب الرفض يجب ألا يقل عن 3 أحرف.', true);
                return;
            }
            if (button) button.disabled = true;
            void adminApiRequest<OfferEnvelope<{ offer: BrokerOffer }>>(
                '/api/v1/admin/broker-commission-offers/' + offer.id + '/reject',
                { method: 'POST', body: JSON.stringify({ reason }) },
            ).then(async () => {
                dialog.close();
                showNotice(root, 'تم رفض العرض وحفظ السبب.');
                await load();
            }).catch(error => {
                if (button) button.disabled = false;
                showNotice(root, error instanceof Error ? error.message : 'تعذر رفض العرض.', true);
            });
        });

        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        dialog.showModal();
        rejectForm?.querySelector<HTMLTextAreaElement>('textarea')?.focus();
    };

    form.addEventListener('submit', event => {
        event.preventDefault();
        status = String(new FormData(form).get('status') ?? 'pending');
        page = 1;
        void load();
    });

    form.addEventListener('reset', () => {
        window.setTimeout(() => {
            status = 'pending';
            page = 1;
            void load();
        }, 0);
    });

    root.addEventListener('click', event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        if (target.closest('[data-refresh-broker-offers]')) {
            void load();
            return;
        }

        const pageButton = target.closest<HTMLButtonElement>('[data-broker-offer-page]');
        if (pageButton && !pageButton.disabled) {
            page = Number(pageButton.dataset.brokerOfferPage ?? 1);
            void load();
            return;
        }

        const details = target.closest<HTMLButtonElement>('[data-broker-offer-details]');
        if (details) {
            const offer = offerById(Number(details.dataset.brokerOfferDetails));
            if (offer) openDetails(offer);
            return;
        }

        const approveButton = target.closest<HTMLButtonElement>('[data-broker-offer-approve]');
        if (approveButton) {
            const offer = offerById(Number(approveButton.dataset.brokerOfferApprove));
            if (offer?.review_status === 'pending') approve(offer);
            return;
        }

        const rejectButton = target.closest<HTMLButtonElement>('[data-broker-offer-reject]');
        if (rejectButton) {
            const offer = offerById(Number(rejectButton.dataset.brokerOfferReject));
            if (offer?.review_status === 'pending') reject(offer);
        }
    });

    void load();
}
