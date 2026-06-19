<?php

namespace App\Services;

use App\Models\SmtpProvider;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Config;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

class SmtpProviderService
{
    /**
     * Build a configured Mailer instance for the given provider.
     */
    public function buildMailer(SmtpProvider $provider): Mailer
    {
        $config = $this->resolveConfig($provider);

        Config::set("mail.mailers.dynamic_{$provider->id}", $config);

        return app('mail.manager')->mailer("dynamic_{$provider->id}");
    }

    private function resolveConfig(SmtpProvider $provider): array
    {
        return match ($provider->driver) {
            'ses'       => $this->sesConfig($provider),
            'mailgun'   => $this->mailgunConfig($provider),
            'sendgrid'  => $this->sendgridConfig($provider),
            'azure'     => $this->azureConfig($provider),
            default     => $this->smtpConfig($provider),
        };
    }

    private function smtpConfig(SmtpProvider $provider): array
    {
        return [
            'transport'  => 'smtp',
            'url'        => null,
            'host'       => $provider->host,
            'port'       => $provider->port,
            'encryption' => $provider->encryption === 'none' ? null : $provider->encryption,
            'username'   => $provider->username,
            'password'   => $provider->password,
            'timeout'    => 30,
            'from'       => [
                'address' => $provider->from_address,
                'name'    => $provider->from_name,
            ],
        ];
    }

    private function sesConfig(SmtpProvider $provider): array
    {
        $settings = $provider->settings ?? [];

        Config::set('services.ses.key', $settings['key'] ?? config('services.ses.key'));
        Config::set('services.ses.secret', $settings['secret'] ?? config('services.ses.secret'));
        Config::set('services.ses.region', $settings['region'] ?? config('services.ses.region', 'us-east-1'));

        return [
            'transport' => 'ses',
            'from'      => [
                'address' => $provider->from_address,
                'name'    => $provider->from_name,
            ],
        ];
    }

    private function mailgunConfig(SmtpProvider $provider): array
    {
        $settings = $provider->settings ?? [];

        Config::set('services.mailgun.domain', $settings['domain'] ?? config('services.mailgun.domain'));
        Config::set('services.mailgun.secret', $settings['secret'] ?? config('services.mailgun.secret'));
        Config::set('services.mailgun.endpoint', $settings['endpoint'] ?? 'api.mailgun.net');

        return [
            'transport' => 'mailgun',
            'from'      => [
                'address' => $provider->from_address,
                'name'    => $provider->from_name,
            ],
        ];
    }

    private function sendgridConfig(SmtpProvider $provider): array
    {
        $settings = $provider->settings ?? [];

        return [
            'transport' => 'smtp',
            'host'      => 'smtp.sendgrid.net',
            'port'      => 587,
            'encryption'=> 'tls',
            'username'  => 'apikey',
            'password'  => $settings['api_key'] ?? '',
            'from'      => [
                'address' => $provider->from_address,
                'name'    => $provider->from_name,
            ],
        ];
    }

    private function azureConfig(SmtpProvider $provider): array
    {
        $settings = $provider->settings ?? [];

        return [
            'transport' => 'smtp',
            'host'      => $settings['host'] ?? 'smtp.azurecomm.net',
            'port'      => 587,
            'encryption'=> 'tls',
            'username'  => $provider->username,
            'password'  => $provider->password,
            'from'      => [
                'address' => $provider->from_address,
                'name'    => $provider->from_name,
            ],
        ];
    }
}
