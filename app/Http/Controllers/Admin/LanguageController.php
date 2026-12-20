<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Languages\Language;
use App\Languages\Languages;
use App\Languages\LanguageSettings;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Page;
use App\Models\Setting;
use App\Static\Deploy\Deployer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The languages the site is published in, for administrators: add one,
 * change its name, region and address, publish it, choose the main
 * language, and remove a language that has no content.
 */
class LanguageController extends Controller
{
    private const REGION_PATTERN = '/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})?$/';

    public function index(): View
    {
        $counts = [];

        foreach (Languages::all() as $code => $language) {
            $counts[$code] = [
                'pages' => Page::query()->where('locale', $code)->count(),
                'entries' => Entry::query()->where('locale', $code)->count(),
            ];
        }

        $settings = [];
        foreach (LanguageSettings::TRANSLATED_SETTINGS as $key) {
            foreach (Languages::all() as $code => $language) {
                $settings[$key][$code] = $language->isDefault ? Setting::get($key) : Setting::get($key.'.'.$code);
            }
        }

        return view('admin.languages', [
            'languages' => Languages::all(),
            'counts' => $counts,
            'settings' => $settings,
            'catalog' => array_diff_key(Languages::CATALOG, Languages::all()),
            'prefixMain' => (bool) Setting::get('site.prefix_main', false),
            'suggestion' => (bool) Setting::get('site.language_suggestion', true),
            'deployType' => app(Deployer::class)->type(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $code = strtolower(trim((string) $request->input('code')));
        $catalog = Languages::CATALOG[$code] ?? null;
        $request->merge([
            'code' => $code,
            'name' => trim((string) $request->input('name')) ?: ($catalog[0] ?? null),
            'region' => trim((string) $request->input('region')) ?: ($catalog[1] ?? null),
            'prefix' => strtolower(trim((string) $request->input('prefix'), '/ ')) ?: $code,
        ]);

        $data = $request->validate([
            'code' => ['required', 'string', 'regex:'.Languages::CODE_PATTERN, Rule::notIn(array_keys(Languages::all()))],
            'name' => ['required', 'string', 'max:60'],
            'region' => ['nullable', 'string', 'regex:'.self::REGION_PATTERN],
            'prefix' => ['required', 'string', 'max:20', 'regex:'.Languages::PREFIX_PATTERN],
        ], [], ['code' => __('admin.languages.code')]);

        $this->checkPrefix($data['prefix'], Languages::defaultCode(), Languages::prefixes(), 'prefix');

        $languages = array_values(array_map(fn (Language $l) => LanguageSettings::item($l), Languages::all()));
        // New languages start unpublished: build them up, then publish.
        $languages[] = ['code' => $data['code'], 'name' => $data['name'], 'region' => $data['region'], 'prefix' => $data['prefix'], 'published' => false];

        LanguageSettings::save($languages, Languages::defaultCode());

        return redirect()->route('admin.languages.index')->with('status', __('admin.languages.added', ['name' => $data['name']]));
    }

    public function update(Request $request): RedirectResponse
    {
        $all = Languages::all();
        $main = (string) $request->input('main', Languages::defaultCode());

        if (! isset($all[$main])) {
            throw ValidationException::withMessages(['main' => __('admin.languages.errors.main')]);
        }

        $input = (array) $request->input('languages', []);
        $languages = [];
        $prefixes = [];
        $hosts = [strtolower((string) parse_url((string) (Setting::get('site.url') ?: config('app.url')), PHP_URL_HOST))];

        foreach ($all as $code => $language) {
            $row = (array) ($input[$code] ?? []);
            $name = trim((string) ($row['name'] ?? $language->name));
            $region = trim((string) ($row['region'] ?? '')) ?: null;
            $prefix = strtolower(trim((string) ($row['prefix'] ?? $language->prefix), '/ ')) ?: $code;
            $field = "languages.$code";

            if ($name === '' || mb_strlen($name) > 60) {
                throw ValidationException::withMessages(["$field.name" => __('admin.languages.errors.name')]);
            }
            if ($region !== null && ! preg_match(self::REGION_PATTERN, $region)) {
                throw ValidationException::withMessages(["$field.region" => __('admin.languages.errors.region', ['region' => $region])]);
            }
            if (! preg_match(Languages::PREFIX_PATTERN, $prefix) || strlen($prefix) > 20) {
                throw ValidationException::withMessages(["$field.prefix" => __('admin.languages.errors.prefix', ['prefix' => $prefix])]);
            }

            if ($code !== $main) {
                $this->checkPrefix($prefix, $main, $prefixes, "$field.prefix");
            } elseif (in_array($prefix, [...Page::RESERVED_SLUGS, ...$prefixes], true)) {
                throw ValidationException::withMessages(["$field.prefix" => __('admin.languages.errors.prefix_taken', ['prefix' => $prefix])]);
            }
            $prefixes[] = $prefix;

            // Its own domain: only for the other languages, each its own, not the main site's.
            $domain = null;
            if ($code !== $main && filled($row['domain'] ?? null)) {
                $domain = Languages::normalizeDomain($row['domain']);
                $host = $domain ? (string) parse_url($domain, PHP_URL_HOST) : null;

                if ($domain === null || in_array($host, $hosts, true)) {
                    throw ValidationException::withMessages(["$field.domain" => __('admin.languages.errors.domain', ['domain' => $row['domain']])]);
                }
                $hosts[] = $host;
            }

            $target = mb_substr(trim((string) ($row['deploy_target'] ?? '')), 0, 255);

            $languages[] = [
                'code' => $code,
                'name' => $name,
                'region' => $region,
                'prefix' => $prefix,
                'published' => $code === $main || filter_var($row['published'] ?? false, FILTER_VALIDATE_BOOL),
                'domain' => $domain,
                'deploy_target' => $domain !== null && $target !== '' ? $target : null,
            ];
        }

        // The site's name and tagline in each language other than the main one.
        $values = [];
        foreach (LanguageSettings::TRANSLATED_SETTINGS as $key) {
            $inputKey = str_replace('.', '_', $key);
            foreach ($all as $code => $language) {
                $value = trim((string) ($request->input("$inputKey.$code") ?? ''));
                if (mb_strlen($value) > 255) {
                    throw ValidationException::withMessages(["$inputKey.$code" => __('admin.languages.errors.too_long')]);
                }
                if ($language->isDefault) {
                    if ($key === 'site.name' && $value === '') {
                        continue; // The main language's name is required; keep it.
                    }
                    $values[$key] = $value ?: null;
                } else {
                    $values[$key.'.'.$code] = $value ?: null;
                }
            }
        }
        if ($request->has('language_suggestion')) {
            $values['site.language_suggestion'] = $request->boolean('language_suggestion');
        }
        Setting::put($values);

        LanguageSettings::save($languages, $main, $request->boolean('prefix_main'));

        return redirect()->route('admin.languages.index')->with('status', __('admin.languages.saved'));
    }

    /** Up or down in the order the language switcher shows. */
    public function move(Request $request, string $code): RedirectResponse
    {
        abort_if(Languages::find($code) === null, 404);
        LanguageSettings::move($code, $request->input('direction') === 'up' ? -1 : 1);

        return redirect()->route('admin.languages.index');
    }

    public function destroy(string $code): RedirectResponse
    {
        $language = Languages::find($code);
        abort_if($language === null, 404);

        if ($language->isDefault) {
            return back()->withErrors(['language' => __('admin.languages.errors.remove_main')]);
        }

        if (LanguageSettings::hasContent($code)) {
            return back()->withErrors(['language' => __('admin.languages.errors.has_content', ['name' => $language->name])]);
        }

        LanguageSettings::remove($code);

        return redirect()->route('admin.languages.index')->with('status', __('admin.languages.removed', ['name' => $language->name]));
    }

    /**
     * A language's prefix may not be ZeeMS's own, another language's, or the
     * address of a page or content type in the main language.
     *
     * @param  list<string>  $taken
     */
    private function checkPrefix(string $prefix, string $main, array $taken, string $field): void
    {
        $clash = in_array($prefix, Page::RESERVED_SLUGS, true)
            || in_array($prefix, $taken, true)
            || Page::query()->where('locale', $main)->where('slug', $prefix)->exists()
            || in_array($prefix, ContentType::prefixes($main), true);

        if ($clash) {
            throw ValidationException::withMessages([$field => __('admin.languages.errors.prefix_taken', ['prefix' => $prefix])]);
        }
    }
}
