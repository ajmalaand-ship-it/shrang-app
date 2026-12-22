<?php

namespace App\Models;

use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmailContract, \Illuminate\Contracts\Translation\HasLocalePreference
{
    use HasFactory, HasUuids, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'preferred_language',
        'song_language',
        'locale',
        'credit_balance',
        'role',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'signup_bonus_ip_hash',
        'has_login_password',
        'password_reminder_dismissed_at',
        'reel_watermark_choice',
        'reel_watermark_name',
        'first_campaign',
        'google_signup_pending',
        'reminder_location_guess',
        'signup_country', 'last_country', 'country_checked_on',
        'signup_restricted_region', 'last_restricted_region',
        'song_language', 'sync_song_interface', 'signup_interface_language', 'interface_language', 'main_song_language', 'browser_language',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'first_campaign' => 'array',
            'is_active' => 'boolean',
            'is_test' => 'boolean',
            'credit_balance' => 'integer',
            'password' => 'hashed',
            'has_login_password' => 'boolean',
            'password_reminder_dismissed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->isDirty('preferred_language') && array_key_exists('interface_language', $user->getAttributes())) {
                $user->interface_language = $user->preferredLocale();
            }

            // All existing password/reset/rehash paths pass here. Never change a password itself.
            if ($user->exists && $user->isDirty('password') && array_key_exists('has_login_password', $user->getAttributes())) {
                $user->setAttribute('has_login_password', true);
            }
        });
    }

    public function needsGooglePasswordSetup(): bool
    {
        return array_key_exists('has_login_password', $this->getAttributes())
            && $this->has_login_password !== true
            && $this->socialIdentities()->where('provider', 'google')->exists();
    }

    public function socialIdentities(): HasMany
    {
        return $this->hasMany(SocialIdentity::class);
    }

    public const SHOWCASE_TEAM_ROLES = ['admin', 'super_admin'];

    public function preferredLocale(): string
    {
        return app(\App\Services\LanguageService::class)->resolveInterface((string) $this->preferred_language);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    // Only a settled payment by this account counts. Receiving credits creates no payment.
    public function isPaidCustomer(): bool
    {
        return PaymentOrder::query()
            ->where('user_id', $this->getKey())
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->where('amount_cents', '>', 0)
            ->where(fn ($q) => $q->whereNull('refund_status')
                ->orWhereNotIn('refund_status', ['refunded', 'dispute_lost']))
            ->where(fn ($q) => $q->whereNull('refund_amount_cents')
                ->orWhereColumn('refund_amount_cents', '<', 'amount_cents'))
            ->exists();
    }

    public function hasPaidAccess(): bool
    {
        return $this->isAdmin() || PaymentOrder::query()
            ->where('user_id', $this->getKey())
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->where('amount_cents', '>', 0)
            ->where(fn ($order) => $order->whereNull('refund_status')->orWhere('refund_status', '!=', 'dispute_lost'))
            ->exists();
    }

    public function sendEmailVerificationNotification(): void
    {
        if (\App\Services\MailReputation::undeliverable($this->email)) {
            return;
        }
        try {
            $this->notify(new VerifyEmail);
        } catch (\Throwable $error) {
            \App\Services\VitalMail::alert('Email confirmation');
            throw $error;
        }
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        if (\App\Services\MailReputation::undeliverable($this->email)) {
            return;
        }
        try {
            $this->notify(new ResetPassword($token));
        } catch (\Throwable $error) {
            \App\Services\VitalMail::alert('Password reset');
            throw $error;
        }
    }

    public function creditTransactions()
    {
        return $this->hasMany(CreditTransaction::class);
    }

    public function lastSongLanguage(): ?string
    {
        return $this->clips()->where('status', 'ready')
            ->whereHas('mediaAssets', fn ($query) => $query->where('type', 'song_audio')->where('is_primary', true))
            ->latest()->value('language');
    }

    public function clips()
    {
        return $this->hasMany(Clip::class);
    }
}
