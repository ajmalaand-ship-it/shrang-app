<?php

namespace App\Mail;

use App\Services\LanguageService;
use DOMDocument;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final class AccountMessage
{
    public static function sender(): string
    {
        return 'accounts'.strstr(config('mail.from.address'), '@');
    }

    public static function callbacks(): array
    {
        return [[self::class, 'apply']];
    }

    public static function apply(Email $email): void
    {
        foreach (LocalizedBrandHeaders::callbacks() as $localize) {
            $localize($email);
        }
        $email->from(new Address(self::sender(), LanguageService::interfaceProfile()['brand']));
        $email->text(self::plainText($email->getHtmlBody()));
    }

    // Use the final localized body so signed links, codes and conditional copy match exactly.
    private static function plainText(string $html): string
    {
        $doc = new DOMDocument;
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $doc->getElementsByTagName('body')->item(0);
        foreach ($body->getElementsByTagName('a') as $link) {
            $url = $link->getAttribute('href');
            if (preg_match('~^https?://~i', $url) && trim($link->textContent) !== $url
                && ! $link->hasAttribute('data-mail-button')) {
                $link->appendChild($doc->createTextNode("\n".$url));
            }
        }
        foreach (['p', 'h1', 'h2', 'li', 'br', 'td', 'div', 'tr'] as $tag) {
            foreach ($body->getElementsByTagName($tag) as $block) {
                $block->appendChild($doc->createTextNode("\n"));
            }
        }
        $lines = array_map('trim', preg_split('/\R/u', $body->textContent));

        return implode("\n", array_filter($lines, static fn ($line) => $line !== ''));
    }
}
