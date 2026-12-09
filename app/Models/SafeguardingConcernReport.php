<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Where a submitted safeguarding concern report's PDF is, and whether the
 * Safeguarding Lead has opened it. Deliberately holds no case details: the
 * report itself lives only in the encrypted PDF (config/safeguarding.php).
 * Not soft deleted: a deleted report is gone, file and all.
 */
class SafeguardingConcernReport extends Model
{
    protected $fillable = ['file_path', 'received_at', 'opened_at'];

    protected $hidden = ['file_path'];

    protected $casts = [
        'received_at' => 'datetime',
        'opened_at' => 'datetime',
    ];
}
