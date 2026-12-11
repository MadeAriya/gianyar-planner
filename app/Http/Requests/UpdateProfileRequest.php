<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Normalisasi input agar nomor telepon dapat ditulis dengan spasi,
     * tanda hubung, atau awalan +62.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('nama')) {
            $this->merge(['nama' => trim((string) $this->input('nama'))]);
        }

        if ($this->has('no_hp')) {
            $this->merge([
                'no_hp' => preg_replace('/[^0-9+]/', '', (string) $this->input('no_hp')),
            ]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nama' => 'required|string|max:255',
            'no_hp' => ['required', 'string', 'max:30', 'regex:/^(\+?62|0)[0-9]{8,14}$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'nama.required' => 'Nama lengkap wajib diisi.',
            'nama.max' => 'Nama lengkap maksimal :max karakter.',
            'no_hp.required' => 'Nomor WhatsApp / HP wajib diisi agar guide dan mitra dapat menghubungi Anda.',
            'no_hp.regex' => 'Format nomor tidak valid. Gunakan nomor Indonesia, misalnya 081234567890 atau +6281234567890.',
            'no_hp.max' => 'Nomor WhatsApp / HP maksimal :max karakter.',
        ];
    }
}
