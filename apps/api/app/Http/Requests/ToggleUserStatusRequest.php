<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class ToggleUserStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');
        $user = $this->user();

        if ($user === null || ! $target instanceof User) {
            return false;
        }

        if ($user->isAdmin() && $user->is($target)) {
            return true;
        }

        return $user->can('toggleStatus', $target);
    }

    public function rules(): array
    {
        return [
            'is_active' => ['required', 'boolean'],
        ];
    }
}
