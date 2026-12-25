<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ريسيت حجز {{ $appointment->booking_code }}</title>
    <style>
        @page {
            size: 80mm auto;
            margin: 3mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 16px 8px;
            font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif;
            background: #f1f5f9;
            color: #111827;
        }
        .no-print {
            text-align: center;
            margin-bottom: 14px;
        }
        .print-btn {
            background: #0E7C7B;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            padding: 8px 20px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
        }
        .receipt {
            width: 74mm;
            max-width: 100%;
            margin: 0 auto;
            background: #ffffff;
            padding: 10px 10px 14px;
            border-radius: 6px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
            font-size: 13px;
            line-height: 1.65;
        }
        .brand-logo {
            text-align: center;
            margin-bottom: 4px;
        }
        .brand-badge {
            display: inline-block;
            border-right: 3px solid #111827;
            border-left: 3px solid #111827;
            padding: 2px 12px;
            font-size: 20px;
            font-weight: 900;
            letter-spacing: 0.5px;
        }
        .brand-title {
            text-align: center;
            font-size: 18px;
            font-weight: 800;
            margin: 2px 0 6px;
        }
        .dashed {
            border: none;
            border-top: 1.5px dashed #111827;
            margin: 8px 0;
        }
        .info-block {
            text-align: center;
            font-size: 13px;
        }
        .info-line {
            margin: 2px 0;
        }
        .section-heading {
            text-align: center;
            font-size: 16px;
            font-weight: 800;
            margin: 4px 0 6px;
        }
        .item-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin: 3px 0;
            font-size: 13px;
        }
        .item-name {
            text-align: right;
            font-weight: 600;
        }
        .item-price {
            text-align: left;
            font-weight: 700;
            white-space: nowrap;
        }
        .total-line {
            text-align: center;
            font-size: 16px;
            font-weight: 900;
            margin: 6px 0 2px;
        }
        .sub-pay {
            text-align: center;
            font-size: 12px;
            margin-top: 2px;
        }
        .footer-thanks {
            text-align: center;
            font-size: 13px;
            font-weight: 600;
            margin-top: 10px;
        }
        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            .receipt {
                width: 100%;
                box-shadow: none;
                border-radius: 0;
                padding: 0;
            }
        }
    </style>
</head>
<body @if(!request()->boolean('embed')) onload="setTimeout(() => window.print(), 250)" @endif>
    <div class="no-print">
        <button type="button" class="print-btn" onclick="window.print()">طباعة الريسيت</button>
    </div>

    <div class="receipt">
        <div class="brand-logo">
            <span class="brand-badge">البركة</span>
        </div>
        <div class="brand-title">مركز البركة الطبي</div>

        <hr class="dashed">

        <div class="info-block">
            <div class="info-line">اسم المريض : {{ $appointment->patient_name }}</div>
            @if($appointment->doctor)
                <div class="info-line">اسم الدكتور : {{ $appointment->doctor->name }}</div>
            @else
                <div class="info-line">النوع : {{ $appointment->type->getLabel() }}</div>
            @endif
            <div class="info-line" dir="rtl">
                ميعاد الحجز :
                <span dir="ltr">
                    {{ $appointment->appointment_date?->format('d-m-Y') }}
                    {{ $appointment->slot_time ? $appointment->slot_time . ':00' : '' }}
                </span>
            </div>
            <div class="info-line">الدور : {{ $queueNumber }}</div>
            <div class="info-line" style="font-size: 11px;">كود الحجز : <span dir="ltr">{{ $appointment->booking_code }}</span></div>
        </div>

        <hr class="dashed">

        @php
            $itemsSum = (int) $appointment->items->sum('line_total_piasters');
            $showItemsBreakdown = $appointment->items->isNotEmpty() && $itemsSum === (int) $appointment->total_piasters;
        @endphp

        @if($showItemsBreakdown)
            <div class="section-heading">الخدمات</div>

            @foreach($appointment->items as $item)
                <div class="item-row">
                    <span class="item-name">
                        {{ $item->item_name_snapshot }}
                        @if($item->quantity > 1)
                            (× {{ $item->quantity }})
                        @endif
                    </span>
                    <span class="item-price" dir="ltr">{{ number_format($item->line_total_piasters / 100, 2, '.', '') }} ج</span>
                </div>
            @endforeach

            <hr class="dashed">
        @endif

        <div class="total-line">
            إجمالي السعر : <span dir="ltr">{{ number_format($appointment->total_piasters / 100, 2, '.', '') }} ج</span>
        </div>

        @if($appointment->paid_piasters > 0 && $appointment->remaining_piasters > 0)
            <div class="sub-pay">
                المدفوع : {{ number_format($appointment->paid_piasters / 100, 2, '.', '') }} ج ·
                المتبقي : {{ number_format($appointment->remaining_piasters / 100, 2, '.', '') }} ج
            </div>
        @endif

        <div class="footer-thanks">شكراً لزيارتكم</div>
    </div>
</body>
</html>
