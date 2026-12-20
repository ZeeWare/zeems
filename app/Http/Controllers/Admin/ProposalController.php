<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Permission;
use App\Content\EntryInput;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\Page;
use App\Models\Proposal;
use App\Pages\PageInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Changes AI assistants proposed for published pages and entries: whoever
 * may publish them applies or discards them.
 */
class ProposalController extends Controller
{
    public function apply(Request $request, Proposal $proposal): RedirectResponse
    {
        $subject = $this->authorizeProposal($request, $proposal);
        $changes = (array) $proposal->getAttribute('changes');

        try {
            $data = $subject instanceof Entry
                ? EntryInput::validate($changes, $request->user(), $subject->contentType, $subject)
                : PageInput::validate($changes, $request->user(), $subject);
        } catch (ValidationException $e) {
            return back()->withErrors(['proposal' => __('admin.ai.proposal_invalid', ['errors' => implode(' ', array_merge(...array_values($e->errors())))])]);
        }

        $subject->update($data);
        $proposal->decide(Proposal::APPLIED, $request->user());

        return redirect($this->editUrl($subject))->with('status', __('admin.ai.proposal_applied'));
    }

    public function discard(Request $request, Proposal $proposal): RedirectResponse
    {
        $subject = $this->authorizeProposal($request, $proposal);
        $proposal->decide(Proposal::DISCARDED, $request->user());

        return redirect($this->editUrl($subject))->with('status', __('admin.ai.proposal_discarded'));
    }

    private function authorizeProposal(Request $request, Proposal $proposal): Page|Entry
    {
        abort_unless($proposal->status === Proposal::PENDING, 404);
        $subject = $proposal->subject() ?? abort(404);
        abort_unless($request->user()->can(Permission::PAGES_PUBLISH) && $request->user()->can('update', $subject), 403);

        return $subject;
    }

    private function editUrl(Page|Entry $subject): string
    {
        return $subject instanceof Entry
            ? route('admin.entries.edit', [$subject->contentType, $subject])
            : route('admin.pages.edit', $subject);
    }
}
