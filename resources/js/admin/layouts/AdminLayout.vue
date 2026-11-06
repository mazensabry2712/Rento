<template>
    <div class="admin-shell">
        <aside class="sidebar" :class="{ 'sidebar-open': mobileMenuOpen }">
            <div class="sidebar-brand">
                <div class="brand-mark brand-mark-light">S</div>
                <div class="sidebar-brand-copy"><strong>SMS Ark</strong><span>لوحة الإدارة</span></div>
                <button class="mobile-close" type="button" aria-label="إغلاق القائمة" @click="mobileMenuOpen = false">×</button>
            </div>

            <div class="sidebar-section-label">القائمة الرئيسية</div>
            <nav class="sidebar-nav" aria-label="التنقل الرئيسي">
                <RouterLink v-for="item in navigation" :key="item.path" :to="item.path"
                    class="nav-link" :class="{ 'nav-link-active': isActive(item.path) }"
                    @click="mobileMenuOpen = false">
                    <span class="nav-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                            <path v-if="item.icon === 'dashboard'" d="M3 3h7v7H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 14h7v7H3z" />
                            <path v-else-if="item.icon === 'users'" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM20 8v6m3-3h-6" />
                            <path v-else-if="item.icon === 'home'" d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z" />
                            <path v-else-if="item.icon === 'calendar'" d="M7 2v4m10-4v4M3 9h18M5 4h14a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z" />
                            <path v-else-if="item.icon === 'file'" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8" />
                            <path v-else-if="item.icon === 'flag'" d="M5 21V5m0 0c5-4 9 4 14 0v11c-5 4-9-4-14 0" />
                            <path v-else d="M4 7h16M4 12h16M4 17h16M2 7h.01M2 12h.01M2 17h.01" />
                        </svg>
                    </span>
                    <span>{{ item.label }}</span>
                </RouterLink>
            </nav>

            <div class="sidebar-bottom">
                <div class="sidebar-user">
                    <div class="user-avatar">{{ initials }}</div>
                    <div class="sidebar-user-copy"><strong>{{ user?.full_name ?? 'مشرف SMS Ark' }}</strong><span>مدير النظام</span></div>
                </div>
                <button class="logout-button" type="button" :disabled="loggingOut" @click="logout">
                    <span aria-hidden="true">↪</span>{{ loggingOut ? 'جارٍ الخروج...' : 'تسجيل الخروج' }}
                </button>
            </div>
        </aside>

        <div v-if="mobileMenuOpen" class="sidebar-scrim" @click="mobileMenuOpen = false"></div>

        <main class="main-panel">
            <header class="topbar">
                <div class="topbar-leading">
                    <button class="mobile-menu-button" type="button" aria-label="فتح القائمة" @click="mobileMenuOpen = true">☰</button>
                    <div><p class="topbar-overline">SMS ARK / ADMIN</p><h1>{{ title }}</h1></div>
                </div>
                <div class="topbar-actions"><span class="system-status"><i></i> النظام يعمل</span><div class="topbar-avatar">{{ initials }}</div></div>
            </header>
            <section class="page-content"><slot /></section>
            <footer class="admin-footer"><span>SMS Ark</span><span>لوحة إدارة المنصة</span></footer>
        </main>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';

interface AdminUser { id: number; full_name: string; email: string; role: string; }
defineProps<{ title: string }>();

const route = useRoute();
const router = useRouter();
const user = ref<AdminUser | null>(null);
const mobileMenuOpen = ref(false);
const loggingOut = ref(false);
const navigation = [
    { label: 'الرئيسية', path: '/admin', icon: 'dashboard' },
    { label: 'المستخدمون', path: '/admin/users', icon: 'users' },
    { label: 'العقارات', path: '/admin/properties', icon: 'home' },
    { label: 'الحجوزات', path: '/admin/bookings', icon: 'calendar' },
    { label: 'مراجعة الطلاب', path: '/admin/student-documents', icon: 'file' },
    { label: 'البلاغات', path: '/admin/reports', icon: 'flag' },
    { label: 'المرافق', path: '/admin/amenities', icon: 'list' },
];

const initials = computed(() => {
    const name = user.value?.full_name?.trim() ?? 'SMS';
    return name.split(/\s+/).slice(0, 2).map((part) => part.charAt(0)).join('');
});

function isActive(path: string): boolean {
    return path === '/admin'
        ? route.path === '/admin' || route.path === '/admin/'
        : route.path.startsWith(path);
}

onMounted(async () => {
    try {
        const response = await fetch('/admin/session/me', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (response.ok) {
            const payload = await response.json() as { data: { user: AdminUser } };
            user.value = payload.data.user;
        }
    } catch {
        // Laravel web middleware remains the authority for this session.
    }
});

async function logout(): Promise<void> {
    if (loggingOut.value) return;
    loggingOut.value = true;

    try {
        const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        await fetch('/admin/session/logout', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
        });
    } finally {
        loggingOut.value = false;
        await router.push('/admin/login');
    }
}
</script>
