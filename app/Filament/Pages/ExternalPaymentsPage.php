<?php

namespace App\Filament\Pages;

use App\Enums\DentalLabTransactionKind;
use App\Enums\PartnerKind;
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
use Illuminate\Database\Eloquent\Builder;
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

    public function updatedDentalLabId(): void
    {
        if ($this->dentalLabId === '' || $this->doctorId !== '') {
            return;
        }

        $lab = DentalLab::query()->find((int) $this->dentalLabId);
        if (! $lab) {
            return;
        }

        $soleDoctorId = match ($lab->kind) {
            PartnerKind::ExternalLab => $this->resolveSoleLabDoctorId(),
            PartnerKind::Prosthetic => $this->resolveSoleDentistryDoctorId(),
        };

        if ($soleDoctorId !== null) {
            $this->doctorId = (string) $soleDoctorId;
        }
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

        if ($lab->kind === PartnerKind::ExternalLab && $doctor === null) {
            $soleLabDoctorId = $this->resolveSoleLabDoctorId();
            if ($soleLabDoctorId !== null) {
                $doctor = Doctor::query()->find($soleLabDoctorId);
            } else {
                $hasLabDoctors = Doctor::query()
                    ->where('is_available', true)
                    ->whereHas('specialty', fn (Builder $q) => $q->whereIn('slug', ['maaml', 'ashaa'])->orWhere('name', 'like', '%معمل%'))
                    ->exists();
                if ($hasLabDoctors) {
                    $this->addError('doctorId', 'اختر دكتور المعمل لخصم 25% من أتعابه.');

                    return;
                }
            }
        } elseif ($lab->kind === PartnerKind::Prosthetic && $doctor === null) {
            $soleDentistId = $this->resolveSoleDentistryDoctorId();
            if ($soleDentistId !== null) {
                $doctor = Doctor::query()->find($soleDentistId);
            } elseif (Doctor::query()->where('is_available', true)->exists()) {
                $this->addError('doctorId', 'اختر الدكتور لخصم قيمة التركيبة كاملة من أتعابه.');

                return;
            }
        }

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

    private function resolveSoleLabDoctorId(): ?int
    {
        $ids = Doctor::query()
            ->where('is_available', true)
            ->whereHas('specialty', fn (Builder $q) => $q->where('slug', 'maaml')->orWhere('name', 'معمل'))
            ->limit(2)
            ->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    private function resolveSoleDentistryDoctorId(): ?int
    {
        $ids = Doctor::query()
            ->where('is_available', true)
            ->whereHas('specialty', fn (Builder $q) => $q
                ->where('slug', 'dentistry')
                ->orWhere('name', 'like', '%أسنان%')
                ->orWhere('name', 'like', '%اسنان%'))
            ->limit(2)
            ->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }
}
