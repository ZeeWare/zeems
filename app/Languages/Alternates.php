<?php

namespace App\Languages;

use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Page;

/**
 * The addresses of a page in every language: for hreflang in <head>, and
 * for the language switcher in themes.
 */
final class Alternates
{
    /**
     * The published translations of a page or entry, by language code,
     * itself included. Empty on a site with one language.
     *
     * @return array<string, string>
     */
    public static function forContent(Page|Entry $content): array
    {
        if (! Languages::isMultilingual()) {
            return [];
        }

        $published = Languages::published();
        $urls = [];

        foreach ($content->translationSet(publishedOnly: true) as $code => $translation) {
            if (isset($published[$code]) && ! $translation->noindex) {
                if ($translation instanceof Entry) {
                    $translation->setRelation('contentType', $content->contentType);
                }

                $urls[$code] = $translation->url();
            }
        }

        return $urls;
    }

    /** @return array<string, string> Every published language's home page. */
    public static function forHome(): array
    {
        if (! Languages::isMultilingual()) {
            return [];
        }

        return array_map(fn (Language $language) => $language->url('/'), Languages::published());
    }

    /** @return array<string, string> A content type's archive in every published language. */
    public static function forArchive(ContentType $type): array
    {
        if (! Languages::isMultilingual()) {
            return [];
        }

        return array_map(fn (Language $language) => $type->url(1, $language->code), Languages::published());
    }

    /**
     * The language switcher: every language the viewer sees, linking to this
     * page in that language, or to the language's home page when it has not
     * been translated.
     *
     * @param  array<string, string>  $alternates
     * @return list<array{code: string, name: string, hreflang: string, url: string, current: bool, translated: bool}>
     */
    public static function links(array $alternates): array
    {
        $current = Languages::currentCode();
        $links = [];

        foreach (Languages::visible() as $code => $language) {
            $links[] = [
                'code' => $code,
                'name' => $language->name,
                'hreflang' => $language->hreflang(),
                'url' => $alternates[$code] ?? ($code === $current ? url()->current() : $language->url('/')),
                'current' => $code === $current,
                'translated' => isset($alternates[$code]),
            ];
        }

        return $links;
    }
}
