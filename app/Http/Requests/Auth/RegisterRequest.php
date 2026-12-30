<?php
namespace App\Http\Requests\Auth;
use App\Support\Pays;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    /** Le numéro est enregistré sous sa forme canonique (+indicatif…), l'e-mail en minuscules (ou absent). */
    protected function prepareForValidation(): void
    {
        // Un numéro tapé sans « + » reçoit l'indicatif du pays choisi ; sans choix (ancienne page), il est déduit du numéro
        $country = strtoupper(trim((string) $this->input('country')));
        $phone = Phone::normalize($this->input('phone'), Pays::indicatif($country));
        if ($country === '') $country = (string) Pays::depuisTelephone($phone);
        $email = trim((string) $this->input('email'));
        $this->merge([
            'country' => $country,
            'phone' => $phone ?? trim((string) $this->input('phone')),
            'email' => $email === '' ? null : mb_strtolower($email),
        ]);
    }

    public function rules(): array
    {
        return [
            'first_name'            => 'required|string|max:50',
            'last_name'             => 'required|string|max:50',
            'country'               => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys(Pays::INDICATIFS))],
            'phone'                 => ['required', 'string', 'regex:/^\+[0-9]{8,15}$/', 'unique:users,phone'],
            'email'                 => 'nullable|email|max:255|unique:users,email',
            'password'              => 'required|string|min:8|confirmed',
            'gender'                => 'nullable|in:male,female,other',
            'birth_date'            => 'nullable|date|before:-13 years',
            'interests'             => 'nullable|array|max:8',
            'interests.*'           => 'string|in:'.implode(',', array_keys(config('targeting.interests'))),
        ];
    }

    public function messages(): array
    {
        return [
            'country.required' => 'Choisissez votre pays.',
            'country.in'       => 'Choisissez votre pays dans la liste.',
            'phone.required' => 'Le numéro de téléphone est obligatoire.',
            'phone.regex'    => 'Numéro de téléphone invalide (exemple : +229 01 97 44 15 42).',
            'phone.unique'   => 'Ce numéro de téléphone a déjà un compte. Connectez-vous.',
            'email.unique'   => 'Cette adresse e-mail est déjà utilisée.',
        ];
    }
}
