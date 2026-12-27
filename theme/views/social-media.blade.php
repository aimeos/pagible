{{-- a view composer can add a "suffix" to the name of the website --}}
@php
    // messengers and social networks skip images with large files and can't access private ones
    $file = cms($files, $data->file?->id ?? null);
    $widths = collect((array) cms($file, 'previews', []))->keys();
    $width = $widths->filter(fn($width) => $width <= 1200)->max() ?? $widths->min();
    $image = cms($file, 'disk') !== 'private' ? cmsasset($page, $file, $width) : '';
@endphp
<meta property="og:title" content="{{ $data->title ?? '' }}" />
@if($data->description ?? null)
    <meta property="og:description" content="{{ $data->description }}" />
@endif
<meta property="og:site_name" content="{{ cmsconfig($page, 'website.data.title', cms($page->ancestorsAndSelf->first() ?? $page, 'name')) }}{{ $suffix ?? '' }}" />
<meta property="og:url" content="{{ cmsroute($page) }}" />
<meta property="og:type" content="website" />
@if($lang = str_replace('-', '_', (string) cms($page, 'lang')))
    @php
        // Open Graph expects language_TERRITORY, e.g. "de_DE" for "de" ("pt" is European Portuguese)
        $primary = \Locale::getPrimaryLanguage($lang);
        $region = \Locale::getRegion($lang) ?: \Locale::getRegion($primary === 'pt' ? 'pt_PT' : (method_exists(\Locale::class, 'addLikelySubtags')
            ? \Locale::addLikelySubtags($lang)
            : (string) \ResourceBundle::create('likelySubtags', 'ICUDATA', false)?->get($primary)));
    @endphp
    <meta property="og:locale" content="{{ $region ? $primary . '_' . $region : $primary }}" />
@endif
<meta name="twitter:card" content="{{ $image ? 'summary_large_image' : 'summary' }}" />
<meta name="twitter:title" content="{{ $data->title ?? '' }}" />
@if($data->description ?? null)
    <meta name="twitter:description" content="{{ $data->description }}" />
@endif

@if($image)
    <meta name="twitter:image" content="{{ $image }}" />
    <meta property="og:image" content="{{ $image }}" />
    <meta property="og:image:url" content="{{ $image }}" />
    @if($width)
        <meta property="og:image:width" content="{{ $width }}" />
    @endif
    @if($imageAlt = cms($file, 'description.'.cms($page, 'lang')) ?: cms($file, 'name'))
        <meta name="twitter:image:alt" content="{{ $imageAlt }}" />
        <meta property="og:image:alt" content="{{ $imageAlt }}" />
    @endif
@endif
