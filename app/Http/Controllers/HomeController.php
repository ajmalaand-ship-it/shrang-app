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
        $ownLanguage = LanguageService::interfaceProfile()['song_default'] ?? 'en';
        $heroFirst = [];
        foreach ([$ownLanguage, 'en'] as $code) {
            if (isset($songLanguages[$code])) {
                $heroFirst[$code] = $songLanguages[$code];
            }
        }
        $heroLanguages = array_slice($heroFirst + $highlighted, 0, count($highlighted), true);

        return view('welcome', [
            ...$content->forPage(HomepageContent::WORLD),
            'worldHome' => true,
            'songLanguages' => $songLanguages,
            'highlightedLanguages' => $highlighted,
            'heroLanguages' => $heroLanguages,
            'packages' => CreditPackage::where('is_active', true)->orderBy('sort_order')->get(),
        ]);
    }
}
