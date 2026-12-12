<?php

namespace Tests\Feature\Safeguarding;

use App\Models\SafeguardingConcernReport;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Reports already saved as encrypted files (the first version) are moved into
 * the database as they are, still encrypted, and their files removed.
 */
class SafeguardingReportStorageMigrationTest extends TestCase
{
    private function migration(): object
    {
        return require database_path('migrations/tenant/2026_12_12_120000_store_safeguarding_reports_in_database.php');
    }

    public function test_file_reports_move_into_the_database_still_encrypted(): void
    {
        Storage::fake('local');
        $migration = $this->migration();
        $migration->down();
        $this->assertTrue(Schema::hasColumn('safeguarding_concern_reports', 'file_path'));

        $encrypted = Crypt::encryptString('%PDF-1.4 Zebra-Quartz-7731');
        Storage::disk('local')->put('safeguarding-reports/2026/12/a.pdf.enc', $encrypted);
        $kept = DB::table('safeguarding_concern_reports')->insertGetId([
            'file_path' => 'safeguarding-reports/2026/12/a.pdf.enc', 'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('safeguarding_concern_reports')->insert([
            'file_path' => 'safeguarding-reports/2026/12/missing.pdf.enc', 'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $migration->up();

        $this->assertFalse(Schema::hasColumn('safeguarding_concern_reports', 'file_path'));
        $this->assertSame([$kept], DB::table('safeguarding_concern_reports')->pluck('id')->all());
        $raw = DB::table('safeguarding_concern_reports')->value('encrypted_pdf');
        $this->assertSame($encrypted, $raw, 'copied as it was, never decrypted');
        $this->assertStringNotContainsString('Zebra', $raw);
        $this->assertSame('%PDF-1.4 Zebra-Quartz-7731', SafeguardingConcernReport::find($kept)->pdf());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_it_rolls_back_to_files(): void
    {
        Storage::fake('local');
        $report = SafeguardingConcernReport::storePdf('%PDF-1.4 x', now());

        $this->migration()->down();

        $path = DB::table('safeguarding_concern_reports')->where('id', $report->id)->value('file_path');
        $this->assertSame('%PDF-1.4 x', Crypt::decryptString(Storage::disk('local')->get($path)));
        $this->assertFalse(Schema::hasColumn('safeguarding_concern_reports', 'encrypted_pdf'));
    }
}
