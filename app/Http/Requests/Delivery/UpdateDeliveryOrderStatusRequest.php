<?php

namespace App\Http\Requests\Delivery;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDeliveryOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status_name' => [
                'required',
                'string',
                Rule::in([
                    'ACCEPTED',
                    'PREPARING',
                    'DELIVERING',
                    'IN TRANSIT',
                    'COMPLETED',
                    'CANCELLED',
                    'CANCELED',
                ]),
            ],
            'cancel_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('status_name'))) {
            $this->merge([
                'status_name' => strtoupper(trim($this->input('status_name'))),
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status_name.required' => 'Target order status is required.',
            'status_name.in' => 'Invalid delivery status transition target.',
            'cancel_reason.max' => 'Cancellation reason must not exceed 500 characters.',
        ];
    }
}
