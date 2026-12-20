@extends('admin.layout')

@section('title', __('admin.settings.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.settings.heading') }}</h1>
    </div>

    <form method="post" action="{{ route('admin.settings.update') }}" class="settings">
        @csrf
        @method('put')

        <section class="card">
            <h2>{{ __('admin.settings.general') }}</h2>
            @include('install.partials.input', ['name' => 'site_name', 'label' => __('admin.settings.site_name'), 'value' => $values['site_name'], 'required' => true])
            @include('install.partials.input', ['name' => 'site_tagline', 'label' => __('admin.settings.site_tagline'), 'value' => $values['site_tagline'], 'hint' => __('admin.settings.site_tagline_hint')])
        </section>

        <section class="card" id="publishing">
            <h2>{{ __('admin.settings.publishing') }}</h2>
            <div class="field">
                <div class="options">
                    @foreach (['dynamic', 'static'] as $mode)
                        <label class="option">
                            <input type="radio" name="site_mode" value="{{ $mode }}" @checked(old('site_mode', $values['site_mode']) === $mode)>
                            <strong>{{ __('installer.site.modes.'.$mode) }}</strong>
                            <span class="hint">{{ __('installer.site.modes.'.$mode.'_hint') }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            @include('install.partials.input', ['name' => 'static_url', 'type' => 'url', 'label' => __('admin.settings.static_url'), 'value' => $values['static_url'], 'hint' => __('admin.settings.static_url_hint')])
            <label class="checkbox">
                <input type="hidden" name="static_auto_build" value="0">
                <input type="checkbox" name="static_auto_build" value="1" @checked(old('static_auto_build', $values['static_auto_build']))>
                {{ __('admin.settings.static_auto_build') }}
            </label>
            @include('install.partials.input', ['name' => 'forms_endpoint', 'type' => 'url', 'label' => __('forms.endpoint'), 'value' => $values['forms_endpoint'], 'hint' => __('forms.endpoint_hint')])
        </section>

        <section class="card" id="ai">
            <h2>{{ __('admin.settings.ai_heading') }}</h2>
            <label class="checkbox">
                <input type="hidden" name="ai_review_published" value="0">
                <input type="checkbox" name="ai_review_published" value="1" @checked(old('ai_review_published', $values['ai_review_published']))>
                {{ __('admin.settings.ai_review_published') }}
            </label>
            <p class="hint">{{ __('admin.settings.ai_review_published_hint') }}</p>
        </section>

        <section class="card" id="analytics">
            <h2>Google Analytics 4</h2>
            @include('install.partials.input', ['name' => 'ga4_measurement_id', 'label' => __('admin.settings.ga4_id'), 'value' => $values['ga4_measurement_id'], 'hint' => __('admin.settings.ga4_id_hint')])
            <label class="checkbox">
                <input type="hidden" name="ga4_consent_mode" value="0">
                <input type="checkbox" name="ga4_consent_mode" value="1" @checked(old('ga4_consent_mode', $values['ga4_consent_mode']))>
                {{ __('admin.settings.ga4_consent') }}
            </label>
            <p class="hint">{{ __('admin.settings.ga4_consent_hint') }}</p>
            <div class="field">
                <label for="ga4_consent_text">{{ __('admin.settings.ga4_consent_text') }}</label>
                <textarea id="ga4_consent_text" name="ga4_consent_text" rows="2" placeholder="{{ __('front.consent.text') }}">{{ old('ga4_consent_text', $values['ga4_consent_text']) }}</textarea>
            </div>
            <label class="checkbox">
                <input type="hidden" name="ga4_exclude_signed_in" value="0">
                <input type="checkbox" name="ga4_exclude_signed_in" value="1" @checked(old('ga4_exclude_signed_in', $values['ga4_exclude_signed_in']))>
                {{ __('admin.settings.ga4_exclude') }}
            </label>

            <h3 class="subhead" id="statistics">{{ __('admin.settings.ga4_reporting') }}</h3>
            <p class="hint">{{ __('admin.settings.ga4_reporting_hint') }} <a href="{{ route('admin.analytics') }}">{{ __('admin.settings.ga4_reporting_guide') }}</a></p>
            @include('install.partials.input', ['name' => 'ga4_property_id', 'label' => __('admin.settings.ga4_property'), 'value' => $values['ga4_property_id'], 'hint' => __('admin.settings.ga4_property_hint')])
            <div class="field">
                <label for="ga4_credentials">{{ __('admin.settings.ga4_credentials') }}</label>
                @if ($ga4Account)
                    <p class="connected">{{ __('admin.settings.ga4_connected', ['email' => $ga4Account]) }}</p>
                @elseif ($ga4HasKey)
                    <p class="alert alert-warning">{{ __('admin.settings.ga4_key_unreadable') }}</p>
                @endif
                <textarea id="ga4_credentials" name="ga4_credentials" rows="4" class="mono" spellcheck="false" autocomplete="off"
                    placeholder="{{ $ga4HasKey ? __('admin.settings.ga4_credentials_replace') : '{ &quot;type&quot;: &quot;service_account&quot;, … }' }}" @error('ga4_credentials') aria-invalid="true" @enderror></textarea>
                @error('ga4_credentials')<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('admin.settings.ga4_credentials_hint') }}</div>@enderror
            </div>
            @if ($ga4HasKey)
                <label class="checkbox">
                    <input type="checkbox" name="ga4_remove_credentials" value="1">
                    {{ __('admin.settings.ga4_remove_credentials') }}
                </label>
            @endif

            <h3 class="subhead" id="search-console">Google Search Console</h3>
            <p class="hint">{{ __('admin.settings.gsc_hint', ['email' => \App\Analytics\ServiceAccount::fromSettings()?->email ?? __('admin.settings.gsc_the_account')]) }}</p>
            @include('install.partials.input', ['name' => 'gsc_property', 'label' => __('admin.settings.gsc_property'), 'value' => $values['gsc_property'], 'hint' => __('admin.settings.gsc_property_hint')])
        </section>

        <section class="card">
            <h2>SEO</h2>
            @include('install.partials.input', ['name' => 'seo_default_og_image', 'type' => 'url', 'label' => __('admin.settings.og_image'), 'value' => $values['seo_default_og_image'], 'hint' => __('admin.settings.og_image_hint')])
            <button type="button" class="btn btn-secondary btn-small" data-media-pick="url:#seo_default_og_image" style="margin-bottom:1rem">{{ __('admin.media.choose') }}</button>
            <label class="checkbox">
                <input type="hidden" name="seo_discourage_indexing" value="0">
                <input type="checkbox" name="seo_discourage_indexing" value="1" @checked(old('seo_discourage_indexing', $values['seo_discourage_indexing']))>
                {{ __('admin.settings.discourage') }}
            </label>
            <p class="hint">{{ __('admin.settings.discourage_hint') }}</p>
            <p class="hint"><a href="{{ url('sitemap.xml') }}" target="_blank">sitemap.xml</a> · <a href="{{ url('robots.txt') }}" target="_blank">robots.txt</a></p>
        </section>

        <div class="actions">
            <span></span>
            <button class="btn btn-primary" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>

    @include('admin.media.picker')
@endsection
