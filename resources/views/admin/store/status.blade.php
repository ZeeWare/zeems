{{-- What can be done with a package from the registry: install, update, or why not. --}}
@php($installed = $installer->installed($package->type, $package->slug))
@php($release = $package->latestCompatible())
@if ($installed && $release && version_compare($release->version, $installed->version(), '>'))
    <a class="btn btn-primary" href="{{ route('admin.store.updates') }}">{{ __('admin.store.update_to', ['version' => $release->version]) }}</a>
    <span class="muted small">{{ __('admin.store.installed_version', ['version' => $installed->version()]) }}</span>
@elseif ($installed)
    <span class="badge badge-ok">{{ __('admin.store.is_installed', ['version' => $installed->version()]) }}</span>
@elseif ($release)
    <form method="post" action="{{ route('admin.store.install', [$package->type->value, $package->slug]) }}">
        @csrf
        <button class="btn btn-primary" type="submit">{{ __('admin.store.install', ['version' => $release->version]) }}</button>
    </form>
@else
    <button class="btn btn-primary" type="button" disabled>{{ __('admin.store.install', ['version' => $package->latest()->version]) }}</button>
    <span class="error-text small">{{ $package->latest()->incompatibility() }}</span>
@endif
