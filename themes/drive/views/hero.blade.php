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

@if(!$bg && ($item = current((array) ($data->files ?? []))) && ($file = cms($files, data_get($item, 'id'))))
    <div class="second">
        @if(str_starts_with(cms($file, 'mime') ?? '', 'video/'))
            <x-cms::video :page="$page" :file="$file" autoplay />
        @else
            <x-cms::image :page="$page" :file="$file" main sizes="(max-width: 767px) 100vw, 55vw" />
        @endif
    </div>
@endif
