@extends('layouts.admin')

@section('title', __('admin.listings.details'))

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => __('admin.listings.title'), 'url' => route('admin.listings.index')], ['label' => 'تفاصيل الإعلان']]" />
@endsection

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
        $canPublish = $listing->status->canTransitionTo(\App\Domain\Listings\Enums\ListingStatus::Published);
        $canSuspend = $listing->status->canTransitionTo(\App\Domain\Listings\Enums\ListingStatus::Suspended);
        $canReject = $listing->status->canTransitionTo(\App\Domain\Listings\Enums\ListingStatus::Rejected);
        $canDelete = $listing->status->canTransitionTo(\App\Domain\Listings\Enums\ListingStatus::Deleted);
        $isSuspended = $listing->status->value === 'suspended';
    @endphp

    <div class="page-head">
        <div class="page-head-main">
            <a href="{{ route('admin.listings.index') }}" class="btn btn-ghost btn-small">
                <x-admin.icon name="arrow-right" :size="15" />
                <span>{{ __('admin.listings.back') }}</span>
            </a>
        </div>
        <div class="page-actions">
            @if($listing->trashed())
                <span class="badge badge-deleted">محذوف من المالك</span>
            @endif
            @if($listing->status->value === 'pending')
                <span class="badge badge-pending">بانتظار المراجعة</span>
            @endif
        </div>
    </div>

    @if($revealed)
        <div class="alert alert-warning" role="status">
            <span class="alert-icon"><x-admin.icon name="eye" :size="19" /></span>
            <div class="alert-body">تم كشف البيانات الحساسة لهذه الجلسة فقط وتم تسجيل ذلك في سجل التدقيق.</div>
        </div>
    @endif

    <div class="grid-2">
        <div class="stack">
            <section class="panel">
                <header class="panel-head">
                    <div class="panel-head-main">
                        <span class="page-eyebrow"><x-admin.icon name="car" :size="14" /> تفاصيل الإعلان</span>
                        <h2 class="page-title">{{ $listing->title ?? 'بدون عنوان' }}</h2>
                        <p class="panel-sub" dir="ltr">{{ $listing->public_id }}</p>
                    </div>
                    <div class="panel-head-actions">
                        <span class="badge badge-{{ $listing->status->value }}">{{ $listing->status->label() }}</span>
                    </div>
                </header>

                <div class="metric-row">
                    <div class="metric-card">
                        <span>{{ __('admin.listings.price') }}</span>
                        <strong>{{ number_format((float) $listing->price) }}</strong>
                        <small>جنيه</small>
                    </div>
                    <div class="metric-card">
                        <span>المشاهدات</span>
                        <strong>{{ number_format((int) $listing->views_count) }}</strong>
                    </div>
                    <div class="metric-card">
                        <span>المفضلة</span>
                        <strong>{{ number_format((int) $listing->favourites_count) }}</strong>
                    </div>
                    <div class="metric-card">
                        <span>البلاغات</span>
                        <strong>{{ number_format((int) $listing->reports_count) }}</strong>
                    </div>
                </div>

                <dl class="details details-wide">
                    <dt>المعرّف</dt><dd dir="ltr">{{ $listing->public_id }}</dd>
                    <dt>النوع</dt><dd>{{ $listing->type?->value === 'car' ? 'سيارة' : ($listing->type?->value ?? '—') }}</dd>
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

            <section class="panel">
                <header class="panel-head">
                    <div class="panel-head-main">
                        <h2>الصور ({{ $listing->images->count() }})</h2>
                        <p class="panel-sub">اضغط على أي صورة لعرضها بالحجم الكامل.</p>
                    </div>
                </header>
                @if($listing->images->isEmpty())
                    <div class="empty-state">
                        <span class="empty-icon"><x-admin.icon name="image" :size="22" /></span>
                        <strong>لا توجد صور.</strong>
                    </div>
                @else
                    <div class="image-grid">
                        @foreach($listing->images as $image)
                            @php
                                $thumb = $image->urlFor('thumb');
                                $large = $image->urlFor('large') ?? $thumb;
                                $imageStatus = $image->processing_status instanceof \BackedEnum ? $image->processing_status->value : (string) $image->processing_status;
                                $imageStatusLabel = match ($imageStatus) {
                                    'pending' => 'في الانتظار',
                                    'processing' => 'قيد المعالجة',
                                    'ready' => 'جاهزة',
                                    'failed' => 'فشل',
                                    default => $imageStatus,
                                };
                                $imageBadge = match ($imageStatus) {
                                    'ready' => 'success',
                                    'failed' => 'danger',
                                    'processing' => 'info',
                                    default => 'warning',
                                };
                                $imageCaption = 'صورة #'.($image->sort_order + 1).($image->is_primary ? ' — الصورة الرئيسية' : '');
                            @endphp
                            <figure class="image-tile status-{{ $imageStatus }}">
                                @if($thumb)
                                    <button type="button" class="image-zoom" data-lightbox="{{ $large }}" data-lightbox-alt="صورة الإعلان" data-lightbox-caption="{{ $imageCaption }}">
                                        <img src="{{ $thumb }}" alt="صورة الإعلان" loading="lazy">
                                    </button>
                                @else
                                    <div class="image-placeholder">
                                        <x-admin.icon name="image" :size="22" />
                                        <span>{{ $imageStatusLabel }}</span>
                                    </div>
                                @endif
                                <figcaption>
                                    <span>#{{ $image->sort_order + 1 }}</span>
                                    @if($image->is_primary)
                                        <span class="badge badge-success badge-plain">رئيسية</span>
                                    @endif
                                    <span class="badge badge-{{ $imageBadge }} badge-plain">{{ $imageStatusLabel }}</span>
                                    @if($image->failure_code)
                                        <small class="danger">{{ $image->failure_code }}</small>
                                    @endif
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="panel">
                <header class="panel-head">
                    <div class="panel-head-main">
                        <h2>{{ __('admin.listings.history') }}</h2>
                        <p class="panel-sub">سجل انتقالات الحالة والملاحظات المرتبطة بالإعلان.</p>
                    </div>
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
                            <tr>
                                <td colspan="6" class="empty">
                                    <div class="empty-state">
                                        <span class="empty-icon"><x-admin.icon name="history" :size="22" /></span>
                                        <strong>لا يوجد سجل.</strong>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            @if($listing->user)
                <section class="panel">
                    <header class="panel-head">
                        <div class="panel-head-main">
                            <h2>البائع</h2>
                        </div>
                        <div class="panel-head-actions">
                            <a href="{{ route('admin.users.show', $listing->user->id) }}" class="btn btn-small btn-ghost">
                                <x-admin.icon name="user" :size="14" />
                                <span>عرض ملف المستخدم</span>
                            </a>
                        </div>
                    </header>
                    <div class="user-chip" style="padding:0; margin-bottom:14px;">
                        <span class="avatar avatar-lg" aria-hidden="true">{{ mb_substr($listing->user->name ?? 'م', 0, 1) }}</span>
                        <span class="user-meta">
                            <strong>{{ $listing->user->name ?? '—' }}</strong>
                            <small>بائع الإعلان</small>
                        </span>
                    </div>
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
                        <div class="panel-head-main">
                            <h2>البلاغات ({{ $reports->count() }})</h2>
                            <p class="panel-sub">بلاغات المستخدمين المرتبطة بهذا الإعلان.</p>
                        </div>
                        <div class="panel-head-actions">
                            <a href="{{ route('admin.reports.show', $listing->public_id) }}" class="btn btn-small btn-ghost">فتح صفحة البلاغات</a>
                        </div>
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
                                    <td>
                                        <span class="badge badge-{{ $report->status === 'open' ? 'pending' : ($report->status === 'dismissed' ? 'neutral' : 'purple') }}">
                                            {{ $report->status === 'open' ? 'مفتوح' : ($report->status === 'dismissed' ? 'متجاهل' : 'تم اتخاذ إجراء') }}
                                        </span>
                                    </td>
                                    <td class="nowrap" dir="ltr">{{ $report->created_at?->format('Y-m-d H:i') }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        <div class="stack">
            <section class="panel">
                <header class="panel-head">
                    <div class="panel-head-main">
                        <h2>البيانات الحساسة</h2>
                        <p class="panel-sub">تظهر مخفية افتراضياً لحماية بيانات البائع.</p>
                    </div>
                </header>
                <dl class="details">
                    <dt>هاتف البائع</dt><dd dir="ltr">{{ $shownPhone }}</dd>
                    <dt>{{ __('admin.listings.plate') }}</dt><dd>{{ $shownPlate }}</dd>
                    <dt>{{ __('admin.listings.vin') }}</dt><dd dir="ltr">{{ $shownVin }}</dd>
                </dl>
                @if($revealed)
                    <div class="action-note" style="margin-top:14px;">البيانات مكشوفة لهذه الجلسة فقط.</div>
                @elseif($isSuper)
                    <div class="action-stack" style="margin-top:14px;">
                        <button type="button" class="action-card tone-warning" data-modal-open="reveal-modal">
                            <span class="action-card-icon"><x-admin.icon name="eye" :size="18" /></span>
                            <span class="action-card-body">
                                <strong>كشف البيانات</strong>
                                <small>سيُسجَّل الكشف في سجل التدقيق</small>
                            </span>
                            <span class="action-card-arrow"><x-admin.icon name="chevron-left" :size="17" /></span>
                        </button>
                    </div>
                @else
                    <p class="muted" style="margin-top:12px;">{{ __('admin.listings.sensitive_note') }}</p>
                @endif
            </section>

            <section class="panel">
                <header class="panel-head">
                    <div class="panel-head-main">
                        <h2>إجراءات الإشراف</h2>
                        <p class="panel-sub">اختر الإجراء المناسب لحالة الإعلان الحالية.</p>
                    </div>
                </header>
                <div class="action-stack">
                    @if($isSuspended)
                        <button type="button" class="action-card tone-success" data-modal-open="restore-modal">
                            <span class="action-card-icon"><x-admin.icon name="undo" :size="18" /></span>
                            <span class="action-card-body">
                                <strong>استعادة ونشر</strong>
                                <small>إعادة الإعلان إلى حالة منشور</small>
                            </span>
                            <span class="action-card-arrow"><x-admin.icon name="chevron-left" :size="17" /></span>
                        </button>
                    @elseif($canPublish)
                        <button type="button" class="action-card tone-success" data-modal-open="approve-modal">
                            <span class="action-card-icon"><x-admin.icon name="check-circle" :size="18" /></span>
                            <span class="action-card-body">
                                <strong>موافقة ونشر</strong>
                                <small>نشر الإعلان بعد مراجعته</small>
                            </span>
                            <span class="action-card-arrow"><x-admin.icon name="chevron-left" :size="17" /></span>
                        </button>
                    @endif

                    @if($canSuspend)
                        <button type="button" class="action-card tone-warning" data-modal-open="suspend-modal">
                            <span class="action-card-icon"><x-admin.icon name="ban" :size="18" /></span>
                            <span class="action-card-body">
                                <strong>تعليق الإعلان</strong>
                                <small>إيقاف ظهور الإعلان مؤقتاً</small>
                            </span>
                            <span class="action-card-arrow"><x-admin.icon name="chevron-left" :size="17" /></span>
                        </button>
                    @endif

                    @if($canReject)
                        <button type="button" class="action-card tone-danger" data-modal-open="reject-modal">
                            <span class="action-card-icon"><x-admin.icon name="x" :size="18" /></span>
                            <span class="action-card-body">
                                <strong>{{ __('admin.listings.confirm_reject') }}</strong>
                                <small>رفض الإعلان مع إبلاغ المالك بالسبب</small>
                            </span>
                            <span class="action-card-arrow"><x-admin.icon name="chevron-left" :size="17" /></span>
                        </button>
                    @endif

                    @if($canDelete)
                        <button type="button" class="action-card action-card-danger" data-modal-open="delete-modal">
                            <span class="action-card-icon"><x-admin.icon name="trash" :size="18" /></span>
                            <span class="action-card-body">
                                <strong>حذف الإعلان</strong>
                                <small>حذف الإعلان من المنصة</small>
                            </span>
                            <span class="action-card-arrow"><x-admin.icon name="chevron-left" :size="17" /></span>
                        </button>
                    @endif

                    @if(! $isSuspended && ! $canPublish && ! $canSuspend && ! $canReject && ! $canDelete)
                        <p class="action-note">لا توجد إجراءات متاحة لهذه الحالة.</p>
                    @endif
                </div>
            </section>
        </div>
    </div>

    @if(! $revealed && $isSuper)
        <dialog id="reveal-modal" class="modal" @if($errors->any() && $errors->has('reason')) data-auto-open @endif>
            <div class="modal-card">
                <div class="modal-head">
                    <div class="modal-head-main">
                        <span class="modal-icon modal-icon-warning"><x-admin.icon name="eye" :size="20" /></span>
                        <div>
                            <h2 class="modal-title">كشف البيانات الحساسة</h2>
                            <p class="modal-subtitle">سيتم تسجيل هذا الإجراء في سجل التدقيق.</p>
                        </div>
                    </div>
                    <button type="button" class="modal-close" data-modal-close aria-label="إغلاق"><x-admin.icon name="x" /></button>
                </div>
                <form method="POST" action="{{ route('admin.listings.reveal', $listing->public_id) }}">
                    @csrf
                    <div class="modal-body">
                        <label class="field">
                            <span>سبب الكشف (اختياري)</span>
                            <input type="text" name="reason" value="{{ old('reason') }}" placeholder="مثال: التحقق من بلاغ احتيال" maxlength="255">
                        </label>
                    </div>
                    <div class="modal-foot">
                        <button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button>
                        <button type="submit" class="btn btn-warning">
                            <x-admin.icon name="eye" :size="16" />
                            <span>كشف البيانات</span>
                        </button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif

    @if($isSuspended)
        <dialog id="restore-modal" class="modal">
            <div class="modal-card">
                <div class="modal-head">
                    <div class="modal-head-main">
                        <span class="modal-icon modal-icon-success"><x-admin.icon name="undo" :size="20" /></span>
                        <div>
                            <h2 class="modal-title">استعادة الإعلان ونشره</h2>
                            <p class="modal-subtitle">سيعود الإعلان للظهور للعامة بعد الاستعادة.</p>
                        </div>
                    </div>
                    <button type="button" class="modal-close" data-modal-close aria-label="إغلاق"><x-admin.icon name="x" /></button>
                </div>
                <form method="POST" action="{{ route('admin.listings.restore', $listing->public_id) }}">
                    @csrf
                    <div class="modal-body">
                        <label class="field">
                            <span>ملاحظة الاستعادة (اختياري)</span>
                            <textarea name="moderation_note" rows="3" maxlength="500">{{ old('moderation_note') }}</textarea>
                        </label>
                    </div>
                    <div class="modal-foot">
                        <button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button>
                        <button type="submit" class="btn btn-success">
                            <x-admin.icon name="undo" :size="16" />
                            <span>استعادة ونشر</span>
                        </button>
                    </div>
                </form>
            </div>
        </dialog>
    @elseif($canPublish)
        <dialog id="approve-modal" class="modal">
            <div class="modal-card">
                <div class="modal-head">
                    <div class="modal-head-main">
                        <span class="modal-icon modal-icon-success"><x-admin.icon name="check-circle" :size="20" /></span>
                        <div>
                            <h2 class="modal-title">الموافقة على الإعلان ونشره</h2>
                            <p class="modal-subtitle">تأكد من مراجعة الصور والبيانات قبل النشر.</p>
                        </div>
                    </div>
                    <button type="button" class="modal-close" data-modal-close aria-label="إغلاق"><x-admin.icon name="x" /></button>
                </div>
                <form method="POST" action="{{ route('admin.listings.approve', $listing->public_id) }}">
                    @csrf
                    <input type="hidden" name="content_version" value="{{ (int) $listing->content_version }}">
                    <div class="modal-body">
                        <p class="modal-text">سيصبح الإعلان منشوراً للعامة وسيتم إشعار صاحب الإعلان بذلك.</p>
                    </div>
                    <div class="modal-foot">
                        <button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button>
                        <button type="submit" class="btn btn-success">
                            <x-admin.icon name="check" :size="16" />
                            <span>موافقة ونشر</span>
                        </button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif

    @if($canSuspend)
        <dialog id="suspend-modal" class="modal" @if($errors->any() && $errors->has('moderation_note') && ! old('rejection_reason_code')) data-auto-open @endif>
            <div class="modal-card">
                <div class="modal-head">
                    <div class="modal-head-main">
                        <span class="modal-icon modal-icon-warning"><x-admin.icon name="ban" :size="20" /></span>
                        <div>
                            <h2 class="modal-title">تعليق الإعلان</h2>
                            <p class="modal-subtitle">لن يظهر الإعلان للعامة حتى تتم استعادته.</p>
                        </div>
                    </div>
                    <button type="button" class="modal-close" data-modal-close aria-label="إغلاق"><x-admin.icon name="x" /></button>
                </div>
                <form method="POST" action="{{ route('admin.listings.suspend', $listing->public_id) }}">
                    @csrf
                    <div class="modal-body">
                        <label class="field">
                            <span>سبب التعليق</span>
                            <textarea name="moderation_note" rows="3" required maxlength="500" placeholder="اذكر سبب تعليق الإعلان">{{ old('moderation_note') }}</textarea>
                        </label>
                    </div>
                    <div class="modal-foot">
                        <button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button>
                        <button type="submit" class="btn btn-warning">
                            <x-admin.icon name="ban" :size="16" />
                            <span>تعليق الإعلان</span>
                        </button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif

    @if($canReject)
        <dialog id="reject-modal" class="modal" @if($errors->any() && ($errors->has('rejection_reason_code') || old('rejection_reason_code'))) data-auto-open @endif>
            <div class="modal-card">
                <div class="modal-head">
                    <div class="modal-head-main">
                        <span class="modal-icon modal-icon-danger"><x-admin.icon name="x" :size="20" /></span>
                        <div>
                            <h2 class="modal-title">{{ __('admin.listings.confirm_reject') }}</h2>
                            <p class="modal-subtitle">اختر سبب الرفض وسيتم إبلاغ صاحب الإعلان.</p>
                        </div>
                    </div>
                    <button type="button" class="modal-close" data-modal-close aria-label="إغلاق"><x-admin.icon name="x" /></button>
                </div>
                <form method="POST" action="{{ route('admin.listings.reject', $listing->public_id) }}">
                    @csrf
                    <input type="hidden" name="content_version" value="{{ (int) $listing->content_version }}">
                    <div class="modal-body">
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
                            <textarea name="moderation_note" rows="3" maxlength="500" placeholder="ملاحظة إضافية للمالك (اختياري)">{{ old('moderation_note') }}</textarea>
                        </label>
                    </div>
                    <div class="modal-foot">
                        <button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button>
                        <button type="submit" class="btn btn-danger">
                            <x-admin.icon name="x" :size="16" />
                            <span>{{ __('admin.listings.confirm_reject') }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif

    @if($canDelete)
        <dialog id="delete-modal" class="modal">
            <div class="modal-card modal-card-sm">
                <div class="modal-head">
                    <div class="modal-head-main">
                        <span class="modal-icon modal-icon-danger"><x-admin.icon name="trash" :size="20" /></span>
                        <div>
                            <h2 class="modal-title">حذف الإعلان</h2>
                            <p class="modal-subtitle">لا يمكن التراجع عن هذا الإجراء من الواجهة.</p>
                        </div>
                    </div>
                    <button type="button" class="modal-close" data-modal-close aria-label="إغلاق"><x-admin.icon name="x" /></button>
                </div>
                <form method="POST" action="{{ route('admin.listings.destroy', $listing->public_id) }}">
                    @csrf
                    @method('DELETE')
                    <div class="modal-body">
                        <p class="modal-text">هل أنت متأكد من حذف الإعلان «{{ $listing->title ?? 'بدون عنوان' }}»؟ سيتم إشعار صاحب الإعلان.</p>
                    </div>
                    <div class="modal-foot">
                        <button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button>
                        <button type="submit" class="btn btn-danger">
                            <x-admin.icon name="trash" :size="16" />
                            <span>حذف الإعلان</span>
                        </button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif
@endsection
