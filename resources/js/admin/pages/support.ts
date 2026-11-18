import { renderAdminLayout } from '../layout';
import { adminApiRequest, appPath, escapeHtml } from '../utils';

type R = Record<string, any>;

interface SupportTicket {
    id: number;
    reference: string;
    name: string;
    email: string | null;
    phone: string | null;
    subject: string;
    category: string;
    message: string;
    status: string;
    priority: string;
    admin_reply: string | null;
    assigned_admin_id: number | null;
    assigned_admin?: { id: number; full_name: string } | null;
    attachments: SupportAttachment[];
    created_at: string;
    updated_at: string;
}

interface SupportAttachment {
    id: number;
    name: string;
    mime_type: string;
    size_bytes: number;
    checksum_sha256: string | null;
    download_url: string;
    created_at: string;
}

interface Assignee {
    id: number;
    full_name: string;
    email: string;
}

interface SupportEnvelope<T> {
    success: boolean;
    message?: string;
    data: T;
}

interface TicketPage {
    data: SupportTicket[];
    current_page: number;
    last_page: number;
    total: number;
}

const categories: Record<string, string> = {
    general: 'عام',
    account: 'الحساب',
    verification: 'التحقق والمستندات',
    property: 'العقارات والإعلانات',
    booking: 'الحجوزات',
    payment: 'المدفوعات',
    technical: 'مشكلة تقنية',
    other: 'أخرى',
};

const statuses: Record<string, string> = {
    open: 'مفتوحة',
    in_progress: 'قيد العمل',
    resolved: 'تم الحل',
    closed: 'مغلقة',
};

