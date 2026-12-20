<?php

namespace Tests\Support;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\ClipFeature;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\AI\AIProviderInterface;
use App\Services\AI\AIService;
use App\Services\AI\GeminiProvider;
use App\Services\PaymentService;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\Process;

/** One loopback-only HTTP server inside the PHPUnit process: SQLite :memory: never leaves this process. */
final class CoreSmokeServer
{
    private string $audio;

    private string $image;

    private array $completed = [];

    private ?ClientInterface $previousStripeClient = null;

    public function __construct(private Application $app, private User $user, private User $admin) {}

    public function installFakes(): void
    {
        TestEnvironmentSafety::assertLaravelEnvironment($this->app);
        $path = Storage::disk('media_temp')->path('smoke.mp3');
        (new Process(['/usr/bin/ffmpeg', '-y', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=3', '-codec:a', 'libmp3lame', $path]))->mustRun();
        $this->audio = file_get_contents($path);
        (new Process(['/usr/bin/convert', '-size', '512x512', 'xc:orange', $path.'.png']))->mustRun();
        $this->image = file_get_contents($path.'.png');
        $fake = new class($this->audio) implements AIProviderInterface
        {
            public function __construct(private string $audio) {}

            public function generateMusic(array $params): array
            {
                return ['status' => 'done', 'audio_data' => base64_encode($this->audio)];
            }

            public function generateBed(array $params): array
            {
                return $this->generateMusic($params);
            }

            public function processLyrics(array $params): array
            {
                throw new \LogicException('Unexpected smoke provider method');
            }

            public function generateCover(array $params): array
            {
                throw new \LogicException('Unexpected smoke provider method');
            }

            public function providerName(): string
            {
                return 'fake';
            }
        };
        $this->app->instance(AIProviderInterface::class, $fake);
        $this->app->forgetInstance(AIService::class);
        $this->app->instance(GeminiProvider::class, new class($this->image) extends GeminiProvider
        {
            public function __construct(private string $image) {}

            public function describePoemTheme(string $lyrics, string $language = 'en', array $context = []): string
            {
                return 'Synthetic theme';
            }

            public function generateCover(array $params): array
            {
                return ['status' => 'done', 'image_data' => base64_encode($this->image), 'mime_type' => 'image/png'];
            }
        });
        // Real pending-order creation/snapshot logic; provider transport alone is replaced.
        $this->app->instance(PaymentService::class, new class extends PaymentService
        {
            public function __construct() {}

            protected function createCheckoutSessionAtProvider(array $parameters): object
            {
                return (object) ['id' => 'smoke-session-'.Str::uuid(), 'payment_intent' => null, 'url' => url('/__smoke/checkout')];
            }

            protected function createPaymentIntentAtProvider(array $parameters): object
            {
                throw new \LogicException('Smoke must stop before payment confirmation');
            }
        });
        $this->previousStripeClient = ApiRequestor::httpClient();
        ApiRequestor::setHttpClient(new class implements ClientInterface
        {
            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                throw new \LogicException('Real Stripe transport forbidden by core smoke');
            }
        });
        Route::get('/__smoke/checkout', fn () => response('<h1>Checkout start</h1><p>Fake Stripe transport. No payment taken.</p>'));
        \Illuminate\Support\Facades\DB::table('pashto_word_candidates')->insert([
            ['word' => 'مڼه', 'marked' => 'مَڼه', 'song_count' => 2],
            ['word' => 'ام', 'marked' => 'اَم', 'song_count' => 1],
            ['word' => 'شپه', 'marked' => 'شُپه', 'song_count' => 2],
            ['word' => 'سهار', 'marked' => 'سَهار', 'song_count' => 1],
        ]);
        \Illuminate\Support\Facades\DB::table('pashto_words')->insert([
            ['word' => 'اوبه', 'marked' => 'اُوبه', 'source' => 'learned', 'created_at' => now()->subMinute(), 'updated_at' => now()],
        ]);
        // An existing synthetic public clip lets the guest player be checked independently of creation.
        $public = Clip::create(['user_id' => $this->admin->id, 'title' => 'Public smoke clip', 'language' => 'en', 'status' => 'ready', 'visibility' => 'public', 'moderation_status' => 'active', 'slug' => 'core-smoke-public']);
        $public->update(['lyrics_input' => 'Synthetic public song for the admin preview']);
        GenerationJob::create([
            'user_id' => $this->admin->id, 'clip_id' => $public->id, 'job_class' => GenerateSongJob::class,
            'status' => 'done', 'request_metadata' => ['language' => 'en', 'requested_duration' => 30],
        ]);
        Storage::disk('public')->put('audio/smoke-public.mp3', $this->audio);
        MediaAsset::create(['user_id' => $this->admin->id, 'clip_id' => $public->id, 'type' => 'song_audio', 'storage_disk' => 'public', 'storage_key' => 'audio/smoke-public.mp3', 'mime_type' => 'audio/mpeg', 'duration_seconds' => 6, 'file_size_bytes' => strlen($this->audio), 'is_primary' => true, 'is_temp' => false, 'lifecycle_status' => 'ready']);
        $homepage = Clip::create([
            'user_id' => $this->admin->id, 'title' => 'Homepage smoke reel', 'language' => 'en', 'status' => 'ready',
            'visibility' => 'public', 'moderation_status' => 'active', 'slug' => 'core-smoke-homepage',
        ]);
        $disk = Storage::disk('public');
        $reelKey = 'reels/smoke-public.mp4';
        $disk->makeDirectory('reels');
        (new Process(['/usr/bin/ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=c=0x502914:s=144x256:r=15',
            '-i', $disk->path('audio/smoke-public.mp3'), '-t', '2', '-c:v', 'libx264', '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-movflags', '+faststart', $disk->path($reelKey)]))->mustRun();
        MediaAsset::create([
            'user_id' => $this->admin->id, 'clip_id' => $homepage->id, 'type' => 'reel_video', 'storage_disk' => 'public',
            'storage_key' => $reelKey, 'mime_type' => 'video/mp4', 'duration_seconds' => 2,
            'file_size_bytes' => $disk->size($reelKey), 'is_primary' => true, 'is_temp' => false, 'lifecycle_status' => 'ready',
        ]);
        $homepage->mediaAssets()->create([
            'user_id' => $this->admin->id, 'type' => 'song_audio', 'storage_disk' => 'public',
            'storage_key' => 'audio/smoke-homepage.mp3', 'mime_type' => 'audio/mpeg',
            'duration_seconds' => 6, 'is_primary' => true, 'lifecycle_status' => 'ready',
        ]);
        $disk->put('audio/smoke-homepage.mp3', $this->audio);
        ClipFeature::create(['clip_id' => $homepage->id, 'featured_by' => $this->admin->id, 'is_pinned' => true, 'featured_at' => now()]);
        Route::get('/__smoke/public-player/{enable}', function (string $enable) use ($public, $homepage, $disk) {
            app(\App\Services\LanguageService::class)->setInterfaceEnabled('ar', $enable === '1', $this->admin->id);
            if ($enable === '0') {
                foreach (['ps', 'fa', 'ur'] as $locale) {
                    app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, false, $this->admin->id);
                }
                ClipFeature::where('clip_id', $public->id)->delete();
                $public->forceFill(['visibility' => 'private'])->save();
                return response('OK');
            }
            $public->forceFill([
                'visibility' => 'public', 'allow_download' => true, 'lyrics_public' => true,
                'title' => 'أغنية للاختبار', 'language' => 'ar', 'script_direction' => 'rtl',
            ])->save();
            $public->generationJobs()->firstOrFail()->update(['request_metadata' => ['style' => 'arabic_classical', 'voice' => 'duet']]);
            ClipFeature::firstOrCreate(['clip_id' => $public->id], ['featured_by' => $this->admin->id, 'featured_at' => now()]);
            $disk->put('covers/smoke-public.png', $this->image);
            $public->mediaAssets()->firstOrCreate(['type' => 'cover_image'], [
                'user_id' => $this->admin->id, 'storage_disk' => 'public', 'storage_key' => 'covers/smoke-public.png',
                'mime_type' => 'image/png', 'is_primary' => true, 'lifecycle_status' => 'ready',
            ]);
            $homepage->update(['allow_download' => true, 'lyrics_input' => 'Synthetic reel lyrics', 'lyrics_public' => true]);
            return response('OK');
        })->whereIn('enable', ['0', '1']);
        Route::get('/__smoke/studio-featured/{locale}', function (string $locale) {
            abort_unless(in_array($locale, ['en', 'ar'], true), 404);
            app(\App\Services\LanguageService::class)->setInterfaceEnabled('ar', $locale === 'ar', $this->admin->id);
            $this->user->update(['preferred_language' => $locale]);
            $own = Clip::where("user_id", $this->user->id)->whereHas("mediaAssets", fn ($q) => $q->where("type", "reel_video"))->firstOrFail();
            return redirect()->route("studio.show", $own);
        });
        Route::get('/__smoke/showcase', function () use ($disk) {
            foreach (['ps', 'fa', 'ur', 'ar'] as $locale) {
                app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true, $this->admin->id);
                $song = Clip::firstOrCreate(['slug' => 'example-'.$locale], [
                    'user_id' => $this->admin->id, 'title' => 'Example '.$locale,
                    'lyrics_input' => 'Synthetic lyrics for a public recording '.$locale, 'lyrics_public' => true,
                    'language' => $locale === 'fa' ? 'fa_af' : $locale,
                    'status' => 'ready', 'visibility' => 'public', 'moderation_status' => 'active',
                ]);
                $song->generationJobs()->firstOrCreate(['user_id' => $this->admin->id,
                    'job_class' => \App\Jobs\GenerateSongJob::class, 'status' => 'done']);
                foreach (['cover_image' => 'png', 'song_audio' => 'mp3'] as $type => $ext) {
                    $key = "examples/$locale.$ext";
                    $disk->put($key, $ext === 'png' ? $this->image : $this->audio);
                    $song->mediaAssets()->firstOrCreate(['type' => $type], [
                        'user_id' => $this->admin->id, 'storage_disk' => 'public', 'storage_key' => $key,
                        'mime_type' => $ext === 'png' ? 'image/png' : 'audio/mpeg',
                        'is_primary' => true, 'lifecycle_status' => 'ready',
                    ]);
                }
            }
            return response('OK');
        });
        $showcase = Clip::create([
            'user_id' => $this->admin->id, 'title' => 'Shrang smoke song', 'language' => 'en', 'status' => 'ready',
            'visibility' => 'public', 'moderation_status' => 'active', 'slug' => 'core-smoke-showcase',
        ]);
        $showcaseDisk = config('media.private_disk');
        Storage::disk($showcaseDisk)->put('audio/smoke-showcase.mp3', $this->audio);
        $showcase->mediaAssets()->create([
            'user_id' => $this->admin->id, 'type' => 'song_audio', 'storage_disk' => $showcaseDisk,
            'storage_key' => 'audio/smoke-showcase.mp3', 'mime_type' => 'audio/mpeg', 'duration_seconds' => 6,
            'is_primary' => true, 'lifecycle_status' => 'ready',
        ]);
        // Eight English examples and a separate hero exercise both layouts without repeating a song.
        $homepage->forceFill(['created_at' => now()->subDay()])->save();
        $picks = [$showcase->id];
        foreach (range(1, 7) as $index) {
            $example = $showcase->replicate();
            $example->fill(['title' => 'English example '.$index, 'slug' => 'english-example-'.$index])->save();
            $audio = $showcase->mediaAssets()->firstOrFail()->replicate();
            $audio->storage_key = 'audio/english-example-'.$index.'.mp3';
            Storage::disk($showcaseDisk)->put($audio->storage_key, $this->audio);
            $example->mediaAssets()->save($audio);
            if ($index <= 2) {
                $picks[] = $example->id;
            }
        }
        \App\Models\AdminSetting::create(['key' => 'homepage_start_en', 'cast' => 'json',
            'group' => 'discover', 'label' => 'English picks',
            'value' => json_encode(['hero' => $homepage->id, 'songs' => $picks])]);

    }

