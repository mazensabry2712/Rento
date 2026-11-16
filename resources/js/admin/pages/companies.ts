import { renderAdminLayout } from '../layout';
import { adminApiRequest, escapeHtml, type ApiEnvelope } from '../utils';

interface CompanyRecord {
    id: number;
    name: string;
    slug: string;
    contact_email: string | null;
    contact_phone: string | null;
    status: 'active' | 'suspended';
    memberships_count: number;
    created_at: string;
}

interface CompanyPage {
    data: CompanyRecord[];
    current_page: number;
    last_page: number;
    total: number;
}

interface CreateCompanyResponse {
    company: CompanyRecord;
    manager: { full_name: string; email: string };
}

interface CompanyEnvelope extends ApiEnvelope<CompanyPage> {
    capabilities?: { companies_create: boolean; companies_suspend: boolean; is_platform_super_admin: boolean };
}

function esc(value: unknown): string {
    return escapeHtml(value ?? '—');
}

function dateLabel(value: string): string {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';
    return new Intl.DateTimeFormat('ar-EG', { dateStyle: 'medium' }).format(date);
}

function statusLabel(status: CompanyRecord['status']): string {
    return status === 'active' ? 'نشطة' : 'موقوفة';
}

function statusTone(status: CompanyRecord['status']): string {
    return status === 'active' ? 'good' : 'bad';
}

