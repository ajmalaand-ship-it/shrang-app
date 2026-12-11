<?php

use App\Services\Pashto\WordDictionary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const DATA = __DIR__.'/../data/kabuli-dari-suggestions.tsv';

    public function up(): void
    {
        $now = now();
        $rows = [];
        $existing = DB::table('dari_words')->whereIn('source', ['admin', WordDictionary::NOT_GUIDED])
            ->pluck('word')->flip();
        foreach (file(self::DATA, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            [$word, $hint] = explode("\t", $line, 2);
            if (! isset($existing[$word])) {
                $rows[] = [
                    'word' => $word, 'typed_word' => $word, 'marked' => $word,
                    'sing_as' => $hint, 'source' => WordDictionary::SUGGESTED,
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        if ($rows !== []) {
            DB::table('dari_words')->insertOrIgnore($rows);
        }
    }

    public function down(): void
    {
        foreach (file(self::DATA, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            [$word, $hint] = explode("\t", $line, 2);
            DB::table('dari_words')->where(['word' => $word, 'source' => WordDictionary::SUGGESTED, 'marked' => $word, 'typed_word' => $word, 'sing_as' => $hint])->delete();
        }
    }
};
