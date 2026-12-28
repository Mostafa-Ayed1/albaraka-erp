<x-filament-panels::page>
    @php
        $labs = $this->labs;
        $doctors = $this->doctors;
        $amountOptions = $this->amountOptions;
        $transactions = $this->transactions;
        $fmtDec = fn (int $p): string => number_format($p / 100, 2, '.', '');
    @endphp

    <style>
        .brk-extpay-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            align-items: stretch;
        }
        .brk-extpay-field {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 0.45rem;
            padding: 0.8rem 0.95rem;
            border-radius: 0.75rem;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
        }
        .brk-extpay-field:focus-within {
            border-color: #0E7C7B;
            background-color: #ffffff;
            box-shadow: 0 0 0 3px rgba(14, 124, 123, 0.12);
        }
        .brk-extpay-label {
            display: block;
            font-size: 0.78rem;
            font-weight: 700;
            color: #334155;
        }
        .brk-extpay-control {
            width: 100%;
            height: 40px;
            padding: 0.45rem 0.75rem;
            border-radius: 0.5rem;
            border: 1px solid #cbd5e1;
            background-color: #ffffff;
            color: #0f172a;
            font-size: 0.875rem;
            outline: none;
            transition: border-color 0.15s ease;
        }
        .brk-extpay-control:focus {
            border-color: #0E7C7B;
        }
        .dark .brk-extpay-field {
            background-color: rgba(255, 255, 255, 0.04);
            border-color: rgba(255, 255, 255, 0.14);
        }
        .dark .brk-extpay-field:focus-within {
            background-color: rgba(255, 255, 255, 0.07);
            border-color: #14B8A6;
        }
        .dark .brk-extpay-label {
            color: #e2e8f0;
        }
        .dark .brk-extpay-control {
            background-color: #111827;
            border-color: #374151;
            color: #f8fafc;
        }
        .brk-extpay-actions {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 0.75rem;
            padding-top: 1rem;
            border-top: 1px solid #e2e8f0;
        }
        .dark .brk-extpay-actions {
            border-top-color: rgba(255, 255, 255, 0.1);
        }
        .brk-save-btn {
            background: linear-gradient(135deg, #16a34a 0%, #15803d 100%);
            color: #ffffff;
            font-weight: 700;
            font-size: 0.9rem;
            padding: 0.6rem 2.25rem;
            border-radius: 0.6rem;
            border: none;
            cursor: pointer;
            box-shadow: 0 6px 14px -4px rgba(22, 163, 74, 0.4);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .brk-save-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 8px 18px -4px rgba(22, 163, 74, 0.5);
        }
        .brk-extpay-table {
            width: 100%;
            border-collapse: collapse;
            text-align: center;
            font-size: 0.875rem;
        }
        .brk-extpay-table th,
        .brk-extpay-table td {
            padding: 0.9rem 1rem;
            border: 1px solid #e2e8f0;
            white-space: nowrap;
            vertical-align: middle;
        }
        .brk-extpay-table thead th {
            background-color: #475569;
            color: #ffffff;
            font-weight: 700;
            font-size: 0.82rem;
            border-color: rgba(255, 255, 255, 0.18);
        }
        .brk-extpay-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .brk-extpay-table tbody tr:hover {
            background-color: #eff6ff;
        }
        .dark .brk-extpay-table th,
        .dark .brk-extpay-table td {
            border-color: rgba(255, 255, 255, 0.12);
        }
        .dark .brk-extpay-table tbody tr:nth-child(even) {
            background-color: rgba(255, 255, 255, 0.02);
        }
        .dark .brk-extpay-table tbody tr:hover {
            background-color: rgba(255, 255, 255, 0.05);
        }
        .brk-kind-pill {
            display: inline-block;
            padding: 0.2rem 0.65rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
        }
    </style>

    <div class="space-y-6">
        {{-- Top Payment Form Card --}}
        <x-filament::section heading="مدفوعات المعامل الخارجية وشركات التركيبات">
            <form wire:submit="save" class="space-y-4">
                <div class="brk-extpay-grid">
                    <label class="brk-extpay-field">
                        <span class="brk-extpay-label">المعمل / الشركة</span>
                        <select wire:model.live="dentalLabId" class="brk-extpay-control">
                            <option value="">اختر الجهة...</option>
                            @foreach($labs as $lab)
                                <option value="{{ $lab->id }}">
                                    {{ $lab->name }} — {{ $lab->kind->getLabel() }}
                                    @if($lab->balance_piasters > 0)
                                        (المتبقي: {{ $fmtDec($lab->balance_piasters) }})
                                    @endif
                                </option>
                            @endforeach
                        </select>
                        @error('dentalLabId')
                            <span class="block text-xs text-danger-600">{{ $message }}</span>
                        @enderror
                    </label>

                    <label class="brk-extpay-field">
                        <span class="brk-extpay-label">الدكتور</span>
                        <select wire:model="doctorId" class="brk-extpay-control">
                            <option value="">اختياري لشركات التركيبات (25% للمعامل الخارجية فقط)...</option>
                            @foreach($doctors as $doc)
                                <option value="{{ $doc->id }}">{{ $doc->name }}</option>
                            @endforeach
                        </select>
                        @error('doctorId')
                            <span class="block text-xs text-danger-600">{{ $message }}</span>
                        @enderror
                    </label>

                    <label class="brk-extpay-field">
                        <span class="brk-extpay-label">المبلغ (ج.م)</span>
                        <input type="number"
                               step="0.01"
                               min="0.01"
                               list="brk-extpay-amounts"
                               wire:model="amountEgp"
                               placeholder="اكتب المبلغ أو اختر..."
                               class="brk-extpay-control"
                               dir="ltr" />
                        <datalist id="brk-extpay-amounts">
                            @foreach($amountOptions as $val => $label)
                                <option value="{{ $val }}">{{ $label }}</option>
                            @endforeach
                        </datalist>
                        @error('amountEgp')
                            <span class="block text-xs text-danger-600">{{ $message }}</span>
                        @enderror
                    </label>

                    <label class="brk-extpay-field">
                        <span class="brk-extpay-label">طريقة الدفع</span>
                        <select wire:model.live="paymentMethod" class="brk-extpay-control">
                            @foreach(\App\Enums\PaymentMethod::cases() as $m)
                                <option value="{{ $m->value }}">{{ $m->getLabel() }}</option>
                            @endforeach
                        </select>
                    </label>

                    @if($paymentMethod !== \App\Enums\PaymentMethod::Cash->value)
                        <label class="brk-extpay-field">
                            <span class="brk-extpay-label">رقم العملية / المرجع</span>
                            <input type="text"
                                   wire:model="reference"
                                   placeholder="اكتب رقم العملية"
                                   class="brk-extpay-control" />
                            @error('reference')
                                <span class="block text-xs text-danger-600">{{ $message }}</span>
                            @enderror
                        </label>
                    @endif

                    <label class="brk-extpay-field">
                        <span class="brk-extpay-label">التاريخ</span>
                        <input type="date"
                               wire:model="paymentDate"
                               class="brk-extpay-control" />
                    </label>

                    <label class="brk-extpay-field">
                        <span class="brk-extpay-label">ملاحظات</span>
                        <input type="text"
                               wire:model="notes"
                               placeholder="ملاحظات (اختياري)..."
                               class="brk-extpay-control" />
                    </label>
                </div>

                <div class="brk-extpay-actions">
                    <button type="submit" class="brk-save-btn">
                        حفظ
                    </button>
                </div>
            </form>
        </x-filament::section>

        {{-- Bottom Payments Log Table Card --}}
        <x-filament::section heading="سجل المدفوعات">
            <div class="overflow-x-auto rounded-lg">
                <table class="brk-extpay-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>المعمل / الشركة</th>
                            <th>النوع</th>
                            <th>الدكتور</th>
                            <th>المبلغ</th>
                            <th>طريقة الدفع</th>
                            <th>التاريخ</th>
                            <th>ملاحظات</th>
                            <th>تم بواسطة</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transactions as $tx)
                            @php
                                $isExternal = $tx->dentalLab?->kind === \App\Enums\PartnerKind::ExternalLab;
                                $pillStyle = $isExternal
                                    ? 'background-color: #E0F2FE; color: #075985;'
                                    : 'background-color: #FEF3C7; color: #92400E;';
                            @endphp
                            <tr>
                                <td class="font-mono text-xs text-gray-500" dir="ltr">{{ $tx->id }}</td>
                                <td class="font-bold">{{ $tx->dentalLab?->name ?? '—' }}</td>
                                <td>
                                    <span class="brk-kind-pill" style="{{ $pillStyle }}">
                                        {{ $tx->dentalLab?->kind?->getLabel() ?? '—' }}
                                    </span>
                                </td>
                                <td>{{ $tx->doctor?->name ?? '—' }}</td>
                                <td class="font-extrabold" style="color: #059669;" dir="ltr">{{ $fmtDec($tx->amount_piasters) }} ج.م</td>
                                <td class="text-xs font-medium">{{ $tx->payment_method?->getLabel() ?? 'نقدي' }}</td>
                                <td dir="ltr">{{ $tx->occurred_at?->copy()->setTimezone('Africa/Cairo')->format('Y-m-d') ?? '—' }}</td>
                                <td style="white-space: normal; min-width: 150px;">{{ $tx->description }}</td>
                                <td class="font-medium">{{ $tx->recordedBy?->name ?? '—' }}</td>
                                <td>
                                    <button type="button"
                                            wire:click="cancelTransaction({{ $tx->id }})"
                                            wire:confirm="هل أنت متأكد من إلغاء هذه الدفعة؟"
                                            style="background-color: #dc2626; color: #ffffff; font-weight: 700; font-size: 0.8rem; padding: 0.35rem 0.9rem; border-radius: 0.5rem; border: none; cursor: pointer;">
                                        إلغاء
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="py-8 text-gray-500">لا توجد مدفوعات مسجلة حتى الآن.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
