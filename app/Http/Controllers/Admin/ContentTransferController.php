<?php

namespace App\Http\Controllers\Admin;

use App\Content\Exporter;
use App\Content\Importer;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Export content types and entries as JSON, and import such a file.
 */
class ContentTransferController extends Controller
{
    public function export(Request $request): Response
    {
        $data = $request->validate([
            'types' => ['nullable', 'array'],
            'types.*' => ['string'],
            'entries' => ['nullable', 'boolean'],
        ]);

        $json = json_encode(
            Exporter::export($data['types'] ?? null, $request->boolean('entries')),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.Exporter::filename().'"',
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:51200']]);

        $data = json_decode((string) file_get_contents($request->file('file')->getRealPath()), true);

        try {
            $report = (new Importer($request->user(), $request->boolean('update_types'), $request->boolean('update_entries')))
                ->import(is_array($data) ? $data : []);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('admin.content-types.index')
            ->with('status', __('admin.content.import.done', array_diff_key($report, ['errors' => true])))
            ->with('import_errors', $report['errors']);
    }
}
