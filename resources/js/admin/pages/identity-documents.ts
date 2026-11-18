import { renderAdminLayout } from '../layout';
import { adminApiRequest, appPath, escapeHtml } from '../utils';

type R = Record<string, any>;

interface IdentityDocumentUser {
    id: number;
    full_name: string;
    email: string;
    phone: string;
    role: 'student' | 'owner' | 'broker' | string;
    identity_verification_status: string;
    student_profile?: {
        university: string | null;
        college: string | null;
        academic_year: string | null;
        verification_status: string;
    } | null;
}

interface IdentityDocument {
    id: number;
    review_status: 'pending' | 'approved' | 'rejected' | string;
    rejection_reason: string | null;
    original_name: string;
    mime_type: string;
    size_bytes: number;
    checksum_sha256: string | null;
    created_at: string;
    reviewed_at: string | null;
    reviewed_by_admin: { id: number; full_name: string } | null;
    user: IdentityDocumentUser | null;
    file_url: string;
}

interface IdentityDocumentPage {
    data: IdentityDocument[];
    current_page: number;
    last_page: number;
    total: number;
}

interface IdentityEnvelope<T> {
    success: boolean;
    message?: string;
    data: T;
}

const roleLabels: Record<string, string> = {
    student: 'طالب',
    tenant: 'مستأجر',
    owner: 'مالك',
    broker: 'سمسار',
};

