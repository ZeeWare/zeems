<?php

namespace App\Content;

use App\Models\ContentType;
use App\Models\Entry;
use App\Seo\SeoMeta;

/**
 * An RSS 2.0 feed of a content type's newest entries, at /<prefix>/feed.xml,
 * for feed readers and newsletters.
 */
final class Feed
{
    public const ITEMS = 20;

    public static function rss(ContentType $type): string
    {
        $entries = $type->entries()->published()->inLanguage($type->contentLocale())->with(['contentType', 'author'])
            ->orderByDesc('published_at')->orderByDesc('id')->limit(self::ITEMS)->get();
        $site = SeoMeta::siteName();
        $self = $type->url().'/feed.xml';
        $x = fn (?string $text) => htmlspecialchars((string) $text, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">'."\n"
            ."<channel>\n"
            .'  <title>'.$x("{$type->name_plural} – {$site}")."</title>\n"
            .'  <link>'.$x($type->hasArchive() ? $type->url() : SeoMeta::home())."</link>\n"
            .'  <atom:link href="'.$x($self).'" rel="self" type="application/rss+xml"/>'."\n"
            .'  <description>'.$x("{$type->name_plural} – {$site}")."</description>\n"
            .'  <language>'.$x(app()->getLocale())."</language>\n";

        if ($entries->isNotEmpty()) {
            $xml .= '  <lastBuildDate>'.$entries->max('updated_at')->toRssString()."</lastBuildDate>\n";
        }

        foreach ($entries as $entry) {
            /** @var Entry $entry */
            $xml .= "  <item>\n"
                .'    <title>'.$x($entry->title)."</title>\n"
                .'    <link>'.$x($entry->url())."</link>\n"
                .'    <guid isPermaLink="true">'.$x($entry->url())."</guid>\n"
                .'    <pubDate>'.($entry->published_at ?? $entry->created_at)->toRssString()."</pubDate>\n"
                .'    <description>'.$x($entry->meta_description ?: $entry->excerpt(300))."</description>\n";

            foreach ($type->fieldList() as $field) {
                foreach ($field->hasTerms() ? $field->terms($entry->field($field->key)) : [] as $label) {
                    $xml .= '    <category>'.$x($label)."</category>\n";
                }
            }

            $xml .= "  </item>\n";
        }

        return $xml."</channel>\n</rss>\n";
    }
}
