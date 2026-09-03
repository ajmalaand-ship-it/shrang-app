<?php

namespace App\Http\Controllers\Creation;

use App\Http\Controllers\Controller;
use App\Services\AdminSettingsService;
use App\Services\CreditService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CreateController extends Controller
{
    public function index(Request $request, AdminSettingsService $settings, CreditService $credits): View
    {
        return view('pages.create.index', [
            'songCost' => $settings->creditCost('song'),
            'bedCost' => $settings->creditCost('bed'),
            'songSpendable' => $credits->spendableBalance($request->user()),
            'lyricsMax' => $settings->lyricsMaxChars(),
        ]);
    }
}
