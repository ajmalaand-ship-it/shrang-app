<?php
namespace App\Providers;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use App\Models\Clip;
use App\Policies\ClipPolicy;
use App\Services\AI\AIProviderInterface;
use App\Services\AI\AIService;
use App\Services\AI\AIUsageTracker;
use App\Services\AI\GeminiProvider;
use App\Services\AdminSettingsService;
use App\Services\AI\LyriaProvider;
use App\Services\AI\StabilityProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(\App\Services\AI\LyricsProviderInterface::class, \App\Services\AI\GeminiLyricsProvider::class);
        $this->app->bind(AIProviderInterface::class, function ($app) {
            return match (config("ai.default_music_provider", "lyria")) {
                "gemini"     => new GeminiProvider(),
                "stability"  => new StabilityProvider(),
                // ElevenLabs is restricted to the isolated Admin comparison.
                default      => new LyriaProvider($app->make(AdminSettingsService::class)),
            };
        });
        $this->app->singleton(AIService::class, function ($app) {
            return new AIService(
                $app->make(AIProviderInterface::class),
                new AIUsageTracker()
            );
        });
    }
    public function boot(): void
    {
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class,
            [\App\Services\FullSongNotice::class, 'handle']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class,
            [\App\Services\MailReputation::class, 'filterRecipients']);
        \Laravel\Socialite\Facades\Socialite::extend('google', fn ($app) => \Laravel\Socialite\Facades\Socialite::buildProvider(
            \App\Services\Auth\GoogleIdTokenProvider::class, $app['config']['services.google']
        ));
        \Illuminate\Pagination\Paginator::useBootstrap();
        $this->app->useLangPath(resource_path("lang"));
        \Illuminate\Support\Facades\View::composer(['welcome','auth.register','pages.create.*','pages.studio.*','pages.credits.index','pages.static.*'],function($view){
            $view->with('pricing',app(\App\Services\PricingService::class)->context());
        });
        \Illuminate\Support\Facades\View::composer('layouts.admin', function ($view): void {
            $view->with('newSupportCount', \Illuminate\Support\Facades\Schema::hasTable('support_messages')
                ? \App\Models\SupportMessage::where('status', 'new')->count() : 0);
        });
        \Illuminate\Support\Facades\View::composer(['layouts.app', 'layouts.public'], function ($view): void {
            $request = request();
            $user = $request->user();
            if ($request->isMethod('GET') && $user && ! $request->routeIs('admin.*')
                && $user->hasVerifiedEmail() && \App\Models\CreditGift::available()) {
                $gifts = app(\App\Services\CreditGifts::class);
                $gifts->claim($user);
                if (\App\Models\CreditGift::showEntryPoints() || app(\App\Services\GeoLiteCountry::class)->forRequest($request) === 'AF') {
                    $view->with('unseenCreditGifts', $gifts->takeCards($user));
                }
            }
        });
        Gate::policy(Clip::class, ClipPolicy::class);
        Gate::policy(\App\Models\GenerationJob::class, \App\Policies\GenerationJobPolicy::class);
        RateLimiter::for('lyrics-intent', fn (Request $request) => Limit::perMinute(6)->by((string) $request->user()->id));
        RateLimiter::for('lyrics-writing', fn (Request $request) => Limit::perHour(app(AdminSettingsService::class)->lyricsRateLimit())->by('lyrics:'.$request->user()->id)
            ->response(fn () => response()->json(['message' => __('ui.create_messages.you_have_reached_the_hourly_lyrics_limit')], 429)->header('Cache-Control', 'no-store')));
        RateLimiter::for('registration', fn (Request $request) => [
            Limit::perMinute(5)->by('minute:'.$request->ip()),
            Limit::perHour(20)->by('hour:'.$request->ip()),
        ]);
    }
}
