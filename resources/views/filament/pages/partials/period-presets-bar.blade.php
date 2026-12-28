<div class="brk-period-bar">
    <div class="brk-period-segmented" role="group" aria-label="تصفية الفترة">
        <button type="button"
                wire:click="applyPreset('today')"
                class="brk-period-btn {{ $preset === 'today' ? 'is-active' : 'is-inactive' }}">
            اليوم
        </button>
        <button type="button"
                wire:click="applyPreset('week')"
                class="brk-period-btn {{ $preset === 'week' ? 'is-active' : 'is-inactive' }}">
            هذا الأسبوع
        </button>
        <button type="button"
                wire:click="applyPreset('month')"
                class="brk-period-btn {{ $preset === 'month' ? 'is-active' : 'is-inactive' }}">
            هذا الشهر
        </button>
        <button type="button"
                wire:click="applyPreset('year')"
                class="brk-period-btn {{ $preset === 'year' ? 'is-active' : 'is-inactive' }}">
            هذه السنة
        </button>
    </div>

    <div class="brk-period-range-badge" dir="rtl">
        <span>الفترة المحددة:</span>
        @if($fromDate === $toDate)
            <span dir="ltr">{{ $fromDate }}</span>
        @else
            <span>من</span>
            <span dir="ltr">{{ $fromDate }}</span>
            <span>إلى</span>
            <span dir="ltr">{{ $toDate }}</span>
        @endif
    </div>
</div>
