<?php

namespace App\Http\Requests;

use App\Support\RoleCatalog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $userId = $this->route('user')?->id;
        $isApi = $this->is('api/*');
        $isUpdate = $this->isMethod('PUT') || $this->isMethod('PATCH');
        $req = $isUpdate ? 'sometimes|required' : 'required';

        if ($isApi) {
            return [
                'name' => $req.'|string|max:255',
                'email' => [$req, 'email', Rule::unique('users', 'email')->ignore($userId)],
                'password' => 'nullable|string|min:8',
                'service_body_id' => 'nullable|exists:service_bodies,id',
            ];
        }

        return [
            'display_name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'roles' => 'array',
            'permissions' => 'array',
            'permissions.*' => ['string', Rule::exists('permissions', 'name')],
            'service_body_id' => [Rule::requiredIf(fn () => $this->needsServiceBody()), 'nullable', 'exists:service_bodies,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['service_body_id.required' => __('user_form.service_body_required')];
    }

    private function needsServiceBody(): bool
    {
        return array_intersect(RoleCatalog::NEEDS_SERVICE_BODY, (array) $this->input('roles', [])) !== [];
    }
}
