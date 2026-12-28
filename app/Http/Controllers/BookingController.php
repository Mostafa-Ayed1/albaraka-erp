<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\PaymentMethod;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Setting;
use App\Services\BookingService;
use App\Support\Money;
use App\Support\PhoneNormalizer;
use App\Support\TurnstileVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function storeClinic(Request $request, BookingService $bookingService): JsonResponse|RedirectResponse
    {
        $this->guardAgainstSpam($request);

        $request->merge([
            'patient_phone' => PhoneNormalizer::normalize((string) $request->input('patient_phone')),
        ]);

        $validated = $request->validate([
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'appointment_date' => ['required', 'date'],
            'slot_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'patient_name' => ['required', 'string', 'min:2', 'max:120'],
            'patient_phone' => ['required', 'regex:' . PhoneNormalizer::EGYPTIAN_MOBILE_REGEX],
            'notes' => ['nullable', 'string', 'max:500'],
            'preferred_payment_method' => ['nullable', 'in:cash,instapay,wallet'],
            'payment_reference_note' => ['nullable', 'string', 'max:120'],
        ]);

        $this->enforcePerPhonePendingLimit($validated['patient_phone']);

        $doctor = Doctor::query()
            ->where('is_available', true)
            ->whereHas('specialty', fn ($q) => $q->publicVisible())
            ->findOrFail($validated['doctor_id']);

        $appointment = $bookingService->createClinic(
            $doctor,
            $validated['appointment_date'],
            $validated['slot_time'] ?? null,
            $validated['patient_name'],
            $validated['patient_phone'],
            AppointmentSource::Website,
            $validated['notes'] ?? null,
            null,
            null,
            filled($validated['preferred_payment_method'] ?? null)
                ? PaymentMethod::from($validated['preferred_payment_method'])
                : null,
            $validated['payment_reference_note'] ?? null,
        );

        return $this->bookingResponse($request, $appointment);
    }

    public function storeLab(Request $request, BookingService $bookingService): JsonResponse|RedirectResponse
    {
        $this->guardAgainstSpam($request);

        $request->merge([
            'patient_phone' => PhoneNormalizer::normalize((string) $request->input('patient_phone')),
        ]);

        $validated = $request->validate([
            'type' => ['required', 'in:lab,home'],
            'service_ids' => ['required', 'array', 'min:1'],
            'service_ids.*' => ['integer', 'exists:services,id'],
            'appointment_date' => ['required', 'date'],
            'slot_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'patient_name' => ['required', 'string', 'min:2', 'max:120'],
            'patient_phone' => ['required', 'regex:' . PhoneNormalizer::EGYPTIAN_MOBILE_REGEX],
            'address' => ['required_if:type,home', 'nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'preferred_payment_method' => ['nullable', 'in:cash,instapay,wallet'],
            'payment_reference_note' => ['nullable', 'string', 'max:120'],
        ]);

        $this->enforcePerPhonePendingLimit($validated['patient_phone']);

        $appointment = $bookingService->createLab(
            AppointmentType::from($validated['type']),
            $validated['service_ids'],
            $validated['appointment_date'],
            $validated['slot_time'] ?? null,
            $validated['patient_name'],
            $validated['patient_phone'],
            $validated['address'] ?? null,
            AppointmentSource::Website,
            $validated['notes'] ?? null,
            null,
            null,
            filled($validated['preferred_payment_method'] ?? null)
                ? PaymentMethod::from($validated['preferred_payment_method'])
                : null,
            $validated['payment_reference_note'] ?? null,
        );

        return $this->bookingResponse($request, $appointment);
    }

    protected function guardAgainstSpam(Request $request): void
    {
        if (filled($request->input('website_url'))) {
            throw ValidationException::withMessages([
                'honeypot' => 'تم رفض الطلب.',
            ]);
        }

        if (! TurnstileVerifier::verify($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages([
                'turnstile' => 'يرجى التحقق من أنك لست روبوت.',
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
                'patient_phone' => 'لديك بالفعل الحد الأقصى من الحجوزات المعلقة لهذا الرقم، يرجى انتظار تأكيد الاستقبال أو التواصل معنا.',
            ]);
        }
    }

    protected function bookingResponse(Request $request, Appointment $appointment): JsonResponse|RedirectResponse
    {
        $message = "تم تسجيل حجزك بنجاح برقم دور #{$appointment->queue_number} — يرجى التوجه للاستقبال لتأكيد الدور وسداد الرسوم.";

        if ($request->expectsJson()) {
            return response()->json([
                'booking_code' => $appointment->booking_code,
                'queue_number' => $appointment->queue_number,
                'total_formatted' => Money::format($appointment->total_piasters),
                'total_piasters' => $appointment->total_piasters,
                'message' => $message,
            ], 201);
        }

        return back()->with('booking_success', [
            'booking_code' => $appointment->booking_code,
            'queue_number' => $appointment->queue_number,
            'total_formatted' => Money::format($appointment->total_piasters),
            'message' => $message,
        ]);
    }
}
