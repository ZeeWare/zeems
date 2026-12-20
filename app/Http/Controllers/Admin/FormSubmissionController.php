<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\FormSubmission;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What visitors sent with a form: a list, one answer at a time, and a CSV file. */
class FormSubmissionController extends Controller
{
    public function index(Form $form): View
    {
        return view('admin.forms.submissions', [
            'form' => $form,
            'submissions' => $form->submissions()->latest('id')->paginate(50),
        ]);
    }

    public function show(Form $form, FormSubmission $submission): View
    {
        if ($submission->read_at === null) {
            $submission->forceFill(['read_at' => now()])->save();
        }

        $submission->setRelation('form', $form);

        return view('admin.forms.submission', [
            'form' => $form,
            'submission' => $submission,
            'newer' => $form->submissions()->where('id', '>', $submission->id)->orderBy('id')->value('id'),
            'older' => $form->submissions()->where('id', '<', $submission->id)->orderByDesc('id')->value('id'),
        ]);
    }

    public function destroy(Form $form, FormSubmission $submission): RedirectResponse
    {
        $submission->delete();

        return redirect()->route('admin.forms.submissions.index', $form)->with('status', __('forms.submission_deleted'));
    }

    /** Every answer as CSV, with a column per field, for Excel, Numbers or Google Sheets. */
    public function export(Form $form): StreamedResponse
    {
        $fields = $form->fieldList();
        $name = $form->handle.'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($form, $fields) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // So Excel reads UTF-8.
            fputcsv($out, [__('forms.sent_at'), ...array_map(fn ($f) => $f->label, $fields), __('forms.page')]);

            $form->submissions()->orderBy('id')->chunk(500, function ($submissions) use ($out, $fields) {
                foreach ($submissions as $submission) {
                    fputcsv($out, [
                        $submission->created_at?->toDateTimeString(),
                        ...array_map(fn ($f) => self::cell($f->display($submission->value($f->key))), $fields),
                        $submission->page_url,
                    ]);
                }
            });

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Spreadsheets run cells starting with = + - @ as formulas: not from visitors. */
    private static function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
