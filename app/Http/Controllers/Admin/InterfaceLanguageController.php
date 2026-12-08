<?php

namespace App\Http\Controllers\Admin;

use App\Services\InterfaceCatalogue;
use App\Services\InterfaceLinks;
use App\Services\LanguageService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final class InterfaceLanguageController
{
    public function index(LanguageService $languages)
    {
        $catalogue = fn (string $locale, string $group): array => is_file($path = lang_path("$locale/$group.php"))
            ? Arr::dot(require $path) : [];
        $coverage = [];
        foreach (config('interface.locales') as $code => $language) {
            $translated = $total = 0;
            foreach (['ui', 'pages', 'seo'] as $group) {
                $source = $catalogue('en', $group);
                $target = $catalogue($code, $group);
                $total += count($source);
                foreach ($source as $key => $text) {
                    $translated += isset($target[$key]) && ($code === 'en' || $target[$key] !== $text || InterfaceCatalogue::allowsIdentical($group, $key, $code));
                }
            }
            $coverage[$code] = intdiv(100 * $translated, $total);
        }

        return view('pages.admin.interface-languages', [
            'coverage' => $coverage, 'enabled' => $languages->interfaceLocales(),
        ]);
    }

    public function update(Request $request, string $code, LanguageService $languages)
    {
        abort_unless($code !== 'en' && array_key_exists($code, config('interface.locales')), 404);
        $input = $request->validate(['enabled' => 'required|boolean']);
        // Independent setting keys avoid concurrent edits to different languages overwriting one another.
        $languages->setInterfaceEnabled($code, (bool) $input['enabled'], $request->user()->id);

        return back();
    }

    public function preview(Request $request, string $code)
    {
        abort_unless(array_key_exists($code, config('interface.locales')), 404);
        $request->session()->put('interface_preview', $code);

        return redirect()->to(InterfaceLinks::route('home', locale: $code));
    }

    public function stop(Request $request)
    {
        $request->session()->forget('interface_preview');

        return redirect()->route('admin.interface-languages');
    }
}
