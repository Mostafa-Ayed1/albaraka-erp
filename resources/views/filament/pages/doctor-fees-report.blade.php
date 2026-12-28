<x-filament-panels::page>
    @php
        $rows = $this->rows;
        $totalDue = $this->totalDuePiasters;
        $fmtDec = fn (int $p): string => number_format($p / 100, 2, '.', '');
    @endphp

    @include('filament.pages.partials.report-accessible-styles')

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
                        <span class="brk-filter-label">اسم الدكتور</span>
                        <select wire:model.live="doctorId" class="brk-filter-control">
                            <option value="">كل الدكاترة</option>
                            @foreach($this->doctors as $id => $name)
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
                    <x-filament::button size="md" color="primary" wire:click="$refresh">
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

        {{-- Centered Total Doctor Fees Card --}}
        <div class="brk-kpi-card">
            <div class="brk-kpi-title" style="font-size: 1.15rem;">
                إجمالي أتعاب الأطباء
            </div>
            <div class="mt-3 flex items-center justify-center gap-2" dir="ltr">
                <span class="brk-money-amber-badge" style="font-size: 2rem; padding: 0.45rem 1.4rem;">
                    {{ $fmtDec($totalDue) }} ج.م
                </span>
            </div>
        </div>

        {{-- Doctor Fees Summary Table --}}
        <x-filament::section heading="ملخص أتعاب الأطباء">
            <div class="overflow-x-auto rounded-xl ring-2 ring-slate-300 dark:ring-white/15">
                <table class="brk-accessible-table">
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
                            <tr>
                                <td class="font-extrabold">{{ $row['doctor_name'] }}</td>
                                <td>{{ $row['specialty_name'] }}</td>
                                <td>
                                    <span class="brk-money-blue" dir="ltr">{{ $fmtDec($row['gross_piasters']) }}</span>
                                </td>
                                <td>
                                    <span class="brk-money-red" dir="ltr">{{ $fmtDec($row['lab_deduction_piasters']) }}</span>
                                </td>
                                <td>
                                    <span class="brk-money-green" dir="ltr">{{ $fmtDec($row['net_piasters']) }}</span>
                                </td>
                                <td dir="{{ str_contains($row['effective_percent'], '%') ? 'ltr' : 'rtl' }}">
                                    <span class="brk-pct-badge">{{ $row['effective_percent'] }}</span>
                                </td>
                                <td>
                                    <span class="brk-money-amber-badge" dir="ltr">{{ $fmtDec($row['due_piasters']) }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="padding: 2.75rem; font-size: 1.05rem; font-weight: 700;">
                                    لا توجد أتعاب مسجلة في هذه الفترة.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
