<?php

namespace App\Services\AI;

use App\Services\AdminSettingsService;
use App\Services\Pashto\SingingPipeline;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LyriaProvider implements AIProviderInterface
{
    private string $apiKey;

    public function __construct(private readonly AdminSettingsService $settings)
    {
        $this->apiKey = config('ai.gemini.api_key', '');
    }

    public function generateMusic(array $params): array
    {
        \App\Services\Pashto\SongPronunciation::requirePreparation($params);
        $mode = LyriaModeResolver::song($this->settings->get('lyria_song_mode'), (string) ($params['language'] ?? 'en'), $params['generation_mode'] ?? null);
        // Keep the original duration hint for unprepared full songs, independently of transport.
        $omitHint = in_array($mode['duration_seconds'], [30, 60], true) || ! empty($params['ghazal']) || ! empty($params['pashto_singing']);
        $prompt = ($params['prompt'] ?? '').($omitHint ? '' : $mode['hint']);
        $mode = LyriaModeResolver::songRoute($mode, $params['language'] ?? 'en', $params['pashto_skipped_for_language'] ?? false, $params['pashto_four'] ?? false);

        if (isset($params['song_retry_request'])) {
            $mode = $params['song_retry_request']['mode'];
            $prompt = $params['song_retry_request']['prompt'];
        }
        if (isset($params['record_song_request'])) {
            ($params['record_song_request'])($mode, $prompt);
        }

        return $this->callApi($mode['provider'], $mode['model'], $prompt, $mode['duration_seconds'], (string) ($params['generation_job_id'] ?? ''), 'song',
            (int) ($params['provider_retry_number'] ?? 1), $params['pashto_fallback'] ?? false, $mode["model"] === 'lyria-4' ? ($params['music_reference'] ?? null) : null);
    }

    public function laboratory(\App\Models\MusicLabSong $song, string $model, string $input): array
    {
        return $this->callApi('developer_interactions', $model, $input, $song->seconds, $song->id, 'song', 1);
    }

    public function generateBed(array $params): array
    {
        $mode = $this->resolveMode('lyria_bed_mode', 'dev_pro_180');
        $prompt = ($params['prompt'] ?? '').' Instrumental only, no vocals.'.$mode['hint'];

        return $this->callApi($mode['provider'], $mode['model'], $prompt, $mode['duration_seconds'], (string) ($params['generation_job_id'] ?? ''), 'bed', (int) ($params['provider_retry_number'] ?? 1));
    }

    /**
     * Maps an admin mode string to provider + model + prompt hint + duration.
     * Providers:
     *   developer          -> Developer API (generativelanguage), ?key=, generateContent
     *   vertex             -> Vertex :predict (lyria-002, English/instrumental, 30s)
     *   vertex_interactions-> Vertex /interactions (lyria-3-pro, multilingual + vocals, up to ~184s)
     */
    private function resolveMode(string $settingKey, string $default): array
    {
        return LyriaModeResolver::resolve($this->settings->get($settingKey), $default);
    }

    public function processLyrics(array $params): array
    {
        return ['status' => 'skipped', 'processed_lyrics' => $params['lyrics'] ?? '', 'provider' => $this->providerName()];
    }

    public function generateCover(array $params): array
    {
        return ['status' => 'skipped', 'provider' => $this->providerName()];
    }

    public function providerName(): string
    {
        return 'lyria';
    }

    /**
     * Routes to the correct provider implementation.
     */
    private function callApi(string $provider, string $model, string $prompt, int $durationSeconds, string $jobId, string $capability, int $retryNumber, bool $fallback = false, ?string $reference = null): array
    {
        // This also covers retries saved before Lyria 4 switched transport.
        if ($model === 'lyria-4' && $provider === 'developer') {
            $provider = 'developer_interactions';
        }
        $trace = $capability === 'song' ? ['generation_trace' => [
            'requested_model_id' => $model,
            'reported_model_identity' => null,
            'api_route' => match ($provider) {
                'vertex' => 'vertex_predict',
                'developer_interactions' => 'gemini_api_interactions',
                'vertex_interactions' => 'vertex_global_interactions',
                default => 'gemini_api_generate_content',
            },
            'duration_requested_seconds' => $durationSeconds,
            'duration_measured_seconds' => null,
            'final_prompt_sha256' => hash('sha256', $prompt),
        ]] : [];
        try {
            if ($jobId === '') {
                throw new \RuntimeException('Provider request identity is required.');
            }
            app(LyriaPricing::class)->quote($provider, $model, 1);
            $suffix = in_array($retryNumber, [2, 3], true) ? ':retry:'.$retryNumber : '';
            if ($capability === 'song' && $fallback) {
                $suffix = $model === SingingPipeline::MODEL ? ':fallback:3.5' : ':fallback:'.$model;
            }
            if ($reference !== null) $suffix .= ":instrumental";
            $key = hash('sha256', 'lyria:'.$capability.':'.$jobId.$suffix);
            $result = match ($provider) {
                'vertex' => $this->callVertex($model, $prompt, $durationSeconds, $key),
                'developer_interactions' => app(ProviderExposure::class)->invoke($key, $provider, $model, 1,
                    fn () => fn () => $this->singingInteraction($model, $prompt, $durationSeconds, reference: $reference)),
                'vertex_interactions' => $this->callVertexInteractions($model, $prompt, $durationSeconds, $key),
                default => $this->callDeveloper($model, $prompt, $durationSeconds, $key, $jobId),
            };

            if ($trace !== []) {
                $trace['generation_trace']['reported_model_identity'] = $result['reported_model_identity'] ?? null;
            }

            return [...$result, ...$trace, 'provider_exposure_key' => $key];
        } catch (\Exception $e) {
            $storage = $e instanceof \ErrorException
                && str_contains($e->getMessage(), 'Unable to create temporary file');
            $code = $e instanceof \Illuminate\Http\Client\ConnectionException
                && (str_contains($e->getMessage(), 'cURL error 28') || str_contains(strtolower($e->getMessage()), 'timed out'))
                ? 'timeout' : ($storage ? 'storage_error' : ($e instanceof \Illuminate\Http\Client\ConnectionException ? 'provider_network' : 'unexpected_error'));
            Log::error('LyriaProvider exception', [
                'error_code' => $code,
                'exception' => $e::class,
                'source' => basename($e->getFile()).':'.$e->getLine(),
            ]);

            return [...$trace, 'status' => 'error', 'error' => $code, 'exception_class' => $e::class, 'exception_source' => basename($e->getFile()).':'.$e->getLine(), 'provider' => $this->providerName(), 'provider_exposure_key' => $key ?? null, 'provider_request_blocked' => ! $storage && ! $e instanceof \Illuminate\Http\Client\ConnectionException];
        }
    }

    public function fixLine(string $id, string $previous, int $seconds, float $start, float $end, string $text, string $user): array
    {
        $prompt = sprintf('Edit only the section from %.2f to %.2f seconds. Sing this passage again, replacing only the vocal words within that interval. Match the original singer, melody, backing, tempo and timing. Keep everything else and the full duration unchanged. Sing exactly these words:', $start, $end)."\n".$text;
        return $this->editSong($id, $previous, $seconds, $prompt, $user);
    }

    public function editSong(string $id, string $previous, int $seconds, string $prompt, string $user, ?string $editJob = null): array
    {
        $model = 'lyria-4';
        $key = hash('sha256', 'line:'.$id);
        $before = hrtime(true);
        $result = app(ProviderExposure::class)->invoke($key, 'developer_interactions', $model, 1,
            fn () => fn () => $this->singingInteraction($model, $prompt, $seconds, $previous));
        return $this->recordEdit($result,$key,$seconds,$user,$editJob,$before);
    }

    public function editLines(string $job,string $previous,int $seconds,array $inputs,string $user): iterable
    {
        // Keep the same authorization, usage accounting and response parser per request.
        foreach (array_chunk($inputs,3,true) as $group) {
            $before=hrtime(true);
            $responses=Http::pool(function ($pool) use ($group,$job,$previous) {
                foreach ($group as $n=>$input) {
                    $key=hash('sha256',"line:$job-$n");
                    app(ProviderExposure::class)->invoke($key,'developer_interactions','lyria-4',1,
                        fn()=>fn()=>$this->sendInteraction($pool->as((string)$n),'lyria-4',$input,$previous,null));
                }
            },3);
            foreach ($group as $n=>$_) {
                $response=$responses[$n]??null;
                $result=$response instanceof \Illuminate\Http\Client\Response
                    ? $this->parseSinging($response,'lyria-4',$seconds,$previous,null)
                    : ['status'=>'error','error'=>'provider_unavailable'];
                unset($responses[$n]);
                yield $n=>$this->recordEdit($result,hash('sha256',"line:$job-$n"),$seconds,$user,$job,$before);
            }
        }
    }

    private function recordEdit(array $result,string $key,int $seconds,string $user,?string $editJob,int $before): array
    {
        $model='lyria-4';
        $ok = $result['status'] === 'done';
        app(AIUsageTracker::class)->track([
            'generation_job_id' => $editJob,
            ...(!$ok && $editJob ? ['error_code'=>$result['error_category']??'provider_unavailable'] : []),
            'user_id' => $user, 'provider' => 'lyria', 'model' => $model, 'capability' => 'song',
            'provider_exposure_key' => $key, 'status' => $ok ? 'success' : 'error',
            'latency_ms' => (int) ((hrtime(true) - $before) / 1e6), 'duration_seconds' => $seconds,
            'provider_cost_usd' => $ok ? app(LyriaPricing::class)->quote('developer_interactions', $model, 1)['micro_usd'] / 1000000 : null,
        ]);

        return $result;
    }

    private function singingInteraction(string $model, string $prompt, int $seconds, ?string $previous = null, ?string $reference = null): array
    {
        $response=$this->sendInteraction(Http::withOptions([]),$model,$prompt,$previous,$reference);
        $result=$this->parseSinging($response,$model,$seconds,$previous,$reference);
        if ($previous !== null) {
            $body=$response->json();
            $reply=['http'=>$response->status()];
            // Preserve provider evidence separately from public failure labels. No media, IDs or headers.
            foreach (['error.code','error.status','error.reason','error.message','status','reason','message',
                'promptFeedback.blockReason','promptFeedback.blockReasonMessage','block_reason','finish_reason',
                'candidates.0.finishReason','candidates.0.finishMessage'] as $path) {
                $value=data_get($body,$path);
                if (is_scalar($value) && $value!=='') $reply[$path]=$value;
            }
            foreach (['error.details.*.reason','error.details.*.message','error.details.*.violations.*.description',
                'steps.*.finish_reason','steps.*.error.message','steps.*.content.*.text'] as $path) {
                $values=array_values(array_filter((array)data_get($body,$path),'is_string'));
                if ($values) $reply[$path]=$values;
            }
            if (!is_array($body) && str_starts_with((string)$response->header('Content-Type'),'text/plain')) {
                $reply['message']=$response->body();
            }
            array_walk_recursive($reply,function (&$value) {
                if (is_string($value)) {
                    if ($this->apiKey!=='') $value=str_replace($this->apiKey,'[redacted]',$value);
                    $value=mb_substr($value,0,32768);
                }
            });
            if ($result['status']!=='done') {
                foreach (['promptFeedback.blockReason','block_reason','error.reason','error.details.0.reason','error.status','error.code'] as $path) {
                    if ($reason=\App\Services\JobFailureDetails::reason(data_get($body,$path))) {
                        $result['provider_block_reason']=$reason;
                        break;
                    }
                }
            }
            $result['studio_reply']=$reply;
            $result['http_status']=$response->status();
        }
        return $result;
    }

    private function sendInteraction($request,string $model,string $prompt,?string $previous,?string $reference)
    {
        $four = $model === 'lyria-4';
        return $request->withHeaders([
            'x-goog-api-key' => $this->apiKey, 'Api-Revision' => '2026-05-20',
        ])->connectTimeout(8)->timeout($four ? 300 : 240)->post('https://generativelanguage.googleapis.com/v1beta/interactions', [
            ...($previous ? ['previous_interaction_id' => $previous] : []),
            'model' => $model, 'input' => $reference === null ? $prompt : [
                ['type'=>'text','text'=>$prompt],
                ['type'=>'audio','mime_type'=>'audio/mpeg','data'=>$reference],
            ], ...($four ? ['store' => true] : []),
        ]);
    }

    private function parseSinging($response,string $model,int $seconds,?string $previous,?string $reference): array
    {
        $four=$model==='lyria-4';
        $body = $response->json();
        $blocked = data_get($body, 'error.code') ?: data_get($body, 'status');
        $audio = null;
        $texts = [];
        foreach (data_get($body, 'steps', []) as $step) {
            if ($four && ($step['type'] ?? 'model_output') !== 'model_output') {
                continue;
            }
            foreach ($step['content'] ?? [] as $part) {
                if (($part['type'] ?? '') === 'audio' && is_string($part['data'] ?? null) && $part['data'] !== '') {
                    $audio ??= $part['data'];
                }
                if (($part['type'] ?? '') === 'text' && is_string($part['text'] ?? null) && $part['text'] !== '') {
                    $texts[] = $part['text'];
                }
            }
        }
        $lyrics = $texts ? implode("\n", $texts) : null;
        if ($four && $audio !== null && base64_decode($audio, true) === false) {
            return ['status' => 'error', 'error_category' => 'invalid_audio_encoding', 'provider' => $this->providerName()];
        }
        if ($four && $previous && $response->successful() && $audio !== null
            && (!empty($body['error']) || ($body['status'] ?? 'completed') !== 'completed'
                || !is_string($body['id'] ?? null) || trim($body['id']) === '')) {
            return ['status'=>'error','error_category'=>'incomplete_edit','provider'=>$this->providerName()];
        }
        if ($response->successful() && $audio !== null) {
            if ($four) {
                // Keep editing state out of provider lyrics, responses and customer-facing clip data.
                return [
                    'status' => 'done', 'audio_data' => $audio, 'duration_seconds' => $seconds,
                    'provider' => $this->providerName(), 'reported_model_identity' => data_get($body, 'model'),
                    'lyria_edit' => \Illuminate\Support\Facades\Crypt::encrypt([
                        'id' => data_get($body, 'id'), 'plan' => $lyrics,
                    ]),
                ];
            }
            return [
                'status' => 'done', 'audio_data' => $audio, 'lyrics' => $lyrics, 'duration_seconds' => $seconds,
                'provider' => $this->providerName(), 'reported_model_identity' => data_get($body, 'model'),
            ];
        }

        if ($reference !== null && (in_array($response->status(),[400,413,415,422],true)
            || in_array($blocked,['prohibited_content','invalid_audio'],true))) {
            // Classify locally. Provider text can echo private input or identifiers.
            $detail = strtolower(implode(' ', array_filter([$blocked, data_get($body,'error.status'),
                data_get($body,'error.message'), data_get($body,'promptFeedback.blockReason')], 'is_string')));
            $reason = match (true) {
                (bool) preg_match('/copyright|recitation|protected music|rights holder/', $detail) => 'protected_music',
                (bool) preg_match('/vocals?|singing|human voice|speech|instrumental only/', $detail) => 'voice_found',
                (bool) preg_match('/safety|prohibited|content.block|policy/', $detail) => 'blocked',
                in_array($response->status(), [413,415], true), (bool) preg_match('/invalid.audio|mime|format|duration|too (long|short|large)|sample rate/', $detail) => 'format_rejected',
                default => 'unspecified',
            };
            return ['status'=>'error','error'=>'reference_refused','http_status'=>$response->status(),
                'reference_reason'=>$reason,'provider'=>$this->providerName()];
        }
        $code = match (true) {
            is_string($blocked) && preg_match('/recitation|copyright/i', $blocked) => 'copyright',
            is_string($blocked) && preg_match('/safety|prohibited|content_blocked/i', $blocked) => 'provider_rejected',
            $response->status() === 429 => 'provider_rate_limited',
            in_array($response->status(), [401, 403], true) => 'provider_credentials_unavailable',
            ! $response->successful() => 'provider_unavailable',
            default => 'no_audio',
        };

        return ['status' => 'error', 'error' => $code, 'error_category' => $code,
            'http_status' => $response->status(), 'lyrics' => $four ? null : $lyrics, 'provider' => $this->providerName(),
            ...($previous && in_array($response->status(), [400,404,410,422], true)
                && preg_match('/(?:previous[_ ]interaction|interaction[_ ](?:not[_ ]found|expired|invalid|incompatible)|(?:expired|invalid|incompatible) interaction)/i',
                    implode(' ',array_filter([$blocked,data_get($body,'error.status'),data_get($body,'error.message')],'is_string')))
                ? ['interaction_rejected'=>true] : []),
            'diagnostic_fields' => LyriaFailureDiagnostics::fields($body, $response->status()),
            'provider_block_reason' => is_string($blocked) && strtoupper($blocked) === 'RECITATION' ? 'RECITATION' : null];
    }

    private function callDeveloper(string $model, string $prompt, int $durationSeconds, string $key, string $jobId): array
    {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$this->apiKey}";

        $payload = [
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => ['responseModalities' => ['AUDIO']],
        ];

        $headers = ['Content-Type' => 'application/json'];
        $started = hrtime(true);
        $response = app(ProviderExposure::class)->invoke($key, 'developer', $model, (int) ($payload['generationConfig']['candidateCount'] ?? 1),
            fn () => fn () => Http::withHeaders($headers)->timeout(120)->post($url, $payload));

        if ($response->successful()) {
            $data = $response->json();
            $data = is_array($data) ? $data : [];
            $result = null;
            try {
                $result = [...$this->parseDeveloperResponse($data, $durationSeconds), 'reported_model_identity' => $data['modelVersion'] ?? null];
                if ($result['status'] !== 'done') {
                    $result['diagnostic_fields'] = LyriaFailureDiagnostics::fields($data, $response->status());
                }

                return $result;
            } finally {
                if (($result['status'] ?? null) !== 'done') {
                    LyriaFailureDiagnostics::record($data, $model, $jobId, $response->status(), $started);
                }
            }
        }

        LyriaFailureDiagnostics::record($response->json(), $model, $jobId, $response->status(), $started);

        Log::error('LyriaProvider developer error', ['status' => $response->status()]);

        return ['diagnostic_fields' => LyriaFailureDiagnostics::fields($response->json(), $response->status()), 'status' => 'error', 'error' => 'AI generation is temporarily unavailable. Please try again later.', 'http_status' => $response->status(), 'retryable' => false, 'error_category' => $response->status() === 429 ? 'provider_rate_limited' : 'provider_unavailable', 'provider' => $this->providerName()];
    }

    /**
     * Vertex AI :predict (lyria-002) — Service Account Bearer token.
     * English-only, instrumental, ~30s. Kept as a scalable test mode.
     */
    private function callVertex(string $model, string $prompt, int $durationSeconds, string $key): array
    {
        $project = config('ai.vertex.project');
        $region = config('ai.vertex.region', 'us-central1');
        $token = $this->vertexToken();

        $url = "https://{$region}-aiplatform.googleapis.com/v1/projects/{$project}/locations/{$region}/publishers/google/models/{$model}:predict";

        $payload = [
            'instances' => [['prompt' => $prompt]],
            'parameters' => ['sample_count' => 1],
        ];

        $response = app(ProviderExposure::class)->invoke($key, 'vertex', $model, count($payload['instances']) * $payload['parameters']['sample_count'],
            fn () => fn () => Http::withHeaders(['Authorization' => "Bearer {$token}", 'Content-Type' => 'application/json'])->timeout(120)->post($url, $payload));

        Log::info('LyriaProvider vertex response', ['status' => $response->status()]);

        if ($response->successful()) {
            $data = $response->json();

            return [...$this->parseVertexResponse($data, $durationSeconds), 'reported_model_identity' => $data['modelVersion'] ?? $data['model'] ?? null];
        }

        Log::error('LyriaProvider vertex error', ['status' => $response->status()]);

        return ['status' => 'error', 'error' => 'Vertex music request failed.', 'http_status' => $response->status(), 'provider' => $this->providerName()];
    }

    /**
     * Vertex AI /interactions (lyria-3-pro-preview) — Service Account Bearer token.
     * Multilingual (incl. Pashto/Dari) + vocals + structured songs up to ~184s.
     * Location is always "global" for this preview model. Generation takes 60-90s.
     * NOTE: model is in public preview ("not for production use" per Google's card).
     */
    private function callVertexInteractions(string $model, string $prompt, int $durationSeconds, string $key): array
    {
        $project = config('ai.vertex.project');
        $token = $this->vertexToken();

        $url = "https://aiplatform.googleapis.com/v1beta1/projects/{$project}/locations/global/interactions";

        $payload = [
            'model' => $model,
            'input' => [['type' => 'text', 'text' => $prompt]],
        ];

        $response = app(ProviderExposure::class)->invoke($key, 'vertex_interactions', $model, 1,
            fn () => fn () => Http::withHeaders(['Authorization' => "Bearer {$token}", 'Content-Type' => 'application/json'])->timeout(180)->post($url, $payload));

        // Do NOT log the full body — it contains multi-MB base64 audio.
        Log::info('LyriaProvider vertex interactions response', ['status' => $response->status()]);

        if ($response->successful()) {
            $data = $response->json();

            return [...$this->parseInteractionsResponse($data, $durationSeconds), 'reported_model_identity' => $data['model_version'] ?? $data['modelVersion'] ?? $data['model'] ?? null];
        }

        Log::error('LyriaProvider vertex interactions error', ['status' => $response->status()]);

        return ['status' => 'error', 'error' => 'Vertex music interaction failed.', 'http_status' => $response->status(), 'provider' => $this->providerName()];
    }

    /**
     * Fetches a Service Account OAuth Bearer token for Vertex.
     */
    private function vertexToken(): string
    {
        $keyPath = config('ai.vertex.key_path');
        $jsonKey = json_decode(file_get_contents($keyPath), true);
        $credentials = new ServiceAccountCredentials(['https://www.googleapis.com/auth/cloud-platform'], $jsonKey);

        return $credentials->fetchAuthToken()['access_token'];
    }

    /**
     * Parses the Developer API generateContent response.
     */
    private function parseDeveloperResponse(array $data, int $durationSeconds): array
    {
        $audioData = null;
        $lyrics = null;

        $texts = [];
        $parts = $data['candidates'][0]['content']['parts'] ?? [];
        foreach (is_array($parts) ? $parts : [] as $part) {
            if (isset($part['inlineData']['data'])) {
                $audioData = $part['inlineData']['data'];
            }
            if (isset($part['inline_data']['data'])) {
                $audioData = $part['inline_data']['data'];
            }
            if (is_string($part['text'] ?? null) && $part['text'] !== '') {
                $texts[] = $part['text'];
            }
        }

        $lyrics = $texts ? implode("\n", $texts) : null;

        if ($audioData !== null && (! is_string($audioData) || $audioData === '' || base64_decode($audioData, true) === false)) {
            return ['status' => 'error', 'error' => 'Provider returned invalid audio encoding.', 'error_category' => 'invalid_audio_encoding', 'lyrics' => $lyrics, 'retryable' => false, 'provider' => $this->providerName()];
        }

        if ($audioData === null) {
            $block = $data['promptFeedback']['blockReason'] ?? null;
            $finish = $data['candidates'][0]['finishReason'] ?? null;
            $finishMessage = $data['candidates'][0]['finishMessage'] ?? null;
            $blockReason = is_string($block) ? strtoupper($block) : '';
            $finishReason = is_string($finish) ? strtoupper($finish) : '';
            $reason = $blockReason !== '' ? $blockReason : $finishReason;
            $category = match ($reason) {
                'PROHIBITED_CONTENT' => 'prohibited_content', 'SAFETY' => 'safety', 'BLOCKLIST' => 'blocklist',
                'RECITATION' => 'copyright',
                default => is_string($finishMessage) && preg_match('/copyright|recitation/i', $finishMessage)
                    ? 'copyright' : ($reason === 'OTHER' ? 'other' : 'no_audio'),
            };
            Log::warning('LyriaProvider developer: no audio', ['category' => $category]);

            return ['status' => 'error', 'error' => "Provider returned no audio ({$category}).", 'error_category' => $category, 'lyrics' => $lyrics, 'provider_block_reason' => $blockReason ?: null, 'provider_finish_reason' => $finishReason ?: null, 'retryable' => false, 'provider' => $this->providerName()];
        }

        return ['status' => 'done', 'audio_data' => $audioData, 'lyrics' => $lyrics, 'duration_seconds' => $durationSeconds, 'provider' => $this->providerName()];
    }

    /**
     * Parses the Vertex :predict response (lyria-002).
     */
    private function parseVertexResponse(array $data, int $durationSeconds): array
    {
        $prediction = $data['predictions'][0] ?? [];
        $audioData = $prediction['audioContent'] ?? $prediction['bytesBase64Encoded'] ?? null;

        if ($audioData === null) {
            Log::warning('LyriaProvider: no audio in vertex response', ['category' => 'no_audio']);

            return ['status' => 'error', 'error' => 'No audio returned from Vertex Lyria.', 'provider' => $this->providerName()];
        }

        return ['status' => 'done', 'audio_data' => $audioData, 'lyrics' => null, 'duration_seconds' => $durationSeconds, 'provider' => $this->providerName()];
    }

    /**
     * Parses the Vertex /interactions response (lyria-3-pro-preview).
     * outputs[] contains text item(s) (lyrics + description) and one audio item
     * (type=audio, mime_type=audio/mpeg, data=base64 MP3).
     */
    private function parseInteractionsResponse(array $data, int $durationSeconds): array
    {
        $audioData = null;
        $texts = [];

        foreach (($data['outputs'] ?? []) as $output) {
            $type = $output['type'] ?? '';
            if ($type === 'audio' && isset($output['data'])) {
                $audioData = $output['data'];
            }
            if ($type === 'text' && is_string($output['text'] ?? null) && $output['text'] !== '') {
                $texts[] = $output['text'];
            }
        }

        $lyrics = $texts ? implode("\n", $texts) : null;
        if ($audioData === null) {
            Log::warning('LyriaProvider: no audio in interactions response', ['category' => 'no_audio']);

            return ['status' => 'error', 'error' => 'No audio returned from Vertex Lyria 3.', 'lyrics' => $lyrics, 'provider' => $this->providerName()];
        }

        return ['status' => 'done', 'audio_data' => $audioData, 'lyrics' => $lyrics, 'duration_seconds' => $durationSeconds, 'provider' => $this->providerName()];
    }
}
