<?php

namespace App\Http\Controllers;

use App\Services\PublicSongIndex;
use App\Services\StyleGuide;

final class StyleController extends Controller
{
    public function index()
    {
        return view('pages.styles', [
            'catalog' => StyleGuide::catalog(app()->getLocale()),
            'styleDescription' => __('styles.intro'),
        ]);
    }

    public function show(string $slug, PublicSongIndex $songs)
    {
        $locale = app()->getLocale();
        if ($locale === 'ps') {
            if ($slug === 'sufi-kalam') return redirect('/ps/styles', 301);
            $target = [
                'modern-ghazal'=>'ghazal', 'modern-tappa'=>'tappa',
                'folk-tappa'=>'tappa', 'modern-chaharpareh'=>'soft-pop', 'chaharpareh'=>'soft-pop',
                'badala'=>'rubab-tabla', 'charbeta'=>'attan', 'pashto-folk'=>'rubab-tabla',
                'folk'=>'rubab-tabla', 'recitation'=>'automatic', 'poem-reading'=>'automatic',
            ][$slug] ?? null;
            if ($target) {
                return redirect('/ps/styles/'.$target, 301);
            }
        }
        $option = StyleGuide::catalog($locale)[$slug] ?? abort(404);
        $language = config("interface.locales.$locale.song_default");
        $label = $option['label'];
        [$sound, $use, $tip] = __("styles/guides.$slug");
        $fields = compact('label', 'sound', 'use', 'tip');
        $paragraphs = array_map(fn ($i) => __("styles.body.$i", $fields), range(0, 2));
        $questions = [];
        foreach ([$sound, $use, $tip] as $i => $answer) {
            $questions[] = [
                '@type' => 'Question', 'name' => __("styles.questions.$i", $fields),
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer],
            ];
        }

        return view('pages.styles', [
            'label' => $label, 'paragraphs' => $paragraphs,
            'styleDescription' => $label.' · '.$sound.' '.$use,
            'faq' => ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $questions],
            'examples' => $songs->examples($language, $option['key']),
            'create' => ['lang' => $language, 'style' => $option['key'], 'mode' => 'song', 'fresh' => 1],
        ]);
    }
}
