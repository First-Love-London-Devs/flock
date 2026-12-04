<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\LeaderScopeService;
use App\Services\MemberPhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Photos are personal data, so they are served through the API to a signed-in
 * leader who can already see that member, never from a public link.
 */
class MemberPhotoController extends Controller
{
    public function __construct(
        protected LeaderScopeService $scope,
        protected MemberPhotoService $photos,
    ) {}

    public function show(Request $request, int $id)
    {
        $path = $this->photos->path($this->member($request, $id));
        abort_if(! $path || ! Storage::disk('public')->exists($path), 404);

        // The app adds the file name to the link, so a new photo is a new link.
        return Storage::disk('public')->response($path, null, [
            'Cache-Control' => 'private, max-age=2592000',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, int $id): JsonResponse
    {
        $member = $this->member($request, $id);
        $request->validate(MemberPhotoService::RULES);

        return response()->json([
            'success' => true,
            'data' => $this->photos->store($member, $request->file('photo')),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->photos->remove($this->member($request, $id)),
        ]);
    }

    /** Leaders reach the members in their scope, and always their own record. */
    private function member(Request $request, int $id): Member
    {
        $member = Member::findOrFail($id);

        if ((int) $request->user()->member_id !== $id) {
            $scoped = Member::whereKey($id);
            $this->scope->scopeMembersQuery($scoped);
            abort_unless($scoped->exists(), 403, 'This member is outside your scope.');
        }

        return $member;
    }
}
