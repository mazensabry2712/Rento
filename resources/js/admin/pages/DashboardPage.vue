<template>
    <AdminLayout title="نظرة عامة">
        <div class="welcome-row">
            <div><p class="eyebrow">نظرة عامة</p><h2>مرحبًا بك في إدارة SMS Ark</h2><p class="section-description">إليك ملخص حالة المنصة وآخر العمليات المسجلة.</p></div>
            <button class="button button-secondary" type="button" :disabled="loading" @click="loadOverview"><span aria-hidden="true">↻</span> تحديث البيانات</button>
        </div>

        <div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>
        <div v-if="loading && !overview" class="loading-panel">جارٍ تحميل إحصائيات المنصة...</div>

        <template v-if="overview">
            <section class="stats-grid" aria-label="إحصائيات المنصة">
                <article v-for="card in statCards" :key="card.key" class="stat-card">
                    <div class="stat-card-top"><span class="stat-label">{{ card.label }}</span><span class="stat-symbol" :class="card.tone">{{ card.symbol }}</span></div>
                    <strong class="stat-value">{{ formatNumber(overview.stats[card.key]) }}</strong>
                    <span class="stat-note">{{ card.note(overview.stats) }}</span>
                </article>
            </section>

            <section class="dashboard-grid">
                <article class="panel">
                    <div class="panel-heading"><div><h3>العقارات المضافة حديثًا</h3><p>أحدث العقارات المسجلة في المنصة</p></div><RouterLink to="/admin/properties" class="text-link">عرض العقارات</RouterLink></div>
                    <div v-if="overview.recent_properties.length" class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>العقار</th><th>المالك</th><th>السعر الشهري</th><th>الحالة</th></tr></thead>
                            <tbody>
                                <tr v-for="property in overview.recent_properties" :key="property.id">
                                    <td><strong class="table-primary">{{ property.title }}</strong><span class="table-secondary">{{ property.district }}</span></td>
                                    <td>{{ property.owner_name ?? '—' }}</td><td>{{ formatCurrency(property.monthly_price) }}</td>
                                    <td><span class="status-badge" :class="statusClass(property.status)">{{ propertyStatus(property.status) }}</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="empty-state">لا توجد عقارات مسجلة حتى الآن.</div>
                </article>

                <article class="panel">
                    <div class="panel-heading"><div><h3>آخر طلبات الحجز</h3><p>أحدث طلبات الطلاب والمستأجرين</p></div><RouterLink to="/admin/bookings" class="text-link">عرض الحجوزات</RouterLink></div>
                    <div v-if="overview.recent_bookings.length" class="booking-list">
                        <div v-for="booking in overview.recent_bookings" :key="booking.id" class="booking-row">
                            <div class="booking-avatar">{{ (booking.tenant_name ?? 'م').charAt(0) }}</div>
                            <div class="booking-copy"><strong>{{ booking.tenant_name ?? 'مستخدم' }}</strong><span>{{ booking.property_title ?? 'عقار غير متاح' }}</span></div>
                            <span class="status-badge" :class="statusClass(booking.status)">{{ bookingStatus(booking.status) }}</span>
                        </div>
                    </div>
                    <div v-else class="empty-state">لا توجد طلبات حجز حتى الآن.</div>
                </article>
            </section>

            <section class="attention-grid">
                <RouterLink to="/admin/users" class="attention-card"><span class="attention-icon pending-icon">◷</span><span class="attention-copy"><strong>{{ formatNumber(overview.stats.pending_users) }} حساب</strong><small>في انتظار اعتماد الإدارة</small></span><span class="attention-arrow">←</span></RouterLink>
                <RouterLink to="/admin/properties" class="attention-card"><span class="attention-icon pending-icon">⌂</span><span class="attention-copy"><strong>{{ formatNumber(overview.stats.pending_properties) }} عقار</strong><small>في انتظار مراجعة العقارات</small></span><span class="attention-arrow">←</span></RouterLink>
                <RouterLink to="/admin/student-documents" class="attention-card"><span class="attention-icon pending-icon">▤</span><span class="attention-copy"><strong>{{ formatNumber(overview.stats.pending_documents) }} مستند</strong><small>في انتظار مراجعة إثبات الطالب</small></span><span class="attention-arrow">←</span></RouterLink>
                <RouterLink to="/admin/reports" class="attention-card"><span class="attention-icon danger-icon">⚑</span><span class="attention-copy"><strong>{{ formatNumber(overview.stats.open_reports) }} بلاغ</strong><small>مفتوح أو قيد المراجعة</small></span><span class="attention-arrow">←</span></RouterLink>
            </section>
            <p class="last-updated">آخر تحديث: {{ formatDate(overview.generated_at) }}</p>
        </template>
    </AdminLayout>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import AdminLayout from '../layouts/AdminLayout.vue';

