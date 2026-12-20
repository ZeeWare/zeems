<?php

namespace ZeemsPlugins\SiteVerification;

use App\Plugins\PluginApi;

/**
 * Verification meta tags in <head>. In static mode they are part of every
 * built page, so verification works there too.
 */
class Plugin extends \App\Plugins\Plugin
{
    private const TAGS = [
        'google' => 'google-site-verification',
        'bing' => 'msvalidate.01',
        'yandex' => 'yandex-verification',
        'pinterest' => 'p:domain_verify',
        'facebook' => 'facebook-domain-verification',
    ];

    public function boot(PluginApi $zee): void
    {
        $zee->head(function () {
            $html = '';

            foreach (self::TAGS as $setting => $name) {
                if ($code = self::code((string) $this->setting($setting, ''))) {
                    $html .= '<meta name="'.e($name).'" content="'.e($code).'">'."\n";
                }
            }

            return $html;
        });
    }

    /** People often paste the whole tag: keep only the code. */
    public static function code(string $value): string
    {
        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $value, $m)) {
            $value = $m[1];
        }

        return trim($value);
    }
}
