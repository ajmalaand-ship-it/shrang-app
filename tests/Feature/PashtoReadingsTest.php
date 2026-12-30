<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Pashto\{WordReadings, WordDictionary, SingingPipeline, SingerRules};
use Illuminate\Support\Facades\{Artisan, DB, Http};
use Tests\TestCase;

final class PashtoReadingsTest extends TestCase
{
    private User $admin;
    private const ROUTE = 'admin.pashto-pronunciation.word-readings';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        Http::preventStrayRequests();
        $paths = array_filter(glob(database_path('migrations/*.php')), fn ($p) => !str_ends_with($p,'2026_06_13_000000_add_uploaded_video_to_media_assets_type.php'));
        Artisan::call('migrate',['--realpath'=>true,'--path'=>array_values($paths)]);
        $this->admin = User::factory()->create(['role'=>'admin','is_active'=>true]);
        $this->actingAs($this->admin);
        $w = new WordDictionary;
        $w->save('کوم','کُومْ');
        $w->save('سر','سَرْ');
        WordReadings::change($this->admin->id, function (&$data) {
            $data['pending']['سر'] = ['count'=>4,'job'=>null,'readings'=>[
                ['marked'=>'سَرْ','hint'=>'head'],['marked'=>'سُر','hint'=>'melody'],
            ]];
        });
    }

    public function test_complete_reading_vowels_preserve_the_full_reading(): void
    {
        foreach (['مسکاَ'=>'مُسْکَا','ځَاَلُو'=>'ځَالُو','څَاَنْګُوْ'=>'څَانْګُوَ','ښَایْسته'=>'ښَایِسْتَه','مَې'=>'مې','سَُر'=>'سَرْ','سْر'=>'سَرْ'] as $typed=>$full) {
            self::assertSame($full,WordReadings::correct($typed,$full));
        }
        foreach (mb_str_split('پکبنتزڅ') as $letter) self::assertSame($letter.'ۀ',WordReadings::correct($letter.'َه',$letter.'ه'));
        self::assertSame('کَوُم',WordReadings::correct('کَوُم','کُوم',WordReadings::KOM));
        self::assertSame('سُرْ',WordReadings::correct('سُر','سَرْ'));
        self::assertSame('سُر',WordReadings::correct('سُر','سَرْ',[['marked'=>'سَرْ'],['marked'=>'سُر']]));
    }

    public function test_complete_reading_correction_is_scoped_to_admin_four_including_long_songs(): void
    {
        (new WordDictionary)->save('مسکا','مُسْکَا');
        $pipe = app(SingingPipeline::class);
        $context = ['lab'=>true,'pashto_admin'=>true,'open_music'=>true];
        foreach (['qawwali','modern_emotional','sitar_mangay'] as $style) {
            $result = $pipe->prepare('مسکاَ',180,'',null,$context,styleKey:$style,mark:false,four:true);
            self::assertSame($style === 'qawwali' ? 'مُسْکَا' : 'مسکاَ',$result['after_dictionary']);
        }
        foreach ([240,300] as $seconds) {
            $out = \App\Services\OwnerSongs::readings('مسکاَ','ps',true,$this->admin->id,$seconds,true,true,true);
            self::assertSame('مُسْکَا',$out);
        }
        Http::assertNothingSent();
    }

    public function test_order_and_repeats(): void
    {
        $why=$log=[];
        $input = implode("\n",['کوم','کَوُم','غر','غر','ګل','ګل!','سر','سُر']);
        $ai = implode("\n",['کُومْ','کَوُم','غَر','غُر','ګُل','ګِل!','سُر','سُر']);
        $out = WordReadings::resolve($input,$ai,[
            'سر'=>['source'=>'admin','marked'=>'سَرْ'],'غر'=>['source'=>'learned','marked'=>'غَر'],
        ],['کوم'=>WordReadings::KOM],$why,$log);
        self::assertSame(['کُوم','کَوُم','غَر','غَر','ګُل','ګُل!','سَرْ','سُر'],explode("\n",$out));
        self::assertSame(['meaning','writer','learned','repeat','ai','consistent','dictionary','writer'],$why);
        self::assertSame('کَوُم',WordReadings::resolve('کوم','کَوَمْ',[],['کوم'=>WordReadings::KOM],$why,$log));
        $known = implode(' ',['سلام','کوم']);
        self::assertSame('کَوُم',WordDictionary::words(WordReadings::resolve($known,$known,[],['کوم'=>WordReadings::KOM],$why,$log))[1]);
        self::assertNull(WordReadings::active('ps',false,true));
        self::assertNull(WordReadings::active('ps',true,false));
        self::assertNull(WordReadings::active('fa_af',true,true));
        Http::assertNothingSent();
    }

    public function test_review_and_switch_are_admin_only(): void
    {
        $this->get(route('admin.pashto-pronunciation.index',['source'=>'meanings']))->assertOk()
            ->assertSeeText('Both are right')->assertSeeText('Keep mine')->assertSeeText('کَوُم');
        self::assertArrayNotHasKey('سر',WordReadings::settings()['choices']);
        $this->post(route(self::ROUTE),['word'=>'سر','action'=>'both'])->assertSessionHasNoErrors();
        self::assertCount(2,WordReadings::settings()['choices']['سر']);
        self::assertArrayNotHasKey('سر',WordReadings::settings()['pending']);
        self::assertSame('سَرْ',(new WordDictionary)->lookup('سر')['سر']['marked']);
        $this->post(route(self::ROUTE),['action'=>'old','enabled'=>1])->assertSessionHasNoErrors();
        self::assertTrue(WordReadings::active('ps',false,false)['old']);
        $this->post(route(self::ROUTE),['action'=>'old'])->assertSessionHasNoErrors();
        self::assertNull(WordReadings::active('ps',false,false));
        $this->actingAs(User::factory()->create(['role'=>'user','is_active'=>true]));
        $this->post(route(self::ROUTE),['action'=>'old','enabled'=>1]);
        self::assertFalse(WordReadings::settings()['old']);
    }

    public function test_separate_spelling_and_writer_priority(): void
    {
        $this->post(route(self::ROUTE),['action'=>'mine','word'=>'سر'])->assertSessionHasNoErrors();
        self::assertArrayNotHasKey('سر',WordReadings::settings()['choices']);
        $this->post(route(self::ROUTE),['action'=>'writing','word'=>'سر','writing'=>'سِر'])->assertSessionHasNoErrors();
        $run = fn ($word,$four) => app(SingingPipeline::class)->prepare($word,60,'',null,['lab'=>true,'pashto_admin'=>true],mark:false,four:$four);
        self::assertSame('سِر',$run('سر',true)['sung_lines']);
        $comparison = app(SingingPipeline::class)->prepare('سر',60,'',null,['lab'=>true],mark:false,compare:true);
        self::assertSame('سَرْ',$comparison['sung_lines']);
        self::assertSame('سِر',$comparison['alternate_lines']);
        self::assertSame('سُر',$run('سُر',true)['sung_lines']);
        self::assertSame('سَرْ',$run('سر',false)['sung_lines']);
        $this->post(route(self::ROUTE),['action'=>'writing','word'=>'سر','writing'=>''])->assertSessionHasNoErrors();
        self::assertSame('سَرْ',$run('سر',true)['sung_lines']);
        $this->post(route(self::ROUTE),['action'=>'profile','letters'=>'off','endings'=>'سره'])->assertSessionHasNoErrors();
        $this->post(route(self::ROUTE),['action'=>'rule','rule'=>'final-vowel-jazm','text'=>'jazm'])->assertSessionHasNoErrors();
        $controls=app(\App\Services\AdminSettingsService::class)->pashtoControls();
        $new=WordReadings::controls(SingerRules::controls($controls,'ps',true),WordReadings::settings(),true);
        self::assertSame(['سره'],$new['spoken_heh']);
        self::assertFalse($new['rules']['final-vowel-jazm']['enabled']);
        self::assertSame($controls,WordReadings::controls($controls,WordReadings::settings(),false));
        Http::assertNothingSent();
    }

    public function test_one_existing_marking_request_for_both_meanings_and_no_leak_to_old_singer(): void
    {
        config(['ai.pashto.openai_enabled'=>true,'ai.pashto.providers'=>['main'=>'openai','backup'=>'gemini'],
            'ai.pashto.openai_key'=>'synthetic']);
        $sent = [];
        Http::fake(['https://api.openai.com/*'=>function ($request) use (&$sent) {
            $sent[] = $request['instructions'];
            return Http::response(['output'=>[['content'=>[['text'=>json_encode([ 'marked_lyrics'=>implode("\n",['کَوُم','غَر'])])]]]]]);
        }]);
        $pipe = app(SingingPipeline::class);
        $source = implode("\n",['کوم','غر']);
        $four = $pipe->prepare($source,60,'',null,['lab'=>true,'pashto_admin'=>true],four:true);
        self::assertSame('کَوُم',explode("\n",$four['after_dictionary'])[0]);
        self::assertCount(1,$sent);
        self::assertStringContainsString('کُوم',$sent[0]);
        self::assertStringContainsString('کَوُم',$sent[0]);
        $old = $pipe->prepare($source,60,'',null,['lab'=>true]);
        self::assertSame('کُومْ',explode("\n",$old['after_dictionary'])[0]);
        self::assertCount(2,$sent);
        self::assertStringNotContainsString('کَوُم',$sent[1]);
        $known = $pipe->prepare('کوم',60,'',null,['lab'=>true,'pashto_admin'=>true],four:true);
        self::assertSame('کُوم',$known['after_dictionary']);
        self::assertCount(2,$sent);
    }

    public function test_only_uncontested_three_poem_readings(): void
    {
        DB::table('pashto_words')->insert(['word'=>'غر','base_form'=>'غر','marked'=>'غَر','source'=>'learned','created_at'=>now(),'updated_at'=>now()]);
        $c=DB::table('pashto_word_candidates');
        $c->insert(['word'=>'غر','marked'=>'غَر','song_count'=>2]);
        self::assertSame([],WordReadings::learned(['غر']));
        $c->where('word','غر')->update(['song_count'=>3]);
        self::assertSame(['غر'=>'غَر'],WordReadings::learned(['غر']));
        DB::table('pashto_word_candidates')->insert(['word'=>'غر','marked'=>'غُر','song_count'=>1]);
        self::assertSame([],WordReadings::learned(['غر']));
    }
}
