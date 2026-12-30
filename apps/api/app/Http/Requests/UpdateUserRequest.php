<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');
        $user = $this->user();

        if ($user === null || ! $target instanceof User) {
            return false;
        }

        if (! $user->can('update', $target)) {
            return false;
        }

        if ($this->has('role') && ! $user->can('updateRole', $target)) {
            return false;
        }

        return true;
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
        $target = $this->route('user');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'string',
                'email',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail) use ($target): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $query = User::query()->whereRaw('LOWER(email) = ?', [Str::lower(trim($value))]);

                    if ($target instanceof User) {
                        $query->whereKeyNot($target->getKey());
                    }

                    if ($query->exists()) {
                        $fail('The email has already been taken.');
                    }
                },
            ],
            'role' => ['sometimes', 'required', Rule::enum(UserRole::class)],
        ];
    }
}
