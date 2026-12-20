@extends('admin.layout')

@section('title', __('admin.languages.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.languages.heading') }}</h1>
        <a class="btn btn-secondary" href="{{ route('admin.settings.edit') }}">{{ __('admin.nav.settings') }}</a>
    </div>
    <p class="muted">{{ __('admin.languages.intro') }}</p>

    @if ($errors->any())
        <div class="alert alert-error" role="alert">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form method="post" action="{{ route('admin.languages.update') }}" class="settings">
        @csrf
        @method('put')

        @foreach ($languages as $code => $language)
            <section class="card language-card">
                <h2 class="language-card-head">
                    <span>{{ $language->name }} <span class="muted mono">{{ $code }}</span>
                    @if ($language->isDefault)
                        <span class="pill">{{ __('admin.languages.main') }}</span>
                    @elseif (! $language->published)
                        <span class="pill pill-muted">{{ __('admin.languages.unpublished') }}</span>
                    @endif
                    </span>
                    @if (count($languages) > 1)
                        <span class="order-buttons">
                            <button class="btn btn-secondary btn-small" type="submit" form="move-{{ $code }}-up" title="{{ __('admin.languages.move_up') }}" @disabled($loop->first)>↑</button>
                            <button class="btn btn-secondary btn-small" type="submit" form="move-{{ $code }}-down" title="{{ __('admin.languages.move_down') }}" @disabled($loop->last)>↓</button>
                        </span>
                    @endif
                </h2>
                <p class="hint">
                    {{ trans_choice('admin.languages.pages_count', $counts[$code]['pages'], ['count' => $counts[$code]['pages']]) }},
                    {{ trans_choice('admin.languages.entries_count', $counts[$code]['entries'], ['count' => $counts[$code]['entries']]) }}
                    · {{ __('admin.languages.address') }}: <span class="mono">{{ $language->hasPrefix ? '/'.$language->prefix.'/' : '/' }}</span>
                </p>

                <div class="row">
                    @include('install.partials.input', ['name' => "languages[$code][name]", 'id' => "lang-$code-name", 'label' => __('admin.languages.name'), 'value' => $language->name, 'required' => true])
                    @include('install.partials.input', ['name' => "languages[$code][region]", 'id' => "lang-$code-region", 'label' => __('admin.languages.region'), 'value' => $language->region, 'hint' => __('admin.languages.region_hint')])
                </div>
                <div class="row">
                    @include('install.partials.input', ['name' => "languages[$code][prefix]", 'id' => "lang-$code-prefix", 'label' => __('admin.languages.prefix'), 'value' => $language->prefix,
                        'hint' => $language->domain ? __('admin.languages.prefix_domain_hint') : ($language->isDefault && ! $language->hasPrefix ? __('admin.languages.prefix_main_hint') : __('admin.languages.prefix_hint', ['prefix' => $language->prefix]))])
                    @unless ($language->isDefault)
                        @include('install.partials.input', ['name' => "languages[$code][domain]", 'id' => "lang-$code-domain", 'label' => __('admin.languages.domain'), 'value' => $language->domain, 'hint' => __('admin.languages.domain_hint')])
                    @endunless
                </div>
                @if (! $language->isDefault && $language->domain && $deployType)
                    @include('install.partials.input', ['name' => "languages[$code][deploy_target]", 'id' => "lang-$code-deploy", 'label' => __('admin.languages.deploy_target.'.$deployType), 'value' => $language->deployTarget, 'hint' => __('admin.languages.deploy_target_hint')])
                @elseif ($language->deployTarget)
                    <input type="hidden" name="languages[{{ $code }}][deploy_target]" value="{{ $language->deployTarget }}">
                @endif

                <div class="row">
                    @include('install.partials.input', ['name' => "site_name[$code]", 'id' => "lang-$code-site-name", 'label' => __('admin.settings.site_name'), 'value' => $settings['site.name'][$code], 'required' => $language->isDefault, 'hint' => $language->isDefault ? null : __('admin.languages.fallback_hint')])
                    @include('install.partials.input', ['name' => "site_tagline[$code]", 'id' => "lang-$code-site-tagline", 'label' => __('admin.settings.site_tagline'), 'value' => $settings['site.tagline'][$code], 'hint' => $language->isDefault ? null : __('admin.languages.fallback_hint')])
                </div>

                <div class="actions">
                    <span>
                        @if (! $language->isDefault)
                            <label class="checkbox">
                                <input type="hidden" name="languages[{{ $code }}][published]" value="0">
                                <input type="checkbox" name="languages[{{ $code }}][published]" value="1" @checked($language->published)>
                                {{ __('admin.languages.published') }}
                            </label>
                        @endif
                        <label class="checkbox">
                            <input type="radio" name="main" value="{{ $code }}" @checked($language->isDefault)>
                            {{ __('admin.languages.make_main') }}
                        </label>
                    </span>
                    @if (! $language->isDefault)
                        <button class="link-danger" type="submit" form="remove-{{ $code }}" @disabled($counts[$code]['pages'] + $counts[$code]['entries'] > 0)
                            title="{{ $counts[$code]['pages'] + $counts[$code]['entries'] > 0 ? __('admin.languages.errors.has_content', ['name' => $language->name]) : '' }}">{{ __('admin.delete') }}</button>
                    @endif
                </div>
            </section>
        @endforeach

        <p class="hint">{{ __('admin.languages.main_hint') }}</p>
        @if (count($languages) > 1)
            <section class="card">
                <label class="checkbox">
                    <input type="hidden" name="prefix_main" value="0">
                    <input type="checkbox" name="prefix_main" value="1" @checked($prefixMain)>
                    {{ __('admin.languages.prefix_main') }}
                </label>
                <p class="hint">{{ __('admin.languages.prefix_main_explained') }}</p>
                <label class="checkbox">
                    <input type="hidden" name="language_suggestion" value="0">
                    <input type="checkbox" name="language_suggestion" value="1" @checked($suggestion)>
                    {{ __('admin.languages.suggestion') }}
                </label>
                <p class="hint">{{ __('admin.languages.suggestion_hint') }}</p>
            </section>
        @endif
        <div class="actions">
            <span></span>
            <button class="btn btn-primary" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>

    @foreach ($languages as $code => $language)
        @foreach (['up', 'down'] as $direction)
            <form method="post" action="{{ route('admin.languages.move', $code) }}" id="move-{{ $code }}-{{ $direction }}">
                @csrf
                <input type="hidden" name="direction" value="{{ $direction }}">
            </form>
        @endforeach
        @unless ($language->isDefault)
            <form method="post" action="{{ route('admin.languages.destroy', $code) }}" id="remove-{{ $code }}" onsubmit="return confirm(@js(__('admin.languages.confirm_remove', ['name' => $language->name])))">
                @csrf
                @method('delete')
            </form>
        @endunless
    @endforeach

    <section class="card" style="margin-top:16px">
        <h2>{{ __('admin.languages.add') }}</h2>
        <p class="hint">{{ __('admin.languages.add_hint') }}</p>
        <form method="post" action="{{ route('admin.languages.store') }}" class="inline-form">
            @csrf
            <div class="field">
                <label for="code">{{ __('admin.languages.code') }}</label>
                <input id="code" name="code" type="text" list="language-catalog" required value="{{ old('code') }}" placeholder="en" autocomplete="off">
                <datalist id="language-catalog">
                    @foreach ($catalog as $catalogCode => [$catalogName])
                        <option value="{{ $catalogCode }}">{{ $catalogName }}</option>
                    @endforeach
                </datalist>
            </div>
            @include('install.partials.input', ['name' => 'name', 'label' => __('admin.languages.name'), 'value' => '', 'hint' => __('admin.languages.optional')])
            @include('install.partials.input', ['name' => 'prefix', 'label' => __('admin.languages.prefix'), 'value' => '', 'hint' => __('admin.languages.optional')])
            <div class="field">
                <label>&nbsp;</label>
                <button class="btn btn-primary" type="submit">{{ __('admin.languages.add_button') }}</button>
            </div>
        </form>
    </section>
@endsection
