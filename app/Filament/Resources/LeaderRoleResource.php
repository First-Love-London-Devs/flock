<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\ScopesToAdminGroup;
use App\Filament\Resources\LeaderRoleResource\Pages;
use App\Models\Group;
use App\Models\Leader;
use App\Models\LeaderRole;
use App\Models\RoleDefinition;
use App\Models\User;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Who holds which role, and for which group.
 *
 * This hands out and takes back roles. The role types themselves (names, slugs,
 * levels) are not editable here: permission checks across the API match on them.
 */
class LeaderRoleResource extends Resource
{
    use ScopesToAdminGroup;

    protected static ?string $model = LeaderRole::class;

    protected static ?string $slug = 'roles';

    protected static ?string $modelLabel = 'role';

    protected static ?string $navigationLabel = 'Roles';

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationGroup = 'People';

    /**
     * A role belongs to the country its group is in. One whose group is gone
     * still has to be seen by whoever can repair it, so it is claimed by the
     * country the deleted group sat in, or else the one its leader's member is
     * in. Same reasoning as LeaderResource, which this follows.
     */
    protected static function applyGroupScope(Builder $query): Builder
    {
        $ids = User::currentScopeIds();

        if ($ids === null) {
            return $query;
        }

        return $query
            // Tenant-wide accounts are managed by the group-wide login only.
            ->whereDoesntHave('leader.leaderRoles', fn (Builder $r) => $r
                ->where('is_active', true)
                ->whereNull('group_id')
                ->whereHas('roleDefinition', fn (Builder $d) => $d->where('permission_level', RoleDefinition::TOP_LEVEL)))
            ->where(fn (Builder $q) => $q
                ->whereIn('leader_roles.group_id', $ids->merge(static::deletedGroupIdsUnder($ids)))
                ->orWhere(fn (Builder $q2) => $q2
                    ->whereDoesntHave('group')
                    ->whereHas('leader.member.groups', fn (Builder $g) => $g->whereIn('groups.id', $ids)))
                // Nobody can claim them, so everyone sees them rather than nobody.
                ->orWhere(fn (Builder $q3) => $q3
                    ->whereDoesntHave('leader.leaderRoles', fn (Builder $r) => $r->whereNotNull('group_id'))
                    ->whereDoesntHave('leader.member.groups')));
    }

    /** Deleted groups that sat somewhere beneath the given live ones. */
    protected static function deletedGroupIdsUnder(Collection $ids): Collection
    {
        $found = collect();
        $parents = $ids;

        while ($parents->isNotEmpty()) {
            $parents = Group::onlyTrashed()
                ->whereIn('parent_id', $parents)
                ->whereNotIn('id', $found)
                ->pluck('id');
            $found = $found->merge($parents);
        }

        return $found;
    }

    /**
     * Roles the Oversight and Overseer roles may never hand out, change or take back, on top of
     * the church-wide ones: making someone an admin is not theirs to do.
     */
    public const OVERSEER_WITHHELD_SLUGS = ['admin'];

    /**
     * Country admins and both oversight roles handle group roles only. Church-wide ones
     * (top level, or groupless like benmp-admin) stay with the group-wide admin.
     */
    protected static function groupRolesOnly(): bool
    {
        return User::currentScopeIds() !== null || User::currentHasOversightAccess();
    }

    /** A country admin, Oversight or Overseer can see a church-wide role but not change or remove it. */
    public static function canManage(Model $record): bool
    {
        $type = $record->roleDefinition;

        if (User::currentHasOversightAccess() && in_array($type?->slug, self::OVERSEER_WITHHELD_SLUGS, true)) {
            return false;
        }

        return ! static::groupRolesOnly() || ! $type?->isChurchWide();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canManage($record) && parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return static::canManage($record) && parent::canDelete($record);
    }

    /** The role types the signed-in admin may hand out. */
    public static function grantableRoles(): Builder
    {
        return RoleDefinition::query()->active()
            ->when(static::groupRolesOnly(), fn (Builder $q) => $q->whereNot(fn (Builder $n) => $n->churchWide()))
            ->when(User::currentHasOversightAccess(), fn (Builder $q) => $q->whereNotIn('slug', self::OVERSEER_WITHHELD_SLUGS))
            ->orderByDesc('permission_level')
            ->orderBy('name');
    }

    public static function form(Form $form): Form
    {
        return $form->columns(1)->schema([
            Forms\Components\Select::make('leader_id')
                ->label('Leader')
                ->options(fn (?LeaderRole $record) => $record
                    ? [$record->leader_id => static::leaderName($record->leader)]
                    : LeaderResource::getEloquentQuery()->with('member')->get()
                        ->mapWithKeys(fn (Leader $leader) => [$leader->id => static::leaderName($leader)])
                        ->sort())
                ->searchable()
                ->required()
                ->disabledOn('edit')
                ->rule(fn (?LeaderRole $record) => function (string $attribute, $value, Closure $fail) use ($record) {
                    // The leader is fixed on edit, and one whose only group was
                    // deleted is missing from the Leaders list until repaired.
                    if (! $record && ! LeaderResource::getEloquentQuery()->whereKey($value)->exists()) {
                        $fail('Pick a leader from the list.');
                    }
                }),
            ...static::roleFields(fn (Forms\Get $get, ?LeaderRole $record) => $record?->leader_id ?? $get('leader_id')),
        ]);
    }

