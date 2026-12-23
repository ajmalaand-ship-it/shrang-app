<?php

namespace App\Support;

final class ListeningTrial
{
    public const TEXT = 'پرون ماښام مې مور د کوټې په کړکۍ کې ناسته وه. د ځنګله پاڼې په وږمه کې ښورېدې. یوه ځوان د خپلې ځمکې پر سر ډېر ښکلی ځای جوړ کړ. څومره ښه ورځ وه!';
    public const NEWS = [
        'نن د ۲۰۲۶ کال د ډسمبر ۲۳مه ده. په کابل کې د هوا تودوخه ۵ درجې ده. د WhatsApp او YouTube د کاروونکو شمېر ۳۵ سلنه زیات شوی دی.',
        'نن د دوه زره شپږویشتم کال د ډسمبر درویشتمه ده. په کابل کې د هوا تودوخه پنځه درجې ده. د واټساپ او یوټیوب د کاروونکو شمېر پنځه دېرش سلنه زیات شوی دی.',
    ];
    public const ORDER = [
        1 => ['WORDS', 'PLAIN', 'DZ', 'LETTERS'],
        2 => ['LETTERS', 'DZ', 'WORDS', 'PLAIN'],
        3 => ['digits', 'words'],
        4 => ['PLAIN'],
    ];

    public static function key(string $id, int $attempt = 1): string
    {
        return hash('sha256', "private-listening-20261223:$id:$attempt");
    }

    public static function recording(string $id): ?\App\Models\MusicLabSong
    {
        return \App\Models\MusicLabSong::whereIn('exposure_key', [self::key($id), self::key($id, 2)])
            ->where('status', 'ready')->latest()->first();
    }

    public static function positions(): array
    {
        $ids = [];
        foreach (self::ORDER[1] as $i => $_) {
            foreach (explode(' ', self::TEXT) as $j => $word) {
                $ids[] = "$i-$j";
            }
        }

        return $ids;
    }
}
