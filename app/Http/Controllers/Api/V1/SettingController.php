<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function index(): JsonResponse
    {
        $settings = Setting::query()->orderBy('group')->orderBy('key')->get();

        return response()->json([
            'data' => $settings,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array', 'min:1'],
            'settings.*.key' => ['required', 'string', 'max:128'],
            'settings.*.value' => ['present'],
            'settings.*.group' => ['sometimes', 'string', 'max:64'],
            'settings.*.description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $updated = [];

        foreach ($validated['settings'] as $item) {
            $existing = Setting::query()->where('key', $item['key'])->first();
            $old = $existing?->value;

            $setting = Setting::updateOrCreate(
                ['key' => $item['key']],
                [
                    'value' => $item['value'],
                    'group' => $item['group'] ?? $existing?->group ?? 'general',
                    'description' => $item['description'] ?? $existing?->description,
                    'updated_by' => $request->user()->id,
                ]
            );

            AuditLogger::log('setting.updated', $setting, ['value' => $old], ['value' => $setting->value]);
            $updated[] = $setting;
        }

        return response()->json([
            'message' => 'Settings updated successfully.',
            'data' => $updated,
        ]);
    }
}
