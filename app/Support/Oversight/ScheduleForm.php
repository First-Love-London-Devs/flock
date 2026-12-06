<?php

namespace App\Support\Oversight;

use App\Filament\Resources\AttendanceScheduleResource;
use App\Models\RoleDefinition;
use Filament\Forms;

/**
 * The attendance schedule fields from the Attendance Reminders form, minus
 * the Stream picker: on the Oversight page the church is already chosen.
 */
class ScheduleForm
{
    /** @return array<int, Forms\Components\Component> */
    public static function fields(): array
    {
        return [
            Forms\Components\Grid::make(2)->schema([
                Forms\Components\Select::make('role_definition_id')
                    ->label('Notify role')
                    ->options(fn () => RoleDefinition::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->helperText('Everyone holding this role in the church gets the reminder.')
                    ->searchable()
                    ->required(),
                Forms\Components\Select::make('day_of_week')
                    ->label('Service day')
                    ->options(AttendanceScheduleResource::DAYS)
                    ->required(),
                Forms\Components\TimePicker::make('start_time')
                    ->label('From')
                    ->seconds(false)
                    ->required(),
                Forms\Components\TimePicker::make('end_time')
                    ->label('Until')
                    ->seconds(false)
                    ->after('start_time')
                    ->required(),
                Forms\Components\Toggle::make('is_active')
                    ->label('Active')
                    ->default(true),
            ]),
        ];
    }
}
