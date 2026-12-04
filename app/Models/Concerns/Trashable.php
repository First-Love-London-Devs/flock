<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Deleting moves the record to the admin's Deleted page, where it can be
 * restored.
 *
 * Some records take others with them (a leader takes their roles). Restoring
 * brings back only what went at the same time, not what was removed before.
 */
trait Trashable
{
    use SoftDeletes;

    private ?Carbon $wasDeletedAt = null;

    protected static function bootTrashable(): void
    {
        static::deleted(function (self $record) {
            if (! $record->isForceDeleting()) {
                foreach ($record->deletedTogether() as $relation) {
                    $relation->get()->each->delete();
                }
            }
        });

        static::restoring(function (self $record) {
            $record->wasDeletedAt = $record->deleted_at;
        });

        static::restored(function (self $record) {
            foreach ($record->deletedTogether() as $relation) {
                $relation->onlyTrashed()
                    ->where($relation->getRelated()->getQualifiedDeletedAtColumn(), '>=', $record->wasDeletedAt)
                    ->get()
                    ->reject(fn (Model $child) => $child->restoreProblem() !== null)
                    ->each->restore();
            }
        });
    }

    /** @return HasMany[] what is deleted and restored along with this record */
    protected function deletedTogether(): array
    {
        return [];
    }

    /** Why this cannot be restored right now, in words for the admin, or null. */
    public function restoreProblem(): ?string
    {
        return null;
    }
}
