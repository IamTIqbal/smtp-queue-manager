<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'to'                   => ['required', 'array', 'min:1'],
            'to.*.email'           => ['required', 'email:rfc,dns'],
            'to.*.name'            => ['nullable', 'string', 'max:255'],
            'cc'                   => ['nullable', 'array'],
            'cc.*.email'           => ['required_with:cc', 'email'],
            'cc.*.name'            => ['nullable', 'string'],
            'bcc'                  => ['nullable', 'array'],
            'bcc.*.email'          => ['required_with:bcc', 'email'],
            'bcc.*.name'           => ['nullable', 'string'],
            'reply_to'             => ['nullable', 'email'],
            'from_address'         => ['nullable', 'email'],
            'from_name'            => ['nullable', 'string', 'max:255'],
            'subject'              => ['required', 'string', 'max:998'],
            'html_body'            => ['nullable', 'string', 'required_without:text_body'],
            'text_body'            => ['nullable', 'string', 'required_without:html_body'],
            'headers'              => ['nullable', 'array'],
            'tags'                 => ['nullable', 'array'],
            'tags.*'               => ['string', 'max:64'],
            'metadata'             => ['nullable', 'array'],
            'external_id'          => ['nullable', 'string', 'max:255'],
            'smtp_provider_id'     => ['nullable', 'integer', 'exists:smtp_providers,id,user_id,' . ($this->user()?->id ?? 0) . ',is_active,1'],
            'priority'             => ['nullable', 'integer', 'min:1', 'max:5'],
            'max_attempts'         => ['nullable', 'integer', 'min:1', 'max:10'],
            'scheduled_at'         => ['nullable', 'date', 'after:now'],
            'track_opens'          => ['nullable', 'boolean'],
            'track_clicks'         => ['nullable', 'boolean'],
            'attachments'          => ['nullable', 'array', 'max:10'],
            'attachments.*'        => ['file', 'max:25600'], // 25 MB each
        ];
    }

    public function messages(): array
    {
        return [
            'html_body.required_without' => 'Provide either html_body or text_body.',
            'text_body.required_without' => 'Provide either html_body or text_body.',
        ];
    }
}
