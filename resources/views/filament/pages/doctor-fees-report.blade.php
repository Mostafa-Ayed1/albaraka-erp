<x-filament-panels::page>
    @php
        $rows = $this->rows;
        $totalDue = $this->totalDuePiasters;
        $shiftTotals = $this->shiftTotals;
        $fmtDec = fn (int $p): string => number_format($p / 100, 2, '.', '');
    @endphp

    <style>
        .brk-fees-shifts {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.85rem;
        }
        @media (max-width: 1024px) {
            .brk-fees-shifts {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 640px) {
            .brk-fees-shifts {
                grid-template-columns: repeat(1, minmax(0, 1fr));
            }
        }
        .brk-fees-table {
            width: 100%;
            border-collapse: collapse;
            text-align: center;
            font-size: 0.875rem;
        }
        .brk-fees-table th,
        .brk-fees-table td {
            padding: 0.9rem 1.25rem;
            border-inline-end: 1px solid #e2e8f0;
            border-bottom: 1px solid #f1f5f9;
            white-space: nowrap;
        }
        .brk-fees-table th:last-child,
        .brk-fees-table td:last-child {
            border-inline-end: none;
        }
        .brk-fees-table thead th {
            background-color: #f8fafc;
            color: #0f172a;
            font-weight: 700;
            border-bottom: 2px solid #e2e8f0;
        }
        .dark .brk-fees-table thead th {
            background-color: rgba(255, 255, 255, 0.05);
            color: #f8fafc;
            border-bottom-color: rgba(255, 255, 255, 0.12);
        }
        .dark .brk-fees-table th,
        .dark .brk-fees-table td {
            border-inline-end-color: rgba(255, 255, 255, 0.1);
            border-bottom-color: rgba(255, 255, 255, 0.08);
        }
    </style>

    <div class="space-y-6">
        {{-- Filter & Actions Bar --}}
        <x-filament::section>
            <div class="space-y-4">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem;">
                    <label class="text-xs font-medium space-y-1">
                        <span class="block text-gray-500">بحث (الدكتور / التخصص)</span>
                        <input type="text"
                               wire:model.live.debounce.300ms="search"
                               placeholder="اسم الدكتور أو التخصص..."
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
                        <span class="block text-gray-500">الدكتور</span>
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
                    <x-filament::button size="sm" color="primary" wire:click="$refresh">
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
        <div class="brk-fees-shifts">
            @foreach($shiftTotals['items'] as $sItem)
                <button type="button"
                        wire:click="selectShift('{{ $sItem['key'] }}')"
                        class="rounded-xl bg-white dark:bg-gray-900 p-4 shadow-sm ring-1 text-right cursor-pointer transition {{ $shift === $sItem['key'] ? 'ring-2 ring-primary-600' : 'ring-gray-950/5 dark:ring-white/10 hover:ring-primary-400' }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-gray-900 dark:text-white">{{ $sItem['label'] }}</span>
                        <span class="text-[11px] text-gray-500" dir="ltr">{{ $sItem['time_range'] }}</span>
                    </div>
                    <div class="mt-2 flex items-baseline gap-1.5" dir="ltr">
                        <span class="text-xl font-extrabold" style="color: #D97706;">{{ $fmtDec($sItem['due_piasters']) }}</span>
                        <span class="text-xs font-bold" style="color: #D97706;">ج.م</span>
                    </div>
                    <div class="mt-1 text-[11px] text-gray-500" dir="ltr">الصافي: {{ $fmtDec($sItem['net_piasters']) }} ج.م</div>
                </button>
            @endforeach

            <button type="button"
                    wire:click="selectShift('')"
                    class="rounded-xl bg-white dark:bg-gray-900 p-4 shadow-sm ring-1 text-right cursor-pointer transition {{ $shift === '' ? 'ring-2 ring-primary-600 bg-primary-50/30 dark:bg-primary-950/20' : 'ring-gray-950/5 dark:ring-white/10 hover:ring-primary-400' }}">
                <div class="text-xs font-bold text-gray-900 dark:text-white">
                    {{ $shiftTotals['is_single_day'] ? 'توتال اليوم (24 ساعة)' : 'توتال الفترة (كل الشيفتات)' }}
                </div>
                <div class="mt-2 flex items-baseline gap-1.5" dir="ltr">
                    <span class="text-xl font-extrabold" style="color: #2563EB;">{{ $fmtDec($shiftTotals['total']['due_piasters']) }}</span>
                    <span class="text-xs font-bold" style="color: #2563EB;">ج.م</span>
                </div>
                <div class="mt-1 text-[11px] text-gray-500" dir="ltr">الصافي: {{ $fmtDec($shiftTotals['total']['net_piasters']) }} ج.م</div>
            </button>
        </div>

        {{-- Centered Total Doctor Fees Card (matching screenshot) --}}
        <div class="rounded-xl bg-white dark:bg-gray-900 p-6 shadow-sm ring-1 ring-gray-950/5 dark:ring-white/10 text-center">
            <div class="text-base font-semibold text-gray-600 dark:text-gray-300">
                إجمالي أتعاب الأطباء
            </div>
            <div class="mt-2 flex items-center justify-center gap-2" dir="ltr">
                <span class="text-3xl font-extrabold" style="color: #D97706;">
                    {{ $fmtDec($totalDue) }}
                </span>
                <span class="text-lg font-bold" style="color: #D97706;">ج.م</span>
            </div>
        </div>

        {{-- Doctor Fees Summary Table --}}
        <x-filament::section heading="ملخص أتعاب الأطباء">
            <div class="overflow-x-auto rounded-lg ring-1 ring-gray-200 dark:ring-gray-700">
                <table class="brk-fees-table">
                    <thead>
                        <tr>
                            <th>الدكتور</th>
                            <th>التخصص</th>
                            <th>إجمالي الإيراد</th>
                            <th>خصومات المعامل والمستلزمات</th>
                            <th>الصافي</th>
                            <th>النسبة</th>
                            <th>المستحق</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                <td class="font-medium">{{ $row['doctor_name'] }}</td>
                                <td class="text-gray-600 dark:text-gray-300">{{ $row['specialty_name'] }}</td>
                                <td class="font-bold" style="color: #2563EB;" dir="ltr">{{ $fmtDec($row['gross_piasters']) }}</td>
                                <td class="font-bold" style="color: #E11D48;" dir="ltr">{{ $fmtDec($row['lab_deduction_piasters']) }}</td>
                                <td class="font-bold" style="color: #059669;" dir="ltr">{{ $fmtDec($row['net_piasters']) }}</td>
                                <td class="font-medium" dir="{{ str_contains($row['effective_percent'], '%') ? 'ltr' : 'rtl' }}">{{ $row['effective_percent'] }}</td>
                                <td class="font-extrabold" style="color: #D97706;" dir="ltr">{{ $fmtDec($row['due_piasters']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-gray-500">لا توجد أتعاب مسجلة في هذه الفترة.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
