# Theme settings

A theme can let administrators choose its colors, fonts and other details
under **Themes → Customize**, without touching its files. It describes what
can be chosen in the `settings` of its `theme.json`; ZeeMS builds the form,
checks what is entered, stores it and hands it to the theme.

The site's **logo** and **icon** are set on the same page. They belong to the
site, not the theme, so every theme gets them.

## Settings

```json
{
    "name": "Calm",
    "version": "1.0.0",
    "settings": [
        {"key": "accent", "type": "color", "group": {"en": "Colors", "sv": "Färger"},
         "label": {"en": "Accent", "sv": "Accent"}, "default": "#1a73e8",
         "css": "--accent", "contrast_with": "background"},
        {"key": "background", "type": "color", "group": "Colors", "label": "Background",
         "default": "#ffffff", "css": "--bg"},
        {"key": "accent_dark", "type": "color", "group": "Dark mode", "label": "Accent",
         "default": "#8ab4f8", "css": "--accent", "scheme": "dark"},
        {"key": "body_font", "type": "font", "label": "Text", "default": "humanist", "css": "--font-body"},
        {"key": "radius", "type": "number", "label": "Corners", "default": 8,
         "min": 0, "max": 24, "step": 2, "unit": "px", "css": "--radius"},
        {"key": "layout", "type": "select", "label": "Layout", "default": "wide",
         "options": {"wide": "Wide", "narrow": {"en": "Narrow", "sv": "Smal"}}},
        {"key": "show_tagline", "type": "checkbox", "label": "Show the tagline", "default": true}
    ]
}
```

Every setting has a `key` (lower case letters, digits and `_`) and a `type`.
`label`, `hint` and `group` are a string or one string per language; settings
with the same `group` are shown together.

| Type | Value | Notes |
| --- | --- | --- |
| `color` | `#rrggbb` | `contrast_with` names another color: the admin shows their WCAG contrast ratio and warns below 4.5:1 |
| `font` | a font key | see [Fonts](#fonts) |
| `number` | a number | `min`, `max`, `step`, and `unit` (`px`, `rem`, `%` …) for CSS. With both `min` and `max` it is a slider |
| `select` | one of `options` | `options` is `{"value": "Label"}` |
| `checkbox` | true or false | |
| `text`, `textarea` | text | |
| `image` | `/media/…` | an image from the media library |

A theme with a setting ZeeMS does not understand is shown as broken under
**Themes**, with the reason, so mistakes show up at once.

## Using the values

**In CSS.** A setting with `"css": "--accent"` becomes a custom property. ZeeMS
writes them in `<x-zeems.head />`, which every theme already includes:

```html
<style id="zeems-theme">html:root{--accent:#c0392b;--bg:#ffffff;--font-body:Seravek, …}…</style>
```

The theme's stylesheet keeps its own defaults in `:root` and uses the
properties:

```css
:root { --accent: #1a73e8; --font-body: system-ui, sans-serif; }
a { color: var(--accent); }
body { font-family: var(--font-body); }
```

`html:root` is a little more specific than `:root`, so the chosen values win
however the stylesheets are ordered. `color`, `font`, `number`, `select` and
`image` settings can have `css`; an image becomes `url("…")`.

**Dark mode.** A setting with `"scheme": "dark"` is written for dark mode: when
the visitor's device prefers it, unless the page has `<html
data-scheme="light">`, and always with `<html data-scheme="dark">`. Use the
same selectors in the theme's own CSS:

```css
@media (prefers-color-scheme: dark) {
    :root:not([data-scheme=light]) { --accent: #8ab4f8; --bg: #161617; }
}
:root[data-scheme=dark] { --accent: #8ab4f8; --bg: #161617; }
```

Zee Starter has a `color_scheme` setting (as the device, always light, always
dark) and sets `data-scheme` from it in its layout.

**In templates.** `$theme->setting('key')` gives the value, or the default:

```blade
@if ($theme->setting('show_tagline'))
    <p class="tagline">{{ $site['tagline'] }}</p>
@endif
<body class="layout-{{ $theme->setting('layout') }}">
```

**The logo.** `$site['logo']` is `['url' => …, 'width' => …, 'height' => …]`,
or null when the site has none:

```blade
<a class="brand" href="{{ $site['home'] }}">
    @if ($logo = $site['logo'])
        <img src="{{ $logo['url'] }}" alt="{{ $site['name'] }}" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}">
    @else
        {{ $site['name'] }}
    @endif
</a>
```

The icon needs nothing from the theme: `<x-zeems.head />` adds the `<link
rel="icon">`. The logo is also added to the home page's structured data as the
`Organization`'s logo.

## Fonts

A `font` setting offers font stacks made of fonts that are already on the
visitor's device, after [Modern Font Stacks](https://modernfontstacks.com).
Nothing is downloaded, so pages stay fast and no visitor data goes to a font
service:

`system`, `neo-grotesque`, `humanist`, `geometric-humanist`,
`classical-humanist`, `rounded`, `industrial`, `transitional`, `old-style`,
`didone`, `slab-serif`, `monospace`, `handwritten`

A theme can bring its own fonts as `.woff2` (or `.woff`) files in `assets/`:

```json
"fonts": {
    "lexend": {
        "name": "Lexend",
        "family": "Lexend",
        "fallback": "system-ui, sans-serif",
        "files": [
            {"src": "fonts/lexend.woff2", "weight": "100 900"},
            {"src": "fonts/lexend-italic.woff2", "weight": "100 900", "style": "italic"}
        ]
    }
}
```

They are offered in every `font` setting as `theme:lexend`, and can be a
default: `"default": "theme:lexend"`. ZeeMS writes their `@font-face` rules,
with `font-display: swap`; the browser only downloads the ones in use. Check
the font's license allows it to be shipped with the theme.

## How values are kept

- Values are stored per theme, so switching to another theme and back keeps
  them.
- Only values that differ from the theme's default are stored. When a theme
  update changes a default, sites that never changed that setting get the new
  one.
- A stored value that no longer fits (an option that was removed, a number
  outside a new `min` or `max`) falls back to the default.
- **Use the theme's defaults** on the Customize page forgets a theme's
  values. The logo and icon stay.
- Customizing a theme that is not active shows it in the preview to that
  administrator alone, like **Preview** under **Themes**.
- A static site is rebuilt when the settings change.
