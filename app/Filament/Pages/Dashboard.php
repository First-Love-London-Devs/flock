<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HiddenFromOverseers;
use Filament\Pages\Dashboard as BaseDashboard;

/**
 * Filament's dashboard, closed to Overseers: its widgets are church-wide
 * figures they have no business with, and without it their home page is the
 * first Oversight page.
 */
class Dashboard extends BaseDashboard
{
    use HiddenFromOverseers;
}