type StatKey = 'users' | 'pending_users' | 'approved_users' | 'blocked_users' | 'properties'
    | 'pending_properties' | 'approved_properties' | 'rented_properties' | 'bookings'
    | 'pending_bookings' | 'approved_bookings' | 'pending_documents' | 'open_reports';

interface PropertyRow { id: number; title: string; district: string; monthly_price: string | number; status: string; owner_name: string | null; created_at: string | null; }
interface BookingRow { id: number; status: string; tenant_name: string | null; property_title: string | null; created_at: string | null; }
interface Overview { stats: Record<StatKey, number>; recent_properties: PropertyRow[]; recent_bookings: BookingRow[]; generated_at: string; }

const overview = ref<Overview | null>(null);
const loading = ref(false);
const error = ref('');

const statCards = computed(() => [
    { key: 'users' as const, label: 'إجمالي المستخدمين', symbol: '◎', tone: 'tone-neutral', note: (s: Overview['stats']) => formatNumber(s.pending_users) + ' حساب بانتظار الموافقة' },
    { key: 'properties' as const, label: 'إجمالي العقارات', symbol: '⌂', tone: 'tone-neutral', note: (s: Overview['stats']) => formatNumber(s.pending_properties) + ' عقار قيد المراجعة' },
    { key: 'bookings' as const, label: 'طلبات الحجز', symbol: '▦', tone: 'tone-neutral', note: (s: Overview['stats']) => formatNumber(s.pending_bookings) + ' طلب قيد الانتظار' },
    { key: 'approved_properties' as const, label: 'العقارات المعتمدة', symbol: '✓', tone: 'tone-success', note: (s: Overview['stats']) => formatNumber(s.rented_properties) + ' عقار مؤجر' },
]);

onMounted(loadOverview);

async function loadOverview(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const response = await fetch('/admin/data/overview', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        const payload = await response.json() as { success?: boolean; message?: string; data?: Overview };
        if (!response.ok || !payload.data) throw new Error(payload.message ?? 'تعذر تحميل بيانات لوحة الإدارة.');
        overview.value = payload.data;
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'حدث خطأ غير متوقع.';
    } finally {
        loading.value = false;
    }
}

function formatNumber(value: number): string {
    return new Intl.NumberFormat('ar-EG').format(value ?? 0);
}
function formatCurrency(value: string | number): string {
    return new Intl.NumberFormat('ar-EG').format(Number(value)) + ' ج.م';
}
function formatDate(value: string | null): string {
    if (!value) return '—';
    return new Intl.DateTimeFormat('ar-EG', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
}
function statusClass(status: string): string {
    if (['approved', 'available'].includes(status)) return 'status-success';
    if (status === 'pending') return 'status-pending';
    if (['cancelled', 'rejected', 'blocked'].includes(status)) return 'status-danger';
    return 'status-neutral';
}
function propertyStatus(status: string): string {
    return ({ approved: 'معتمد', pending: 'قيد المراجعة', cancelled: 'ملغي' } as Record<string, string>)[status] ?? status;
}
function bookingStatus(status: string): string {
    return ({ pending: 'قيد الانتظار', approved: 'مقبول', rejected: 'مرفوض', cancelled: 'ملغي' } as Record<string, string>)[status] ?? status;
}
</script>
