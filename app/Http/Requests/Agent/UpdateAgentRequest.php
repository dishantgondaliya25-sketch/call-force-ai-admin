<?php

namespace App\Http\Requests\Agent;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAgentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super_admin', 'support']) ?? false;
    }

    public function rules(): array
    {
        return [
            'organization_id' => ['sometimes', 'required', 'integer', 'exists:organizations,id'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone_number' => ['sometimes', 'required', 'string', 'max:32', 'regex:/^\+[1-9]\d{6,14}$/'],
            'voice' => ['sometimes', 'required', 'string', 'max:64'],
            'supported_languages' => ['sometimes', 'required', 'array', 'min:1'],
            'supported_languages.*' => ['required', 'string', 'max:32'],
            'direction' => ['sometimes', 'required', Rule::in(['inbound', 'outbound'])],
            'call_type' => ['sometimes', 'required', Rule::in(['sip', 'web'])],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'call_transfer_enabled' => ['sometimes', 'boolean'],
            'transfer_phone_number' => [
                'nullable',
                'required_if:call_transfer_enabled,true,1',
                'string',
                'max:32',
                'regex:/^\+[1-9]\d{6,14}$/',
            ],
        ];
    }
}
