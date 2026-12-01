<?php
namespace App\Http\Requests\Auth;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'first_name'            => 'required|string|max:50',
            'last_name'             => 'required|string|max:50',
            'email'                 => 'nullable|email|max:255|unique:users,email',
            'phone'                 => 'nullable|string|max:20|unique:users,phone',
            'password'              => 'required|string|min:8|confirmed',
            'gender'                => 'nullable|in:male,female,other',
            'birth_date'            => 'nullable|date|before:-13 years',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if (!$this->email && !$this->phone) {
                $v->errors()->add('email', 'Email ou numéro de téléphone requis.');
            }
        });
    }
}
