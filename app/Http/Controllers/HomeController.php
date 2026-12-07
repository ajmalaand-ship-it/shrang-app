<?php

namespace App\Http\Controllers;

use App\Models\CreditPackage;
use App\Services\HomepageContent;
use App\Services\LanguageService;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(HomepageContent $content, LanguageService $languages): View
    {
        app()->setLocale('en');
        $songLanguages = $languages->generationLanguages();
        $order = array_flip(['ps', 'fa_af', 'ur', 'ar', 'hi', 'en']);
        $highlighted = array_intersect_key($songLanguages, $order);
        uksort($highlighted, fn ($a, $b) => $order[$a] <=> $order[$b]);
        $translations = [];
        foreach (config('homepage.translated_routes', []) as $code => $name) {
            if (Route::has($name)) {
                $label = $songLanguages[$code]['native'] ?? $code;
                $translations[strtolower(str_replace('_', '-', $code))] = [
                    'url' => route($name, absolute: false),
                    'message' => __('pages.home.suggestion_message', ['language' => $label]),
                ];
            }
        }

        return view('welcome', [
            ...$content->forPage(HomepageContent::WORLD),
            'worldHome' => true,
            'direction' => 'ltr',
            'isRtl' => false,
            'songLanguages' => $songLanguages,
            'highlightedLanguages' => $highlighted,
            'translatedHomepages' => $translations,
            'packages' => CreditPackage::where('is_active', true)->orderBy('sort_order')->get(),
        ]);
    }
}
