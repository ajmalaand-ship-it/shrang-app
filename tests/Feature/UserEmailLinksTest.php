<?php

namespace Tests\Feature;

use App\Mail\CreditGiftMail;
use App\Mail\ShrangTransactionalMail;
use App\Mail\WelcomeMail;
use App\Models\Clip;
use App\Models\CreditGift;
use App\Models\User;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use App\Services\EmailExamples;
use App\Services\LanguageService;
use App\Services\Reminders;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class UserEmailLinksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
    }

    public function test_preview_links_never_use_homepage_placeholders_or_change_preferences(): void
    {
        $owner = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
        $settings = Reminders::settings();
        $id = (string) Str::uuid();
        DB::table('email_sends')->insert(['id' => $id, 'user_id' => $owner->id, 'type' => 'preview',
            'reference' => $id, 'recipient' => Reminders::hash($owner->email), 'reserved_at' => now()]);
        foreach ([...Reminders::TYPES, ...array_keys(EmailExamples::ACCOUNT)] as $type) {
            $html = EmailExamples::example($owner, $settings, $type, 'ps', $id)->render();
            $this->assertStringNotContainsString('/#', $html);
            $this->assertStringNotContainsString('/email/verify/', $html);
            if (in_array($type, Reminders::TYPES, true)) {
                $links = $this->links($html, $type === 'verify_reminder' ? 2 : 4);
                $this->get(array_pop($links))->assertOk()->assertViewHas('lang', 'ps')->assertViewHas('off', false);
                $this->get(array_pop($links))->assertOk()->assertViewHas('lang', 'ps')->assertViewHas('off', true);
                $this->assertFalse(Reminders::blocked($owner));
            }
        }
    }

    public static function languages(): iterable
    {
        foreach (['en', 'ps', 'fa', 'fa-ir', 'ur', 'ar', 'hi', 'fr', 'de', 'pt', 'es', 'ko', 'ja'] as $lang) {
            yield $lang => [$lang];
        }
    }

    private function links(string $html, int $actions, bool $footer = true): array
    {
        $doc = new \DOMDocument;
        $doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $links = [];
        $anchors = (new \DOMXPath($doc))->query('//a[@href]');
        foreach ($anchors as $anchor) {
            $href = $anchor->getAttribute('href');
            $this->assertTrue(filter_var($href, FILTER_VALIDATE_URL) !== false);
            $this->assertSame(parse_url(url('/'), PHP_URL_HOST), parse_url($href, PHP_URL_HOST));
            if ($anchor->textContent === 'shrang.com') {
                $this->assertSame(rtrim(config('app.url'), '/'), $href);
                $this->get($href)->assertOk();
            } else {
                $this->assertNotSame('/', parse_url($href, PHP_URL_PATH) ?: '/');
                $links[] = $href;
            }
        }
        $this->assertCount($actions + (int) $footer, $anchors);
        $this->assertCount($actions, $links);

        return $links;
    }

    #[DataProvider('languages')]
    public function test_account_mail_has_localized_sender_and_plain_links(string $lang): void
    {
        app(LanguageService::class)->setInterfaceEnabled($lang, true);
        app()->setLocale($lang);
        $user = User::factory()->unverified()->create(['preferred_language' => $lang]);
        $mailer = (new \Illuminate\Mail\MailManager($this->app))->mailer('array');
        foreach (array_keys(require resource_path('lang/en/confirmation.php')) as $key) {
            self::assertTrue(\Illuminate\Support\Facades\Lang::hasForLocale("confirmation.$key", $lang));
        }
        foreach (array_keys(EmailExamples::ACCOUNT) as $type) {
            $mail = match ($type) {
                'verify-email' => (new VerifyEmail)->toMail($user),
                'reset-password' => (new ResetPassword(Str::random()))->toMail($user),
                default => EmailExamples::example($user, Reminders::settings(), $type, $lang)->to($user),
            };
            $message = $mailer->send($mail)->getOriginalMessage();
            self::assertSame(LanguageService::interfaceProfile()['brand'], $message->getFrom()[0]->getName());
            self::assertSame('accounts', strstr($message->getFrom()[0]->getAddress(), '@', true));
            $text = $message->getTextBody();
            self::assertNotEmpty($text);
            $doc = new \DOMDocument;
            $doc->loadHTML($message->getHtmlBody(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            foreach ($doc->getElementsByTagName('a') as $link) {
                if (str_starts_with($link->getAttribute('href'), 'http')) {
                    self::assertStringContainsString($link->getAttribute('href'), $text);
                }
            }
            if ($type === 'verify-email') {
                self::assertStringContainsString(__('confirmation.message'), $text);
                self::assertStringContainsString(__('confirmation.ignore'), $text);
                self::assertSame(1, substr_count($text, '/email/verify/'));
                self::assertSame(config('mail.reply_to.address'), $message->getReplyTo()[0]->getAddress());
            }
        }
    }

    #[DataProvider('languages')]
    public function test_follow_rendered_user_email_links(string $lang): void
    {
        app(LanguageService::class)->setInterfaceEnabled($lang, true);
        app()->setLocale($lang);
        $user = User::factory()->create(['is_active' => true, 'preferred_language' => $lang, 'email_verified_at' => now(), 'credit_balance' => 20]);
        foreach (['account-deleted' => [], 'confirm-google-login' => ['confirmationCode' => '000000'],
            'support-confirmation' => ['ticket' => (object) ['name' => 'Sam', 'subject' => 'General question']]] as $view => $data) {
            $this->links(view('emails.'.$view, $data)->render(), 0);
        }
        $reset = (new ResetPassword('synthetic'))->toMail($user);
        foreach ($this->links($reset->locale($lang)->render(), 2) as $href) {
            $this->get($href)->assertOk()->assertViewIs('auth.reset-password')->assertViewHas('email', $user->email)->assertViewHas('token', 'synthetic');
        }

        $unverified = User::factory()->create(['is_active' => true, 'email_verified_at' => null]);
        foreach ($this->links((new VerifyEmail)->toMail($unverified)->locale($lang)->render(), 2, false) as $href) {
            $this->get($href)->assertRedirect();
            $this->assertTrue($unverified->fresh()->hasVerifiedEmail());
        }

        $order = (string) Str::uuid();
        DB::table('payment_orders')->insert(['id' => $order, 'user_id' => $user->id, 'amount_cents' => 100,
            'purchased_credits' => 20, 'status' => 'paid', 'created_at' => now()]);
        $gift = CreditGift::create(['payment_order_id' => $order, 'recipient_email' => 'recipient@inbox.test',
            'locale' => $lang, 'status' => 'pending', 'confirmed_at' => now(), 'sender_name' => 'Sam']);
        foreach ($this->links((new CreditGiftMail($gift))->locale($lang)->render(), 2) as $href) {
            $response = $this->get($href)->assertRedirect();
            $this->get($response->headers->get('Location'))->assertOk()->assertViewIs('auth.register')->assertSee('recipient@inbox.test');
        }

        $welcome = new WelcomeMail($user, 20);
        foreach (['pages.create.index' => $welcome] as $view => $mail) {
            foreach ($this->links($mail->locale($lang)->render(), 2) as $href) {
                $this->actingAs($user)->get($href)->assertOk()->assertViewIs($view);
                Auth::logout();
            }
        }

        foreach (Reminders::TYPES as $type) {
            $recipient = User::factory()->create(['is_active' => true, 'credit_balance' => 20,
                'email_verified_at' => $type === 'verify_reminder' ? null : now()]);
            $id = (string) Str::uuid();
            DB::table('email_sends')->insert(['id' => $id, 'user_id' => $recipient->id, 'type' => $type,
                'reference' => 'signup', 'recipient' => Reminders::hash($recipient->email), 'reserved_at' => now()]);
            $mail = EmailExamples::reminder($recipient, Reminders::settings(), $type, $lang, $id, false);
            [$button, $fallback, $stop, $preferences] = $this->links($mail->render(), 4);
            $this->assertSame($button, $fallback);
            $this->assertSame('<'.$preferences.'>', $mail->headers()->text['List-Unsubscribe']);
            $this->assertGuest();
            $this->get($preferences)->assertOk()->assertViewHas('lang', $lang)->assertViewHas('off', false);
            $this->get($stop)->assertOk()->assertViewHas('lang', $lang)->assertViewHas('off', true);
            $this->assertTrue(Reminders::blocked($recipient));
            foreach ([$button, $fallback] as $href) {
                if ($type === 'verify_reminder') {
                    $this->get($href)->assertRedirect();
                    $this->assertTrue($recipient->fresh()->hasVerifiedEmail());
                } else {
                    $this->actingAs($recipient)->get($href)->assertOk()
                        ->assertViewIs($type === 'unfinished_purchase' ? 'pages.credits.index' : 'pages.create.index');
                    Auth::logout();
                }
            }
        }
    }
}
