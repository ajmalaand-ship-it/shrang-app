<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MediaDeliveryController extends Controller
{
    public function show(Request $request, string $path): BinaryFileResponse
    {
        $storageKey = $this->normalizedStorageKey($path);

        $asset = MediaAsset::query()
            ->with("clip:id,user_id,status,visibility")
            ->where("storage_disk", "public")
            ->where("storage_key", $storageKey)
            ->firstOrFail();

        $clip = $asset->clip;
        $isReadyPublic = $clip?->visibility === "public" && $clip->status === "ready";
        $isPrivateOwner = $clip?->visibility === "private"
            && $request->user()?->getAuthIdentifier() === $clip->user_id;

        abort_unless($isReadyPublic || $isPrivateOwner, 404);

        $disk = Storage::disk("public");
        abort_unless($disk->exists($storageKey), 404);

        return response()->file($disk->path($storageKey), [
            "Content-Type" => $asset->mime_type ?: "application/octet-stream",
            "X-Content-Type-Options" => "nosniff",
        ]);
    }

    private function normalizedStorageKey(string $path): string
    {
        $decoded = rawurldecode($path);

        abort_if(
            $decoded === ""
            || str_contains($decoded, "\0")
            || str_contains($decoded, "\\")
            || str_starts_with($decoded, "/"),
            404,
        );

        $segments = explode("/", $decoded);
        abort_if(
            in_array("", $segments, true)
            || in_array(".", $segments, true)
            || in_array("..", $segments, true),
            404,
        );

        return implode("/", $segments);
    }
}
