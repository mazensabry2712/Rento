export interface ApiEnvelope<T> {
    success: boolean;
    message?: string;
    data: T;
}

export interface ApiErrorPayload {
    message?: string;
    errors?: Record<string, string[]>;
}

/**
 * Resolves the application's mount prefix from the current admin URL.
 * Supports root deployments (/admin) and public-folder URLs (/public/admin).
 */
export function appBasePath(): string {
    const pathname = window.location.pathname.replace(/\/+$/, '') || '/';
    const marker = pathname.lastIndexOf('/admin');

    if (marker >= 0) {
        const suffix = pathname.slice(marker + '/admin'.length);
        if (suffix === '' || suffix.startsWith('/')) {
            return pathname.slice(0, marker).replace(/\/+$/, '');
        }
    }

    const configured = document.querySelector<HTMLMetaElement>('meta[name="app-base-path"]')?.content ?? '';
    return configured.replace(/\/+$/, '');
}

/** Prefixes internal absolute paths without changing external URLs or already-prefixed paths. */
export function appPath(path: string): string {
    if (!path.startsWith('/') || path.startsWith('//')) return path;

    const base = appBasePath();
    if (!base || path === base || path.startsWith(base + '/')) return path;

    return base + path;
}

/** Returns the admin route without the hosting subdirectory prefix. */
export function adminRoutePath(): string {
    const pathname = window.location.pathname.replace(/\/+$/, '') || '/';
    const base = appBasePath();

    return base && pathname.startsWith(base + '/') ? pathname.slice(base.length) : pathname;
}

export class HttpError extends Error {
    constructor(
        message: string,
        public readonly status: number,
        public readonly payload: ApiErrorPayload | null = null,
    ) {
        super(message);
        this.name = 'HttpError';
    }
}

export async function requestJson<T>(url: string, options: RequestInit = {}): Promise<T> {
    const headers = new Headers(options.headers);
    headers.set('Accept', 'application/json');
    const response = await fetch(appPath(url), { ...options, credentials: 'same-origin', headers });
    const payload = await response.json().catch(() => null) as (ApiErrorPayload & T) | null;

    if (!response.ok) {
        const validationMessage = payload?.errors ? Object.values(payload.errors).flat()[0] : undefined;
        throw new HttpError(
            validationMessage ?? payload?.message ?? 'حدث خطأ أثناء تنفيذ الطلب. حاول مرة أخرى.',
            response.status,
            payload,
        );
    }

    if (payload === null) throw new HttpError('استجابة الخادم غير صالحة.', response.status);
    return payload as T;
}

export async function adminApiRequest<T>(path: string, options: RequestInit = {}): Promise<T> {
    const token = sessionStorage.getItem('rento_admin_token');

    if (!token) {
        throw new HttpError('انتهت جلسة لوحة الإدارة. سجّل الدخول مرة أخرى.', 401);
    }

    const headers = new Headers(options.headers);
    headers.set('Accept', 'application/json');
    headers.set('Authorization', 'Bearer ' + token);
    if (options.body && !(options.body instanceof FormData) && !headers.has('Content-Type')) {
        headers.set('Content-Type', 'application/json');
    }

    // Admin API endpoints require the scoped Sanctum bearer token. Do not
    // send the separate web-session cookie: Sanctum checks configured guards
    // before bearer tokens, and a web identity must never shadow this token.
    const response = await fetch(appPath(path), {
        ...options,
        credentials: 'omit',
        headers,
    });

    const payload = await response.json().catch(() => null) as (ApiErrorPayload & T) | null;

    if (response.status === 401) {
        sessionStorage.removeItem('rento_admin_token');
        try {
            await requestJson('/admin/session/logout', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken() },
            });
        } catch {
            // The browser may already have an expired web session.
        }
        window.location.assign(appPath('/admin/login'));
        throw new HttpError('انتهت صلاحية الجلسة. سجّل الدخول مرة أخرى.', 401);
    }

    if (!response.ok) {
        const validationMessage = payload?.errors ? Object.values(payload.errors).flat()[0] : undefined;
        throw new HttpError(
            validationMessage ?? payload?.message ?? 'تعذر تنفيذ الطلب. حاول مرة أخرى.',
            response.status,
            payload,
        );
    }

    if (payload === null) throw new HttpError('استجابة الخادم غير صالحة.', response.status);
    return payload as T;
}

export function csrfToken(): string {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

export function escapeHtml(value: unknown): string {
    const entities: Record<string, string> = {
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    };
    return String(value ?? '').replace(/[&<>"']/g, (character) => entities[character] ?? character);
}

export function getInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean).slice(0, 2);
    return parts.map((part) => part.charAt(0)).join('') || 'م';
}
