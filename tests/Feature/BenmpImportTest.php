<?php

namespace Tests\Feature;

use App\Models\BenmpRegistration;
use App\Models\Setting;
use App\Support\Benmp\Benmp;
use App\Support\Benmp\BenmpImport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BenmpImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Setting::set(Benmp::ENABLED_KEY, true, 'boolean');
        Setting::set(Benmp::SERVICES_KEY, ['Bern', 'Paris', 'Zurich'], 'json');
    }

    private function row(string $ref, array $o = []): array
    {
        return array_merge([
            'ref' => $ref, 'submitted_at' => '2026-11-28 19:57:00.794', 'full_name' => 'Nardos  Desale ',
            'campus' => 'Bern', 'country' => 'Switzerland', 'telephone' => '0783440710',
            'whatsapp' => '0783440710', 'amount' => '20', 'mode' => 'Bank',
        ], $o);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $r = BenmpImport::run([$this->row('a')], [], 'Europe/Zurich', true);

        $this->assertCount(1, $r['to_import']);
        $this->assertSame(0, $r['inserted']);
        $this->assertDatabaseCount('benmp_registrations', 0);
    }

    public function test_imports_keeping_phones_amounts_and_date_and_a_rerun_adds_nothing(): void
    {
        Mail::fake();
        Notification::fake();
        $rows = [$this->row('a'), $this->row('b', ['full_name' => 'Janick', 'amount' => '30FR', 'telephone' => '766393498', 'campus' => 'zurich & jes'])];

        $r = BenmpImport::run($rows, ['Zurich & JES' => 'Zurich'], 'Europe/Zurich', false);
        $this->assertSame(2, $r['inserted']);

        $a = BenmpRegistration::where('import_ref', 'a')->first();
        $this->assertSame('Nardos Desale', $a->full_name);
        $this->assertNull($a->partner_status);
        $this->assertNull($a->amount_as_typed);
        $this->assertSame('20', $a->amount_label);
        $this->assertSame('2026-11-28 18:57:00', $a->created_at->utc()->toDateTimeString());

        $b = BenmpRegistration::where('import_ref', 'b')->first();
        $this->assertSame('Zurich', $b->gathering_service);
        $this->assertSame('766393498', $b->telephone_number);
        $this->assertSame('30.00', (string) $b->monthly_amount);
        $this->assertSame('30FR', $b->amount_label);

        $again = BenmpImport::run($rows, ['Zurich & JES' => 'Zurich'], 'Europe/Zurich', false);
        $this->assertSame(0, $again['inserted']);
        $this->assertCount(2, $again['already_imported']);
        $this->assertDatabaseCount('benmp_registrations', 2);

        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_same_response_twice_in_the_file_is_imported_once(): void
    {
        $r = BenmpImport::run([$this->row('a'), $this->row('b', ['submitted_at' => '2026-11-28 19:57:05'])], [], 'UTC', false);

        $this->assertSame(1, $r['inserted']);
        $this->assertSame('a', $r['duplicate_in_file'][0]['same_as']);

        $again = BenmpImport::run([$this->row('a'), $this->row('b', ['submitted_at' => '2026-11-28 19:57:05'])], [], 'UTC', false);
        $this->assertSame(0, $again['inserted']);
        $this->assertCount(1, $again['duplicate_in_file']);
        $this->assertDatabaseCount('benmp_registrations', 1);
    }

    public function test_unknown_campus_is_reported_not_guessed(): void
    {
        $r = BenmpImport::run([$this->row('a', ['campus' => 'Zurich & JES'])], [], 'UTC', false);

        $this->assertSame(0, $r['inserted']);
        $this->assertCount(1, $r['unmatched_campus']);
    }

    public function test_someone_already_registered_on_the_live_form_is_not_doubled(): void
    {
        BenmpRegistration::create([
            'gathering_service' => 'Bern', 'full_name' => 'Nardos D', 'partner_status' => 'new',
            'telephone_number' => '+41 78 344 07 10', 'whatsapp_number' => '+41 78 344 07 10',
            'monthly_amount' => '20', 'mode_of_payment' => 'Bank',
        ]);

        $r = BenmpImport::run([$this->row('a')], [], 'UTC', false);

        $this->assertSame(0, $r['inserted']);
        $this->assertCount(1, $r['already_registered']);
    }

    public function test_amount_with_no_number_is_left_out(): void
    {
        $r = BenmpImport::run([$this->row('a', ['amount' => 'some'])], [], 'UTC', false);

        $this->assertCount(1, $r['invalid']);
        $this->assertSame('5', BenmpImport::number('5.- '));
        $this->assertSame('10', BenmpImport::number('10. Fr'));
        $this->assertSame('12.5', BenmpImport::number('12,5'));
    }
}
