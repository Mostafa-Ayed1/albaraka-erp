<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManageSettings extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'الإعدادات';

    protected static ?string $title = 'إعدادات المركز والحجز';

    protected static ?int $navigationSort = 9;

    protected string $view = 'filament.pages.manage-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'topbar_visible' => Setting::getBool('topbar_visible', false),
            'topbar_message' => Setting::getValue('topbar_message', ''),
            'phone_booking' => Setting::getValue('phone_booking', ''),
            'phone_whatsapp' => Setting::getValue('phone_whatsapp', ''),
            'payment_transfer_phone' => Setting::getValue('payment_transfer_phone', ''),
            'email' => Setting::getValue('email', ''),
            'address' => Setting::getValue('address', ''),
            'working_hours' => Setting::getValue('working_hours', ''),
            'map_url' => Setting::getValue('map_url', ''),
            'home_visit_fee_egp' => Money::toEgpInput(Setting::getInt('home_visit_fee_piasters', 0)),
            'pending_hold_hours' => Setting::getInt('pending_hold_hours', 12),
            'booking_max_days_ahead' => Setting::getInt('booking_max_days_ahead', 30),
            'booking_lead_minutes' => Setting::getInt('booking_lead_minutes', 60),
            'max_active_pending_per_phone' => Setting::getInt('max_active_pending_per_phone', 2),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('الشريط العلوي والتواصل')
                    ->columns(2)
                    ->schema([
                        Toggle::make('topbar_visible')
                            ->label('إظهار الشريط العلوي في الموقع')
                            ->columnSpanFull(),
                        TextInput::make('topbar_message')
                            ->label('رسالة الشريط العلوي')
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('phone_booking')
                            ->label('أرقام الحجز والطوارئ')
                            ->maxLength(160),
                        TextInput::make('phone_whatsapp')
                            ->label('رقم واتساب المركز')
                            ->maxLength(30),
                        TextInput::make('payment_transfer_phone')
                            ->label('رقم إنستاباي وفودافون كاش للدفع')
                            ->placeholder('01099979901')
                            ->maxLength(30),
                        TextInput::make('email')
                            ->label('البريد الإلكتروني')
                            ->email()
                            ->maxLength(160),
                        TextInput::make('working_hours')
                            ->label('مواعيد العمل')
                            ->maxLength(160),
                        TextInput::make('address')
                            ->label('العنوان')
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('map_url')
                            ->label('رابط خرائط Google Maps')
                            ->url()
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ]),

                Section::make('قواعد الحجز والسحب المنزلي')
                    ->columns(2)
                    ->schema([
                        TextInput::make('home_visit_fee_egp')
                            ->label('رسوم السحب المنزلي (ج.م)')
                            ->numeric()
                            ->minValue(0)
                            ->step('any')
                            ->suffix('ج.م')
                            ->placeholder('اكتب أو اختر...')
                            ->datalist(fn (): array => Money::egpDatalistOptions(allowZero: true, extraPiasters: Setting::getInt('home_visit_fee_piasters', 0)))
                            ->required(),
                        TextInput::make('pending_hold_hours')
                            ->label('مهلة تأكيد الحجز المعلق (ساعات)')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(168)
                            ->required(),
                        TextInput::make('booking_max_days_ahead')
                            ->label('أقصى عدد أيام للحجز مقدماً')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(180)
                            ->required(),
                        TextInput::make('booking_lead_minutes')
                            ->label('أقل مهلة قبل الموعد اليوم (دقيقة)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(1440)
                            ->required(),
                        TextInput::make('max_active_pending_per_phone')
                            ->label('أقصى عدد حجوزات معلقة لكل رقم موبايل')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(20)
                            ->required(),
                    ]),
            ]);
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label('حفظ الإعدادات')
                ->submit('save'),
        ];
    }

    public function save(): void
    {
        $state = $this->form->getState();

        Setting::setValue('topbar_visible', ! empty($state['topbar_visible']) ? '1' : '0');
        Setting::setValue('topbar_message', $state['topbar_message'] ?? '');
        Setting::setValue('phone_booking', $state['phone_booking'] ?? '');
        Setting::setValue('phone_whatsapp', $state['phone_whatsapp'] ?? '');
        Setting::setValue('payment_transfer_phone', $state['payment_transfer_phone'] ?? '');
        Setting::setValue('email', $state['email'] ?? '');
        Setting::setValue('address', $state['address'] ?? '');
        Setting::setValue('working_hours', $state['working_hours'] ?? '');
        Setting::setValue('map_url', $state['map_url'] ?? '');
        Setting::setValue('home_visit_fee_piasters', Money::toPiasters($state['home_visit_fee_egp'] ?? 0));
        Setting::setValue('pending_hold_hours', (int) ($state['pending_hold_hours'] ?? 12));
        Setting::setValue('booking_max_days_ahead', (int) ($state['booking_max_days_ahead'] ?? 30));
        Setting::setValue('booking_lead_minutes', (int) ($state['booking_lead_minutes'] ?? 60));
        Setting::setValue('max_active_pending_per_phone', (int) ($state['max_active_pending_per_phone'] ?? 2));

        activity()
            ->causedBy(auth()->user())
            ->withProperties(['keys' => array_keys($state)])
            ->log('updated_settings');

        Notification::make()
            ->title('تم حفظ الإعدادات بنجاح')
            ->success()
            ->send();
    }
}
