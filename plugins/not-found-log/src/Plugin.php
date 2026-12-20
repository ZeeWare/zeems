<?php

namespace ZeemsPlugins\NotFoundLog;

use App\Auth\Permission;
use App\Mcp\Tool;
use App\Plugins\PluginApi;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class Plugin extends \App\Plugins\Plugin
{
    public const TABLE = 'plugin_not_found_log';

    public function boot(PluginApi $zee): void
    {
        $zee->on('front.not_found', fn (Request $request) => $this->record($request));

        $zee->adminRoutes(function () {
            Route::get('/', [LogController::class, 'index'])->name('index');
            Route::post('redirect', [LogController::class, 'redirect'])->name('redirect');
            Route::delete('{id}', [LogController::class, 'destroy'])->name('destroy');
            Route::delete('/', [LogController::class, 'clear'])->name('clear');
        }, Permission::REDIRECTS_MANAGE);

        $zee->menu(__('not-found-log::log.menu'), 'admin.plugin.not-found-log.index', Permission::REDIRECTS_MANAGE);

        // For AI assistants: "not_found_log_list" on the MCP server.
        $zee->mcpTool(Tool::make('list')
            ->title('Addresses not found')
            ->description('Addresses visitors tried that do not exist, most tried first. Add redirects for them with create_redirect.')
            ->input(['days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365, 'description' => 'Seen in the last N days (default 30).']])
            ->permission(Permission::REDIRECTS_MANAGE)
            ->readOnly()
            ->handle(fn (array $args) => ['addresses' => DB::table(self::TABLE)
                ->where('last_seen_at', '>=', now()->subDays($args['days'] ?? 30))
                ->orderByDesc('hits')->limit(100)
                ->get(['path', 'hits', 'referrer', 'last_seen_at'])
                ->all()]));

        $zee->dashboardCard(function () {
            if (! auth()->user()?->can(Permission::REDIRECTS_MANAGE)) {
                return null;
            }

            return view('not-found-log::card', [
                'rows' => DB::table(self::TABLE)->where('last_seen_at', '>=', now()->subDays(7))->orderByDesc('hits')->limit(5)->get(),
            ]);
        });
    }

    public function record(Request $request): void
    {
        $path = '/'.ltrim(rawurldecode($request->getPathInfo()), '/');

        if (strlen($path) > 255 || $this->ignored($path) || $request->user()) {
            return;
        }

        $referrer = substr((string) $request->headers->get('referer'), 0, 500) ?: null;
        $now = now();

        $updates = ['hits' => DB::raw('hits + 1'), 'last_seen_at' => $now, 'updated_at' => $now] + ($referrer ? ['referrer' => $referrer] : []);

        if (DB::table(self::TABLE)->where('path', $path)->update($updates) === 0) {
            try {
                DB::table(self::TABLE)->insert(['path' => $path, 'hits' => 1, 'referrer' => $referrer, 'last_seen_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            } catch (UniqueConstraintViolationException) {
                DB::table(self::TABLE)->where('path', $path)->update($updates); // Two visits at once.
            }
        }

        // Now and then, forget old entries.
        if (random_int(1, 100) === 1) {
            DB::table(self::TABLE)->where('last_seen_at', '<', $now->copy()->subDays(max(1, (int) $this->setting('keep_days', 90))))->delete();
        }
    }

    private function ignored(string $path): bool
    {
        foreach (preg_split('/\R/', (string) $this->setting('ignore', '')) as $prefix) {
            $prefix = trim($prefix);

            if ($prefix !== '' && str_starts_with(strtolower($path), strtolower($prefix))) {
                return true;
            }
        }

        // Files with an extension are usually assets and probes, not pages.
        return (bool) preg_match('~\.(php|asp|aspx|jsp|cgi|env|ini|sql|bak|zip|gz|map)$~i', $path);
    }
}
