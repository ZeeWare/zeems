<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Role;
use App\Http\Controllers\Controller;
use App\Mcp\Registry;
use App\Models\AccessToken;
use App\Models\AiActivity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * For administrators: every access token, and the log of what AI assistants
 * did with them.
 */
class AiController extends Controller
{
    public function index(Request $request): View
    {
        $outcome = in_array($request->query('outcome'), [AiActivity::OK, AiActivity::ERROR, AiActivity::DENIED, AiActivity::PROPOSED, 'changes'], true) ? $request->query('outcome') : null;
        $userId = $request->integer('user') ?: null;

        $activity = AiActivity::query()->with('user')
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when($outcome === 'changes', fn ($q) => $q->whereNotIn('tool', self::readOnlyTools())->whereIn('outcome', [AiActivity::OK, AiActivity::PROPOSED]))
            ->when($outcome && $outcome !== 'changes', fn ($q) => $q->where('outcome', $outcome))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.ai.index', [
            'tokens' => AccessToken::query()->with('user')->latest()->get(),
            'activity' => $activity,
            'outcome' => $outcome,
            'userId' => $userId,
            'users' => User::query()->whereIn('id', AiActivity::query()->select('user_id')->distinct())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** @return list<string> */
    public static function readOnlyTools(): array
    {
        $registry = app(Registry::class);
        $tools = [];

        foreach (Role::cases() as $role) {
            $user = new User(['role' => $role->value]);

            foreach ($registry->tools($user) as $tool) {
                if ($tool->isReadOnly()) {
                    $tools[] = $tool->name();
                }
            }
        }

        return array_values(array_unique($tools));
    }
}
