<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreRequest;
use App\Packages\PackageException;
use App\Packages\PackageType;
use App\Store\Registry;
use App\Store\RegistryPackage;
use App\Store\StoreInstaller;
use App\Store\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The plugin and theme store: browse the registry, install, and update.
 * Plugins need plugins.manage, themes need themes.manage.
 */
class StoreController extends Controller
{
    public function index(Request $request): View
    {
        $types = $this->types($request);
        abort_if($types === [], 403);
        $type = PackageType::tryFrom((string) $request->query('type')) ?? $types[0];
        abort_unless(in_array($type, $types, true), 403);

        $query = trim((string) $request->query('q'));
        $category = (string) $request->query('category');
        [$packages, $error] = $this->packages();

        $packages = array_filter($packages, fn (RegistryPackage $p) => $p->type === $type
            && $p->matches($query)
            && ($category === '' || in_array($category, $p->categories(), true)));

        return view('admin.store.index', [
            'types' => $types,
            'type' => $type,
            'query' => $query,
            'category' => $category,
            'categories' => $error === null || $packages !== [] ? $this->categoriesFor($type) : [],
            'packages' => $packages,
            'error' => $error,
            'problem' => $this->registry()->problem(),
            'fetchedAt' => $this->registry()->fetchedAt(),
            'installer' => $this->installer(),
            'updates' => $this->updateCount($types),
            'requests' => StoreRequest::query()->pending()->with('user')->latest()->get()
                ->filter(fn (StoreRequest $r) => in_array($r->packageType(), $types, true)),
        ]);
    }

    public function show(Request $request, string $type, string $slug): View
    {
        $type = $this->type($request, $type);
        [, $error] = $this->packages();
        $package = $error === null || $this->registry()->cachedPackages() !== [] ? $this->registry()->find($type, $slug) : null;
        abort_if($package === null, 404);

        return view('admin.store.show', [
            'package' => $package,
            'installed' => $this->installer()->installed($type, $slug),
            'release' => $package->latestCompatible(),
            'categories' => $this->registry()->categories(),
        ]);
    }

    public function install(Request $request, string $type, string $slug): RedirectResponse
    {
        $type = $this->type($request, $type);

        try {
            $manifest = $this->installer()->install($type, $slug);
        } catch (PackageException $e) {
            return back()->withErrors(['store' => $e->getMessage()]);
        }

        return redirect()->route($type === PackageType::Plugin ? 'admin.plugins.index' : 'admin.themes.index')
            ->with('status', __('admin.store.installed_'.$type->value, ['name' => $manifest->name(), 'version' => $manifest->version()]));
    }

    /** Carry out what an AI assistant suggested: install or update the package. */
    public function approveRequest(Request $request, StoreRequest $storeRequest): RedirectResponse
    {
        $type = $this->type($request, $storeRequest->type);
        abort_unless($storeRequest->status === StoreRequest::PENDING, 404);

        try {
            $message = $storeRequest->action === 'update'
                ? __('admin.store.updated', ['name' => ($r = $this->installer()->update($type, $storeRequest->slug))['manifest']->name(), 'from' => $r['from'], 'to' => $r['manifest']->version()])
                : __('admin.store.installed_'.$type->value, ['name' => ($m = $this->installer()->install($type, $storeRequest->slug))->name(), 'version' => $m->version()]);
        } catch (PackageException $e) {
            return back()->withErrors(['store' => $e->getMessage()]);
        }

        $storeRequest->decide(StoreRequest::DONE, $request->user());

        return back()->with('status', $message);
    }

    public function dismissRequest(Request $request, StoreRequest $storeRequest): RedirectResponse
    {
        $this->type($request, $storeRequest->type);
        $storeRequest->decide(StoreRequest::DISMISSED, $request->user());

        return back()->with('status', __('admin.ai.request_dismissed'));
    }

    public function refresh(Request $request): RedirectResponse
    {
        abort_if($this->types($request) === [], 403);

        try {
            $this->registry()->refresh();
        } catch (PackageException $e) {
            return back()->withErrors(['store' => $e->getMessage()]);
        }

        return back()->with('status', __('admin.store.refreshed'));
    }

    public function updates(Request $request, Updates $updates): View
    {
        $types = $this->types($request);
        abort_if($types === [], 403);
        $error = null;

        try {
            $available = $updates->available();
        } catch (PackageException $e) {
            $available = [];
            $error = $e->getMessage();
        }

        return view('admin.store.updates', [
            'types' => $types,
            'updates' => array_filter($available, fn ($u) => in_array($u['type'], $types, true)),
            'error' => $error ?? $this->registry()->error(),
            'problem' => $this->registry()->problem(),
            'fetchedAt' => $this->registry()->fetchedAt(),
        ]);
    }

    /** Update one package (package=type:slug), or all of them (all=1). */
    public function update(Request $request, Updates $updates): RedirectResponse
    {
        $types = $this->types($request);

        try {
            $available = array_filter($updates->available(), fn ($u) => in_array($u['type'], $types, true));
        } catch (PackageException $e) {
            return back()->withErrors(['store' => $e->getMessage()]);
        }

        if (! $request->boolean('all')) {
            $available = array_intersect_key($available, [(string) $request->input('package') => true]);
            abort_if($available === [], 404);
        }

        $done = [];
        $errors = [];

        foreach ($available as $update) {
            try {
                $result = $this->installer()->update($update['type'], $update['slug']);
                $done[] = __('admin.store.updated', ['name' => $result['manifest']->name(), 'from' => $result['from'], 'to' => $result['manifest']->version()]);
            } catch (PackageException $e) {
                $errors[] = $e->getMessage();
            }
        }

        $redirect = redirect()->route('admin.store.updates');

        if ($done !== []) {
            $redirect->with('status', implode(' ', $done));
        }

        return $errors !== [] ? $redirect->withErrors(['store' => implode("\n", $errors)]) : $redirect;
    }

    /** Resolved per request: the router keeps controller instances, and the registry changes. */
    private function registry(): Registry
    {
        return app(Registry::class);
    }

    private function installer(): StoreInstaller
    {
        return app(StoreInstaller::class);
    }

    /** @return list<PackageType> The types the user may manage. */
    private function types(Request $request): array
    {
        return array_values(array_filter(PackageType::cases(), fn (PackageType $t) => $request->user()->can($t->permission())));
    }

    private function type(Request $request, string $value): PackageType
    {
        $type = PackageType::tryFrom($value) ?? abort(404);
        abort_unless($request->user()->can($type->permission()), 403);

        return $type;
    }

    /** @return array{array<string, RegistryPackage>, ?string} The packages, and why the registry could not be fetched. */
    private function packages(): array
    {
        if ($problem = $this->registry()->problem()) {
            return [[], $problem];
        }

        try {
            return [$this->registry()->packages(), $this->registry()->error()];
        } catch (PackageException $e) {
            return [[], $e->getMessage()];
        }
    }

    /** @return array<string, string> */
    private function categoriesFor(PackageType $type): array
    {
        $used = [];
        foreach ($this->registry()->packages() as $package) {
            if ($package->type === $type) {
                $used += array_flip($package->categories());
            }
        }

        return array_intersect_key($this->registry()->categories(), $used);
    }

    /** @param  list<PackageType>  $types */
    private function updateCount(array $types): int
    {
        try {
            return count(array_filter(app(Updates::class)->available(false), fn ($u) => in_array($u['type'], $types, true)));
        } catch (\Throwable) {
            return 0;
        }
    }
}
