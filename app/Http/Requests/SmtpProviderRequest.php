<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SmtpProviderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $drivers = ['smtp', 'ses', 'mailgun', 'sendgrid', 'azure'];

        return [
            'name'         => ['required', 'string', 'max:255'],
            'driver'       => ['required', Rule::in($drivers)],
            'host'         => ['nullable', 'string', 'max:255', 'required_if:driver,smtp,azure'],
            'port'         => ['nullable', 'integer', 'min:1', 'max:65535'],
            'encryption'   => ['nullable', Rule::in(['tls', 'ssl', 'none'])],
            'username'     => ['nullable', 'string', 'max:255'],
            'password'     => ['nullable', 'string', 'max:1000'],
            'from_address' => ['required', 'email'],
            'from_name'    => ['required', 'string', 'max:255'],
            'settings'     => ['nullable', 'array'],
            'daily_limit'  => ['nullable', 'integer', 'min:0'],
            'priority'     => ['nullable', 'integer', 'min:1', 'max:100'],
            'is_active'    => ['nullable', 'boolean'],
            'is_default'   => ['nullable', 'boolean'],
        ];
    }
}