    public function restoreTransport(): void
    {
        if ($this->previousStripeClient !== null) {
            ApiRequestor::setHttpClient($this->previousStripeClient);
        }
    }

    private function finishPendingJobs(bool $studioPolling = false): void
    {
        foreach ([GenerateSongJob::class, GenerateBedMusicJob::class, GenerateCoverImageJob::class, GenerateReelJob::class] as $class) {
            foreach (Bus::dispatched($class) as $worker) {
                $reflection = new \ReflectionObject($worker);
                $property = $reflection->hasProperty('generationJobId') ? 'generationJobId' : 'params';
                $value = $reflection->getProperty($property)->getValue($worker);
                $id = is_array($value) ? $value['generation_job_id'] : $value;
                $automatic = $worker instanceof GenerateCoverImageJob
                    && GenerationJob::findOrFail($id)->parent_generation_job_id !== null;
                if ($automatic !== $studioPolling || isset($this->completed[$id])) {
                    continue;
                }
                if ($worker instanceof GenerateReelJob) {
                    $clip = Clip::findOrFail(GenerationJob::findOrFail($id)->clip_id);
                    $audio = $clip->mediaAssets()->where('type', 'song_audio')->where('is_primary', true)->firstOrFail();
                    $probe = new Process(['/usr/bin/ffprobe', '-v', 'error', '-show_entries', 'format=duration',
                        '-of', 'default=noprint_wrappers=1:nokey=1', Storage::disk($audio->storage_disk)->path($audio->storage_key)]);
                    $duration = round((float) $probe->mustRun()->getOutput(), 3);
                    $lines = \App\Services\Reels\LyricTiming::lines(\App\Services\Reels\ClipLyricTiming::lyrics($clip));
                    // Saved synthetic timing keeps the real render path isolated from alignment providers.
                    $clip->update(['ai_metadata' => [...($clip->ai_metadata ?? []), 'reel_lyric_timing_v1' => [
                        'signature' => hash('sha256', json_encode([(string) $audio->id, $clip->language, $lines, $duration], JSON_THROW_ON_ERROR)),
                        'gemini' => [['line_id' => 1, 'start' => 0, 'end' => min($duration, 2.5)]],
                        'mms' => [],
                    ]]]);
                }
                $this->app->call([$worker, 'handle']);
                $this->completed[$id] = true;
            }
        }
    }

