<?php

namespace Tests\Feature\Auth;

use App\Models\AdminSetting;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\EmailVerificationPolicy;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class EmailVerificationAccessBoundaryTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rebuildIsolatedMediaSchema();
        (require database_path('migrations/2026_05_24_133600_create_credit_reservations_table.php'))->up();
        $this->useIsolatedMediaDisks();
    }

    public function test_master_off_preserves_unverified_owner_media_and_api_access(): void
    {
        [$owner, $clip, $asset, $job] = $this->createPrivateResources(unverified: true, suffix: 'master-off');

        $this->actingAs($owner)->get($this->deliveryPath($asset))->assertOk();
        $this->actingAs($owner)->getJson(route('api.clips.status', $clip))->assertOk();
        $this->actingAs($owner)->getJson(route('api.jobs.status', $job))->assertOk();
        $this->actingAs($owner)->getJson(route('api.download', $asset))->assertOk();
    }

    public function test_master_on_allows_verified_owner_media_and_api_access(): void
    {
        $this->enableVerificationRestriction();
        [$owner, $clip, $asset, $job] = $this->createPrivateResources(unverified: false, suffix: 'verified');

        $this->actingAs($owner)->get($this->deliveryPath($asset))->assertOk();
        $this->actingAs($owner)->getJson(route('api.clips.status', $clip))->assertOk();
        $this->actingAs($owner)->getJson(route('api.jobs.status', $job))->assertOk();
        $this->actingAs($owner)->getJson(route('api.download', $asset))->assertOk();
    }

    public function test_master_on_blocks_unverified_private_media_with_verification_redirect(): void
    {
        $this->enableVerificationRestriction();
        [$owner, , $asset] = $this->createPrivateResources(unverified: true, suffix: 'unverified-media');

        $this->actingAs($owner)->get($this->deliveryPath($asset))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_master_on_blocks_unverified_authenticated_apis_with_json_forbidden(): void
    {
        $this->enableVerificationRestriction();
        [$owner, $clip, $asset, $job] = $this->createPrivateResources(unverified: true, suffix: 'unverified-api');

        foreach ([
            route('api.clips.status', $clip),
            route('api.jobs.status', $job),
            route('api.download', $asset),
        ] as $url) {
            $this->actingAs($owner)->getJson($url)
                ->assertForbidden()
                ->assertJsonPath('code', 'email_verification_required')
                ->assertJsonMissingPath('url');
        }
    }

    public function test_master_on_preserves_private_ownership_and_guest_authentication(): void
    {
        $this->enableVerificationRestriction();
        [, $clip, $asset, $job] = $this->createPrivateResources(unverified: false, suffix: 'authorization');
        $otherVerified = User::factory()->create();

        $this->actingAs($otherVerified)->get($this->deliveryPath($asset))->assertNotFound();
        $this->actingAs($otherVerified)->getJson(route('api.clips.status', $clip))->assertForbidden();
        $this->actingAs($otherVerified)->getJson(route('api.jobs.status', $job))->assertNotFound();
        $this->actingAs($otherVerified)->getJson(route('api.download', $asset))->assertForbidden();

        auth()->logout();
        $this->get($this->deliveryPath($asset))->assertNotFound();
        $this->getJson(route('api.clips.status', $clip))->assertUnauthorized();
        $this->getJson(route('api.jobs.status', $job))->assertUnauthorized();
        $this->getJson(route('api.download', $asset))->assertUnauthorized();
    }

    public function test_master_on_preserves_public_media_for_guest_and_unverified_user(): void
    {
        $this->enableVerificationRestriction();
        $owner = User::factory()->create();
        $clip = $this->createClip($owner, 'public', 'public-master-on');
        $this->placeOnDiscover($clip);
        $asset = $this->createAsset($owner, $clip, 'public-master-on');
        $unverified = User::factory()->unverified()->create();

        $this->get($this->deliveryPath($asset))->assertOk();
        $this->actingAs($unverified)->get($this->deliveryPath($asset))->assertOk();
    }

    private function createPrivateResources(bool $unverified, string $suffix): array
    {
        $factory = User::factory();
        $owner = ($unverified ? $factory->unverified() : $factory)->create();
        $clip = $this->createClip($owner, 'private', $suffix);
        $asset = $this->createAsset($owner, $clip, $suffix);
        $job = GenerationJob::create([
            'user_id' => $owner->id,
            'clip_id' => $clip->id,
            'job_class' => 'SyntheticStatusJob',
            'status' => 'running',
            'progress_pct' => 25,
        ]);

        return [$owner, $clip, $asset, $job];
    }

    private function createClip(User $owner, string $visibility, string $suffix): Clip
    {
        return Clip::create([
            'user_id' => $owner->id,
            'title' => 'Synthetic verification boundary clip',
            'status' => 'ready',
            'visibility' => $visibility,
            'slug' => 'verification-boundary-'.$suffix,
            'allow_download' => true,
        ]);
    }

    private function createAsset(User $owner, Clip $clip, string $suffix): MediaAsset
    {
        $disk = $clip->visibility === 'public' ? 'public' : 'media_private';
        $storageKey = 'audio/'.$suffix.'.mp3';
        Storage::disk($disk)->put($storageKey, 'synthetic-media-bytes');

        return MediaAsset::create([
            'clip_id' => $clip->id,
            'user_id' => $owner->id,
            'type' => 'song_audio',
            'storage_disk' => $disk,
            'storage_key' => $storageKey,
            'cdn_url' => '/storage/'.$storageKey,
            'mime_type' => 'audio/mpeg',
            'file_size_bytes' => 21,
            'is_primary' => true,
            'is_temp' => false,
            'lifecycle_status' => 'ready',
        ]);
    }

    private function deliveryPath(MediaAsset $asset): string
    {
        return '/storage/'.$asset->storage_key;
    }

    private function enableVerificationRestriction(): void
    {
        foreach ([EmailVerificationPolicy::MASTER, EmailVerificationPolicy::RESTRICT] as $key) {
            AdminSetting::create([
                'key' => $key,
                'value' => '1',
                'cast' => 'bool',
                'group' => 'verification',
                'label' => $key,
            ]);
            cache()->forget("admin_setting:{$key}");
        }
    }
}
