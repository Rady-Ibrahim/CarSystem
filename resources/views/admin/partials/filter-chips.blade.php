@if(! empty($chips))
    <div class="filter-chips" aria-label="الفلاتر المطبقة">
        @foreach($chips as $chip)
            <a class="filter-chip" href="{{ $chip['url'] }}" title="إزالة الفلتر">
                <span>{{ $chip['label'] }}</span>
                <x-admin.icon name="x" :size="13" />
            </a>
        @endforeach
    </div>
@endif
