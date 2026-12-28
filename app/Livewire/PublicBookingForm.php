<?php

namespace App\Livewire;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\PaymentMethod;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Specialty;
use App\Services\BookingService;
use App\Services\SlotService;
use App\Support\Money;
use App\Support\PhoneNormalizer;
use App\Support\TurnstileVerifier;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

class PublicBookingForm extends Component
{
    public string $tab = 'clinic'; // clinic | lab | prescription

    // Clinic fields
    public ?int $specialtyId = null;
    public ?int $doctorId = null;
    public string $appointmentDate = '';
    public string $slotTime = '';

    // Lab/Home fields
    public string $labMode = 'lab'; // lab | home
    /** @var array<int, int> */
    public array $selectedServiceIds = [];
    public string $address = '';
    public string $labPeriod = '09:00';

    // Shared patient fields
    public string $patientName = '';
    public string $patientPhone = '';
    public string $notes = '';
    public string $preferredPaymentMethod = 'cash'; // cash | instapay | wallet
    public string $paymentReferenceNote = '';

    // Anti-spam
    public string $websiteUrl = ''; // honeypot
    public string $turnstileToken = '';

    // Confirmation state
    public ?string $confirmedBookingCode = null;
    public ?int $confirmedQueueNumber = null;
    public ?string $confirmedTotalFormatted = null;
    public ?string $confirmedMessage = null;
    public ?string $whatsappPrescriptionUrl = null;

    public function mount(?int $initialDoctorId = null, ?int $initialSpecialtyId = null): void
    {
        $this->appointmentDate = now('Africa/Cairo')->toDateString();

        if ($initialDoctorId) {
            $doctor = Doctor::query()
                ->where('is_available', true)
                ->whereHas('specialty', fn ($q) => $q->publicVisible())
                ->find($initialDoctorId);
            if ($doctor) {
                $this->specialtyId = $doctor->specialty_id;
                $this->doctorId = $doctor->id;
            }
        } elseif ($initialSpecialtyId) {
            $visibleSpecialty = Specialty::query()->publicVisible()->find($initialSpecialtyId);
            $this->specialtyId = $visibleSpecialty?->id;
        }

        if (! $this->specialtyId) {
            $firstSpecialty = Specialty::query()
                ->publicVisible()
                ->whereHas('availableDoctors')
                ->orderBy('sort_order')
                ->first();
            $this->specialtyId = $firstSpecialty?->id;
        }

        if ($this->specialtyId && ! $this->doctorId) {
            $this->doctorId = Doctor::query()
                ->where('specialty_id', $this->specialtyId)
                ->where('is_available', true)
                ->whereHas('specialty', fn ($q) => $q->publicVisible())
                ->value('id');
        }
    }

    #[On('select-doctor')]
    public function selectDoctor(int $doctorId): void
    {
        $doctor = Doctor::query()
            ->where('is_available', true)
            ->whereHas('specialty', fn ($q) => $q->publicVisible())
            ->find($doctorId);
        if (! $doctor) {
            return;
        }

        $this->tab = 'clinic';
        $this->specialtyId = $doctor->specialty_id;
        $this->doctorId = $doctor->id;
        $this->slotTime = '';
        $this->resetConfirmation();
    }

