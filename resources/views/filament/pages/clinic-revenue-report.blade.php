<x-filament-panels::page>
    @php
        $items = $this->items;
        $totals = $this->totals;
        $fmt = fn (int $p): string => \App\Support\Money::format($p);
        $fmtDec = fn (int $p): string => number_format($p / 100, 2, '.', '');
    @endphp

    @include('filament.pages.partials.report-accessible-styles')

    <style>
        .brk-rev-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }
        @media (max-width: 768px) {
            .brk-rev-summary {
                grid-template-columns: repeat(1, minmax(0, 1fr));
            }
        }
    </style>

    <div class="space-y-6">
        {{-- Filter & Actions Bar --}}
        <x-filament::section>
            <div class="space-y-4">
                @include('filament.pages.partials.period-presets-bar', [
                    'preset' => $preset,
                    'fromDate' => $fromDate,
                    'toDate' => $toDate,
                ])

                <div class="brk-filter-grid">
                    <label class="brk-filter-field">
                        <span class="brk-filter-label">التخصص</span>
                        <select wire:model.live="specialtyId" class="brk-filter-control">
                            <option value="">كل التخصصات</option>
                            @foreach($this->specialties as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="brk-filter-field">
                        <span class="brk-filter-label">من تاريخ</span>
                        <input type="date" wire:model.live="fromDate" class="brk-filter-control" />
                    </label>

                    <label class="brk-filter-field">
                        <span class="brk-filter-label">إلى تاريخ</span>
                        <input type="date" wire:model.live="toDate" class="brk-filter-control" />
                    </label>
                </div>

                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 0.75rem; padding-top: 0.9rem; border-top: 1.5px solid #cbd5e1;">
                    <x-filament::button size="md" color="warning" wire:click="$refresh">
                        عرض
                    </x-filament::button>
                    <x-filament::button size="md" color="success" wire:click="exportExcel">
                        تصدير Excel
                    </x-filament::button>
                    <x-filament::button size="md" color="gray" wire:click="resetFilters">
                        مسح الفلاتر
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>

        {{-- Summary KPIs --}}
        <div class="brk-rev-summary">
            <div class="brk-kpi-card">
                <div class="brk-kpi-title">عدد البنود</div>
                <div class="mt-2 text-3xl font-black text-gray-900 dark:text-white">{{ $totals['count'] }}</div>
            </div>
            <div class="brk-kpi-card">
                <div class="brk-kpi-title">إجمالي قيمة البنود</div>
                <div class="mt-2 text-3xl font-black brk-money-blue" style="font-size: 1.85rem;">{{ $fmt($totals['total_piasters']) }}</div>
            </div>
            <div class="brk-kpi-card">
                <div class="brk-kpi-title">إجمالي المحصّل</div>
                <div class="mt-2 text-3xl font-black brk-money-green" style="font-size: 1.85rem;">{{ $fmt($totals['collected_piasters']) }}</div>
            </div>
        </div>

        {{-- Clinic Revenue Table --}}
        <div class="overflow-x-auto rounded-xl bg-white dark:bg-gray-900 shadow-sm ring-2 ring-slate-300 dark:ring-white/15">
            <table class="brk-accessible-table">
                <thead>
                    <tr>
                        <th>التاريخ / الوقت</th>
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
                                'paid' => 'background-color: #DCFCE7; color: #14532D;',
                                'partial' => 'background-color: #FEF3C7; color: #78350F;',
                                default => 'background-color: #FFE4E6; color: #881337;',
                            };
                        @endphp
                        <tr>
                            <td dir="ltr">
                                <div class="font-extrabold">{{ $appt?->appointment_date?->format('Y-m-d') ?? '—' }}</div>
                                @if($appt?->slot_time)
                                    <div class="brk-subtext">
                                        {{ \App\Support\SlotFormatter::toArabic12h($appt->slot_time) }}
                                    </div>
                                @endif
                            </td>
                            <td>{{ $appt?->type?->getLabel() ?? '—' }}</td>
                            <td class="font-extrabold">{{ $appt?->doctor?->name ?? '—' }}</td>
                            <td>{{ $appt?->doctor?->specialty?->name ?? '—' }}</td>
                            <td class="font-mono font-extrabold" dir="ltr">{{ $appt?->booking_code ?? '—' }}</td>
                            <td class="font-extrabold">{{ $appt?->patient_name ?? '—' }}</td>
                            <td>
                                <span class="brk-pill" style="{{ $payBg }}">
                                    {{ $appt?->payment_status?->getLabel() ?? '—' }}
                                </span>
                            </td>
                            <td>
                                <span class="brk-pill" style="background-color: #E0F2FE; color: #0C4A6E;">
                                    {{ $item->item_type?->getLabel() ?? '—' }}
                                </span>
                            </td>
                            <td style="white-space: normal; min-width: 185px;">{{ $item->item_name_snapshot }}</td>
                            <td class="font-extrabold">{{ $item->quantity }}</td>
                            <td>
                                <span class="brk-money-green" dir="ltr">{{ $fmtDec($item->line_total_piasters) }} ج.م</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" style="padding: 2.75rem; font-size: 1.05rem; font-weight: 700;">
                                لا توجد بنود إيرادات مطابقة للفلاتر المحددة.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if($items->isNotEmpty())
                    <tfoot>
                        <tr style="background-color: #f8fafc; border-top: 2px solid #94a3b8;">
                            <td colspan="10" class="text-right font-extrabold" style="font-size: 1.05rem; color: #0f172a;">الإجمالي المعروض ({{ $totals['count'] }} بند)</td>
                            <td class="font-black brk-money-green" style="font-size: 1.12rem;" dir="ltr">{{ $fmtDec($totals['total_piasters']) }} ج.م</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</x-filament-panels::page>
