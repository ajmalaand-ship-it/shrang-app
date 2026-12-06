<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\FileExpiryPreview;
use App\Services\FileRetention;
use Illuminate\Http\Request;

final class FileExpiryController extends Controller
{
    public function update(Request $request, FileRetention $retention)
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'keep_days' => ['required', 'integer', 'min:2', 'max:3650'],
            'reminder_days' => ['required', 'integer', 'min:1', 'lt:keep_days'],
        ]);
        $retention->save($data, (string) $request->user()->id);

        return redirect()->route('admin.settings.index')->with('success', 'File expiry settings saved.');
    }

    public function preview(Request $request, FileExpiryPreview $preview)
    {
        $today = $request->boolean('today');
        try {
            return view('pages.admin.settings.file-expiry-preview', ['report' => $preview->report($today), 'today' => $today]);
        } catch (\Throwable) {
            return redirect()->route('admin.settings.index')->with('file_expiry_error', 'The media inventory could not be read. Check storage availability.');
        }
    }

    public function resume(FileRetention $retention)
    {
        $state = $retention->state();
        $retention->saveState(array_replace($state, ['stopped' => false, 'consecutive_errors' => 0]));

        return redirect()->route('admin.settings.index')->with('success', 'File expiry processing resumed for the next scheduled run.');
    }
}
