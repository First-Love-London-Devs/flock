<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSafeguardingConcernRequest;
use App\Models\SafeguardingConcernReport;
use App\Support\Safeguarding\ConcernReportAccess;
use App\Support\Safeguarding\ConcernReportSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The safeguarding concern report, the same as Poimen's.
 *
 * The answers go straight into an encrypted PDF on private storage. Nothing
 * else keeps them: no database column, no log line, no copy for the person who
 * sent it. The Safeguarding Lead is told a report has arrived, and nothing about what is in it.
 */
class SafeguardingConcernController extends Controller
{
    public function access(Request $request): JsonResponse
    {
        $leader = $request->user('sanctum');

        return response()->json([
            'success' => true,
            'data' => [
                'can_submit' => ConcernReportAccess::canSubmit($leader),
                'can_review' => ConcernReportAccess::canReview($leader),
                'emergency_number' => ConcernReportAccess::emergencyNumber(),
            ],
        ]);
    }

    public function store(StoreSafeguardingConcernRequest $request): JsonResponse
    {
        if (! ConcernReportSubmission::submit($request->validated(), ConcernReportSubmission::VIA_APP)) {
            return response()->json([
                'success' => false,
                'message' => 'Your report could not be sent. Nothing has been saved. Please try again, and if it keeps failing, phone your Designated Safeguarding Lead.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Thank you. Your report has been sent to the Designated Safeguarding Lead.',
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyUnlessReviewer($request)) {
            return $denied;
        }

        $reports = SafeguardingConcernReport::query()
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (SafeguardingConcernReport $r) => [
                'id' => $r->id,
                'received_at' => $r->received_at?->toIso8601String(),
                'opened_at' => $r->opened_at?->toIso8601String(),
            ]);

        return response()->json(['success' => true, 'data' => $reports]);
    }

    public function pdf(Request $request, int $id)
    {
        if ($denied = $this->denyUnlessReviewer($request)) {
            return $denied;
        }

        $report = SafeguardingConcernReport::find($id);
        $disk = Storage::disk(config('safeguarding.report_disk'));

        if (! $report || ! $disk->exists($report->file_path)) {
            return response()->json(['success' => false, 'message' => 'Report not found'], 404);
        }

        $bytes = Crypt::decryptString($disk->get($report->file_path));

        if ($report->opened_at === null) {
            $report->forceFill(['opened_at' => now()])->save();
        }

        return response($bytes, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="safeguarding-report-'.$report->id.'.pdf"',
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyUnlessReviewer($request)) {
            return $denied;
        }

        $report = SafeguardingConcernReport::find($id);
        if (! $report) {
            return response()->json(['success' => false, 'message' => 'Report not found'], 404);
        }

        Storage::disk(config('safeguarding.report_disk'))->delete($report->file_path);
        $report->delete();

        return response()->json(['success' => true]);
    }

    private function denyUnlessReviewer(Request $request): ?JsonResponse
    {
        if (ConcernReportAccess::canReview($request->user('sanctum'))) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'You do not have permission to see safeguarding reports',
        ], 403);
    }
}
