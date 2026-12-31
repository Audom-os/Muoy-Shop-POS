<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Accounts that may sign in to Admin. Owners cannot change their own account
 * here, so there is always at least one working owner left.
 */
class UserController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(
            User::query()->withCount('sales')->orderByDesc('is_active')->orderBy('id')
                ->get(['id', 'name', 'email', 'role', 'permissions', 'is_active'])
        );
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(User::create($this->validated($request)), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->notSelf($request, $user);
        $data = $this->validated($request, $user);
        $newPassword = ! empty($data['password']);
        if (! $newPassword) {
            unset($data['password']);
        }

        DB::transaction(function () use ($user, $data, $newPassword) {
            $user->update($data);
            if ($newPassword || ! $user->is_active) {
                $user->signOutEverywhere();
            }
        });

        return response()->json($user);
    }

    public function destroy(Request $request, User $user): Response
    {
        $this->notSelf($request, $user);
        abort_if($user->sales()->exists() || $user->stockMovements()->exists(), 422,
            'គណនីនេះមានប្រវត្តិការងាររួចហើយ មិនអាចលុបបានទេ។ សូមបិទគណនីជំនួសវិញ។');

        DB::transaction(function () use ($user) {
            $user->signOutEverywhere();
            $user->delete();
        });

        return response()->noContent();
    }

    private function notSelf(Request $request, User $user): void
    {
        abort_if($request->user()->is($user), 422, 'សូមកែគណនីរបស់អ្នកនៅ «ការកំណត់»');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::min(8)],
            'role' => ['required', Rule::in(User::ROLES)],
            'permissions' => 'sometimes|array',
            'permissions.*' => ['string', 'distinct', Rule::in(User::PERMISSIONS)],
            'is_active' => 'required|boolean',
        ]);
    }
}
