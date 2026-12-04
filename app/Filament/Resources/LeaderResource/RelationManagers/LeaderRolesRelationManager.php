<?php

namespace App\Filament\Resources\LeaderResource\RelationManagers;

use App\Filament\Resources\LeaderRoleResource;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class LeaderRolesRelationManager extends RelationManager
{
    protected static string $relationship = 'leaderRoles';

    protected static ?string $title = 'Roles';

    public function form(Form $form): Form
    {
        return $form->columns(1)->schema(
            LeaderRoleResource::roleFields(fn () => $this->getOwnerRecord()->getKey()),
        );
    }

    protected function canEdit(Model $record): bool
    {
        return LeaderRoleResource::canEdit($record);
    }

    protected function canDelete(Model $record): bool
    {
        return LeaderRoleResource::canDelete($record);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('roleDefinition.name')
                    ->label('Role')
                    ->badge(),
                Tables\Columns\TextColumn::make('group.name')
                    ->label('Group')
                    ->default('—'),
                Tables\Columns\IconColumn::make('is_active')
                    ->boolean(),
                Tables\Columns\TextColumn::make('assigned_at')
                    ->dateTime(),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->label('Add Role')
                    ->mutateFormDataUsing(function (array $data) {
                        $data['assigned_at'] = now();

                        return $data;
                    }),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                LeaderRoleResource::removeAction(),
            ]);
    }
}
