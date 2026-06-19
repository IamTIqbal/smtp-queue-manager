<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
        ];
    }

    public function smtpProviders(): HasMany
    {
        return $this->hasMany(SmtpProvider::class);
    }

    public function emailMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class);
    }

    public function webhooks(): HasMany
    {
        return $this->hasMany(Webhook::class);
    }

    public function defaultSmtpProvider(): ?SmtpProvider
    {
        return $this->smtpProviders()
            ->active()
            ->where('is_default', true)
            ->orderBy('priority')
            ->first();
    }

    public function availableSmtpProvider(): ?SmtpProvider
    {
        return $this->smtpProviders()
            ->active()
            ->orderBy('priority')
            ->get()
            ->filter(fn (SmtpProvider $p) => ! $p->isOverDailyLimit() && $p->isHealthy())
            ->first();
    }
}
