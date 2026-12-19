<?php

namespace App\Http\Controllers;

use App\Models\CreditPackage;
use App\Services\HomepageContent;
use App\Services\LanguageService;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(HomepageContent $content, LanguageService $languages): View
    {
        $songLanguages = $languages->generationLanguages();
        $order = array_flip(['ps', 'fa_af', 'ur', 'ar', 'hi', 'en']);
        $highlighted = array_intersect_key($songLanguages, $order);
        uksort($highlighted, fn ($a, $b) => $order[$a] <=> $order[$b]);

        return view('welcome', [
            ...$content->forPage(config('interface.locales.'.app()->getLocale().'.song_default', 'en')),
            'latestSongs' => app(\App\Services\PublicSongIndex::class)->links(config('interface.locales.'.app()->getLocale().'.song_default', 'en')),
            'isHomepage' => true,
            'songLanguages' => $songLanguages,
            'highlightedLanguages' => $highlighted,
            'packages' => CreditPackage::where('is_active', true)->orderBy('sort_order')->get(),
        ]);
    }
}
