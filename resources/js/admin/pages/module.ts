import { renderAdminLayout } from '../layout';
import { escapeHtml } from '../utils';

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

    const content = '<div class="module-heading"><p class="eyebrow">إدارة المنصة</p>'
        + '<h2>' + escapeHtml(module.title) + '</h2>'
        + '<p class="section-description">' + escapeHtml(module.description) + '</p></div>'
        + '<section class="module-placeholder panel"><div class="placeholder-symbol">'
        + escapeHtml(module.symbol) + '</div><h3>' + escapeHtml(module.title) + '</h3>'
        + '<p>تم تجهيز مسار هذا القسم داخل لوحة الإدارة. سيتم ربط عمليات العرض والبحث والتعديل والمراجعة به على مراحل، باستخدام بيانات النظام الحالية.</p>'
        + '<a href="/admin" class="button button-primary">العودة إلى الرئيسية</a></section>';

    renderAdminLayout(root, module.title, content);
}
