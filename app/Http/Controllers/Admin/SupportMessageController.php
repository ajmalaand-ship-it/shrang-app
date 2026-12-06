<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class SupportMessageController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(array_keys(SupportMessage::STATUSES))]])['status'] ?? null;
        $messages = SupportMessage::when($status, fn ($query) => $query->where('status', $status))
            ->latest('created_at')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('pages.admin.support.index', compact('messages', 'status'));
    }

    public function show(SupportMessage $message): View
    {
        return view('pages.admin.support.show', compact('message'));
    }

    public function update(Request $request, SupportMessage $message): RedirectResponse
    {
        $input = $request->validate([
            'status' => ['required', Rule::in(array_keys(SupportMessage::STATUSES))],
            'admin_note' => ['nullable', 'string', 'max:5000'],
        ]);
        $message->update($input);

        return redirect()->route('admin.support.messages.show', $message)->with('success', 'Support message updated.');
    }
}
