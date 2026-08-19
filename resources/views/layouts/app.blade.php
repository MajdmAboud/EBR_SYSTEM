<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'EBR') — نظام السجل الإلكتروني للتحضيرة</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/css/bootstrap.rtl.min.css') }}">
    <style>
        :root {
            --ebr-sidebar-w: 268px;
            --ebr-sidebar-bg: linear-gradient(180deg, #0f2744 0%, #16355c 100%);
            --ebr-primary: #1d5fa6;
            --ebr-primary-dark: #164a80;
            --ebr-content-max: 1200px;
        }
        body {
            background: #f1f4f9;
            color: #1e293b;
        }
        .app-wrapper { min-height: 100vh; }

        /* ── الشريط الجانبي (يمين في RTL) ─────────────────── */
        .sidebar {
            width: var(--ebr-sidebar-w);
            flex-shrink: 0;
            min-height: 100vh;
            background: var(--ebr-sidebar-bg);
            display: flex;
            flex-direction: column;
            position: sticky;
            top: 0;
            height: 100vh;
            overflow-y: auto;
        }
        .sidebar-brand {
            color: #fff;
            font-weight: 700;
            font-size: 1.15rem;
            letter-spacing: .3px;
            display: flex;
            align-items: center;
            gap: .6rem;
        }
        .sidebar-brand:hover { color: #fff; }
        .sidebar-brand .brand-mark {
            width: 38px; height: 38px;
            background: rgba(255,255,255,.14);
            border: 1px solid rgba(255,255,255,.2);
            border-radius: 10px;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .sidebar-section {
            color: #8ba6c9;
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .6px;
            padding: 1rem 1.25rem .35rem;
        }
        .sidebar .nav-link {
            color: #c3d4e8;
            display: flex;
            align-items: center;
            gap: .7rem;
            padding: .55rem 1.25rem;
            border-radius: 8px;
            margin: .1rem .75rem;
            font-size: .92rem;
            transition: background .15s ease, color .15s ease;
        }
        .sidebar .nav-link:hover { color: #fff; background: rgba(255,255,255,.09); }
        .sidebar .nav-link.active {
            color: #fff;
            background: rgba(255,255,255,.16);
            font-weight: 600;
            box-shadow: inset 0 0 0 1px rgba(255,255,255,.12);
        }
        .sidebar .nav-link svg { flex-shrink: 0; opacity: .9; }
        .sidebar-footer {
            margin-top: auto;
            padding: 1rem 1.25rem;
            border-top: 1px solid rgba(255,255,255,.1);
        }
        .sidebar-footer .btn {
            width: 100%;
            color: #e2e8f0;
            border-color: rgba(255,255,255,.25);
            display: flex; align-items: center; justify-content: center; gap: .5rem;
        }
        .sidebar-footer .btn:hover { background: rgba(255,255,255,.1); color: #fff; }
        @media (max-width: 991.98px) {
            .sidebar { position: relative; height: auto; min-height: auto; width: 100%; }
        }

        /* ── منطقة المحتوى (وسط الشاشة) ─────────────────── */
        .content-area { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; }
        .content-wrap {
            width: 100%;
            max-width: var(--ebr-content-max);
            margin-inline: auto;
            padding: 1.25rem 1.25rem 2.5rem;
            flex: 1 1 auto;
        }
        .topbar {
            background: #fff;
            border-bottom: 1px solid #e2e8f0;
            padding: .65rem 1.25rem;
        }
        .topbar-inner {
            width: 100%;
            max-width: var(--ebr-content-max);
            margin-inline: auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
        }
        .topbar .user-chip {
            display: flex; align-items: center; gap: .6rem;
        }
        .avatar {
            width: 34px; height: 34px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--ebr-primary), #3d82cf);
            color: #fff;
            display: inline-flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: .85rem;
        }
        .topbar .role-label { font-weight: 600; color: #334155; font-size: .88rem; }

        /* ── لمسات التصميم ──────────────────────────────── */
        .page-heading { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: 1.1rem; }
        .page-heading h1 { font-size: 1.3rem; font-weight: 700; color: #0f2744; margin: 0; }
        .card {
            border: 0;
            border-radius: .75rem;
            box-shadow: 0 1px 2px rgba(15,39,68,.06), 0 4px 14px rgba(15,39,68,.05);
        }
        .card-header {
            background: transparent;
            border-bottom: 1px solid #eef1f6;
            font-weight: 600;
            color: #334155;
        }
        .btn-primary {
            --bs-btn-bg: var(--ebr-primary);
            --bs-btn-border-color: var(--ebr-primary);
            --bs-btn-hover-bg: var(--ebr-primary-dark);
            --bs-btn-hover-border-color: var(--ebr-primary-dark);
            --bs-btn-active-bg: var(--ebr-primary-dark);
            --bs-btn-active-border-color: var(--ebr-primary-dark);
        }
        .stat-card {
            border-radius: .75rem;
            padding: 1.1rem;
            color: #fff;
            display: flex; align-items: center; gap: .9rem;
        }
        .stat-card .stat-ico {
            width: 46px; height: 46px; border-radius: 12px;
            background: rgba(255,255,255,.18);
            display: inline-flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }
        .stat-card .stat-num { font-size: 1.55rem; font-weight: 700; line-height: 1.1; }
        .stat-card .stat-lbl { font-size: .8rem; opacity: .92; }
        .bg-grad-blue { background: linear-gradient(135deg, #1d5fa6, #3d82cf); }
        .bg-grad-teal { background: linear-gradient(135deg, #0e7490, #22a7c3); }
        .bg-grad-green { background: linear-gradient(135deg, #15803d, #34a567); }
        .bg-grad-amber { background: linear-gradient(135deg, #b45309, #e0873a); }
    </style>
    @yield('styles')
</head>
<body>
<div class="app-wrapper d-flex">
    @auth
    <aside class="sidebar">
        <div class="p-3 d-flex justify-content-between align-items-center">
            <a class="sidebar-brand" href="{{ route('dashboard') }}">
                <span class="brand-mark">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3H5a2 2 0 0 0-2 2v4m6-6h10a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/></svg>
                </span>
                EBR
            </a>
            <button class="navbar-toggler text-white border-0 p-1" type="button" data-bs-toggle="collapse" data-bs-target="#sideMenu" aria-label="القائمة">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>
        </div>

        <div class="collapse navbar-collapse flex-column" id="sideMenu">
            <div class="sidebar-section">الرئيسية</div>
            <ul class="navbar-nav flex-column w-100">
                <li class="nav-item"><a class="nav-link @yield('nav-dashboard')" href="{{ route('dashboard') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>
                    لوحة التحكم</a></li>
            </ul>

            @if(auth()->user()->hasPermission('products.view') || auth()->user()->hasPermission('materials.view') || auth()->user()->hasPermission('equipment.view'))
            <div class="sidebar-section">البيانات الأساسية</div>
            <ul class="navbar-nav flex-column w-100">
                @if(auth()->user()->hasPermission('products.view'))
                <li class="nav-item"><a class="nav-link @yield('nav-products')" href="{{ route('products.index') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                    المنتجات</a></li>
                @endif
                @if(auth()->user()->hasPermission('materials.view'))
                <li class="nav-item"><a class="nav-link @yield('nav-materials')" href="{{ route('materials.index') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                    المواد الخام</a></li>
                @endif
                @if(auth()->user()->hasPermission('equipment.view'))
                <li class="nav-item"><a class="nav-link @yield('nav-equipment')" href="{{ route('equipment.index') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
                    المعدات</a></li>
                @endif
            </ul>
            @endif

            <div class="sidebar-section">التشغيل</div>
            <ul class="navbar-nav flex-column w-100">
                @if(auth()->user()->hasPermission('batches.view'))
                <li class="nav-item"><a class="nav-link @yield('nav-batches')" href="{{ route('batches.index') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
                    سجلات التحضيرة</a></li>
                @endif
                @if(auth()->user()->hasPermission('deviations.view'))
                <li class="nav-item"><a class="nav-link @yield('nav-deviations')" href="{{ route('deviations.index') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    الانحرافات</a></li>
                @endif
            </ul>

            @if(auth()->user()->hasPermission('audit.view') || auth()->user()->hasPermission('reports.view'))
            <div class="sidebar-section">المتابعة</div>
            <ul class="navbar-nav flex-column w-100">
                @if(auth()->user()->hasPermission('audit.view'))
                <li class="nav-item"><a class="nav-link @yield('nav-audit')" href="{{ route('audit.index') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
                    سجل التدقيق</a></li>
                @endif
                @if(auth()->user()->hasPermission('reports.view'))
                <li class="nav-item"><a class="nav-link @yield('nav-reports')" href="{{ route('reports.index') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
                    التقارير</a></li>
                @endif
            </ul>
            @endif

            @if(auth()->user()->hasPermission('users.manage'))
            <div class="sidebar-section">الإدارة</div>
            <ul class="navbar-nav flex-column w-100">
                <li class="nav-item"><a class="nav-link @yield('nav-users')" href="{{ route('users.index') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    المستخدمون والأدوار</a></li>
            </ul>
            @endif
        </div>

        <div class="sidebar-footer">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="btn btn-sm">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                    تسجيل الخروج
                </button>
            </form>
        </div>
    </aside>
    @endauth

    <div class="content-area">
        @auth
        <div class="topbar">
            <div class="topbar-inner">
                <div></div>
                <div class="user-chip">
                    <div class="text-end">
                        <div class="role-label">{{ auth()->user()->name }}</div>
                        <div class="text-muted small">{{ auth()->user()->role?->label }}</div>
                    </div>
                    <span class="avatar">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                </div>
            </div>
        </div>
        @endauth

        <div class="content-wrap">
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </div>
    </div>
</div>
<script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
@yield('scripts')
</body>
</html>
