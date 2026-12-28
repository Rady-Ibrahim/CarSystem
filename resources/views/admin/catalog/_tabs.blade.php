<div class="catalog-tabs">
    <div class="tabs tabs-bar" role="tablist" aria-label="أقسام الكتالوج">
        @foreach(['governorates' => 'المحافظات', 'areas' => 'المناطق', 'brands' => 'الماركات', 'models' => 'الموديلات'] as $key => $label)
            <a href="{{ route('admin.catalog.index', ['type' => $key]) }}" class="tab {{ request()->routeIs('admin.catalog.index') && request('type') === $key ? 'active' : '' }}" @if(request()->routeIs('admin.catalog.index') && request('type') === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
        <a href="{{ route('admin.catalog.options', ['kind' => 'colors']) }}" class="tab {{ request()->routeIs('admin.catalog.options') ? 'active' : '' }}" @if(request()->routeIs('admin.catalog.options')) aria-current="page" @endif>الخيارات</a>
    </div>
    @if(request()->routeIs('admin.catalog.options'))
        <div class="tabs tabs-bar" role="tablist" aria-label="أنواع الخيارات">
            @foreach(['colors' => 'الألوان', 'body_types' => 'أنواع الهيكل', 'fuel_types' => 'أنواع الوقود', 'transmissions' => 'ناقل الحركة', 'listing_conditions' => 'حالة السيارة'] as $key => $label)
                <a href="{{ route('admin.catalog.options', ['kind' => $key]) }}" class="tab {{ request('kind') === $key ? 'active' : '' }}" @if(request('kind') === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </div>
    @endif
</div>
