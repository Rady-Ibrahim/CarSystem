<div class="tabs">
    @foreach(['governorates' => 'المحافظات', 'areas' => 'المناطق', 'brands' => 'الماركات', 'models' => 'الموديلات'] as $key => $label)
        <a href="{{ route('admin.catalog.index', ['type' => $key]) }}" class="tab {{ request()->routeIs('admin.catalog.index') && request('type') === $key ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
    <a href="{{ route('admin.catalog.options', ['kind' => 'colors']) }}" class="tab {{ request()->routeIs('admin.catalog.options') ? 'active' : '' }}">الخيارات</a>
</div>
@if(request()->routeIs('admin.catalog.options'))
    <div class="tabs">
        @foreach(['colors' => 'الألوان', 'body_types' => 'أنواع الهيكل', 'fuel_types' => 'أنواع الوقود', 'transmissions' => 'ناقل الحركة', 'listing_conditions' => 'حالة السيارة'] as $key => $label)
            <a href="{{ route('admin.catalog.options', ['kind' => $key]) }}" class="tab {{ request('kind') === $key ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>
@endif