const statusLabels: Record<string, string> = {
    pending: 'قيد المراجعة',
    approved: 'معتمد',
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

function bytesLabel(value: unknown): string {
    const size = Number(value);
    if (!Number.isFinite(size) || size < 0) return '—';
    if (size < 1024) return size + ' بايت';
    if (size < 1024 * 1024) return new Intl.NumberFormat('ar-EG', { maximumFractionDigits: 1 }).format(size / 1024) + ' كيلوبايت';
    return new Intl.NumberFormat('ar-EG', { maximumFractionDigits: 1 }).format(size / (1024 * 1024)) + ' ميجابايت';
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
    let notice = root.querySelector<HTMLElement>('#identity-document-notice');

    if (!notice) {
        notice = document.createElement('div');
        notice.id = 'identity-document-notice';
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

async function downloadIdentityDocument(url: string, filename: string): Promise<void> {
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
            ? 'ملف الهوية غير موجود أو لم يعد متاحًا.'
            : 'تعذر تنزيل ملف الهوية. تحقق من صلاحية الجلسة ثم حاول مرة أخرى.');
    }

    const objectUrl = URL.createObjectURL(await response.blob());
    const anchor = document.createElement('a');
    anchor.href = objectUrl;
    anchor.download = filename || 'identity-document';
    anchor.hidden = true;
    document.body.append(anchor);
    anchor.click();
    anchor.remove();
    window.setTimeout(() => URL.revokeObjectURL(objectUrl), 60000);
}

export function renderIdentityDocumentsPage(root: HTMLElement): void {
    renderAdminLayout(root, 'مراجعة بطاقات الهوية',
        '<div class="admin-page-heading"><div><p class="admin-eyebrow">التحقق من الهوية</p>'
        + '<p class="admin-description">مراجعة بطاقات الهوية المرفوعة من جميع أدوار المستخدمين. اعتماد الهوية منفصل عن اعتماد الحساب وإثبات قيد الطالب.</p></div>'
        + '<button class="admin-button" type="button" data-refresh-identity-documents>تحديث القائمة</button></div>'
        + '<div id="identity-document-notice" class="admin-toast" role="status" hidden></div>'
        + '<section class="admin-card"><form id="identity-document-filters" class="admin-toolbar">'
        + '<input class="admin-input" type="search" name="search" placeholder="اسم المستخدم أو البريد أو الهاتف">'
        + '<select class="admin-select" name="status"><option value="pending">قيد المراجعة</option><option value="approved">معتمدة</option><option value="rejected">مرفوضة</option><option value="all">كل الحالات</option></select>'
        + '<select class="admin-select" name="role"><option value="">كل الأدوار</option><option value="student">طالب</option><option value="tenant">مستأجر</option><option value="owner">مالك</option><option value="broker">سمسار</option></select>'
        + '<button type="submit" class="admin-button admin-button-primary">تصفية</button>'
        + '<button type="reset" class="admin-button">مسح الفلاتر</button></form>'
        + '<div id="identity-document-summary" class="admin-metric-grid"><div class="admin-loading">جارٍ تحميل المستندات...</div></div>'
        + '<div id="identity-document-list" class="admin-loading">جارٍ تحميل المستندات...</div>'
        + '<div id="identity-document-pager" class="admin-pager"></div></section>');

    const form = root.querySelector<HTMLFormElement>('#identity-document-filters');
    const list = root.querySelector<HTMLElement>('#identity-document-list');
    const summary = root.querySelector<HTMLElement>('#identity-document-summary');
    const pager = root.querySelector<HTMLElement>('#identity-document-pager');

    if (!form || !list || !summary || !pager) return;

    let page = 1;
    let busy = false;
    let filters = {
        status: 'pending',
        role: '',
        search: '',
    };
    let currentDocuments: IdentityDocument[] = [];

    const load = async (): Promise<void> => {
        if (busy) return;
        busy = true;
        list.innerHTML = '<div class="admin-loading">جارٍ تحميل مستندات الهوية...</div>';

        try {
            const params = new URLSearchParams({ page: String(page) });
            Object.entries(filters).forEach(([key, value]) => {
                if (value !== '') params.set(key, value);
            });

            const response = await adminApiRequest<IdentityEnvelope<IdentityDocumentPage>>(
                '/api/v1/admin/identity-documents?' + params.toString(),
            );
            const result = response.data;
            const documents = Array.isArray(result?.data) ? result.data : [];
            currentDocuments = documents;
            const total = Number(result?.total ?? documents.length);
            const lastPage = Math.max(1, Number(result?.last_page ?? 1));

            summary.innerHTML = [
                ['إجمالي النتائج', total],
                ['المعروض في الصفحة', documents.length],
                ['الصفحة الحالية', page + ' / ' + lastPage],
            ].map(([label, value]) => '<article class="admin-metric"><span>'
                + esc(label) + '</span><strong>' + esc(value) + '</strong></article>').join('');

            if (documents.length === 0) {
                list.innerHTML = '<div class="admin-empty">لا توجد مستندات هوية تطابق عوامل التصفية الحالية.</div>';
            } else {
                list.innerHTML = '<div class="admin-table-wrap"><table class="admin-table">'
                    + '<thead><tr><th>المستند</th><th>صاحب الهوية</th><th>الدور</th><th>بيانات الملف</th><th>حالة الهوية</th><th>تاريخ الرفع</th><th>الإجراءات</th></tr></thead>'
                    + '<tbody>' + documents.map(document => {
                        const user = document.user;
                        const actions = '<div class="admin-actions">'
                            + '<button type="button" class="admin-button admin-button-small" data-identity-details="' + esc(document.id) + '">تفاصيل</button>'
                            + '<button type="button" class="admin-button admin-button-small" data-identity-download="' + esc(document.id) + '">تنزيل الملف</button>'
                            + (document.review_status === 'pending'
                                ? '<button type="button" class="admin-button admin-button-small admin-button-primary" data-identity-approve="' + esc(document.id) + '">اعتماد</button>'
                                    + '<button type="button" class="admin-button admin-button-small admin-button-danger" data-identity-reject="' + esc(document.id) + '">رفض</button>'
                                : '')
                            + '</div>';

                        return '<tr><td><strong class="admin-table-primary">#' + esc(document.id) + '</strong>'
                            + '<small class="admin-table-secondary">' + esc(document.original_name) + '</small></td>'
                            + '<td><strong class="admin-table-primary">' + esc(user?.full_name ?? 'مستخدم غير متاح') + '</strong>'
                            + '<small class="admin-table-secondary">#' + esc(user?.id ?? '—') + ' · ' + esc(user?.email ?? '—') + '</small>'
                            + '<small class="admin-table-secondary" dir="ltr">' + esc(user?.phone ?? '—') + '</small></td>'
                            + '<td>' + esc(roleLabels[String(user?.role ?? '')] ?? user?.role ?? '—') + '</td>'
                            + '<td><strong class="admin-table-primary">' + esc(document.mime_type) + '</strong>'
                            + '<small class="admin-table-secondary">' + esc(bytesLabel(document.size_bytes)) + '</small></td>'
                            + '<td>' + badge(document.review_status) + '</td>'
                            + '<td>' + esc(dateLabel(document.created_at)) + '</td>'
                            + '<td>' + actions + '</td></tr>';
                    }).join('') + '</tbody></table></div>';
            }

            pager.innerHTML = '<span>إجمالي النتائج: ' + esc(total)
                + (lastPage > 1 ? ' · صفحة ' + esc(page) + ' من ' + esc(lastPage) : '') + '</span>'
                + (lastPage > 1 ? '<div><button type="button" class="admin-button" data-identity-page="'
                    + Math.max(1, page - 1) + '" ' + (page <= 1 ? 'disabled' : '') + '>السابق</button>'
                    + '<button type="button" class="admin-button" data-identity-page="' + Math.min(lastPage, page + 1)
                    + '" ' + (page >= lastPage ? 'disabled' : '') + '>التالي</button></div>' : '');
        } catch (error) {
            list.innerHTML = '<div class="admin-empty admin-error">'
                + esc(error instanceof Error ? error.message : 'تعذر تحميل مستندات الهوية.') + '</div>';
            summary.innerHTML = '';
            pager.innerHTML = '';
        } finally {
            busy = false;
        }
    };

    const findDocument = async (documentId: number): Promise<IdentityDocument | null> => {
        return currentDocuments.find(item => item.id === documentId) ?? null;
    };

    const openDetails = async (documentId: number): Promise<void> => {
        try {
            const document = await findDocument(documentId);

            if (!document) {
                showNotice(root, 'المستند غير موجود في النتائج الحالية.', true);
                return;
            }

            const user = document.user;
            const studentDetails = user?.student_profile
                ? '<h3 class="admin-subheading">بيانات الدراسة</h3><div class="admin-detail-grid">'
                    + '<div><span class="admin-detail-label">الجامعة</span><strong class="admin-detail-value">' + esc(user.student_profile.university) + '</strong></div>'
                    + '<div><span class="admin-detail-label">الكلية</span><strong class="admin-detail-value">' + esc(user.student_profile.college) + '</strong></div>'
                    + '<div><span class="admin-detail-label">السنة الدراسية</span><strong class="admin-detail-value">' + esc(user.student_profile.academic_year) + '</strong></div>'
                    + '<div><span class="admin-detail-label">حالة إثبات القيد</span><strong class="admin-detail-value">' + esc(statusLabels[user.student_profile.verification_status] ?? user.student_profile.verification_status) + '</strong></div>'
                    + '</div>'
                : '';

            const dialog = globalThis.document.createElement('dialog');
            dialog.className = 'admin-dialog';
            dialog.innerHTML = '<header><div><h2>تفاصيل بطاقة الهوية</h2>'
                + '<p class="admin-muted">المستند رقم #' + esc(document.id) + '</p></div>'
                + '<button type="button" data-close aria-label="إغلاق">×</button></header>'
                + '<div class="admin-dialog-body"><div class="admin-detail-grid">'
                + '<div><span class="admin-detail-label">الاسم</span><strong class="admin-detail-value">' + esc(user?.full_name) + '</strong></div>'
                + '<div><span class="admin-detail-label">الدور</span><strong class="admin-detail-value">' + esc(roleLabels[String(user?.role ?? '')] ?? user?.role) + '</strong></div>'
                + '<div><span class="admin-detail-label">البريد</span><strong class="admin-detail-value" dir="ltr">' + esc(user?.email) + '</strong></div>'
                + '<div><span class="admin-detail-label">الهاتف</span><strong class="admin-detail-value" dir="ltr">' + esc(user?.phone) + '</strong></div>'
                + '<div><span class="admin-detail-label">حالة الهوية</span><strong class="admin-detail-value">' + esc(statusLabels[document.review_status] ?? document.review_status) + '</strong></div>'
                + '<div><span class="admin-detail-label">حالة الحساب</span><strong class="admin-detail-value">' + esc(user?.identity_verification_status) + '</strong></div>'
                + '<div><span class="admin-detail-label">الملف</span><strong class="admin-detail-value">' + esc(document.original_name) + '</strong></div>'
                + '<div><span class="admin-detail-label">النوع والحجم</span><strong class="admin-detail-value">' + esc(document.mime_type) + ' · ' + esc(bytesLabel(document.size_bytes)) + '</strong></div>'
                + '<div><span class="admin-detail-label">بصمة SHA-256</span><strong class="admin-detail-value" dir="ltr">' + esc(document.checksum_sha256 || 'غير متاحة للسجلات القديمة') + '</strong></div>'
                + '<div><span class="admin-detail-label">تاريخ الرفع</span><strong class="admin-detail-value">' + esc(dateLabel(document.created_at)) + '</strong></div>'
                + '<div><span class="admin-detail-label">آخر مراجعة</span><strong class="admin-detail-value">' + esc(dateLabel(document.reviewed_at)) + '</strong></div>'
                + '<div><span class="admin-detail-label">المراجع</span><strong class="admin-detail-value">' + esc(document.reviewed_by_admin?.full_name) + '</strong></div>'
                + '</div>' + studentDetails
                + (document.rejection_reason ? '<p class="admin-note">سبب الرفض: ' + esc(document.rejection_reason) + '</p>' : '')
                + '<div class="admin-dialog-actions"><button type="button" class="admin-button admin-button-primary" data-identity-dialog-download>تنزيل بطاقة الهوية</button></div></div>';

            dialog.addEventListener('click', event => {
                const target = event.target;
                if (!(target instanceof HTMLElement)) return;
                if (target === dialog || target.closest('[data-close]')) {
                    dialog.close();
                    return;
                }
                const download = target.closest<HTMLButtonElement>('[data-identity-dialog-download]');
                if (download) {
                    download.disabled = true;
                    void downloadIdentityDocument(document.file_url, document.original_name)
                        .then(() => showNotice(root, 'بدأ تنزيل بطاقة الهوية.'))
                        .catch(error => showNotice(root, error instanceof Error ? error.message : 'تعذر تنزيل الملف.', true))
                        .finally(() => { download.disabled = false; });
                }
            });

            dialog.addEventListener('close', () => dialog.remove());
            globalThis.document.body.append(dialog);
            dialog.showModal();
        } catch (error) {
            showNotice(root, error instanceof Error ? error.message : 'تعذر تحميل تفاصيل المستند.', true);
        }
    };

    const approveDocument = async (documentId: number): Promise<void> => {
        const dialog = document.createElement('dialog');
        dialog.className = 'admin-dialog';
        dialog.innerHTML = '<header><h2>اعتماد بطاقة الهوية</h2><button type="button" data-close aria-label="إغلاق">×</button></header>'
            + '<div class="admin-dialog-body"><p class="admin-note">تأكيد أن بطاقة الهوية واضحة وصحيحة وتخص صاحب الحساب؟ سيؤدي ذلك إلى اعتماد التحقق من الهوية فقط، ولا يعني تفعيل الحساب تلقائيًا.</p>'
            + '<div class="admin-dialog-actions"><button type="button" class="admin-button" data-close>إلغاء</button>'
            + '<button type="button" class="admin-button admin-button-primary" data-confirm-identity-approve>تأكيد الاعتماد</button></div></div>';

        dialog.addEventListener('click', event => {
            const target = event.target;
            if (!(target instanceof HTMLElement)) return;
            if (target === dialog || target.closest('[data-close]')) {
                dialog.close();
                return;
            }
            const confirm = target.closest<HTMLButtonElement>('[data-confirm-identity-approve]');
            if (!confirm) return;
            confirm.disabled = true;
            void adminApiRequest('/api/v1/admin/identity-documents/' + documentId + '/approve', {
                method: 'POST',
                body: '{}',
            }).then(async () => {
                dialog.close();
                showNotice(root, 'تم اعتماد بطاقة الهوية. تفعيل الحساب يظل قرارًا منفصلًا.');
                await load();
            }).catch(error => {
                confirm.disabled = false;
                showNotice(root, error instanceof Error ? error.message : 'تعذر اعتماد بطاقة الهوية.', true);
            });
        });

        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        dialog.showModal();
    };

    const rejectDocument = (documentId: number): void => {
        const dialog = document.createElement('dialog');
        dialog.className = 'admin-dialog';
        dialog.innerHTML = '<header><h2>رفض بطاقة الهوية</h2><button type="button" data-close aria-label="إغلاق">×</button></header>'
            + '<div class="admin-dialog-body"><form id="identity-document-reject-form" class="admin-form">'
            + '<p class="admin-note">اكتب سببًا واضحًا حتى يعرف المستخدم ما المطلوب عند إعادة رفع بطاقة الهوية.</p>'
            + '<label>سبب الرفض<textarea class="admin-textarea" name="reason" minlength="3" maxlength="1000" required placeholder="مثال: الصورة غير واضحة أو رقم الهوية غير ظاهر"></textarea></label>'
            + '<div class="admin-dialog-actions"><button type="button" class="admin-button" data-close>إلغاء</button>'
            + '<button type="submit" class="admin-button admin-button-danger">تأكيد الرفض</button></div></form></div>';

        dialog.addEventListener('click', event => {
            const target = event.target;
            if (target === dialog || (target instanceof HTMLElement && target.closest('[data-close]'))) dialog.close();
        });

        const rejectForm = dialog.querySelector<HTMLFormElement>('#identity-document-reject-form');
        rejectForm?.addEventListener('submit', event => {
            event.preventDefault();
            const reason = String(new FormData(rejectForm).get('reason') ?? '').trim();
            const submit = rejectForm.querySelector<HTMLButtonElement>('button[type="submit"]');

            if (reason.length < 3) {
                showNotice(root, 'سبب الرفض يجب ألا يقل عن 3 أحرف.', true);
                return;
            }

            if (submit) submit.disabled = true;
            void adminApiRequest('/api/v1/admin/identity-documents/' + documentId + '/reject', {
                method: 'POST',
                body: JSON.stringify({ reason }),
            }).then(async () => {
                dialog.close();
                showNotice(root, 'تم رفض بطاقة الهوية وحفظ سبب الرفض.');
                await load();
            }).catch(error => {
                if (submit) submit.disabled = false;
                showNotice(root, error instanceof Error ? error.message : 'تعذر رفض بطاقة الهوية.', true);
            });
        });

        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        dialog.showModal();
        rejectForm?.querySelector<HTMLTextAreaElement>('textarea')?.focus();
    };

    form.addEventListener('submit', event => {
        event.preventDefault();
        const values = new FormData(form);
        filters = {
            status: String(values.get('status') ?? 'pending'),
            role: String(values.get('role') ?? ''),
            search: String(values.get('search') ?? '').trim(),
        };
        page = 1;
        void load();
    });

    form.addEventListener('reset', () => {
        window.setTimeout(() => {
            filters = { status: 'pending', role: '', search: '' };
            page = 1;
            void load();
        }, 0);
    });

    root.addEventListener('click', event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        if (target.closest('[data-refresh-identity-documents]')) {
            void load();
            return;
        }

        const pageButton = target.closest<HTMLButtonElement>('[data-identity-page]');
        if (pageButton && !pageButton.disabled) {
            page = Number(pageButton.dataset.identityPage ?? 1);
            void load();
            return;
        }

        const details = target.closest<HTMLButtonElement>('[data-identity-details]');
        if (details) {
            const id = Number(details.dataset.identityDetails);
            if (id > 0) void openDetails(id);
            return;
        }

        const download = target.closest<HTMLButtonElement>('[data-identity-download]');
        if (download) {
            const id = Number(download.dataset.identityDownload);
            void findDocument(id).then(document => {
                if (!document) throw new Error('المستند غير موجود.');
                return downloadIdentityDocument(document.file_url, document.original_name);
            }).then(() => showNotice(root, 'بدأ تنزيل بطاقة الهوية.'))
                .catch(error => showNotice(root, error instanceof Error ? error.message : 'تعذر تنزيل الملف.', true));
            return;
        }

        const approve = target.closest<HTMLButtonElement>('[data-identity-approve]');
        if (approve) {
            const id = Number(approve.dataset.identityApprove);
            if (id > 0) void approveDocument(id);
            return;
        }

        const reject = target.closest<HTMLButtonElement>('[data-identity-reject]');
        if (reject) {
            const id = Number(reject.dataset.identityReject);
            if (id > 0) rejectDocument(id);
        }
    });

    void load();
}
