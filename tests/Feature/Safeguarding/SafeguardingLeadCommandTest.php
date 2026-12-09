<?php

namespace Tests\Feature\Safeguarding;

use App\Models\Leader;
use App\Models\Setting;
use App\Support\Safeguarding\ConcernReportAccess;
use Tests\TestCase;

class SafeguardingLeadCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Setting::clearCache();
    }

    public function test_naming_and_removing_a_lead_switches_reports_on_and_off(): void
    {
        $nancy = Leader::factory()->create(['username' => 'nancy.k', 'is_active' => true]);
        $this->assertFalse(ConcernReportAccess::enabled());

        $this->artisan('safeguarding:lead', ['--add' => ['nancy.k'], '--emergency' => '112'])
            ->expectsOutputToContain('nancy.k')->assertSuccessful();
        $this->assertSame([$nancy->id], ConcernReportAccess::leadIds());
        $this->assertTrue(ConcernReportAccess::enabled());
        $this->assertSame('112', ConcernReportAccess::emergencyNumber());

        // Adding again does not duplicate.
        $this->artisan('safeguarding:lead', ['--add' => ['nancy.k']])->assertSuccessful();
        $this->assertSame([$nancy->id], ConcernReportAccess::leadIds());

        $this->artisan('safeguarding:lead', ['--remove' => ['nancy.k']])->assertSuccessful();
        $this->assertSame([], ConcernReportAccess::leadIds());
        $this->assertFalse(ConcernReportAccess::enabled());
    }

    public function test_an_unknown_username_changes_nothing(): void
    {
        $this->artisan('safeguarding:lead', ['--add' => ['nobody']])->assertFailed();
        $this->assertSame([], ConcernReportAccess::leadIds());
    }

    public function test_off_clears_every_lead(): void
    {
        Leader::factory()->create(['username' => 'a.lead', 'is_active' => true]);
        Leader::factory()->create(['username' => 'b.lead', 'is_active' => true]);
        $this->artisan('safeguarding:lead', ['--add' => ['a.lead', 'b.lead']])->assertSuccessful();
        $this->assertCount(2, ConcernReportAccess::leadIds());

        $this->artisan('safeguarding:lead', ['--off' => true])->assertSuccessful();
        $this->assertSame([], ConcernReportAccess::leadIds());
    }
}