export function renderCompaniesPage(root: HTMLElement): void {
    const body = '<div class="admin-page-heading company-admin-heading">'
        + '<div><p class="admin-eyebrow">إدارة المنصة</p>'
        + '<p class="admin-description">إنشاء الشركات وإدارة مساحات العمل ومديريها.</p></div>'
        + '<button id="create-company-button" class="admin-button admin-button-primary" type="button" data-create-company>+ إنشاء شركة</button></div>'
        + '<div id="company-admin-notice" class="admin-toast" role="status" hidden></div>'
        + '<section class="admin-card"><div class="company-admin-card-heading"><div><h2>الشركات المسجلة</h2>'
        + '<p>كل شركة لها مساحة عمل وموظفون وصلاحيات منفصلة.</p></div>'
        + '<button class="admin-button" type="button" data-refresh-companies>تحديث</button></div>'
        + '<div id="company-admin-summary" class="admin-metric-grid"><div class="admin-loading">جارٍ تحميل الشركات...</div></div>'
        + '<div id="company-admin-list" class="admin-loading">جارٍ تحميل الشركات...</div>'
        + '<div id="company-admin-pager" class="admin-pager"></div></section>';

    renderAdminLayout(root, 'إدارة الشركات', body);

    const list = root.querySelector<HTMLElement>('#company-admin-list');
    const summary = root.querySelector<HTMLElement>('#company-admin-summary');
    const pager = root.querySelector<HTMLElement>('#company-admin-pager');
    const notice = root.querySelector<HTMLElement>('#company-admin-notice');
    if (!list || !summary || !pager || !notice) return;

    let page = 1;
    let busy = false;

    const showNotice = (message: string, bad = false): void => {
        notice.textContent = message;
        notice.classList.toggle('bad', bad);
        notice.hidden = false;
        window.setTimeout(() => { notice.hidden = true; }, 4500);
    };

    const load = async (): Promise<void> => {
        if (busy) return;
        busy = true;
        list.innerHTML = '<div class="admin-loading">جارٍ تحميل الشركات...</div>';

        try {
            const response = await adminApiRequest<CompanyEnvelope>(
                '/api/v1/admin/companies?page=' + page,
            );
            const payload = response.data;
            const capabilities = response.capabilities ?? { companies_create: false, companies_suspend: false, is_platform_super_admin: false };
            const createButton = root.querySelector<HTMLButtonElement>('#create-company-button');
            if (createButton) createButton.hidden = !capabilities.companies_create;
            const companies = Array.isArray(payload?.data) ? payload.data : [];
            const active = companies.filter(company => company.status === 'active').length;
            const suspended = companies.filter(company => company.status === 'suspended').length;

            summary.innerHTML = [
                ['إجمالي الشركات', Number(payload?.total ?? companies.length)],
                ['نشطة في الصفحة', active],
                ['موقوفة في الصفحة', suspended],
            ].map(([label, value]) => '<article class="admin-metric"><span>'
                + esc(label) + '</span><strong>' + esc(value) + '</strong></article>').join('');

            if (companies.length === 0) {
                list.innerHTML = '<div class="admin-empty">لا توجد شركات مسجلة حتى الآن.</div>';
            } else {
                list.innerHTML = '<div class="admin-table-wrap"><table class="admin-table">'
                    + '<thead><tr><th>الشركة</th><th>بيانات التواصل</th><th>الموظفون</th><th>الحالة</th><th>تاريخ الإنشاء</th><th>الإجراء</th></tr></thead>'
                    + '<tbody>' + companies.map(company => '<tr>'
                        + '<td><strong class="admin-table-primary">' + esc(company.name) + '</strong>'
                        + '<small class="admin-table-secondary" dir="ltr">' + esc(company.slug) + '</small></td>'
                        + '<td>' + esc(company.contact_email || company.contact_phone || '—') + '</td>'
                        + '<td>' + esc(company.memberships_count ?? 0) + '</td>'
                        + '<td><span class="admin-status ' + statusTone(company.status) + '">'
                        + statusLabel(company.status) + '</span></td>'
                        + '<td>' + dateLabel(company.created_at) + '</td>'
                        + '<td>'
                        + (company.status === 'active'
                            ? '<a class="admin-button admin-button-small" href="' + esc('/company/login?workspace=' + encodeURIComponent(company.slug))
                                + '" target="_blank" rel="noopener noreferrer">دخول مساحة العمل</a> '
                            : '<button class="admin-button admin-button-small" type="button" disabled>المساحة موقوفة</button> ')
                        + (capabilities.companies_suspend
                            ? '<button class="admin-button admin-button-small" type="button" data-company-status="'
                                + esc(company.slug) + '" data-next-status="' + (company.status === 'active' ? 'suspended' : 'active')
                                + '">' + (company.status === 'active' ? 'إيقاف' : 'إعادة التفعيل') + '</button>'
                            : '') + '</td>'
                        + '</tr>').join('') + '</tbody></table></div>';
            }

            const last = Number(payload?.last_page ?? 1);
            const total = Number(payload?.total ?? companies.length);
            pager.innerHTML = '<span>إجمالي النتائج: ' + esc(total)
                + (last > 1 ? ' · صفحة ' + esc(page) + ' من ' + esc(last) : '') + '</span>'
                + (last > 1 ? '<div><button class="admin-button" type="button" data-page="' + Math.max(1, page - 1)
                    + '" ' + (page <= 1 ? 'disabled' : '') + '>السابق</button>'
                    + '<button class="admin-button" type="button" data-page="' + Math.min(last, page + 1)
                    + '" ' + (page >= last ? 'disabled' : '') + '>التالي</button></div>' : '');
        } catch (error) {
            const message = error instanceof Error ? error.message : 'تعذر تحميل الشركات.';
            list.innerHTML = '<div class="admin-empty admin-error">' + esc(message)
                + '<p>تأكد من أن الحساب الحالي لديه صلاحية Super Admin.</p></div>';
            summary.innerHTML = '';
            pager.innerHTML = '';
        } finally {
            busy = false;
        }
    };

    const openCreateDialog = (): void => {
        const dialog = document.createElement('dialog');
        dialog.className = 'admin-dialog company-create-dialog';
        dialog.innerHTML = '<header><div><h2>إنشاء شركة جديدة</h2><p>سيتم إنشاء مساحة العمل وحساب مدير الشركة تلقائيًا.</p></div>'
            + '<button type="button" data-close aria-label="إغلاق">×</button></header>'
            + '<div class="admin-dialog-body"><form id="company-create-form" class="company-form">'
            + '<section><h3>بيانات الشركة</h3><label>اسم الشركة<input class="admin-input" name="name" required maxlength="180"></label>'
            + '<label>رابط مساحة العمل (Slug)<input class="admin-input" name="slug" required maxlength="190" pattern="[A-Za-z0-9_-]+" dir="ltr" placeholder="alnoor-realty"></label>'
            + '<div class="company-form-grid"><label>البريد الإداري<input class="admin-input" name="contact_email" type="email"></label>'
            + '<label>رقم التواصل<input class="admin-input" name="contact_phone" type="tel" maxlength="32"></label></div></section>'
            + '<section><h3>حساب مدير الشركة</h3><label>اسم المدير<input class="admin-input" name="manager_full_name" required maxlength="255"></label>'
            + '<label>البريد الإلكتروني<input class="admin-input" name="manager_email" type="email" required maxlength="255" dir="ltr"></label>'
            + '<label>كلمة المرور الابتدائية<input class="admin-input" name="manager_password" type="password" required minlength="12" maxlength="255" autocomplete="new-password"></label>'
            + '<label>رقم الهاتف<input class="admin-input" name="manager_phone" type="tel" maxlength="32"></label>'
            + '<p class="admin-muted">استخدم كلمة مرور قوية من 12 حرفًا على الأقل، وسلّم بيانات الدخول للمدير عبر قناة آمنة.</p></section>'
            + '<p id="company-create-error" class="admin-error" role="alert" hidden></p>'
            + '<footer><button type="button" class="admin-button" data-close>إلغاء</button>'
            + '<button type="submit" class="admin-button admin-button-primary">إنشاء الشركة والمدير</button></footer></form></div>';

        dialog.addEventListener('click', event => {
            if (event.target === dialog || (event.target instanceof HTMLElement && event.target.closest('[data-close]'))) {
                dialog.close();
            }
        });
        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        dialog.showModal();

        const form = dialog.querySelector<HTMLFormElement>('#company-create-form');
        const errorBox = dialog.querySelector<HTMLElement>('#company-create-error');
        const submit = form?.querySelector<HTMLButtonElement>('button[type="submit"]');

        form?.addEventListener('submit', async event => {
            event.preventDefault();
            if (!form || !errorBox || !submit || submit.disabled) return;

            const values = new FormData(form);
            const slug = String(values.get('slug') ?? '').trim().toLowerCase();
            const payload = {
                name: String(values.get('name') ?? '').trim(),
                slug,
                contact_email: String(values.get('contact_email') ?? '').trim() || null,
                contact_phone: String(values.get('contact_phone') ?? '').trim() || null,
                manager: {
                    full_name: String(values.get('manager_full_name') ?? '').trim(),
                    email: String(values.get('manager_email') ?? '').trim().toLowerCase(),
                    password: String(values.get('manager_password') ?? ''),
                    phone: String(values.get('manager_phone') ?? '').trim() || null,
                },
            };

            errorBox.hidden = true;
            submit.disabled = true;
            submit.textContent = 'جارٍ الإنشاء...';

            try {
                const created = await adminApiRequest<ApiEnvelope<CreateCompanyResponse>>(
                    '/api/v1/admin/companies',
                    { method: 'POST', body: JSON.stringify(payload) },
                );
                dialog.close();
                showNotice('تم إنشاء الشركة وحساب المدير: ' + created.data.manager.email);
                page = 1;
                await load();
            } catch (error) {
                errorBox.textContent = error instanceof Error ? error.message : 'تعذر إنشاء الشركة.';
                errorBox.hidden = false;
                submit.disabled = false;
                submit.textContent = 'إنشاء الشركة والمدير';
            }
        });
    };

    root.addEventListener('click', async event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        if (target.closest('[data-create-company]')) {
            openCreateDialog();
            return;
        }
        if (target.closest('[data-refresh-companies]')) {
            await load();
            return;
        }

        const pageButton = target.closest<HTMLElement>('[data-page]');
        if (pageButton) {
            page = Number(pageButton.dataset.page ?? 1);
            await load();
            return;
        }

        const statusButton = target.closest<HTMLButtonElement>('[data-company-status]');
        if (statusButton && !statusButton.disabled) {
            const slug = statusButton.dataset.companyStatus;
            const nextStatus = statusButton.dataset.nextStatus;
            if (!slug || (nextStatus !== 'active' && nextStatus !== 'suspended')) return;
            if (!window.confirm(nextStatus === 'suspended'
                ? 'هل تريد إيقاف مساحة الشركة؟ لن يتمكن موظفوها من الدخول إليها.'
                : 'هل تريد إعادة تفعيل مساحة الشركة؟')) return;

            statusButton.disabled = true;
            try {
                await adminApiRequest('/api/v1/admin/companies/' + encodeURIComponent(slug) + '/status', {
                    method: 'PATCH',
                    body: JSON.stringify({ status: nextStatus }),
                });
                showNotice(nextStatus === 'suspended' ? 'تم إيقاف الشركة.' : 'تمت إعادة تفعيل الشركة.');
                await load();
            } catch (error) {
                showNotice(error instanceof Error ? error.message : 'تعذر تحديث حالة الشركة.', true);
                statusButton.disabled = false;
            }
        }
    });

    void load();
}
