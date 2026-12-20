<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Languages\Languages;
use App\Languages\Xliff;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Page;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Translations as XLIFF, for translation agencies: export the main
 * language's pages and entries for a language, and import the translated
 * file. See docs/FLERSPRAK.md.
 */
class TranslationController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(Languages::isMultilingual(), 404);

        $targets = array_filter($request->user()->writableLanguages(), fn ($l) => ! $l->isDefault);

        return view('admin.translations', [
            'targets' => $targets,
            'main' => Languages::default(),
            'counts' => collect($targets)->map(fn ($l) => $this->sources($l->code, 'todo')->count())->all(),
            'types' => array_filter(ContentType::cached(), fn (ContentType $t) => $t->isTranslatable()),
        ]);
    }

    public function export(Request $request): Response
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(array_keys(Languages::all()))],
            'scope' => ['nullable', 'in:todo,all'],
        ]);
        abort_if($data['locale'] === Languages::defaultCode() || ! $request->user()->canWriteLanguage($data['locale']), 403);

        $sources = $this->sources($data['locale'], $data['scope'] ?? 'todo');
        $name = 'zeems-'.Languages::defaultCode().'-'.$data['locale'].'-'.now()->format('Y-m-d').'.xlf';

        return response(Xliff::export($sources, $data['locale']), 200, [
            'Content-Type' => 'application/x-xliff+xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:20480']]);

        try {
            $report = Xliff::import((string) file_get_contents($request->file('file')->getRealPath()), $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('admin.translations.index')
            ->with('status', __('admin.languages.xliff.imported', ['created' => $report['created'], 'updated' => $report['updated']]))
            ->with('xliff_errors', $report['errors']);
    }

    /**
     * The main language's pages and entries to send: those not translated
     * or out of date ("todo"), or all.
     *
     * @return Collection<int, Page|Entry>
     */
    private function sources(string $locale, string $scope): Collection
    {
        $main = Languages::defaultCode();
        $pages = Page::query()->where('locale', $main)->orderByDesc('is_home')->orderBy('title')->get();
        $entries = Entry::query()->with('contentType')->where('locale', $main)
            ->whereIn('content_type_id', array_map(fn ($t) => $t->id, array_filter(ContentType::cached(), fn (ContentType $t) => $t->isTranslatable())))
            ->orderBy('content_type_id')->orderBy('title')->get();
        $all = $pages->concat($entries);

        if ($scope === 'all') {
            return $all->values();
        }

        return $all->filter(function ($source) use ($locale) {
            $translation = $source->translation($locale);

            return $translation === null || $translation->isOutdated($source);
        })->values();
    }
}
