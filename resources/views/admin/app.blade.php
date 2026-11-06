@php
    /*
     * Admin dashboard — a single self-contained Blade page (no build step, no extra backend code).
     *
     * It only talks to endpoints that already exist:
     *   - Session (web guard):  POST admin/session, POST admin/session/logout, GET admin/data/overview
     *   - Bearer token (API):   POST api/v1/auth/login, then /api/v1/admin/users, /properties, /student-documents
     */
    $authUser = auth('web')->user();
    $isAdmin = $authUser !== null
        && $authUser->role === \App\Enums\UserRole::Admin
        && $authUser->status === 'approved';

    $config = [
        'isAdmin' => $isAdmin,
        'user' => $isAdmin ? ['name' => $authUser->full_name, 'email' => $authUser->email] : null,
        'urls' => [
            'home' => url('/admin'),
            'login' => url('/admin/login'),
            'sessionStore' => route('admin.session.store'),
            'sessionLogout' => route('admin.session.destroy'),
            'overview' => route('admin.data.overview'),
            'apiLogin' => route('api.v1.auth.login'),
            'apiLogout' => route('api.v1.auth.logout'),
            'api' => url('/api/v1'),
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#FFFFFF">
    <title>SMS Ark | لوحة الإدارة</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
@verbatim
:root {
    color-scheme: light;
    --canvas: #FFFFFF;
    --subtle: #F6F6F4;
    --input: #F4F4F2;
    --ink: #1A1A1A;
    --secondary: #5E5E5E;
    --tertiary: #6A6A6A;
    --placeholder: #8A8A8A;
    --border: #E6E6E4;
    --divider: #ECECEA;
    --available: #157A45;
    --available-soft: #E7F6EE;
    --danger: #B42318;
    --danger-soft: #FCEBE9;
    --pending: #8A5A12;
    --pending-soft: #F6F1E6;
    --info: #1D4E89;
    --info-soft: #E8F0FA;
    --nav-inactive: #8E8E8E;
    --radius: 12px;
    font-family: 'Cairo', 'Noto Sans Arabic', Tahoma, Arial, sans-serif;
    color: var(--ink);
}
* { box-sizing: border-box; }
html, body { margin: 0; min-height: 100%; background: var(--canvas); }
body { min-width: 320px; font-size: 14px; line-height: 1.6; }
button, input, select, textarea { font: inherit; color: inherit; }
button { cursor: pointer; }
a { color: inherit; text-decoration: none; }
[hidden] { display: none !important; }
:focus-visible { outline: 2px solid var(--ink); outline-offset: 2px; }

/* ---------- Layout ---------- */
.shell { display: flex; min-height: 100vh; }
.sidebar { width: 252px; flex: 0 0 252px; background: var(--ink); color: #fff; display: flex; flex-direction: column; padding: 24px 16px 16px; position: sticky; top: 0; height: 100vh; }
.brand { display: flex; align-items: center; gap: 12px; padding: 0 8px 28px; }
.brand-mark { width: 40px; height: 40px; border-radius: 12px; background: #fff; color: var(--ink); display: grid; place-items: center; font-weight: 800; font-size: 20px; }
.brand strong { display: block; font-size: 16px; line-height: 1.2; }
.brand span { color: var(--nav-inactive); font-size: 11px; }
.nav { display: grid; gap: 4px; }
.nav button { display: flex; align-items: center; gap: 12px; min-height: 44px; padding: 0 12px; border: 0; border-radius: 9px; background: transparent; color: var(--nav-inactive); font-weight: 600; font-size: 13px; text-align: right; width: 100%; }
.nav button:hover { background: rgb(255 255 255 / 7%); color: #fff; }
.nav button[aria-current="page"] { background: rgb(255 255 255 / 13%); color: #fff; }
.nav svg { width: 19px; height: 19px; flex: none; }
.nav .count { margin-right: auto; min-width: 22px; padding: 0 7px; border-radius: 99px; background: #fff; color: var(--ink); font-size: 11px; font-weight: 800; text-align: center; line-height: 20px; }
.nav .count[hidden] { display: none; }
.side-bottom { margin-top: auto; padding-top: 16px; border-top: 1px solid rgb(255 255 255 / 13%); }
.side-user { display: flex; align-items: center; gap: 10px; padding: 0 6px 12px; min-width: 0; }
.avatar { width: 36px; height: 36px; border-radius: 50%; background: var(--subtle); color: var(--ink); display: grid; place-items: center; font-weight: 800; font-size: 12px; flex: none; }
.side-user div { min-width: 0; }
.side-user strong { display: block; font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.side-user span { display: block; color: var(--nav-inactive); font-size: 11px; direction: ltr; text-align: right; overflow: hidden; text-overflow: ellipsis; }
.logout { width: 100%; min-height: 40px; border: 0; border-radius: 8px; background: transparent; color: #D7D7D7; text-align: right; padding: 0 10px; font-size: 12px; display: flex; gap: 9px; align-items: center; }
.logout:hover { background: rgb(255 255 255 / 8%); color: #fff; }
.main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.topbar { min-height: 76px; display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 12px 32px; border-bottom: 1px solid var(--border); background: var(--canvas); position: sticky; top: 0; z-index: 20; }
.topbar h1 { margin: 0; font-size: 19px; font-weight: 800; }
.topbar p { margin: 0; color: var(--placeholder); font-size: 12px; }
.menu-btn { display: none; width: 40px; height: 40px; border: 1px solid var(--border); border-radius: 10px; background: #fff; align-items: center; justify-content: center; }
.content { width: 100%; max-width: 1500px; margin: 0 auto; padding: 28px 32px 40px; }
.scrim { display: none; }

/* ---------- Components ---------- */
.btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; min-height: 38px; padding: 0 16px; border: 1px solid var(--border); border-radius: 9px; background: #fff; font-weight: 700; font-size: 13px; white-space: nowrap; transition: background .15s, border-color .15s; }
.btn:hover { background: var(--subtle); }
.btn:disabled { opacity: .5; cursor: not-allowed; }
.btn-primary { background: var(--ink); border-color: var(--ink); color: #fff; }
.btn-primary:hover { background: #000; }
.btn-ok { background: var(--available); border-color: var(--available); color: #fff; }
.btn-ok:hover { background: #0f6238; }
.btn-danger { background: #fff; border-color: #E8B7B2; color: var(--danger); }
.btn-danger:hover { background: var(--danger-soft); }
.btn-danger-solid { background: var(--danger); border-color: var(--danger); color: #fff; }
.btn-danger-solid:hover { background: #8f1c12; }
.btn-sm { min-height: 32px; padding: 0 12px; font-size: 12px; }
.btn-ghost { border-color: transparent; background: transparent; }
.badge { display: inline-flex; align-items: center; gap: 6px; padding: 2px 10px; border-radius: 99px; font-size: 11px; font-weight: 700; white-space: nowrap; }
.badge::before { content: ''; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
.b-ok { background: var(--available-soft); color: var(--available); }
.b-wait { background: var(--pending-soft); color: var(--pending); }
.b-bad { background: var(--danger-soft); color: var(--danger); }
.b-info { background: var(--info-soft); color: var(--info); }
.b-mute { background: var(--subtle); color: var(--secondary); }
.card { background: #fff; border: 1px solid var(--border); border-radius: var(--radius); }
.card-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 20px; border-bottom: 1px solid var(--divider); }
.card-head h2 { margin: 0; font-size: 15px; font-weight: 800; }
.card-body { padding: 20px; }
.muted { color: var(--secondary); }
.small { font-size: 12px; }
.ltr { direction: ltr; unicode-bidi: embed; }

/* stats */
.stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 14px; }
.stat { padding: 18px 20px; display: grid; gap: 4px; text-align: right; width: 100%; background: #fff; border: 1px solid var(--border); border-radius: var(--radius); }
button.stat:hover { border-color: #cfcfcc; }
.stat .label { color: var(--secondary); font-size: 12px; font-weight: 600; display: flex; align-items: center; gap: 8px; }
.stat .label svg { width: 17px; height: 17px; }
.stat .value { font-size: 32px; font-weight: 800; line-height: 1.2; letter-spacing: -.5px; }
.stat .hint { color: var(--placeholder); font-size: 11px; }
.stat.alert .value { color: var(--pending); }
.stat.danger .value { color: var(--danger); }
.stats-2 { grid-template-columns: repeat(6, 1fr); }
.stats-2 .stat { padding: 14px 16px; }
.stats-2 .value { font-size: 22px; }
.grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px; }
.grid-2-wide { grid-template-columns: 1.5fr 1fr; }

/* distribution bars */
.dist-bar { display: flex; height: 12px; border-radius: 99px; overflow: hidden; background: var(--subtle); margin: 4px 0 16px; }
.dist-bar i { display: block; min-width: 0; transition: width .4s ease; }
.legend { display: grid; gap: 8px; }
.legend div { display: flex; align-items: center; gap: 9px; font-size: 13px; }
.legend i { width: 10px; height: 10px; border-radius: 3px; flex: none; }
.legend b { margin-right: auto; font-weight: 800; }
.c-ok { background: #2E9E69; } .c-wait { background: #D9A441; } .c-bad { background: #D4574B; } .c-mute { background: #B9B9B5; } .c-info { background: #4B82C4; }

/* toolbar + table */
.toolbar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; padding: 14px 20px; border-bottom: 1px solid var(--divider); }
.toolbar .grow { flex: 1; min-width: 200px; }
.input, .select { min-height: 38px; padding: 0 12px; border: 1px solid var(--border); border-radius: 9px; background: var(--input); width: 100%; }
.select { width: auto; min-width: 140px; padding-left: 8px; }
.input:focus, .select:focus, textarea:focus { background: #fff; border-color: var(--ink); outline: none; }
textarea { width: 100%; min-height: 96px; padding: 10px 12px; border: 1px solid var(--border); border-radius: 9px; background: var(--input); resize: vertical; }
.tabs { display: inline-flex; padding: 3px; border-radius: 10px; background: var(--subtle); gap: 2px; }
.tabs button { border: 0; background: transparent; padding: 6px 16px; border-radius: 8px; font-weight: 700; font-size: 13px; color: var(--secondary); }
.tabs button[aria-selected="true"] { background: #fff; color: var(--ink); box-shadow: 0 1px 2px rgb(0 0 0 / 10%); }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
th { text-align: right; font-size: 11px; font-weight: 700; color: var(--placeholder); padding: 10px 16px; background: var(--subtle); white-space: nowrap; }
td { padding: 13px 16px; border-top: 1px solid var(--divider); vertical-align: middle; }
tbody tr:hover td { background: #FBFBFA; }
tr.clickable { cursor: pointer; }
.who { display: flex; align-items: center; gap: 11px; min-width: 190px; }
.who .avatar { background: var(--subtle); border: 1px solid var(--border); }
.who strong { display: block; font-size: 13px; }
.who span { display: block; font-size: 11px; color: var(--placeholder); direction: ltr; text-align: right; }
.actions { display: flex; gap: 6px; justify-content: flex-start; flex-wrap: wrap; }
.pager { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 20px; border-top: 1px solid var(--divider); color: var(--secondary); font-size: 12px; }
.pager div { display: flex; gap: 6px; }
.empty { padding: 56px 20px; text-align: center; color: var(--secondary); }
.empty strong { display: block; color: var(--ink); font-size: 15px; margin-bottom: 4px; }
.loading { padding: 48px 20px; text-align: center; color: var(--placeholder); }
.spinner { display: inline-block; width: 18px; height: 18px; border: 2px solid var(--border); border-top-color: var(--ink); border-radius: 50%; animation: spin .7s linear infinite; vertical-align: -4px; margin-left: 8px; }
@keyframes spin { to { transform: rotate(360deg); } }
.inline-error { margin: 20px; padding: 14px 16px; border-radius: 10px; background: var(--danger-soft); color: var(--danger); }

/* modal */
.overlay { position: fixed; inset: 0; z-index: 100; background: rgb(15 15 15 / 52%); display: flex; align-items: flex-start; justify-content: center; padding: 4vh 16px; overflow-y: auto; }
.overlay.top { z-index: 120; align-items: center; }
.modal { width: 100%; max-width: 760px; background: #fff; border-radius: 16px; box-shadow: 0 24px 60px rgb(0 0 0 / 28%); overflow: hidden; animation: pop .16s ease-out; }
.modal.sm { max-width: 460px; }
@keyframes pop { from { opacity: 0; transform: translateY(8px) scale(.985); } to { opacity: 1; transform: none; } }
.modal-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 18px 22px; border-bottom: 1px solid var(--divider); }
.modal-head h3 { margin: 0; font-size: 16px; font-weight: 800; }
.x { width: 34px; height: 34px; border: 0; border-radius: 8px; background: transparent; font-size: 22px; line-height: 1; color: var(--secondary); }
.x:hover { background: var(--subtle); }
.modal-body { padding: 22px; display: grid; gap: 22px; }
.modal-foot { display: flex; flex-wrap: wrap; gap: 10px; justify-content: flex-start; align-items: center; padding: 16px 22px; border-top: 1px solid var(--divider); background: var(--subtle); }
.profile-head { display: flex; align-items: center; gap: 14px; }
.profile-head .avatar { width: 54px; height: 54px; font-size: 18px; border: 1px solid var(--border); }
.profile-head h4 { margin: 0; font-size: 17px; font-weight: 800; }
.profile-head .tags { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 4px; }
.kv { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1px; background: var(--divider); border: 1px solid var(--divider); border-radius: 10px; overflow: hidden; }
.kv > div { background: #fff; padding: 11px 14px; min-width: 0; }
.kv dt, .kv .k { display: block; font-size: 11px; color: var(--placeholder); font-weight: 700; margin-bottom: 1px; }
.kv .v { font-weight: 600; word-break: break-word; }
.kv .full { grid-column: 1 / -1; }
.section-title { margin: 0 0 10px; font-size: 13px; font-weight: 800; }
.doc-box { border: 1px solid var(--border); border-radius: 10px; overflow: hidden; }
.doc-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; justify-content: space-between; padding: 10px 14px; background: var(--subtle); font-size: 12px; }
.doc-preview { display: grid; place-items: center; min-height: 180px; background: #FAFAF8; }
.doc-preview img { max-width: 100%; max-height: 420px; display: block; }
.doc-preview iframe { width: 100%; height: 420px; border: 0; }
.note { padding: 12px 14px; border-radius: 10px; font-size: 13px; }
.note.warn { background: var(--pending-soft); color: var(--pending); }
.note.bad { background: var(--danger-soft); color: var(--danger); }
.note.info { background: var(--info-soft); color: var(--info); }
.check { display: flex; align-items: flex-start; gap: 10px; padding: 12px 14px; border: 1px solid var(--border); border-radius: 10px; font-weight: 600; cursor: pointer; }
.check input { width: 18px; height: 18px; margin-top: 3px; accent-color: var(--ink); flex: none; }
.gallery { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; }
.gallery figure { margin: 0; position: relative; aspect-ratio: 4/3; border-radius: 10px; overflow: hidden; background: var(--subtle); border: 1px solid var(--border); }
.gallery img { width: 100%; height: 100%; object-fit: cover; display: block; cursor: zoom-in; }
.gallery figcaption { position: absolute; bottom: 6px; right: 6px; background: rgb(0 0 0 / 65%); color: #fff; font-size: 10px; padding: 1px 8px; border-radius: 99px; }
.chips { display: flex; flex-wrap: wrap; gap: 6px; }
.chip { padding: 3px 11px; border-radius: 99px; background: var(--subtle); border: 1px solid var(--border); font-size: 12px; font-weight: 600; }
.lightbox img { max-width: 92vw; max-height: 88vh; border-radius: 10px; display: block; }
label.field { display: grid; gap: 6px; font-weight: 700; font-size: 13px; }

/* toasts */
.toasts { position: fixed; bottom: 20px; left: 20px; z-index: 200; display: grid; gap: 8px; }
.toast { padding: 12px 18px; border-radius: 10px; background: var(--ink); color: #fff; font-weight: 600; font-size: 13px; box-shadow: 0 8px 24px rgb(0 0 0 / 22%); animation: pop .16s ease-out; max-width: 380px; }
.toast.err { background: var(--danger); }

/* login */
.login { min-height: 100vh; display: grid; place-items: center; padding: 24px 16px; background: var(--subtle); }
.login-card { width: 100%; max-width: 410px; background: #fff; border: 1px solid var(--border); border-radius: 18px; padding: 34px 30px; box-shadow: 0 12px 40px rgb(0 0 0 / 6%); }
.login-card .brand-mark { background: var(--ink); color: #fff; margin-bottom: 18px; }
.login-card h1 { margin: 0 0 4px; font-size: 21px; font-weight: 800; }
.login-card p { margin: 0 0 24px; color: var(--secondary); }
.login-card form { display: grid; gap: 16px; }
.login-card .btn { min-height: 44px; }
.form-error { padding: 10px 12px; border-radius: 9px; background: var(--danger-soft); color: var(--danger); font-size: 13px; font-weight: 600; }
.remember { display: flex; align-items: center; gap: 8px; color: var(--secondary); font-size: 13px; }

/* responsive */
@media (max-width: 1180px) {
    .stats { grid-template-columns: repeat(2, 1fr); }
    .stats-2 { grid-template-columns: repeat(3, 1fr); }
    .grid-2, .grid-2-wide { grid-template-columns: 1fr; }
}
@media (max-width: 900px) {
    .sidebar { position: fixed; right: 0; top: 0; bottom: 0; z-index: 90; transform: translateX(100%); transition: transform .2s ease; }
    .shell.menu-open .sidebar { transform: none; }
    .shell.menu-open .scrim { display: block; position: fixed; inset: 0; z-index: 80; background: rgb(0 0 0 / 45%); }
    .menu-btn { display: inline-flex; }
    .topbar { padding: 10px 16px; }
    .content { padding: 18px 16px 32px; }
}
@media (max-width: 640px) {
    .stats, .stats-2 { grid-template-columns: repeat(2, 1fr); }
    .stat .value { font-size: 26px; }
    .kv { grid-template-columns: 1fr; }
    .overlay { padding: 0; }
    .modal { border-radius: 0; min-height: 100vh; max-width: none; }
    .overlay.top .modal { min-height: 0; border-radius: 16px; margin: 16px; }
    .toolbar .select { flex: 1; }
    .modal-foot .btn { flex: 1; }
}
@endverbatim
    </style>
</head>
<body>
    <div id="app"></div>
    <div class="toasts" id="toasts" role="status" aria-live="polite"></div>

    <script>window.ADMIN = @json($config);</script>
    <script>
@verbatim
(() => {
'use strict';

const C = window.ADMIN;
const U = C.urls;

/* =========================================================
 * Helpers
 * ======================================================= */
const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const num = (n) => new Intl.NumberFormat('ar-EG-u-nu-latn').format(Number(n) || 0);
const price = (n) => num(n) + ' ج.م';
const fmtDate = (v, withTime = true) => {
    if (!v) return '—';
    const d = new Date(v);
    if (Number.isNaN(d.getTime())) return '—';
    return d.toLocaleString('ar-EG-u-nu-latn', withTime
        ? { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }
        : { year: 'numeric', month: 'short', day: 'numeric' });
};
const initials = (name) => (String(name || '').trim().split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]).join('')) || 'م';
const debounce = (fn, ms = 350) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

const ROLE = { student: 'طالب', tenant: 'مستأجر', owner: 'مالك عقار', admin: 'مدير' };
const GENDER = { male: 'ذكر', female: 'أنثى' };
const USER_STATUS = { approved: ['مفعّل', 'b-ok'], pending: ['بانتظار التأكيد', 'b-wait'], blocked: ['محظور', 'b-bad'] };
const PROP_STATUS = { approved: ['مقبول', 'b-ok'], pending: ['قيد المراجعة', 'b-wait'], cancelled: ['مرفوض', 'b-bad'] };
const AVAIL = { available: ['متاح', 'b-info'], rented: ['مؤجر', 'b-mute'] };
const DOC_STATUS = { approved: ['موثّق', 'b-ok'], pending: ['قيد المراجعة', 'b-wait'], rejected: ['مرفوض', 'b-bad'] };
const PROP_TYPE = { student: 'سكن طلاب', tenant: 'سكن عائلي / مستأجرين' };
const HOUSING = { boys: 'شباب', girls: 'بنات' };
const PHOTO_CAT = {};

const badge = (map, key) => {
    const [label, cls] = map[key] || [key || '—', 'b-mute'];
    return `<span class="badge ${cls}">${esc(label)}</span>`;
};

const ICON = {
    home: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>',
    inbox: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5h13L22 12v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-6z"/></svg>',
    users: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M21 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/></svg>',
    building: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M12 6h.01M16 6h.01M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M16 14h.01"/></svg>',
    block: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m5.6 5.6 12.8 12.8"/></svg>',
    clock: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
    logout: '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>',
    menu: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>',
    refresh: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8M21 3v5h-5"/></svg>',
};

/* =========================================================
 * Toasts
 * ======================================================= */
function toast(message, isError = false) {
    const el = document.createElement('div');
    el.className = 'toast' + (isError ? ' err' : '');
    el.textContent = message;
    $('#toasts').appendChild(el);
    setTimeout(() => el.remove(), isError ? 6000 : 3500);
}

/* =========================================================
 * HTTP layer
 *  - session(): cookie-authenticated web routes (/admin/...)
 *  - api():     Sanctum bearer-token routes (/api/v1/...)
 * ======================================================= */
class HttpError extends Error {
    constructor(message, status, payload) { super(message); this.status = status; this.payload = payload; }
}

const Token = {
    mem: null,
    get() { try { return sessionStorage.getItem('sms_ark_admin_token') || this.mem; } catch { return this.mem; } },
    set(t) { this.mem = t; try { sessionStorage.setItem('sms_ark_admin_token', t); } catch { /* storage unavailable */ } },
    clear() { this.mem = null; try { sessionStorage.removeItem('sms_ark_admin_token'); } catch { /* ignore */ } },
};

function errorMessage(payload, fallback = 'حدث خطأ غير متوقع. حاول مرة أخرى.') {
    if (!payload) return fallback;
    if (payload.errors) {
        const first = Object.values(payload.errors).flat()[0];
        if (first) return first;
    }
    return payload.message || fallback;
}

async function send(url, { method = 'GET', body, headers = {}, blob = false } = {}) {
    const h = { Accept: 'application/json', ...headers };
    if (body !== undefined) h['Content-Type'] = 'application/json';
    let res;
    try {
        res = await fetch(url, { method, headers: h, body: body === undefined ? undefined : JSON.stringify(body), credentials: 'same-origin' });
    } catch {
        throw new HttpError('تعذر الاتصال بالخادم. تحقق من الاتصال بالإنترنت.', 0, null);
    }
    if (!res.ok) {
        const payload = await res.json().catch(() => null);
        throw new HttpError(errorMessage(payload), res.status, payload);
    }
    if (blob) return res.blob();
    const data = await res.json().catch(() => null);
    if (data === null) throw new HttpError('استجابة الخادم غير صالحة.', res.status, null);
    return data;
}

async function session(url, opts = {}) {
    try {
        return await send(url, { ...opts, headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', ...(opts.headers || {}) } });
    } catch (e) {
        if (e.status === 401 || e.status === 419) { window.location.href = U.login; }
        throw e;
    }
}

async function api(path, opts = {}, retry = true) {
    if (!Token.get()) await requireToken();
    try {
        return await send(U.api + path, { ...opts, headers: { Authorization: 'Bearer ' + Token.get(), ...(opts.headers || {}) } });
    } catch (e) {
        if (e.status === 401 && retry) {
            Token.clear();
            await requireToken();
            return api(path, opts, false);
        }
        throw e;
    }
}

/* Ask for the password again when the API token is missing/expired (token lives in sessionStorage only). */
let tokenPromise = null;
function requireToken() {
    if (Token.get()) return Promise.resolve();
    if (tokenPromise) return tokenPromise;
    tokenPromise = new Promise((resolve) => {
        const host = document.createElement('div');
        host.className = 'overlay top';
        host.innerHTML = `
            <div class="modal sm" role="dialog" aria-modal="true" aria-labelledby="unlock-title">
                <div class="modal-head"><h3 id="unlock-title">تأكيد الهوية للمتابعة</h3></div>
                <form class="modal-body" id="unlock-form">
                    <p class="muted" style="margin:0">لحماية بيانات المستخدمين، أدخل كلمة المرور مرة أخرى لفتح صلاحيات الإدارة في هذه النافذة.</p>
                    <div class="kv"><div class="full"><span class="k">الحساب</span><span class="v ltr">${esc(C.user?.email)}</span></div></div>
                    <label class="field">كلمة المرور<input class="input" type="password" name="password" autocomplete="current-password" required autofocus></label>
                    <div class="form-error" hidden></div>
                    <div style="display:flex;gap:10px">
                        <button class="btn btn-primary" type="submit" style="flex:1">متابعة</button>
                        <button class="btn" type="button" data-logout>تسجيل الخروج</button>
                    </div>
                </form>
            </div>`;
        document.body.appendChild(host);
        const form = $('#unlock-form', host);
        const err = $('.form-error', host);
        $('input', form).focus();
        $('[data-logout]', host).addEventListener('click', logout);
        form.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            err.hidden = true;
            const btn = $('button[type=submit]', form);
            btn.disabled = true;
            try {
                await apiLogin(C.user.email, new FormData(form).get('password'));
                host.remove();
                tokenPromise = null;
                resolve();
            } catch (e) {
                err.textContent = e.message;
                err.hidden = false;
                btn.disabled = false;
            }
        });
    });
    return tokenPromise;
}

async function apiLogin(email, password, remember = false) {
    const res = await send(U.apiLogin, { method: 'POST', body: { email, password, device_name: 'admin-dashboard', remember_me: !!remember } });
    const token = res?.data?.token;
    if (!token) throw new HttpError('تعذر الحصول على صلاحية الوصول.', 500, null);
    Token.set(token);
}

async function logout() {
    try { if (Token.get()) await send(U.apiLogout, { method: 'POST', body: {}, headers: { Authorization: 'Bearer ' + Token.get() } }); } catch { /* token may already be invalid */ }
    Token.clear();
    try { await send(U.sessionLogout, { method: 'POST', body: {}, headers: { 'X-CSRF-TOKEN': csrf() } }); } catch { /* ignore */ }
    window.location.href = U.login;
}

/* =========================================================
 * Modal + dialog helpers
 * ======================================================= */
const blobUrls = new Set();
async function fetchBlobUrl(url) {
    if (!Token.get()) await requireToken();
    const blob = await send(url, { blob: true, headers: { Authorization: 'Bearer ' + Token.get(), Accept: '*/*' } });
    const objectUrl = URL.createObjectURL(blob);
    blobUrls.add(objectUrl);
    return { url: objectUrl, type: blob.type };
}

let modalHost = null;
function openModal(html, { onClose } = {}) {
    closeModal();
    modalHost = document.createElement('div');
    modalHost.className = 'overlay';
    modalHost.innerHTML = html;
    modalHost._onClose = onClose;
    modalHost.addEventListener('mousedown', (e) => { if (e.target === modalHost) closeModal(); });
    document.body.appendChild(modalHost);
    document.body.style.overflow = 'hidden';
    return modalHost;
}
function closeModal() {
    if (!modalHost) return;
    modalHost._onClose?.();
    modalHost.remove();
    modalHost = null;
    document.body.style.overflow = '';
    blobUrls.forEach((u) => URL.revokeObjectURL(u));
    blobUrls.clear();
}
document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const top = $$('.overlay.top').pop();
    if (top && top.dataset.dismissible !== 'false') top.remove();
    else if (modalHost) closeModal();
});

/* Small confirm / reason prompt that sits above the main modal. */
function dialog({ title, message = '', reason = false, reasonLabel = 'السبب', confirmText = 'تأكيد', danger = false }) {
    return new Promise((resolve) => {
        const host = document.createElement('div');
        host.className = 'overlay top';
        host.innerHTML = `
            <form class="modal sm" role="dialog" aria-modal="true">
                <div class="modal-head"><h3>${esc(title)}</h3><button type="button" class="x" data-cancel aria-label="إغلاق">×</button></div>
                <div class="modal-body">
                    ${message ? `<p class="muted" style="margin:0">${esc(message)}</p>` : ''}
                    ${reason ? `<label class="field">${esc(reasonLabel)}<textarea name="reason" minlength="3" maxlength="2000" required placeholder="اكتب السبب (3 أحرف على الأقل)"></textarea></label>` : ''}
                    <div class="form-error" hidden></div>
                </div>
                <div class="modal-foot">
                    <button class="btn ${danger ? 'btn-danger-solid' : 'btn-primary'}" type="submit">${esc(confirmText)}</button>
                    <button class="btn" type="button" data-cancel>إلغاء</button>
                </div>
            </form>`;
        document.body.appendChild(host);
        const form = $('form', host);
        const done = (v) => { host.remove(); resolve(v); };
        $$('[data-cancel]', host).forEach((b) => b.addEventListener('click', () => done(null)));
        host.addEventListener('mousedown', (e) => { if (e.target === host) done(null); });
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            if (!reason) return done(true);
            const value = form.reason.value.trim();
            if (value.length < 3) { const er = $('.form-error', host); er.textContent = 'السبب مطلوب (3 أحرف على الأقل).'; er.hidden = false; return; }
            done(value);
        });
        ($('textarea', host) || $('button[type=submit]', host)).focus();
    });
}

/* =========================================================
 * Shared view pieces
 * ======================================================= */
const loadingBlock = (text = 'جاري التحميل...') => `<div class="loading"><span class="spinner"></span>${esc(text)}</div>`;
const errorBlock = (msg) => `<div class="inline-error">${esc(msg)}</div>`;
const emptyBlock = (title, text = '') => `<div class="empty"><strong>${esc(title)}</strong>${esc(text)}</div>`;

function pager(meta, key) {
    if (!meta || !meta.last_page || meta.last_page <= 1) {
        return meta?.total ? `<div class="pager"><span>الإجمالي: ${num(meta.total)}</span></div>` : '';
    }
    return `<div class="pager">
        <span>صفحة ${num(meta.current_page)} من ${num(meta.last_page)} · الإجمالي ${num(meta.total)}</span>
        <div>
            <button class="btn btn-sm" data-page="${meta.current_page - 1}" data-pager="${key}" ${meta.current_page <= 1 ? 'disabled' : ''}>السابق</button>
            <button class="btn btn-sm" data-page="${meta.current_page + 1}" data-pager="${key}" ${meta.current_page >= meta.last_page ? 'disabled' : ''}>التالي</button>
        </div>
    </div>`;
}

const qs = (obj) => {
    const p = new URLSearchParams();
    Object.entries(obj).forEach(([k, v]) => { if (v !== '' && v !== null && v !== undefined) p.set(k, v); });
    const s = p.toString();
    return s ? '?' + s : '';
};

/* =========================================================
 * State
 * ======================================================= */
const state = {
    view: 'overview',
    overview: null,
    reg: { page: 1, role: '', search: '' },
    users: { page: 1, status: 'all', role: '', search: '' },
    props: { tab: 'pending', page: 1, search: '' },
};

const VIEWS = {
    overview: { title: 'نظرة عامة', sub: 'ملخص سريع لحالة التطبيق', icon: ICON.home },
    registrations: { title: 'طلبات التسجيل', sub: 'راجع بيانات الحسابات الجديدة وأكّدها', icon: ICON.inbox },
    users: { title: 'المستخدمون', sub: 'إدارة الحسابات والحظر', icon: ICON.users },
    properties: { title: 'العقارات', sub: 'مراجعة الشقق المرفوعة وتحديد حالتها', icon: ICON.building },
};

/* =========================================================
 * App shell
 * ======================================================= */
function renderShell() {
    const u = C.user;
    $('#app').innerHTML = `
    <div class="shell" id="shell">
        <aside class="sidebar" aria-label="القائمة الرئيسية">
            <div class="brand"><div class="brand-mark">S</div><div><strong>SMS Ark</strong><span>لوحة الإدارة</span></div></div>
            <nav class="nav">
                ${Object.entries(VIEWS).map(([key, v]) => `
                    <button data-nav="${key}" ${state.view === key ? 'aria-current="page"' : ''}>
                        ${v.icon}<span>${esc(v.title)}</span>
                        ${key === 'registrations' ? '<span class="count" id="badge-reg" hidden></span>' : ''}
                        ${key === 'properties' ? '<span class="count" id="badge-prop" hidden></span>' : ''}
                    </button>`).join('')}
            </nav>
            <div class="side-bottom">
                <div class="side-user"><div class="avatar">${esc(initials(u.name))}</div><div><strong>${esc(u.name)}</strong><span>${esc(u.email)}</span></div></div>
                <button class="logout" id="btn-logout">${ICON.logout}<span>تسجيل الخروج</span></button>
            </div>
        </aside>
        <div class="scrim" data-close-menu></div>
        <div class="main">
            <header class="topbar">
                <div style="display:flex;align-items:center;gap:12px">
                    <button class="menu-btn" id="btn-menu" aria-label="القائمة">${ICON.menu}</button>
                    <div><h1 id="page-title"></h1><p id="page-sub"></p></div>
                </div>
                <button class="btn btn-sm" id="btn-refresh">${ICON.refresh}<span>تحديث</span></button>
            </header>
            <main class="content" id="content"></main>
        </div>
    </div>`;
}

function setView(view, { push = true } = {}) {
    if (!VIEWS[view]) view = 'overview';
    state.view = view;
    if (push && location.hash !== '#/' + view) history.replaceState(null, '', '#/' + view);
    $$('[data-nav]').forEach((b) => b.toggleAttribute('aria-current', b.dataset.nav === view));
    $$('[data-nav]').forEach((b) => { if (b.dataset.nav === view) b.setAttribute('aria-current', 'page'); else b.removeAttribute('aria-current'); });
    $('#page-title').textContent = VIEWS[view].title;
    $('#page-sub').textContent = VIEWS[view].sub;
    $('#shell').classList.remove('menu-open');
    renderView();
}

function renderView() {
    ({ overview: renderOverview, registrations: renderRegistrations, users: renderUsers, properties: renderProperties }[state.view])();
}

function updateBadges(stats) {
    if (!stats) return;
    const set = (id, n) => { const el = $(id); if (!el) return; el.textContent = num(n); el.hidden = !n; };
    set('#badge-reg', stats.pending_users);
    set('#badge-prop', stats.pending_properties);
}

async function loadOverview() {
    const res = await session(U.overview);
    state.overview = res.data;
    updateBadges(res.data.stats);
    return res.data;
}

async function afterMutation() {
    try { await loadOverview(); } catch { /* badges are best-effort */ }
    renderView();
}

/* =========================================================
 * Overview
 * ======================================================= */
async function renderOverview() {
    const el = $('#content');
    el.innerHTML = loadingBlock();
    try {
        const d = await loadOverview();
        if (state.view !== 'overview') return;
        const s = d.stats;
        const stat = (label, value, icon, { hint = '', cls = '', go = '' } = {}) => {
            const tag = go ? 'button' : 'div';
            return `<${tag} class="stat ${cls}" ${go ? `data-nav="${go}"` : ''}><span class="label">${icon || ''}${esc(label)}</span><span class="value">${num(value)}</span>${hint ? `<span class="hint">${esc(hint)}</span>` : ''}</${tag}>`;
        };
        const bar = (parts) => {
            const total = parts.reduce((a, p) => a + p.v, 0) || 1;
            return `<div class="dist-bar" role="img" aria-label="توزيع">${parts.map((p) => `<i class="${p.c}" style="width:${(p.v / total) * 100}%"></i>`).join('')}</div>
                <div class="legend">${parts.map((p) => `<div><i class="${p.c}"></i>${esc(p.l)}<b>${num(p.v)}</b></div>`).join('')}</div>`;
        };
        const otherProps = Math.max(0, s.properties - s.pending_properties - s.approved_properties);
        el.innerHTML = `
            <div class="stats">
                ${stat('إجمالي المستخدمين', s.users, ICON.users, { hint: 'طلاب · مستأجرون · ملّاك', go: 'users' })}
                ${stat('إجمالي العقارات', s.properties, ICON.building, { hint: 'كل الشقق المسجّلة', go: 'properties' })}
                ${stat('المستخدمون المحظورون', s.blocked_users, ICON.block, { cls: s.blocked_users ? 'danger' : '', go: 'users' })}
                ${stat('طلبات تسجيل بانتظار التأكيد', s.pending_users, ICON.clock, { cls: s.pending_users ? 'alert' : '', hint: 'تحتاج مراجعة', go: 'registrations' })}
            </div>
            <div class="stats stats-2">
                ${stat('عقارات قيد المراجعة', s.pending_properties, '', { cls: s.pending_properties ? 'alert' : '', go: 'properties' })}
                ${stat('عقارات مقبولة', s.approved_properties)}
                ${stat('عقارات مؤجرة', s.rented_properties)}
                ${stat('مستندات طلاب معلّقة', s.pending_documents, '', { go: 'registrations' })}
                ${stat('بلاغات مفتوحة', s.open_reports)}
                ${stat('الحجوزات', s.bookings, '', { hint: num(s.pending_bookings) + ' معلّق' })}
            </div>
            <div class="grid-2">
                <section class="card"><div class="card-head"><h2>حالة المستخدمين</h2></div><div class="card-body">
                    ${bar([{ l: 'مفعّلون', v: s.approved_users, c: 'c-ok' }, { l: 'بانتظار التأكيد', v: s.pending_users, c: 'c-wait' }, { l: 'محظورون', v: s.blocked_users, c: 'c-bad' }])}
                </div></section>
                <section class="card"><div class="card-head"><h2>حالة العقارات</h2></div><div class="card-body">
                    ${bar([{ l: 'مقبولة', v: s.approved_properties, c: 'c-ok' }, { l: 'قيد المراجعة', v: s.pending_properties, c: 'c-wait' }, { l: 'مرفوضة / مسودات', v: otherProps, c: 'c-mute' }])}
                </div></section>
            </div>
            <div class="grid-2 grid-2-wide">
                <section class="card">
                    <div class="card-head"><h2>أحدث العقارات المرفوعة</h2><button class="btn btn-sm" data-nav="properties">عرض الكل</button></div>
                    ${d.recent_properties.length ? `<div class="table-wrap"><table>
                        <thead><tr><th>العقار</th><th>المالك</th><th>السعر الشهري</th><th>الحالة</th><th>التاريخ</th></tr></thead>
                        <tbody>${d.recent_properties.map((p) => `
                            <tr class="clickable" data-open-property="${p.id}">
                                <td><strong>${esc(p.title)}</strong><div class="small muted">${esc(p.district || '')}</div></td>
                                <td>${esc(p.owner_name || '—')}</td>
                                <td>${price(p.monthly_price)}</td>
                                <td>${badge(PROP_STATUS, p.status)}</td>
                                <td class="small muted">${fmtDate(p.created_at, false)}</td>
                            </tr>`).join('')}</tbody></table></div>` : emptyBlock('لا توجد عقارات بعد')}
                </section>
                <section class="card">
                    <div class="card-head"><h2>أحدث الحجوزات</h2></div>
                    ${d.recent_bookings.length ? `<div class="table-wrap"><table>
                        <thead><tr><th>المستأجر</th><th>العقار</th><th>الحالة</th></tr></thead>
                        <tbody>${d.recent_bookings.map((b) => `
                            <tr><td>${esc(b.tenant_name || '—')}</td><td>${esc(b.property_title || '—')}</td>
                            <td>${badge({ pending: ['معلّق', 'b-wait'], approved: ['مقبول', 'b-ok'], rejected: ['مرفوض', 'b-bad'], cancelled: ['ملغى', 'b-mute'] }, b.status)}</td></tr>`).join('')}</tbody></table></div>` : emptyBlock('لا توجد حجوزات بعد')}
                </section>
            </div>
            <p class="small muted">آخر تحديث: ${fmtDate(d.generated_at)}</p>`;
    } catch (e) {
        el.innerHTML = errorBlock(e.message);
    }
}

/* =========================================================
 * Users list (shared by Registrations & Users)
 * ======================================================= */
function userRow(u, { registration = false } = {}) {
    const actions = registration
        ? `<button class="btn btn-sm btn-primary" data-review-user="${u.id}">مراجعة وتأكيد</button>`
        : `<button class="btn btn-sm" data-review-user="${u.id}">عرض</button>
           ${u.status === 'pending' ? `<button class="btn btn-sm btn-primary" data-review-user="${u.id}">مراجعة</button>` : ''}
           ${u.status === 'approved' ? `<button class="btn btn-sm btn-danger" data-block-user="${u.id}" data-name="${esc(u.full_name)}">حظر</button>` : ''}
           ${u.status === 'blocked' ? `<button class="btn btn-sm" data-unblock-user="${u.id}" data-name="${esc(u.full_name)}">إلغاء الحظر</button>` : ''}`;
    return `<tr>
        <td><div class="who"><div class="avatar">${esc(initials(u.full_name))}</div><div><strong>${esc(u.full_name)}</strong><span>${esc(u.email)}</span></div></div></td>
        <td>${esc(ROLE[u.role] || u.role)}</td>
        <td class="ltr small">${esc(u.phone || '—')}</td>
        <td>${esc(u.governorate || '—')}</td>
        <td>${badge(USER_STATUS, u.status)}</td>
        <td class="small muted">${registration ? fmtDate(u.created_at) : (u.last_login_at ? fmtDate(u.last_login_at, false) : 'لم يسجّل دخول')}</td>
        <td><div class="actions">${actions}</div></td>
    </tr>`;
}

async function renderRegistrations() {
    const f = state.reg;
    const el = $('#content');
    el.innerHTML = `
        <section class="card">
            <div class="toolbar">
                <input class="input grow" id="reg-search" type="search" placeholder="ابحث بالاسم أو البريد أو الهاتف" value="${esc(f.search)}">
                <select class="select" id="reg-role" aria-label="نوع الحساب">
                    <option value="">كل الأنواع</option>
                    ${['student', 'tenant', 'owner'].map((r) => `<option value="${r}" ${f.role === r ? 'selected' : ''}>${ROLE[r]}</option>`).join('')}
                </select>
            </div>
            <div id="reg-list">${loadingBlock()}</div>
        </section>`;
    $('#reg-search').addEventListener('input', debounce((e) => { f.search = e.target.value.trim(); f.page = 1; loadRegList(); }));
    $('#reg-role').addEventListener('change', (e) => { f.role = e.target.value; f.page = 1; loadRegList(); });
    loadRegList();
}

async function loadRegList() {
    const f = state.reg;
    const box = $('#reg-list');
    if (!box) return;
    try {
        const res = await api('/admin/users' + qs({ status: 'pending', role: f.role, search: f.search, page: f.page }));
        if (state.view !== 'registrations' || !$('#reg-list')) return;
        box.innerHTML = res.data.length
            ? `<div class="table-wrap"><table>
                <thead><tr><th>المستخدم</th><th>النوع</th><th>الهاتف</th><th>المحافظة</th><th>الحالة</th><th>تاريخ التسجيل</th><th></th></tr></thead>
                <tbody>${res.data.map((u) => userRow(u, { registration: true })).join('')}</tbody></table></div>${pager(res.meta, 'reg')}`
            : emptyBlock('لا توجد طلبات تسجيل معلّقة', 'كل الحسابات الجديدة تمت مراجعتها.');
    } catch (e) { box.innerHTML = errorBlock(e.message); }
}

async function renderUsers() {
    const f = state.users;
    const el = $('#content');
    el.innerHTML = `
        <section class="card">
            <div class="toolbar">
                <input class="input grow" id="usr-search" type="search" placeholder="ابحث بالاسم أو البريد أو الهاتف" value="${esc(f.search)}">
                <select class="select" id="usr-status" aria-label="حالة الحساب">
                    ${[['all', 'كل الحالات'], ['approved', 'مفعّل'], ['pending', 'بانتظار التأكيد'], ['blocked', 'محظور']].map(([v, l]) => `<option value="${v}" ${f.status === v ? 'selected' : ''}>${l}</option>`).join('')}
                </select>
                <select class="select" id="usr-role" aria-label="نوع الحساب">
                    <option value="">كل الأنواع</option>
                    ${['student', 'tenant', 'owner'].map((r) => `<option value="${r}" ${f.role === r ? 'selected' : ''}>${ROLE[r]}</option>`).join('')}
                </select>
            </div>
            <div id="usr-list">${loadingBlock()}</div>
        </section>`;
    $('#usr-search').addEventListener('input', debounce((e) => { f.search = e.target.value.trim(); f.page = 1; loadUserList(); }));
    $('#usr-status').addEventListener('change', (e) => { f.status = e.target.value; f.page = 1; loadUserList(); });
    $('#usr-role').addEventListener('change', (e) => { f.role = e.target.value; f.page = 1; loadUserList(); });
    loadUserList();
}

async function loadUserList() {
    const f = state.users;
    const box = $('#usr-list');
    if (!box) return;
    try {
        const res = await api('/admin/users' + qs({ status: f.status, role: f.role, search: f.search, page: f.page }));
        if (state.view !== 'users' || !$('#usr-list')) return;
        box.innerHTML = res.data.length
            ? `<div class="table-wrap"><table>
                <thead><tr><th>المستخدم</th><th>النوع</th><th>الهاتف</th><th>المحافظة</th><th>الحالة</th><th>آخر دخول</th><th></th></tr></thead>
                <tbody>${res.data.map((u) => userRow(u)).join('')}</tbody></table></div>${pager(res.meta, 'users')}`
            : emptyBlock('لا يوجد مستخدمون مطابقون', 'جرّب تغيير البحث أو الفلاتر.');
    } catch (e) { box.innerHTML = errorBlock(e.message); }
}

/* =========================================================
 * User review modal (full information + student document)
 * ======================================================= */
async function findStudentDocument(userId) {
    // The admin API lists documents per review status; scan statuses/pages until this student's document is found.
    for (const status of ['pending', 'rejected', 'approved']) {
        let page = 1, last = 1;
        do {
            const res = await api('/admin/student-documents' + qs({ status, page }));
            const found = res.data.data.find((d) => d.student.id === userId);
            if (found) return found;
            last = res.data.last_page || 1;
            page += 1;
        } while (page <= last && page <= 15);
    }
    return null;
}

async function openUserModal(id) {
    const host = openModal(`<div class="modal"><div class="modal-head"><h3>بيانات المستخدم</h3><button class="x" data-close aria-label="إغلاق">×</button></div>${loadingBlock()}</div>`);
    let res;
    try { res = await api('/admin/users/' + id); }
    catch (e) { $('.modal', host).innerHTML = `<div class="modal-head"><h3>بيانات المستخدم</h3><button class="x" data-close>×</button></div>${errorBlock(e.message)}`; return; }

    const u = res.data.user;
    const sp = u.student_profile;
    const isStudent = u.role === 'student';
    const kv = (k, v, full = false, ltr = false) => `<div class="${full ? 'full' : ''}"><span class="k">${esc(k)}</span><span class="v ${ltr ? 'ltr' : ''}">${v === null || v === undefined || v === '' ? '—' : v}</span></div>`;

    const render = (doc, docError = '') => {
        const pending = u.status === 'pending';
        const docBlock = !isStudent ? '' : `
            <section>
                <h4 class="section-title">مستند التحقق من الطالب</h4>
                ${docError ? `<div class="note bad">${esc(docError)}</div>`
                    : doc === undefined ? `<div class="doc-box"><div class="doc-preview">${loadingBlock('جاري تحميل المستند...')}</div></div>`
                    : doc === null ? `<div class="note warn">لا يوجد مستند تحقق مرفوع لهذا الطالب.</div>`
                    : `<div class="doc-box">
                        <div class="doc-meta"><span><strong>${esc(doc.original_name)}</strong> · ${esc(doc.mime_type)} · ${num(Math.round(doc.size_bytes / 1024))} ك.ب</span>${badge(DOC_STATUS, doc.review_status)}</div>
                        <div class="doc-preview" id="doc-preview">${loadingBlock('جاري تحميل المستند...')}</div>
                       </div>`}
            </section>`;

        $('.modal', host).innerHTML = `
            <div class="modal-head"><h3>${pending ? 'مراجعة طلب التسجيل' : 'بيانات المستخدم'}</h3><button class="x" data-close aria-label="إغلاق">×</button></div>
            <div class="modal-body">
                <div class="profile-head">
                    <div class="avatar">${esc(initials(u.full_name))}</div>
                    <div><h4>${esc(u.full_name)}</h4><div class="tags"><span class="badge b-mute">${esc(ROLE[u.role] || u.role)}</span>${badge(USER_STATUS, u.status)}</div></div>
                </div>
                <dl class="kv" style="margin:0">
                    ${kv('البريد الإلكتروني', esc(u.email), false, true)}
                    ${kv('رقم الهاتف', esc(u.phone), false, true)}
                    ${kv('النوع', esc(GENDER[u.gender] || u.gender))}
                    ${kv('المحافظة', esc(u.governorate))}
                    ${isStudent ? kv('الكلية', esc(sp?.college)) : ''}
                    ${isStudent ? kv('حالة توثيق الطالب', sp ? badge(DOC_STATUS, sp.verification_status) : '—') : ''}
                    ${kv('تاريخ التسجيل', fmtDate(u.created_at))}
                    ${kv('آخر دخول', u.last_login_at ? fmtDate(u.last_login_at) : 'لم يسجّل دخول بعد')}
                    ${res.data.status_changed_at ? kv('آخر تغيير للحالة', fmtDate(res.data.status_changed_at)) : ''}
                    ${res.data.blocked_reason ? kv('سبب الحظر', esc(res.data.blocked_reason), true) : ''}
                </dl>
                ${docBlock}
                ${pending ? `<label class="check"><input type="checkbox" id="chk-reviewed"><span>راجعتُ جميع بيانات هذا الحساب${isStudent ? ' ومستند التحقق' : ''} وأؤكد صحتها.</span></label>` : ''}
            </div>
            <div class="modal-foot">
                ${pending ? `<button class="btn btn-ok" id="act-approve" disabled>تأكيد الحساب</button>
                             <button class="btn btn-danger" id="act-reject">رفض وحظر</button>` : ''}
                ${u.status === 'approved' ? `<button class="btn btn-danger" id="act-block">حظر المستخدم</button>` : ''}
                ${u.status === 'blocked' ? `<button class="btn btn-ok" id="act-unblock">إلغاء الحظر وتفعيل الحساب</button>` : ''}
                <button class="btn" data-close style="margin-right:auto">إغلاق</button>
            </div>
            ${pending ? `<div class="modal-body" style="padding-top:12px"><p class="small muted" style="margin:0">ملاحظة: الرفض يتم عبر حظر الحساب مع ذكر السبب${isStudent ? '، ويُسجَّل رفض مستند التحقق أيضًا' : ''}. يمكن لاحقًا إلغاء الحظر من قائمة المستخدمين.</p></div>` : ''}`;
    };

    let doc;
    render(isStudent ? undefined : null);

    const wire = () => {
        const chk = $('#chk-reviewed', host);
        const approve = $('#act-approve', host);
        chk?.addEventListener('change', () => { approve.disabled = !chk.checked; });

        approve?.addEventListener('click', async () => {
            if (isStudent && doc && doc.review_status === 'rejected') {
                if (!(await dialog({ title: 'مستند الطالب مرفوض سابقًا', message: 'سيتم اعتماد المستند وتفعيل الحساب. هل تريد المتابعة؟', confirmText: 'متابعة' }))) return;
            } else if (isStudent && !doc) {
                if (!(await dialog({ title: 'لا يوجد مستند تحقق', message: 'سيتم تفعيل حساب الطالب بدون مستند. هل تريد المتابعة؟', confirmText: 'تفعيل الحساب' }))) return;
            }
            approve.disabled = true;
            try {
                if (isStudent && doc && doc.review_status !== 'approved') await api('/admin/student-documents/' + doc.id + '/approve', { method: 'POST', body: {} });
                await api('/admin/users/' + u.id + '/approve', { method: 'POST', body: {} });
                toast('تم تأكيد الحساب بنجاح.');
                closeModal();
                afterMutation();
            } catch (e) { toast(e.message, true); approve.disabled = !chk.checked; }
        });

        $('#act-reject', host)?.addEventListener('click', async () => {
            const reason = await dialog({ title: 'رفض طلب التسجيل', message: 'سيتم حظر الحساب وإرسال السبب. اذكر سبب الرفض بوضوح.', reason: true, confirmText: 'رفض وحظر', danger: true });
            if (!reason) return;
            try {
                if (isStudent && doc && doc.review_status === 'pending') await api('/admin/student-documents/' + doc.id + '/reject', { method: 'POST', body: { reason } });
                await api('/admin/users/' + u.id + '/block', { method: 'POST', body: { reason } });
                toast('تم رفض الطلب وحظر الحساب.');
                closeModal();
                afterMutation();
            } catch (e) { toast(e.message, true); }
        });

        $('#act-block', host)?.addEventListener('click', async () => {
            if (await blockUser(u.id, u.full_name)) { closeModal(); afterMutation(); }
        });
        $('#act-unblock', host)?.addEventListener('click', async () => {
            if (await unblockUser(u.id, u.full_name)) { closeModal(); afterMutation(); }
        });
    };
    wire();

    if (isStudent) {
        try { doc = await findStudentDocument(u.id); } catch (e) {
            if (!modalHost) return;
            const keep = $('#chk-reviewed', host)?.checked;
            render(null, e.message); wire();
            const c = $('#chk-reviewed', host); if (c && keep) { c.checked = true; $('#act-approve', host).disabled = false; }
            return;
        }
        if (!modalHost) return; // closed while loading
        const keep = $('#chk-reviewed', host)?.checked;
        render(doc); wire();
        const c = $('#chk-reviewed', host); if (c && keep) { c.checked = true; $('#act-approve', host).disabled = false; }
        if (doc) {
            const box = $('#doc-preview', host);
            try {
                const file = await fetchBlobUrl(doc.file_url);
                if (!modalHost) return;
                const type = (file.type || doc.mime_type || '').toLowerCase();
                const links = `<div class="doc-meta" style="border-top:1px solid var(--border)"><a class="btn btn-sm" href="${file.url}" target="_blank" rel="noopener">فتح في تبويب جديد</a><a class="btn btn-sm" href="${file.url}" download="${esc(doc.original_name)}">تنزيل</a></div>`;
                if (type.startsWith('image/')) box.innerHTML = `<img src="${file.url}" alt="مستند التحقق">`;
                else if (type === 'application/pdf') box.innerHTML = `<iframe src="${file.url}" title="مستند التحقق"></iframe>`;
                else box.innerHTML = `<div class="empty">لا يمكن معاينة هذا النوع من الملفات هنا.</div>`;
                box.parentElement.insertAdjacentHTML('beforeend', links);
            } catch (e) { box.innerHTML = errorBlock(e.message); }
        }
    }
}

async function blockUser(id, name) {
    const reason = await dialog({ title: 'حظر المستخدم', message: `سيتم حظر "${name}" وإنهاء جميع جلساته فورًا.`, reason: true, reasonLabel: 'سبب الحظر', confirmText: 'حظر', danger: true });
    if (!reason) return false;
    try { await api('/admin/users/' + id + '/block', { method: 'POST', body: { reason } }); toast('تم حظر المستخدم.'); return true; }
    catch (e) { toast(e.message, true); return false; }
}
async function unblockUser(id, name) {
    if (!(await dialog({ title: 'إلغاء الحظر', message: `سيتم تفعيل حساب "${name}" ليتمكن من استخدام التطبيق مجددًا.`, confirmText: 'إلغاء الحظر' }))) return false;
    try { await api('/admin/users/' + id + '/approve', { method: 'POST', body: {} }); toast('تم تفعيل الحساب.'); return true; }
    catch (e) { toast(e.message, true); return false; }
}

/* =========================================================
 * Properties
 * ======================================================= */
function propRow(p) {
    const isPending = p.status === 'pending';
    return `<tr class="clickable" data-open-property="${p.id}">
        <td><strong>${esc(p.title)}</strong><div class="small muted">${esc(p.district || '')}</div></td>
        <td>${esc(p.owner?.full_name || '—')}${p.owner?.phone ? `<div class="small muted ltr">${esc(p.owner.phone)}</div>` : ''}</td>
        <td>${esc(PROP_TYPE[p.property_type] || p.property_type)}${p.housing_type ? `<div class="small muted">${esc(HOUSING[p.housing_type] || p.housing_type)}</div>` : ''}</td>
        <td>${price(p.monthly_price)}</td>
        <td>${badge(PROP_STATUS, p.status)}${p.status === 'approved' ? ' ' + badge(AVAIL, p.availability_status) : ''}</td>
        <td class="small muted">${fmtDate(p.submitted_at || p.created_at, false)}</td>
        <td><div class="actions">${isPending
            ? `<button class="btn btn-sm btn-primary" data-open-property="${p.id}">مراجعة</button>`
            : `<button class="btn btn-sm" data-open-property="${p.id}">عرض</button>`}</div></td>
    </tr>`;
}

async function renderProperties() {
    const f = state.props;
    const el = $('#content');
    el.innerHTML = `
        <section class="card">
            <div class="toolbar">
                <div class="tabs" role="tablist">
                    <button role="tab" data-ptab="pending" aria-selected="${f.tab === 'pending'}">قيد المراجعة${state.overview?.stats?.pending_properties ? ` (${num(state.overview.stats.pending_properties)})` : ''}</button>
                    <button role="tab" data-ptab="approved" aria-selected="${f.tab === 'approved'}">المقبولة</button>
                </div>
                <input class="input grow" id="prop-search" type="search" placeholder="ابحث في العنوان أو المنطقة" value="${esc(f.search)}">
            </div>
            <div id="prop-list">${loadingBlock()}</div>
        </section>`;
    $('#prop-search').addEventListener('input', debounce((e) => { f.search = e.target.value.trim(); f.page = 1; loadPropList(); }));
    loadPropList();
}

async function loadPropList() {
    const f = state.props;
    const box = $('#prop-list');
    if (!box) return;
    try {
        let res;
        if (f.tab === 'pending') {
            res = await api('/admin/properties/pending' + qs({ page: f.page }));
            if (f.search) { // the pending endpoint has no search: filter the loaded page
                const needle = f.search.toLowerCase();
                res.data = res.data.filter((p) => `${p.title} ${p.district} ${p.owner?.full_name || ''}`.toLowerCase().includes(needle));
            }
        } else {
            // Approved properties come from the public search endpoint (no auth needed), including rented ones.
            res = await send(U.api + '/properties' + qs({ q: f.search, include_rented: 1, per_page: 20, page: f.page }));
        }
        if (state.view !== 'properties' || !$('#prop-list')) return;
        box.innerHTML = res.data.length
            ? `<div class="table-wrap"><table>
                <thead><tr><th>العقار</th><th>المالك</th><th>النوع</th><th>السعر الشهري</th><th>الحالة</th><th>تاريخ الرفع</th><th></th></tr></thead>
                <tbody>${res.data.map(propRow).join('')}</tbody></table></div>${pager(res.meta, 'props')}`
            : emptyBlock(f.tab === 'pending' ? 'لا توجد عقارات بانتظار المراجعة' : 'لا توجد عقارات مقبولة مطابقة', f.tab === 'pending' ? 'كل الشقق المرفوعة تمت مراجعتها.' : '');
    } catch (e) { box.innerHTML = errorBlock(e.message); }
}

async function openPropertyModal(id) {
    const host = openModal(`<div class="modal"><div class="modal-head"><h3>تفاصيل العقار</h3><button class="x" data-close aria-label="إغلاق">×</button></div>${loadingBlock()}</div>`);
    let p;
    try { p = (await api('/admin/properties/' + id)).data.property; }
    catch (e) { $('.modal', host).innerHTML = `<div class="modal-head"><h3>تفاصيل العقار</h3><button class="x" data-close>×</button></div>${errorBlock(e.message)}`; return; }

    const kv = (k, v, full = false, ltr = false) => `<div class="${full ? 'full' : ''}"><span class="k">${esc(k)}</span><span class="v ${ltr ? 'ltr' : ''}">${v === null || v === undefined || v === '' ? '—' : v}</span></div>`;
    const hasCoords = Number.isFinite(p.latitude) && Number.isFinite(p.longitude) && (p.latitude || p.longitude);
    const mapLink = hasCoords ? `<a class="btn btn-sm" target="_blank" rel="noopener" href="https://www.google.com/maps?q=${encodeURIComponent(p.latitude + ',' + p.longitude)}">عرض على الخريطة</a>` : '—';
    const isPending = p.status === 'pending' && p.submitted_at;

    $('.modal', host).innerHTML = `
        <div class="modal-head"><h3>${isPending ? 'مراجعة العقار' : 'تفاصيل العقار'}</h3><button class="x" data-close aria-label="إغلاق">×</button></div>
        <div class="modal-body">
            <div class="profile-head">
                <div><h4>${esc(p.title)}</h4>
                <div class="tags">${badge(PROP_STATUS, p.status)}${p.status === 'approved' ? badge(AVAIL, p.availability_status) : ''}</div></div>
            </div>
            ${p.status === 'cancelled' && p.cancellation_reason ? `<div class="note bad"><strong>سبب الرفض:</strong> ${esc(p.cancellation_reason)}</div>` : ''}
            <dl class="kv" style="margin:0">
                ${kv('السعر الشهري', price(p.monthly_price))}
                ${kv('المنطقة', esc(p.district))}
                ${kv('نوع السكن', esc(PROP_TYPE[p.property_type] || p.property_type))}
                ${kv('فئة السكن', esc(HOUSING[p.housing_type] || p.housing_type))}
                ${kv('عدد الغرف', num(p.rooms_count))}
                ${kv('عدد الحمامات', num(p.bathrooms_count))}
                ${kv('السعة (أفراد)', p.capacity != null ? num(p.capacity) : '—')}
                ${kv('عدد المشاهدات', num(p.views_count))}
                ${kv('المالك', esc(p.owner?.full_name))}
                ${kv('هاتف المالك', esc(p.owner?.phone), false, true)}
                ${kv('تاريخ الإرسال للمراجعة', fmtDate(p.submitted_at))}
                ${kv('تاريخ المراجعة', fmtDate(p.reviewed_at))}
                ${kv('الموقع', mapLink)}
                ${kv('ملاحظات المالك', esc(p.notes), true)}
            </dl>
            ${p.amenities?.length ? `<section><h4 class="section-title">المرافق</h4><div class="chips">${p.amenities.map((a) => `<span class="chip">${esc(a.name_ar || a.name_en)}</span>`).join('')}</div></section>` : ''}
            <section>
                <h4 class="section-title">الصور (${num(p.photos?.length || 0)})</h4>
                ${p.photos?.length
                    ? `<div class="gallery">${p.photos.map((ph) => `<figure data-photo-url="${esc(ph.url)}"><span class="loading" style="display:grid;place-items:center;height:100%;padding:0"><span class="spinner" style="margin:0"></span></span>${ph.is_cover ? '<figcaption>الغلاف</figcaption>' : ''}</figure>`).join('')}</div>`
                    : `<div class="note warn">لم يرفع المالك أي صور لهذا العقار.</div>`}
            </section>
            ${isPending ? `<label class="check"><input type="checkbox" id="chk-prop"><span>راجعتُ بيانات العقار وصوره وأؤكد أنه مطابق لشروط النشر.</span></label>` : ''}
        </div>
        <div class="modal-foot">
            ${isPending ? `<button class="btn btn-ok" id="prop-approve" disabled>قبول العقار</button><button class="btn btn-danger" id="prop-reject">رفض العقار</button>` : ''}
            <button class="btn" data-close style="margin-right:auto">إغلاق</button>
        </div>`;

    const chk = $('#chk-prop', host);
    chk?.addEventListener('change', () => { $('#prop-approve', host).disabled = !chk.checked; });
    $('#prop-approve', host)?.addEventListener('click', async (ev) => {
        ev.currentTarget.disabled = true;
        try { await api('/admin/properties/' + p.id + '/approve', { method: 'POST', body: {} }); toast('تم قبول العقار ونشره.'); closeModal(); afterMutation(); }
        catch (e) { toast(e.message, true); ev.currentTarget.disabled = !chk.checked; }
    });
    $('#prop-reject', host)?.addEventListener('click', async () => {
        const reason = await dialog({ title: 'رفض العقار', message: 'سيصل سبب الرفض إلى المالك.', reason: true, reasonLabel: 'سبب الرفض', confirmText: 'رفض العقار', danger: true });
        if (!reason) return;
        try { await api('/admin/properties/' + p.id + '/cancel', { method: 'POST', body: { reason } }); toast('تم رفض العقار.'); closeModal(); afterMutation(); }
        catch (e) { toast(e.message, true); }
    });

    // Photos sit behind authentication: fetch each with the bearer token and show it as an object URL.
    $$('figure[data-photo-url]', host).forEach(async (fig) => {
        try {
            const file = await fetchBlobUrl(fig.dataset.photoUrl);
            if (!modalHost) return;
            fig.querySelector('.loading')?.remove();
            const img = new Image();
            img.src = file.url; img.alt = 'صورة العقار'; img.dataset.zoom = file.url;
            fig.prepend(img);
        } catch { const l = fig.querySelector('.loading'); if (l) l.textContent = 'تعذر التحميل'; }
    });
}

function zoom(src) {
    const host = document.createElement('div');
    host.className = 'overlay top lightbox';
    host.style.alignItems = 'center';
    host.innerHTML = `<img src="${src}" alt="">`;
    host.addEventListener('click', () => host.remove());
    document.body.appendChild(host);
}

/* =========================================================
 * Global event delegation
 * ======================================================= */
document.addEventListener('click', async (e) => {
    const t = e.target.closest('button, [data-open-property], [data-zoom]');
    if (!t) return;

    if (t.dataset.nav) return setView(t.dataset.nav);
    if (t.hasAttribute('data-close')) return closeModal();
    if (t.hasAttribute('data-close-menu')) return $('#shell').classList.remove('menu-open');
    if (t.dataset.zoom) return zoom(t.dataset.zoom);
    if (t.id === 'btn-menu') return $('#shell').classList.toggle('menu-open');
    if (t.id === 'btn-logout') return logout();
    if (t.id === 'btn-refresh') return afterMutation();

    if (t.dataset.pager) {
        const target = { reg: [state.reg, loadRegList], users: [state.users, loadUserList], props: [state.props, loadPropList] }[t.dataset.pager];
        target[0].page = Number(t.dataset.page);
        return target[1]();
    }
    if (t.dataset.ptab) { state.props.tab = t.dataset.ptab; state.props.page = 1; return renderProperties(); }
    if (t.dataset.reviewUser) return openUserModal(Number(t.dataset.reviewUser));
    if (t.dataset.blockUser) { if (await blockUser(Number(t.dataset.blockUser), t.dataset.name)) afterMutation(); return; }
    if (t.dataset.unblockUser) { if (await unblockUser(Number(t.dataset.unblockUser), t.dataset.name)) afterMutation(); return; }
    if (t.dataset.openProperty) return openPropertyModal(Number(t.dataset.openProperty));
});
// Rows and images use delegated clicks too (tr/img aren't <button>).
document.addEventListener('click', (e) => {
    const img = e.target.closest('img[data-zoom]');
    if (img) return zoom(img.dataset.zoom);
    const row = e.target.closest('tr[data-open-property]');
    if (row && !e.target.closest('button')) openPropertyModal(Number(row.dataset.openProperty));
});

/* =========================================================
 * Login screen
 * ======================================================= */
function renderLogin() {
    $('#app').innerHTML = `
        <main class="login">
            <div class="login-card">
                <div class="brand-mark">S</div>
                <h1>تسجيل دخول الإدارة</h1>
                <p>لوحة التحكم في تطبيق SMS Ark</p>
                <form id="login-form" novalidate>
                    <label class="field">البريد الإلكتروني<input class="input ltr" type="email" name="email" autocomplete="username" required autofocus></label>
                    <label class="field">كلمة المرور<input class="input" type="password" name="password" autocomplete="current-password" required></label>
                    <label class="remember"><input type="checkbox" name="remember"> تذكرني على هذا الجهاز</label>
                    <div class="form-error" id="login-error" hidden></div>
                    <button class="btn btn-primary" type="submit">دخول</button>
                </form>
            </div>
        </main>`;
    const form = $('#login-form');
    const err = $('#login-error');
    form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        err.hidden = true;
        const fd = new FormData(form);
        const email = String(fd.get('email') || '').trim();
        const password = String(fd.get('password') || '');
        const remember = fd.get('remember') === 'on';
        if (!email || !password) { err.textContent = 'أدخل البريد الإلكتروني وكلمة المرور.'; err.hidden = false; return; }
        const btn = $('button[type=submit]', form);
        btn.disabled = true; btn.textContent = 'جاري الدخول...';
        try {
            // 1) web session (opens /admin pages)  2) API token (used by the moderation endpoints)
            await send(U.sessionStore, { method: 'POST', body: { email, password, remember }, headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' } });
            try { await apiLogin(email, password); } catch { /* the dashboard will ask for the password again if this failed */ }
            window.location.href = U.home;
        } catch (e) {
            err.textContent = e.message;
            err.hidden = false;
            btn.disabled = false; btn.textContent = 'دخول';
        }
    });
}

/* =========================================================
 * Boot
 * ======================================================= */
if (!C.isAdmin) {
    renderLogin();
} else {
    const initial = (location.hash.match(/^#\/(\w+)/) || [])[1];
    state.view = VIEWS[initial] ? initial : 'overview';
    renderShell();
    window.addEventListener('hashchange', () => { const v = (location.hash.match(/^#\/(\w+)/) || [])[1]; if (VIEWS[v] && v !== state.view) setView(v, { push: false }); });
    setView(state.view, { push: false });
    // Ask for the password up-front if the API token is missing, so list views don't each stall on it.
    if (!Token.get()) requireToken().then(() => renderView());
}
})();
@endverbatim
    </script>
</body>
</html>
