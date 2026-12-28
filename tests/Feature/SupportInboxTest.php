<?php

namespace Tests\Feature;

use App\Mail\ShrangTransactionalMail;
use App\Models\GenerationJob;
use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

final class SupportInboxTest extends TestCase
{
    private string $turnstileAction = 'support';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('s', 32)),
            'turnstile.site_key' => 'synthetic-public-key',
            'turnstile.secret_key' => 'synthetic-secret',
            'turnstile.verify_url' => 'https://turnstile.test/siteverify',
            'turnstile.hostname' => 'shrang.com',
            'turnstile.action' => 'register',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://turnstile.test/siteverify' => fn () => Http::response([
            'success' => true, 'hostname' => 'shrang.com', 'action' => $this->turnstileAction,
        ])]);
        Mail::fake();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
    }

    private function submission(array $changes = []): array
    {
        return array_replace([
            'name' => 'Support fixture',
            'email' => 'visitor@example.test',
            'subject' => 'Song quality',
            'message' => 'This is a synthetic support message.',
            'song_link' => 'https://shrang.com/s/example',
            'cf-turnstile-response' => 'synthetic-proof',
        ], $changes);
    }

    public function test_saves_before_sending_and_preserves_mime_addresses_and_receipts(): void
    {
        $this->get('/support')->assertOk()->assertSee('We usually reply within 1–2 days.')
            ->assertSee('data-action="support"', false)->assertSee('Song link (optional)');
        $transport = new class extends AbstractTransport
        {
            public array $emails = [];

            public function __toString(): string
            {
                return 'synthetic-resend';
            }

            protected function doSend(SentMessage $message): void
            {
                if (SupportMessage::count() !== 1) {
                    throw new \RuntimeException('The ticket must be stored before sending.');
                }
                $email = $message->getOriginalMessage();
                $this->emails[] = $email;
                $email->getHeaders()->addTextHeader('X-Resend-Email-ID', 'synthetic-receipt-'.count($this->emails));
            }
        };
        Mail::swap(new MailManager($this->app));
        Mail::mailer()->setSymfonyTransport($transport);
        Mail::mailer()->alwaysReplyTo('support@shrang.com');

        \Illuminate\Support\Facades\DB::table('reminder_settings')->update(['cap' => 0]);
        $input = $this->submission();
        $this->post('/support', $input)->assertRedirect(route('support'))->assertSessionHas('support_sent');
        $ticket = SupportMessage::sole();
        $this->assertSame($input['message'], $ticket->message);
        $this->assertSame($input['song_link'], $ticket->song_link);
        $this->assertSame('new', $ticket->status);
        $this->assertNull($ticket->user_id);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $ticket->ip_hash);
        $this->assertSame('synthetic-receipt-1', $ticket->owner_mail_id);
        $this->assertSame('synthetic-receipt-2', $ticket->confirmation_mail_id);
        $this->assertDatabaseCount('email_sends', 0);

        [$owner, $visitor] = $transport->emails;
        $this->assertSame('support@shrang.com', $owner->getTo()[0]->getAddress());
        $this->assertSame(\App\Mail\AccountMessage::sender(), $owner->getFrom()[0]->getAddress());
        $this->assertSame(['visitor@example.test'], array_map(fn ($a) => $a->getAddress(), $owner->getReplyTo()));
        $this->assertSame('[Shrang support] Song quality — Support fixture', $owner->getSubject());
        $this->assertStringContainsString(route('admin.support.messages.show', $ticket), $owner->getHtmlBody());
        $this->assertSame('visitor@example.test', $visitor->getTo()[0]->getAddress());
        $this->assertSame(['support@shrang.com'], array_map(fn ($a) => $a->getAddress(), $visitor->getReplyTo()));
        $this->assertSame('We got your message', $visitor->getSubject());
    }

    public function test_invalid_subject_and_incorrect_or_missing_turnstile_are_rejected(): void
    {
        $this->postJson('/support', $this->submission(['subject' => 'Arbitrary subject']))
            ->assertUnprocessable()->assertJsonValidationErrors('subject');
        $this->postJson('/support', $this->submission(['cf-turnstile-response' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('cf-turnstile-response');
        $this->turnstileAction = 'register';
        $this->postJson('/support', $this->submission())->assertUnprocessable()->assertJsonValidationErrors('cf-turnstile-response');
        $this->assertDatabaseCount('support_messages', 0);
        Mail::assertNothingSent();
    }

    public function test_sliding_hour_limit_applies_to_ip_and_case_insensitive_email(): void
    {
        for ($n = 0; $n < 5; $n++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
                ->post('/support', $this->submission(['email' => "ip-{$n}@example.test"]))->assertRedirect();
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.($n + 1)])
                ->post('/support', $this->submission())->assertRedirect();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->post('/support', $this->submission(['email' => 'another@example.test']))->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->post('/support', $this->submission(['email' => 'VISITOR@EXAMPLE.TEST']))->assertStatus(429);
        $this->assertDatabaseCount('support_messages', 10);
        Mail::assertSentCount(20);
        $this->travel(61)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->post('/support', $this->submission())->assertRedirect();
    }

    public function test_attaches_recent_account_jobs_and_admin_can_filter_reply_and_close(): void
    {
        $owner = User::factory()->create(['is_active' => true, 'credit_balance' => 42]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $jobs = [];
        for ($n = 0; $n < 4; $n++) {
            $job = GenerationJob::create(['user_id' => $owner->id, 'job_class' => 'Synthetic', 'status' => 'done']);
            $job->forceFill(['created_at' => now()->subMinutes($n)])->save();
            $jobs[] = $job->id;
        }
        $this->actingAs($owner)->get('/support')->assertOk()->assertSee($owner->email);
        $this->post('/support', $this->submission())->assertRedirect();
        $ticket = SupportMessage::sole();
        $this->assertSame($owner->id, $ticket->user_id);
        $this->assertSame(['plan' => 'Free', 'credits' => 42, 'job_ids' => array_slice($jobs, 0, 3)], $ticket->account_context);
        $this->get(route('admin.support.messages.show', $ticket))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.support.messages.index', ['status' => 'new']))
            ->assertOk()->assertSee('Song quality')->assertSee('1 new');
        $this->get(route('admin.support.messages.show', $ticket))->assertOk()
            ->assertSee('mailto:visitor%40example.test')->assertSee($jobs[0])->assertDontSee($jobs[3]);
        $this->patch(route('admin.support.messages.update', $ticket), ['status' => 'closed', 'admin_note' => 'Private note fixture'])
            ->assertRedirect(route('admin.support.messages.show', $ticket));
        $this->assertSame('closed', $ticket->fresh()->status);
        $this->assertSame('Private note fixture', $ticket->fresh()->admin_note);
        $this->get(route('admin.support.messages.index', ['status' => 'new']))
            ->assertOk()->assertDontSee('Song quality')->assertDontSee('1 new');
        $this->get(route('admin.support.messages.index', ['status' => 'closed']))->assertOk()->assertSee('Song quality');
    }

    public function test_email_failure_does_not_lose_message_or_stop_confirmation_attempt(): void
    {
        Log::spy();
        $mailer = (new MailManager($this->app))->mailer('array');
        Mail::shouldReceive('send')->twice()->andReturnUsing(function (ShrangTransactionalMail $mail) use ($mailer) {
            if ($mail->viewName === 'emails.support-owner') {
                throw new \RuntimeException('Synthetic delivery failure');
            }

            return $mailer->send($mail);
        });
        $this->post('/support', $this->submission())->assertRedirect()->assertSessionHas('support_sent');
        $ticket = SupportMessage::sole();
        $this->assertSame('new', $ticket->status);
        Log::shouldHaveReceived('error')->once()->with('Support email delivery could not be confirmed.', [
            'support_message_id' => $ticket->id, 'delivery' => 'owner_mail_id',
        ]);
    }
}
