<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'لوحة التحكم') — سوق السيارات</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body>
@php
    $currentAdmin = auth('admin')->user();
    $isSuper = $currentAdmin?->isSuperAdmin() ?? false;
@endphp
<div class="app-shell">
    <aside class="sidebar">
        <div class="brand">
            <span class="brand-mark">س</span>
            <div>
                <strong>سوق السيارات</strong>
                <small>لوحة التحكم</small>
            </div>
        </div>
        <nav class="nav">
            <span class="nav-label">الإدارة</span>
            <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">النظرة العامة</a>
            <a href="{{ route('admin.listings.index', ['status' => 'pending']) }}" class="{{ request()->routeIs('admin.listings.*') && request('status') === 'pending' ? 'active' : '' }}">طابور المراجعة</a>
            <a href="{{ route('admin.listings.index') }}" class="{{ request()->routeIs('admin.listings.*') && request('status') !== 'pending' ? 'active' : '' }}">كل الإعلانات</a>
            <a href="{{ route('admin.reports.index') }}" class="{{ request()->routeIs('admin.reports.*') ? 'active' : '' }}">البلاغات</a>
            <a href="{{ route('admin.users.index') }}" class="{{ request()->routeIs('admin.users.*') ? 'active' : '' }}">المستخدمون</a>
            <span class="nav-label">الكتالوج</span>
            @foreach(['governorates' => 'المحافظات', 'areas' => 'المناطق', 'brands' => 'الماركات', 'models' => 'الموديلات'] as $catKey => $catLabel)
                <a href="{{ route('admin.catalog.index', ['type' => $catKey]) }}" class="{{ request()->routeIs('admin.catalog.index') && request('type') === $catKey ? 'active' : '' }}">{{ $catLabel }}</a>
            @endforeach
            <a href="{{ route('admin.catalog.options', ['kind' => 'colors']) }}" class="{{ request()->routeIs('admin.catalog.options') ? 'active' : '' }}">الخيارات</a>
            <span class="nav-label">الإعدادات</span>
            <a href="{{ route('admin.settings.index') }}" class="{{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">الإعدادات</a>
            @if($isSuper)
                <span class="nav-label">الإشراف الأعلى</span>
                <a href="{{ route('admin.feature-flags.index') }}" class="{{ request()->routeIs('admin.feature-flags.*') ? 'active' : '' }}">الميزات</a>
                <a href="{{ route('admin.imports.index') }}" class="{{ request()->routeIs('admin.imports.*') ? 'active' : '' }}">استيراد الكتالوج</a>
                <a href="{{ route('admin.audit-logs.index') }}" class="{{ request()->routeIs('admin.audit-logs.*') ? 'active' : '' }}">سجل التدقيق</a>
                <a href="{{ route('admin.admins.index') }}" class="{{ request()->routeIs('admin.admins.*') ? 'active' : '' }}">المشرفون</a>
            @endif
        </nav>
    </aside>
    <div class="main">
        <header class="topbar">
            <h1 class="topbar-title">@yield('title', 'لوحة التحكم')</h1>
            <div class="topbar-user">
                <div class="user-chip">
                    <strong>{{ $currentAdmin?->name }}</strong>
                    <small>{{ $isSuper ? 'مشرف عام' : 'مراجع' }}</small>
                </div>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-ghost">تسجيل الخروج</button>
                </form>
            </div>
        </header>
        <main class="content">
            @if(session('status'))
                <div class="alert alert-success">{{ session('status') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-error">
                    <ul>
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
<script src="{{ asset('js/admin.js') }}" defer></script>
</body>
</html>
