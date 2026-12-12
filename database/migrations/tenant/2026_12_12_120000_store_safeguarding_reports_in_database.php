<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/*
 * Safeguarding concern reports move from encrypted PDF files on the church's
 * private disk into this table. The column holds exactly what the file held:
 * the PDF encrypted with the app key (Crypt::encryptString), so it is never
 * plain text in the database, a dump or a backup.
 *
 * Any report already on disk is copied in as it is (still encrypted, never
 * decrypted here) and its file deleted. None are expected: no church has a
 * Safeguarding Lead yet, so no report could have been sent.
 */
return new class extends Migration
{
    private const DISK = 'local';

    public function up(): void
    {
        Schema::table('safeguarding_concern_reports', function (Blueprint $table) {
            $table->longText('encrypted_pdf')->nullable()->after('id');
        });

        $disk = Storage::disk(self::DISK);
        $moved = [];

        foreach (DB::table('safeguarding_concern_reports')->whereNotNull('file_path')->get(['id', 'file_path']) as $row) {
            if (! $disk->exists($row->file_path)) {
                // A row whose file is already gone has no report left to keep.
                DB::table('safeguarding_concern_reports')->where('id', $row->id)->delete();

                continue;
            }

            DB::table('safeguarding_concern_reports')
                ->where('id', $row->id)
                ->update(['encrypted_pdf' => $disk->get($row->file_path)]);
            $moved[] = $row->file_path;
        }

        Schema::table('safeguarding_concern_reports', function (Blueprint $table) {
            $table->dropColumn('file_path');
        });

        // Files go only once every report is safely in the table.
        foreach ($moved as $path) {
            $disk->delete($path);
        }
    }

    public function down(): void
    {
        Schema::table('safeguarding_concern_reports', function (Blueprint $table) {
            $table->string('file_path')->nullable()->after('id');
        });

        $disk = Storage::disk(self::DISK);

        foreach (DB::table('safeguarding_concern_reports')->whereNotNull('encrypted_pdf')->get(['id', 'received_at']) as $row) {
            $path = 'safeguarding-reports/'.date('Y/m', strtotime((string) $row->received_at)).'/'.\Illuminate\Support\Str::uuid().'.pdf.enc';
            $disk->put($path, DB::table('safeguarding_concern_reports')->where('id', $row->id)->value('encrypted_pdf'));
            DB::table('safeguarding_concern_reports')->where('id', $row->id)->update(['file_path' => $path]);
        }

        Schema::table('safeguarding_concern_reports', function (Blueprint $table) {
            $table->dropColumn('encrypted_pdf');
        });
    }
};
