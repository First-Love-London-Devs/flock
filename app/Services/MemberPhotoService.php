<?php

namespace App\Services;

use App\Models\Member;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * A member's profile photo, kept where the web admin's own upload puts it
 * (the tenant's public disk, member-photos/), so either side sees the other's.
 */
class MemberPhotoService
{
    public const DIRECTORY = 'member-photos';

    /** Shared by every upload endpoint. No SVG: it can carry script. */
    public const RULES = ['photo' => 'required|file|mimes:jpg,jpeg,png,webp|max:8192'];

    public function store(Member $member, UploadedFile $photo): Member
    {
        $old = $this->path($member);
        $path = $photo->store(self::DIRECTORY, 'public');
        abort_if(! $path, 500, 'Could not save the photo.');

        $member->update(['picture' => $path]);

        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return $member;
    }

    public function remove(Member $member): Member
    {
        $old = $this->path($member);
        $member->update(['picture' => null]);

        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return $member;
    }

    /**
     * The stored file, or null. `picture` is a free string the members API
     * accepts, so only a file directly in the photo folder is ever touched.
     */
    public function path(Member $member): ?string
    {
        $picture = (string) $member->picture;

        return preg_match('#^'.self::DIRECTORY.'/[A-Za-z0-9_-]+\.[A-Za-z0-9]+$#', $picture) ? $picture : null;
    }
}
