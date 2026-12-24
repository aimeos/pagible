<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \Aimeos\Cms\Utils::textDir(app()->getLocale()) }}">
  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
		<meta name="csrf-token" content="{{ csrf_token() }}">

    <title>PagibleAI CMS Admin</title>

    {{-- Import map for plugin modules; must precede the module script below so it governs every import. --}}
    @if($imports = \Aimeos\Cms\Vite::imports('vendor/cms/admin/.vite/manifest.json'))
      <script type="importmap" nonce="{{ $nonce }}">
        { "imports": {!! json_encode($imports, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!} }
      </script>
    @endif

    @if($index = \Aimeos\Cms\Vite::manifest('vendor/cms/admin/.vite/manifest.json')['index.html'] ?? null)
      <script type="module" crossorigin src="{{ asset('vendor/cms/admin/' . ($index['file'] ?? '')) }}"></script>
      @foreach(\Aimeos\Cms\Vite::styles('vendor/cms/admin/.vite/manifest.json') as $file)
        <link rel="stylesheet" crossorigin href="{{ asset('vendor/cms/admin/' . $file) }}">
      @endforeach
    @endif

    @if(app()->environment('demo') && env('CMS_ADMIN_EMAIL'))
      <script nonce="{{ $nonce }}">
        window.__APP_CONFIG__ = {
          email: {!! json_encode(env('CMS_ADMIN_EMAIL', '')) !!},
          password: {!! json_encode(env('CMS_ADMIN_PASSWORD', '')) !!}
        }
      </script>
    @endif

    {{-- Loading screen displayed until the first view of the admin is rendered --}}
    @php
      $loading = function( string $mode, string $background, string $accent ) {
          $colors = config( "cms.admin.colors.{$mode}.colors", [] );
          $background = $colors['background'] ?? $background;

          // dark text on light backgrounds, there's no configured text color for the background
          $rgb = preg_match( '/^#[0-9a-f]{6}$/i', $background ) ? sscanf( $background, '#%2x%2x%2x' ) : [0, 0, 0];
          $light = $rgb[0] * 0.299 + $rgb[1] * 0.587 + $rgb[2] * 0.114 > 150;

          return [$background, $light ? '#0F172A' : '#F1F5F9', $colors['nav-accent'] ?? $colors['primary'] ?? $accent];
      };
      $light = $loading( 'light', '#1E293B', '#60A5FA' );
      $dark = $loading( 'dark', '#0F172A', '#60A5FA' );
    @endphp
    <style>
      #loading {
        --loading-bg: {{ $light[0] }};
        --loading-text: {{ $light[1] }};
        --loading-bar: {{ $light[2] }};
        align-content: center;
        background: var(--loading-bg);
        color: var(--loading-text);
        display: grid;
        font: 500 1.5rem/1.3 system-ui, sans-serif;
        gap: 1.25rem;
        inset: 0;
        justify-items: center;
        padding: 1.5rem;
        position: fixed;
        text-align: center;
        z-index: 1000;
      }
      /* not displayed if the admin starts immediately */
      #loading > * { animation: loading 0.2s 0.3s both; }
      #loading-name { max-width: 100%; overflow-wrap: anywhere; }
      #loading-bar {
        border: 1px solid var(--loading-bar);
        border-radius: 4px;
        height: 8px;
        max-width: 100%;
        overflow: hidden;
        width: 15rem;
      }
      #loading-bar > div {
        background: var(--loading-bar);
        forced-color-adjust: none;
        height: 100%;
        transition: width 0.4s ease-out;
        width: 0;
      }
      @keyframes loading { from { opacity: 0; } }
      @media (prefers-color-scheme: dark) {
        #loading {
          --loading-bg: {{ $dark[0] }};
          --loading-text: {{ $dark[1] }};
          --loading-bar: {{ $dark[2] }};
        }
      }
      @media (prefers-reduced-motion: reduce) {
        #loading-bar > div { transition: none; }
      }
    </style>
  </head>
  <body>
    <div id="app"
      data-urlgraphql="{{ route('graphql') }}"
      data-urlchat="{{ Route::has('cms.chat') ? route('cms.chat') : '' }}"
      data-urladmin="{{ parse_url(route('cms.admin'), PHP_URL_PATH) }}"
      data-urlasset="{{ parse_url(route('cms.admin.asset', ['file' => '_file_', 'variant' => '_variant_']), PHP_URL_PATH) }}"
      data-urlproxy="{{ route('cms.proxy', ['url' => '_url_']) }}"
      data-urlcsrf="{{ Route::has('cms.api.csrf') ? route('cms.api.csrf', array_filter(['domain' => \Aimeos\Cms\Utils::domain()])) : '/cmsapi/csrf' }}"
      data-urlpage="{{ Route::has('cms.page') ? route('cms.page', ['path' => '_path_'] + (\Aimeos\Cms\Utils::multidomain() ? ['domain' => '_domain_'] : [])) : '' }}"
      data-urlfile="{{ \Aimeos\Cms\FileStorage::disk( 'public' )->url( '' ) }}"
      data-theme="{{ json_encode( config( 'cms.admin.colors', [] ) ) }}"
      data-locales="{{ json_encode( \Aimeos\Cms\Utils::locales() ) }}"
      data-multidomain="{{ (int) \Aimeos\Cms\Utils::multidomain() }}"
      data-urllogin="{{ config('cms.admin.login', '') }}"
      data-sessionlifetime="{{ config('session.expire_on_close') ? 0 : (int) config('session.lifetime', 120) }}"
      data-plugins="{{ json_encode(\Aimeos\Cms\Plugin::all(true)) }}"
      @if(config('cms.broadcast'))
        data-reverb="{{ json_encode([
            'key' => config('reverb.apps.apps.0.key', ''),
            'host' => config('reverb.apps.apps.0.options.host', config('reverb.servers.reverb.host', '127.0.0.1')),
            'port' => config('reverb.apps.apps.0.options.port', config('reverb.servers.reverb.port', 8080)),
            'scheme' => config('reverb.apps.apps.0.options.scheme', 'http'),
            'tenant' => \Aimeos\Cms\Tenancy::value(),
        ]) }}"
      @endif
    ></div>

    <div id="loading">
      <div id="loading-name" dir="auto">{{ config('app.name') }}</div>
      <div id="loading-bar" role="progressbar" aria-label="{{ __('Loading') }}"><div></div></div>
    </div>
    <script nonce="{{ $nonce }}">
      (() => {
        const loading = document.getElementById('loading')
        const bar = document.querySelector('#loading-bar > div')
        const total = {{ max(1, \Aimeos\Cms\Vite::total('vendor/cms/admin/.vite/manifest.json')) }}
        let count = 0
        let timer = null

        const done = () => {
          clearTimeout(timer)
          view.disconnect()
          files.disconnect()
          loading.remove()
        }

        // no endless progress if loading failed or there's no view for the URL
        const wait = () => {
          clearTimeout(timer)
          timer = setTimeout(done, 30000)
        }

        // the files of the admin fill 70%, the number of files for plugins, languages and views isn't known
        const files = new PerformanceObserver((list) => {
          count += list.getEntries().length
          bar.style.width = (count < total ? 70 * count / total : 95 - 25 * Math.exp((total - count) / 40)) + '%'
          wait()
        })

        // the admin is mounted before its first view is loaded
        const view = new MutationObserver(() => {
          if (document.querySelector('#app .view > *')) done()
        })

        files.observe({ type: 'resource', buffered: true })
        view.observe(document.getElementById('app'), { childList: true, subtree: true })
        wait()
      })()
    </script>
  </body>
</html>
