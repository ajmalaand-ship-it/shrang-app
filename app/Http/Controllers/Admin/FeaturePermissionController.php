<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\FeaturePermissionCampaign;
use App\Jobs\SendFeaturePermissionEmail;
use Illuminate\Http\Request;

final class FeaturePermissionController extends Controller
{
    public function preview(FeaturePermissionCampaign $campaign)
    {
        $groups = $campaign->pending()->get()->groupBy(fn ($review) => $review->clip->user_id);
        $songs = $groups->first()?->map(fn ($review) => [
            'title' => $review->clip->display_title, 'keep' => null, 'stop' => null,
        ])->all() ?? [];

        return view('pages.admin.discover.permission-emails', [
            'recipients' => $groups->count(), 'songs' => $songs, 'deadline' => $campaign->deadline(),
        ]);
    }

    public function send(Request $request, FeaturePermissionCampaign $campaign)
    {
        $request->validate(['confirm_send' => ['accepted']]);
        $owners = $campaign->pending()->get()->pluck('clip.user_id')->unique();
        foreach ($owners as $ownerId) {
            SendFeaturePermissionEmail::dispatch($ownerId);
        }

        return redirect()->route('admin.discover.permission-emails')
            ->with('success', $owners->count().' feature-permission emails queued.');
    }
}
