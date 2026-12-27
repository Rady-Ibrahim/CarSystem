@extends('layouts.admin')

@section('title', 'الإعدادات')

@section('content')
    <section class="panel">
        <header class="panel-head">
            <h2>إعدادات المنصة</h2>
            @unless($isSuperAdmin)
                <span class="muted">وضع القراءة فقط — التعديل متاح للمشرف العام.</span>
            @endunless
        </header>

        <div class="alert alert-warning">
            المراجعة اليدوية للإعلانات إلزامية ولا يمكن تعطيلها. تغيير الحدود يسري فوراً بعد الحفظ ويُسجَّل في سجل التدقيق.
        </div>

        <form method="POST" action="{{ route('admin.settings.update') }}" class="form-grid">
            @csrf
            @method('PUT')
            <fieldset class="form-grid-inner" @disabled(! $isSuperAdmin)>
                @foreach($settings as $setting)
                    @php
                        $raw = $setting->value;
                        $val = is_array($raw) && array_key_exists('value', $raw) ? $raw['value'] : $raw;
                    @endphp
                    <label class="field">
                        <span>{{ $setting->description ?: $setting->key }}</span>
                        @if($setting->key === 'sms_rejection_enabled')
                            <select name="{{ $setting->key }}">
                                <option value="1" @selected((bool) $val)>{{ __('نعم') }}</option>
                                <option value="0" @selected(! (bool) $val)>{{ __('لا') }}</option>
                            </select>
                        @else
                            <input type="number" name="{{ $setting->key }}" value="{{ $val }}" min="0" step="1">
                        @endif
                        <small class="muted" dir="ltr">{{ $setting->key }}</small>
                    </label>
                @endforeach
            </fieldset>

            @if($isSuperAdmin)
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">حفظ الإعدادات</button>
                </div>
            @endif
        </form>
    </section>
@endsection
