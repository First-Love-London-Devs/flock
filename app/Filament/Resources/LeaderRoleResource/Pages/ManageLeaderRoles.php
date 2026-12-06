<?php

namespace App\Filament\Resources\LeaderRoleResource\Pages;

use App\Filament\Resources\LeaderResource;
use App\Filament\Resources\LeaderRoleResource;
use App\Models\User;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ManageRecords;
use Filament\Tables\Grouping\Group;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class ManageLeaderRoles extends ManageRecords
{
    protected static string $resource = LeaderRoleResource::class;

    protected static ?string $title = 'Roles';

    public function getSubheading(): string|Htmlable|null
    {
        $count = LeaderResource::getEloquentQuery()->whereDoesntHave('leaderRoles')->count();

        if ($count === 0) {
            return null;
        }

        // Neither oversight role can open the Leaders page the link goes to.
        if (User::currentHasOversightAccess()) {
            return $count === 1 ? '1 leader has no role yet.' : "{$count} leaders have no role yet.";
        }

        $url = e(LeaderResource::getUrl('index', ['tableFilters' => ['no_role' => ['isActive' => true]]]));
        $text = $count === 1 ? '1 leader has no role yet.' : "{$count} leaders have no role yet.";

        return new HtmlString("{$text} <a href=\"{$url}\" class=\"underline\">See who</a>");
    }

    public function getTabs(): array
    {
        $broken = LeaderRoleResource::getEloquentQuery()->needsFixing()->count();

        return [
            'leader' => Tab::make('By leader'),
            'role' => Tab::make('By role'),
            'fix' => Tab::make('Needs fixing')
                ->badge($broken ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->needsFixing()),
        ];
    }

    public function getTableGrouping(): ?Group
    {
        return $this->activeTab === 'role' ? $this->getTable()->getGroup('role_definition_id') : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Give a role')
                ->modalHeading('Give a leader a role')
                ->modalSubmitActionLabel('Give role')
                ->createAnother(false)
                ->successNotificationTitle('Role given')
                ->mutateFormDataUsing(fn (array $data) => [...$data, 'assigned_at' => now()]),
        ];
    }
}
