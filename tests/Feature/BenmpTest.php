<?php

namespace Tests\Feature;

use App\Filament\Pages\BenmpRegistrations;
use App\Models\BenmpRegistration;
use App\Models\Group;
use App\Models\GroupType;
use App\Models\Leader;
use App\Models\LeaderRole;
use App\Models\RoleDefinition;
use App\Models\Setting;
use App\Models\User;
use App\Support\Benmp\Benmp;
use App\Support\Benmp\BenmpCsv;
use App\Support\Benmp\BenmpResponses;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

/**
 * BENMP Partner Registration on Flock: Poimen's BENMP form, admin view and
 * app API for one tenant. Tenancy middleware is off, as in the other
 * feature tests, so routes run against the test connection.
 */
class BenmpTest extends TestCase
{
    private const SERVICES = ['Antwerp', 'Ghent', 'Copenhagen'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]);

        Setting::set(Benmp::ENABLED_KEY, true, 'boolean');
        Setting::set(Benmp::REGION_KEY, 'Europe', 'string');
        Setting::set(Benmp::SERVICES_KEY, self::SERVICES, 'json');
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Ama  Owusu',
            'partner_status' => 'new',
            'gathering_service' => 'Ghent',
            'telephone_number' => '+32 471 23 45 67',
            'whatsapp_number' => '0471 23 45 67',
            'monthly_amount' => '25',
            'mode_of_payment' => 'Bank',
        ], $overrides);
    }

    private function registration(array $overrides = []): BenmpRegistration
    {
        $data = $this->payload($overrides);
        $data['full_name'] = trim(preg_replace('/\s+/', ' ', $data['full_name']));

        return BenmpRegistration::create($data);
    }

    private function leaderWith(?string $slug): Leader
    {
        $leader = Leader::factory()->create();
        if ($slug) {
            $role = RoleDefinition::firstOrCreate(['slug' => $slug], ['name' => $slug, 'permission_level' => 50, 'is_active' => true]);
            LeaderRole::create(['leader_id' => $leader->id, 'role_definition_id' => $role->id, 'group_id' => null, 'is_active' => true]);
        }

        return $leader;
    }

    // ── Public form ──────────────────────────────────────────────

    public function test_everything_is_404_until_the_tenant_switches_it_on(): void
    {
        Setting::set(Benmp::ENABLED_KEY, false, 'boolean');

        $this->get('/benmp')->assertNotFound();
        $this->post('/benmp', $this->payload())->assertNotFound();
        $this->assertDatabaseCount('benmp_registrations', 0);

        Sanctum::actingAs($this->leaderWith('benmp-admin'));
        $this->getJson('/api/v1/benmp/responses')->assertNotFound();
    }

    public function test_form_serves_only_on_its_pinned_host(): void
    {
        Setting::set(Benmp::DOMAIN_KEY, 'fl-eurozone.church-stack.com', 'string');

        $this->get('http://gochurch.church-stack.com/benmp')->assertNotFound();
        $this->get('http://fl-eurozone.church-stack.com/benmp')->assertOk();
    }

    public function test_form_asks_the_poimen_questions_with_bank_and_cash_only(): void
    {
        $this->get('/benmp')->assertOk()
            ->assertSee('BENMP')
            ->assertSee('Partner Registration')
            ->assertSee('benmp-zone">Europe<', false)
            ->assertSee('Please fill in all seven details.')
            ->assertSeeInOrder(['Full name', 'Are you already a partner or a new partner?', 'Gathering service',
                'Telephone number', 'WhatsApp number', 'Monthly amount you would like to donate', 'Mode of payment'])
            ->assertSeeInOrder(['Already a partner', 'New partner'])
            ->assertSeeInOrder(self::SERVICES)
            ->assertSee('value="Bank"', false)
            ->assertSee('value="Cash"', false)
            ->assertSeeInOrder(['Mode of payment', 'Paying by bank? Please set up your monthly standing order before you register.', 'id="benmp-submit">Register'], false)
            ->assertDontSee('MoMo')
            ->assertDontSee('£');
    }

    public function test_only_the_eurozone_form_shows_the_europe_bank_accounts(): void
    {
        $this->get('/benmp')->assertOk()->assertDontSee('IBAN');

        Setting::set(Benmp::DOMAIN_KEY, 'fl-eurozone.church-stack.com', 'string');

        $this->get('http://fl-eurozone.church-stack.com/benmp')->assertOk()
            ->assertSeeInOrder([
                'Mode of payment',
                'Paying by bank? Please set up your monthly standing order before you register.',
                '<h2>France</h2>', 'Healing Jesus Campaign France', 'FR60 3000 2076 3300 0023 0515 J68',
                '<h2>Rest of Europe</h2>', 'Lighthouse Chapel Int.', 'CH20 0900 0000 8995 9621 6',
                'Birgistrasse 7, 8304 Wallisellen', 'Denomination and city',
                'id="benmp-submit">Register',
            ], false);
    }

    public function test_without_a_services_list_the_form_does_not_ask(): void
    {
        Setting::set(Benmp::SERVICES_KEY, [], 'json');

        $this->get('/benmp')->assertOk()
            ->assertDontSee('Choose your gathering service')
            ->assertSee('Please fill in all six details.');

        $this->post('/benmp', $this->payload(['gathering_service' => null]))->assertRedirect('/benmp');
        $this->assertNull(BenmpRegistration::first()->gathering_service);
    }

    public function test_a_registration_is_saved_and_thanked(): void
    {
        $this->post('/benmp', $this->payload())->assertRedirect('/benmp')->assertSessionHas('benmp_done');

        $row = BenmpRegistration::sole();
        $this->assertSame('Ama Owusu', $row->full_name);
        $this->assertSame('new', $row->partner_status);
        $this->assertSame('Ghent', $row->gathering_service);
        $this->assertSame('25', $row->amount_label);

        $this->withSession(['benmp_done' => true])->get('/benmp')->assertSee('THANK YOU')->assertDontSee('id="benmp-form"', false);
    }

    public function test_bad_answers_are_refused(): void
    {
        $this->post('/benmp', $this->payload(['mode_of_payment' => 'MoMo']))->assertSessionHasErrors('mode_of_payment');
        $this->post('/benmp', $this->payload(['gathering_service' => 'Lagos']))->assertSessionHasErrors('gathering_service');
        $this->post('/benmp', $this->payload(['gathering_service' => '']))->assertSessionHasErrors('gathering_service');
        $this->post('/benmp', $this->payload(['partner_status' => 'maybe']))->assertSessionHasErrors('partner_status');
        $this->post('/benmp', $this->payload(['telephone_number' => '=HYPERLINK("x")']))->assertSessionHasErrors('telephone_number');
        $this->post('/benmp', $this->payload(['monthly_amount' => '-5']))->assertSessionHasErrors('monthly_amount');
        $this->post('/benmp', $this->payload(['full_name' => '']))->assertSessionHasErrors('full_name');
        $this->assertDatabaseCount('benmp_registrations', 0);
    }

    public function test_closed_form_takes_nothing(): void
    {
        Setting::set(Benmp::CLOSED_KEY, true, 'boolean');

        $this->get('/benmp')->assertOk()->assertSee('Registration is closed')->assertDontSee('id="benmp-form"', false);
        $this->post('/benmp', $this->payload())->assertRedirect('/benmp');
        $this->assertDatabaseCount('benmp_registrations', 0);
    }

    // ── Grouped responses ────────────────────────────────────────

    public function test_responses_list_every_service_in_form_order_and_flag_off_list_answers(): void
    {
        $this->registration(['gathering_service' => 'Ghent', 'partner_status' => 'existing']);
        $this->registration(['gathering_service' => 'Ghent', 'full_name' => 'Kofi Mensah']);
        $this->registration(['gathering_service' => 'Old Name', 'full_name' => 'Renamed Rita']);

        $data = BenmpResponses::build();

        $this->assertSame(3, $data['total']);
        $this->assertSame(['all' => 3, 'existing' => 1, 'new' => 2], $data['partner_counts']);
        $this->assertSame(['Antwerp', 'Ghent', 'Copenhagen', 'Old Name'], array_column($data['groups'], 'name'));
        $this->assertSame([0, 2, 0, 1], array_column($data['groups'], 'count'));
        $this->assertFalse($data['groups'][3]['on_form']);
        $this->assertSame('Kofi Mensah', $data['groups'][1]['responses'][0]['name'], 'newest first');
    }

    public function test_partner_filter_and_search_narrow_the_groups(): void
    {
        $this->registration(['full_name' => 'Ama Owusu', 'partner_status' => 'new']);
        $this->registration(['full_name' => 'Kofi Mensah', 'partner_status' => 'existing', 'gathering_service' => 'Antwerp',
            'telephone_number' => '+45 20 12 34 56', 'whatsapp_number' => '+45 20 12 34 56']);

        $new = BenmpResponses::build(null, 'new');
        $this->assertSame(1, $new['total']);
        $this->assertSame(['Ghent'], array_column($new['groups'], 'name'));
        $this->assertSame(['all' => 2, 'existing' => 1, 'new' => 1], $new['partner_counts']);

        $this->assertSame(1, BenmpResponses::build('  ama   OWU ')['total']);
        $this->assertSame(1, BenmpResponses::build('antwerp')['total']);
        // Phone digits, typed the national way, find the international number.
        $this->assertSame('Ama Owusu', BenmpResponses::build('0471 23 45 67')['groups'][0]['responses'][0]['name']);
        $this->assertSame('Kofi Mensah', BenmpResponses::build('0045 2012')['groups'][0]['responses'][0]['name']);
        $this->assertSame(0, BenmpResponses::build('nobody here')['total']);
        $this->assertSame([], BenmpResponses::build('nobody here')['groups']);
    }

    public function test_imported_rows_with_no_partner_answer_count_in_all(): void
    {
        $this->registration(['full_name' => 'Ama Owusu', 'partner_status' => 'new']);
        $this->registration(['full_name' => 'Kofi Mensah', 'partner_status' => 'existing']);
        $this->registration(['full_name' => 'Imported Ivy', 'partner_status' => null, 'gathering_service' => 'Antwerp']);

        $all = BenmpResponses::build();
        $this->assertSame(3, $all['total']);
        $this->assertSame(['all' => 3, 'existing' => 1, 'new' => 1], $all['partner_counts']);
        $this->assertSame($all['total'], $all['partner_counts']['all'], 'All chip equals the listed total');

        $new = BenmpResponses::build(null, 'new');
        $this->assertSame(1, $new['total']);
        $this->assertSame(['all' => 3, 'existing' => 1, 'new' => 1], $new['partner_counts']);
        $this->assertSame(1, BenmpResponses::build(null, 'existing')['total']);

        $search = BenmpResponses::build('imported ivy');
        $this->assertSame(1, $search['total']);
        $this->assertSame(['all' => 1, 'existing' => 0, 'new' => 0], $search['partner_counts']);

        $this->actingAs(User::factory()->create(['scope_group_id' => null]));
        $this->get('/admin/benmp-registrations')->assertOk()
            ->assertSee('Imported Ivy')
            ->assertSeeInOrder(['All', '(3)', '(1)', '(1)']);
    }

    public function test_csv_has_one_row_per_registration_and_safe_cells(): void
    {
        Carbon::setTestNow('2026-12-06 10:00:00');
        $this->registration(['full_name' => '=cmd|calc', 'partner_status' => 'existing']);
        Carbon::setTestNow();

        [$headers, $rows] = BenmpCsv::table(BenmpResponses::build());
        $this->assertSame('Gathering service', $headers[0]);
        $this->assertSame(['Ghent', '', '=cmd|calc', 'Already a partner', '+32 471 23 45 67', '0471 23 45 67', '25', 'Bank'], array_slice($rows[0], 0, 8));

        $csv = BenmpCsv::csv($headers, $rows);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=cmd|calc", $csv);
        $this->assertStringContainsString('"=""+32 471 23 45 67"""', $csv);
    }

    // ── App API ──────────────────────────────────────────────────

    public function test_app_responses_are_for_benmp_admin_and_super_admin_only(): void
    {
        $this->registration();

        Sanctum::actingAs($this->leaderWith('benmp-admin'));
        $this->getJson('/api/v1/benmp/responses?partner=new&search=ama')->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.partner', 'new')
            ->assertJsonPath('data.groups.0.name', 'Ghent')
            ->assertJsonPath('data.groups.0.responses.0.name', 'Ama Owusu');

        Sanctum::actingAs($this->leaderWith('super-admin'));
        $this->getJson('/api/v1/benmp/responses')->assertOk();

        Sanctum::actingAs($this->leaderWith('admin'));
        $this->getJson('/api/v1/benmp/responses')->assertForbidden();

        Sanctum::actingAs($this->leaderWith(null));
        $this->getJson('/api/v1/benmp/responses')->assertForbidden();
    }

    public function test_the_benmp_admin_role_is_seeded(): void
    {
        $role = RoleDefinition::where('slug', 'benmp-admin')->sole();
        $this->assertSame('BENMP Admin', $role->name);
        $this->assertNull($role->applies_to_group_type_id);
    }

    public function test_export_link_downloads_the_filtered_csv_once_signed_and_in_time(): void
    {
        $this->registration(['full_name' => 'Ama Owusu', 'partner_status' => 'new']);
        $this->registration(['full_name' => 'Kofi Mensah', 'partner_status' => 'existing']);
        $leader = $this->leaderWith('benmp-admin');

        Sanctum::actingAs($leader);
        $url = $this->getJson('/api/v1/benmp/export-link?partner=new')->assertOk()->json('url');
        $this->assertStringContainsString('/benmp/export?', $url);
        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        $res = $this->get($path)->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('benmp-registrations-new-partners-', $res->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Ama Owusu', $res->getContent());
        $this->assertStringNotContainsString('Kofi Mensah', $res->getContent());

        // Tampering with the filter breaks the signature.
        $this->get(str_replace('partner=new', 'partner=all', $path))->assertForbidden();

        // Expired.
        Carbon::setTestNow(now()->addMinutes(11));
        $this->get($path)->assertForbidden();
        Carbon::setTestNow();

        // Role taken away: the link dies with it.
        LeaderRole::where('leader_id', $leader->id)->update(['is_active' => false]);
        $this->get($path)->assertForbidden();
    }

    // ── Web admin page ───────────────────────────────────────────

    public function test_admin_page_is_for_church_wide_admins_on_a_benmp_tenant(): void
    {
        $type = GroupType::create(['name' => 'Country', 'slug' => 'country', 'level' => 1, 'tracks_attendance' => false, 'is_active' => true]);
        $belgium = Group::create(['name' => 'Belgium', 'group_type_id' => $type->id]);

        $this->actingAs(User::factory()->create(['scope_group_id' => null]));
        $this->assertTrue(BenmpRegistrations::canAccess());

        $this->actingAs(User::factory()->create(['scope_group_id' => $belgium->id]));
        $this->assertFalse(BenmpRegistrations::canAccess());

        $this->actingAs(User::factory()->create(['scope_group_id' => null]));
        Setting::set(Benmp::ENABLED_KEY, false, 'boolean');
        $this->assertFalse(BenmpRegistrations::canAccess());
    }

    public function test_admin_page_renders_groups(): void
    {
        $this->registration();
        $this->actingAs(User::factory()->create(['scope_group_id' => null]));

        $this->get('/admin/benmp-registrations')->assertOk()
            ->assertSeeInOrder(['Antwerp', 'Ghent', 'Ama Owusu', 'Copenhagen'])
            ->assertSee('Nobody has registered from here yet.');
    }
}
