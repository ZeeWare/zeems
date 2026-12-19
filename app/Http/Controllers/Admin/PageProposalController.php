<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Permission;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageProposal;
use App\Pages\PageInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Changes AI assistants proposed for published pages: whoever may publish
 * the page applies or discards them.
 */
class PageProposalController extends Controller
{
    public function apply(Request $request, PageProposal $proposal): RedirectResponse
    {
        $page = $this->authorizeProposal($request, $proposal);

        try {
            $data = PageInput::validate((array) $proposal->getAttribute('changes'), $request->user(), $page);
        } catch (ValidationException $e) {
            return back()->withErrors(['proposal' => __('admin.ai.proposal_invalid', ['errors' => implode(' ', array_merge(...array_values($e->errors())))])]);
        }

        $page->update($data);
        $proposal->decide(PageProposal::APPLIED, $request->user());

        return redirect()->route('admin.pages.edit', $page)->with('status', __('admin.ai.proposal_applied'));
    }

    public function discard(Request $request, PageProposal $proposal): RedirectResponse
    {
        $page = $this->authorizeProposal($request, $proposal);
        $proposal->decide(PageProposal::DISCARDED, $request->user());

        return redirect()->route('admin.pages.edit', $page)->with('status', __('admin.ai.proposal_discarded'));
    }

    private function authorizeProposal(Request $request, PageProposal $proposal): Page
    {
        abort_unless($proposal->status === PageProposal::PENDING, 404);
        $page = $proposal->page;
        abort_unless($request->user()->can(Permission::PAGES_PUBLISH) && $request->user()->can('update', $page), 403);

        return $page;
    }
}
