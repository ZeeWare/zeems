<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Static\StaticSite;
use App\Static\StaticSiteBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use ZipArchive;

/**
 * Static mode: build status, "build now" and download as zip.
 */
class PublishController extends Controller
{
    public function show(): View
    {
        $output = StaticSite::outputPath();

        return view('admin.publish', [
            'enabled' => StaticSite::enabled(),
            'lastBuild' => StaticSite::lastBuild(),
            'needsBuild' => StaticSite::needsBuild(),
            'baseUrl' => StaticSite::baseUrl(),
            'output' => $output,
            'built' => is_file($output.'/index.html'),
            'canZip' => class_exists(ZipArchive::class),
        ]);
    }

    public function build(StaticSiteBuilder $builder): RedirectResponse
    {
        abort_unless(StaticSite::enabled(), 404);

        try {
            $result = $builder->build();
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('admin.publish.show')
                ->withErrors(['build' => __('admin.publish.failed', ['error' => $e->getMessage()])]);
        }

        return redirect()->route('admin.publish.show')
            ->with('status', __('admin.publish.built', [
                'pages' => $result->pages,
                'seconds' => number_format($result->seconds, 1),
            ]))
            ->with('warnings', $result->warnings);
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
}
