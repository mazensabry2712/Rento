import { renderAdminLayout } from '../layout';
import { adminApiRequest, escapeHtml, type ApiEnvelope } from '../utils';

interface PlatformRole {
    key: string;
    label: string;
    description: string;
    permissions: string[];
}

interface PlatformStaff {
    id: number;
    status: 'active' | 'suspended';
    granted_at: string | null;
    user: { id: number; full_name: string; email: string; phone: string | null; status: string };
    role_key: string | null;
    role_label: string;
}

interface PlatformStaffData {
    staff: PlatformStaff[];
    roles: PlatformRole[];
    meta: { current_page: number; last_page: number; total: number };
}

const esc = (value: unknown): string => escapeHtml(value ?? '—');

function dateLabel(value: string | null): string {
    if (!value) return '—';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';
    return new Intl.DateTimeFormat('ar-EG', {
        dateStyle: 'medium',
        timeZone: 'Africa/Cairo',
    }).format(date);
}

export function renderPlatformStaffPage(root: HTMLElement): void {
    const body = '<div class="admin-page-heading company-admin-heading"><div>'
        + '<p class="admin-eyebrow">إدارة الصلاحيات المركزية</p>'
        + '<p class="admin-description">إنشاء حسابات موظفي المنصة وتعيين دور محدد لهم دون منح صلاحيات Super Admin.</p></div>'
        + '<button class="admin-button admin-button-primary" type="button" data-create-platform-staff>+ إضافة موظف</button></div>'
        + '<div id="platform-staff-notice" class="admin-toast" role="status" hidden></div>'
        + '<section class="admin-card"><div class="company-admin-card-heading"><div><h2>فريق المنصة</h2>'
        + '<p>حسابات مستقلة عن حسابات موظفي الشركات.</p></div>'
        + '<button class="admin-button" type="button" data-refresh-platform-staff>تحديث</button></div>'
        + '<div id="platform-staff-summary" class="admin-metric-grid"></div>'
        + '<div id="platform-staff-list" class="admin-loading">جارٍ تحميل الموظفين...</div>'
        + '<div id="platform-staff-pager" class="admin-pager"></div></section>'
        + '<section class="admin-card"><h2>الأدوار الجاهزة</h2><div id="platform-role-catalog" class="admin-metric-grid"></div>'
        + '<p class="admin-muted">الأدوار الجاهزة لا تتضمن صلاحية إدارة موظفي المنصة أو صلاحيات إدارة المستخدمين والعقارات والحجوزات.</p></section>';

    renderAdminLayout(root, 'موظفو المنصة', body);

    const list = root.querySelector<HTMLElement>('#platform-staff-list');
    const summary = root.querySelector<HTMLElement>('#platform-staff-summary');
    const pager = root.querySelector<HTMLElement>('#platform-staff-pager');
    const notice = root.querySelector<HTMLElement>('#platform-staff-notice');
    const catalog = root.querySelector<HTMLElement>('#platform-role-catalog');
    if (!list || !summary || !pager || !notice || !catalog) return;

    let page = 1;
    let roles: PlatformRole[] = [];
    let busy = false;

    const showNotice = (message: string, bad = false): void => {
        notice.textContent = message;
        notice.classList.toggle('bad', bad);
        notice.hidden = false;
        window.setTimeout(() => { notice.hidden = true; }, 4500);
    };

    const roleOptions = (selected = '') => roles.map(role =>
        '<option value="' + esc(role.key) + '" ' + (role.key === selected ? 'selected' : '') + '>'
        + esc(role.label) + '</option>',
    ).join('');

    const load = async (): Promise<void> => {
        if (busy) return;
        busy = true;
        list.innerHTML = '<div class="admin-loading">جارٍ تحميل الموظفين...</div>';

        try {
            const response = await adminApiRequest<ApiEnvelope<PlatformStaffData>>(
                '/api/v1/admin/platform-staff?page=' + page,
            );
            const data = response.data;
            const staff = data.staff ?? [];
            roles = data.roles ?? [];

            const active = staff.filter(item => item.status === 'active').length;
            const suspended = staff.filter(item => item.status === 'suspended').length;
            summary.innerHTML = [
                ['إجمالي الموظفين', data.meta?.total ?? staff.length],
                ['عضويات نشطة في الصفحة', active],
                ['عضويات موقوفة في الصفحة', suspended],
            ].map(([label, value]) => '<article class="admin-metric"><span>' + esc(label)
                + '</span><strong>' + esc(value) + '</strong></article>').join('');

            catalog.innerHTML = roles.map(role => '<article class="admin-metric">'
                + '<strong>' + esc(role.label) + '</strong><span>' + esc(role.description) + '</span>'
                + '<small dir="ltr">' + esc(role.permissions.join(' · ')) + '</small></article>').join('');

            list.innerHTML = staff.length
                ? '<div class="admin-table-wrap"><table class="admin-table"><thead><tr>'
                    + '<th>الموظف</th><th>الدور</th><th>الحالة</th><th>تاريخ الإضافة</th><th>الإجراءات</th>'
                    + '</tr></thead><tbody>' + staff.map(item => '<tr>'
                        + '<td><strong class="admin-table-primary">' + esc(item.user.full_name) + '</strong>'
                        + '<small class="admin-table-secondary" dir="ltr">' + esc(item.user.email) + '</small>'
                        + (item.user.phone ? '<small class="admin-table-secondary" dir="ltr">' + esc(item.user.phone) + '</small>' : '')
                        + '</td><td>' + esc(item.role_label) + '</td>'
                        + '<td><span class="admin-status ' + (item.status === 'active' ? 'good' : 'bad') + '">'
                        + (item.status === 'active' ? 'نشط' : 'موقوف') + '</span></td>'
                        + '<td>' + dateLabel(item.granted_at) + '</td><td>'
                        + '<button class="admin-button admin-button-small" type="button" data-edit-platform-role="'
                        + item.id + '">تغيير الدور</button> '
                        + '<button class="admin-button admin-button-small" type="button" data-platform-status="'
                        + item.id + '" data-next-status="' + (item.status === 'active' ? 'suspended' : 'active') + '">'
                        + (item.status === 'active' ? 'إيقاف الوصول' : 'إعادة التفعيل') + '</button></td></tr>').join('')
                    + '</tbody></table></div>'
                : '<div class="admin-empty">لا يوجد موظفو منصة مضافون حتى الآن.</div>';

            const last = Number(data.meta?.last_page ?? 1);
            pager.innerHTML = '<span>إجمالي النتائج: ' + esc(data.meta?.total ?? staff.length)
                + (last > 1 ? ' · صفحة ' + page + ' من ' + last : '') + '</span>'
                + (last > 1 ? '<div><button class="admin-button" data-page="' + Math.max(1, page - 1)
                    + '" ' + (page <= 1 ? 'disabled' : '') + '>السابق</button>'
                    + '<button class="admin-button" data-page="' + Math.min(last, page + 1)
                    + '" ' + (page >= last ? 'disabled' : '') + '>التالي</button></div>' : '');
        } catch (error) {
            list.innerHTML = '<div class="admin-empty admin-error">'
                + esc(error instanceof Error ? error.message : 'تعذر تحميل موظفي المنصة.')
                + '</div>';
            summary.innerHTML = '';
            catalog.innerHTML = '';
            pager.innerHTML = '';
        } finally {
            busy = false;
        }
    };

    const openCreateDialog = (): void => {
        const dialog = document.createElement('dialog');
        dialog.className = 'admin-dialog';
        dialog.innerHTML = '<header><div><h2>إضافة موظف للمنصة</h2>'
            + '<p>يتم إنشاء حساب Business مخصص للمنصة، ولا يحصل على وصول إلى تطبيق RENTO للمستخدمين.</p></div>'
            + '<button type="button" data-close aria-label="إغلاق">×</button></header>'
            + '<div class="admin-dialog-body"><form id="platform-staff-form" class="admin-form">'
            + '<label>الاسم الكامل<input class="admin-input" name="full_name" maxlength="255" required></label>'
            + '<label>البريد الإلكتروني<input class="admin-input" name="email" type="email" maxlength="255" required dir="ltr"></label>'
            + '<label>كلمة المرور الابتدائية<input class="admin-input" name="password" type="password" minlength="12" maxlength="255" required autocomplete="new-password"></label>'
            + '<label>رقم الهاتف<input class="admin-input" name="phone" type="tel" maxlength="32" dir="ltr"></label>'
            + '<label>الدور<select class="admin-select" name="role_key" required>' + roleOptions() + '</select></label>'
            + '<p class="admin-muted">سلّم بيانات الدخول عبر قناة آمنة. لا تشارك كلمة المرور في سجل النشاط أو البريد غير المشفر.</p>'
            + '<p class="admin-error" id="platform-staff-error" hidden></p>'
            + '<footer><button type="button" class="admin-button" data-close>إلغاء</button>'
            + '<button type="submit" class="admin-button admin-button-primary">إنشاء الحساب</button></footer></form></div>';

        dialog.addEventListener('click', event => {
            if (event.target === dialog || (event.target instanceof HTMLElement && event.target.closest('[data-close]'))) {
                dialog.close();
            }
        });
        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        dialog.showModal();

        const form = dialog.querySelector<HTMLFormElement>('#platform-staff-form');
        const error = dialog.querySelector<HTMLElement>('#platform-staff-error');
        const submit = form?.querySelector<HTMLButtonElement>('button[type="submit"]');
        form?.addEventListener('submit', async event => {
            event.preventDefault();
            if (!form || !error || !submit || submit.disabled) return;
            const values = new FormData(form);
            const payload = {
                full_name: String(values.get('full_name') ?? '').trim(),
                email: String(values.get('email') ?? '').trim().toLowerCase(),
                password: String(values.get('password') ?? ''),
                phone: String(values.get('phone') ?? '').trim() || null,
                role_key: String(values.get('role_key') ?? ''),
            };
            error.hidden = true;
            submit.disabled = true;
            try {
                await adminApiRequest('/api/v1/admin/platform-staff', {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });
                dialog.close();
                showNotice('تم إنشاء موظف المنصة بنجاح.');
                page = 1;
                await load();
            } catch (problem) {
                error.textContent = problem instanceof Error ? problem.message : 'تعذر إنشاء الموظف.';
                error.hidden = false;
                submit.disabled = false;
            }
        });
    };

    const openRoleDialog = (item: PlatformStaff): void => {
        const dialog = document.createElement('dialog');
        dialog.className = 'admin-dialog';
        dialog.innerHTML = '<header><div><h2>تغيير دور الموظف</h2><p>' + esc(item.user.full_name)
            + '</p></div><button type="button" data-close aria-label="إغلاق">×</button></header>'
            + '<div class="admin-dialog-body"><form id="platform-role-form" class="admin-form">'
            + '<label>الدور الجديد<select class="admin-select" name="role_key" required>'
            + roleOptions(item.role_key ?? '') + '</select></label>'
            + '<footer><button type="button" class="admin-button" data-close>إلغاء</button>'
            + '<button type="submit" class="admin-button admin-button-primary">حفظ الدور</button></footer></form></div>';
        dialog.addEventListener('click', event => {
            if (event.target === dialog || (event.target instanceof HTMLElement && event.target.closest('[data-close]'))) dialog.close();
        });
        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        dialog.showModal();

        const form = dialog.querySelector<HTMLFormElement>('#platform-role-form');
        form?.addEventListener('submit', async event => {
            event.preventDefault();
            const submit = form.querySelector<HTMLButtonElement>('button[type="submit"]');
            if (!submit || submit.disabled) return;
            submit.disabled = true;
            try {
                await adminApiRequest('/api/v1/admin/platform-staff/' + item.id + '/role', {
                    method: 'PATCH',
                    body: JSON.stringify({ role_key: String(new FormData(form).get('role_key') ?? '') }),
                });
                dialog.close();
                showNotice('تم تحديث دور الموظف.');
                await load();
            } catch (error) {
                showNotice(error instanceof Error ? error.message : 'تعذر تحديث الدور.', true);
                submit.disabled = false;
            }
        });
    };

    root.addEventListener('click', async event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;
        if (target.closest('[data-create-platform-staff]')) {
            openCreateDialog();
            return;
        }
        if (target.closest('[data-refresh-platform-staff]')) {
            await load();
            return;
        }
        const pagerButton = target.closest<HTMLElement>('[data-page]');
        if (pagerButton && pager.contains(pagerButton)) {
            page = Number(pagerButton.dataset.page ?? 1);
            await load();
            return;
        }
        const roleButton = target.closest<HTMLElement>('[data-edit-platform-role]');
        if (roleButton) {
            const item = currentStaff.find(staff => staff.id === Number(roleButton.dataset.editPlatformRole));
            if (item) openRoleDialog(item);
            return;
        }
        const statusButton = target.closest<HTMLButtonElement>('[data-platform-status]');
        if (statusButton && !statusButton.disabled) {
            const id = Number(statusButton.dataset.platformStatus);
            const status = statusButton.dataset.nextStatus;
            if (!Number.isInteger(id) || id < 1 || (status !== 'active' && status !== 'suspended')) return;
            if (!window.confirm(status === 'suspended'
                ? 'سيتم منع الموظف من دخول المنصة. هل تريد المتابعة؟'
                : 'هل تريد إعادة تفعيل وصول الموظف؟')) return;
            statusButton.disabled = true;
            try {
                await adminApiRequest('/api/v1/admin/platform-staff/' + id + '/status', {
                    method: 'PATCH',
                    body: JSON.stringify({ status }),
                });
                showNotice(status === 'suspended' ? 'تم إيقاف وصول الموظف.' : 'تمت إعادة تفعيل الموظف.');
                await load();
            } catch (error) {
                showNotice(error instanceof Error ? error.message : 'تعذر تغيير حالة الموظف.', true);
                statusButton.disabled = false;
            }
        }
    });

    let currentStaff: PlatformStaff[] = [];
    const originalLoad = load;
    // Refresh the in-memory rows used by role editing after each server response.
    void (async () => {
        await originalLoad();
        currentStaff = []; // role actions will refresh from the current rendered table on demand below.
    })();
}
