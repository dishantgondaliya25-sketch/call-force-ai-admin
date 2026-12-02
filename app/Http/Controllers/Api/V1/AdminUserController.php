<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminUser\StoreAdminUserRequest;
use App\Http\Requests\AdminUser\UpdateAdminUserRequest;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::query()->orderByDesc('id');

        if ($search = $request->string('search')->trim()->value()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($role = $request->string('role')->trim()->value()) {
            $query->where('role', $role);
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        return response()->json(
            $query->paginate($request->integer('per_page', 15))
        );
    }

    public function store(StoreAdminUserRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['is_active'] = $data['is_active'] ?? true;

        $user = User::create($data);

        AuditLogger::log('admin_user.created', $user, null, [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'is_active' => $user->is_active,
        ]);

        return response()->json(['data' => $user], 201);
    }

    public function update(UpdateAdminUserRequest $request, User $adminUser): JsonResponse
    {
        $data = $request->validated();

        if ($adminUser->id === $request->user()->id && array_key_exists('is_active', $data) && ! $data['is_active']) {
            return response()->json([
                'message' => 'You cannot deactivate your own active Super Admin account.',
            ], 422);
        }

        if ($adminUser->id === $request->user()->id && isset($data['role']) && $data['role'] !== $adminUser->role) {
            return response()->json([
                'message' => 'You cannot change your own role.',
            ], 422);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $oldValues = $adminUser->only(['name', 'email', 'role', 'is_active']);
        $adminUser->update($data);

        if (! $adminUser->is_active) {
            $adminUser->tokens()->delete();
        }

        AuditLogger::log('admin_user.updated', $adminUser, $oldValues, $adminUser->only(['name', 'email', 'role', 'is_active']));

        return response()->json(['data' => $adminUser]);
    }

    public function destroy(Request $request, User $adminUser): JsonResponse
    {
        if ($adminUser->id === $request->user()->id) {
            return response()->json([
                'message' => 'You cannot delete your own account.',
            ], 422);
        }

        $oldValues = $adminUser->only(['name', 'email', 'role', 'is_active']);
        $adminUser->tokens()->delete();
        $adminUser->delete();

        AuditLogger::log('admin_user.deleted', $adminUser, $oldValues, null);

        return response()->json([
            'message' => 'Admin user deleted successfully.',
        ]);
    }
}
