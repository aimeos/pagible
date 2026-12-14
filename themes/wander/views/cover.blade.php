@pushOnce('head')
<link href="{{ cmstheme($page, 'cover.css') }}" rel="stylesheet">
@endPushOnce

@if($still = cms($files, $data->image?->id ?? null))
    <x-cms::image :page="$page" :file="$still" main class="still" sizes="100vw" />
@endif

@if($video = cms($files, $data->video?->id ?? null))
    @pushOnce('foot')
    <script defer src="{{ cmstheme($page, 'cover.js') }}"></script>
    @endPushOnce

    <x-cms::video :page="$page" :file="$video" autoplay class="motion" aria-hidden="true" tabindex="-1" />
    <button type="button" class="video-toggle" aria-label="{{ __('Pause video') }}"
        data-pause="{{ __('Pause video') }}" data-play="{{ __('Play video') }}">
        <svg class="pause" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
            <path d="M5.5 3.5A1.5 1.5 0 0 1 7 5v6a1.5 1.5 0 0 1-3 0V5a1.5 1.5 0 0 1 1.5-1.5m5 0A1.5 1.5 0 0 1 12 5v6a1.5 1.5 0 0 1-3 0V5a1.5 1.5 0 0 1 1.5-1.5"/>
        </svg>
        <svg class="play" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
            <path d="m11.596 8.697-6.363 3.692c-.54.313-1.233-.066-1.233-.697V4.308c0-.63.692-1.01 1.233-.696l6.363 3.692a.802.802 0 0 1 0 1.393"/>
        </svg>
    </button>
@endif

<div class="content">
    @if($data->subtitle ?? null)
        <div class="subtitle">{{ $data->subtitle }}</div>
    @endif

    <h1 class="title">@text($data->title ?? '')</h1>

    @if($data->text ?? null)
        <div class="cms-text">@markdown($data->text)</div>
    @endif

    <x-cms::buttons :buttons="$data->buttons ?? []" />
</div>