    #[On('select-lab-services')]
    public function selectLabServices(array $serviceIds): void
    {
        $this->tab = 'lab';
        $this->selectedServiceIds = array_values(array_map('intval', $serviceIds));
        $this->resetConfirmation();
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['clinic', 'lab', 'prescription'], true) ? $tab : 'clinic';
        $this->resetConfirmation();
    }

    public function updatedSpecialtyId(): void
    {
        $this->doctorId = Doctor::query()
            ->where('specialty_id', $this->specialtyId)
            ->where('is_available', true)
            ->value('id');
        $this->slotTime = '';
    }

    public function updatedDoctorId(): void
    {
        $this->slotTime = '';
    }

    public function updatedAppointmentDate(): void
    {
        $this->slotTime = '';
    }

    public function submitClinic(BookingService $bookingService): void
    {
        $this->resetConfirmation();
        $this->guardAgainstSpam();

        $this->patientPhone = PhoneNormalizer::normalize($this->patientPhone);

        $this->validate([
            'doctorId' => ['required', 'integer', 'exists:doctors,id'],
            'appointmentDate' => ['required', 'date'],
            'patientName' => ['required', 'string', 'min:2', 'max:120'],
            'patientPhone' => ['required', 'regex:' . PhoneNormalizer::EGYPTIAN_MOBILE_REGEX],
            'notes' => ['nullable', 'string', 'max:500'],
            'preferredPaymentMethod' => ['required', 'in:cash,instapay,wallet'],
            'paymentReferenceNote' => ['nullable', 'string', 'max:120'],
        ], [
            'doctorId.required' => 'اختر الطبيب.',
            'appointmentDate.required' => 'اختر التاريخ.',
            'patientName.required' => 'اكتب اسم المريض.',
            'patientPhone.required' => 'اكتب رقم الموبايل.',
            'patientPhone.regex' => 'رقم الموبايل غير صحيح (مثال: 010xxxxxxxx).',
        ]);

        $this->enforcePerPhonePendingLimit($this->patientPhone);

        $doctor = Doctor::query()
            ->where('is_available', true)
            ->whereHas('specialty', fn ($q) => $q->publicVisible())
            ->findOrFail($this->doctorId);
        $preferredMethod = PaymentMethod::from($this->preferredPaymentMethod);

        $appointment = $bookingService->createClinic(
            $doctor,
            $this->appointmentDate,
            null,
            $this->patientName,
            $this->patientPhone,
            AppointmentSource::Website,
            $this->notes,
            null,
            null,
            $preferredMethod,
            $preferredMethod === PaymentMethod::Cash ? null : $this->paymentReferenceNote,
        );

        $this->confirmedBookingCode = $appointment->booking_code;
        $this->confirmedQueueNumber = $appointment->queue_number;
        $this->confirmedTotalFormatted = Money::format($appointment->total_piasters);
        $this->confirmedMessage = $preferredMethod === PaymentMethod::Cash
            ? 'يرجى التوجه للاستقبال لتأكيد الدور وسداد الرسوم نقداً.'
            : "يرجى إتمام التحويل عبر {$preferredMethod->getLabel()} على رقم {$this->transferPhone} أو التوجه للاستقبال لإتمام السداد.";
        $this->slotTime = '';
        $this->paymentReferenceNote = '';
    }

    public function submitLab(BookingService $bookingService): void
    {
        $this->resetConfirmation();
        $this->guardAgainstSpam();

        $this->patientPhone = PhoneNormalizer::normalize($this->patientPhone);

        $this->validate([
            'labMode' => ['required', 'in:lab,home'],
            'selectedServiceIds' => ['required', 'array', 'min:1'],
            'selectedServiceIds.*' => ['integer', 'exists:services,id'],
            'appointmentDate' => ['required', 'date'],
            'patientName' => ['required', 'string', 'min:2', 'max:120'],
            'patientPhone' => ['required', 'regex:' . PhoneNormalizer::EGYPTIAN_MOBILE_REGEX],
            'address' => ['required_if:labMode,home', 'nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'preferredPaymentMethod' => ['required', 'in:cash,instapay,wallet'],
            'paymentReferenceNote' => ['nullable', 'string', 'max:120'],
        ], [
            'selectedServiceIds.required' => 'اختر تحليل أو باقة واحدة على الأقل.',
            'selectedServiceIds.min' => 'اختر تحليل أو باقة واحدة على الأقل.',
            'address.required_if' => 'اكتب العنوان بالتفصيل للخدمة المنزلية.',
            'patientName.required' => 'اكتب اسم المريض.',
            'patientPhone.required' => 'اكتب رقم الموبايل.',
            'patientPhone.regex' => 'رقم الموبايل غير صحيح (مثال: 010xxxxxxxx).',
        ]);

        $this->enforcePerPhonePendingLimit($this->patientPhone);

        $preferredMethod = PaymentMethod::from($this->preferredPaymentMethod);

        $appointment = $bookingService->createLab(
            AppointmentType::from($this->labMode),
            $this->selectedServiceIds,
            $this->appointmentDate,
            null,
            $this->patientName,
            $this->patientPhone,
            $this->address,
            AppointmentSource::Website,
            $this->notes,
            null,
            null,
            $preferredMethod,
            $preferredMethod === PaymentMethod::Cash ? null : $this->paymentReferenceNote,
        );

        $this->confirmedBookingCode = $appointment->booking_code;
        $this->confirmedQueueNumber = $appointment->queue_number;
        $this->confirmedTotalFormatted = Money::format($appointment->total_piasters);
        $this->confirmedMessage = $preferredMethod === PaymentMethod::Cash
            ? 'يرجى التوجه للاستقبال لتأكيد الدور وسداد الرسوم نقداً.'
            : "يرجى إتمام التحويل عبر {$preferredMethod->getLabel()} على رقم {$this->transferPhone} أو التوجه للاستقبال لإتمام السداد.";
        $this->paymentReferenceNote = '';
    }

    public function submitPrescription(): void
    {
        $this->resetConfirmation();

        $this->patientPhone = PhoneNormalizer::normalize($this->patientPhone);

        $this->validate([
            'patientName' => ['required', 'string', 'min:2', 'max:120'],
            'patientPhone' => ['required', 'regex:' . PhoneNormalizer::EGYPTIAN_MOBILE_REGEX],
        ], [
            'patientName.required' => 'اكتب اسم المريض.',
            'patientPhone.required' => 'اكتب رقم الموبايل.',
            'patientPhone.regex' => 'رقم الموبايل غير صحيح.',
        ]);

        $waNumber = Setting::getValue('phone_whatsapp', '');
        if (blank($waNumber)) {
            $waNumber = '01038949414';
        }
        $waFormatted = PhoneNormalizer::toWhatsApp((string) $waNumber);

        $text = implode("\n", array_filter([
            'أهلاً مركز البركة الطبي،',
            "الاسم: {$this->patientName}",
            "الموبايل: {$this->patientPhone}",
            $this->notes !== '' ? "ملاحظات: {$this->notes}" : null,
            'أود إرسال صورة الروشتة.',
        ]));

        $this->whatsappPrescriptionUrl = filled($waFormatted)
            ? 'https://wa.me/' . $waFormatted . '?text=' . urlencode($text)
            : null;

        $this->confirmedMessage = 'تم فتح محادثة واتساب برسالة بياناتك — يرجى إرفاق صورة الروشتة من جهازك داخل المحادثة وإرسالها.';
    }

    public function getSpecialtiesProperty(): Collection
    {
        return Specialty::query()
            ->publicVisible()
            ->whereHas('availableDoctors')
            ->orderBy('sort_order')
            ->get();
    }

    public function getDoctorsProperty(): Collection
    {
        if (! $this->specialtyId) {
            return collect();
        }

        return Doctor::query()
            ->where('specialty_id', $this->specialtyId)
            ->where('is_available', true)
            ->whereHas('specialty', fn ($q) => $q->publicVisible())
            ->orderBy('id')
            ->get();
    }

    public function getAvailableSlotsProperty(): Collection
    {
        if (! $this->doctorId || ! $this->appointmentDate) {
            return collect();
        }

        $doctor = Doctor::query()->where('is_available', true)->find($this->doctorId);
        if (! $doctor) {
            return collect();
        }

        return app(SlotService::class)->availableSlots($doctor, $this->appointmentDate);
    }

    public function getClinicFeeFormattedProperty(): string
    {
        if ($this->doctorId) {
            $doctor = Doctor::query()->with('specialty')->find($this->doctorId);
            if ($doctor) {
                return $doctor->onlineFeeFormatted();
            }
        }

        if ($this->specialtyId) {
            $specialty = Specialty::query()->find($this->specialtyId);
            if ($specialty && $specialty->consultation_fee_piasters !== null) {
                return Money::format($specialty->consultation_fee_piasters);
            }
        }

        return Money::format(0);
    }

    public function getServicesProperty(): Collection
    {
        return Service::query()->publicCatalog()->orderByDesc('is_featured')->orderBy('id')->get();
    }

    public function getLabTotalFormattedProperty(): string
    {
        $sum = empty($this->selectedServiceIds)
            ? 0
            : (int) Service::query()->whereIn('id', $this->selectedServiceIds)->where('is_active', true)->sum('price_piasters');

        if ($this->labMode === 'home') {
            $sum += max(0, Setting::getInt('home_visit_fee_piasters', 0));
        }

        return Money::format($sum);
    }

    public function getMaxFastingHoursProperty(): int
    {
        if (empty($this->selectedServiceIds)) {
            return 0;
        }

        return (int) Service::query()
            ->whereIn('id', $this->selectedServiceIds)
            ->where('is_active', true)
            ->max('fasting_hours');
    }

    protected function guardAgainstSpam(): void
    {
        if (filled($this->websiteUrl)) {
            throw ValidationException::withMessages([
                'websiteUrl' => 'تم رفض الطلب.',
            ]);
        }

        if (! TurnstileVerifier::verify($this->turnstileToken, request()->ip())) {
            throw ValidationException::withMessages([
                'turnstileToken' => 'يرجى التحقق من أنك لست روبوت.',
            ]);
        }
    }

    protected function enforcePerPhonePendingLimit(string $normalizedPhone): void
    {
        $maxPending = max(1, Setting::getInt('max_active_pending_per_phone', 2));

        $activePendingCount = Appointment::query()
            ->where('patient_phone', $normalizedPhone)
            ->where('status', AppointmentStatus::Pending->value)
            ->count();

        if ($activePendingCount >= $maxPending) {
            throw ValidationException::withMessages([
                'patientPhone' => 'لديك بالفعل الحد الأقصى من الحجوزات المعلقة لهذا الرقم، يرجى انتظار تأكيد الاستقبال.',
            ]);
        }
    }

    protected function resetConfirmation(): void
    {
        $this->confirmedBookingCode = null;
        $this->confirmedQueueNumber = null;
        $this->confirmedTotalFormatted = null;
        $this->confirmedMessage = null;
        $this->whatsappPrescriptionUrl = null;
    }

    public function getTransferPhoneProperty(): string
    {
        $configured = (string) Setting::getValue('payment_transfer_phone', '');

        return filled($configured) ? $configured : '01099979901';
    }

    public function render()
    {
        return view('livewire.public-booking-form', [
            'specialties' => $this->specialties,
            'doctors' => $this->doctors,
            'availableSlotsList' => $this->availableSlots,
            'clinicFeeFormatted' => $this->clinicFeeFormatted,
            'services' => $this->services,
            'labTotalFormatted' => $this->labTotalFormatted,
            'maxFastingHours' => $this->maxFastingHours,
            'homeVisitFeeFormatted' => Money::format(max(0, Setting::getInt('home_visit_fee_piasters', 0))),
            'transferPhone' => $this->transferPhone,
            'maxDate' => now('Africa/Cairo')->addDays(max(1, Setting::getInt('booking_max_days_ahead', 30)))->toDateString(),
            'minDate' => now('Africa/Cairo')->toDateString(),
            'turnstileEnabled' => TurnstileVerifier::isEnabled(),
        ]);
    }
}
