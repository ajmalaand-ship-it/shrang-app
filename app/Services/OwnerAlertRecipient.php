<?php

namespace App\Services;

use App\Models\AdminSetting;
use App\Models\User;
use Illuminate\Support\Facades\Log;

final class OwnerAlertRecipient
{
    public const KEY = 'owner_alert_email';

    public function __construct(private OwnerAlertState $state) {}

    public function current(): ?string
    {
        $value = AdminSetting::where('key', self::KEY)->value('value');
        if ($value === null) {
            $candidates = User::where('role', 'admin')->where('is_active', true)->limit(2)->pluck('email');
            $value = $candidates->count() === 1 ? $candidates->first() : null;
        }

        return is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : null;
    }

    public function save(string $email, ?string $actor = null): void
    {
        // Never retain an old destination after a setting change if the mirror cannot be updated.
        $result = $this->state->locked(function () use ($email, $actor): bool {
            $this->state->write('recipient.json', []);
            AdminSetting::updateOrCreate(['key' => self::KEY], [
                'value' => $email, 'cast' => 'string', 'group' => 'operations',
                'label' => 'Owner Alert Email', 'is_public' => false, 'updated_by' => $actor,
            ]);
            $this->state->write('recipient.json', ['email' => $email]);

            return true;
        });
        if ($result !== true) {
            throw new \RuntimeException('Owner alert settings are busy. Please try again.');
        }
    }

    public function forDelivery(): ?string
    {
        try {
            $email = $this->current();
            $this->state->write('recipient.json', $email ? ['email' => $email] : []);

            return $email;
        } catch (\Throwable) {
            // Private last-known destination allows a database outage to be reported.
            Log::warning('Owner alert recipient lookup unavailable; using last-known configuration.');
            $email = $this->state->read('recipient.json')['email'] ?? null;

            return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
        }
    }
}
