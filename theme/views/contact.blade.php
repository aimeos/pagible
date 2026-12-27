@pushOnce('foot')
<link href="{{ cmstheme($page, 'pico.grid.min.css') }}" rel="preload" as="style">
@endPushOnce

@pushOnce('foot')
<link href="{{ cmstheme($page, 'contact.css') }}" rel="preload" as="style">
<script defer src="{{ cmstheme($page, 'contact.js') }}"></script>
@endPushOnce

<h2 class="title">{{ $data->title ?? '' }}</h2>

@if($data->description ?? null)
    <div class="cms-text">@markdown($data->description)</div>
@endif

@if($form = \Aimeos\Cms\Requests\ContactRequest::form($page, $data))
    <form action="{{ cmsroute('cms.api.contact') }}" method="POST" enctype="multipart/form-data" aria-describedby="contact-errors-{{ $form['id'] }}"
        @if($form['files']) data-toolarge="{{ __(':attribute: The files are too large.', ['attribute' => __('Attachments')]) }}" @endif
        toolname="contact" tooldescription="{{ __('Send a message to the site owner through the contact form') }}">
        <input type="hidden" name="_token" value="">
        <input type="hidden" name="schema" value="{{ $form['schema'] }}">
        <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
        <input type="hidden" name="signature" value="{{ \Aimeos\Cms\Requests\ContactRequest::signature($form['schema']) }}">
        @if($source ?? null)
            <input type="hidden" name="source" value="{{ $source }}">
        @endif

        @foreach(array_chunk($form['fields'], 2) as $row)
            <div class="grid">
                @foreach($row as $field)
                    <div>
                        <label for="{{ $field['name'] }}-{{ $form['id'] }}">{{ $field['label'] }}</label>
                        @if(is_array($field['type']))
                            <select id="{{ $field['name'] }}-{{ $form['id'] }}" name="{{ $field['name'] }}"
                                @if($field['required']) required @endif
                                toolparamdescription="{{ $field['label'] }}">
                                <option value="">{{ __('Please select') }}</option>
                                @foreach($field['type'] as $option)
                                    <option value="{{ $option }}">{{ $option }}</option>
                                @endforeach
                            </select>
                        @elseif($field['type'] === 'textarea')
                            <textarea id="{{ $field['name'] }}-{{ $form['id'] }}" name="{{ $field['name'] }}" placeholder="{{ $field['label'] }}"
                                maxlength="5000" rows="4"
                                @if($field['required']) required @endif
                                toolparamdescription="{{ $field['label'] }}"></textarea>
                        @else
                            <input id="{{ $field['name'] }}-{{ $form['id'] }}" type="{{ ['email' => 'email', 'telephone' => 'tel'][$field['code']] ?? 'text' }}"
                                name="{{ $field['name'] }}" placeholder="{{ $field['placeholder'] }}"
                                maxlength="{{ $field['code'] === 'email' ? 254 : 255 }}"
                                @if($field['autocomplete']) autocomplete="{{ $field['autocomplete'] }}" @endif
                                @if($field['required']) required @endif
                                toolparamdescription="{{ $field['description'] }}" />
                        @endif
                    </div>
                @endforeach
            </div>
        @endforeach
        <div>
            <label for="message-{{ $form['id'] }}">{{ __('Message') }}</label>
            <textarea id="message-{{ $form['id'] }}" name="message" placeholder="{{ __('Your message') }}" required rows="6"
                toolparamdescription="{{ __('Message text to send to the site owner') }}"></textarea>
        </div>
        @if($form['files'])
            <div class="files">
                <label for="files-{{ $form['id'] }}">{{ __('Attachments') }}</label>
                <input id="files-{{ $form['id'] }}" type="file" name="files[]" @if($form['files'] > 1) multiple @endif
                    accept=".{{ implode(',.', \Aimeos\Cms\Requests\ContactRequest::FILE_EXTENSIONS) }}"
                    aria-describedby="files-hint-{{ $form['id'] }}"
                    toolparamdescription="{{ __('Attachments') }}" />
                <small id="files-hint-{{ $form['id'] }}">{{ __('Images or PDF files, max. :size MB each', ['size' => \Aimeos\Cms\Requests\ContactRequest::FILE_SIZE]) }}</small>
            </div>
        @endif
        <div id="contact-errors-{{ $form['id'] }}" class="errors" role="alert" aria-live="polite" tabindex="-1"></div>
        <div class="submit">
            @if(!app()->environment('local') && config('services.hcaptcha.sitekey'))
                <div>
                    <div class="h-captcha" data-sitekey="{{ config('services.hcaptcha.sitekey') }}"></div>
                </div>
            @endif
            <div>
                <button type="submit" class="btn">
                    <span class="send">{{ __('Send message') }}</span>
                    <span class="sending hidden" aria-busy="true">{{ __('Message will be sent') }}</span>
                    <span class="success hidden">{{ __('Successfully sent') }}</span>
                    <span class="failure hidden">{{ __('Error sending e-mail') }}</span>
                </button>
            </div>
        </div>
    </form>
@endif

@if($jsonld ?? true)
    <script type="application/ld+json">{
        "@@context": "https://schema.org",
        "@@type": "ContactPage",
        "name": {!! cmsjson($data->title ?? cms($page, 'title')) !!}
    }</script>
@endif
