<!DOCTYPE html>
<html lang="ar" dir="rtl" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0a0f1c">
    <title>{{ __('admin.auth.login_title') }} — سوق السيارات</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
    <script src="{{ asset('js/admin.js') }}"></script>
</head>
<body class="login-page">
<button type="button" class="icon-btn login-theme-toggle" data-theme-toggle aria-label="التبديل إلى الوضع الفاتح" aria-pressed="false">
    <span class="theme-icon theme-icon-dark"><x-admin.icon name="sun" :size="19" /></span>
    <span class="theme-icon theme-icon-light"><x-admin.icon name="moon" :size="19" /></span>
</button>

<main class="login-shell">
    <aside class="login-aside">
        <div class="brand">
            <span class="brand-mark"><x-admin.icon name="car" :size="24" /></span>
            <span class="brand-text">
                <strong>سوق السيارات</strong>
                <small>لوحة التحكم</small>
            </span>
        </div>

        <div class="login-aside-body">
            <span class="login-aside-eyebrow">
                <x-admin.icon name="shield-check" :size="14" />
                إدارة آمنة وموثوقة
            </span>
            <h2 class="login-aside-title">تحكّم كامل في <span>سوق السيارات</span> من مكان واحد</h2>
            <p class="login-aside-text">راجع الإعلانات، تابع البلاغات، وأدر الكتالوج والإعدادات مع سجل تدقيق كامل لكل إجراء.</p>
            <ul class="login-feature-list">
                <li><x-admin.icon name="check-circle" :size="16" /> طابور مراجعة منظّم للإعلانات الجديدة</li>
                <li><x-admin.icon name="check-circle" :size="16" /> متابعة البلاغات واتخاذ الإجراءات بسرعة</li>
                <li><x-admin.icon name="check-circle" :size="16" /> إدارة المحافظات والماركات والموديلات</li>
            </ul>
        </div>

        <p class="login-aside-foot">المرحلة الأولى · منصة إعلانات السيارات</p>
    </aside>

    <section class="login-card" aria-labelledby="login-title">
        <header class="login-card-head">
            <h1 id="login-title">{{ __('admin.auth.login_title') }}</h1>
            <p>أدخل بيانات حساب المشرف للوصول إلى لوحة الإدارة.</p>
        </header>

        @if($errors->any())
            <div class="alert alert-error" role="alert" data-alert>
                <span class="alert-icon"><x-admin.icon name="alert-circle" :size="19" /></span>
                <div class="alert-body">
                    <ul>
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.login.submit') }}" class="form-stack">
            @csrf
            <label class="field">
                <span>{{ __('admin.auth.email') }}</span>
                <span class="input-group">
                    <span class="input-icon"><x-admin.icon name="mail" :size="17" /></span>
                    <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" dir="ltr" placeholder="name@example.com" class="has-toggle">
                </span>
            </label>
            <label class="field">
                <span>{{ __('admin.auth.password') }}</span>
                <span class="input-group">
                    <span class="input-icon"><x-admin.icon name="lock" :size="17" /></span>
                    <input type="password" name="password" id="admin-password" required autocomplete="current-password" dir="ltr" placeholder="••••••••" class="has-toggle">
                    <button type="button" class="password-toggle" data-password-toggle="admin-password" aria-label="إظهار كلمة المرور" aria-pressed="false">
                        <span class="when-hidden"><x-admin.icon name="eye" :size="17" /></span>
                        <span class="when-visible"><x-admin.icon name="eye-off" :size="17" /></span>
                    </button>
                </span>
            </label>
            <label class="checkbox">
                <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                <span>{{ __('admin.auth.remember') }}</span>
            </label>
            <button type="submit" class="btn btn-primary btn-block">
                <x-admin.icon name="logout" :size="17" />
                <span>{{ __('admin.auth.login') }}</span>
            </button>
        </form>

        <p class="login-foot">الوصول مخصص للمشرفين المصرح لهم فقط، وتُسجَّل جميع عمليات الدخول في سجل التدقيق.</p>
    </section>
</main>
</body>
</html>
