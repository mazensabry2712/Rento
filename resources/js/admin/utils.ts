export interface ApiEnvelope<T> {
    success: boolean;
    message?: string;
    data: T;
}

export interface ApiErrorPayload {
    message?: string;
    errors?: Record<string, string[]>;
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

    const response = await fetch(url, {
        ...options,
        credentials: 'same-origin',
        headers,
    });

    const payload = await response.json().catch(() => null) as (ApiErrorPayload & T) | null;

    if (!response.ok) {
        const validationMessage = payload?.errors
            ? Object.values(payload.errors).flat()[0]
            : undefined;
        const message = validationMessage
            ?? payload?.message
            ?? 'حدث خطأ أثناء تنفيذ الطلب. حاول مرة أخرى.';

        throw new HttpError(message, response.status, payload);
    }

    if (payload === null) {
        throw new HttpError('استجابة الخادم غير صالحة.', response.status);
    }

    return payload as T;
}

export function csrfToken(): string {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

export function escapeHtml(value: unknown): string {
    const entities: Record<string, string> = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    };

    return String(value ?? '').replace(/[&<>"']/g, (character) => entities[character] ?? character);
}

export function getInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean).slice(0, 2);
    return parts.map((part) => part.charAt(0)).join('') || 'م';
}
