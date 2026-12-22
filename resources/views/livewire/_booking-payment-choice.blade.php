<div class="sm:col-span-2 flex flex-col gap-2.5 pt-1">
    <span class="text-xs font-bold text-on-surface">طريقة الدفع المفضلة</span>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
        <label class="flex items-start gap-2 p-2.5 rounded-md border cursor-pointer transition-colors {{ $preferredPaymentMethod === 'cash' ? 'bg-primary-container border-primary text-on-primary-container' : 'bg-surface-subtle border-outline text-on-surface' }}">
            <input type="radio" wire:model.live="preferredPaymentMethod" value="cash" class="mt-0.5">
            <span class="flex flex-col">
                <span class="text-xs font-bold">نقدي في المكان</span>
                <span class="text-[11px] opacity-80">السداد عند الحضور بالمركز</span>
            </span>
        </label>

        <label class="flex items-start gap-2 p-2.5 rounded-md border cursor-pointer transition-colors {{ $preferredPaymentMethod === 'instapay' ? 'bg-primary-container border-primary text-on-primary-container' : 'bg-surface-subtle border-outline text-on-surface' }}">
            <input type="radio" wire:model.live="preferredPaymentMethod" value="instapay" class="mt-0.5">
            <span class="flex flex-col">
                <span class="text-xs font-bold">إنستاباي (InstaPay)</span>
                <span class="text-[11px] font-latin tabular-nums opacity-85" dir="ltr">{{ $transferPhone }}</span>
            </span>
        </label>

        <label class="flex items-start gap-2 p-2.5 rounded-md border cursor-pointer transition-colors {{ $preferredPaymentMethod === 'wallet' ? 'bg-primary-container border-primary text-on-primary-container' : 'bg-surface-subtle border-outline text-on-surface' }}">
            <input type="radio" wire:model.live="preferredPaymentMethod" value="wallet" class="mt-0.5">
            <span class="flex flex-col">
                <span class="text-xs font-bold">فودافون كاش</span>
                <span class="text-[11px] font-latin tabular-nums opacity-85" dir="ltr">{{ $transferPhone }}</span>
            </span>
        </label>
    </div>

    @error('preferredPaymentMethod') <span class="text-xs text-error">{{ $message }}</span> @enderror

    @if(in_array($preferredPaymentMethod, ['instapay', 'wallet'], true))
        <div class="p-3 rounded-md bg-info-container text-on-info-container border border-info/30 flex flex-col gap-2 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="font-bold">
                    حوّل عبر {{ $preferredPaymentMethod === 'instapay' ? 'إنستاباي (InstaPay)' : 'فودافون كاش' }} على الرقم:
                </span>
                <button type="button"
                        onclick="navigator.clipboard?.writeText('{{ $transferPhone }}')"
                        title="نسخ الرقم"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded bg-surface-card border border-outline font-latin font-extrabold text-sm text-primary tabular-nums cursor-pointer"
                        dir="ltr">
                    <span>{{ $transferPhone }}</span>
                    <span class="material-symbols-outlined text-[15px]" aria-hidden="true">content_copy</span>
                </button>
            </div>
            <label class="flex flex-col gap-1">
                <span class="font-bold opacity-90">رقم العملية أو الرقم المحوّل منه (اختياري):</span>
                <input type="text"
                       wire:model="paymentReferenceNote"
                       maxlength="120"
                       placeholder="مثال: رقم المرجع أو 010xxxxxxxx"
                       class="px-3 py-2 rounded-md bg-surface-card border border-outline text-on-surface text-xs focus:border-primary outline-none">
            </label>
            @error('paymentReferenceNote') <span class="text-xs text-error">{{ $message }}</span> @enderror
        </div>
    @endif
</div>
