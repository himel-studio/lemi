<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserInvitation;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', UserInvitation::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email') && is_string($this->input('email'))) {
            $this->merge([
                'email' => Str::lower(trim($this->input('email'))),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && User::query()->whereRaw('LOWER(email) = ?', [Str::lower(trim($value))])->exists()) {
                        $fail('A user with this email address already exists.');
                    }
                },
            ],
            'role' => ['required', Rule::enum(UserRole::class)],
        ];
    }
}
