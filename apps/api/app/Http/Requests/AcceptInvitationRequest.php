<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class AcceptInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => ['bail', 'required', 'string', 'max:256'],
            'name' => ['required', 'string', 'max:255'],
            'password' => ['bail', 'required', 'string', 'max:128', Password::defaults(), 'confirmed'],
        ];
    }
}
