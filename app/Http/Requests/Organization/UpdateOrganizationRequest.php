<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super_admin', 'support']) ?? false;
    }

    public function rules(): array
    {
        $organization = $this->route('organization');
        $organizationId = is_object($organization) ? $organization->id : $organization;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'required', 'string', 'max:255', 'alpha_dash', Rule::unique('organizations', 'slug')->ignore($organizationId)],
            'email' => ['sometimes', 'required', 'email', 'max:255'],
            'phone_number' => ['sometimes', 'required', 'string', 'max:32'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'sms_enabled' => ['sometimes', 'boolean'],
            'call_transfer_enabled' => ['sometimes', 'boolean'],
            'caller_memory_enabled' => ['sometimes', 'boolean'],
            'concurrency_limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
