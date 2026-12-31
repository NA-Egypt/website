<?php

namespace App\Http\Requests;

use App\Models\Group;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class GroupsRequest extends FormRequest
{
    /** Whose group it is and where it belongs. Ignored when anyone else sends them. */
    private const SUPER_ADMIN_ONLY = ['user_id' => true, 'service_body_id' => true, 'neighborhood_id' => true];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $group = $this->route('group');
        if ($this->is('api/*') && $group instanceof Group) {
            return Gate::allows('update', $group);
        }

        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->user()?->hasRole('super admin') ? $this->fieldRules() : array_diff_key($this->fieldRules(), self::SUPER_ADMIN_ONLY);
    }

    /** @return array<string, string|list<string>> */
    private function fieldRules(): array
    {
        if ($this->is('api/*')) {
            $req = ($this->isMethod('PUT') || $this->isMethod('PATCH')) ? 'sometimes|required' : 'required';

            return [
                'ar_name' => $req.'|string|max:255',
                'en_name' => 'nullable|string|max:255',
                'ar_gsr_name' => 'nullable|string|max:255',
                'en_gsr_name' => 'nullable|string|max:255',
                'phone' => 'nullable|string|max:50',
                'location' => 'nullable|string',
                'ar_address' => 'nullable|string',
                'en_address' => 'nullable|string',
                'group_type' => 'nullable|string|max:50',
                'service_body_id' => 'nullable|exists:service_bodies,id',
                'neighborhood_id' => 'nullable|exists:neighborhoods,id',
                'capacity' => 'nullable|integer',
                'user_id' => 'nullable|exists:users,id',
            ];
        }

        return [
            'ar_name' => 'required|min:3|regex:/^[\p{Arabic}0-9 ]+$/u',
            'en_name' => 'required|min:3|regex:/^[A-Za-z0-9 ]+$/u',
            'ar_gsr_name' => 'required|min:3|regex:/^[\p{Arabic}0-9 ]+$/u',
            'en_gsr_name' => 'required|min:3|regex:/^[A-Za-z0-9 ]+$/u',
            'user_id' => 'required',
            'phone' => 'required|numeric',
            'location' => [
                'nullable',
                'regex:~^(https?://)?(www\.)?(google\.com/maps|maps\.google\.com|maps\.app\.goo\.gl|goo\.gl/maps)[^\s]*$|^https?://[^\s]+$~',
            ],
            'ar_address' => 'required|min:3',
            'en_address' => 'required|min:3',
            'group_type' => 'required',
            'service_body_id' => 'required',
            'neighborhood_id' => 'required',
            'capacity' => 'nullable|integer',
        ];
    }

    public function messages(): array
    {
        return [
            'ar_name.regex' => __('messages.The Arabic name must contain only Arabic letters.'),
            'ar_name.required' => __('messages.This field is required'),
            'ar_name.min' => __('messages.You must insert 3 characters at least'),
            'en_name.regex' => __('messages.The English name must contain only English letters.'),
            'en_name.required' => __('messages.This field is required'),
            'en_name.min' => __('messages.You must insert 3 characters at least'),
            'ar_address.regex' => __('messages.The Arabic Address must contain only Arabic letters.'),
            'ar_address.required' => __('messages.This field is required'),
            'ar_address.min' => __('messages.You must insert 3 characters at least'),
            'en_address.regex' => __('messages.The English Address must contain only English letters.'),
            'en_address.required' => __('messages.This field is required'),
            'en_address.min' => __('messages.You must insert 3 characters at least'),
            'ar_gsr_name.regex' => __('messages.The Arabic name must contain only Arabic letters.'),
            'ar_gsr_name.min' => __('messages.You must insert 3 characters at least'),
            'ar_gsr_name.required' => __('messages.This field is required'),
            'en_gsr_name.regex' => __('messages.The English name must contain only English letters.'),
            'en_gsr_name.min' => __('messages.You must insert 3 characters at least'),
            'en_gsr_name.required' => __('messages.This field is required'),
            'user_id.required' => __('messages.This field is required'),
            'phone.required' => __('messages.This field is required'),
            'phone.numeric' => __('messages.This field must contain Numbers only'),
            'location.required' => __('messages.This field is required'),
            'location.regex' => __('messages.This field Must be Google Map Link'),
            'service_body_id.required' => __('messages.This field is required'),
            'neighborhood_id.required' => __('messages.This field is required'),
        ];
    }
}
