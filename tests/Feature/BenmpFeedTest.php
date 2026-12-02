<?php

namespace Tests\Feature;

use App\Models\BenmpRegistration;
use App\Models\Setting;
use App\Support\Benmp\Benmp;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

/**
 * The token-guarded BENMP feed Poimen pulls. Tenancy middleware is off, as
 * in the other feature tests.
 */
class BenmpFeedTest extends TestCase
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]);

        $this->token = str_repeat('k', 64);
        config(['services.benmp_feed.token' => $this->token, 'services.benmp_feed.tenant' => null]);
        Setting::set(Benmp::ENABLED_KEY, true, 'boolean');
        Setting::set(Benmp::REGION_KEY, 'Europe', 'string');
    }

    private function registration(string $name, array $overrides = []): BenmpRegistration
    {
        return BenmpRegistration::create(array_merge([
            'gathering_service' => 'Ghent',
            'full_name' => $name,
            'partner_status' => 'new',
            'telephone_number' => '+32 471 23 45 67',
            'whatsapp_number' => '0471 23 45 67',
            'monthly_amount' => '25',
            'mode_of_payment' => 'Bank',
        ], $overrides));
    }

    private function feed(string $uri = '/api/v1/benmp/feed', ?string $token = null)
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.($token ?? $this->token)])->getJson($uri);
    }

    public function test_feed_is_404_without_a_configured_token(): void
    {
        config(['services.benmp_feed.token' => null]);
        $this->feed()->assertNotFound();

        config(['services.benmp_feed.token' => 'short']);
        $this->feed('/api/v1/benmp/feed', 'short')->assertNotFound();
    }

    public function test_wrong_or_missing_token_is_refused(): void
    {
        $this->registration('Ama Owusu');

        $this->getJson('/api/v1/benmp/feed')->assertUnauthorized()->assertJsonMissing(['full_name' => 'Ama Owusu']);
        $this->feed('/api/v1/benmp/feed', str_repeat('x', 64))->assertUnauthorized();
        $this->feed('/api/v1/benmp/feed/ids', str_repeat('x', 64))->assertUnauthorized();
    }

    public function test_a_user_login_is_not_enough(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(), 'sanctum');
        $this->getJson('/api/v1/benmp/feed')->assertUnauthorized();
    }

    public function test_feed_is_404_while_benmp_is_off(): void
    {
        Setting::set(Benmp::ENABLED_KEY, false, 'boolean');
        $this->feed()->assertNotFound();
        $this->feed('/api/v1/benmp/feed/ids')->assertNotFound();
    }

    public function test_feed_is_404_on_another_tenant_when_pinned(): void
    {
        config(['services.benmp_feed.tenant' => 'go-church']);
        // No tenant is initialised here, so this is "another tenant".
        $this->feed()->assertNotFound();
    }

    public function test_feed_returns_only_the_agreed_fields_oldest_first(): void
    {
        $a = $this->registration('Ama Owusu', ['monthly_amount' => '12.50', 'partner_status' => 'existing']);
        $b = $this->registration('Kofi Mensah', ['gathering_service' => 'Antwerp', 'mode_of_payment' => 'Cash']);

        $response = $this->feed()->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('region', 'Europe')
            ->assertJsonPath('has_more', false)
            ->assertJsonPath('next_after_id', $b->id)
            ->assertJsonPath('data.0.id', $a->id)
            ->assertJsonPath('data.0.full_name', 'Ama Owusu')
            ->assertJsonPath('data.0.partner_status', 'existing')
            ->assertJsonPath('data.0.monthly_amount', '12.5')
            ->assertJsonPath('data.1.gathering_service', 'Antwerp')
            ->assertJsonPath('data.1.mode_of_payment', 'Cash');

        $this->assertSame(
            ['id', 'gathering_service', 'full_name', 'partner_status', 'telephone_number', 'whatsapp_number', 'monthly_amount', 'mode_of_payment', 'submitted_at'],
            array_keys($response->json('data.0'))
        );
    }

    public function test_feed_sends_the_forms_gathering_service_list(): void
    {
        Setting::set(Benmp::SERVICES_KEY, ['Go Church Antwerp', 'Ghent', 'Zurich'], 'json');

        $this->feed()->assertOk()->assertJsonPath('gathering_services', ['Go Church Antwerp', 'Ghent', 'Zurich']);
    }

    public function test_cursor_pages_through_new_entries(): void
    {
        $ids = collect(['A', 'B', 'C'])->map(fn ($n) => $this->registration($n)->id);

        $this->feed('/api/v1/benmp/feed?limit=2')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('has_more', true)
            ->assertJsonPath('next_after_id', $ids[1]);

        $this->feed('/api/v1/benmp/feed?limit=2&after_id='.$ids[1])->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'C')
            ->assertJsonPath('has_more', false)
            ->assertJsonPath('next_after_id', $ids[2]);

        $this->feed('/api/v1/benmp/feed?after_id='.$ids[2])->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('next_after_id', $ids[2]);
    }

    public function test_bad_cursor_or_limit_is_refused(): void
    {
        $this->feed('/api/v1/benmp/feed?limit=500')->assertUnprocessable();
        $this->feed('/api/v1/benmp/feed?after_id=-1')->assertUnprocessable();
        $this->feed('/api/v1/benmp/feed?after_id=abc')->assertUnprocessable();
    }

    public function test_ids_lists_current_ids_only(): void
    {
        $a = $this->registration('A');
        $b = $this->registration('B');
        $b->delete();
        $c = $this->registration('C');

        $this->feed('/api/v1/benmp/feed/ids')->assertOk()
            ->assertExactJson(['ids' => [$a->id, $c->id]]);
    }

    public function test_feed_is_rate_limited(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->feed('/api/v1/benmp/feed/ids', str_repeat('x', 64))->assertUnauthorized();
        }
        $this->feed('/api/v1/benmp/feed/ids')->assertStatus(429);
    }
}
