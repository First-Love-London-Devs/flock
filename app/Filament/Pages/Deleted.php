<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HiddenFromOverseers;

use App\Support\DeletedRecords;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

/** Everything that has been deleted, with a way to put it back. */
class Deleted extends Page implements HasTable
{
    use HiddenFromOverseers;
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-trash';

    protected static ?string $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 100;

    protected static ?string $title = 'Deleted';

    protected static string $view = 'filament.pages.deleted';

    #[Locked]
    public string $type = 'members';

    public function mount(): void
    {
        $type = request()->query('type');
        $counts = $this->counts();

        $this->type = is_string($type) && isset(DeletedRecords::TYPES[$type])
            ? $type
            : (array_key_first($counts) ?? 'members');
    }

    /** @return array<string, int> kinds that have something deleted */
    public function counts(): array
    {
        return array_filter(array_map(
            fn (string $type) => DeletedRecords::query($type)->count(),
            array_combine(array_keys(DeletedRecords::TYPES), array_keys(DeletedRecords::TYPES)),
        ));
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => DeletedRecords::query($this->type))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->state(fn (Model $record) => DeletedRecords::name($record))
                    ->weight('medium')
                    ->searchable(query: fn (Builder $query, string $search) => DeletedRecords::search($query, $this->type, $search)),
                Tables\Columns\TextColumn::make('group')
                    ->state(fn (Model $record) => DeletedRecords::group($record))
                    ->placeholder('None'),
                Tables\Columns\TextColumn::make('deleted_at')
                    ->label('Deleted')
                    ->dateTime('j M Y, H:i'),
            ])
            ->actions([
                Tables\Actions\Action::make('restore')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Model $record) => 'Restore '.DeletedRecords::name($record).'?')
                    ->modalDescription('It goes back to where it was, with anything that was deleted along with it.')
                    ->modalSubmitActionLabel('Restore')
                    ->action(fn (Model $record) => $this->restoreRecord($record)),
            ])
            ->emptyStateHeading('Nothing deleted here')
            ->emptyStateIcon('heroicon-o-trash');
    }

    private function restoreRecord(Model $record): void
    {
        // Looked up again so only what this admin may see can be restored.
        $record = DeletedRecords::query($this->type)->findOrFail($record->getKey());
        $problem = $record->restoreProblem();

        if ($problem === null) {
            try {
                DB::transaction(fn () => $record->restore());
            } catch (UniqueConstraintViolationException) {
                $problem = 'Something else has taken its place since it was deleted.';
            }
        }

        $problem === null
            ? Notification::make()->title('Restored')->success()->send()
            : Notification::make()->title("Can't restore this yet")->body($problem)->danger()->send();
    }
}
