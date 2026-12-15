<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        return $user->hasRole('Kepala_Lab', 'Admin');
    }

    public function rules(): array
    {
        return [
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'staff_file' => ['nullable', 'file', 'mimes:csv,txt,xlsx,xls', 'max:2048'],
            'staff_text' => ['nullable', 'string'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v): void {
            if (! $this->hasFile('staff_file') && empty(trim((string) $this->input('staff_text', '')))) {
                $v->errors()->add('staff_file', 'Silakan unggah berkas CSV/XLSX atau tempel teks daftar staf.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'start_date.required' => 'Tanggal mulai berlaku wajib diisi.',
            'end_date.required' => 'Tanggal selesai berlaku wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai berlaku tidak boleh lebih awal dari tanggal mulai.',
            'staff_file.mimes' => 'Berkas harus berupa file CSV, TXT, XLS, atau XLSX.',
        ];
    }
}