    public function run(string $browserScript = 'tests/Frontend/CoreSmoke.test.py'): int
    {
        TestEnvironmentSafety::assertLaravelEnvironment($this->app);
        $socket = stream_socket_server('tcp://127.0.0.1:0', $error, $message);
        if (! $socket) {
            throw new \RuntimeException('Cannot bind isolated smoke HTTP server');
        }
        stream_set_blocking($socket, false);
        $origin = 'http://'.stream_socket_get_name($socket, false);
        config(['app.url' => $origin]);
        URL::forceRootUrl($origin);
        URL::forceScheme('http');
        $process = new Process(['python', base_path($browserScript), $origin], base_path(), ['SHRANG_SMOKE_USER' => $this->user->email, 'SHRANG_SMOKE_ADMIN' => $this->admin->email]);
        $process->setTimeout(240);
        $process->start();
        try {
            while ($process->isRunning()) {
                $process->checkTimeout();
                if ($connection = @stream_socket_accept($socket, 0)) {
                    try {
                        $this->serve($connection, $origin);
                    } finally {
                        fclose($connection);
                    }
                } else {
                    usleep(10000);
                }
                file_put_contents(getenv('SHRANG_CORE_SMOKE_LOG') ?: sys_get_temp_dir().'/shrang-core-browser.log', $process->getIncrementalOutput(), FILE_APPEND);
            }
            file_put_contents(getenv('SHRANG_CORE_SMOKE_LOG') ?: sys_get_temp_dir().'/shrang-core-browser.log', $process->getIncrementalOutput(), FILE_APPEND);
            $errors = $process->getErrorOutput();
            if ($errors !== '') {
                echo 'FAIL Browser runner: '.preg_replace('#https?://\S+#', '[url]', mb_substr($errors, -1000))."\n";
            }

            return $process->getExitCode();
        } finally {
            if ($process->isRunning()) {
                $process->stop();
            }
            fclose($socket);
        }
    }

