<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;

final class CoverExamplesController
{
    private function authorize(Request $request): void
    {
        $user = $request->user();
        abort_unless($user?->isAdmin() && $user->is_active && !$user->is_test && $user->email_verified_at
            && !$user->deletion_started_at, 403);
    }

    public function index(Request $request)
    {
        $this->authorize($request);
        $examples = [];
        foreach (range(0, 3) as $index) {
            $path = storage_path("app/cover-examples/restored/$index.txt");
            abort_unless(is_file($path),404);
            $examples[$index] = file_get_contents($path);
        }
        return response()->view('pages.admin.cover-examples', compact('examples'))
            ->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex');
    }

    public function image(Request $request, int $index)
    {
        $this->authorize($request);
        $path = storage_path("app/cover-examples/restored/$index.png");
        abort_unless(is_file($path),404);
        return response()->file($path,['Content-Type'=>mime_content_type($path),'X-Robots-Tag'=>'noindex',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'])->setPrivate();
    }
}
