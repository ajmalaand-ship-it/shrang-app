<?php

namespace App\Mail;

use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final class LocalizedBrandHeaders
{
    public static function callbacks(): array
    {
        if (! \App\Services\LanguageService::usesTranslatedInterface()) {
            return [];
        }

        $brand = \App\Services\LanguageService::interfaceProfile()['brand'];
        $support = __('ui.nav.support');

        return [static function (Email $email) use ($brand, $support): void {
            if ($from = $email->getFrom()) {
                $email->from(...array_map(
                    static fn (Address $address): Address => new Address($address->getAddress(), $brand),
                    $from,
                ));
            }

            if ($replyTo = $email->getReplyTo()) {
                $email->replyTo(...array_map(
                    static fn (Address $address): Address => match ($address->getName()) {
                        'Shrang' => new Address($address->getAddress(), $brand),
                        'Shrang Support' => new Address($address->getAddress(), $brand.' — '.$support),
                        default => $address,
                    },
                    $replyTo,
                ));
            }
        }];
    }
}
