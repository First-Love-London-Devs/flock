<?php

namespace App\Support\Oversight;

use App\Filament\Resources\AttendanceScheduleResource;
use App\Models\RoleDefinition;
use Filament\Forms;

/**
 * The attendance schedule fields from the Attendance Reminders form, minus
 * the Stream picker (the church is already chosen), one row per service.
 *
 * OversightActions::updateSchedule replaces the church's times with these
 * rows, so the form asks for every service, Sunday and midweek.
 */
class ScheduleForm
{
    /** @return array<int, Forms\Components\Component> */
    public static function fields(): array
    {
        return [
            Forms\Components\Repeater::make('services')
                ->label('Services')
                ->addActionLabel('Add another service')
                ->defaultItems(1)
                ->minItems(1)
                ->maxItems(7)
                ->reorderable(false)
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('day_of_week')
                        ->label('Service day')
                        ->options(AttendanceScheduleResource::DAYS)
                        ->default(0)
                        ->required(),
                    Forms\Components\Select::make('role_definition_id')
                        ->label('Notify role')
                        ->options(fn () => RoleDefinition::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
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
                ]),
        ];
    }

    /**
     * The repeater's rows in the shape updateSchedule takes: a plain list of
     * ['day_of_week', 'start_time' (HH:MM), 'end_time' (HH:MM), 'role_definition_id'].
     */
    public static function toSchedule(array $data): array
    {
        return collect($data['services'] ?? [])
            ->map(fn (array $row) => [
                'day_of_week' => (int) $row['day_of_week'],
                'start_time' => substr((string) $row['start_time'], 0, 5),
                'end_time' => substr((string) $row['end_time'], 0, 5),
                'role_definition_id' => (int) $row['role_definition_id'],
            ])
            ->values()
            ->all();
    }
}
