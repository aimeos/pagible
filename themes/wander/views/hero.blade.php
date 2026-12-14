@pushOnce('head')
<link href="{{ cmstheme($page, 'hero.css') }}" rel="stylesheet">
@endPushOnce

@if($bg = cms($files, $data->background?->id ?? null))
    <x-cms::image :page="$page" :file="$bg" main :class="array_filter(['background', $data->{'background-animation'} ?? null])" sizes="100vw" />
@endif

<div class="first">
    @if($data->subtitle ?? null)
        <div class="subtitle">
            {{ $data->subtitle }}
        </div>
    @endif

    <h1 class="title">@text($data->title ?? '')</h1>

    @if($data->text ?? null)
        <div class="cms-text">@markdown($data->text)</div>
    @endif

    <x-cms::buttons :buttons="$data->buttons ?? []" />
</div>

@if(($images = collect((array) ($data->files ?? []))
    ->map(fn($item) => cms($files, data_get($item, 'id')))
    ->filter()
    ->take(3)
    ->values())->isNotEmpty())
    <div @class(['second', 'stack' => $images->count() > 1])>
        @foreach($images as $idx => $file)
            <figure class="photo">
                <x-cms::image
                    :page="$page"
                    :file="$file"
                    :main="$idx === 0 && !$bg"
                    :sizes="$idx === 0 ? '(max-width: 767px) 90vw, 40vw' : '(max-width: 767px) 50vw, 22vw'"
                />
                @if($caption = cmstext($page, $file, 'description'))
                    <figcaption>{{ $caption }}</figcaption>
                @endif
            </figure>
        @endforeach
    </div>
@endif
