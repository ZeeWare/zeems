<?php

namespace App\Theme;

/**
 * Typefaces for theme settings of the type "font".
 *
 * The built-in ones are font stacks made of fonts that are already on the
 * visitor's device (after modernfontstacks.com): nothing is downloaded, so
 * pages stay fast and no visitor data goes to a font service. A theme can
 * add its own fonts as woff2 files in assets/ (see ThemeManifest::fonts()).
 */
final class Fonts
{
    /** @var array<string, array{label: string, stack: string}> */
    public const STACKS = [
        'system' => ['label' => 'System UI', 'stack' => 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif'],
        'neo-grotesque' => ['label' => 'Neo-grotesque', 'stack' => 'Inter, Roboto, "Helvetica Neue", "Arial Nova", "Nimbus Sans", Arial, sans-serif'],
        'humanist' => ['label' => 'Humanist', 'stack' => 'Seravek, "Gill Sans Nova", Ubuntu, Calibri, "DejaVu Sans", source-sans-pro, sans-serif'],
        'geometric-humanist' => ['label' => 'Geometric humanist', 'stack' => 'Avenir, Montserrat, Corbel, "URW Gothic", source-sans-pro, sans-serif'],
        'classical-humanist' => ['label' => 'Classical humanist', 'stack' => 'Optima, Candara, "Noto Sans", source-sans-pro, sans-serif'],
        'rounded' => ['label' => 'Rounded', 'stack' => 'ui-rounded, "Hiragino Maru Gothic ProN", Quicksand, Comfortaa, Manjari, "Arial Rounded MT", "Arial Rounded MT Bold", Calibri, source-sans-pro, sans-serif'],
        'industrial' => ['label' => 'Industrial', 'stack' => 'Bahnschrift, "DIN Alternate", "Franklin Gothic Medium", "Nimbus Sans Narrow", sans-serif-condensed, sans-serif'],
        'transitional' => ['label' => 'Transitional serif', 'stack' => 'Charter, "Bitstream Charter", "Sitka Text", Cambria, serif'],
        'old-style' => ['label' => 'Old style serif', 'stack' => '"Iowan Old Style", "Palatino Linotype", "URW Palladio L", P052, serif'],
        'didone' => ['label' => 'Didone', 'stack' => 'Didot, "Bodoni MT", "Noto Serif Display", "URW Palladio L", P052, Sylfaen, serif'],
        'slab-serif' => ['label' => 'Slab serif', 'stack' => 'Rockwell, "Rockwell Nova", "Roboto Slab", "DejaVu Serif", "Sitka Small", serif'],
        'monospace' => ['label' => 'Monospace', 'stack' => 'ui-monospace, "Cascadia Code", "Source Code Pro", Menlo, Consolas, "DejaVu Sans Mono", monospace'],
        'handwritten' => ['label' => 'Handwritten', 'stack' => '"Segoe Print", "Bradley Hand", Chilanka, TSCu_Comic, casual, cursive'],
    ];

    /**
     * Every font a theme's settings can pick, by key: the built-in stacks,
     * then the theme's own fonts as "theme:<key>".
     *
     * @return array<string, array{label: string, stack: string}>
     */
    public static function choices(?ThemeManifest $theme): array
    {
        $choices = [];

        foreach (self::STACKS as $key => $font) {
            $choices[$key] = ['label' => __('admin.theme_settings.fonts.'.$key), 'stack' => $font['stack']];
        }

        foreach ($theme?->fonts() ?? [] as $key => $font) {
            $choices['theme:'.$key] = ['label' => $font['name'], 'stack' => self::quote($font['family']).', '.$font['fallback']];
        }

        return $choices;
    }

    public static function quote(string $family): string
    {
        return '"'.str_replace(['"', '\\'], '', $family).'"';
    }
}
