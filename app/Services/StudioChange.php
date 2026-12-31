<?php

namespace App\Services;

use App\Models\{Clip, GenerationJob, MediaAsset};
use Illuminate\Support\Facades\{Crypt, DB};

final class StudioChange
{
    public static function enabled(Clip $clip): bool
    {
        return auth()->user()?->isAdmin() && auth()->id() === $clip->user_id
            && !$clip->isNarration() && $clip->status === 'ready'
            && empty($clip->ai_metadata['studio_draft'])
            && $clip->mediaAssets()->where('type','song_audio')->where('is_primary',true)->where('lifecycle_status','ready')->exists();
    }

    public static function active(Clip $clip, bool $lock = false): ?GenerationJob
    {
        if (!self::enabled($clip)) return null;
        return GenerationJob::where('user_id',$clip->user_id)
            ->where('request_metadata->studio_change->source',$clip->id)
            ->whereNull('request_metadata->studio_change->choice')
            ->whereIn('status',['pending','running','done'])
            ->when($lock, fn ($q) => $q->lockForUpdate())->latest()->first();
    }

    public static function destination(GenerationJob $job): string
    {
        $change = $job->request_metadata['studio_change'] ?? null;
        if ($change && isset($change['choice'])) return route('studio.show',$change['source']);
        return route($change && $job->status === 'done' ? 'studio.change' : 'progress.show',$job);
    }

    public static function attach(GenerationJob $job, Clip $clip, string $action, array $lines = [], ?string $detail = null): void
    {
        $old = $action === 'cover'
            ? $clip->mediaAssets()->where('type','cover_image')->where('is_primary',true)->where('lifecycle_status','ready')->value('id')
            : SongTakes::primary($clip)->id;
        $job->update(['request_metadata'=>[...($job->request_metadata ?? []),
            'studio_change'=>['source'=>$clip->id,'old'=>$old,'action'=>$action,'lines'=>$lines,
                ...($detail ? ['draft'=>Crypt::encryptString($detail)] : [])]]]);
    }

    public static function failure(GenerationJob $job): string
    {
        $metadata = $job->request_metadata;
        if ($problem=$metadata['studio_problem']??null) {
            $action=$metadata['studio_change']['action']??'';
            if ($action!=='fix' && in_array($problem,['refused','failed'],true)) {
                $label=match ($action) {
                    'passage','beginning','break','chorus','ending'=>__('changes.part'),
                    'style'=>__('changes.music'),
                    'isolate','prepend','extend_ending'=>__('preview.'.$action),
                    default=>in_array($action,['add','remove','swap','instrumental','vocals','lines','omitted'],true) ? __('changes.'.$action) : '',
                };
                $code=$metadata['failure']['error_code']??null;
                $reason=match(true) {
                    $code==='known_work'=>__('preview.music_match'),
                    $code==='rate_limited'=>__('ui.errors.error_provider_rate_limited'),
                    in_array('SAFETY',JobFailureDetails::fields($job),true)=>__('preview.safety_block'),
                    $problem==='refused'=>__('preview.declined'),
                    default=>__('studio_change.failed'),
                };
                return $label==='' ? $reason : $label.' · '.$reason;
            }
            if ($problem==='length') return __('preview.length_error');
            return __(in_array($problem,['refused','failed','incompatible'],true) ? 'studio_change.'.$problem : 'preview.'.$problem);
        }
        if (($metadata['studio_change']['action'] ?? '') === 'fix') {
            if (!empty($metadata['studio_change']['skipped'])) {
                $messages=[];
                foreach ($metadata['studio_change']['skipped'] as $line=>$why) {
                    $messages[]=($why==='unchanged' ? $line.' · '.__('changes.unchanged') : __('changes.cannot',['line'=>$line])).($why==='place'?' '.__('changes.mark'):'');
                }
                return implode(' ',$messages);
            }
            if ($job->error_message === 'incompatible_interaction') return __('studio_change.incompatible');
            if ($job->error_message === 'alignment_failed' && empty($metadata['native_lyrics'])) {
                return __('studio_change.unheard');
            }
        }
        return ($metadata['studio_change']['action'] ?? '') === 'fix'
            && ($metadata['failure']['block_reason'] ?? '') === 'PROHIBITED_CONTENT'
            ? __('studio_change.refused') : __('studio_change.failed');
    }

    public static function both(string $action): bool
    {
        return in_array($action,['instrumental','vocals','isolate','another'],true);
    }

    public static function pair(GenerationJob $job, Clip $clip): array
    {
        $data = $job->request_metadata['studio_change'];
        $cover = $data['action'] === 'cover';
        $assets = MediaAsset::where('user_id',$clip->user_id)
            ->where('type',$cover ? 'cover_image' : 'song_audio')->whereIn('lifecycle_status',$cover ? ['ready','retired'] : ['ready']);
        $old = (clone $assets)->where('clip_id',$clip->id)->where('is_primary',true)->first();
        abort_unless($old?->id === $data['old'],409);
        $new = $assets->where('clip_id',$job->clip_id)->where('generation_job_id',$job->id)->firstOrFail();
        return [$old,$new];
    }

