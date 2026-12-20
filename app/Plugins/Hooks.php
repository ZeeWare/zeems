<?php

namespace App\Plugins;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Actions and filters, for plugins.
 *
 *   Actions run code at a point:   $hooks->on('front.not_found', fn (Request $r) => …)
 *   Filters change a value:        $hooks->filter('page.html', fn (string $html, Page $page) => …)
 *   Output hooks add HTML:         $hooks->on('head', fn (array $data) => '<meta …>')
 *
 * A callback that throws is reported and skipped, so one broken plugin never
 * takes the site down.
 */
class Hooks
{
    /** @var array<string, array<int, list<array{callable, ?string}>>> */
    private array $callbacks = [];

    /** @var array<string, string> Errors by plugin slug, from this request. */
    private array $errors = [];

    public function on(string $hook, callable $callback, int $priority = 10, ?string $plugin = null): void
    {
        $this->callbacks[$hook][$priority][] = [$callback, $plugin];
    }

    public function filter(string $hook, callable $callback, int $priority = 10, ?string $plugin = null): void
    {
        $this->on($hook, $callback, $priority, $plugin);
    }

    public function has(string $hook): bool
    {
        return ! empty($this->callbacks[$hook]);
    }

    /** Run an action's callbacks. */
    public function fire(string $hook, mixed ...$args): void
    {
        foreach ($this->sorted($hook) as [$callback, $plugin]) {
            $this->guard($hook, $plugin, fn () => $callback(...$args));
        }
    }

    /** Pass a value through a filter's callbacks. */
    public function apply(string $hook, mixed $value, mixed ...$args): mixed
    {
        foreach ($this->sorted($hook) as [$callback, $plugin]) {
            $value = $this->guard($hook, $plugin, fn () => $callback($value, ...$args), $value);
        }

        return $value;
    }

    /**
     * Collect the HTML of an output hook. Callbacks return a string, a view or
     * null. Strings are trusted HTML: plugins escape what they output.
     *
     * @param  array<string, mixed>  $data
     */
    public function render(string $hook, array $data = []): HtmlString
    {
        $html = '';

        foreach ($this->sorted($hook) as [$callback, $plugin]) {
            $html .= $this->guard($hook, $plugin, function () use ($callback, $data) {
                $output = $callback($data);

                return $output instanceof View ? $output->render() : (string) $output;
            }, '');
        }

        return new HtmlString($html);
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** Remove every callback a plugin added (used when it is disabled during a request). */
    public function forget(string $plugin): void
    {
        foreach ($this->callbacks as $hook => $priorities) {
            foreach ($priorities as $priority => $callbacks) {
                $this->callbacks[$hook][$priority] = array_values(array_filter($callbacks, fn ($c) => $c[1] !== $plugin));
            }
        }
    }

    /** @return list<array{callable, ?string}> */
    private function sorted(string $hook): array
    {
        $priorities = $this->callbacks[$hook] ?? [];
        ksort($priorities);

        return array_merge(...array_values($priorities));
    }

    private function guard(string $hook, ?string $plugin, callable $run, mixed $fallback = null): mixed
    {
        try {
            return $run();
        } catch (Throwable $e) {
            if ($plugin === null) {
                throw $e;
            }

            $this->errors[$plugin] = $hook.': '.$e->getMessage();
            Log::error("Plugin {$plugin} failed in {$hook}: ".$e->getMessage(), ['exception' => $e]);

            return $fallback;
        }
    }
}
