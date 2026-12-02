<?php

namespace App\Http\Requests\Campaign;

use Illuminate\Foundation\Http\FormRequest;

class StoreCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'agent_id' => ['required', 'integer', 'exists:agents,id'],
            'outbound_phone_number' => ['required', 'string', 'max:32', 'regex:/^\+[1-9]\d{6,14}$/'],
            'max_attempts' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'concurrency_limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'settings' => ['nullable', 'array'],
            'start_immediately' => ['sometimes', 'boolean'],
            'contacts_file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
        ];
    }
}
