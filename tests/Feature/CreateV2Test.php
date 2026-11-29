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
    public function test_v2_has_exactly_one_pashto_mode_group(): void
    {
        $admin = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'admin', 'locale' => 'ps']);
        $response = $this->actingAs($admin)->get(route('create'))->assertOk();
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        self::assertSame(1, $xpath->query('//*[@id="create-v2-pashto"]')->length);
        self::assertSame(2, $xpath->query('//input[@name="pashto_mode"]')->length);
        self::assertSame(2, $xpath->query('//form[@id="create-v2-song-form"]//*[@id="create-v2-pashto"]//input[@name="pashto_mode" and @type="radio"]')->length);
        self::assertSame(1, $xpath->query('//input[@name="pashto_mode" and @value="dev_pro_60"]')->length);
        self::assertSame(0, $xpath->query('//input[@name="generation_mode"] | //*[@id="create-song-form"]')->length);
        if ($fixture = getenv('SHRANG_DURATION_BROWSER_FIXTURE')) {
            file_put_contents($fixture, $response->getContent());
            chmod($fixture, 0600);
            $old = $this->withSession(['_old_input' => ['pashto_mode' => 'dev_clip_30', 'language' => 'ps']])
                ->get(route('create'))->assertOk();
            file_put_contents($fixture.'.old-30.html', $old->getContent());
            chmod($fixture.'.old-30.html', 0600);
        }
    }

    public function test_enabled_flag_uses_saved_language_and_balance_after(): void
    {
        AdminSetting::create(['key'=>AdminSettingsService::CREATE_V2_KEY,'value'=>'1','cast'=>'bool','group'=>'generation']); app(AdminSettingsService::class)->flush(AdminSettingsService::CREATE_V2_KEY);
        $user=User::factory()->create(['credit_balance'=>20,'is_active'=>true,'role'=>'user','locale'=>'ps']);
        $this->actingAs($user)->get(route('create'))->assertOk()->assertSee('id="create-v2"',false)->assertSee('name="language" value="ps" checked',false)->assertSeeText('Balance after:');
    }
    public function test_v2_validates_pashto_option_server_side(): void
    {
        $admin=User::factory()->create(['credit_balance'=>20,'is_active'=>true,'role'=>'admin']);
        $base=['submission_token'=>(string)Str::uuid(),'lyrics'=>'زما زړه ټپه وایي','language'=>'ps','legal'=>'1'];
        $this->actingAs($admin)->post(route('create.song'),$base)->assertSessionHasErrors('pashto_mode');
        $this->post(route('create.song'),[...$base,'submission_token'=>(string)Str::uuid(),'language'=>'en','lyrics'=>'Original English words','pashto_mode'=>'dev_pro_60'])->assertSessionHasErrors('pashto_mode');
        $this->post(route('create.song'),[...$base,'submission_token'=>(string)Str::uuid(),'pashto_mode'=>'unsupported'])->assertSessionHasErrors('pashto_mode');
    }
    public function test_product_event_never_forwards_lyrics(): void
    {
        $user=User::factory()->create(['is_active'=>true,'role'=>'admin']);
        $this->actingAs($user)->postJson(route('create.product-event'),['event'=>'song_language_selected','event_id'=>(string)Str::uuid(),'language'=>'ps','lyrics'=>'PRIVATE'])->assertOk();
        Http::assertSent(fn($request)=>$request['event']==='song_language_selected'&&!str_contains($request->body(),'PRIVATE'));
    }
}
