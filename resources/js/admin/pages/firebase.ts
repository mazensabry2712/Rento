import { renderAdminLayout } from '../layout';
import { adminApiRequest, escapeHtml } from '../utils';

type Payload = Record<string, any>;

interface IntegrationsStatus {
    google: {
        configured: boolean;
        enabled: boolean;
        client_id: string | null;
        source: string | null;
        last_tested_at: string | null;
        last_test_status: string | null;
        last_test_message: string | null;
    };
    kashier: {
        mode: 'test' | 'live';
        merchant_configured: boolean;
        api_key_configured: boolean;
        secret_key_configured: boolean;
        payment_api_key_configured: boolean;
        checkout_credentials_ready: boolean;
        credentials_complete: boolean;
        webhook_configured: boolean;
        redirect_configured: boolean;
        student_fee_enabled: boolean;
    };
}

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

async function integrationsApi<T = Payload>(path = '', method = 'GET', body?: unknown): Promise<T> {
    const options: RequestInit = { method };
    if (body !== undefined) options.body = JSON.stringify(body);
    return adminApiRequest<T>('/api/v1/admin/integrations' + path, options);
}

export function renderFirebasePage(root: HTMLElement): void {
    renderAdminLayout(root, 'التكاملات', '<div class="admin-page-heading"><div>'
        + '<p class="admin-eyebrow">إدارة الخدمات الخارجية</p>'
        + '<p class="admin-description">إدارة Google Sign-In وFirebase Cloud Messaging وKashier من مكان واحد.</p>'
        + '</div></div>'
        + '<section class="admin-card"><div class="admin-card-heading"><div><h2>Google Sign-In</h2>'
        + '<p class="admin-note">أدخل Web OAuth Client ID المستخدم في Flutter كـ serverClientId. هذا المعرّف عام وليس Client Secret.</p></div></div>'
        + '<div id="google-summary" class="admin-metric-grid"><div class="admin-loading">جارٍ تحميل حالة Google...</div></div>'
        + '<form id="google-settings" class="admin-form-grid">'
        + '<label>Web OAuth Client ID<input class="admin-input" type="text" name="client_id" maxlength="255" required autocomplete="off" placeholder="xxxxx.apps.googleusercontent.com"></label>'
        + '<label class="admin-check"><input type="checkbox" name="enabled" checked> تفعيل تسجيل الدخول بواسطة Google</label>'
        + '<div class="admin-form-actions"><button class="admin-button admin-button-primary" type="submit">حفظ إعدادات Google</button>'
        + '<button class="admin-button" type="button" id="google-test">اختبار اتصال خوادم Google</button></div>'
        + '<p id="google-result" class="admin-note" role="status"></p>'
        + '<p class="admin-note">اختبار الاتصال يتحقق من وصول الخادم إلى شهادات توقيع Google فقط، ولا يتحقق من صحة Client ID أو إعداد Android package name وSHA-1.</p></form></section>'
        + '<section class="admin-card"><div class="admin-card-heading"><div><h2>Kashier</h2>'
        + '<p class="admin-note">مفاتيح التاجر تظل محفوظة في إعدادات الخادم ولا تظهر داخل لوحة الإدارة.</p></div>'
        + '<button class="admin-button" type="button" id="kashier-test">اختبار الاتصال وجلب وسائل الدفع</button></div>'
        + '<div id="kashier-summary" class="admin-metric-grid"><div class="admin-loading">جارٍ تحميل حالة Kashier...</div></div>'
        + '<p id="kashier-result" class="admin-note" role="status"></p></section>'
        + '<section class="admin-card"><div class="admin-card-heading"><div><h2>Firebase Cloud Messaging</h2>'
        + '<p class="admin-note">إعداد اتصال FCM وإدارة الأجهزة والإشعارات الجماعية.</p></div></div>'
        + '<div id="firebase-summary" class="admin-metric-grid"><div class="admin-card admin-loading">جارٍ تحميل حالة Firebase...</div></div></section>'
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

    const googleSummary = root.querySelector<HTMLElement>('#google-summary');
    const kashierSummary = root.querySelector<HTMLElement>('#kashier-summary');
    const googleForm = root.querySelector<HTMLFormElement>('#google-settings');
    const googleResult = root.querySelector<HTMLElement>('#google-result');
    const kashierResult = root.querySelector<HTMLElement>('#kashier-result');
    const summary = root.querySelector<HTMLElement>('#firebase-summary');
    const settingsForm = root.querySelector<HTMLFormElement>('#firebase-settings');
    const result = root.querySelector<HTMLElement>('#firebase-connection-result');
    const devicesBox = root.querySelector<HTMLElement>('#firebase-devices');
    const devicesForm = root.querySelector<HTMLFormElement>('#firebase-device-filters');
    const broadcastsBox = root.querySelector<HTMLElement>('#firebase-broadcasts');
    const broadcastForm = root.querySelector<HTMLFormElement>('#firebase-broadcast');

    if (!googleSummary || !kashierSummary || !googleForm || !googleResult || !kashierResult
        || !summary || !settingsForm || !result || !devicesBox || !devicesForm || !broadcastsBox || !broadcastForm) return;

    let devicePage = 1;
    let deviceFilters = { search: '', role: '' };
    let currentStatus: FirebaseStatus | null = null;

    const loadIntegrations = async (): Promise<void> => {
        const response = await integrationsApi<{ data: IntegrationsStatus }>('');
        const { google, kashier } = response.data;
        const googleEnabled = google.configured && google.enabled;
        const googleInput = googleForm.querySelector<HTMLInputElement>('[name="client_id"]');
        const googleToggle = googleForm.querySelector<HTMLInputElement>('[name="enabled"]');
        if (googleInput) googleInput.value = google.client_id ?? '';
        if (googleToggle) googleToggle.checked = google.enabled;

        const googleTest = root.querySelector<HTMLButtonElement>('#google-test');
        if (googleTest) googleTest.disabled = !google.configured;

        const status = (enabled: boolean, yes = 'مفعّل', no = 'غير مفعّل'): string =>
            '<span class="admin-status ' + (enabled ? 'good' : 'warn') + '">' + (enabled ? yes : no) + '</span>';
        googleSummary.innerHTML = [
            ['حالة التسجيل', status(googleEnabled, 'مفعّل', 'غير مفعّل')],
            ['مصدر الإعداد', esc(google.source === 'admin_panel' ? 'لوحة الإدارة' : google.source === 'environment' ? 'ملف البيئة' : 'غير مضبوط')],
            ['آخر اختبار اتصال', esc(google.last_test_status === 'connected' ? 'نجح' : google.last_test_status === 'failed' ? 'فشل' : 'لم يتم')],
        ].map(([label, value]) => '<article class="admin-metric"><span>' + label + '</span><strong>' + value + '</strong></article>').join('');

        kashierSummary.innerHTML = [
            ['بيئة التشغيل', esc(kashier.mode === 'live' ? 'Live' : 'Test')],
            ['بيانات التاجر ومفاتيح Checkout', status(kashier.checkout_credentials_ready)],
            ['Payment API Key', status(kashier.payment_api_key_configured)],
            ['Webhook URL', status(kashier.webhook_configured)],
            ['Redirect URL', status(kashier.redirect_configured)],
            ['تحصيل رسوم الطلاب', status(kashier.student_fee_enabled)],
        ].map(([label, value]) => '<article class="admin-metric"><span>' + label + '</span><strong>' + value + '</strong></article>').join('');

        const kashierTest = root.querySelector<HTMLButtonElement>('#kashier-test');
        if (kashierTest) kashierTest.disabled = !kashier.checkout_credentials_ready;
    };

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

    googleForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const clientId = googleForm.querySelector<HTMLInputElement>('[name="client_id"]')?.value.trim() ?? '';
        const enabled = googleForm.querySelector<HTMLInputElement>('[name="enabled"]')?.checked ?? false;
        const button = googleForm.querySelector<HTMLButtonElement>('button[type="submit"]');
        if (button) button.disabled = true;

        try {
            const payload = await integrationsApi<{ message: string }>('/google', 'PUT', {
                client_id: clientId,
                enabled,
            });
            googleResult.textContent = payload.message ?? 'تم حفظ إعدادات Google.';
            googleResult.classList.remove('admin-error');
            await loadIntegrations();
        } catch (error) {
            googleResult.textContent = error instanceof Error ? error.message : 'تعذر حفظ إعدادات Google.';
            googleResult.classList.add('admin-error');
        } finally {
            if (button) button.disabled = false;
        }
    });

    root.querySelector('#google-test')?.addEventListener('click', async (event) => {
        const button = event.currentTarget as HTMLButtonElement;
        button.disabled = true;
        googleResult.textContent = 'جارٍ اختبار اتصال خوادم Google...';
        try {
            const payload = await integrationsApi<{ message: string }>('/google/test', 'POST', {});
            googleResult.textContent = payload.message ?? 'تم اختبار اتصال Google.';
            googleResult.classList.remove('admin-error');
        } catch (error) {
            googleResult.textContent = error instanceof Error ? error.message : 'فشل اختبار اتصال Google.';
            googleResult.classList.add('admin-error');
        } finally {
            await loadIntegrations().catch(() => undefined);
            button.disabled = !googleForm.querySelector<HTMLInputElement>('[name="client_id"]')?.value.trim();
        }
    });

    root.querySelector('#kashier-test')?.addEventListener('click', async (event) => {
        const button = event.currentTarget as HTMLButtonElement;
        button.disabled = true;
        kashierResult.textContent = 'جارٍ الاتصال بـ Kashier...';
        try {
            const payload = await integrationsApi<{
                message: string;
                data: { available_methods?: Record<string, boolean> };
            }>('/kashier/test', 'POST', {});
            const labels: Payload = { card: 'البطاقات', wallet: 'المحافظ الإلكترونية', fawry: 'فوري' };
            const methods = payload.data?.available_methods ?? {};
            const details = Object.entries(methods)
                .map(([key, value]) => (labels[key] ?? key) + ': ' + (value ? 'متاح' : 'غير متاح'))
                .join(' · ');
            kashierResult.textContent = (payload.message ?? 'تم الاتصال بـ Kashier.') + (details ? ' ' + details : '');
            kashierResult.classList.remove('admin-error');
        } catch (error) {
            kashierResult.textContent = error instanceof Error ? error.message : 'فشل الاتصال بـ Kashier.';
            kashierResult.classList.add('admin-error');
        } finally {
            await loadIntegrations().catch(() => undefined);
            button.disabled = false;
        }
    });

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
        loadIntegrations().catch((error) => {
            const message = '<p class="admin-error">' + esc(error instanceof Error ? error.message : 'تعذر تحميل حالة التكاملات.') + '</p>';
            googleSummary.innerHTML = message;
            kashierSummary.innerHTML = message;
        }),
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
