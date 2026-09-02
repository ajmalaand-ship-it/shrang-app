<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditLogPresenter;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(AuditLogPresenter $presenter): View
    {
        $logs = AuditLog::with('actor')
            ->orderByDesc('created_at')
            ->paginate(50);
        $logs->getCollection()->each(fn (AuditLog $log) => $log->setAttribute('presentation', $presenter->present($log)));

        return view('pages.admin.audit-log.index', compact('logs'));
    }
}
