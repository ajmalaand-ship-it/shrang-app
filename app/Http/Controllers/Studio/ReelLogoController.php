<?php

namespace App\Http\Controllers\Studio;

use App\Rules\SafeMediaFilename;
use App\Services\AccountWriteGuard;
use App\Services\Reels\ReelLogo;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class ReelLogoController
{
    public function show(Request $request): Response
    {
        $owner = $request->user();
        abort_unless($owner->hasPaidAccess() && ! $owner->deletion_started_at, 403);
        $png = ReelLogo::read($owner->id);
        abort_unless($png, 404);

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Cross-Origin-Resource-Policy' => 'same-origin']);
    }

    public function update(Request $request): Response
    {
        $id = $request->user()->id;
        $png = null;
        if (! $request->isMethod('delete')) {
            abort_unless($request->user()->hasPaidAccess(), 403);
            $request->validate(['logo' => ['bail', 'required', 'file', 'max:5120',
                new SafeMediaFilename(['png', 'jpg', 'jpeg', 'webp']), 'mimes:png,jpg,jpeg,webp']]);
            $png = ReelLogo::normalize($request->file('logo'));
        }

        DB::transaction(function () use ($id, $png): void {
            $owner = AccountWriteGuard::lock($id);
            abort_if($png !== null && ! $owner->hasPaidAccess(), 403);
            ReelLogo::replace($id, $png);
        });

        return response()->noContent();
    }
}
