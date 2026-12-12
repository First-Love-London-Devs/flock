<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * One submitted safeguarding concern report. The report itself is the PDF,
 * kept in `encrypted_pdf` encrypted with the app key and never decrypted
 * except to hand it to the Safeguarding Lead. No other column holds a case
 * detail. Not soft deleted: a deleted report is gone.
 */
class SafeguardingConcernReport extends Model
{
    protected $fillable = ['received_at', 'opened_at'];

    /** Never serialised: not in JSON, not in a toArray() that might be logged. */
    protected $hidden = ['encrypted_pdf'];

    protected $casts = [
        'received_at' => 'datetime',
        'opened_at' => 'datetime',
    ];

    /** The columns that are safe to load for a list: everything but the report. */
    public const LIST_COLUMNS = ['id', 'received_at', 'opened_at'];

    public static function storePdf(string $bytes, \DateTimeInterface $receivedAt): self
    {
        $report = new self(['received_at' => $receivedAt]);
        $report->forceFill(['encrypted_pdf' => Crypt::encryptString($bytes)])->save();

        return $report;
    }

    public function pdf(): string
    {
        return Crypt::decryptString((string) $this->getRawOriginal('encrypted_pdf'));
    }
}
