<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\RawMessage;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class PasswordResetDeliveryTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private const MESSAGE = 'If an account exists for that email, you will receive password reset instructions.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->rebuildIsolatedMediaSchema();
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        Http::preventStrayRequests();
        Queue::fake();
        config(['mail.default' => 'array']);
    }

    public function test_real_notification_channel_delivers_exactly_one_addressed_message_and_preserves_throttle(): void
    {
        $user = User::factory()->create(['is_active' => true, 'email' => 'reset@example.test']);
        $this->assertSame(Password::RESET_LINK_SENT, Password::sendResetLink(['email' => $user->email]));
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(1, $transport->messages());
        $message = $transport->messages()->first()->getOriginalMessage();
        $this->assertSame([$user->email], array_map(fn ($address) => $address->getAddress(), $message->getTo()));
        $this->assertSame('Reset your Shrang password', $message->getSubject());
        $this->assertStringContainsString('/reset-password/', $message->getHtmlBody());
        $this->assertSame(Password::RESET_THROTTLED, Password::sendResetLink(['email' => $user->email]));
        $this->assertSame(Password::INVALID_USER, Password::sendResetLink(['email' => 'missing@example.test']));
        $this->assertCount(1, $transport->messages());
        Queue::assertNothingPushed();
    }

    public function test_transport_failure_is_not_reported_as_broker_success_and_public_response_stays_neutral(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $transport = new class extends ArrayTransport
        {
            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                throw new \RuntimeException('Synthetic private transport detail');
            }
        };
        Mail::mailer()->setSymfonyTransport($transport);
        Event::fake([PasswordResetLinkSent::class]);
        Log::shouldReceive('warning')->once()->with('Password reset request could not be completed.');
        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])->assertRedirect('/forgot-password')->assertSessionHas('success', self::MESSAGE)->assertSessionHasNoErrors();
        $this->assertCount(0, $transport->messages());
        Event::assertNotDispatched(PasswordResetLinkSent::class);
        $this->assertDatabaseCount('password_reset_tokens', 1);
        $this->assertSame(Password::RESET_THROTTLED, Password::sendResetLink(['email' => $user->email]));
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'missing@example.test'])->assertRedirect('/forgot-password')->assertSessionHas('success', self::MESSAGE)->assertSessionHasNoErrors();
    }

    public function test_recipient_binding_uses_notification_mail_route(): void
    {
        $user = new class extends User
        {
            public function routeNotificationForMail($notification): string
            {
                return 'routed@example.test';
            }
        };
        $user->email = 'different@example.test';
        $mail = (new ResetPassword('synthetic-token'))->toMail($user);
        $this->assertTrue($mail->hasTo('routed@example.test'));
        $this->assertFalse($mail->hasTo($user->email));
    }
}
