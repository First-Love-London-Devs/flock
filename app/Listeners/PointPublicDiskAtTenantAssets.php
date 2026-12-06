<?php

namespace App\Listeners;

use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\RevertedToCentralContext;
use Stancl\Tenancy\Events\TenancyBootstrapped;

/**
 * Each church's files live in its own storage folder (storage/tenant<id>/app/public),
 * but the public disk's URL is APP_URL/storage, whose symlink points at the
 * central folder. So logos and member photos came back 404 in the web admin.
 * Inside a church, point the disk's URL at the church's own asset route
 * (/tenancy/assets/...), which serves from that church's folder.
 */
class PointPublicDiskAtTenantAssets
{
    private static ?string $centralUrl = null;

    public function handle(TenancyBootstrapped|RevertedToCentralContext $event): void
    {
        if ($event instanceof TenancyBootstrapped) {
            static::$centralUrl ??= config('filesystems.disks.public.url');
            config(['filesystems.disks.public.url' => rtrim(route('stancl.tenancy.asset', ['path' => '']), '/')]);
        } elseif (static::$centralUrl !== null) {
            config(['filesystems.disks.public.url' => static::$centralUrl]);
        }

        Storage::forgetDisk('public');
    }
}
