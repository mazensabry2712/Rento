<template>
    <main class="login-page">
        <section class="login-card">
            <div class="login-brand">
                <div class="brand-mark">S</div>
                <div><p class="brand-name">SMS Ark</p><p class="brand-caption">إدارة المنصة</p></div>
            </div>

            <div class="login-heading">
                <p class="eyebrow">ADMINISTRATOR ACCESS</p>
                <h1>مرحبًا بعودتك</h1>
                <p>سجّل الدخول لإدارة المنصة ومتابعة عملياتها.</p>
            </div>

            <form class="login-form" @submit.prevent="submit">
                <label for="email">البريد الإلكتروني</label>
                <input id="email" v-model.trim="email" type="email" autocomplete="username"
                    placeholder="admin@example.com" required :disabled="loading">
                <label for="password">كلمة المرور</label>
                <input id="password" v-model="password" type="password" autocomplete="current-password"
                    placeholder="أدخل كلمة المرور" required :disabled="loading">
                <label class="remember-row">
                    <input v-model="remember" type="checkbox" :disabled="loading">
                    <span>تذكرني على هذا الجهاز</span>
                </label>
                <p v-if="error" class="form-error" role="alert">{{ error }}</p>
                <button class="button button-primary login-submit" type="submit" :disabled="loading">
                    {{ loading ? 'جارٍ تسجيل الدخول...' : 'تسجيل الدخول' }} <span aria-hidden="true">←</span>
                </button>
            </form>

            <p class="login-footnote">هذه المساحة مخصصة لمشرفي SMS Ark المعتمدين فقط.</p>
        </section>
        <aside class="login-aside">
            <div class="aside-content">
                <span class="aside-kicker">SMS ARK CONTROL CENTER</span>
                <h2>إدارة أوضح.<br>قرارات أسرع.</h2>
                <p>تابع المستخدمين والعقارات والحجوزات وطلبات المراجعة من مساحة عمل واحدة.</p>
                <div class="aside-footer"><span class="aside-line"></span><span>إدارة منصة SMS Ark</span></div>
            </div>
        </aside>
    </main>
</template>

<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';

const router = useRouter();
const email = ref('');
const password = ref('');
const remember = ref(true);
const loading = ref(false);
const error = ref('');

async function submit(): Promise<void> {
    if (loading.value) return;

    loading.value = true;
    error.value = '';

    try {
        const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        const response = await fetch('/admin/session', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ email: email.value, password: password.value, remember: remember.value }),
        });

        const payload = await response.json() as { message?: string; errors?: Record<string, string[]> };

        if (!response.ok) {
            error.value = payload.errors?.email?.[0] ?? payload.message ?? 'تعذر تسجيل الدخول. راجع البيانات وحاول مرة أخرى.';
            return;
        }

        await router.push('/admin');
    } catch {
        error.value = 'تعذر الاتصال بالخادم. تحقق من اتصالك وحاول مرة أخرى.';
    } finally {
        loading.value = false;
    }
}
</script>
