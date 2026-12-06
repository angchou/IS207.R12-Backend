<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'status_id' => ['required_without:status_name', 'nullable', 'integer', 'exists:statuses,status_id'],
            'status_name' => ['required_without:status_id', 'nullable', 'string', 'max:50'],
            'delivery_id' => ['sometimes', 'nullable', 'integer', 'exists:accounts,account_id'],
            'cancel_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status_id.required_without' => 'Please provide a target status_id or status_name.',
            'status_name.required_without' => 'Please provide a target status_id or status_name.',
        ];
    }
}
