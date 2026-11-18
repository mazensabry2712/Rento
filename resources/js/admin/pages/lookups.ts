import { renderAdminLayout } from '../layout';
import { adminApiRequest, escapeHtml } from '../utils';

type LookupItem = { value: string; label: string };
type CollegeItem = LookupItem & { university: string };
type LookupBundle = {
    governorates: LookupItem[];
    universities: LookupItem[];
    colleges: CollegeItem[];
    religions: LookupItem[];
};

function esc(value: unknown): string {
    return escapeHtml(value ?? '—');
}

export function renderLookupManagementPage(root: HTMLElement): void {
    renderAdminLayout(root, 'إدارة القوائم الأساسية',
        '<div class="admin-page-heading"><div><p class="admin-eyebrow">إعدادات التطبيق</p>'
        + '<p class="admin-description">إضافة المحافظات والجامعات والكليات والديانات التي تظهر في نماذج التطبيق والملفات الشخصية.</p></div>'
        + '<button type="button" class="admin-button" data-refresh-lookups>تحديث القوائم</button></div>'
        + '<div id="lookup-notice" class="admin-toast" role="status" hidden></div>'
        + '<section class="admin-card"><h2 class="admin-subheading">إضافة عنصر جديد</h2>'
        + '<form id="managed-lookup-form" class="admin-form">'
        + '<label>نوع القائمة<select class="admin-select" name="type">'
        + '<option value="governorate">محافظة</option><option value="university">جامعة</option><option value="college">كلية</option><option value="religion">ديانة</option>'
        + '</select></label>'
        + '<label>القيمة المستخدمة في النظام<input class="admin-input" name="value" maxlength="191" required placeholder="مثال: New Damietta"></label>'
        + '<label id="lookup-label-row">الاسم الظاهر للمستخدم<input class="admin-input" name="label" maxlength="191" required placeholder="اسم المحافظة بالعربية"></label>'
        + '<label id="lookup-university-row" hidden>الجامعة التابعة لها الكلية<select class="admin-select" name="university" disabled></select></label>'
        + '<p class="admin-note" id="lookup-help">اكتب قيمة ثابتة باللغة الإنجليزية، ثم الاسم العربي الذي سيظهر للمستخدمين.</p>'
        + '<button type="submit" class="admin-button admin-button-primary">إضافة إلى القوائم</button>'
        + '</form></section>'
        + '<section class="admin-card"><div id="managed-lookups-list" class="admin-loading">جارٍ تحميل القوائم...</div></section>');

    const form = root.querySelector<HTMLFormElement>('#managed-lookup-form');
    const list = root.querySelector<HTMLElement>('#managed-lookups-list');
    const notice = root.querySelector<HTMLElement>('#lookup-notice');
    const typeSelect = form?.elements.namedItem('type');
    const valueInput = form?.elements.namedItem('value');
    const labelRow = root.querySelector<HTMLElement>('#lookup-label-row');
    const universityRow = root.querySelector<HTMLElement>('#lookup-university-row');
    const help = root.querySelector<HTMLElement>('#lookup-help');

    if (!form || !list || !notice || !(typeSelect instanceof HTMLSelectElement)
        || !(valueInput instanceof HTMLInputElement) || !labelRow || !universityRow || !help) return;

    let bundle: LookupBundle = { governorates: [], universities: [], colleges: [], religions: [] };
    let loading = false;

    const showNotice = (message: string, bad = false): void => {
        notice.textContent = message;
        notice.classList.toggle('bad', bad);
        notice.hidden = false;
    };

    const renderType = (): void => {
        const type = typeSelect.value;
        const labelInput = form.elements.namedItem('label');
        const universitySelect = form.elements.namedItem('university');

        labelRow.hidden = type !== 'governorate' && type !== 'religion';
        if (labelInput instanceof HTMLInputElement) {
            labelInput.required = type === 'governorate' || type === 'religion';
            labelInput.placeholder = type === 'religion' ? 'الاسم الظاهر للديانة' : 'اسم المحافظة بالعربية';
        }
        universityRow.hidden = type !== 'college';

        if (universitySelect instanceof HTMLSelectElement) {
            universitySelect.innerHTML = '<option value="">اختر الجامعة</option>'
                + bundle.universities.map(item => '<option value="' + esc(item.value) + '">' + esc(item.label) + '</option>').join('');
            universitySelect.disabled = type !== 'college' || bundle.universities.length === 0;
            universitySelect.required = type === 'college';
        }

        if (type === 'governorate') {
            valueInput.placeholder = 'مثال: New Damietta';
            help.textContent = 'اكتب قيمة ثابتة باللغة الإنجليزية، ثم الاسم العربي الذي سيظهر للمستخدمين.';
        } else if (type === 'religion') {
            valueInput.placeholder = 'مثال: muslim';
            help.textContent = 'اكتب قيمة ثابتة للديانة، ثم الاسم العربي الذي سيظهر للمستخدم في البروفايل.';
        } else if (type === 'university') {
            valueInput.placeholder = 'مثال: جامعة المنصورة';
            help.textContent = 'اسم الجامعة سيُستخدم كقيمة واسم ظاهر في نماذج الطلاب.';
        } else {
            valueInput.placeholder = 'مثال: كلية الحاسبات والمعلومات';
            help.textContent = bundle.universities.length
                ? 'اختر الجامعة أولًا، ثم اكتب اسم الكلية.'
                : 'أضف جامعة أولًا حتى تتمكن من ربط الكلية بها.';
        }
    };

    const table = (title: string, headers: string[], rows: string[], empty: string): string => {
        return '<section class="admin-dialog-section"><h3 class="admin-subheading">' + esc(title) + ' (' + rows.length + ')</h3>'
            + (rows.length
                ? '<div class="admin-table-wrap"><table class="admin-table"><thead><tr>'
                    + headers.map(header => '<th>' + esc(header) + '</th>').join('')
                    + '</tr></thead><tbody>' + rows.join('') + '</tbody></table></div>'
                : '<p class="admin-muted">' + esc(empty) + '</p>')
            + '</section>';
    };

    const renderLists = (): void => {
        const governorates = bundle.governorates.map(item => '<tr><td>' + esc(item.label) + '</td><td dir="ltr">' + esc(item.value) + '</td></tr>');
        const universities = bundle.universities.map(item => '<tr><td>' + esc(item.label) + '</td><td dir="ltr">' + esc(item.value) + '</td></tr>');
        const colleges = bundle.colleges.map(item => '<tr><td>' + esc(item.label) + '</td><td>' + esc(item.university) + '</td></tr>');
        const religions = bundle.religions.map(item => '<tr><td>' + esc(item.label) + '</td><td dir="ltr">' + esc(item.value) + '</td></tr>');

        list.innerHTML = table('المحافظات', ['الاسم الظاهر', 'القيمة بالنظام'], governorates, 'لا توجد محافظات.')
            + table('الجامعات', ['اسم الجامعة', 'القيمة'], universities, 'لا توجد جامعات.')
            + table('الكليات', ['اسم الكلية', 'الجامعة'], colleges, 'لا توجد كليات.')
            + table('الديانات', ['الاسم الظاهر', 'القيمة بالنظام'], religions, 'لم تضف الإدارة أي ديانات بعد.');
    };

    const load = async (): Promise<void> => {
        if (loading) return;
        loading = true;
        list.innerHTML = '<div class="admin-loading">جارٍ تحميل القوائم...</div>';

        try {
            const response = await adminApiRequest<{ success: boolean; data: LookupBundle }>('/api/v1/admin/lookups');
            bundle = response.data;
            renderLists();
            renderType();
        } catch (error) {
            list.innerHTML = '<div class="admin-empty admin-error">'
                + esc(error instanceof Error ? error.message : 'تعذر تحميل القوائم.') + '</div>';
        } finally {
            loading = false;
        }
    };

    typeSelect.addEventListener('change', renderType);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const value = valueInput.value.trim();
        const type = typeSelect.value;
        const labelField = form.elements.namedItem('label');
        const universityField = form.elements.namedItem('university');
        const label = labelField instanceof HTMLInputElement ? labelField.value.trim() : '';
        const university = universityField instanceof HTMLSelectElement ? universityField.value : '';
        const button = form.querySelector<HTMLButtonElement>('button[type="submit"]');

        if (value.length < 2) {
            showNotice('القيمة يجب ألا تقل عن حرفين.', true);
            valueInput.focus();
            return;
        }
        if (type === 'governorate' && label.length < 2) {
            showNotice('اكتب الاسم الظاهر للمحافظة.', true);
            return;
        }
        if (type === 'college' && !university) {
            showNotice('اختر الجامعة التابعة لها الكلية.', true);
            return;
        }

        if (button) button.disabled = true;
        try {
            await adminApiRequest('/api/v1/admin/lookups', {
                method: 'POST',
                body: JSON.stringify({
                    type,
                    value,
                    label: type === 'governorate' || type === 'religion' ? label : value,
                    ...(type === 'college' ? { university } : {}),
                }),
            });
            form.reset();
            renderType();
            showNotice('تمت إضافة العنصر، وأصبح متاحًا في القوائم داخل التطبيق.');
            await load();
        } catch (error) {
            showNotice(error instanceof Error ? error.message : 'تعذرت إضافة العنصر.', true);
        } finally {
            if (button) button.disabled = false;
        }
    });

    root.querySelector<HTMLButtonElement>('[data-refresh-lookups]')?.addEventListener('click', () => void load());
    renderType();
    void load();
}
