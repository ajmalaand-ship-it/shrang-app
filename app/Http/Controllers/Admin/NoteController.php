<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminNote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class NoteController extends Controller
{
    public function index(): View
    {
        return view('pages.admin.notes.index', [
            'openNotes' => AdminNote::where('status', 'open')->latest('updated_at')->orderByDesc('id')->paginate(20, ['*'], 'open_page')->withQueryString(),
            'doneNotes' => AdminNote::where('status', 'done')->latest('updated_at')->orderByDesc('id')->paginate(20, ['*'], 'done_page')->withQueryString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        AdminNote::create($this->validatedNote($request) + ['status' => 'open']);

        return to_route('admin.notes.index')->with('success', 'Note added.');
    }

    public function edit(AdminNote $note): View
    {
        return view('pages.admin.notes.edit', compact('note'));
    }

    public function update(Request $request, AdminNote $note): RedirectResponse
    {
        $note->update($this->validatedNote($request));

        return to_route('admin.notes.index')->with('success', 'Note saved.');
    }

    public function status(Request $request, AdminNote $note): RedirectResponse
    {
        $note->update($request->validate(['status' => ['required', Rule::in(['open', 'done'])]]));

        return to_route('admin.notes.index')->with('success', 'Note status updated.');
    }

    public function destroy(AdminNote $note): RedirectResponse
    {
        $note->delete();

        return to_route('admin.notes.index')->with('success', 'Note deleted.');
    }

    private function validatedNote(Request $request): array
    {
        return $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
        ]);
    }
}
