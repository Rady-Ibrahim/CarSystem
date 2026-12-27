<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Actions\ManageUserAction;
use App\Domain\Admin\Services\AuditLogger;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\PhoneNormalizer;
use App\Domain\Shared\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(['active', 'suspended', 'deleted'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = User::query()->withTrashed()->withCount(['listings', 'favourites']);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['q'])) {
            $term = trim((string) $filters['q']);
            $phone = PhoneNormalizer::normalize($term);

            $query->where(function (Builder $inner) use ($term, $phone): void {
                if ($phone !== null) {
                    $inner->where('phone_hash', PhoneNormalizer::hash($phone))
                        ->orWhere('phone', $phone);
                }

                $inner->orWhere('name', 'like', '%'.$term.'%')
                    ->orWhere('public_id', 'like', '%'.$term.'%');
            });
        }

        $users = $query->orderByDesc('id')->paginate(20)->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'filters' => $filters,
            'isSuperAdmin' => $request->user('admin')?->isSuperAdmin() ?? false,
        ]);
    }

    public function show(Request $request, int $user, AuditLogger $audit): View
    {
        $model = User::query()->withTrashed()->findOrFail($user);
        $isSuperAdmin = $request->user('admin')?->isSuperAdmin() ?? false;

        if ($isSuperAdmin && $model->phone !== null) {
            $audit->log('user.phone_revealed', $model, [], [], ['fields' => ['phone']], $request->user('admin'));
        }

        $model->loadCount(['listings', 'favourites']);
        $listings = $model->listings()->withTrashed()->with(['brand', 'model', 'primaryImage'])->orderByDesc('id')->limit(20)->get();

        return view('admin.users.show', [
            'user' => $model,
            'listings' => $listings,
            'isSuperAdmin' => $isSuperAdmin,
        ]);
    }

    public function suspend(Request $request, int $user, ManageUserAction $action): RedirectResponse
    {
        $model = User::query()->withTrashed()->findOrFail($user);

        try {
            $action->suspend($model, $request->user('admin'));
        } catch (DomainException $e) {
            abort($e->status(), $e->getMessage());
        }

        return back()->with('status', 'تم تعليق حساب المستخدم.');
    }

    public function reactivate(Request $request, int $user, ManageUserAction $action): RedirectResponse
    {
        $model = User::query()->withTrashed()->findOrFail($user);

        try {
            $action->reactivate($model, $request->user('admin'));
        } catch (DomainException $e) {
            abort($e->status(), $e->getMessage());
        }

        return back()->with('status', 'تم تنشيط حساب المستخدم.');
    }
}
