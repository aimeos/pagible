@pushOnce('head')
<link href="{{ cmstheme($page, 'hero.css') }}" rel="stylesheet">
@endPushOnce

@if(count($heroFiles = (array) ($data->files ?? [])) > 1)
    @pushOnce('head', 'cms-slideshow-head')
    <link href="{{ cmstheme($page, 'slideshow.css') }}" rel="stylesheet">
    @endPushOnce
    @pushOnce('foot', 'cms-slideshow')
    <script defer src="{{ cmstheme($page, 'slideshow.js') }}"></script>
    @endPushOnce
@endif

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

@if($heroFiles)
    @if(count($heroFiles) > 1)
        <div class="second multiple swiffy-slider slider-item-nogap slider-item-ratio slider-nav-animation slider-nav-autoplay slider-nav-autopause slider-nav-round slider-nav-dark"
            data-slider-nav-autoplay-interval="4000">
            <div class="slider-container">
                @foreach($heroFiles as $idx => $item)
                    @if($file = cms($files, data_get($item, 'id')))
                        <div class="hero-slide">
                            @if(str_starts_with(cms($file, 'mime') ?? '', 'video/'))
                                <x-cms::video :page="$page" :file="$file" autoplay />
                            @else
                                <x-cms::image
                                    :page="$page"
                                    :file="$file"
                                    :main="$idx === 0"
                                    sizes="(min-width: 768px) 50vw, 100vw"
                                />
                            @endif
                        </div>
                    @endif
                @endforeach
            </div>

            <button type="button" class="slider-nav slider-nav-prev" aria-label="{{ __('Go to previous') }}"></button>
            <button type="button" class="slider-nav slider-nav-next" aria-label="{{ __('Go to next') }}"></button>
        </div>
    @else
        {{-- the "sizes" value must match the image width in pico.min.css --}}
        <div class="second">
            @foreach($heroFiles as $idx => $item)
                @if($file = cms($files, data_get($item, 'id')))
                    @if(str_starts_with(cms($file, 'mime') ?? '', 'video/'))
                        <x-cms::video :page="$page" :file="$file" autoplay />
                    @else
                        <x-cms::image
                            :page="$page"
                            :file="$file"
                            :main="$idx === 0"
                            sizes="50vw"
                        />
                    @endif
                @endif
            @endforeach
        </div>
    @endif
@endif
