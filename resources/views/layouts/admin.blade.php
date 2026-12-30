<!DOCTYPE html>
<html lang="ar" dir="rtl" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0a0f1c">
    <title>@yield('title', 'لوحة التحكم') — سوق السيارات</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css').'?v='.filemtime(public_path('css/admin.css')) }}">
    <script src="{{ asset('js/admin.js') }}"></script>
</head>
<body class="admin-body">
@php
    $currentAdmin = auth('admin')->user();
    $isSuper = $currentAdmin?->isSuperAdmin() ?? false;
@endphp
<a class="skip-link" href="#main-content">تخطي إلى المحتوى</a>
<div class="app-shell">
    <aside class="sidebar" id="admin-sidebar" aria-label="قائمة لوحة التحكم">
        <div class="sidebar-head">
            <a href="{{ route('admin.dashboard') }}" class="brand">
                <span class="brand-mark"><x-admin.icon name="car" :size="24" /></span>
                <span class="brand-text">
                    <strong>سوق السيارات</strong>
                    <small>لوحة التحكم</small>
                </span>
            </a>
            <button type="button" class="icon-btn sidebar-close" data-sidebar-close aria-label="إغلاق القائمة">
                <x-admin.icon name="x" />
            </button>
        </div>

        <nav class="nav" aria-label="التنقل الرئيسي">
            <div class="nav-group">
                <span class="nav-label">الإدارة</span>
                <a href="{{ route('admin.dashboard') }}" class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>
                    <span class="nav-icon"><x-admin.icon name="dashboard" /></span>
                    <span>النظرة العامة</span>
                </a>
                <a href="{{ route('admin.listings.index', ['status' => 'pending']) }}" class="nav-link {{ request()->routeIs('admin.listings.*') && request('status') === 'pending' ? 'active' : '' }}" @if(request()->routeIs('admin.listings.*') && request('status') === 'pending') aria-current="page" @endif>
                    <span class="nav-icon"><x-admin.icon name="clock" /></span>
                    <span>طابور المراجعة</span>
                </a>
                <a href="{{ route('admin.listings.index') }}" class="nav-link {{ request()->routeIs('admin.listings.*') && request('status') !== 'pending' ? 'active' : '' }}" @if(request()->routeIs('admin.listings.*') && request('status') !== 'pending') aria-current="page" @endif>
                    <span class="nav-icon"><x-admin.icon name="list" /></span>
                    <span>كل الإعلانات</span>
                </a>
                <a href="{{ route('admin.reports.index') }}" class="nav-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}" @if(request()->routeIs('admin.reports.*')) aria-current="page" @endif>
                    <span class="nav-icon"><x-admin.icon name="flag" /></span>
                    <span>البلاغات</span>
                </a>
                <a href="{{ route('admin.users.index') }}" class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}" @if(request()->routeIs('admin.users.*')) aria-current="page" @endif>
                    <span class="nav-icon"><x-admin.icon name="users" /></span>
                    <span>المستخدمون</span>
                </a>
            </div>

            <div class="nav-group">
                <span class="nav-label">الكتالوج</span>
                @foreach(['governorates' => ['المحافظات', 'map'], 'areas' => ['المناطق', 'layers'], 'brands' => ['الماركات', 'building'], 'models' => ['الموديلات', 'car']] as $catKey => $catMeta)
                    <a href="{{ route('admin.catalog.index', ['type' => $catKey]) }}" class="nav-link {{ request()->routeIs('admin.catalog.index') && request('type') === $catKey ? 'active' : '' }}" @if(request()->routeIs('admin.catalog.index') && request('type') === $catKey) aria-current="page" @endif>
                        <span class="nav-icon"><x-admin.icon :name="$catMeta[1]" /></span>
                        <span>{{ $catMeta[0] }}</span>
                    </a>
                @endforeach
                <a href="{{ route('admin.catalog.options', ['kind' => 'colors']) }}" class="nav-link {{ request()->routeIs('admin.catalog.options') ? 'active' : '' }}" @if(request()->routeIs('admin.catalog.options')) aria-current="page" @endif>
                    <span class="nav-icon"><x-admin.icon name="sliders" /></span>
                    <span>الخيارات</span>
                </a>
            </div>

            <div class="nav-group">
                <span class="nav-label">النظام</span>
                <a href="{{ route('admin.settings.index') }}" class="nav-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}" @if(request()->routeIs('admin.settings.*')) aria-current="page" @endif>
                    <span class="nav-icon"><x-admin.icon name="settings" /></span>
                    <span>الإعدادات</span>
                </a>
                @if($isSuper)
                    <span class="nav-label nav-label-sub">الإشراف الأعلى</span>
                    <a href="{{ route('admin.feature-flags.index') }}" class="nav-link {{ request()->routeIs('admin.feature-flags.*') ? 'active' : '' }}" @if(request()->routeIs('admin.feature-flags.*')) aria-current="page" @endif>
                        <span class="nav-icon"><x-admin.icon name="toggle" /></span>
                        <span>مفاتيح الميزات</span>
                    </a>
                    <a href="{{ route('admin.imports.index') }}" class="nav-link {{ request()->routeIs('admin.imports.*') ? 'active' : '' }}" @if(request()->routeIs('admin.imports.*')) aria-current="page" @endif>
                        <span class="nav-icon"><x-admin.icon name="upload" /></span>
                        <span>استيراد الكتالوج</span>
                    </a>
                    <a href="{{ route('admin.audit-logs.index') }}" class="nav-link {{ request()->routeIs('admin.audit-logs.*') ? 'active' : '' }}" @if(request()->routeIs('admin.audit-logs.*')) aria-current="page" @endif>
                        <span class="nav-icon"><x-admin.icon name="history" /></span>
                        <span>سجل التدقيق</span>
                    </a>
                    <a href="{{ route('admin.admins.index') }}" class="nav-link {{ request()->routeIs('admin.admins.*') ? 'active' : '' }}" @if(request()->routeIs('admin.admins.*')) aria-current="page" @endif>
                        <span class="nav-icon"><x-admin.icon name="shield" /></span>
                        <span>المشرفون</span>
                    </a>
                @endif
            </div>
        </nav>

        <div class="sidebar-foot">
            <div class="sidebar-foot-card">
                <span class="status-dot" aria-hidden="true"></span>
                <div>
                    <strong>{{ $isSuper ? 'مشرف عام' : 'مراجع' }}</strong>
                    <small>المرحلة الأولى · الإدارة الأساسية</small>
                </div>
            </div>
        </div>
    </aside>

    <button type="button" class="sidebar-overlay" data-sidebar-overlay aria-label="إغلاق القائمة" tabindex="-1"></button>

    <div class="main">
        <header class="topbar">
            <div class="topbar-start">
                <button type="button" class="icon-btn topbar-menu" data-sidebar-toggle aria-label="فتح القائمة" aria-controls="admin-sidebar" aria-expanded="false">
                    <x-admin.icon name="menu" :size="20" />
                </button>
                <div class="topbar-title-group">
                    <h1 class="topbar-title">@yield('title', 'لوحة التحكم')</h1>
                    @hasSection('breadcrumbs')
                        <div class="topbar-breadcrumbs">@yield('breadcrumbs')</div>
                    @endif
                </div>
            </div>
            <div class="topbar-tools">
                <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="التبديل إلى الوضع الفاتح" aria-pressed="false">
                    <span class="theme-icon theme-icon-dark"><x-admin.icon name="sun" :size="19" /></span>
                    <span class="theme-icon theme-icon-light"><x-admin.icon name="moon" :size="19" /></span>
                </button>
                <div class="user-chip">
                    <span class="avatar" aria-hidden="true">{{ mb_substr($currentAdmin?->name ?? 'م', 0, 1) }}</span>
                    <span class="user-meta">
                        <strong>{{ $currentAdmin?->name }}</strong>
                        <small>{{ $isSuper ? 'مشرف عام' : 'مراجع' }}</small>
                    </span>
                </div>
                <form method="POST" action="{{ route('admin.logout') }}" class="logout-form">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-small" title="تسجيل الخروج">
                        <x-admin.icon name="logout" :size="16" />
                        <span class="hide-sm">تسجيل الخروج</span>
                    </button>
                </form>
            </div>
        </header>

        <main class="content" id="main-content">
            @if(session('status'))
                <div class="alert alert-success" role="status" data-alert>
                    <span class="alert-icon"><x-admin.icon name="check-circle" :size="19" /></span>
                    <div class="alert-body">{{ session('status') }}</div>
                    <button type="button" class="alert-close" data-alert-close aria-label="إغلاق التنبيه"><x-admin.icon name="x" :size="16" /></button>
                </div>
            @endif
            @if($errors->any())
                <div class="alert alert-error" role="alert" data-alert>
                    <span class="alert-icon"><x-admin.icon name="alert-circle" :size="19" /></span>
                    <div class="alert-body">
                        <strong>تعذّر إتمام العملية</strong>
                        <ul>
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <button type="button" class="alert-close" data-alert-close aria-label="إغلاق التنبيه"><x-admin.icon name="x" :size="16" /></button>
                </div>
            @endif
            @yield('content')
        </main>

        <footer class="admin-footer">
            <span>© {{ date('Y') }} سوق السيارات — لوحة التحكم</span>
            <span class="admin-footer-sep" aria-hidden="true">·</span>
            <span>المرحلة الأولى</span>
        </footer>
    </div>
</div>

<dialog id="confirm-dialog" class="modal" aria-labelledby="confirm-title">
    <div class="modal-card modal-card-sm">
        <div class="modal-head">
            <div class="modal-head-main">
                <span class="modal-icon modal-icon-danger"><x-admin.icon name="alert-triangle" :size="20" /></span>
                <h2 id="confirm-title" class="modal-title">تأكيد الإجراء</h2>
            </div>
            <button type="button" class="modal-close" data-modal-close aria-label="إغلاق">
                <x-admin.icon name="x" />
            </button>
        </div>
        <div class="modal-body">
            <p id="confirm-message" class="modal-text"></p>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button>
            <button type="button" class="btn btn-danger" id="confirm-submit">تأكيد</button>
        </div>
    </div>
</dialog>

<dialog id="lightbox" class="lightbox" aria-label="عرض الصورة">
    <button type="button" class="lightbox-close" data-modal-close aria-label="إغلاق الصورة">
        <x-admin.icon name="x" :size="22" />
    </button>
    <figure class="lightbox-figure">
        <img id="lightbox-image" src="" alt="">
        <figcaption id="lightbox-caption"></figcaption>
    </figure>
</dialog>
</body>
</html>
