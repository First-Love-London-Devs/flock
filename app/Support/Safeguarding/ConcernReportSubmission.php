<?php

namespace App\Support\Safeguarding;

use App\Models\SafeguardingConcernReport;
use App\Services\PushNotificationService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Turns validated answers into the one thing that is kept: an encrypted PDF on
 * the church's private storage, plus a row with its path and times. Shared by
 * the app form and the public web link so both end in exactly the same place.
 */
class ConcernReportSubmission
{
    public const VIA_APP = 'Flock app';

    public const VIA_WEB = 'Web link (the sender was not signed in to Flock)';

    /** Returns null when the report could not be saved; nothing is left behind then. */
    public static function submit(array $answers, string $via): ?SafeguardingConcernReport
    {
        $now = now();
        $disk = Storage::disk(config('safeguarding.report_disk'));
        $path = config('safeguarding.report_directory').'/'.$now->format('Y/m').'/'.Str::uuid().'.pdf.enc';

        try {
            $bytes = ConcernReportPdf::render($answers, $now, $via);

            if (! $disk->put($path, Crypt::encryptString($bytes))) {
                throw new \RuntimeException('The report file could not be written.');
            }
            unset($bytes);

            $report = SafeguardingConcernReport::create(['file_path' => $path, 'received_at' => $now]);
        } catch (\Throwable $e) {
            $disk->delete($path);
            // The class only: a message could quote an answer.
            Log::error('Safeguarding concern report could not be saved', ['exception' => get_class($e)]);

            return null;
        }

        self::notifyReviewers($report);

        return $report;
    }

    /** No case details: a lock screen is not a confidential place. */
    private static function notifyReviewers(SafeguardingConcernReport $report): void
    {
        try {
            $push = app(PushNotificationService::class);
            foreach (ConcernReportAccess::reviewers() as $leader) {
                $push->sendToLeader(
                    $leader->id,
                    'New safeguarding report',
                    'A new report is waiting for you in Flock.',
                    ['type' => 'safeguarding_concern_report', 'report_id' => $report->id]
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Safeguarding report notification failed', ['exception' => get_class($e)]);
        }
    }
}
