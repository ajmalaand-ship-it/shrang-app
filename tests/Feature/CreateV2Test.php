<?php
namespace Tests\Feature;
use App\Models\AdminSetting;
use App\Models\User;
use App\Services\AdminSettingsService;
use Illuminate\Support\Facades\Http;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class CreateV2Test extends TestCase
{
    use BuildsIsolatedMediaSchema;
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->rebuildIsolatedMediaSchema();
        Schema::create('credit_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary(); $table->uuid('user_id'); $table->uuid('generation_job_id')->unique();
            $table->integer('amount'); $table->string('status'); $table->timestamp('expires_at')->nullable();
            $table->timestamp('committed_at')->nullable(); $table->timestamp('released_at')->nullable(); $table->timestamps();
        });
        AdminSetting::create(['key'=>'credit_cost_song','value'=>'10','cast'=>'int','group'=>'credits']);
        AdminSetting::create(['key'=>'credit_cost_bed','value'=>'5','cast'=>'int','group'=>'credits']);
        Http::fake(['*'=>Http::response(['status'=>1])]);
    }
    public function test_flag_defaults_off_for_users_but_admin_always_sees_v2(): void
    {
        $user=User::factory()->create(['credit_balance'=>20,'is_active'=>true,'role'=>'user']);
        $admin=User::factory()->create(['credit_balance'=>20,'is_active'=>true,'role'=>'admin']);
        $this->actingAs($user)->get(route('create'))->assertOk()->assertSee('create-flow-page',false)->assertDontSee('id="create-v2"',false);
        $this->actingAs($admin)->get(route('create'))->assertOk()->assertSee('id="create-v2"',false)->assertDontSee('data-mode="upload"',false)->assertDontSee('lyria-3',false);
    }
    public function test_v2_exposes_all_thirteen_language_cards_and_new_language_styles(): void
    {
        $admin = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'admin']);
        $response = $this->actingAs($admin)->get(route('create', ['lang' => 'en']))->assertOk();
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($dom);
        $cards = $xpath->query('//form[@id="create-v2-song-form"]//input[@name="language"]');
        self::assertSame(['ps', 'en', 'fa_af', 'fa_ir', 'ur', 'ar', 'hi', 'de', 'es', 'fr', 'pt', 'ja', 'ko'], array_map(fn ($node) => $node->getAttribute('value'), iterator_to_array($cards)));
        $styles = json_decode($xpath->query('//*[@id="create-v2"]')->item(0)->getAttribute('data-styles'), true, flags: JSON_THROW_ON_ERROR);
        foreach (['de' => ['Deutsch', 'German'], 'es' => ['Español', 'Spanish'], 'fr' => ['Français', 'French'], 'pt' => ['Português', 'Portuguese'], 'ja' => ['日本語', 'Japanese'], 'ko' => ['한국어', 'Korean']] as $code => [$native, $english]) {
            $label = $xpath->query('//input[@name="language" and @value="'.$code.'"]/parent::label')->item(0);
            self::assertStringContainsString($native, $label->textContent);
            self::assertStringContainsString($english, $label->textContent);
            self::assertSame(['pop' => 'Pop', 'ballad' => 'Ballad', 'acoustic' => 'Acoustic', 'rnb' => 'R&B', 'rock' => 'Rock'], $styles[$code]);
            $old = $this->withSession(['_old_input' => ['language' => $code]])->get(route('create', ['lang' => 'en']))->assertOk();
            $old->assertSee('name="language" value="'.$code.'" checked', false);
        }
        $user = User::factory()->create(['credit_balance' => 20, 'is_active' => true, 'role' => 'user']);
        $v1 = $this->actingAs($user)->get(route('create', ['lang' => 'en']))->assertOk();
        foreach (['de', 'es', 'fr', 'pt', 'ja', 'ko'] as $code) {
            $v1->assertDontSee('value="'.$code.'"', false);
        }
    }

    public function test_v2_has_exactly_one_song_length_group(): void
    {
        $admin = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'admin', 'locale' => 'ps', 'preferred_language' => 'ps']);
        $response = $this->actingAs($admin)->get(route('create'))->assertOk();
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        self::assertSame(1, $xpath->query('//*[@id="create-v2-pashto"]')->length);
        self::assertSame(3, $xpath->query('//input[@name="song_length"]')->length);
        self::assertSame(3, $xpath->query('//form[@id="create-v2-song-form"]//*[@id="create-v2-pashto"]//input[@name="song_length" and @type="radio"]')->length);
        self::assertSame(1, $xpath->query('//input[@name="song_length" and @value="60"]')->length);
        self::assertSame(0, $xpath->query('//input[@name="generation_mode"] | //*[@id="create-song-form"]')->length);
        if ($fixture = getenv('SHRANG_DURATION_BROWSER_FIXTURE')) {
            file_put_contents($fixture, $response->getContent());
            chmod($fixture, 0600);
            $old = $this->withSession(['_old_input' => ['song_length' => '30', 'language' => 'ps']])
                ->get(route('create'))->assertOk();
            file_put_contents($fixture.'.old-30.html', $old->getContent());
            chmod($fixture.'.old-30.html', 0600);
        }
    }

    public function test_enabled_flag_uses_interface_language_and_balance_after(): void
    {
        AdminSetting::create(['key'=>AdminSettingsService::CREATE_V2_KEY,'value'=>'1','cast'=>'bool','group'=>'generation']); app(AdminSettingsService::class)->flush(AdminSettingsService::CREATE_V2_KEY);
        $user=User::factory()->create(['credit_balance'=>20,'is_active'=>true,'role'=>'user','locale'=>'en','preferred_language'=>'ps']);
        $this->actingAs($user)->get(route('create'))->assertOk()->assertSee('id="create-v2"',false)->assertSee('name="language" value="ps" checked',false)->assertSeeText('Balance after:');
    }
    public static function interfaceDefaults(): array
    {
        return [
            'admin Pashto' => ['admin', 'ps', 'en', 'ps'],
            'admin Dari' => ['admin', 'fa', 'en', 'fa_af'],
            'admin English' => ['admin', 'en', 'ps', 'en'],
            'enabled user Pashto' => ['user', 'ps', 'en', 'ps'],
            'enabled user Dari' => ['user', 'fa', 'en', 'fa_af'],
            'enabled user English' => ['user', 'en', 'ps', 'en'],
            'unsupported interface fallback' => ['admin', 'unsupported', 'ps', 'en'],
        ];
    }

    #[DataProvider('interfaceDefaults')]
    public function test_v2_defaults_to_current_interface_not_saved_song_language(string $role, string $interface, string $saved, string $expected): void
    {
        if ($role === 'user') {
            AdminSetting::create(['key' => AdminSettingsService::CREATE_V2_KEY, 'value' => '1', 'cast' => 'bool', 'group' => 'generation']);
        }
        $user = User::factory()->create(['credit_balance' => 20, 'is_active' => true, 'role' => $role, 'locale' => $saved, 'preferred_language' => 'en']);
        $response = $this->actingAs($user)->get(route('create', ['lang' => $interface]))->assertOk();
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $checked = (new \DOMXPath($dom))->query('//form[@id="create-v2-song-form"]//input[@name="language" and @checked]');
        self::assertSame(1, $checked->length);
        self::assertSame($expected, $checked->item(0)->getAttribute('value'));
        self::assertSame($saved, $user->fresh()->locale);
    }

    public function test_v2_validation_error_keeps_chosen_language_over_interface_default(): void
    {
        $admin = User::factory()->create(['credit_balance' => 20, 'is_active' => true, 'role' => 'admin', 'locale' => 'en', 'preferred_language' => 'ps']);
        $this->actingAs($admin)->from(route('create'))->post(route('create.song'), [
            'submission_token' => (string) Str::uuid(), 'language' => 'fa_ir', 'legal' => '1',
        ])->assertRedirect(route('create'))->assertSessionHasErrors('lyrics');
        $this->get(route('create'))->assertOk()->assertSee('name="language" value="fa_ir" checked', false);
    }

    public function test_v1_still_uses_saved_song_language_when_interface_differs(): void
    {
        $user = User::factory()->create(['credit_balance' => 20, 'is_active' => true, 'role' => 'user', 'locale' => 'en', 'preferred_language' => 'ps']);
        $this->actingAs($user)->get(route('create'))->assertOk()->assertSee('create-flow-page', false)
            ->assertSee('<option value="en" selected>', false)->assertDontSee('id="create-v2"', false);
    }

    public function test_account_hides_song_default_and_saves_interface_without_changing_stored_locale(): void
    {
        $user = User::factory()->create(['credit_balance' => 20, 'is_active' => true, 'locale' => 'fa_ir', 'preferred_language' => 'en']);
        $this->actingAs($user)->get(route('account'))->assertOk()->assertSee('name="preferred_language"', false)
            ->assertDontSee('name="locale"', false)->assertDontSee('Default language for new songs');
        $this->patch(route('account.preferences'), ['preferred_language' => 'ps'])->assertRedirect(route('account'))->assertSessionHasNoErrors();
        self::assertSame('ps', $user->fresh()->preferred_language);
        self::assertSame('fa_ir', $user->fresh()->locale);
        // A stale form cannot overwrite the retained song-default data either.
        $this->patch(route('account.preferences'), ['preferred_language' => 'fa', 'locale' => 'en'])->assertSessionHasNoErrors();
        self::assertSame('fa', $user->fresh()->preferred_language);
        self::assertSame('fa_ir', $user->fresh()->locale);
    }

    public function test_v2_recovers_from_invalid_flashed_length_input(): void
    {
        $admin = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'admin']);
        $this->actingAs($admin)->withSession(['_old_input' => ['language' => 'en', 'song_length' => [30]]])
            ->get(route('create', ['lang' => 'en']))->assertOk()
            ->assertSee('name="song_length" value="60" checked', false);
    }

    public function test_v2_validates_pashto_option_server_side(): void
    {
        $admin=User::factory()->create(['credit_balance'=>20,'is_active'=>true,'role'=>'admin']);
        $base=['submission_token'=>(string)Str::uuid(),'lyrics'=>'زما زړه ټپه وایي','language'=>'ps','legal'=>'1'];
        $this->actingAs($admin)->post(route('create.song'),[...$base,'song_length'=>'31'])->assertSessionHasErrors('song_length');
        $this->post(route('create.song'),[...$base,'submission_token'=>(string)Str::uuid(),'language'=>'en','lyrics'=>'Original English words','pashto_mode'=>'dev_pro_60'])->assertSessionHasErrors('pashto_mode');
        $this->post(route('create.song'),[...$base,'submission_token'=>(string)Str::uuid(),'pashto_mode'=>'unsupported'])->assertSessionHasErrors('pashto_mode');
    }
    public function test_script_warning_events_keep_names_and_only_forward_script_metadata(): void
    {
        $user = User::factory()->create(['is_active' => true, 'role' => 'admin']);
        foreach (['language_mismatch_warning_shown', 'mismatch_switched', 'mismatch_continued'] as $event) {
            $this->actingAs($user)->postJson(route('create.product-event'), [
                'event' => $event, 'event_id' => (string) Str::uuid(),
                'detected_script' => 'arabic', 'selected_language' => 'en', 'detected_language' => 'ar', 'lyrics' => 'PRIVATE',
            ])->assertOk();
            Http::assertSent(fn ($request) => $request['event'] === $event
                && ($request['properties']['detected_script'] ?? null) === 'arabic'
                && ($request['properties']['selected_language'] ?? null) === 'en'
                && ! array_key_exists('detected_language', $request['properties'])
                && ! array_key_exists('lyrics', $request['properties']));
        }
        $this->postJson(route('create.product-event'), [
            'event' => 'language_mismatch_warning_shown', 'event_id' => (string) Str::uuid(), 'detected_script' => 'ps',
        ])->assertUnprocessable()->assertJsonValidationErrors('detected_script');
    }

    public function test_product_event_never_forwards_lyrics(): void
    {
        $user=User::factory()->create(['is_active'=>true,'role'=>'admin']);
        $this->actingAs($user)->postJson(route('create.product-event'),['event'=>'song_language_selected','event_id'=>(string)Str::uuid(),'language'=>'ps','lyrics'=>'PRIVATE'])->assertOk();
        Http::assertSent(fn($request)=>$request['event']==='song_language_selected'&&!str_contains($request->body(),'PRIVATE'));
    }
}
