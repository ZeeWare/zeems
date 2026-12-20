<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Permission;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Static\Deploy\Deployer;
use App\Static\Deploy\DeployException;
use App\Static\Deploy\DeployResult;
use App\Static\StaticSite;
use App\Static\StaticSiteBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use ZipArchive;

/**
 * Static mode: build status, "build now", download as zip, and sending the
 * site to FTP, SFTP, S3 or Netlify.
 */
class PublishController extends Controller
{
    public function __construct(private readonly Deployer $deployer) {}

    public function show(): View
    {
        $output = StaticSite::outputPath();
        $type = $this->deployer->type();

        return view('admin.publish', [
            'enabled' => StaticSite::enabled(),
            'lastBuild' => StaticSite::lastBuild(),
            'needsBuild' => StaticSite::needsBuild(),
            'baseUrl' => StaticSite::baseUrl(),
            'output' => $output,
            'built' => is_file($output.'/index.html'),
            'canZip' => class_exists(ZipArchive::class),
            'deploy' => [
                'type' => $type,
                'auto' => (bool) Setting::get('deploy.auto', false),
                'description' => $this->deployer->describe(),
                'last' => $this->deployer->last(),
                'types' => request()->user()->cannot(Permission::DEPLOY_CONFIGURE) ? [] : collect(Deployer::TYPES)->mapWithKeys(fn ($t) => [$t => [
                    'fields' => Deployer::fields($t),
                    'values' => collect($this->deployer->config($t))
                        ->map(fn ($value, $name) => (Deployer::fields($t)[$name]['secret'] ?? false) ? '' : $value)
                        ->all(),
                    'stored' => $this->deployer->storedSecrets($t),
                ]])->all(),
                'ftp' => extension_loaded('ftp'),
            ],
        ]);
    }

    public function build(Request $request, StaticSiteBuilder $builder): RedirectResponse
    {
        abort_unless(StaticSite::enabled(), 404);

        try {
            $result = $builder->build(full: $request->boolean('full'));
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('admin.publish.show')
                ->withErrors(['build' => __('admin.publish.failed', ['error' => $e->getMessage()])]);
        }

        $redirect = redirect()->route('admin.publish.show')
            ->with('status', $result->incremental
                ? __($result->removed > 0 ? 'admin.publish.built_changes_removed' : 'admin.publish.built_changes', [
                    'pages' => $result->pages,
                    'removed' => $result->removed,
                    'seconds' => number_format($result->seconds, 1),
                ])
                : __('admin.publish.built', [
                    'pages' => $result->pages,
                    'seconds' => number_format($result->seconds, 1),
                ]))
            ->with('warnings', $result->warnings);

        if ($this->deployer->automatic()) {
            try {
                $redirect->with('deployed', $this->sentMessage($this->deployer->deploy()));
            } catch (DeployException $e) {
                $redirect->withErrors(['deploy' => $e->getMessage()]);
            }
        }

        return $redirect;
    }

    public function target(Request $request): RedirectResponse
    {
        abort_unless(StaticSite::enabled(), 404);

        $type = $request->input('type') ?: null;
        $rules = ['type' => ['nullable', Rule::in(Deployer::TYPES)], 'auto' => ['boolean'], 'forget' => ['array']];

        if (in_array($type, Deployer::TYPES, true)) {
            $stored = $this->deployer->storedSecrets($type);
            $forget = (array) $request->input('forget', []);

            foreach (Deployer::fields($type) as $name => $field) {
                $required = ($field['required'] ?? false) && (! ($field['secret'] ?? false) || ! in_array($name, $stored, true) || in_array($name, $forget, true));
                $rules["$type.$name"] = array_values(array_filter([
                    $required ? 'required' : 'nullable',
                    match ($field['input']) {
                        'number' => 'integer',
                        'checkbox' => 'boolean',
                        'url' => 'url:http,https',
                        default => 'string',
                    },
                    $field['input'] === 'number' ? 'between:1,65535' : null,
                    in_array($field['input'], ['text', 'password', 'url'], true) ? 'max:255' : null,
                    $field['input'] === 'textarea' ? 'max:20000' : null,
                    $name === 'host' ? 'regex:/^[A-Za-z0-9.\-:\[\]]+$/' : null,
                    $name === 'bucket' ? 'regex:/^[a-z0-9][a-z0-9.\-]{1,61}[a-z0-9]$/' : null,
                    $name === 'region' ? 'regex:/^[a-z0-9\-]+$/' : null,
                ]));
            }
        }

        $data = $request->validate($rules, [], collect(Deployer::fields((string) $type))
            ->mapWithKeys(fn ($f, $name) => ["$type.$name" => __('admin.deploy.fields.'.$name)])->all());

        $this->deployer->save($type, (array) ($data[$type] ?? []), $request->boolean('auto') && $type !== null, (array) ($data['forget'] ?? []));

        return redirect()->route('admin.publish.show')->with('status', __('admin.deploy.saved'));
    }

    public function check(): RedirectResponse
    {
        abort_unless(StaticSite::enabled(), 404);

        try {
            $reached = $this->deployer->check();
        } catch (DeployException $e) {
            return redirect()->route('admin.publish.show')->withErrors(['deploy' => $e->getMessage()]);
        }

        return redirect()->route('admin.publish.show')->with('status', __('admin.deploy.check_ok', ['target' => $reached]));
    }

    public function deploy(Request $request): RedirectResponse
    {
        abort_unless(StaticSite::enabled(), 404);
        set_time_limit(0);

        try {
            $result = $this->deployer->deploy($request->boolean('all'));
        } catch (DeployException $e) {
            return redirect()->route('admin.publish.show')->withErrors(['deploy' => $e->getMessage()]);
        }

        return redirect()->route('admin.publish.show')->with('deployed', $this->sentMessage($result));
    }

    public function download(): BinaryFileResponse
    {
        $output = StaticSite::outputPath();
        abort_unless(class_exists(ZipArchive::class) && is_file($output.'/index.html'), 404);

        $zipPath = tempnam(sys_get_temp_dir(), 'zeems-static');
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach (File::allFiles($output, hidden: true) as $file) {
            if ($file->getFilename() !== '.zeems-build') {
                $zip->addFile($file->getPathname(), str_replace('\\', '/', $file->getRelativePathname()));
            }
        }

        $zip->close();

        $name = str(str_replace('.', '-', parse_url(StaticSite::baseUrl(), PHP_URL_HOST) ?: 'site'))->slug().'-'.now()->format('Y-m-d-His').'.zip';

        return response()->download($zipPath, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    private function sentMessage(DeployResult $result): string
    {
        return $result->uploaded === 0 && $result->deleted === 0
            ? __('admin.deploy.nothing_changed', ['target' => $this->deployer->describe()])
            : trim(trans_choice('admin.deploy.sent', $result->uploaded, [
                'count' => $result->uploaded,
                'size' => self::size($result->bytes),
                'target' => $this->deployer->describe(),
                'seconds' => number_format($result->seconds, 1),
            ]).' '.($result->deleted ? trans_choice('admin.deploy.deleted', $result->deleted, ['count' => $result->deleted]) : ''));
    }

    public static function size(int $bytes): string
    {
        return $bytes >= 1048576 ? number_format($bytes / 1048576, 1).' MB' : max(1, (int) round($bytes / 1024)).' kB';
    }
}
