import { renderAdminLayout } from '../layout';
import { appPath, escapeHtml } from '../utils';

interface AdminModule {
    title: string;
    description: string;
    symbol: string;
}

const modules: Record<string, AdminModule> = {
    users: {
        title: 'إدارة المستخدمين',
        description: 'اعتماد الحسابات ومراجعة حالتها وإدارة صلاحيات الوصول.',
        symbol: '◎',
    },
    properties: {
        title: 'إدارة العقارات',
        description: 'مراجعة العقارات والصور وحالة النشر والتوافر.',
        symbol: '⌂',
    },
    bookings: {
        title: 'إدارة الحجوزات',
        description: 'متابعة طلبات الحجز وحالاتها.',
        symbol: '▦',
    },
    'student-documents': {
        title: 'مراجعة الطلاب',
        description: 'مراجعة مستندات إثبات الطالب وحالة التحقق.',
        symbol: '▤',
    },
    reports: {
        title: 'إدارة البلاغات',
        description: 'مراجعة البلاغات ومتابعة قرارات الإدارة.',
        symbol: '⚑',
    },
    amenities: {
        title: 'إدارة المرافق',
        description: 'إدارة قائمة المرافق المتاحة في العقارات.',
        symbol: '☷',
    },
};

export function renderModulePage(root: HTMLElement, path: string): void {
    const section = path.split('/').filter(Boolean)[1] ?? '';
    const module = modules[section] ?? {
        title: 'القسم غير موجود',
        description: 'القسم المطلوب غير متاح.',
        symbol: '—',
    };

    const content = '<div class="module-heading"><div><p class="eyebrow">إدارة المنصة</p>'
        + '<h2>' + escapeHtml(module.title) + '</h2>'
        + '<p class="section-description">' + escapeHtml(module.description) + '</p></div>'
        + '<a href="' + appPath('/admin') + '" class="button button-secondary">العودة إلى الرئيسية</a></div>'
        + '<section class="module-stage panel" aria-labelledby="module-stage-title">'
        + '<div class="module-stage-art"><span>' + escapeHtml(module.symbol) + '</span></div>'
        + '<span class="status-badge status-pending module-stage-status">قيد التجهيز</span>'
        + '<h3 id="module-stage-title">نعمل على تجهيز هذا القسم</h3>'
        + '<p>سيتم ربط الشاشة ببيانات SMS Ark الفعلية وإجراءات الإدارة المعتمدة. لا نعرض بيانات تجريبية أو إجراءات غير متصلة بالنظام.</p>'
        + '<div class="module-stage-details"><span><i></i>واجهة القسم</span>'
        + '<span><i></i>البحث والتصفية</span><span><i></i>إجراءات الإدارة</span></div>'
        + '<a href="' + appPath('/admin') + '" class="button button-primary">العودة إلى لوحة التحكم</a></section>';

    renderAdminLayout(root, module.title, content);
}
