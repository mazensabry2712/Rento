import { renderAdminLayout } from '../layout';
import { adminApiRequest, escapeHtml } from '../utils';

type Payload = Record<string, any>;

interface FirebaseStatus {
    configured: boolean;
    enabled: boolean;
    credentials_stored: boolean;
    project_id: string | null;
    service_account_email: string | null;
    last_tested_at: string | null;
    last_test_status: string | null;
    last_test_message: string | null;
    devices_count: number;
    active_devices_count: number;
    users_with_devices_count: number;
    queue_connection: string;
    pending_queue_jobs: number | null;
}

function esc(value: unknown): string {
    return escapeHtml(value ?? '—');
}

function date(value: unknown): string {
    if (!value) return '—';
    const parsed = new Date(String(value));
    return Number.isNaN(parsed.getTime())
        ? '—'
        : new Intl.DateTimeFormat('ar-EG', { dateStyle: 'medium', timeStyle: 'short' }).format(parsed);
}

async function api<T = Payload>(path: string, method = 'GET', body?: unknown): Promise<T> {
    const options: RequestInit = { method };
    if (body instanceof FormData) {
        options.body = body;
    } else if (body !== undefined) {
        options.body = JSON.stringify(body);
    }
    return adminApiRequest<T>('/api/v1/admin/firebase' + path, options);
}

