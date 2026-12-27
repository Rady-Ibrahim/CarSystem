@extends('layouts.admin')

@section('title', __('admin.listings.details'))

@section('content')
    @php
        $isSuper = auth('admin')->user()?->isSuperAdmin() ?? false;
        $ownerPhone = $listing->user?->phone;
        $plate = $listing->plate_number;
        $vin = $listing->vin;
        $mask = fn (?string $value) => ($value === null || $value === '')
            ? '—'
            : substr($value, 0, 3).'****'.substr($value, -2);
        $shownPhone = $revealed['phone'] ?? ($ownerPhone ? substr($ownerPhone, 0, 5).'****'.substr($ownerPhone, -2) : '—');
        $shownPlate = $revealed['plate_number'] ?? $mask($plate);
        $shownVin = $revealed['vin'] ?? $mask($vin);
    @endphp

    <div class="page-head">
        <a href="{{ route('admin.listings.index') }}" class="btn btn-ghost">{{ __('admin.listings.back') }}</a>
        @if($listing->trashed())
            <span class="badge badge-deleted">محذوف من المالك</span>
        @endif
    </div>

    @if($revealed)
        <div class="alert alert-warning">تم كشف البيانات الحساسة لهذه الجلسة فقط وتم تسجيل ذلك في سجل التدقيق.</div>
    @endif

    <div class="grid-2">
        <section class="panel">
            <header class="panel-head">
                <h2>{{ $listing->title ?? 'بدون عنوان' }}</h2>
                <span class="badge badge-{{ $listing->status->value }}">{{ $listing->status->label() }}</span>
            </header>
            <dl class="details">
                <dt>المعرّف</dt><dd dir="ltr">{{ $listing->public_id }}</dd>
                <dt>النوع</dt><dd>{{ $listing->type?->value === 'car' ? 'سيارة' : ($listing->type?->value ?? '—') }}</dd>
                <dt>{{ __('admin.listings.price') }}</dt><dd>{{ number_format((float) $listing->price) }} ج.م</dd>
                <dt>{{ __('admin.listings.vehicle') }}</dt>
                <dd>{{ trim(($listing->brand?->name_ar ?? '').' '.($listing->model?->name_ar ?? '')) ?: '—' }} — {{ $listing->year }}</dd>
                <dt>العداد</dt><dd>{{ number_format((int) $listing->mileage) }} كم</dd>
                <dt>{{ __('admin.listings.location') }}</dt>
                <dd>{{ $listing->governorate?->name_ar ?? '—' }} — {{ $listing->area?->name_ar ?? '—' }}</dd>
                <dt>اللون</dt><dd>{{ $listing->color?->name_ar ?? '—' }}</dd>
                <dt>الهيكل</dt><dd>{{ $listing->bodyType?->name_ar ?? '—' }}</dd>
                <dt>الوقود</dt><dd>{{ $listing->fuelType?->name_ar ?? '—' }}</dd>
                <dt>ناقل الحركة</dt><dd>{{ $listing->transmission?->name_ar ?? '—' }}</dd>
                <dt>الحالة</dt><dd>{{ $listing->condition?->name_ar ?? '—' }}</dd>
                <dt>المشاهدات</dt><dd>{{ number_format((int) $listing->views_count) }}</dd>
                <dt>المفضلة</dt><dd>{{ number_format((int) $listing->favourites_count) }}</dd>
                <dt>البلاغات</dt><dd>{{ number_format((int) $listing->reports_count) }}</dd>
                <dt>إصدار المحتوى</dt><dd>{{ (int) $listing->content_version }}</dd>
                <dt>{{ __('admin.listings.submitted_at') }}</dt><dd dir="ltr">{{ $listing->submitted_at?->format('Y-m-d H:i') ?? '—' }}</dd>
                <dt>تاريخ النشر الأول</dt><dd dir="ltr">{{ $listing->first_published_at?->format('Y-m-d H:i') ?? '—' }}</dd>
                <dt>ينتهي في</dt><dd dir="ltr">{{ $listing->expires_at?->format('Y-m-d H:i') ?? '—' }}</dd>
                <dt>سبب الرفض</dt><dd>{{ $listing->rejection_reason_code ? ($rejectionReasons[$listing->rejection_reason_code] ?? $listing->rejection_reason_code) : '—' }}</dd>
                <dt>ملاحظة الإشراف</dt><dd>{{ $listing->moderation_note ?? '—' }}</dd>
            </dl>
            <div class="description">
                <h3>الوصف</h3>
                <p>{{ $listing->description ?? '—' }}</p>
            </div>
        </section>

        <div class="stack">
            <section class="panel">
                <header class="panel-head">
                    <h2>البيانات الحساسة</h2>
                    @if(! $revealed && $isSuper)
                        <form method="POST" action="{{ route('admin.listings.reveal', $listing->public_id) }}" class="inline-form">
                            @csrf
                            <input type="text" name="reason" placeholder="سبب الكشف (اختياري)" maxlength="255">
                            <button type="submit" class="btn btn-warning">كشف البيانات</button>
                        </form>
                    @endif
                </header>
                <dl class="details">
                    <dt>هاتف البائع</dt><dd dir="ltr">{{ $shownPhone }}</dd>
                    <dt>{{ __('admin.listings.plate') }}</dt><dd>{{ $shownPlate }}</dd>
                    <dt>{{ __('admin.listings.vin') }}</dt><dd dir="ltr">{{ $shownVin }}</dd>
                </dl>
                @unless($revealed || $isSuper)
                    <p class="muted">{{ __('admin.listings.sensitive_note') }}</p>
                @endunless
            </section>

            <section class="panel">
                <header class="panel-head">
                    <h2>الصور ({{ $listing->images->count() }})</h2>
                </header>
                @if($listing->images->isEmpty())
                    <p class="empty">لا توجد صور.</p>
                @else
                    <div class="image-grid">
                        @foreach($listing->images as $image)
                            @php $thumb = $image->urlFor('thumb'); @endphp
                            <figure class="image-tile status-{{ $image->processing_status->value }}">
                                @if($thumb)
                                    <a href="{{ $image->urlFor('large') ?? $thumb }}" target="_blank" rel="noopener">
                                        <img src="{{ $thumb }}" alt="صورة الإعلان" loading="lazy">
                                    </a>
                                @else
                                    <div class="image-placeholder">{{ $image->processing_status->value }}</div>
                                @endif
                                <figcaption>
                                    <span>#{{ $image->sort_order + 1 }}</span>
                                    @if($image->is_primary) <span class="badge badge-published">رئيسية</span> @endif
                                    <span class="muted">{{ $image->processing_status->value }}</span>
                                    @if($image->failure_code) <small class="danger">{{ $image->failure_code }}</small> @endif
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="panel">
                <header class="panel-head">
                    <h2>إجراءات الإشراف</h2>
                </header>
                <div class="action-stack">
                    @if($listing->status->canTransitionTo(\App\Domain\Listings\Enums\ListingStatus::Published))
                        <form method="POST" action="{{ route('admin.listings.approve', $listing->public_id) }}" class="action-form">
                            @csrf
                            <input type="hidden" name="content_version" value="{{ (int) $listing->content_version }}">
                            <button type="submit" class="btn btn-success">موافقة ونشر</button>
                        </form>
                    @endif

                    @if($listing->status->canTransitionTo(\App\Domain\Listings\Enums\ListingStatus::Suspended))
                        <form method="POST" action="{{ route('admin.listings.suspend', $listing->public_id) }}" class="action-form">
                            @csrf
                            <label class="field">
                                <span>سبب التعليق</span>
                                <textarea name="moderation_note" rows="2" required maxlength="500"></textarea>
                            </label>
                            <button type="submit" class="btn btn-warning">تعليق الإعلان</button>
                        </form>
                    @endif

                    @if($listing->status->canTransitionTo(\App\Domain\Listings\Enums\ListingStatus::Rejected))
                        <form method="POST" action="{{ route('admin.listings.reject', $listing->public_id) }}" class="action-form">
                            @csrf
                            <input type="hidden" name="content_version" value="{{ (int) $listing->content_version }}">
                            <label class="field">
                                <span>{{ __('admin.listings.rejection_reason') }}</span>
                                <select name="rejection_reason_code" required>
                                    @foreach($rejectionReasons as $code => $label)
                                        <option value="{{ $code }}" @selected(old('rejection_reason_code') === $code)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="field">
                                <span>{{ __('admin.listings.moderation_note') }}</span>
                                <textarea name="moderation_note" rows="2" maxlength="500"></textarea>
                            </label>
                            <button type="submit" class="btn btn-danger">{{ __('admin.listings.confirm_reject') }}</button>
                        </form>
                    @endif

                    @if($listing->status->canTransitionTo(\App\Domain\Listings\Enums\ListingStatus::Deleted))
                        <form method="POST" action="{{ route('admin.listings.destroy', $listing->public_id) }}" class="action-form" data-confirm="هل أنت متأكد من حذف الإعلان؟">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-ghost-danger">حذف الإعلان</button>
                        </form>
                    @endif

                    @if(! $listing->status->canTransitionTo(\App\Domain\Listings\Enums\ListingStatus::Published)
                        && ! $listing->status->canTransitionTo(\App\Domain\Listings\Enums\ListingStatus::Suspended)
                        && ! $listing->status->canTransitionTo(\App\Domain\Listings\Enums\ListingStatus::Rejected)
                        && ! $listing->status->canTransitionTo(\App\Domain\Listings\Enums\ListingStatus::Deleted))
                        <p class="muted">لا توجد إجراءات متاحة لهذه الحالة.</p>
                    @endif
                </div>
            </section>
        </div>
    </div>

    <section class="panel">
        <header class="panel-head">
            <h2>{{ __('admin.listings.history') }}</h2>
        </header>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>من</th>
                    <th>إلى</th>
                    <th>المرسل</th>
                    <th>السبب</th>
                    <th>ملاحظة</th>
                    <th>التاريخ</th>
                </tr>
                </thead>
                <tbody>
                @forelse($listing->statusHistory as $history)
                    <tr>
                        <td>{{ $history->from_status?->label() ?? '—' }}</td>
                        <td><span class="badge badge-{{ $history->to_status->value }}">{{ $history->to_status->label() }}</span></td>
                        <td>{{ $history->actorLabel() }}</td>
                        <td>{{ $history->reason_code ?? '—' }}</td>
                        <td>{{ $history->note ?? '—' }}</td>
                        <td class="nowrap" dir="ltr">{{ $history->created_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">لا يوجد سجل.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($listing->user)
        <section class="panel">
            <header class="panel-head">
                <h2>البائع</h2>
                <a href="{{ route('admin.users.show', $listing->user->id) }}" class="btn btn-small">عرض ملف المستخدم</a>
            </header>
            <dl class="details">
                <dt>الاسم</dt><dd>{{ $listing->user->name ?? '—' }}</dd>
                <dt>المعرّف</dt><dd dir="ltr">{{ $listing->user->public_id }}</dd>
                <dt>هاتف البائع</dt><dd dir="ltr">{{ $shownPhone }}</dd>
                <dt>حالة الحساب</dt><dd>{{ $listing->user->status->value }}</dd>
            </dl>
        </section>
    @endif

    @if($reports->isNotEmpty())
        <section class="panel">
            <header class="panel-head">
                <h2>البلاغات ({{ $reports->count() }})</h2>
            </header>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>السبب</th>
                        <th>التفاصيل</th>
                        <th>المبلّغ</th>
                        <th>الحالة</th>
                        <th>التاريخ</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($reports as $report)
                        <tr>
                            <td>{{ config('listings.report_reasons.'.$report->reason_code, $report->reason_code) }}</td>
                            <td>{{ $report->description ?? '—' }}</td>
                            <td>{{ $report->reporter?->name ?? '—' }}</td>
                            <td>{{ $report->status }}</td>
                            <td class="nowrap" dir="ltr">{{ $report->created_at?->format('Y-m-d H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection
