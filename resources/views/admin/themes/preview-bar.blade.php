{{-- Added to public pages while an administrator previews a theme. Styled inline: the theme's CSS is unknown. --}}
<div id="zeems-theme-preview" role="region" aria-label="{{ __('admin.themes.preview') }}" style="position:fixed;left:16px;right:16px;bottom:16px;z-index:2147483647;display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;padding:12px 16px;border-radius:10px;background:#1f2937;color:#fff;font:14px/1.4 system-ui,-apple-system,'Segoe UI',sans-serif;box-shadow:0 8px 24px rgba(0,0,0,.25)">
    <span>{{ __('admin.themes.previewing', ['name' => $manifest?->name()]) }}</span>
    <span style="display:flex;gap:8px">
        <form method="post" action="{{ route('admin.themes.activate', $manifest?->slug()) }}" style="margin:0">
            <input type="hidden" name="_token" value="{{ csrf_token() }}">
            <button type="submit" style="font:inherit;padding:6px 14px;border:0;border-radius:6px;background:#2563eb;color:#fff;cursor:pointer">{{ __('admin.themes.activate') }}</button>
        </form>
        <form method="post" action="{{ route('admin.themes.preview.stop') }}" style="margin:0">
            <input type="hidden" name="_token" value="{{ csrf_token() }}">
            <button type="submit" style="font:inherit;padding:6px 14px;border:1px solid #6b7280;border-radius:6px;background:transparent;color:#fff;cursor:pointer">{{ __('admin.themes.stop_preview') }}</button>
        </form>
    </span>
</div>
