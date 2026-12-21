<?php

namespace App\Filament\Resources\Patients;

use App\Enums\AppointmentStatus;
use App\Filament\Resources\Patients\Pages\ListPatients;
use App\Filament\Resources\Patients\Pages\ViewPatient;
use App\Filament\Resources\Patients\RelationManagers\AppointmentsRelationManager;
use App\Models\Appointment;
use App\Models\Patient;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PatientResource extends Resource
{
    protected static ?string $model = Patient::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'المرضى';

    protected static ?string $modelLabel = 'مريض';

    protected static ?string $pluralModelLabel = 'المرضى';

    protected static ?int $navigationSort = 6;

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات المريض')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name')->label('الاسم'),
                        TextEntry::make('phone')->label('رقم الموبايل')->extraAttributes(['dir' => 'ltr']),
                        TextEntry::make('national_id')->label('الرقم القومي')->placeholder('—'),
                        TextEntry::make('notes')->label('ملاحظات')->placeholder('—')->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'appointments' => fn ($q) => $q
                    ->where('status', '!=', AppointmentStatus::Cancelled->value)
                    ->with(['doctor.specialty', 'items'])
                    ->orderByDesc('appointment_date')
                    ->orderByDesc('id'),
            ]))
            ->columns([
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->label('رقم الموبايل')
                    ->searchable()
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('specialties_summary')
                    ->label('التخصص')
                    ->getStateUsing(function (Patient $record): string {
                        $specs = $record->appointments
                            ->map(fn (Appointment $a): string => $a->doctor?->specialty?->name ?? $a->type->getLabel())
                            ->filter()
                            ->unique()
                            ->values();

                        return $specs->isNotEmpty() ? $specs->implode('، ') : '—';
                    })
                    ->badge()
                    ->color('info'),
                TextColumn::make('services_summary')
                    ->label('الخدمات / الكشوفات')
                    ->getStateUsing(function (Patient $record): string {
                        $items = $record->appointments
                            ->flatMap(function (Appointment $a) {
                                $names = $a->items->pluck('item_name_snapshot');
                                if ($names->isEmpty() && filled($a->prosthetic_description)) {
                                    return collect([$a->prosthetic_description]);
                                }

                                return $names;
                            })
                            ->filter()
                            ->unique()
                            ->values();

                        return $items->isNotEmpty() ? $items->implode('، ') : '—';
                    })
                    ->limit(45)
                    ->tooltip(fn (TextColumn $column): ?string => $column->getState()),
                TextColumn::make('appointments_count')
                    ->label('عدد الحجوزات')
                    ->counts('appointments')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('تاريخ التسجيل')
                    ->date('Y-m-d')
                    ->sortable(),
            ])
            ->recordActions([
                ViewAction::make()->label('عرض'),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            AppointmentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPatients::route('/'),
            'view' => ViewPatient::route('/{record}'),
        ];
    }
}