    private function serve($connection, string $origin): void
    {
        stream_set_timeout($connection, 10);
        $line = fgets($connection);
        if (! $line) {
            return;
        }
        [$method, $uri] = explode(' ', trim($line));
        $headers = [];
        while (($line = fgets($connection)) !== false && trim($line) !== '') {
            [$key,$value] = explode(':', $line, 2);
            $headers[strtolower($key)] = trim($value);
        }
        $body = '';
        $length = (int) ($headers['content-length'] ?? 0);
        while (strlen($body) < $length && ! feof($connection)) {
            $body .= fread($connection, $length - strlen($body));
        }
        $path = parse_url($uri, PHP_URL_PATH);
        $file = realpath(public_path(ltrim($path, '/')));
        if ($method === 'GET' && $file && str_starts_with($file, public_path().'/') && is_file($file) && ! str_ends_with($file, '.php')) {
            $type = match (pathinfo($file, PATHINFO_EXTENSION)) {
                'js' => 'text/javascript', 'css' => 'text/css', 'svg' => 'image/svg+xml', default => mime_content_type($file)
            };
            $this->write($connection, new Response(file_get_contents($file), 200, ['Content-Type' => $type]));

            return;
        }
        // Request-scoped auth is resolved from the browser's real session cookie on every request.
        Auth::forgetGuards();
        // PHP normally starts with a fresh request/session object. Keep the in-memory
        // handler's persisted sessions, but never carry another request's attributes.
        $this->app['session']->driver()->flush();
        Request::enableHttpMethodParameterOverride();
        $cookies = [];
        foreach (explode(';', $headers['cookie'] ?? '') as $cookie) {
            if (str_contains($cookie, '=')) {
                [$key,$value] = explode('=', trim($cookie), 2);
                $cookies[$key] = urldecode($value);
            }
        }
        $parameters = [];
        if (str_contains($headers['content-type'] ?? '', 'application/x-www-form-urlencoded')) {
            parse_str($body, $parameters);
        }
        $request = Request::create($origin.$uri, $method, $parameters, $cookies, [], ['REMOTE_ADDR' => '127.0.0.1'], $body);
        foreach ($headers as $key => $value) {
            $request->headers->set($key, $value);
        }
        if ($method === 'GET' && str_starts_with($path, '/studio/job-status/')) {
            $this->finishPendingJobs();
        } elseif ($method === 'GET' && str_starts_with($path, '/studio/clip-status/')) {
            $this->finishPendingJobs(studioPolling: true);
        }
        $kernel = $this->app->make(Kernel::class);
        $response = $kernel->handle($request);
        $this->write($connection, $response);
        $kernel->terminate($request, $response);
    }

    private function write($connection, Response $response): void
    {
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();
        $output = 'HTTP/1.1 '.$response->getStatusCode().' '.(Response::$statusTexts[$response->getStatusCode()] ?? '')."\r\n";
        foreach ($response->headers->allPreserveCaseWithoutCookies() as $key => $values) {
            if (in_array(strtolower($key), ['content-length', 'transfer-encoding', 'connection'], true)) {
                continue;
            }
            foreach ($values as $value) {
                $output .= $key.': '.$value."\r\n";
            }
        }
        foreach ($response->headers->getCookies() as $cookie) {
            $output .= 'Set-Cookie: '.$cookie."\r\n";
        }
        $output .= 'Content-Length: '.strlen($content)."\r\nConnection: close\r\n\r\n".$content;
        $offset = 0;
        while ($offset < strlen($output)) {
            $written = @fwrite($connection, substr($output, $offset));
            if ($written === false || $written === 0) {
                break;
            } $offset += $written;
        }
    }
}
