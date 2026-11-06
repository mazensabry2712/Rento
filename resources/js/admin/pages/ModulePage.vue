<template>
    <AdminLayout :title="module.title">
        <div class="module-heading"><p class="eyebrow">إدارة المنصة</p><h2>{{ module.title }}</h2><p class="section-description">{{ module.description }}</p></div>
        <section class="module-placeholder panel">
            <div class="placeholder-symbol">{{ module.symbol }}</div>
            <h3>{{ module.title }}</h3>
            <p>تم تجهيز مسار هذا القسم داخل لوحة الإدارة. سيتم ربط عمليات العرض والبحث والتعديل والمراجعة به على مراحل، باستخدام بيانات النظام الحالية.</p>
            <RouterLink to="/admin" class="button button-primary">العودة إلى الرئيسية</RouterLink>
        </section>
    </AdminLayout>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import AdminLayout from '../layouts/AdminLayout.vue';

const route = useRoute();
const modules: Record<string, { title: string; description: string; symbol: string }> = {
    users: { title: 'إدارة المستخدمين', description: 'اعتماد الحسابات ومراجعة حالتها وإدارة صلاحيات الوصول.', symbol: '◎' },
    properties: { title: 'إدارة العقارات', description: 'مراجعة العقارات والصور وحالة النشر والتوافر.', symbol: '⌂' },
    bookings: { title: 'إدارة الحجوزات', description: 'متابعة طلبات الحجز وحالاتها.', symbol: '▦' },
    'student-documents': { title: 'مراجعة الطلاب', description: 'مراجعة مستندات إثبات الطالب وحالة التحقق.', symbol: '▤' },
    reports: { title: 'إدارة البلاغات', description: 'مراجعة البلاغات ومتابعة قرارات الإدارة.', symbol: '⚑' },
    amenities: { title: 'إدارة المرافق', description: 'إدارة قائمة المرافق المتاحة في العقارات.', symbol: '☷' },
};
const module = computed(() => modules[String(route.params.section)] ?? {
    title: 'القسم غير موجود',
    description: 'القسم المطلوب غير متاح.',
    symbol: '—',
});
</script>
