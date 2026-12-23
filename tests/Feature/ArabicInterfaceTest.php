<?php

namespace Tests\Feature;

use App\Services\ArabicCount;
use App\Services\InterfaceFormat;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ArabicInterfaceTest extends TestCase
{
    #[DataProvider('counts')]
    public function test_arabic_count_forms(int $number, string $points, string $songs, string $days, string $seconds, string $minutes, string $articles, string $reels): void
    {
        app()->setLocale('ar');

        $this->assertSame($points, ArabicCount::label('ui.pricing_live.credits', ['credits' => $number]));
        $this->assertSame($songs, ArabicCount::phrase('songs', $number));
        $this->assertSame($days, ArabicCount::phrase('days', $number));
        $this->assertSame($seconds, ArabicCount::phrase('seconds', $number));
        $this->assertSame($minutes, ArabicCount::phrase('minutes', $number));
        $this->assertSame($articles, ArabicCount::choice('ui.help.article_count', $number));
        $this->assertSame($reels, ArabicCount::phrase('reels', $number));
    }

    public static function counts(): array
    {
        return [
            [0, '0 نقطة', '0 أغنية', '0 يوم', '0 ثانية', '0 دقيقة', 'لا توجد مقالات', '0 ريل'],
            [1, 'نقطة واحدة', 'أغنية واحدة', 'يوم واحد', 'ثانية واحدة', 'دقيقة واحدة', 'مقال واحد', 'ريل واحد'],
            [2, 'نقطتان', 'أغنيتين', 'يومين', 'ثانيتين', 'دقيقتين', 'مقالان', 'ريلان'],
            [3, '3 نقاط', '3 أغانٍ', '3 أيام', '3 ثوان', '3 دقائق', '3 مقالات', '3 ريلز'],
            [10, '10 نقاط', '10 أغانٍ', '10 أيام', '10 ثوان', '10 دقائق', '10 مقالات', '10 ريلز'],
            [11, '11 نقطة', '11 أغنية', '11 يومًا', '11 ثانية', '11 دقيقة', '11 مقالًا', '11 ريل'],
            [99, '99 نقطة', '99 أغنية', '99 يومًا', '99 ثانية', '99 دقيقة', '99 مقالًا', '99 ريل'],
            [100, '100 نقطة', '100 أغنية', '100 يوم', '100 ثانية', '100 دقيقة', '100 مقال', '100 ريل'],
            [1000, '1,000 نقطة', '1,000 أغنية', '1,000 يوم', '1,000 ثانية', '1,000 دقيقة', '1,000 مقال', '1,000 ريل'],
        ];
    }

    public function test_arabic_formatting_and_contextual_duals(): void
    {
        app()->setLocale('ar');

        $this->assertSame('$2.99', InterfaceFormat::price(299, 'usd'));
        $this->assertSame('1,000', InterfaceFormat::number(1000));
        $this->assertSame('7 مارس 2027', InterfaceFormat::date(CarbonImmutable::parse('2027-03-07'), 'M j, Y'));
        $this->assertSame('أغنيتك الكاملة الأولى مجانية. لديك نقطتان مجانيتان للبدء.', ArabicCount::label('pages.mail.welcome_credits', ['credits' => 2]));
        $this->assertSame('أغنيتك الكاملة الأولى مجانية. أكد بريدك الإلكتروني لتحصل على نقطتين مجانيتين.', ArabicCount::label('pages.mail.welcome_pending', ['bonus' => 2]));

        $this->assertSame('133 مقطعًا', ArabicCount::choice('ui.dashboard_text_labels.clip_count', 133));
        $this->assertSame('1,000 مقطع', ArabicCount::choice('ui.dashboard_text_labels.clip_count', 1000));
        $this->assertSame('أغنيتان مدة كل منهما 60 ثانية (8 نقاط لكل أغنية)', ArabicCount::label('pages.pricing.free_songs', ['songs' => 2, 'credits' => 8]));
        $this->assertSame('6 أغانٍ كاملة مدة كل منها 3 دقائق', ArabicCount::label('ui.pricing_live.package_songs', ['songs' => 6]));

        app()->setLocale('en');
        $this->assertSame('2 credits', ArabicCount::label('ui.pricing_live.credits', ['credits' => 2]));
    }
}
