<?php

namespace App\Filament\Resources\Appointments;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Appointments\Actions\AppointmentActions;
use App\Filament\Resources\Appointments\Pages\CreateAppointment;
use App\Filament\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Resources\Appointments\Pages\ViewAppointment;
use App\Filament\Resources\Appointments\RelationManagers\PaymentsRelationManager;
use App\Models\Appointment;
use App\Models\Specialty;
use App\Support\Money;
use App\Support\SlotFormatter;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AppointmentResource extends Resource
{
    protected static ?string $model = Appointment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'الحجوزات';

    protected static ?string $modelLabel = 'حجز';

    protected static ?string $pluralModelLabel = 'الحجوزات';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $query = Appointment::query()
            ->where('status', AppointmentStatus::Pending->value);

        $user = auth()->user();
        if ($user) {
            $user->scopeAccessibleAppointments($query);
        }

        $count = $query->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        return $user ? $user->scopeAccessibleAppointments($query) : $query;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('تفاصيل الحجز')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('booking_code')
                            ->label('كود الحجز')
                            ->extraAttributes(['dir' => 'ltr'])
                            ->weight('bold'),
                        TextEntry::make('status')->label('الحالة')->badge(),
                        TextEntry::make('payment_status')->label('حالة الدفع')->badge(),
                        TextEntry::make('type')->label('النوع')->badge(),
                        TextEntry::make('source')->label('المصدر')->badge(),
                        TextEntry::make('patient_name')->label('اسم المريض'),
                        TextEntry::make('patient_phone')
                            ->label('رقم الموبايل')
                            ->extraAttributes(['dir' => 'ltr']),
                        TextEntry::make('doctor.name')
                            ->label('الطبيب')
                            ->placeholder('معمل / سحب منزلي'),
                        TextEntry::make('appointment_date')
                            ->label('التاريخ')
                            ->date('Y-m-d'),
                        TextEntry::make('slot_time')
                            ->label('الموعد')
                            ->formatStateUsing(fn (?string $state): string => SlotFormatter::toArabic12h($state)),
                        TextEntry::make('queue_number')
                            ->label('الدور')
                            ->badge()
                            ->color('info')
                            ->placeholder('—'),
                        TextEntry::make('address')
                            ->label('العنوان')
                            ->placeholder('—')
                            ->columnSpan(2),
                        TextEntry::make('total_piasters')
                            ->label('الإجمالي')
                            ->formatStateUsing(fn (int $state): string => Money::format($state)),
                        TextEntry::make('paid_piasters')
                            ->label('المدفوع')
                            ->formatStateUsing(fn (int $state): string => Money::format($state)),
                        TextEntry::make('remaining_piasters')
                            ->label('المتبقي')
                            ->formatStateUsing(fn (int $state): string => Money::format($state))
                            ->color(fn (int $state): string => $state > 0 ? 'danger' : 'success'),
                        TextEntry::make('preferred_payment_method')
                            ->label('طريقة الدفع المختارة')
                            ->badge()
                            ->placeholder('—'),
                        TextEntry::make('payment_reference_note')
                            ->label('مرجع / رقم التحويل من المريض')
                            ->placeholder('—'),
                        TextEntry::make('dentalLab.name')
                            ->label('شركة التركيبات')
                            ->visible(fn (Appointment $record): bool => $record->dental_lab_id !== null),
                        TextEntry::make('prosthetic_description')
                            ->label('وصف التركيبة')
                            ->visible(fn (Appointment $record): bool => filled($record->prosthetic_description)),
                        TextEntry::make('prosthetic_cost_piasters')
                            ->label('سعر التركيبة / المعمل الخارجي')
                            ->formatStateUsing(fn (int $state): string => Money::format($state))
                            ->visible(fn (Appointment $record): bool => $record->prosthetic_cost_piasters > 0),
                        TextEntry::make('supplies_cost_piasters')
                            ->label('مبلغ المستلزمات المخصوم أولاً')
                            ->formatStateUsing(fn (int $state): string => Money::format($state))
                            ->visible(fn (Appointment $record): bool => $record->supplies_cost_piasters > 0),
                        TextEntry::make('consultation_doctor_share_piasters')
                            ->label('نصيب الطبيب من الكشف')
                            ->formatStateUsing(fn (int $state, Appointment $record): string => Money::format($state) . ($record->consultation_commission_percent ? " ({$record->consultation_commission_percent}%)" : ''))
                            ->visible(fn (Appointment $record): bool => $record->consultation_fee_piasters > 0),
                        TextEntry::make('consultation_center_share_piasters')
                            ->label('نصيب المركز من الكشف')
                            ->formatStateUsing(fn (int $state): string => Money::format($state))
                            ->visible(fn (Appointment $record): bool => $record->consultation_fee_piasters > 0),
                        TextEntry::make('doctor_share_piasters')
                            ->label('نصيب الطبيب (حسب المدفوع)')
                            ->formatStateUsing(function (int $state, Appointment $record): string {
                                $earned = $record->earnedDoctorSharePiasters();
                                if ($record->status === AppointmentStatus::Cancelled) {
                                    return Money::format(0);
                                }
                                if ($record->paid_piasters >= $record->total_piasters) {
                                    return Money::format($earned);
                                }

                                return Money::format($earned) . ' (من أصل ' . Money::format($state) . ' عند السداد الكامل)';
                            })
                            ->visible(fn (Appointment $record): bool => $record->doctor_share_piasters > 0 || $record->doctor_commission_percent !== null),
                        TextEntry::make('center_share_piasters')
                            ->label('نصيب المركز (حسب المدفوع)')
                            ->formatStateUsing(function (int $state, Appointment $record): string {
                                $earned = $record->earnedCenterSharePiasters();
                                if ($record->status === AppointmentStatus::Cancelled) {
                                    return Money::format(0);
                                }
                                if ($record->paid_piasters >= $record->total_piasters) {
                                    return Money::format($earned);
                                }

                                return Money::format($earned) . ' (من أصل ' . Money::format($state) . ' عند السداد الكامل)';
                            })
                            ->visible(fn (Appointment $record): bool => $record->center_share_piasters > 0 || $record->doctor_commission_percent !== null),
                        TextEntry::make('cancel_reason')
                            ->label('سبب الإلغاء')
                            ->visible(fn (Appointment $record): bool => filled($record->cancel_reason))
                            ->columnSpanFull(),
                        TextEntry::make('unpaid_visit_reason')
                            ->label('سبب الدخول بدون سداد كامل')
                            ->visible(fn (Appointment $record): bool => filled($record->unpaid_visit_reason))
                            ->columnSpanFull(),
                        TextEntry::make('notes')
                            ->label('ملاحظات')
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),

                Section::make('البنود')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->label('')
                            ->columns(3)
                            ->schema([
                                TextEntry::make('item_name_snapshot')->label('البند'),
                                TextEntry::make('item_type')->label('النوع')->badge(),
                                TextEntry::make('line_total_piasters')
                                    ->label('القيمة')
                                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll('30s')
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['doctor.specialty', 'items.service.specialty']))
            ->columns([
                TextColumn::make('booking_code')
                    ->label('الكود')
                    ->searchable()
                    ->sortable()
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('queue_number')
                    ->label('الدور')
                    ->badge()
                    ->color('info')
                    ->sortable(),
                TextColumn::make('patient_name')
                    ->label('المريض')
                    ->searchable(),
                TextColumn::make('patient_phone')
                    ->label('الموبايل')
                    ->searchable()
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('type')
                    ->label('النوع')
                    ->badge(),
                TextColumn::make('specialty_display')
                    ->label('التخصص')
                    ->badge()
                    ->color('gray')
                    ->getStateUsing(fn (Appointment $record): string => $record->doctor?->specialty?->name
                        ?? $record->items->first(fn ($item): bool => $item->service?->specialty !== null)?->service?->specialty?->name
                        ?? '—'),
                TextColumn::make('doctor_or_items')
                    ->label('الطبيب / الخدمة')
                    ->getStateUsing(fn (Appointment $record): string => $record->doctor
                        ? $record->doctor->name
                        : ($record->items->pluck('item_name_snapshot')->implode('، ') ?: '—'))
                    ->limit(35),
                TextColumn::make('appointment_date')
                    ->label('التاريخ')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('slot_time')
                    ->label('الموعد')
                    ->sortable()
                    ->formatStateUsing(fn (?string $state): string => SlotFormatter::toArabic12h($state)),
                TextColumn::make('total_piasters')
                    ->label('الإجمالي')
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('paid_piasters')
                    ->label('المدفوع')
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('remaining_piasters')
                    ->label('المتبقي')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'success'),
                TextColumn::make('payment_status')
                    ->label('الدفع')
                    ->badge(),
                TextColumn::make('preferred_payment_method')
                    ->label('طريقة الحجز')
                    ->badge()
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('payment_reference_note')
                    ->label('مرجع التحويل')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->label('الحالة')
                    ->badge(),
                TextColumn::make('source')
                    ->label('المصدر')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('الحالة')
                    ->options(AppointmentStatus::class),
                SelectFilter::make('payment_status')
                    ->label('حالة الدفع')
                    ->options(PaymentStatus::class),
                SelectFilter::make('type')
                    ->label('النوع')
                    ->options(AppointmentType::class),
                SelectFilter::make('specialty_id')
                    ->label('التخصص')
                    ->searchable()
                    ->options(function (): array {
                        $allowed = auth()->user()?->allowedSpecialtyIds();

                        return Specialty::query()
                            ->when($allowed !== null, fn (Builder $q) => $q->whereIn('id', empty($allowed) ? [0] : $allowed))
                            ->orderBy('sort_order')
                            ->pluck('name', 'id')
                            ->all();
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        $specialtyId = $data['value'] ?? null;
                        if (blank($specialtyId)) {
                            return $query;
                        }

                        $id = (int) $specialtyId;

                        return $query->where(function (Builder $q) use ($id): void {
                            $q->whereHas('doctor', fn (Builder $dq) => $dq->where('specialty_id', $id))
                                ->orWhereHas('items.service', fn (Builder $sq) => $sq->where('specialty_id', $id));
                        });
                    }),
                SelectFilter::make('doctor_id')
                    ->label('الطبيب')
                    ->relationship(
                        'doctor',
                        'name',
                        function (Builder $query): Builder {
                            $allowed = auth()->user()?->allowedSpecialtyIds();

                            return $allowed !== null
                                ? $query->whereIn('specialty_id', empty($allowed) ? [0] : $allowed)
                                : $query;
                        },
                    ),
                Filter::make('today')
                    ->label('حجوزات اليوم')
                    ->query(fn (Builder $query): Builder => $query->whereDate('appointment_date', today('Africa/Cairo'))),
                Filter::make('upcoming')
                    ->label('الحجوزات القادمة')
                    ->query(fn (Builder $query): Builder => $query->whereDate('appointment_date', '>=', today('Africa/Cairo'))),
            ])
            ->recordActions([
                AppointmentActions::confirm(),
                AppointmentActions::recordPayment(),
                AppointmentActions::markVisited(),
                AppointmentActions::reschedule(),
                AppointmentActions::cancel(),
                AppointmentActions::whatsapp(),
                AppointmentActions::reminderWhatsapp(),
                AppointmentActions::printReceipt(),
                ViewAction::make()->label('عرض'),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            PaymentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAppointments::route('/'),
            'create' => CreateAppointment::route('/create'),
            'view' => ViewAppointment::route('/{record}'),
        ];
    }
}
