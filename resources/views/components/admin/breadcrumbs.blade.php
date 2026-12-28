@props(['items' => []])

@if(! empty($items))
    <nav class="breadcrumbs" aria-label="مسار التنقل">
        @foreach($items as $item)
            @if(! $loop->first)
                <span class="crumb-sep" aria-hidden="true">/</span>
            @endif
            @if(! empty($item['url']) && ! $loop->last)
                <a class="crumb-link" href="{{ $item['url'] }}">{{ $item['label'] }}</a>
            @else
                <span class="crumb-current" @if($loop->last) aria-current="page" @endif>{{ $item['label'] }}</span>
            @endif
        @endforeach
    </nav>
@endif
