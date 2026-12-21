<x-filament-panels::page>
    @php
        $report = $this->report;
        $fmt = fn (int $p): string => \App\Support\Money::format($p);
        $fmtNum = fn (int $p): string => number_format($p / 100, 2);

        $collected = $report['income']['collected_total_piasters'];
        $uncollected = $report['income']['uncollected_piasters'];
        $supplies = $report['expenses']['supplies_piasters'];
        $otherExpenses = $report['expenses']['other_expenses_piasters'];
        $totalExpenses = $report['expenses']['total_expenses_piasters'];
        $doctorsShare = $report['doctors']['total_doctor_share_piasters'];
        $externalLabPaid = $report['partners']['external_lab_paid_piasters'];
        $externalLabBilled = $report['partners']['external_lab_billed_piasters'];
        $prostheticPaid = $report['partners']['prosthetic_paid_piasters'];
        $prostheticBilled = $report['partners']['prosthetic_billed_piasters'];
        $salariesPaid = $report['payroll']['salaries_paid_piasters'];
        $advances = $report['payroll']['advances_piasters'];
        $salariesAndAdvances = $salariesPaid + $advances;
        $netVal = $report['net']['net_after_all_piasters'];

        $cards = [
            [
                'title' => 'إجمالي الدخل المحصّل',
                'subtitle' => 'إجمالي الفواتير: ' . $fmt($report['income']['invoiced_total_piasters']),
                'amount' => $collected,
                'gradient' => 'linear-gradient(135deg, #2563EB 0%, #1D4ED8 100%)',
            ],
            [
                'title' => 'أتعاب الدكاترة',
                'subtitle' => 'نصيب المركز من الحالات: ' . $fmt($report['doctors']['total_center_share_piasters']),
                'amount' => $doctorsShare,
                'gradient' => 'linear-gradient(135deg, #10B981 0%, #059669 100%)',
            ],
            [
                'title' => 'المستلزمات والمصروفات',
                'subtitle' => 'مستلزمات: ' . $fmt($supplies) . ' · أخرى: ' . $fmt($otherExpenses),
                'amount' => $totalExpenses,
                'gradient' => 'linear-gradient(135deg, #F43F5E 0%, #E11D48 100%)',
            ],
            [
                'title' => 'المرتبات والسلف',
                'subtitle' => 'مرتبات مصروفة: ' . $fmt($salariesPaid) . ' · سلف: ' . $fmt($advances),
                'amount' => $salariesAndAdvances,
                'gradient' => 'linear-gradient(135deg, #8B5CF6 0%, #6D28D9 100%)',
            ],
            [
                'title' => 'المتبقّي عند المرضى',
                'subtitle' => 'مستحقات فواتير غير مسددة بالكامل',
                'amount' => $uncollected,
                'gradient' => 'linear-gradient(135deg, #F97316 0%, #EA580C 100%)',
            ],
            [
                'title' => 'تكلفة المعامل الخارجية',
                'subtitle' => 'المدفوع: ' . $fmt($externalLabPaid) . ' · المستحق: ' . $fmt($externalLabBilled),
                'amount' => $externalLabPaid,
                'gradient' => 'linear-gradient(135deg, #0EA5E9 0%, #0284C7 100%)',
            ],
            [
                'title' => 'شركات التركيبات',
                'subtitle' => 'المدفوع: ' . $fmt($prostheticPaid) . ' · المستحق: ' . $fmt($prostheticBilled),
                'amount' => $prostheticPaid,
                'gradient' => 'linear-gradient(135deg, #14B8A6 0%, #0F766E 100%)',
            ],
            [
                'title' => 'صافي الخزنة',
                'subtitle' => 'إجمالي المنصرف والالتزامات: ' . $fmt($report['net']['total_outflows_piasters']),
                'amount' => $netVal,
                'gradient' => $netVal >= 0
                    ? 'linear-gradient(135deg, #334155 0%, #1E293B 100%)'
                    : 'linear-gradient(135deg, #991B1B 0%, #7F1D1D 100%)',
            ],
        ];

        // Smooth SVG Curve Chart Data
        $series = $report['series'] ?? [];
        $count = count($series);
        $svgW = 720;
        $svgH = 210;
        $padL = 48;
        $padR = 18;
        $padT = 18;
        $padB = 28;
        $plotW = $svgW - $padL - $padR;
        $plotH = $svgH - $padT - $padB;

        $maxY = 100;
        foreach ($series as $pt) {
            $maxY = max($maxY, (int) $pt['income_piasters'], (int) $pt['outflows_piasters']);
        }
        $maxY = (int) ceil($maxY * 1.15);

        $buildSmoothPath = function (array $points): string {
            $n = count($points);
            if ($n === 0) {
                return '';
            }
            if ($n === 1) {
                return 'M ' . $points[0]['x'] . ' ' . $points[0]['y'];
            }
            $d = 'M ' . round($points[0]['x'], 2) . ' ' . round($points[0]['y'], 2);
            for ($i = 0; $i < $n - 1; $i++) {
                $p0 = $points[$i];
                $p1 = $points[$i + 1];
                $cx = round(($p0['x'] + $p1['x']) / 2, 2);
                $d .= ' C ' . $cx . ' ' . round($p0['y'], 2) . ', ' . $cx . ' ' . round($p1['y'], 2) . ', ' . round($p1['x'], 2) . ' ' . round($p1['y'], 2);
            }

            return $d;
        };

        $incomePts = [];
        $outflowPts = [];
        foreach ($series as $idx => $pt) {
            $x = $count > 1 ? $padL + ($idx / ($count - 1)) * $plotW : $padL + ($plotW / 2);
            $yInc = $padT + $plotH - (($pt['income_piasters'] / $maxY) * $plotH);
            $yOut = $padT + $plotH - (($pt['outflows_piasters'] / $maxY) * $plotH);
            $incomePts[] = ['x' => $x, 'y' => $yInc, 'label' => $pt['label'], 'val' => $pt['income_piasters']];
            $outflowPts[] = ['x' => $x, 'y' => $yOut, 'label' => $pt['label'], 'val' => $pt['outflows_piasters']];
        }

        $incomeLine = $buildSmoothPath($incomePts);
        $outflowLine = $buildSmoothPath($outflowPts);
        $baseY = $padT + $plotH;
        $incomeArea = $count > 1
            ? $incomeLine . ' L ' . round($incomePts[$count - 1]['x'], 2) . ' ' . $baseY . ' L ' . round($incomePts[0]['x'], 2) . ' ' . $baseY . ' Z'
            : '';
        $outflowArea = $count > 1
            ? $outflowLine . ' L ' . round($outflowPts[$count - 1]['x'], 2) . ' ' . $baseY . ' L ' . round($outflowPts[0]['x'], 2) . ' ' . $baseY . ' Z'
            : '';
        $labelStep = max(1, (int) ceil($count / 8));
    @endphp

    <style>
        .brk-cards-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1.25rem;
        }
        .brk-charts-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }
        @media (max-width: 1024px) {
            .brk-cards-grid,
            .brk-charts-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 640px) {
            .brk-cards-grid,
            .brk-charts-grid {
                grid-template-columns: repeat(1, minmax(0, 1fr));
            }
        }
    </style>

    <div class="space-y-6">
        {{-- Period Filter Bar --}}
        <x-filament::section>
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div class="flex flex-wrap items-center gap-2">
                    <x-filament::button size="sm" :color="$preset === 'today' ? 'primary' : 'gray'" wire:click="applyPreset('today')">اليوم</x-filament::button>
                    <x-filament::button size="sm" :color="$preset === 'week' ? 'primary' : 'gray'" wire:click="applyPreset('week')">هذا الأسبوع</x-filament::button>
                    <x-filament::button size="sm" :color="$preset === 'month' ? 'primary' : 'gray'" wire:click="applyPreset('month')">هذا الشهر</x-filament::button>
                    <x-filament::button size="sm" :color="$preset === 'last_month' ? 'primary' : 'gray'" wire:click="applyPreset('last_month')">الشهر الماضي</x-filament::button>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <label class="text-xs font-medium space-y-1">
                        <span class="block text-gray-500">من تاريخ</span>
                        <input type="date" wire:model.live="fromDate" class="fi-input rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm px-3 py-1.5" />
                    </label>
                    <label class="text-xs font-medium space-y-1">
                        <span class="block text-gray-500">إلى تاريخ</span>
                        <input type="date" wire:model.live="toDate" class="fi-input rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm px-3 py-1.5" />
                    </label>
                </div>
            </div>
        </x-filament::section>

        {{-- Vibrant Gradient Money Boxes (3-column grid side-by-side) --}}
        <div class="brk-cards-grid">
            @foreach($cards as $card)
                <div class="rounded-2xl p-6 text-white shadow-md flex flex-col justify-between min-h-[130px] transition-transform duration-150 hover:-translate-y-0.5"
                     style="background: {{ $card['gradient'] }};">
                    <div class="text-sm font-semibold text-white/95">
                        {{ $card['title'] }}
                    </div>

                    <div class="mt-3 flex items-baseline justify-end gap-1.5" dir="ltr">
                        <span class="text-3xl font-extrabold tracking-tight text-white">
                            {{ $fmtNum($card['amount']) }}
                        </span>
                        <span class="text-base font-bold text-white/90">ج.م</span>
                    </div>

                    <div class="mt-2 text-[11px] text-white/85">
                        {{ $card['subtitle'] }}
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Smooth Area Curve Chart (منحنى الإيرادات مقابل المصروفات) --}}
        <x-filament::section>
            <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                <div>
                    <h3 class="text-sm font-bold text-gray-900 dark:text-white">منحنى الإيرادات مقابل المصروفات</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400">حركة التحصيل والمنصرف الفعلي خلال الفترة المحددة</p>
                </div>
                <div class="flex items-center gap-4 text-xs">
                    <span class="inline-flex items-center gap-1.5 font-medium text-gray-700 dark:text-gray-200">
                        <span class="w-3 h-3 rounded-full" style="background-color: #2563EB;"></span>
                        الإيرادات المحصّلة
                    </span>
                    <span class="inline-flex items-center gap-1.5 font-medium text-gray-700 dark:text-gray-200">
                        <span class="w-3 h-3 rounded-full" style="background-color: #E11D48;"></span>
                        المصروفات والمدفوعات
                    </span>
                </div>
            </div>

            <div class="w-full overflow-x-auto" dir="ltr">
                <svg viewBox="0 0 {{ $svgW }} {{ $svgH }}" class="w-full min-w-[520px] h-52">
                    <defs>
                        <linearGradient id="brkIncomeGrad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#2563EB" stop-opacity="0.28" />
                            <stop offset="100%" stop-color="#2563EB" stop-opacity="0.02" />
                        </linearGradient>
                        <linearGradient id="brkOutflowGrad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#E11D48" stop-opacity="0.22" />
                            <stop offset="100%" stop-color="#E11D48" stop-opacity="0.01" />
                        </linearGradient>
                    </defs>

                    {{-- Horizontal Grid Lines --}}
                    @for($g = 0; $g <= 4; $g++)
                        @php
                            $gy = $padT + ($g / 4) * $plotH;
                            $gVal = round(($maxY * (1 - $g / 4)) / 100);
                        @endphp
                        <line x1="{{ $padL }}" y1="{{ $gy }}" x2="{{ $svgW - $padR }}" y2="{{ $gy }}" stroke="#E2E8F0" stroke-dasharray="3 3" stroke-width="1" />
                        <text x="{{ $padL - 6 }}" y="{{ $gy + 3 }}" text-anchor="end" font-size="10" fill="#94A3B8">{{ number_format($gVal) }}</text>
                    @endfor

                    {{-- Area Fills --}}
                    @if($incomeArea !== '')
                        <path d="{{ $incomeArea }}" fill="url(#brkIncomeGrad)" />
                    @endif
                    @if($outflowArea !== '')
                        <path d="{{ $outflowArea }}" fill="url(#brkOutflowGrad)" />
                    @endif

                    {{-- Smooth Curves --}}
                    @if($outflowLine !== '')
                        <path d="{{ $outflowLine }}" fill="none" stroke="#E11D48" stroke-width="2.5" stroke-linecap="round" />
                    @endif
                    @if($incomeLine !== '')
                        <path d="{{ $incomeLine }}" fill="none" stroke="#2563EB" stroke-width="3" stroke-linecap="round" />
                    @endif

                    {{-- Data Points & X-Axis Labels --}}
                    @foreach($incomePts as $idx => $pt)
                        <circle cx="{{ round($pt['x'], 2) }}" cy="{{ round($pt['y'], 2) }}" r="3.5" fill="#2563EB" stroke="#FFFFFF" stroke-width="1.5">
                            <title>{{ $pt['label'] }} — إيراد: {{ $fmt($pt['val']) }}</title>
                        </circle>
                        <circle cx="{{ round($outflowPts[$idx]['x'], 2) }}" cy="{{ round($outflowPts[$idx]['y'], 2) }}" r="3.5" fill="#E11D48" stroke="#FFFFFF" stroke-width="1.5">
                            <title>{{ $pt['label'] }} — منصرف: {{ $fmt($outflowPts[$idx]['val']) }}</title>
                        </circle>

                        @if($idx % $labelStep === 0 || $idx === $count - 1)
                            <text x="{{ round($pt['x'], 2) }}" y="{{ $svgH - 6 }}" text-anchor="middle" font-size="10" fill="#64748B">{{ $pt['label'] }}</text>
                        @endif
                    @endforeach
                </svg>
            </div>
        </x-filament::section>

        {{-- Breakdown Grid: Payment Methods, Payroll, Expenses --}}
        <div class="brk-charts-grid">
            <div>
                <x-filament::section heading="الدخل حسب وسيلة الدفع">
                    <div class="space-y-2.5 text-sm">
                        @foreach($report['income']['by_method'] as $row)
                            <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-800 pb-1.5 text-xs">
                                <span>{{ $row['label'] }}</span>
                                <span class="font-bold">{{ $fmt($row['amount_piasters']) }}</span>
                            </div>
                        @endforeach
                    </div>
                </x-filament::section>
            </div>

            <div>
                <x-filament::section heading="المرتبات والسلف والجزاءات">
                    <div class="text-xs" style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.625rem;">
                        <div class="rounded-lg bg-gray-50 dark:bg-gray-800/60 p-2.5">
                            <div class="text-gray-500">المرتبات المصروفة</div>
                            <div class="font-bold text-sm mt-1">{{ $fmt($report['payroll']['salaries_paid_piasters']) }}</div>
                        </div>
                        <div class="rounded-lg bg-amber-50/70 dark:bg-amber-950/30 p-2.5">
                            <div class="text-gray-500">السلف المسجلة</div>
                            <div class="font-bold text-sm text-warning-600 mt-1">{{ $fmt($report['payroll']['advances_piasters']) }}</div>
                        </div>
                        <div class="rounded-lg bg-rose-50/70 dark:bg-rose-950/30 p-2.5">
                            <div class="text-gray-500">الجزاءات المخصومة</div>
                            <div class="font-bold text-sm text-danger-600 mt-1">{{ $fmt($report['payroll']['penalties_piasters']) }}</div>
                        </div>
                        <div class="rounded-lg bg-emerald-50/70 dark:bg-emerald-950/30 p-2.5">
                            <div class="text-gray-500">المكافآت</div>
                            <div class="font-bold text-sm text-success-600 mt-1">{{ $fmt($report['payroll']['bonuses_piasters']) }}</div>
                        </div>
                    </div>
                </x-filament::section>
            </div>

            <div>
                <x-filament::section heading="تفصيل المصروفات">
                    <div class="space-y-2.5 text-sm">
                        @foreach($report['expenses']['by_category'] as $row)
                            <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-800 pb-1.5 text-xs">
                                <span>{{ $row['label'] }}</span>
                                <span class="font-bold">{{ $fmt($row['amount_piasters']) }}</span>
                            </div>
                        @endforeach
                    </div>
                </x-filament::section>
            </div>
        </div>

        {{-- Doctors Breakdown --}}
        <x-filament::section heading="مستحقات الدكاترة ونصيب المركز">
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-right">
                    <thead class="border-b border-gray-200 dark:border-gray-700 text-xs text-gray-500">
                        <tr>
                            <th class="py-2 px-3">الطبيب</th>
                            <th class="py-2 px-3">التخصص</th>
                            <th class="py-2 px-3">الحالات</th>
                            <th class="py-2 px-3">من الكشف</th>
                            <th class="py-2 px-3">من التركيبات / المعامل</th>
                            <th class="py-2 px-3">إجمالي نصيب الطبيب</th>
                            <th class="py-2 px-3">نصيب المركز</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse($report['doctors']['breakdown'] as $doc)
                            <tr>
                                <td class="py-2 px-3 font-medium">{{ $doc['doctor_name'] }}</td>
                                <td class="py-2 px-3 text-gray-500">{{ $doc['specialty_name'] }}</td>
                                <td class="py-2 px-3">{{ $doc['cases_count'] }}</td>
                                <td class="py-2 px-3">{{ $fmt($doc['consult_doc_piasters']) }}</td>
                                <td class="py-2 px-3">{{ $fmt($doc['procedure_doc_piasters']) }}</td>
                                <td class="py-2 px-3 font-bold text-primary-600">{{ $fmt($doc['total_doc_piasters']) }}</td>
                                <td class="py-2 px-3 font-bold text-success-600">{{ $fmt($doc['total_center_piasters']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-4 text-center text-gray-500">لا توجد حالات مسجلة في هذه الفترة.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        {{-- Partners (Prosthetic Companies & External Labs) --}}
        <x-filament::section heading="شركات التركيبات والمعامل الخارجية">
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-right">
                    <thead class="border-b border-gray-200 dark:border-gray-700 text-xs text-gray-500">
                        <tr>
                            <th class="py-2 px-3">الجهة</th>
                            <th class="py-2 px-3">النوع</th>
                            <th class="py-2 px-3">مستحق الفترة</th>
                            <th class="py-2 px-3">مدفوع الفترة</th>
                            <th class="py-2 px-3">الإجمالي التراكمي</th>
                            <th class="py-2 px-3">المدفوع التراكمي</th>
                            <th class="py-2 px-3">المتبقي الحالي</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse($report['partners']['list'] as $partner)
                            <tr>
                                <td class="py-2 px-3 font-medium">{{ $partner['name'] }}</td>
                                <td class="py-2 px-3">{{ $partner['kind']->getLabel() }}</td>
                                <td class="py-2 px-3">{{ $fmt($partner['period_billed_piasters']) }}</td>
                                <td class="py-2 px-3 text-success-600">{{ $fmt($partner['period_paid_piasters']) }}</td>
                                <td class="py-2 px-3">{{ $fmt($partner['total_billed_piasters']) }}</td>
                                <td class="py-2 px-3">{{ $fmt($partner['total_paid_piasters']) }}</td>
                                <td class="py-2 px-3 font-bold {{ $partner['balance_piasters'] > 0 ? 'text-danger-600' : 'text-success-600' }}">
                                    {{ $fmt($partner['balance_piasters']) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-4 text-center text-gray-500">لا توجد شركات تركيبات أو معامل خارجية مسجلة.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