    public static function choose(GenerationJob $job, Clip $clip, string $choice): void
    {
        DB::transaction(function () use ($job,$clip,$choice) {
            AccountWriteGuard::lock($clip->user_id);
            $clip = Clip::whereKey($clip->id)->lockForUpdate()->firstOrFail();
            $job = GenerationJob::whereKey($job->id)->lockForUpdate()->firstOrFail();
            $data = $job->request_metadata['studio_change'];
            if (isset($data['choice'])) return;
            abort_unless($job->status === 'done' && $clip->moderation_status === 'active' && !$clip->filesUnavailable(),409);
            [$old,$new] = self::pair($job,$clip);
            $action = $data['action'];
            abort_if($choice === 'both' && !self::both($action),422);
            if (!empty($job->request_metadata['studio_preview']) && self::both($action)) {
                if ($choice==='old') {
                    // Leave the private draft out of the library. Do not attach it to the accepted takes.
                    $job->update(['request_metadata'=>[...$job->request_metadata,'studio_change'=>[...$data,'choice'=>'old','new'=>$new->id]]]);
                    return;
                }
                $choice='both';
            }
            if (in_array($action,StudioPreview::CUTS,true)) {
                if ($choice==='new') self::activate($clip,$old,$new);
            } elseif ($action === 'cover') {
                $service = app(CoverSelectionService::class);
                $choice === 'new' ? $service->use($clip,$new) : $service->keep($clip,$new);
            } elseif ($choice === 'both') {
                $child = $job->clip;
                $meta = $child->ai_metadata;
                unset($meta['studio_draft']);
                $child->update(['ai_metadata'=>$meta]);
            } else {
                if ($action === 'fix') {
                    $new->update(['generation_job_id'=>$old->generation_job_id]);
                } else {
                    $child = $job->clip;
                    $snapshot = SongTakes::snapshot($child,$new,$job);
                    if (!empty($snapshot['joined'])) {
                        $mix=$snapshot['composition'];
                        foreach ([$mix['origin'],$mix['archive'][0]] as $material) {
                            $part=LineJoin::asset($child,$material);
                            abort_unless(!empty($part->metadata['line_material']),409);
                            $part->update(['clip_id'=>$clip->id]);
                        }
                    }
                    $new->update(['clip_id'=>$clip->id,'is_primary'=>false,'metadata'=>[
                        ...($new->metadata ?? []),'take'=>Crypt::encrypt($snapshot),'version_language'=>$child->language,
                        'version_settings'=>self::settings($child)]]);
                    $job->clip_id = $clip->id;
                }
                if ($choice === 'new') self::activate($clip,$old,$new);
            }
            $job->update(['request_metadata'=>[...$job->request_metadata,'studio_change'=>[...$data,'choice'=>$choice,'new'=>$new->id]]]);
        });
    }

    private static function settings(Clip $clip): array
    {
        return array_intersect_key($clip->ai_metadata ?? [],array_flip(['owner_seconds','owner_pronounce','open_order_known']));
    }

    public static function activate(Clip $clip, MediaAsset $old, MediaAsset $new): void
    {
        abort_unless($new->clip_id === $clip->id && !$new->is_primary && isset($new->metadata['take'])
            && is_file(app(MediaStorageService::class)->path($new)),409);
        $previous = !empty($old->metadata['unlinked_original']) ? decrypt($old->metadata['take'])
            : SongTakes::snapshot($clip,$old,$clip->generationJobs()->findOrFail($old->generation_job_id));
        $next = Crypt::decrypt($new->metadata['take']);
        $old->update(['is_primary'=>false,'metadata'=>[...($old->metadata ?? []),'take'=>Crypt::encrypt($previous),
            'version_language'=>$clip->language,'version_settings'=>self::settings($clip)]]);
        $new->update(['is_primary'=>true]);
        $meta = $clip->ai_metadata ?? [];
        unset($meta['reel_lyric_timing_v1'],$meta['sing_timing']);
        if (isset($new->metadata['version_settings'])) {
            unset($meta['owner_pronounce'],$meta['owner_seconds'],$meta['open_order_known']);
            $meta = [...$meta,...$new->metadata['version_settings']];
        }
        if (($next['unconfirmed'] ?? false) || ($next['words'] === '' && ($meta['open_order_known'] ?? null) === false)) {
            unset($meta['kept_words']);
            $meta['open_order_known'] = false;
            $meta['shortened_song'] = ['lyrics'=>$next['words'] ?: $next['poem']];
        } else {
            $meta['kept_words'] = $next['words'];
            $meta['shortened_song'] = ['lyrics'=>$next['words']];
        }
        // Untitled songs display the first lyric as their name. Keep it across edits.
        if (empty($clip->title) && $clip->lyrics_input !== $next['poem']) {
            $clip->title = $clip->display_title;
        }
        $clip->update(['language'=>$new->metadata['version_language'] ?? $clip->language,
            'lyrics_input'=>$next['poem'],'ai_metadata'=>$meta]);
    }
}
