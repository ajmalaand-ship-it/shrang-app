<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

final class EnglishInterfaceCatalogueTest extends TestCase
{
    public function test_english_catalogue_contains_all_literal_translation_references(): void
    {
        $missing = [];

        foreach (['app', 'resources/views', 'routes', 'config'] as $directory) {
            foreach (File::allFiles(base_path($directory)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                preg_match_all(
                    '~(?:\b(?:__|trans|trans_choice)\(|@(?:lang|choice)\()\s*([\x27"])((?:ui|pages|seo)(?:\.[\w-]+)+)\1(?!\s*\.)~',
                    $file->getContents(),
                    $matches
                );
                foreach ($matches[2] as $key) {
                    if (! Lang::hasForLocale($key, 'en')) {
                        $missing[] = $key.' in '.$file->getRelativePathname();
                    }
                }
            }
        }

        self::assertSame([], array_values(array_unique($missing)));
        self::assertSame(Lang::get('ui.create_smart.have', [], 'en'), Lang::get('ui.create_smart.have', [], 'zz'));
    }
}