const priorities: Record<string, string> = {
    low: 'منخفضة',
    normal: 'عادية',
    high: 'مرتفعة',
    urgent: 'عاجلة',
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

function statusTone(value: string): string {
    if (value === 'resolved' || value === 'closed') return 'good';
    if (value === 'in_progress') return 'warn';
    return 'neutral';
}

function priorityTone(value: string): string {
    if (value === 'urgent') return 'bad';
    if (value === 'high') return 'warn';
    if (value === 'low') return 'neutral';
    return 'good';
}

function ticketStatus(value: string): string {
    return statuses[value] ?? value;
}

function ticketPriority(value: string): string {
    return priorities[value] ?? value;
}

function ticketCategory(value: string): string {
    return categories[value] ?? value;
}

function badge(label: string, tone: string): string {
    return '<span class="admin-status ' + esc(tone) + '">' + esc(label) + '</span>';
}

function showNotice(root: HTMLElement, message: string, bad = false): void {
    let notice = root.querySelector<HTMLElement>('#support-notice');

    if (!notice) {
        notice = document.createElement('div');
        notice.id = 'support-notice';
        notice.className = 'admin-toast';
        root.querySelector('.page-content')?.prepend(notice);
    }

    notice.textContent = message;
    notice.classList.toggle('bad', bad);
    notice.hidden = false;
    window.setTimeout(() => {
        if (notice) notice.hidden = true;
    }, 4500);
}

async function downloadPrivateAttachment(url: string, filename: string): Promise<void> {
    const token = sessionStorage.getItem('rento_admin_token');

    if (!token) throw new Error('انتهت جلسة الإدارة. سجّل الدخول مرة أخرى.');

    const response = await fetch(appPath(url), {
        method: 'GET',
        credentials: 'omit',
        cache: 'no-store',
        headers: {
            Accept: '*/*',
            Authorization: 'Bearer ' + token,
        },
    });

    if (response.status === 401) {
        sessionStorage.removeItem('rento_admin_token');
        window.location.assign(appPath('/admin/login'));
        throw new Error('انتهت جلسة الإدارة. سجّل الدخول مرة أخرى.');
    }

    if (!response.ok) {
        throw new Error(response.status === 404
            ? 'المرفق غير موجود أو لم يعد متاحًا.'
            : 'تعذر تنزيل المرفق. تحقق من صلاحية الجلسة ثم حاول مرة أخرى.');
    }

    const blob = await response.blob();
    const objectUrl = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = objectUrl;
    anchor.download = filename || 'support-attachment';
    anchor.hidden = true;
    document.body.append(anchor);
    anchor.click();
    anchor.remove();
    window.setTimeout(() => URL.revokeObjectURL(objectUrl), 60000);
}

export function renderSupportTicketsPage(root: HTMLElement): void {
    renderAdminLayout(root, 'تذاكر الدعم',
        '<div class="admin-page-heading"><div><p class="admin-eyebrow">خدمة العملاء</p>'
        + '<p class="admin-description">استقبال ومتابعة طلبات المستخدمين، مراجعة المرفقات، وتوزيع التذاكر على فريق الدعم.</p></div>'
        + '<button class="admin-button" type="button" data-refresh-tickets>تحديث القائمة</button></div>'
        + '<div id="support-notice" class="admin-toast" role="status" hidden></div>'
        + '<section class="admin-card"><form id="support-ticket-filters" class="admin-toolbar">'
        + '<input class="admin-input" type="search" name="search" placeholder="ابحث بالرقم أو الاسم أو الهاتف أو البريد أو العنوان">'
        + '<select class="admin-select" name="status"><option value="open">التذاكر المفتوحة</option><option value="in_progress">قيد العمل</option><option value="resolved">تم الحل</option><option value="closed">مغلقة</option><option value="all">كل الحالات</option></select>'
        + '<select class="admin-select" name="category"><option value="">كل التصنيفات</option>'
        + Object.entries(categories).map(([key, label]) => '<option value="' + esc(key) + '">' + esc(label) + '</option>').join('')
        + '</select><select class="admin-select" name="priority"><option value="">كل الأولويات</option>'
        + Object.entries(priorities).map(([key, label]) => '<option value="' + esc(key) + '">' + esc(label) + '</option>').join('')
        + '</select><button class="admin-button admin-button-primary" type="submit">بحث وتصفية</button></form>'
        + '<div id="support-ticket-summary" class="admin-metric-grid"><div class="admin-loading">جارٍ تحميل التذاكر...</div></div>'
        + '<div id="support-ticket-list" class="admin-loading">جارٍ تحميل التذاكر...</div>'
        + '<div id="support-ticket-pager" class="admin-pager"></div></section>');

    const list = root.querySelector<HTMLElement>('#support-ticket-list');
    const summary = root.querySelector<HTMLElement>('#support-ticket-summary');
    const pager = root.querySelector<HTMLElement>('#support-ticket-pager');
    const filterForm = root.querySelector<HTMLFormElement>('#support-ticket-filters');

    if (!list || !summary || !pager || !filterForm) return;

    let page = 1;
    let busy = false;
    let filters: Record<string, string> = {
        status: 'open',
        category: '',
        priority: '',
        search: '',
    };

    const load = async (): Promise<void> => {
        if (busy) return;
        busy = true;
        list.innerHTML = '<div class="admin-loading">جارٍ تحميل التذاكر...</div>';

        try {
            const params = new URLSearchParams({ page: String(page) });

            Object.entries(filters).forEach(([key, value]) => {
                if (value !== '') params.set(key, value);
            });

            const response = await adminApiRequest<SupportEnvelope<TicketPage>>(
                '/api/v1/admin/support-tickets?' + params.toString(),
            );
            const result = response.data;
            const tickets = Array.isArray(result?.data) ? result.data : [];
            const total = Number(result?.total ?? tickets.length);
            const lastPage = Math.max(1, Number(result?.last_page ?? 1));

            summary.innerHTML = [
                ['إجمالي النتائج', total],
                ['المعروض في الصفحة', tickets.length],
                ['الصفحة الحالية', page + ' / ' + lastPage],
            ].map(([label, value]) => '<article class="admin-metric"><span>'
                + esc(label) + '</span><strong>' + esc(value) + '</strong></article>').join('');

            if (tickets.length === 0) {
                list.innerHTML = '<div class="admin-empty">لا توجد تذاكر تطابق عوامل التصفية الحالية.</div>';
            } else {
                list.innerHTML = '<div class="admin-table-wrap"><table class="admin-table">'
                    + '<thead><tr><th>التذكرة</th><th>صاحب الطلب</th><th>التصنيف</th><th>الحالة والأولوية</th><th>المسؤول</th><th>تاريخ الإرسال</th><th>التفاصيل</th></tr></thead>'
                    + '<tbody>' + tickets.map(ticket => {
                        const message = String(ticket.message ?? '').trim();
                        const messagePreview = message.length > 180 ? message.slice(0, 180) + '…' : message;
                        return '<tr>'
                        + '<td><strong class="admin-table-primary">' + esc(ticket.reference) + '</strong>'
                        + '<small class="admin-table-secondary">' + esc(ticket.subject) + '</small>'
                        + (messagePreview ? '<small class="admin-table-secondary support-ticket-message-preview">' + esc(messagePreview) + '</small>' : '<small class="admin-muted">لا يوجد نص للشكوى</small>') + '</td>'
                        + '<td><strong class="admin-table-primary">' + esc(ticket.name) + '</strong>'
                        + '<small class="admin-table-secondary" dir="ltr">' + esc(ticket.email || ticket.phone || '—') + '</small></td>'
                        + '<td>' + esc(ticketCategory(ticket.category)) + '</td>'
                        + '<td><div class="support-ticket-badges">' + badge(ticketStatus(ticket.status), statusTone(ticket.status))
                        + badge(ticketPriority(ticket.priority), priorityTone(ticket.priority)) + '</div></td>'
                        + '<td>' + esc(ticket.assigned_admin?.full_name ?? 'غير مسندة') + '</td>'
                        + '<td>' + esc(dateLabel(ticket.created_at)) + '</td>'
                        + '<td><button class="admin-button admin-button-small" type="button" data-open-ticket="' + esc(ticket.id) + '">فتح التذكرة</button></td>'
                        + '</tr>';
                    }).join('') + '</tbody></table></div>';
            }

            pager.innerHTML = '<span>إجمالي النتائج: ' + esc(total)
                + (lastPage > 1 ? ' · صفحة ' + esc(page) + ' من ' + esc(lastPage) : '') + '</span>'
                + (lastPage > 1 ? '<div><button class="admin-button" type="button" data-ticket-page="'
                    + Math.max(1, page - 1) + '" ' + (page <= 1 ? 'disabled' : '') + '>السابق</button>'
                    + '<button class="admin-button" type="button" data-ticket-page="' + Math.min(lastPage, page + 1)
                    + '" ' + (page >= lastPage ? 'disabled' : '') + '>التالي</button></div>' : '');
        } catch (error) {
            const message = error instanceof Error ? error.message : 'تعذر تحميل تذاكر الدعم.';
            list.innerHTML = '<div class="admin-empty admin-error">' + esc(message) + '</div>';
            summary.innerHTML = '';
            pager.innerHTML = '';
        } finally {
            busy = false;
        }
    };

    const openTicket = async (ticketId: number): Promise<void> => {
        try {
            const [ticketResponse, assigneeResponse] = await Promise.all([
                adminApiRequest<SupportEnvelope<{ ticket: SupportTicket }>>(
                    '/api/v1/admin/support-tickets/' + ticketId,
                ),
                adminApiRequest<SupportEnvelope<{ assignees: Assignee[]; current_admin_id: number }>>(
                    '/api/v1/admin/support-tickets/assignees',
                ),
            ]);

            const ticket = ticketResponse.data.ticket;
            const assignees = Array.isArray(assigneeResponse.data.assignees)
                ? assigneeResponse.data.assignees
                : [];
            const currentAdminId = Number(assigneeResponse.data.current_admin_id ?? 0);
            const selectedAssignee = ticket.assigned_admin_id ?? currentAdminId;
            const dialog = document.createElement('dialog');
            dialog.className = 'admin-dialog support-ticket-dialog';
            dialog.innerHTML = '<header><div><h2>' + esc(ticket.subject) + '</h2>'
                + '<p class="admin-muted">' + esc(ticket.reference) + ' · ' + esc(dateLabel(ticket.created_at)) + '</p></div>'
                + '<button type="button" data-close aria-label="إغلاق">×</button></header>'
                + '<div class="admin-dialog-body"><section class="admin-dialog-section"><h3 class="admin-subheading">بيانات صاحب التذكرة</h3>'
                + '<div class="admin-detail-grid"><div><span class="admin-detail-label">الاسم</span><strong class="admin-detail-value">' + esc(ticket.name) + '</strong></div>'
                + '<div><span class="admin-detail-label">البريد الإلكتروني</span><strong class="admin-detail-value" dir="ltr">' + esc(ticket.email || '—') + '</strong></div>'
                + '<div><span class="admin-detail-label">رقم الهاتف</span><strong class="admin-detail-value" dir="ltr">' + esc(ticket.phone || '—') + '</strong></div>'
                + '<div><span class="admin-detail-label">التصنيف</span><strong class="admin-detail-value">' + esc(ticketCategory(ticket.category)) + '</strong></div></div>'
                + '<h3 class="admin-subheading">نص الطلب</h3><p class="support-ticket-message">' + esc(ticket.message) + '</p>'
                + (ticket.attachments?.length ? '<h3 class="admin-subheading">المرفقات (' + esc(ticket.attachments.length) + ')</h3><div class="support-ticket-attachments">'
                    + ticket.attachments.map(attachment => '<div class="support-ticket-attachment"><div><strong>' + esc(attachment.name) + '</strong>'
                        + '<small>' + esc(attachment.mime_type) + ' · ' + esc(attachment.size_bytes) + ' bytes</small>'
                        + (attachment.checksum_sha256 ? '<small dir="ltr">SHA-256: ' + esc(attachment.checksum_sha256) + '</small>' : '') + '</div>'
                        + '<button class="admin-button admin-button-small" type="button" data-download-attachment="'
                        + esc(attachment.download_url) + '" data-attachment-name="' + esc(attachment.name) + '">تنزيل</button></div>').join('')
                    + '</div>' : '<p class="admin-muted">لا توجد مرفقات مضافة.</p>')
                + (ticket.admin_reply ? '<h3 class="admin-subheading">آخر رد من الإدارة</h3><p class="support-ticket-message">' + esc(ticket.admin_reply) + '</p>' : '')
                + '</section><form id="support-ticket-update-form" class="support-ticket-update-form">'
                + '<h3 class="admin-subheading">إدارة التذكرة</h3><div class="support-ticket-form-grid">'
                + '<label>الحالة<select class="admin-select" name="status">'
                + Object.entries(statuses).map(([key, label]) => '<option value="' + esc(key) + '" '
                    + (ticket.status === key ? 'selected' : '') + '>' + esc(label) + '</option>').join('')
                + '</select></label><label>الأولوية<select class="admin-select" name="priority">'
                + Object.entries(priorities).map(([key, label]) => '<option value="' + esc(key) + '" '
                    + (ticket.priority === key ? 'selected' : '') + '>' + esc(label) + '</option>').join('')
                + '</select></label><label>التصنيف<select class="admin-select" name="category">'
                + Object.entries(categories).map(([key, label]) => '<option value="' + esc(key) + '" '
                    + (ticket.category === key ? 'selected' : '') + '>' + esc(label) + '</option>').join('')
                + '</select></label><label>المسؤول<select class="admin-select" name="assigned_admin_id">'
                + '<option value="__none">بدون مسؤول</option>'
                + assignees.map(user => '<option value="' + esc(user.id) + '" '
                    + (selectedAssignee === user.id ? 'selected' : '') + '>' + esc(user.full_name)
                    + (user.id === currentAdminId ? ' (أنت)' : '') + '</option>').join('')
                + '</select></label></div><label class="support-ticket-reply-label">الرد على المستخدم'
                + '<textarea class="admin-input support-ticket-reply" name="reply" rows="4" maxlength="5000" placeholder="اكتب ردًا واضحًا ومباشرًا للمستخدم..."></textarea></label>'
                + '<p class="admin-muted">إرسال رد يعيّن التذكرة لك تلقائيًا ما لم تختر مسؤولًا آخر أو تختَر عدم الإسناد.</p>'
                + '<div class="support-ticket-dialog-actions"><span id="support-ticket-update-error" class="admin-error" role="alert" hidden></span>'
                + '<button type="submit" class="admin-button admin-button-primary">حفظ التعديلات والرد</button></div></form></div>';

            dialog.addEventListener('click', event => {
                const target = event.target;
                if (!(target instanceof HTMLElement)) return;

                if (target === dialog || target.closest('[data-close]')) {
                    dialog.close();
                    return;
                }

                const downloadButton = target.closest<HTMLButtonElement>('[data-download-attachment]');
                if (downloadButton) {
                    const url = downloadButton.dataset.downloadAttachment ?? '';
                    const filename = downloadButton.dataset.attachmentName ?? 'support-attachment';
                    downloadButton.disabled = true;
                    void downloadPrivateAttachment(url, filename)
                        .then(() => showNotice(root, 'بدأ تنزيل المرفق.'))
                        .catch(error => showNotice(root, error instanceof Error ? error.message : 'تعذر تنزيل المرفق.', true))
                        .finally(() => { downloadButton.disabled = false; });
                }
            });

            dialog.addEventListener('submit', event => {
                if (!(event.target instanceof HTMLFormElement) || event.target.id !== 'support-ticket-update-form') return;
                event.preventDefault();
                void saveTicket(dialog, ticket.id, root, load);
            });

            dialog.addEventListener('close', () => dialog.remove());
            document.body.append(dialog);
            dialog.showModal();
        } catch (error) {
            showNotice(root, error instanceof Error ? error.message : 'تعذر فتح التذكرة.', true);
        }
    };

    root.addEventListener('submit', event => {
        if (!(event.target instanceof HTMLFormElement) || event.target.id !== 'support-ticket-filters') return;
        event.preventDefault();
        const values = new FormData(filterForm);
        filters = {
            status: String(values.get('status') ?? 'open'),
            category: String(values.get('category') ?? ''),
            priority: String(values.get('priority') ?? ''),
            search: String(values.get('search') ?? '').trim(),
        };
        page = 1;
        void load();
    });

    root.addEventListener('click', event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        if (target.closest('[data-refresh-tickets]')) {
            void load();
            return;
        }

        const pageButton = target.closest<HTMLButtonElement>('[data-ticket-page]');
        if (pageButton && !pageButton.disabled) {
            page = Number(pageButton.dataset.ticketPage ?? 1);
            void load();
            return;
        }

        const openButton = target.closest<HTMLButtonElement>('[data-open-ticket]');
        if (openButton) {
            const ticketId = Number(openButton.dataset.openTicket);
            if (Number.isInteger(ticketId) && ticketId > 0) void openTicket(ticketId);
        }
    });

    void load();
}

