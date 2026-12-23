<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="refresh" content="15">
    <title>شاشة الدور — مركز البركة الطبي</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: Tahoma, Arial, sans-serif;
            background: #0B2545;
            color: #F8FAFC;
            min-height: 100vh;
            padding: 24px;
        }
        .header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            background: #07172C;
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 18px;
            padding: 18px 24px;
            margin-bottom: 24px;
        }
        .brand {
            font-size: 26px;
            font-weight: 800;
            color: #14B8A6;
        }
        .sub {
            font-size: 14px;
            color: #CBD5E1;
            margin-top: 4px;
        }
        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .filter-btn {
            text-decoration: none;
            color: #E2E8F0;
            background: rgba(255, 255, 255, 0.08);
            padding: 8px 14px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 700;
        }
        .filter-btn.active {
            background: #0E7C7B;
            color: #FFFFFF;
        }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }
        .card {
            background: #FFFFFF;
            color: #0F172A;
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 18px 36px rgba(0, 0, 0, 0.25);
        }
        .card-head {
            background: #0E7C7B;
            color: #FFFFFF;
            padding: 14px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .clinic-name {
            font-size: 20px;
            font-weight: 800;
        }
        .waiting-badge {
            background: rgba(255, 255, 255, 0.2);
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 700;
        }
        .current-box {
            text-align: center;
            padding: 22px 18px;
            background: #E6F4F3;
            border-bottom: 1px solid #CBD5E1;
        }
        .current-label {
            font-size: 14px;
            font-weight: 700;
            color: #0A5E5D;
        }
        .current-num {
            font-size: 64px;
            font-weight: 900;
            color: #0B2545;
            line-height: 1.1;
            margin: 6px 0;
        }
        .current-doc {
            font-size: 15px;
            font-weight: 700;
            color: #334155;
        }
        .waiting-list {
            padding: 14px 18px;
        }
        .waiting-title {
            font-size: 13px;
            font-weight: 700;
            color: #64748B;
            margin-bottom: 10px;
        }
        .waiting-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .pill {
            background: #F1F5F9;
            border: 1px solid #CBD5E1;
            border-radius: 10px;
            padding: 8px 12px;
            font-weight: 800;
            font-size: 18px;
            color: #0B2545;
        }
        .empty {
            text-align: center;
            padding: 60px 20px;
            background: rgba(255, 255, 255, 0.06);
            border-radius: 18px;
            font-size: 20px;
            color: #CBD5E1;
        }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <div class="brand">مركز البركة الطبي — شاشة الدور</div>
            <div class="sub">التاريخ: <span dir="ltr">{{ $today }}</span> · يتم التحديث تلقائياً كل 15 ثانية</div>
        </div>

        <div class="filters">
            <a href="{{ route('queue.display') }}" class="filter-btn {{ $selectedSpecialty === '' ? 'active' : '' }}">كل العيادات</a>
            @foreach($specialties as $spec)
                <a href="{{ route('queue.display', ['specialty' => $spec->slug]) }}"
                   class="filter-btn {{ $selectedSpecialty === $spec->slug ? 'active' : '' }}">
                    {{ $spec->name }}
                </a>
            @endforeach
        </div>
    </div>

    @if(empty($queues))
        <div class="empty">لا توجد أدوار نشطة مسجلة اليوم حتى الآن.</div>
    @else
        <div class="grid">
            @foreach($queues as $q)
                <div class="card">
                    <div class="card-head">
                        <span class="clinic-name">{{ $q['clinic_name'] }}</span>
                        <span class="waiting-badge">في الانتظار: {{ $q['waiting_count'] }}</span>
                    </div>

                    <div class="current-box">
                        <div class="current-label">الدور الحالي</div>
                        <div class="current-num" dir="ltr">{{ $q['current_queue'] ?? '—' }}</div>
                        @if($q['doctor_name'])
                            <div class="current-doc">{{ $q['doctor_name'] }}</div>
                        @endif
                    </div>

                    <div class="waiting-list">
                        <div class="waiting-title">الأدوار التالية في الانتظار</div>
                        @if(empty($q['waiting']))
                            <div style="color: #94A3B8; font-size: 14px;">لا يوجد مرضى آخرون في الانتظار</div>
                        @else
                            <div class="waiting-pills">
                                @foreach($q['waiting'] as $item)
                                    <span class="pill" dir="ltr">#{{ $item['queue_number'] }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</body>
</html>
