<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class StoreAvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // The app sends a small square, so these limits are for others.
        return [
            'avatar' => [
                'bail',
                'required',
                'file',
                'mimes:jpg,png,webp',
                'max:1024',
                'dimensions:max_width=1024,max_height=1024',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'avatar.mimes' => 'The photo must be a JPG, PNG or WebP image.',
            'avatar.max' => 'The photo must not be larger than 1 MB.',
            'avatar.dimensions' => 'The photo must not be larger than 1024 × 1024 pixels.',
        ];
    }
}
