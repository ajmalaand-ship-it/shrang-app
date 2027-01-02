<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProtectedStudioTest extends TestCase
{
    public function test_owner_protected_style_sources_match_december_30(): void
    {
        // Baseline 75f18646. Runtime dictionary data is deliberately outside this lock.
        // January 1: only the two owner-approved version builders changed.
        foreach ([
            'app/Services/Pashto/Qawwali.php'=>'34b2ea261271e0a00774e318fe066dfc97022a53587901710fd1f3caa01af07e',
            'app/Services/Pashto/OpenMusic.php'=>'a59cc58d2726cb483a9ac5926588c5967bd2e560d6cfaa70bf6bdd3a96f4f113',
            'app/Services/MusicGuide.php'=>'faa88cd6c66d483701983783257205d9b1cd9241445eb61d4c0edd87e6912a61',
            'app/Services/MusicLibrary.php'=>'170675c9cd8e4796b1c0437fe7c2ba1769a21d60a523a86ce6903354f69df980',
            'app/Services/Pashto/SingingPipeline.php'=>'d5c5ab88518e1f26216ede35ca395826fbfc482b0a51c4d6eed29ac4b96aa757',
            'app/Services/Pashto/WordReadings.php'=>'3aa7e79cc7ca31378f55c270be1f60148efae3718e7bcd5532fe057868ff83b2',
            'app/Services/Pashto/FinalReadings.php'=>'079a06224a5af41c41520191f546a7433f982c514d03f35c53f43db3c2289323',
            'app/Services/Pashto/Performance.php'=>'2b1d86d652c53ea02ff32fa5db74e8bd492342ecd1c5e20b131e848d3b091403',
            'config/music-library.php'=>'c2a96abbcbce2eeed8a7c0c4d3c37f894f99d2b9060545139d2fdd7abf064727',
        ] as $file=>$sha) {
            self::assertSame($sha,hash_file('sha256',base_path($file)),$file);
        }
    }

    public function test_preview_time_windows_and_word_offsets(): void
    {
        $preview=\App\Services\StudioPreview::class;
        $plan="[0:00] Intro\n[0:03] Chorus\n[0:07] Outro";
        $parts=$preview::timeline($plan,'',12,'pop')['sections'];
        self::assertEquals(['beginning'=>[0,3],'chorus'=>[3,7],'ending'=>[7,12]],$parts);
        self::assertArrayNotHasKey('chorus',$preview::timeline($plan,'',12,'modern_tappa')['sections']);
        $cue=['start'=>2,'end'=>4,'words'=>[['start'=>2,'end'=>3,'reference_start'=>2]]];
        $later=$preview::shift([$cue],5)[0];
        self::assertSame(7.0,$later['words'][0]['reference_start']);
        self::assertEquals($cue,$preview::shift([$later],-5)[0]);
    }
}
