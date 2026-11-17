import { renderAdminLayout } from '../layout';
import { adminApiRequest, escapeHtml } from '../utils';

interface ContactSettings {
    whatsapp: string | null;
    whatsapp_value: string | null;
    tiktok: string | null;
    facebook: string | null;
    instagram: string | null;
    email: string | null;
    updated_at?: string | null;
    updated_by_admin_id?: number | null;
}

interface ContactEnvelope {
    success: boolean;
    message?: string;
    data: { contact: ContactSettings };
}

function esc(value: unknown): string {
    return escapeHtml(value ?? '');
}

function previewLink(label: string, value: string | null, href: string | null): string {
    if (!value || !href) return '<div class="contact-preview-item"><span>' + esc(label) + '</span><strong>غير مضاف</strong></div>';

    return '<div class="contact-preview-item"><span>' + esc(label) + '</span>'
        + '<a href="' + esc(href) + '" target="_blank" rel="noopener noreferrer">' + esc(value) + '</a></div>';
}

function showNotice(root: HTMLElement, message: string, bad = false): void {
    const notice = root.querySelector<HTMLElement>('#contact-settings-notice');
    if (!notice) return;
    notice.textContent = message;
    notice.classList.toggle('bad', bad);
    notice.hidden = false;
}

export function renderContactSettingsPage(root: HTMLElement): void {
    renderAdminLayout(root, 'بيانات التواصل العامة',
        '<div class="admin-page-heading"><div><p class="admin-eyebrow">إعدادات التطبيق</p>'
        + '<p class="admin-description">إدارة قنوات التواصل التي تظهر للمستخدمين في تطبيق RENTO وصفحات الدعم.</p></div>'
        + '<button type="button" class="admin-button" data-reload-contact-settings>إعادة تحميل</button></div>'
        + '<div id="contact-settings-notice" class="admin-toast" role="status" hidden></div>'
        + '<div class="contact-settings-layout"><section class="admin-card contact-settings-card">'
        + '<div class="contact-settings-heading"><div><h2>قنوات التواصل</h2>'
        + '<p class="admin-muted">اكتب رقم WhatsApp أو رابط HTTPS، ويمكن ترك أي حقل فارغًا لإخفاء القناة من الإعدادات العامة.</p></div></div>'
        + '<form id="contact-settings-form" class="contact-settings-form">'
        + '<label>WhatsApp (رقم مصري أو رابط HTTPS)<input class="admin-input" name="whatsapp" type="text" maxlength="255" dir="ltr" placeholder="+2010XXXXXXXX"></label>'
        + '<label>البريد الإلكتروني للدعم<input class="admin-input" name="email" type="email" maxlength="191" dir="ltr" placeholder="support@example.com"></label>'
        + '<label>Facebook<input class="admin-input" name="facebook" type="url" maxlength="255" dir="ltr" placeholder="https://www.facebook.com/..."></label>'
        + '<label>Instagram<input class="admin-input" name="instagram" type="url" maxlength="255" dir="ltr" placeholder="https://www.instagram.com/..."></label>'
        + '<label>TikTok<input class="admin-input" name="tiktok" type="url" maxlength="255" dir="ltr" placeholder="https://www.tiktok.com/@..."></label>'
        + '<div class="contact-settings-actions"><span class="admin-muted">تُحفظ القيم في قاعدة البيانات وتظهر عبر GET /api/v1/contact.</span>'
        + '<button type="submit" class="admin-button admin-button-primary">حفظ بيانات التواصل</button></div></form></section>'
        + '<aside class="admin-card contact-settings-preview"><h2>المعاينة العامة</h2>'
        + '<p class="admin-muted">هذه هي الروابط والقنوات التي يعيدها الـAPI العام بعد حفظ الإعدادات.</p>'
        + '<div id="contact-settings-preview" class="contact-preview-list"><div class="admin-loading">جارٍ تحميل المعاينة...</div></div>'
        + '<div id="contact-settings-meta" class="admin-note" hidden></div></aside></div>');

    const form = root.querySelector<HTMLFormElement>('#contact-settings-form');
    const preview = root.querySelector<HTMLElement>('#contact-settings-preview');
    const metadata = root.querySelector<HTMLElement>('#contact-settings-meta');
    const submit = form?.querySelector<HTMLButtonElement>('button[type="submit"]');
    if (!form || !preview || !metadata || !submit) return;

    const setField = (name: string, value: string | null | undefined): void => {
        const field = form.elements.namedItem(name);
        if (field instanceof HTMLInputElement) field.value = value ?? '';
    };

    const renderContact = (contact: ContactSettings): void => {
        setField('whatsapp', contact.whatsapp_value);
        setField('email', contact.email);
        setField('facebook', contact.facebook);
        setField('instagram', contact.instagram);
        setField('tiktok', contact.tiktok);

        const emailHref = contact.email ? 'mailto:' + contact.email : null;
        preview.innerHTML = [
            previewLink('WhatsApp', contact.whatsapp_value, contact.whatsapp),
            previewLink('البريد الإلكتروني', contact.email, emailHref),
            previewLink('Facebook', contact.facebook, contact.facebook),
            previewLink('Instagram', contact.instagram, contact.instagram),
            previewLink('TikTok', contact.tiktok, contact.tiktok),
        ].join('');

        if (contact.updated_at || contact.updated_by_admin_id) {
            const updated = contact.updated_at
                ? new Intl.DateTimeFormat('ar-EG', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(contact.updated_at))
                : '—';
            metadata.textContent = 'آخر تحديث: ' + updated
                + (contact.updated_by_admin_id ? ' · بواسطة المشرف #' + contact.updated_by_admin_id : '');
            metadata.hidden = false;
        } else {
            metadata.hidden = true;
        }
    };

    const load = async (): Promise<void> => {
        preview.innerHTML = '<div class="admin-loading">جارٍ تحميل بيانات التواصل...</div>';
        try {
            const response = await adminApiRequest<ContactEnvelope>('/api/v1/admin/contact-settings');
            renderContact(response.data.contact);
        } catch (error) {
            preview.innerHTML = '<p class="admin-error">' + esc(error instanceof Error ? error.message : 'تعذر تحميل بيانات التواصل.') + '</p>';
            showNotice(root, error instanceof Error ? error.message : 'تعذر تحميل بيانات التواصل.', true);
        }
    };

    form.addEventListener('submit', event => {
        event.preventDefault();
        const values = new FormData(form);
        const nullable = (key: string): string | null => {
            const value = String(values.get(key) ?? '').trim();
            return value === '' ? null : value;
        };

        const payload = {
            whatsapp: nullable('whatsapp'),
            email: nullable('email'),
            facebook: nullable('facebook'),
            instagram: nullable('instagram'),
            tiktok: nullable('tiktok'),
        };

        submit.disabled = true;
        submit.textContent = 'جارٍ الحفظ...';
        void adminApiRequest<ContactEnvelope>('/api/v1/admin/contact-settings', {
            method: 'PUT',
            body: JSON.stringify(payload),
        }).then(response => {
            renderContact(response.data.contact);
            showNotice(root, 'تم حفظ بيانات التواصل العامة بنجاح.');
        }).catch(error => {
            showNotice(root, error instanceof Error ? error.message : 'تعذر حفظ بيانات التواصل.', true);
        }).finally(() => {
            submit.disabled = false;
            submit.textContent = 'حفظ بيانات التواصل';
        });
    });

    root.querySelector<HTMLButtonElement>('[data-reload-contact-settings]')?.addEventListener('click', () => void load());
    void load();
}
