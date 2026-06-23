<?php
namespace App\Http\Controllers\Creation;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
class UploadController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        // Audio upload is not yet available. Prevent the unfinished endpoint
        // from returning raw JSON to users; redirect back with a notice.
        return redirect()->route("create")->with("success", __("ui.create.upload_soon_notice"));
    }
}
