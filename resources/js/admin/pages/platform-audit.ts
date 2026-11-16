import { renderAdminLayout } from '../layout';
import { adminApiRequest, escapeHtml, type ApiEnvelope } from '../utils';

interface PlatformAuditItem {
    id: number;
    event: string;
    created_at: string;
    company: { id: number; name: string; slug: string } | null;
    actor: { full_name: string } | null;
    subject: { full_name: string } | null;
    metadata: Record<string, unknown>;
}

interface PlatformAuditData {
    items: PlatformAuditItem[];
    meta: { current_page: number; last_page: number; total: number };
}

const esc = (value: unknown): string => escapeHtml(value ?? '—');

function dateLabel(value: string): string {
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '—' : new Intl.DateTimeFormat('ar-EG', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Africa/Cairo',
    }).format(date);
}

function eventLabel(event: string): string {
    const labels: Record<string, string> = {
        'company.created': 'إنشاء شركة',
        'company.status_changed': 'تغيير حالة شركة',
        'company.settings_updated': 'تحديث إعدادات شركة',
        'company.staff_created': 'إضافة موظف شركة',
        'company.staff_permissions_updated': 'تحديث صلاحيات موظف شركة',
        'company.staff_status_changed': 'تغيير حالة موظف شركة',
        'platform.staff_created': 'إضافة موظف منصة',
        'platform.staff_role_changed': 'تغيير دور موظف منصة',
        'platform.staff_status_changed': 'تغيير حالة موظف منصة',
    };
    return labels[event] ?? 'نشاط إداري';
}

export function renderPlatformAuditPage(root: HTMLElement): void {
    const body = '<div class="admin-page-heading"><div><p class="admin-eyebrow">الشفافية والمراجعة</p>'
        + '<p class="admin-description">مراجعة سجل النشاط المركزي لمساحات العمل وموظفي المنصة.</p></div>'
        + '<button class="admin-button" type="button" data-refresh-platform-audit>تحديث</button></div>'
        + '<section class="admin-card"><div class="company-admin-card-heading"><div><h2>سجل المنصة</h2>'
        + '<p>لا يتم عرض عناوين IP أو بيانات المتصفح أو البريد والهاتف ضمن السجل.</p></div>'
        + '<span id="platform-audit-count" class="admin-status neutral">—</span></div>'
        + '<div id="platform-audit-list" class="admin-loading">جارٍ تحميل السجل...</div>'
        + '<div id="platform-audit-pager" class="admin-pager"></div></section>';
    renderAdminLayout(root, 'سجل المنصة', body);

    const list = root.querySelector<HTMLElement>('#platform-audit-list');
    const pager = root.querySelector<HTMLElement>('#platform-audit-pager');
    const count = root.querySelector<HTMLElement>('#platform-audit-count');
    if (!list || !pager || !count) return;
    let page = 1;
    let busy = false;

    const load = async (): Promise<void> => {
        if (busy) return;
        busy = true;
        list.innerHTML = '<div class="admin-loading">جارٍ تحميل السجل...</div>';
        try {
            const response = await adminApiRequest<ApiEnvelope<PlatformAuditData>>(
                '/api/v1/admin/platform-audit?page=' + page,
            );
            const data = response.data;
            const items = data.items ?? [];
            count.textContent = String(data.meta?.total ?? items.length);
            list.innerHTML = items.length
                ? '<div class="admin-table-wrap"><table class="admin-table"><thead><tr>'
                    + '<th>العملية</th><th>الشركة</th><th>منفذ العملية</th><th>المستخدم المستهدف</th><th>التفاصيل</th><th>التاريخ</th>'
                    + '</tr></thead><tbody>' + items.map(item => {
                        const details = Object.entries(item.metadata ?? {})
                            .map(([key, value]) => key + ': ' + (Array.isArray(value) ? value.join('، ') : String(value)))
                            .join(' · ');
                        return '<tr><td><strong>' + esc(eventLabel(item.event)) + '</strong>'
                            + '<small class="admin-table-secondary" dir="ltr">' + esc(item.event) + '</small></td>'
                            + '<td>' + (item.company ? '<strong>' + esc(item.company.name) + '</strong>'
                                + '<small class="admin-table-secondary" dir="ltr">' + esc(item.company.slug) + '</small>' : '—')
                            + '</td><td>' + esc(item.actor?.full_name) + '</td>'
                            + '<td>' + esc(item.subject?.full_name) + '</td>'
                            + '<td>' + esc(details || '—') + '</td><td>' + dateLabel(item.created_at) + '</td></tr>';
                    }).join('') + '</tbody></table></div>'
                : '<div class="admin-empty">لا توجد أنشطة مسجلة.</div>';

            const last = Number(data.meta?.last_page ?? 1);
            pager.innerHTML = '<span>إجمالي النتائج: ' + esc(data.meta?.total ?? items.length)
                + (last > 1 ? ' · صفحة ' + page + ' من ' + last : '') + '</span>'
                + (last > 1 ? '<div><button class="admin-button" data-page="' + Math.max(1, page - 1)
                    + '" ' + (page <= 1 ? 'disabled' : '') + '>السابق</button>'
                    + '<button class="admin-button" data-page="' + Math.min(last, page + 1)
                    + '" ' + (page >= last ? 'disabled' : '') + '>التالي</button></div>' : '');
        } catch (error) {
            list.innerHTML = '<div class="admin-empty admin-error">' + esc(error instanceof Error ? error.message : 'تعذر تحميل سجل المنصة.') + '</div>';
        } finally {
            busy = false;
        }
    };

    root.addEventListener('click', async event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;
        if (target.closest('[data-refresh-platform-audit]')) {
            await load();
            return;
        }
        const button = target.closest<HTMLElement>('[data-page]');
        if (button && pager.contains(button)) {
            page = Number(button.dataset.page ?? 1);
            await load();
        }
    });

    void load();
}