async function saveTicket(
    dialog: HTMLDialogElement,
    ticketId: number,
    root: HTMLElement,
    reload: () => Promise<void>,
): Promise<void> {
    const form = dialog.querySelector<HTMLFormElement>('#support-ticket-update-form');
    const submit = form?.querySelector<HTMLButtonElement>('button[type="submit"]');
    const errorElement = dialog.querySelector<HTMLElement>('#support-ticket-update-error');

    if (!form || !submit) return;

    const values = new FormData(form);
    const body: R = {
        status: String(values.get('status') ?? 'open'),
        priority: String(values.get('priority') ?? 'normal'),
        category: String(values.get('category') ?? 'general'),
    };

    const assigned = String(values.get('assigned_admin_id') ?? '__none');
    body.assigned_admin_id = assigned === '__none' ? null : Number(assigned);

    const reply = String(values.get('reply') ?? '').trim();
    if (reply !== '') body.reply = reply;

    submit.disabled = true;
    submit.textContent = 'جارٍ الحفظ...';
    if (errorElement) errorElement.hidden = true;

    try {
        await adminApiRequest<SupportEnvelope<{ ticket: SupportTicket }>>(
            '/api/v1/admin/support-tickets/' + ticketId,
            {
                method: 'PATCH',
                body: JSON.stringify(body),
            },
        );

        dialog.close();
        showNotice(root, 'تم حفظ تحديثات التذكرة بنجاح.');
        await reload();
    } catch (error) {
        if (errorElement) {
            errorElement.textContent = error instanceof Error ? error.message : 'تعذر حفظ التذكرة.';
            errorElement.hidden = false;
        }
        submit.disabled = false;
        submit.textContent = 'حفظ التعديلات والرد';
    }
}
