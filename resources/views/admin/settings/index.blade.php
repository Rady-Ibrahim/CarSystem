@extends('layouts.admin')

@section('title', 'الإعدادات')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => 'الإعدادات']]" />
@endsection

@section('content')
    @php
        $groupLabels = [
            'media' => 'الوسائط والصور',
            'listings' => 'الإعلانات',
            'otp' => 'رموز التحقق (OTP)',
            'engagement' => 'التفاعل والبلاغات',
            'account' => 'الحساب',
            'notifications' => 'الإشعارات',
        ];
        $grouped = $settings->groupBy(fn ($setting) => $setting->group ?: 'general');
        $groups = collect(array_keys($groupLabels))->merge($grouped->keys())->unique();
    @endphp

    <div class="page-head">
        <div class="page-head-main">
            <span class="page-eyebrow"><x-admin.icon name="settings" :size="14" /> إعدادات المنصة</span>
            <h2 class="page-title">إعدادات المنصة</h2>
            <p class="page-subtitle">تحكم في حدود الصور والرموز والبلاغات والإشعارات. تُسجَّل كل عملية حفظ في سجل التدقيق.</p>
        </div>
        @unless($isSuperAdmin)
            <div class="page-actions">
                <span class="badge badge-neutral badge-plain">وضع القراءة فقط</span>
            </div>
        @endunless
    </div>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <h2>إعدادات المنصة</h2>
                @unless($isSuperAdmin)
                    <p class="panel-sub">وضع القراءة فقط — التعديل متاح للمشرف العام.</p>
                @endunless
            </div>
        </header>

        <div class="alert alert-warning" style="margin-bottom:16px;">
            <span class="alert-icon"><x-admin.icon name="alert-triangle" :size="19" /></span>
            <div class="alert-body">المراجعة اليدوية للإعلانات إلزامية ولا يمكن تعطيلها. تغيير الحدود يسري فوراً بعد الحفظ ويُسجَّل في سجل التدقيق.</div>
        </div>

        <form method="POST" action="{{ route('admin.settings.update') }}" class="form-stack">
            @csrf
            @method('PUT')
            <fieldset class="settings-fieldset" @disabled(! $isSuperAdmin)>
                <div class="settings-groups">
                    @foreach($groups as $group)
                        @continue(! $grouped->has($group))
                        <section class="settings-group">
                            <header class="settings-group-head">
                                <h3>{{ $groupLabels[$group] ?? $group }}</h3>
                                <code>{{ $group }}</code>
                            </header>
                            <div class="form-grid-inner">
                                @foreach($grouped->get($group) as $setting)
                                    @php
                                        $raw = $setting->value;
                                        $val = is_array($raw) && array_key_exists('value', $raw) ? $raw['value'] : $raw;
                                    @endphp
                                    <label class="field">
                                        <span>{{ $setting->description ?: $setting->key }}</span>
                                        @if($setting->key === 'sms_rejection_enabled')
                                            @php $selected = (string) old($setting->key, (bool) $val ? '1' : '0'); @endphp
                                            <select name="{{ $setting->key }}">
                                                <option value="1" @selected($selected === '1')>{{ __('نعم') }}</option>
                                                <option value="0" @selected($selected === '0')>{{ __('لا') }}</option>
                                            </select>
                                        @else
                                            <input type="number" name="{{ $setting->key }}" value="{{ old($setting->key, $val) }}" min="0" step="1">
                                        @endif
                                        <small class="muted" dir="ltr">{{ $setting->key }}</small>
                                    </label>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>
            </fieldset>

            @if($isSuperAdmin)
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <x-admin.icon name="check" :size="16" />
                        <span>حفظ الإعدادات</span>
                    </button>
                </div>
            @endif
        </form>
    </section>
@endsection
