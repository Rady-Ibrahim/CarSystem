@extends('layouts.admin')

@section('title', 'البلاغات')

@section('content')
    <section class="panel">
        <div class="tabs">
            @foreach(['open' => 'مفتوحة', 'dismissed' => 'متجاهلة', 'actioned' => 'تم اتخاذ إجراء'] as $key => $label)
                <a href="{{ route('admin.reports.index', ['status' => $key]) }}" class="tab {{ $status === $key ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>{{ __('admin.listings.title_col') }}</th>
                    <th>{{ __('admin.listings.seller') }}</th>
                    <th>{{ __('admin.listings.vehicle') }}</th>
                    <th>{{ __('admin.listings.status') }}</th>
                    <th>بلاغات ({{ $status === 'open' ? 'مفتوحة' : 'بهذه الحالة' }})</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @forelse($listings as $listing)
                    <tr>
                        <td>
                            <a class="link strong" href="{{ route('admin.reports.show', $listing->public_id) }}">{{ \Illuminate\Support\Str::limit($listing->title ?? 'بدون عنوان', 45) }}</a>
                            <small class="muted" dir="ltr">{{ $listing->public_id }}</small>
                        </td>
                        <td>{{ $listing->user?->name ?? '—' }}</td>
                        <td>{{ trim(($listing->brand?->name_ar ?? '').' '.($listing->model?->name_ar ?? '')) ?: '—' }}</td>
                        <td><span class="badge badge-{{ $listing->status->value }}">{{ $listing->status->label() }}</span></td>
                        <td><span class="badge badge-danger">{{ $listing->filtered_reports_count }}</span></td>
                        <td><a href="{{ route('admin.reports.show', $listing->public_id) }}" class="btn btn-small">مراجعة البلاغات</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">لا توجد بلاغات.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $listings])
    </section>
@endsection
