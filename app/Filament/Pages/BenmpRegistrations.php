<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Support\Benmp\Benmp;
use App\Support\Benmp\BenmpCsv;
use App\Support\Benmp\BenmpResponses;
use App\Support\Benmp\BenmpSearch;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\Response;

/**
 * The BENMP partner registrations, grouped by gathering service, with the
 * All / Already a partner / New filter, one search box and CSV export (the
 * Poimen BENMP Admin page, for this tenant).
 *
 * Shown only where BENMP is switched on, and only to a church-wide admin
 * (no scope group): the registrations carry phone numbers and pledged
 * amounts and are not tied to any one branch's part of the tree.
 */
class BenmpRegistrations extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-hand-raised';

    protected static ?string $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'BENMP Registrations';

    protected static ?int $navigationSort = 30;

    protected static ?string $title = 'BENMP Partner Registrations';

    protected static ?string $slug = 'benmp-registrations';

    protected static string $view = 'filament.pages.benmp-registrations';

    #[Url]
    public string $search = '';

    #[Url]
    public string $partner = 'all';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return Benmp::enabled() && $user instanceof User && $user->scope_group_id === null && ! $user->hasOversightAccess();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function setPartner(string $partner): void
    {
        $this->partner = in_array($partner, BenmpResponses::PARTNER_FILTERS, true) ? $partner : 'all';
    }

    public function getDataProperty(): array
    {
        return BenmpResponses::build(mb_substr($this->search, 0, BenmpSearch::MAX_LENGTH), $this->partner);
    }

    public function export(): Response
    {
        abort_unless(static::canAccess(), 403);

        return BenmpCsv::download(mb_substr($this->search, 0, BenmpSearch::MAX_LENGTH), $this->partner);
    }
}
