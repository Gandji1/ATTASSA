<?php
namespace App\Http\Requests\Auth;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'login'    => 'required|string|max:255',
            'password' => 'required|string|min:6',
            'remember' => 'boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'login.required'    => 'Email ou numéro de téléphone requis.',
            'password.required' => 'Mot de passe requis.',
        ];
    }
}
