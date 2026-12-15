<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Models\TemporaryUser;
use App\Models\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class StoreAdminUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        return $user->hasRole('Admin', 'Kepala_Lab');
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'string', 'max:10', 'unique:user,id'],
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:70', 'unique:user,email'],
            'phone' => ['nullable', 'string', 'max:15'],
            'study_program_id' => ['nullable', 'exists:study_program,id'],
            'role_id' => ['nullable', 'exists:role,id'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v): void {
            TemporaryUser::purgeExpired();

            $email = strtolower(trim((string) $this->input('email', '')));
            if ($email !== '' && TemporaryUser::where('email', $email)->exists()) {
                $v->errors()->add('email', 'Alamat email sedang digunakan untuk pendaftaran visitor yang menunggu verifikasi.');
            }

            $roleId = $this->input('role_id');
            if ($roleId) {
                $role = Role::find($roleId);
                $roleName = $role?->name;

                if ($roleName === 'Admin' && ! $this->user()?->hasRole('Admin')) {
                    $v->errors()->add('role_id', 'Hanya Admin yang berwenang menetapkan peran Admin.');
                }

                if (UserRole::requiresTenureDates($roleName)) {
                    if (! $this->filled('start_date')) {
                        $v->errors()->add('start_date', 'Tanggal mulai menjabat wajib diisi untuk peran ' . str_replace('_', ' ', (string) $roleName) . '.');
                    }
                    if (! $this->filled('end_date')) {
                        $v->errors()->add('end_date', 'Tanggal selesai menjabat wajib diisi untuk peran ' . str_replace('_', ' ', (string) $roleName) . '.');
                    }
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'id.required' => 'NIK/ID Admin wajib diisi.',
            'id.unique' => 'NIK/ID sudah terdaftar.',
            'email.required' => 'Email wajib diisi.',
            'email.unique' => 'Email sudah terdaftar.',
            'end_date.after_or_equal' => 'Tanggal selesai menjabat harus sama atau setelah tanggal mulai.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ];
    }
}
