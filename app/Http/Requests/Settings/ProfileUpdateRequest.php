<?php

namespace App\Http\Requests\Settings;

use App\Support\Validation\PersonName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * The name only. Since Sprint 24d the email changes through ContactController (proven twice).
     *
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => PersonName::rules(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.regex' => PersonName::message()];
    }
}
