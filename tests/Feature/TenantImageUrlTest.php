<?php

namespace Tests\Feature;

use App\Listeners\PointPublicDiskAtTenantAssets;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\RevertedToCentralContext;
use Stancl\Tenancy\Events\TenancyBootstrapped;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Stancl\Tenancy\Tenancy;
use Tests\TestCase;

/**
 * A church's logo and photos sit in its own storage folder, which /storage
 * does not reach. Inside a church, links must go through /tenancy/assets.
 */
class TenantImageUrlTest extends TestCase
{
    private function enterChurch(): void
    {
        (new PointPublicDiskAtTenantAssets)->handle(new TenancyBootstrapped(app(Tenancy::class)));
    }

    protected function tearDown(): void
    {
        (new PointPublicDiskAtTenantAssets)->handle(new RevertedToCentralContext(app(Tenancy::class)));
        parent::tearDown();
    }

    public function test_inside_a_church_public_files_link_to_the_church_asset_route(): void
    {
        $this->enterChurch();

        $this->assertSame(
            url('/tenancy/assets/member-photos/a.jpg'),
            Storage::disk('public')->url('member-photos/a.jpg'),
        );
    }

    public function test_leaving_the_church_restores_the_central_link(): void
    {
        $central = Storage::disk('public')->url('x.jpg');
        $this->enterChurch();
        (new PointPublicDiskAtTenantAssets)->handle(new RevertedToCentralContext(app(Tenancy::class)));

        $this->assertSame($central, Storage::disk('public')->url('x.jpg'));
    }

    public function test_logo_setting_links_to_the_church_asset_route(): void
    {
        $this->enterChurch();
        Setting::set('church_logo', '/storage/branding/logo.jpeg');

        $this->assertSame(url('/tenancy/assets/branding/logo.jpeg'), Setting::fileUrl('church_logo'));
        $this->assertNull(Setting::fileUrl('church_logo_dark'));
    }

    public function test_branding_api_and_admin_brand_use_the_working_logo_link(): void
    {
        $this->enterChurch();
        Setting::set('church_name', 'AGAPE');
        Setting::set('church_logo', '/storage/branding/logo.jpeg');
        $this->withoutMiddleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]);

        $this->getJson('/api/v1/branding')
            ->assertOk()
            ->assertJsonPath('data.logo', url('/tenancy/assets/branding/logo.jpeg'))
            ->assertJsonPath('data.logo_dark', null);

        $html = view('filament.brand', ['dark' => false])->render();
        $this->assertStringContainsString('src="'.url('/tenancy/assets/branding/logo.jpeg').'"', $html);
        $this->assertStringNotContainsString('src="/storage/', $html);
    }
}
