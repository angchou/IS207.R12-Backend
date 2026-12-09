<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UploadBannerImageRequest extends FormRequest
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
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.required' => 'Please select an image file to upload.',
            'image.image' => 'Uploaded file must be a valid image.',
            'image.mimes' => 'Supported image formats are JPG, PNG, and WEBP.',
            'image.max' => 'Image size must not exceed 4MB.',
        ];
    }
}
