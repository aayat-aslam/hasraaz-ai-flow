<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkflowRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Authorization is handled by WorkflowPolicy.
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $organization = $this->attributes->get('organization');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'min:3',
                'max:150',
                Rule::unique('workflows', 'name')
                    ->where('organization_id', $organization->id)
                    ->withoutTrashed()
                    ->ignore($this->route('workflow')),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