export function renderFirebasePage(root: HTMLElement): void {
    renderAdminLayout(root, 'إشعارات Firebase', '<div class="admin-page-heading"><div>'
        + '<p class="admin-eyebrow">مركز الإشعارات</p>'
        + '<p class="admin-description">إعداد FCM، متابعة الأجهزة، واختبار الإرسال وإدارة الإشعارات الجماعية.</p>'
        + '</div></div>'
        + '<div id="firebase-summary" class="admin-metric-grid"><div class="admin-card admin-loading">جارٍ تحميل حالة Firebase...</div></div>'
        + '<section class="admin-card"><h2>إعداد اتصال Firebase</h2>'
        + '<p class="admin-note">ارفع ملف Service Account JSON من Firebase Console. لن يظهر المفتاح الخاص مرة أخرى بعد الحفظ.</p>'
        + '<form id="firebase-settings" class="admin-form-grid">'
        + '<label>ملف Service Account JSON<input class="admin-input" type="file" name="service_account" accept=".json,application/json"></label>'
        + '<label class="admin-check"><input type="checkbox" name="enabled" checked> تفعيل إرسال إشعارات Push</label>'
        + '<div class="admin-form-actions"><button class="admin-button admin-button-primary">حفظ الإعدادات</button>'
        + '<button class="admin-button" type="button" id="firebase-test">اختبار الاتصال</button></div>'
        + '<p id="firebase-connection-result" class="admin-note" role="status"></p></form></section>'
        + '<section class="admin-card"><div class="admin-card-heading"><div><h2>إرسال إشعار جماعي</h2>'
        + '<p class="admin-note">يُنشأ إشعار داخل التطبيق ويُجدول إرساله للأجهزة المسجّلة. اكتب عنوان الإشعار ونصه باللغة العربية.</p></div></div>'
        + '<form id="firebase-broadcast" class="admin-form-grid">'
        + '<label>المستلمون<select class="admin-select" name="audience"><option value="all">كل المستخدمين المعتمدين</option>'
        + '<option value="student">الطلاب فقط</option><option value="tenant">المستأجرون فقط</option><option value="owner">الملاك والسماسرة</option></select></label>'
        + '<label>عنوان الإشعار<input class="admin-input" name="title" maxlength="120" required placeholder="مثال: طلب حجز جديد"></label>'
        + '<label style="grid-column:1/-1">نص الإشعار<textarea class="admin-textarea" name="body" maxlength="1000" required placeholder="اكتب نص الإشعار باللغة العربية"></textarea></label>'
        + '<button class="admin-button admin-button-primary">إضافة إلى قائمة الإرسال</button></form></section>'
        + '<section class="admin-card"><div class="admin-card-heading"><div><h2>الأجهزة المسجّلة</h2>'
        + '<p class="admin-note">لا يتم عرض FCM Token الكامل داخل لوحة الإدارة لحماية بيانات الأجهزة.</p></div></div>'
        + '<form id="firebase-device-filters" class="admin-toolbar"><input class="admin-input" name="search" placeholder="اسم المستخدم أو البريد أو الجهاز">'
        + '<select class="admin-select" name="role"><option value="">كل الأدوار</option><option value="student">طالب</option>'
        + '<option value="tenant">مستأجر</option><option value="owner">مالك وسمسار</option><option value="broker">سمسار فقط</option></select>'
        + '<button class="admin-button">تصفية</button></form><div id="firebase-devices" class="admin-loading">جارٍ تحميل الأجهزة...</div></section>'
        + '<section class="admin-card"><div class="admin-card-heading"><div><h2>سجل الإشعارات الجماعية</h2>'
        + '<p class="admin-note">حالة مكتمل تعني أن إشعارات التطبيق حُفظت وأن مهام Push أُضيفت للطابور، وليست تأكيدًا بوصولها لكل جهاز.</p></div></div>'
        + '<div id="firebase-broadcasts" class="admin-loading">جارٍ تحميل السجل...</div></section>');

    const summary = root.querySelector<HTMLElement>('#firebase-summary');
    const settingsForm = root.querySelector<HTMLFormElement>('#firebase-settings');
    const result = root.querySelector<HTMLElement>('#firebase-connection-result');
    const devicesBox = root.querySelector<HTMLElement>('#firebase-devices');
    const devicesForm = root.querySelector<HTMLFormElement>('#firebase-device-filters');
    const broadcastsBox = root.querySelector<HTMLElement>('#firebase-broadcasts');
    const broadcastForm = root.querySelector<HTMLFormElement>('#firebase-broadcast');

    if (!summary || !settingsForm || !result || !devicesBox || !devicesForm || !broadcastsBox || !broadcastForm) return;

    let devicePage = 1;
    let deviceFilters = { search: '', role: '' };
    let currentStatus: FirebaseStatus | null = null;

    const loadSummary = async (): Promise<void> => {
        const response = await api<{ data: FirebaseStatus }>('');
        currentStatus = response.data;
        const statusLabel = currentStatus.enabled && currentStatus.configured ? 'متصل ومفعّل' : 'غير مفعّل';
        const statusClass = currentStatus.enabled && currentStatus.configured ? 'good' : 'warn';
        summary.innerHTML = [
            ['حالة الاتصال', '<span class="admin-status ' + statusClass + '">' + statusLabel + '</span>'],
            ['Firebase Project', esc(currentStatus.project_id)],
            ['Service Account', esc(currentStatus.service_account_email)],
            ['الأجهزة المسجّلة', esc(currentStatus.devices_count)],
            ['الأجهزة النشطة آخر 30 يومًا', esc(currentStatus.active_devices_count)],
            ['مستخدمون لديهم أجهزة', esc(currentStatus.users_with_devices_count)],
            ['Queue Connection', esc(currentStatus.queue_connection)],
            ['مهام تنتظر المعالجة', esc(currentStatus.pending_queue_jobs ?? 'غير متاح')],
        ].map(([label, value]) => '<article class="admin-metric"><span>' + label + '</span><strong>' + value + '</strong></article>').join('');

        const enabled = settingsForm.querySelector<HTMLInputElement>('[name="enabled"]');
        if (enabled) enabled.checked = currentStatus.enabled;
        const testButton = root.querySelector<HTMLButtonElement>('#firebase-test');
        if (testButton) testButton.disabled = !currentStatus.configured || !currentStatus.enabled;
    };

    const loadDevices = async (): Promise<void> => {
        try {
            const params = new URLSearchParams({ page: String(devicePage) });
            if (deviceFilters.search) params.set('search', deviceFilters.search);
            if (deviceFilters.role) params.set('role', deviceFilters.role);
            const payload = await api('/devices?' + params.toString());
            const rows = Array.isArray(payload.data) ? payload.data : [];
            const items = rows.map((device: Payload) => '<tr><td><strong>' + esc(device.user?.full_name) + '</strong><small>'
                + esc(device.user?.email) + '</small></td><td>' + esc(({ student: 'طالب', tenant: 'مستأجر', owner: 'مالك', broker: 'سمسار' } as Payload)[device.user?.role]) + '</td>'
                + '<td>' + esc(device.device_name || 'جهاز غير محدد') + '</td><td>' + date(device.last_used_at) + '</td>'
                + '<td class="admin-actions"><button class="admin-button" data-device-test="' + device.id + '">إرسال اختبار</button>'
                + ' <button class="admin-button admin-button-danger" data-device-delete="' + device.id + '">إزالة</button></td></tr>');
            devicesBox.innerHTML = (items.length
                ? '<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>المستخدم</th><th>النوع</th><th>الجهاز</th><th>آخر تسجيل</th><th>الإجراء</th></tr></thead><tbody>' + items.join('') + '</tbody></table></div>'
                : '<div class="admin-empty">لا توجد أجهزة مسجّلة مطابقة.</div>')
                + pager(payload.meta ?? {}, devicePage);
        } catch (error) {
            devicesBox.innerHTML = '<p class="admin-error">' + esc(error instanceof Error ? error.message : 'تعذر تحميل الأجهزة.') + '</p>';
        }
    };

    const loadBroadcasts = async (): Promise<void> => {
        try {
            const payload = await api('/broadcasts');
            const rows = Array.isArray(payload.data) ? payload.data : [];
            const audience: Payload = { all: 'كل المستخدمين', student: 'الطلاب', tenant: 'المستأجرون', owner: 'الملاك والسماسرة' };
            const status: Payload = { queued: 'في الانتظار', processing: 'جارٍ المعالجة', completed: 'تمت الجدولة', failed: 'فشل' };
            broadcastsBox.innerHTML = rows.length
                ? '<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>الإشعار</th><th>الفئة</th><th>المستلمون</th><th>المعالجة</th><th>الحالة</th><th>المشرف</th><th>التاريخ</th></tr></thead><tbody>'
                    + rows.map((item: Payload) => '<tr><td><strong>' + esc(item.title) + '</strong><small>' + esc(item.body) + '</small></td>'
                        + '<td>' + esc(audience[item.audience] ?? item.audience) + '</td><td>' + esc(item.recipient_count) + '</td>'
                        + '<td>' + esc(item.processed_count) + ' / ' + esc(item.recipient_count) + '</td>'
                        + '<td>' + esc(status[item.status] ?? item.status) + '</td><td>' + esc(item.created_by) + '</td>'
                        + '<td>' + date(item.created_at) + '</td></tr>').join('')
                    + '</tbody></table></div>'
                : '<div class="admin-empty">لا توجد إشعارات جماعية حتى الآن.</div>';
        } catch (error) {
            broadcastsBox.innerHTML = '<p class="admin-error">' + esc(error instanceof Error ? error.message : 'تعذر تحميل سجل الإرسال.') + '</p>';
        }
    };

    settingsForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const values = new FormData(settingsForm);
        const file = settingsForm.querySelector<HTMLInputElement>('[name="service_account"]')?.files?.[0];
        values.set('enabled', settingsForm.querySelector<HTMLInputElement>('[name="enabled"]')?.checked ? '1' : '0');
        if (!file) values.delete('service_account');

        const saveButton = settingsForm.querySelector<HTMLButtonElement>('button:not([type]),button[type="submit"]');
        if (saveButton) saveButton.disabled = true;

        try {
            await api('/settings', 'POST', values);
            result.textContent = 'تم حفظ بيانات Firebase بشكل مشفّر.';
            result.classList.remove('admin-error');
            if (file) settingsForm.querySelector<HTMLInputElement>('[name="service_account"]')!.value = '';
            await loadSummary();
        } catch (error) {
            result.textContent = error instanceof Error ? error.message : 'تعذر حفظ إعدادات Firebase.';
            result.classList.add('admin-error');
        } finally {
            if (saveButton) saveButton.disabled = false;
        }
    });

    root.querySelector('#firebase-test')?.addEventListener('click', async (event) => {
        const button = event.currentTarget as HTMLButtonElement;
        button.disabled = true;
        result.textContent = 'جارٍ اختبار اتصال Google وFirebase...';
        try {
            const payload = await api('/test-connection', 'POST', {});
            result.textContent = payload.message ?? 'تم الاتصال بنجاح.';
            result.classList.remove('admin-error');
        } catch (error) {
            result.textContent = error instanceof Error ? error.message : 'فشل اختبار الاتصال.';
            result.classList.add('admin-error');
        } finally {
            await loadSummary();
            button.disabled = !currentStatus?.configured || !currentStatus?.enabled;
        }
    });

    broadcastForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const values = new FormData(broadcastForm);
        const title = String(values.get('title') ?? '').trim();
        const body = String(values.get('body') ?? '').trim();
        if (!window.confirm('سيتم إنشاء إشعار للمستخدمين المعتمدين ضمن الفئة المختارة. هل تريد المتابعة؟')) return;

        const button = broadcastForm.querySelector<HTMLButtonElement>('button[type="submit"],button:not([type])');
        if (button) button.disabled = true;
        try {
            const payload = await api('/broadcasts', 'POST', {
                audience: values.get('audience'),
                title,
                body,
            });
            window.alert('تمت إضافة الإشعار إلى قائمة الإرسال. عدد المستلمين: ' + payload.data.recipient_count);
            broadcastForm.reset();
            await loadBroadcasts();
        } catch (error) {
            window.alert(error instanceof Error ? error.message : 'تعذر جدولة الإشعار.');
        } finally {
            if (button) button.disabled = false;
        }
    });

    devicesForm.addEventListener('submit', (event) => {
        event.preventDefault();
        const values = new FormData(devicesForm);
        deviceFilters = { search: String(values.get('search') ?? '').trim(), role: String(values.get('role') ?? '') };
        devicePage = 1;
        void loadDevices();
    });

    root.addEventListener('click', async (event) => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;

        const page = target.closest<HTMLElement>('[data-page]');
        if (page && devicesBox.contains(page)) {
            devicePage = Number(page.dataset.page ?? 1);
            await loadDevices();
            return;
        }

        const test = target.closest<HTMLElement>('[data-device-test]');
        const remove = target.closest<HTMLElement>('[data-device-delete]');

        if (test) {
            if (!window.confirm('سيتم إرسال إشعار اختبار فعلي إلى هذا الجهاز. متابعة؟')) return;
            try {
                await api('/devices/' + test.dataset.deviceTest + '/test', 'POST', {});
                window.alert('تم إرسال إشعار الاختبار.');
            } catch (error) {
                window.alert(error instanceof Error ? error.message : 'تعذر إرسال إشعار الاختبار.');
            }
        }

        if (remove && window.confirm('إزالة الجهاز ومنعه من استقبال إشعارات هذا الحساب؟')) {
            try {
                await api('/devices/' + remove.dataset.deviceDelete, 'DELETE');
                await Promise.all([loadDevices(), loadSummary()]);
            } catch (error) {
                window.alert(error instanceof Error ? error.message : 'تعذر إزالة الجهاز.');
            }
        }
    });

    void Promise.all([
        loadSummary().catch((error) => {
            summary.innerHTML = '<p class="admin-error">' + esc(error instanceof Error ? error.message : 'تعذر تحميل حالة Firebase.') + '</p>';
        }),
        loadDevices(),
        loadBroadcasts(),
    ]);
}

function pager(meta: Payload, page: number): string {
    const last = Number(meta.last_page ?? 1);
    if (last <= 1) return '';
    return '<div class="admin-pager"><span>صفحة ' + page + ' من ' + last + ' · ' + Number(meta.total ?? 0) + '</span>'
        + '<button class="admin-button" data-page="' + Math.max(1, page - 1) + '" ' + (page <= 1 ? 'disabled' : '') + '>السابق</button>'
        + '<button class="admin-button" data-page="' + Math.min(last, page + 1) + '" ' + (page >= last ? 'disabled' : '') + '>التالي</button></div>';
}
