<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PackageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Package::query()
            ->withCount('payments')
            ->orderBy('price');

        if ($search = $request->string('search')->trim()->value()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        return response()->json(
            $query->paginate($request->integer('per_page', 15))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:1'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'credits' => ['required', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ]);

        $validated['currency'] = strtoupper($validated['currency'] ?? 'INR');
        $validated['status'] = $validated['status'] ?? 'active';

        $package = Package::create($validated);

        AuditLogger::log('package.created', $package, null, $package->toArray());

        return response()->json(['data' => $package], 201);
    }

    public function show(Request $request, Package $package): JsonResponse
    {
        $history = $package->payments()
            ->with('organization:id,name,slug')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 10));

        return response()->json([
            'data' => $package,
            'purchase_history' => $history,
        ]);
    }

    public function update(Request $request, Package $package): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['sometimes', 'required', 'numeric', 'min:1'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'credits' => ['sometimes', 'required', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ]);

        if (isset($validated['currency'])) {
            $validated['currency'] = strtoupper($validated['currency']);
        }

        $oldValues = $package->only(['name', 'description', 'price', 'currency', 'credits', 'status']);
        $package->update($validated);

        AuditLogger::log('package.updated', $package, $oldValues, $package->only(array_keys($oldValues)));

        return response()->json(['data' => $package]);
    }

    public function updateStatus(Request $request, Package $package): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $oldStatus = $package->status;
        $package->update(['status' => $validated['status']]);

        AuditLogger::log('package.status_updated', $package, ['status' => $oldStatus], ['status' => $package->status]);

        return response()->json(['data' => $package]);
    }

    public function destroy(Package $package): JsonResponse
    {
        if ($package->payments()->exists()) {
            return response()->json([
                'message' => 'Cannot delete package because it has existing purchase history. Deactivate it instead.',
            ], 422);
        }

        $oldValues = $package->toArray();
        $package->delete();

        AuditLogger::log('package.deleted', $package, $oldValues, null);

        return response()->json([
            'message' => 'Package deleted successfully.',
        ]);
    }
}
