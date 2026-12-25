<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountSuspensionService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    /**
     * Find an account. Suspended ones come first, then the newest.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $pattern = '%'.addcslashes($search, '%_\\').'%';

        return view('admin.accounts', [
            'search' => $search,
            'accounts' => User::query()
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $account) => $account
                    ->where('name', 'like', $pattern)
                    ->orWhere('phone', 'like', $pattern)
                    ->orWhere('email', 'like', $pattern)))
                ->orderByRaw('suspended_at is null')
                ->latest('id')
                ->simplePaginate(20)
                ->withQueryString(),
        ]);
    }

    /**
     * Say what the change does and how many people it affects, before anything is saved.
     */
    public function confirm(User $account, string $change, AccountSuspensionService $suspension): View
    {
        abort_if($account->is_admin, 404);

        $effects = $change === 'suspend' ? $suspension->effects($account) : ['trips' => 0, 'people' => 0];

        return view('admin.account-confirm', [
            'account' => $account,
            'change' => $change,
            'tripsAffected' => $effects['trips'],
            'peopleAffected' => $effects['people'],
        ]);
    }

    public function update(Request $request, User $account, string $change, AccountSuspensionService $suspension): RedirectResponse
    {
        abort_if($account->is_admin, 404);

        $change === 'suspend'
            ? $suspension->suspend($account, $request->user())
            : $suspension->restore($account, $request->user());

        return redirect()->route('admin.accounts')->with('status', $change === 'suspend'
            ? "أوقفنا حساب {$account->name}."
            : "أعدنا حساب {$account->name}.");
    }
}
