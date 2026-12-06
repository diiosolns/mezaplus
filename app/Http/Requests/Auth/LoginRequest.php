<?php

namespace App\Http\Requests\Auth;

use App\DTOs\Access\LoginData;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:191'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['nullable', 'boolean'],
        ];
    }

    public function toData(): LoginData
    {
        return new LoginData(
            email: strtolower(trim((string) $this->input('email'))),
            password: (string) $this->input('password'),
            remember: $this->boolean('remember'),
            ip: (string) $this->ip(),
        );
    }
}
