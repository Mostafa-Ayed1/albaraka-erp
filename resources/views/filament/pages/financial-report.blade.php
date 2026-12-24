<x-filament-panels::page>
    @php
        $report = $this->report;
        $fmt = fn (int $p): string => \App\Support\Money::format($p);
        $fmtNum = fn (int $p): string => number_format($p / 100, 2, '.', '');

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
        $nurseEarnings = $report['payroll']['nurse_earnings_piasters'] ?? 0;
        $salariesAndAdvances = $salariesPaid + $advances + $nurseEarnings;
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
                'subtitle' => 'نصيب المركز من الحالات المدفوعة: ' . $fmt($report['doctors']['total_center_share_piasters']),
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
                'title' => 'المرتبات والسلف والتمريض',
                'subtitle' => 'مرتبات: ' . $fmt($salariesPaid) . ' · سلف: ' . $fmt($advances) . ' · تمريض: ' . $fmt($nurseEarnings),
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
        .brk-stat-card {
            position: relative;
            overflow: hidden;
            border-radius: 1.125rem;
            padding: 1.35rem 1.5rem;
            min-height: 138px;
            color: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            box-shadow: 0 10px 22px -10px rgba(15, 23, 42, 0.35);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .brk-stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 26px -10px rgba(15, 23, 42, 0.45);
        }
        .brk-stat-card-title {
            font-size: 0.9rem;
            font-weight: 600;
            color: rgba(255, 255, 255, 0.95);
            position: relative;
            z-index: 1;
        }
        .brk-stat-card-value-row {
            margin-top: 0.75rem;
            display: flex;
            align-items: baseline;
            justify-content: flex-end;
            gap: 0.4rem;
            position: relative;
            z-index: 1;
        }
        .brk-stat-card-amount {
            font-size: 1.85rem;
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: -0.02em;
            color: #ffffff;
        }
        .brk-stat-card-currency {
            font-size: 1rem;
            font-weight: 700;
            color: rgba(255, 255, 255, 0.9);
        }
        .brk-stat-card-sub {
            margin-top: 0.6rem;
            font-size: 0.75rem;
            color: rgba(255, 255, 255, 0.85);
            position: relative;
            z-index: 1;
        }
        .brk-stat-card-wave {
            position: absolute;
            inset-inline-start: 0;
            inset-inline-end: 0;
            bottom: 0;
            width: 100%;
            height: 46px;
            pointer-events: none;
            opacity: 0.22;
        }
        .brk-charts-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }
        .brk-report-table {
            width: 100%;
            border-collapse: collapse;
            text-align: right;
            font-size: 0.875rem;
        }
        .brk-report-table th,
        .brk-report-table td {
            padding: 0.85rem 1.15rem;
            border-inline-end: 1px solid #e2e8f0;
            border-bottom: 1px solid #f1f5f9;
            white-space: nowrap;
        }
        .brk-report-table th:last-child,
        .brk-report-table td:last-child {
            border-inline-end: none;
        }
        .brk-report-table thead th {
            background-color: #475569;
            color: #ffffff;
            font-size: 0.8125rem;
            font-weight: 600;
            border-inline-end-color: rgba(255, 255, 255, 0.2);
        }
        .dark .brk-report-table tbody td {
            border-inline-end-color: rgba(255, 255, 255, 0.1);
            border-bottom-color: rgba(255, 255, 255, 0.08);
        }
        .brk-filter-stack {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        .brk-filter-top {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            justify-content: space-between;
            gap: 1rem;
        }
        .brk-filter-btn-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.65rem;
        }
        .brk-filter-dates {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 0.85rem;
        }
        .brk-filter-subgrid {
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
        }
        .brk-filter-box {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.65rem;
            padding: 0.85rem 1.05rem;
            border-radius: 0.85rem;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
        }
        .dark .brk-filter-box {
            background-color: rgba(255, 255, 255, 0.03);
            border-color: rgba(255, 255, 255, 0.1);
        }
        .brk-filter-box-label {
            font-size: 0.8125rem;
            font-weight: 700;
            color: #334155;
            padding-inline-end: 0.4rem;
            white-space: nowrap;
        }
        .dark .brk-filter-box-label {
            color: #cbd5e1;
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
        {{-- Period, Shift & Workstation Filter Bar --}}
        <x-filament::section>
            <div class="brk-filter-stack">
                <div class="brk-filter-top">
                    <div class="brk-filter-btn-group">
                        <x-filament::button size="sm" :color="$preset === 'today' ? 'primary' : 'gray'" wire:click="applyPreset('today')">اليوم</x-filament::button>
                        <x-filament::button size="sm" :color="$preset === 'week' ? 'primary' : 'gray'" wire:click="applyPreset('week')">هذا الأسبوع</x-filament::button>
                        <x-filament::button size="sm" :color="$preset === 'month' ? 'primary' : 'gray'" wire:click="applyPreset('month')">هذا الشهر</x-filament::button>
                        <x-filament::button size="sm" :color="$preset === 'last_month' ? 'primary' : 'gray'" wire:click="applyPreset('last_month')">الشهر الماضي</x-filament::button>
                    </div>

                    <div class="brk-filter-dates">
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

                <div class="brk-filter-subgrid">
                    <div class="brk-filter-box">
                        <span class="brk-filter-box-label">الشيفت (8 ساعات):</span>
                        <div class="brk-filter-btn-group">
                            <x-filament::button size="xs" :color="$shift === 'all' ? 'primary' : 'gray'" wire:click="applyShift('all')">
                                توتال اليوم / الكل (24 ساعة)
                            </x-filament::button>
                            @foreach(\App\Enums\WorkShift::cases() as $sCase)
                                <x-filament::button size="xs" :color="$shift === $sCase->value ? 'primary' : 'gray'" wire:click="applyShift('{{ $sCase->value }}')">
                                    {{ $sCase->getLabel() }}
                                </x-filament::button>
                            @endforeach
                        </div>
                    </div>

                    @if($this->workstations->isNotEmpty())
                        <div class="brk-filter-box">
                            <span class="brk-filter-box-label">الجهاز / النطاق:</span>
                            <div class="brk-filter-btn-group">
                                <x-filament::button size="xs" :color="$workstationId === 'all' ? 'primary' : 'gray'" wire:click="applyWorkstation('all')">
                                    كل السيستم (جميع الأجهزة)
                                </x-filament::button>
                                @foreach($this->workstations as $ws)
                                    <x-filament::button size="xs" :color="$workstationId === (string) $ws->id ? 'primary' : 'gray'" wire:click="applyWorkstation('{{ $ws->id }}')">
                                        {{ $ws->displayLabel() }}
                                    </x-filament::button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </x-filament::section>

        {{-- Vibrant Gradient Money Boxes (3-column grid side-by-side) --}}
        <div class="brk-cards-grid">
            @foreach($cards as $card)
                <div class="brk-stat-card" style="background: {{ $card['gradient'] }};">
                    <svg viewBox="0 0 300 60" preserveAspectRatio="none" class="brk-stat-card-wave" aria-hidden="true">
                        <path d="M0,38 C60,12 120,56 185,26 C235,4 270,34 300,18 L300,60 L0,60 Z" fill="#ffffff" />
                        <path d="M0,45 C75,20 140,58 210,30 C255,12 280,38 300,26" fill="none" stroke="#ffffff" stroke-width="2" />
                    </svg>

                    <div class="brk-stat-card-title">
                        {{ $card['title'] }}
                    </div>

                    <div class="brk-stat-card-value-row" dir="ltr">
                        <span class="brk-stat-card-amount">
                            {{ $fmtNum($card['amount']) }}
                        </span>
                        <span class="brk-stat-card-currency">ج.م</span>
                    </div>

                    <div class="brk-stat-card-sub">
                        {{ $card['subtitle'] }}
                    </div>
                </div>
            @endforeach
        </div>

        {{-- 3-Shifts (8h each) & Daily Total Table --}}
        @php
            $shiftBlock = $report['shifts'];
            $shiftTotal = $shiftBlock['total'];
            $totalTitle = $shiftBlock['is_single_day'] ? 'توتال اليوم (إجمالي 24 ساعة)' : 'توتال الفترة (إجمالي الـ 3 شيفتات)';
        @endphp
        <x-filament::section heading="تقسيم اليوم إلى 3 شيفتات (كل شيفت 8 ساعات) وتوتال اليوم">
            <div class="overflow-x-auto rounded-lg ring-1 ring-gray-200 dark:ring-gray-700">
                <table class="brk-report-table">
                    <thead>
                        <tr>
                            <th>الشيفت</th>
                            <th>الفترة الزمنية</th>
                            <th>الحالات</th>
                            <th>إجمالي الفواتير</th>
                            <th>الدخل المحصّل</th>
                            <th>نقدي</th>
                            <th>تحويلات / فيزا</th>
                            <th>المصروفات والمستلزمات</th>
                            <th>أتعاب الدكاترة</th>
                            <th>صافي الشيفت</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($shiftBlock['items'] as $sItem)
                            <tr wire:click="applyShift('{{ $sItem['key'] }}')"
                                class="cursor-pointer transition {{ $shift === $sItem['key'] ? 'bg-primary-50/70 dark:bg-primary-950/30 font-semibold' : 'hover:bg-gray-50 dark:hover:bg-gray-800/50' }}">
                                <td class="font-bold text-gray-900 dark:text-white">{{ $sItem['label'] }}</td>
                                <td class="text-xs text-gray-600 dark:text-gray-300" dir="ltr">{{ $sItem['time_range'] }}</td>
                                <td>{{ $sItem['appointments_count'] }}</td>
                                <td>{{ $fmt($sItem['invoiced_total_piasters']) }}</td>
                                <td class="font-bold text-primary-600">{{ $fmt($sItem['collected_total_piasters']) }}</td>
                                <td>{{ $fmt($sItem['cash_piasters']) }}</td>
                                <td>{{ $fmt($sItem['non_cash_piasters']) }}</td>
                                <td class="text-danger-600">{{ $fmt($sItem['expenses_piasters']) }}</td>
                                <td class="text-warning-600">{{ $fmt($sItem['doctor_share_piasters']) }}</td>
                                <td class="font-extrabold {{ $sItem['net_piasters'] >= 0 ? 'text-success-600' : 'text-danger-600' }}">
                                    {{ $fmt($sItem['net_piasters']) }}
                                </td>
                            </tr>
                        @endforeach
                        <tr wire:click="applyShift('all')"
                            class="cursor-pointer bg-slate-100 dark:bg-slate-800/80 font-extrabold border-t-2 border-slate-300 dark:border-slate-600">
                            <td colspan="2" class="text-gray-900 dark:text-white">{{ $totalTitle }}</td>
                            <td>{{ $shiftTotal['appointments_count'] }}</td>
                            <td>{{ $fmt($shiftTotal['invoiced_total_piasters']) }}</td>
                            <td class="text-primary-600">{{ $fmt($shiftTotal['collected_total_piasters']) }}</td>
                            <td>{{ $fmt($shiftTotal['cash_piasters']) }}</td>
                            <td>{{ $fmt($shiftTotal['non_cash_piasters']) }}</td>
                            <td class="text-danger-600">{{ $fmt($shiftTotal['expenses_piasters']) }}</td>
                            <td class="text-warning-600">{{ $fmt($shiftTotal['doctor_share_piasters']) }}</td>
                            <td class="{{ $shiftTotal['net_piasters'] >= 0 ? 'text-success-600' : 'text-danger-600' }}">
                                {{ $fmt($shiftTotal['net_piasters']) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </x-filament::section>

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
                        <text x="{{ $padL - 6 }}" y="{{ $gy + 3 }}" text-anchor="end" font-size="10" fill="#94A3B8">{{ number_format($gVal, 0, '.', '') }}</text>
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
            <div class="overflow-x-auto rounded-lg ring-1 ring-gray-200 dark:ring-gray-700">
                <table class="brk-report-table">
                    <thead>
                        <tr>
                            <th>الطبيب</th>
                            <th>التخصص</th>
                            <th>الحالات</th>
                            <th>من الكشف</th>
                            <th>من التركيبات / المعامل</th>
                            <th>إجمالي نصيب الطبيب</th>
                            <th>نصيب المركز</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['doctors']['breakdown'] as $doc)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                <td class="font-medium">{{ $doc['doctor_name'] }}</td>
                                <td class="text-gray-500">{{ $doc['specialty_name'] }}</td>
                                <td>{{ $doc['cases_count'] }}</td>
                                <td>{{ $fmt($doc['consult_doc_piasters']) }}</td>
                                <td>{{ $fmt($doc['procedure_doc_piasters']) }}</td>
                                <td class="font-bold text-primary-600">{{ $fmt($doc['total_doc_piasters']) }}</td>
                                <td class="font-bold text-success-600">{{ $fmt($doc['total_center_piasters']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-gray-500">لا توجد حالات مسجلة في هذه الفترة.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        {{-- Partners (Prosthetic Companies & External Labs) --}}
        <x-filament::section heading="شركات التركيبات والمعامل الخارجية">
            <div class="overflow-x-auto rounded-lg ring-1 ring-gray-200 dark:ring-gray-700">
                <table class="brk-report-table">
                    <thead>
                        <tr>
                            <th>الجهة</th>
                            <th>النوع</th>
                            <th>مستحق الفترة</th>
                            <th>مدفوع الفترة</th>
                            <th>الإجمالي التراكمي</th>
                            <th>المدفوع التراكمي</th>
                            <th>المتبقي الحالي</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['partners']['list'] as $partner)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                <td class="font-medium">{{ $partner['name'] }}</td>
                                <td>{{ $partner['kind']->getLabel() }}</td>
                                <td>{{ $fmt($partner['period_billed_piasters']) }}</td>
                                <td class="text-success-600">{{ $fmt($partner['period_paid_piasters']) }}</td>
                                <td>{{ $fmt($partner['total_billed_piasters']) }}</td>
                                <td>{{ $fmt($partner['total_paid_piasters']) }}</td>
                                <td class="font-bold {{ $partner['balance_piasters'] > 0 ? 'text-danger-600' : 'text-success-600' }}">
                                    {{ $fmt($partner['balance_piasters']) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-gray-500">لا توجد شركات تركيبات أو معامل خارجية مسجلة.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
