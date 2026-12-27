<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('admin.auth.login_title') }} — سوق السيارات</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body class="login-page">
<div class="login-card">
    <div class="brand login-brand">
        <span class="brand-mark">س</span>
        <div>
            <strong>سوق السيارات</strong>
            <small>{{ __('admin.auth.login_title') }}</small>
        </div>
    </div>
    @if($errors->any())
        <div class="alert alert-error">
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    <form method="POST" action="{{ route('admin.login.submit') }}" class="form-stack">
        @csrf
        <label class="field">
            <span>{{ __('admin.auth.email') }}</span>
            <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" dir="ltr">
        </label>
        <label class="field">
            <span>{{ __('admin.auth.password') }}</span>
            <input type="password" name="password" required autocomplete="current-password" dir="ltr">
        </label>
        <label class="checkbox">
            <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
            <span>{{ __('admin.auth.remember') }}</span>
        </label>
        <button type="submit" class="btn btn-primary btn-block">{{ __('admin.auth.login') }}</button>
    </form>
</div>
</body>
</html>