    /**
     * The role and group fields, shared with the Roles tab on a leader's own
     * page so the two cannot drift apart on what an admin may hand out.
     *
     * @param  Closure  $leaderId  resolves the leader the role is for
     */
    public static function roleFields(Closure $leaderId): array
    {
        $role = fn (Forms\Get $get) => RoleDefinition::find($get('role_definition_id'));

        // No group means everything, so it has to be chosen, never left blank.
        $wholeChurch = fn (Forms\Get $get) => $role($get)?->isGroupless()
            || ($role($get)?->isChurchWide() && $get('whole_church'));

        return [
            Forms\Components\Select::make('role_definition_id')
                ->label('Role')
                ->options(fn () => static::grantableRoles()->pluck('name', 'id'))
                ->getOptionLabelUsing(fn ($value) => RoleDefinition::find($value)?->name)
                ->live()
                ->required()
                ->rule(fn (?Model $record) => function (string $attribute, $value, Closure $fail) use ($record) {
                    // Keeping a role type that has since been switched off is fine.
                    $unchanged = $record instanceof LeaderRole && (int) $value === $record->role_definition_id;

                    if (! $unchanged && ! static::grantableRoles()->whereKey($value)->exists()) {
                        $fail('You cannot give out this role.');
                    }
                })
                ->rule(fn (Forms\Get $get, ?Model $record, Forms\Components\Component $component) => function (string $attribute, $value, Closure $fail) use ($get, $record, $component, $leaderId, $wholeChurch) {
                    $taken = LeaderRole::query()
                        ->where('leader_id', $component->evaluate($leaderId))
                        ->where('role_definition_id', $value)
                        ->where('group_id', $wholeChurch($get) ? null : $get('group_id'))
                        ->when($record instanceof LeaderRole, fn (Builder $q) => $q->whereKeyNot($record->getKey()))
                        ->exists();

                    if ($taken) {
                        $fail('They already have this role for that group.');
                    }
                }),
            Forms\Components\Toggle::make('whole_church')
                ->label('Covers the whole church')
                ->helperText('Every country and every group. Leave off to pick one group.')
                ->afterStateHydrated(fn (Forms\Components\Toggle $component, ?Model $record) => $component
                    ->state($record instanceof LeaderRole && $record->group_id === null))
                ->visible(fn (Forms\Get $get) => $role($get)?->isChurchWide() && ! $role($get)->isGroupless())
                ->live()
                ->dehydrated(false),
            Forms\Components\Select::make('group_id')
                ->label('Group')
                // Confined to the signed-in admin's own country.
                ->options(fn () => GroupResource::confineOptions(Group::query())
                    ->with('parent')->orderBy('name')->get()
                    ->mapWithKeys(fn (Group $group) => [
                        $group->id => $group->name.($group->parent ? " ({$group->parent->name})" : ''),
                    ]))
                // A deleted group cannot be kept: clear it so a new one is picked.
                ->afterStateHydrated(function (Forms\Components\Select $component, $state) {
                    if ($state && ! Group::whereKey($state)->exists()) {
                        $component->state(null);
                    }
                })
                ->helperText(fn (?Model $record) => $record instanceof LeaderRole && $record->problem() === 'Group deleted'
                    ? 'Their old group, '.($record->groupWithDeleted?->name ?? 'now gone').', was deleted. Pick the one they lead now.'
                    : null)
                ->searchable()
                ->hidden($wholeChurch)
                ->dehydratedWhenHidden()
                ->dehydrateStateUsing(fn ($state, Forms\Get $get) => $wholeChurch($get) ? null : $state)
                // Conditional because a field dehydrated when hidden is validated too.
                ->required(fn (Forms\Get $get) => ! $wholeChurch($get))
                ->rule(fn () => function (string $attribute, $value, Closure $fail) {
                    if (! GroupResource::confineOptions(Group::query())->whereKey($value)->exists()) {
                        $fail('Pick a group from the list.');
                    }
                }),
            Forms\Components\Toggle::make('is_active')
                ->label('Active')
                ->helperText('Switch off to pause the role without removing it.')
                ->default(true)
                ->hiddenOn('create'),
        ];
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->columns(2)->schema([
            Infolists\Components\TextEntry::make('leader')
                ->state(fn (LeaderRole $record) => static::leaderName($record->leader)),
            Infolists\Components\TextEntry::make('leader.username')->label('Username'),
            Infolists\Components\TextEntry::make('roleDefinition.name')->label('Role'),
            Infolists\Components\TextEntry::make('group')
                ->state(fn (LeaderRole $record) => static::groupLabel($record)),
            Infolists\Components\TextEntry::make('leader.member.phone_number')->label('Phone')->placeholder('Not given'),
            Infolists\Components\TextEntry::make('assigned_at')->label('Given on')->date('j M Y')->placeholder('Not recorded'),
            Infolists\Components\TextEntry::make('status')
                ->state(fn (LeaderRole $record) => static::status($record))
                ->badge()
                ->color(fn (LeaderRole $record) => $record->problem() ? 'danger' : 'gray'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['leader.member', 'roleDefinition', 'groupWithDeleted']))
            ->columns([
                Tables\Columns\TextColumn::make('leader')
                    ->state(fn (LeaderRole $record) => static::leaderName($record->leader))
                    ->weight('medium')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('leader', fn (Builder $l) => $l
                        ->where('username', 'like', "%{$search}%")
                        ->orWhereHas('member', function (Builder $m) use ($search) {
                            // Every word has to match, so a full name works too.
                            foreach (preg_split('/\s+/', trim($search)) as $word) {
                                $m->where(fn (Builder $w) => $w
                                    ->where('first_name', 'like', "%{$word}%")
                                    ->orWhere('last_name', 'like', "%{$word}%"));
                            }
                        }))),
                Tables\Columns\TextColumn::make('roleDefinition.name')
                    ->label('Role')
                    ->badge()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('group')
                    ->state(fn (LeaderRole $record) => static::groupLabel($record))
                    ->searchable(query: fn (Builder $query, string $search) => $query
                        ->whereHas('groupWithDeleted', fn (Builder $g) => $g->where('name', 'like', "%{$search}%"))),
                Tables\Columns\TextColumn::make('status')
                    ->state(fn (LeaderRole $record) => static::status($record))
                    ->badge()
                    ->color(fn (LeaderRole $record) => $record->problem() ? 'danger' : 'gray'),
            ])
            ->defaultSort(fn (Builder $query) => $query
                ->orderBy(Leader::query()
                    ->join('members', 'members.id', '=', 'leaders.member_id')
                    ->selectRaw("concat(members.first_name, ' ', members.last_name)")
                    ->whereColumn('leaders.id', 'leader_roles.leader_id'))
                ->orderBy('leader_roles.leader_id')
                ->orderBy('leader_roles.id'))
            ->groups([
                Tables\Grouping\Group::make('role_definition_id')
                    ->label('Role')
                    ->titlePrefixedWithLabel(false)
                    ->getTitleFromRecordUsing(fn (LeaderRole $record) => $record->roleDefinition?->name)
                    ->orderQueryUsing(fn (Builder $query) => $query
                        ->orderByDesc(RoleDefinition::select('permission_level')->whereColumn('role_definitions.id', 'leader_roles.role_definition_id'))
                        ->orderBy('leader_roles.role_definition_id')),
            ])
            // The page's "By role" tab switches this on.
            ->groupingSettingsHidden()
            ->filters([
                Tables\Filters\SelectFilter::make('role_definition_id')
                    ->label('Role')
                    ->relationship('roleDefinition', 'name'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->modalHeading(fn (LeaderRole $record) => static::leaderName($record->leader)),
                Tables\Actions\EditAction::make()
                    ->modalHeading('Change role'),
                static::removeAction(),
            ])
            ->emptyStateHeading('No roles here')
            ->emptyStateDescription('Give a leader a role and it will show here.');
    }

    /** Taking a role back, always behind a confirmation. Shared like roleFields(). */
    public static function removeAction(): Tables\Actions\DeleteAction
    {
        return Tables\Actions\DeleteAction::make()
            ->label('Remove')
            ->modalHeading('Remove this role?')
            ->modalDescription(function (LeaderRole $record) {
                $name = static::leaderName($record->leader);
                $text = "{$name} will no longer be {$record->roleDefinition?->name} (".static::groupLabel($record).'). They stay on the system and keep their login.';

                // A group's own "leader" field gives access by itself.
                return $record->group && $record->group->leader_id === $record->leader_id
                    ? "{$text} They are also set as the leader of {$record->group->name} on the Groups page, so change that too."
                    : $text;
            })
            ->modalSubmitActionLabel('Remove role')
            ->successNotificationTitle('Role removed');
    }

    public static function leaderName(?Leader $leader): string
    {
        return $leader?->member?->full_name ?? $leader?->username ?? 'Unknown';
    }

    public static function groupLabel(LeaderRole $record): string
    {
        return $record->groupWithDeleted?->name
            ?? ($record->problem() ? 'None' : 'Whole church');
    }

    protected static function status(LeaderRole $record): string
    {
        return $record->problem() ?? ($record->is_active ? 'Active' : 'Off');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageLeaderRoles::route('/')];
    }
}
