<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBannerRequest extends FormRequest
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
            'banner_title' => ['sometimes', 'required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'source_type' => ['sometimes', 'string', Rule::in(['PRODUCT', 'COMBO', 'CUSTOM'])],
            'product_id' => ['nullable', 'integer', 'exists:products,product_id'],
            'product_size_id' => ['nullable', 'integer', 'exists:product_sizes,product_size_id'],
            'combo_id' => ['nullable', 'integer', 'exists:combos,combo_id'],
            'hero_badge' => ['nullable', 'string', 'max:255'],
            'headline_main' => ['nullable', 'string', 'max:255'],
            'headline_highlight' => ['nullable', 'string', 'max:255'],
            'headline_sub' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'primary_cta_text' => ['nullable', 'string', 'max:100'],
            'primary_cta_link' => ['nullable', 'string', 'max:255'],
            'secondary_cta_text' => ['nullable', 'string', 'max:100'],
            'secondary_cta_link' => ['nullable', 'string', 'max:255'],
            'delivery_subtext' => ['nullable', 'string', 'max:150'],
            'quality_subtext' => ['nullable', 'string', 'max:150'],
            'featured_badge' => ['nullable', 'string', 'max:150'],
            'featured_name' => ['nullable', 'string', 'max:255'],
            'image' => ['nullable', 'string', 'max:4000'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'original_price' => ['sometimes', 'numeric', 'min:0'],
            'tag' => ['sometimes', 'string', Rule::in(['spicy', 'hot', 'veggie'])],
            'status' => ['sometimes', 'string', Rule::in(['AVAILABLE', 'SOLD_OUT', 'HIDDEN'])],
            'review_count' => ['sometimes', 'integer', 'min:0'],
            'total_rating' => ['sometimes', 'integer', 'min:0'],
            'top_promo_enabled' => ['sometimes', 'boolean'],
            'top_promo_text' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'banner_title.required' => 'Campaign title cannot be empty.',
            'description.max' => 'Banner description must not exceed 255 characters.',
        ];
    }
}
