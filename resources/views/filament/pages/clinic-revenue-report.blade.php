<x-filament-panels::page>
    @php
        $items = $this->items;
        $totals = $this->totals;
        $shiftBreakdown = $this->shiftBreakdown;
        $fmt = fn (int $p): string => \App\Support\Money::format($p);
        $fmtDec = fn (int $p): string => number_format($p / 100, 2, '.', '');
    @endphp

    <style>
        .brk-rev-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }
        .brk-rev-shifts {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.85rem;
        }
        @media (max-width: 1024px) {
            .brk-rev-shifts {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 768px) {
            .brk-rev-summary,
            .brk-rev-shifts {
                grid-template-columns: repeat(1, minmax(0, 1fr));
            }
        }
        .brk-rev-kpi {
            border-radius: 0.9rem;
            padding: 1rem 1.25rem;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            text-align: center;
        }
        .dark .brk-rev-kpi {
            background: rgba(255, 255, 255, 0.04);
            border-color: rgba(255, 255, 255, 0.1);
        }
        .brk-rev-table {
            width: 100%;
            border-collapse: collapse;
            text-align: center;
            font-size: 0.875rem;
        }
        .brk-rev-table th,
        .brk-rev-table td {
            padding: 0.9rem 1.15rem;
            border-inline-end: 1px solid #e2e8f0;
            border-bottom: 1px solid #f1f5f9;
            white-space: nowrap;
            vertical-align: middle;
        }
        .brk-rev-table th:last-child,
        .brk-rev-table td:last-child {
            border-inline-end: none;
        }
        .brk-rev-table thead th {
            background-color: #475569;
            color: #ffffff;
            font-size: 0.8125rem;
            font-weight: 700;
            border-inline-end-color: rgba(255, 255, 255, 0.2);
            border-bottom: none;
        }
        .brk-rev-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .brk-rev-table tbody tr:hover {
            background-color: #eff6ff;
        }
        .dark .brk-rev-table tbody tr:nth-child(even) {
            background-color: rgba(255, 255, 255, 0.02);
        }
        .dark .brk-rev-table tbody tr:hover {
            background-color: rgba(255, 255, 255, 0.06);
        }
        .dark .brk-rev-table tbody td {
            border-inline-end-color: rgba(255, 255, 255, 0.1);
            border-bottom-color: rgba(255, 255, 255, 0.08);
        }
        .brk-pill {
            display: inline-block;
            padding: 0.2rem 0.65rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
        }
    </style>

    <div class="space-y-6">
        {{-- Filter & Actions Bar --}}
        <x-filament::section>
            <div class="space-y-4">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: 1rem;">
                    <label class="text-xs font-medium space-y-1">
                        <span class="block text-gray-500">بحث (المريض / الكود / الخدمة)</span>
                        <input type="text"
                               wire:model.live.debounce.300ms="search"
                               placeholder="اسم المريض أو كود الحجز..."
                               class="fi-input w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm px-3 py-1.5" />
                    </label>

                    @if($this->workstations->isNotEmpty())
                        <label class="text-xs font-medium space-y-1">
                            <span class="block text-gray-500">الجهاز / النطاق</span>
                            <select wire:model.live="workstationId"
                                    class="fi-input w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm px-3 py-1.5">
                                <option value="">كل السيستم (جميع الأجهزة)</option>
                                @foreach($this->workstations as $ws)
                                    <option value="{{ $ws->id }}">{{ $ws->displayLabel() }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif

                    <label class="text-xs font-medium space-y-1">
                        <span class="block text-gray-500">التخصص</span>
                        <select wire:model.live="specialtyId"
                                class="fi-input w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm px-3 py-1.5">
                            <option value="">كل التخصصات</option>
                            @foreach($this->specialties as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="text-xs font-medium space-y-1">
                        <span class="block text-gray-500">الطبيب</span>
                        <select wire:model.live="doctorId"
                                class="fi-input w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm px-3 py-1.5">
                            <option value="">كل الدكاترة</option>
                            @foreach($this->doctors as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="text-xs font-medium space-y-1">
                        <span class="block text-gray-500">من تاريخ</span>
                        <input type="date" wire:model.live="fromDate"
                               class="fi-input w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm px-3 py-1.5" />
                    </label>

                    <label class="text-xs font-medium space-y-1">
                        <span class="block text-gray-500">إلى تاريخ</span>
                        <input type="date" wire:model.live="toDate"
                               class="fi-input w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm px-3 py-1.5" />
                    </label>

                    <label class="text-xs font-medium space-y-1">
                        <span class="block text-gray-500">الشيفت (8 ساعات)</span>
                        <select wire:model.live="shift"
                                class="fi-input w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm px-3 py-1.5">
                            <option value="">توتال اليوم / الكل (24 ساعة)</option>
                            @foreach(\App\Enums\WorkShift::cases() as $sCase)
                                <option value="{{ $sCase->value }}">{{ $sCase->getLabel() }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 0.75rem; margin-top: 1rem; padding-top: 0.85rem; border-top: 1px solid #e2e8f0;">
                    <x-filament::button size="sm" color="warning" wire:click="$refresh">
                        عرض
                    </x-filament::button>
                    <x-filament::button size="sm" color="success" wire:click="exportExcel">
                        تصدير Excel
                    </x-filament::button>
                    <x-filament::button size="sm" color="gray" wire:click="resetFilters">
                        مسح الفلاتر
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>

        {{-- 3 Shifts + Daily Total Quick Cards --}}
        <div class="brk-rev-shifts">
            @foreach($shiftBreakdown['items'] as $sItem)
                <button type="button"
                        wire:click="selectShift('{{ $sItem['key'] }}')"
                        class="brk-rev-kpi text-right cursor-pointer transition {{ $shift === $sItem['key'] ? 'ring-2 ring-primary-600' : 'hover:border-primary-400' }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-gray-900 dark:text-white">{{ $sItem['label'] }}</span>
                        <span class="text-[11px] text-gray-500" dir="ltr">{{ $sItem['time_range'] }}</span>
                    </div>
                    <div class="mt-2 text-lg font-extrabold" style="color: #059669;">{{ $fmt($sItem['collected_piasters']) }}</div>
                    <div class="mt-1 text-[11px] text-gray-500">
                        الفواتير: {{ $fmt($sItem['total_piasters']) }} · البنود: {{ $sItem['count'] }}
                    </div>
                </button>
            @endforeach

            <button type="button"
                    wire:click="selectShift('')"
                    class="brk-rev-kpi text-right cursor-pointer transition {{ $shift === '' ? 'ring-2 ring-primary-600 bg-primary-50/40 dark:bg-primary-950/20' : 'hover:border-primary-400' }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-gray-900 dark:text-white">
                        {{ $shiftBreakdown['is_single_day'] ? 'توتال اليوم (24 ساعة)' : 'توتال الفترة (كل الشيفتات)' }}
                    </span>
                </div>
                <div class="mt-2 text-lg font-extrabold" style="color: #2563EB;">{{ $fmt($shiftBreakdown['total']['collected_piasters']) }}</div>
                <div class="mt-1 text-[11px] text-gray-500">
                    الفواتير: {{ $fmt($shiftBreakdown['total']['total_piasters']) }} · البنود: {{ $shiftBreakdown['total']['count'] }}
                </div>
            </button>
        </div>

        {{-- Summary KPIs --}}
        <div class="brk-rev-summary">
            <div class="brk-rev-kpi">
                <div class="text-xs text-gray-500">عدد البنود</div>
                <div class="mt-1 text-2xl font-extrabold text-gray-900 dark:text-white">{{ $totals['count'] }}</div>
            </div>
            <div class="brk-rev-kpi">
                <div class="text-xs text-gray-500">إجمالي قيمة البنود</div>
                <div class="mt-1 text-2xl font-extrabold" style="color: #2563EB;">{{ $fmt($totals['total_piasters']) }}</div>
            </div>
            <div class="brk-rev-kpi">
                <div class="text-xs text-gray-500">إجمالي المحصّل</div>
                <div class="mt-1 text-2xl font-extrabold" style="color: #059669;">{{ $fmt($totals['collected_piasters']) }}</div>
            </div>
        </div>

        {{-- Clinic Revenue Table --}}
        <div class="overflow-x-auto rounded-xl bg-white dark:bg-gray-900 shadow-sm ring-1 ring-gray-950/5 dark:ring-white/10">
            <table class="brk-rev-table">
                <thead>
                    <tr>
                        <th>التاريخ / الوقت</th>
                        <th>الشيفت</th>
                        <th>العيادة</th>
                        <th>الطبيب</th>
                        <th>التخصص</th>
                        <th>كود الحجز</th>
                        <th>المريض</th>
                        <th>الحالة</th>
                        <th>النوع</th>
                        <th>الخدمة</th>
                        <th>الكمية</th>
                        <th>السعر</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        @php
                            $appt = $item->appointment;
                            $payStatus = $appt?->payment_status?->value;
                            $payBg = match ($payStatus) {
                                'paid' => 'background-color: #DCFCE7; color: #166534;',
                                'partial' => 'background-color: #FEF3C7; color: #92400E;',
                                default => 'background-color: #FFE4E6; color: #9F1239;',
                            };
                        @endphp
                        <tr>
                            <td dir="ltr">
                                <div class="font-medium">{{ $appt?->appointment_date?->format('Y-m-d') ?? '—' }}</div>
                                <div style="font-size: 0.75rem; color: #64748b; margin-top: 2px;">
                                    {{ $appt?->slot_time ? \App\Support\SlotFormatter::toArabic12h($appt->slot_time) : '' }}
                                </div>
                            </td>
                            <td class="text-xs font-medium text-gray-700 dark:text-gray-200">
                                {{ $appt?->slot_time ? \App\Enums\WorkShift::fromSlotTime($appt->slot_time)->shortLabel() : '—' }}
                            </td>
                            <td>{{ $appt?->type?->getLabel() ?? '—' }}</td>
                            <td class="font-semibold">{{ $appt?->doctor?->name ?? '—' }}</td>
                            <td class="text-gray-600 dark:text-gray-300">{{ $appt?->doctor?->specialty?->name ?? '—' }}</td>
                            <td class="font-mono" dir="ltr">{{ $appt?->booking_code ?? '—' }}</td>
                            <td class="font-semibold">{{ $appt?->patient_name ?? '—' }}</td>
                            <td>
                                <span class="brk-pill" style="{{ $payBg }}">
                                    {{ $appt?->payment_status?->getLabel() ?? '—' }}
                                </span>
                            </td>
                            <td>
                                <span class="brk-pill" style="background-color: #E0F2FE; color: #075985;">
                                    {{ $item->item_type?->getLabel() ?? '—' }}
                                </span>
                            </td>
                            <td style="white-space: normal; min-width: 170px;">{{ $item->item_name_snapshot }}</td>
                            <td class="font-semibold">{{ $item->quantity }}</td>
                            <td class="font-extrabold" style="color: #059669;" dir="ltr">
                                {{ $fmtDec($item->line_total_piasters) }} ج.م
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="12" style="padding: 2.5rem; color: #64748b;">
                                لا توجد بنود إيرادات مطابقة للفلاتر المحددة.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
