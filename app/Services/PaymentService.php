<?php

namespace App\Services;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function record(
        Appointment $appointment,
        PaymentKind $kind,
        int $amountPiasters,
        PaymentMethod $method,
        ?string $reference,
        ?string $note,
        User $by,
        bool $fromCancellation = false,
    ): Payment {
        if ($kind === PaymentKind::Refund && ! $by->can('payments.refund')) {
            throw new AuthorizationException('ليس لديك صلاحية تسجيل استرداد.');
        }

        if ($kind === PaymentKind::Refund && ! $fromCancellation) {
            throw ValidationException::withMessages([
                'amount' => 'الاسترداد مسموح من مسار إلغاء الحجز فقط.',
            ]);
        }

        if ($amountPiasters <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'يجب أن يكون المبلغ أكبر من صفر.',
            ]);
        }

        $cleanRef = $reference !== null ? trim($reference) : null;
        if ($method->requiresReference() && blank($cleanRef)) {
            throw ValidationException::withMessages([
                'reference' => 'اكتب رقم العملية.',
            ]);
        }

        return DB::transaction(function () use ($appointment, $kind, $amountPiasters, $method, $cleanRef, $note, $by): Payment {
            /** @var Appointment $locked */
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            $ledger = $this->computePaidFromLedger($locked);
            $remaining = max(0, $locked->total_piasters - $ledger);

            if ($kind === PaymentKind::Payment && $amountPiasters > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => 'المبلغ أكبر من المتبقي.',
                ]);
            }

            if ($kind === PaymentKind::Refund && ($ledger <= 0 || $amountPiasters !== $ledger)) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ الاسترداد يجب أن يساوي كامل المبلغ المدفوع.',
                ]);
            }

            $payment = Payment::query()->create([
                'appointment_id' => $locked->id,
                'kind' => $kind,
                'amount_piasters' => $amountPiasters,
                'method' => $method,
                'reference' => $cleanRef ?: null,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'received_by' => $by->id,
                'paid_at' => now(),
            ]);

            $newPaid = $kind === PaymentKind::Payment
                ? $ledger + $amountPiasters
                : $ledger - $amountPiasters;

            $newStatus = match (true) {
                $newPaid <= 0 => PaymentStatus::Unpaid,
                $newPaid >= $locked->total_piasters => PaymentStatus::Paid,
                default => PaymentStatus::Partial,
            };

            $locked->forceFill([
                'paid_piasters' => $newPaid,
                'payment_status' => $newStatus,
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'payment_id' => $payment->id,
                    'kind' => $kind->value,
                    'amount_piasters' => $amountPiasters,
                    'method' => $method->value,
                    'reference' => $cleanRef,
                    'paid_piasters' => $newPaid,
                    'payment_status' => $newStatus->value,
                ])
                ->log($kind === PaymentKind::Payment ? 'recorded_payment' : 'recorded_refund');

            return $payment;
        });
    }

    public function computePaidFromLedger(Appointment $appointment): int
    {
        $payments = (int) $appointment->payments()
            ->where('kind', PaymentKind::Payment->value)
            ->sum('amount_piasters');

        $refunds = (int) $appointment->payments()
            ->where('kind', PaymentKind::Refund->value)
            ->sum('amount_piasters');

        return max(0, $payments - $refunds);
    }
}
