<?php

namespace App\Filament\Pages;

use App\Enums\DentalLabTransactionKind;
use App\Enums\PaymentMethod;
use App\Models\DentalLab;
use App\Models\DentalLabTransaction;
use App\Models\Doctor;
use App\Services\DentalLabService;
use App\Support\Money;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class ExternalPaymentsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'المالية والتقارير';

    protected static ?string $navigationLabel = 'مدفوعات المعامل والشركات';

    protected static ?string $title = 'مدفوعات المعامل الخارجية وشركات التركيبات';

    protected static ?int $navigationSort = 5;

    protected Width|string|null $maxContentWidth = Width::Full;

    protected string $view = 'filament.pages.external-payments';

    public string $dentalLabId = '';

    public string $doctorId = '';

    public string $amountEgp = '';

    public string $paymentMethod = PaymentMethod::Cash->value;

    public string $reference = '';

    public string $paymentDate = '';

    public string $notes = '';

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function mount(): void
    {
        $this->paymentDate = Carbon::now('Africa/Cairo')->toDateString();
    }

    /**
     * @return Collection<int, DentalLab>
     */
    public function getLabsProperty(): Collection
    {
        return DentalLab::query()
            ->where('is_active', true)
            ->orderBy('kind')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Doctor>
     */
    public function getDoctorsProperty(): Collection
    {
        return Doctor::query()
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @return array<string, string>
     */
    public function getAmountOptionsProperty(): array
    {
        $extra = null;
        if ($this->dentalLabId !== '') {
            $bal = (int) (DentalLab::query()->whereKey((int) $this->dentalLabId)->value('balance_piasters') ?? 0);
            if ($bal > 0) {
                $extra = $bal;
            }
        }

        return Money::egpSelectOptions(allowZero: false, extraPiasters: $extra);
    }

    /**
     * @return Collection<int, DentalLabTransaction>
     */
    public function getTransactionsProperty(): Collection
    {
        return DentalLabTransaction::query()
            ->with(['dentalLab', 'doctor', 'recordedBy'])
            ->where('kind', DentalLabTransactionKind::Payment->value)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();
    }

    public function save(): void
    {
        $this->resetErrorBag();

        if ($this->dentalLabId === '') {
            $this->addError('dentalLabId', 'اختر المعمل أو شركة التركيبات.');

            return;
        }

        $lab = DentalLab::query()->find((int) $this->dentalLabId);
        if (! $lab) {
            $this->addError('dentalLabId', 'الجهة المختارة غير موجودة.');

            return;
        }

        $amountPiasters = Money::toPiasters($this->amountEgp);
        if ($amountPiasters <= 0) {
            $this->addError('amountEgp', 'اختر المبلغ المطلوب سداده.');

            return;
        }

        $method = PaymentMethod::tryFrom($this->paymentMethod) ?? PaymentMethod::Cash;
        $doctor = $this->doctorId !== '' ? Doctor::query()->find((int) $this->doctorId) : null;

        $dateStr = $this->paymentDate !== '' ? $this->paymentDate : Carbon::now('Africa/Cairo')->toDateString();
        $nowCairo = Carbon::now('Africa/Cairo');
        $occurredAt = $dateStr === $nowCairo->toDateString()
            ? $nowCairo
            : Carbon::parse($dateStr, 'Africa/Cairo')->setTime(12, 0);

        try {
            app(DentalLabService::class)->recordLabPayment(
                lab: $lab,
                amountPiasters: $amountPiasters,
                method: $method,
                reference: $this->reference,
                description: $this->notes,
                by: auth()->user(),
                doctor: $doctor,
                occurredAt: $occurredAt,
                allowAdvance: true,
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $target = match ($key) {
                    'reference' => 'reference',
                    default => 'amountEgp',
                };
                $this->addError($target, $messages[0] ?? 'بيانات غير صحيحة.');
            }

            return;
        }

        $this->dentalLabId = '';
        $this->doctorId = '';
        $this->amountEgp = '';
        $this->paymentMethod = PaymentMethod::Cash->value;
        $this->reference = '';
        $this->paymentDate = Carbon::now('Africa/Cairo')->toDateString();
        $this->notes = '';

        Notification::make()
            ->title('تم حفظ الدفعة وتسجيلها في سجل المدفوعات بنجاح')
            ->success()
            ->send();
    }
}
