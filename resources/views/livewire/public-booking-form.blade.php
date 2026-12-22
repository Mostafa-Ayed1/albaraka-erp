<div class="flex flex-col gap-4">
    <div class="flex flex-wrap gap-2 border-b border-outline pb-3">
        <button type="button" wire:click="setTab('clinic')"
            class="px-3.5 py-2 rounded-md text-xs font-bold transition-colors {{ $tab === 'clinic' ? 'bg-primary text-on-primary' : 'bg-surface-subtle text-on-surface border border-outline' }}">
            حجز عيادة
        </button>
        <button type="button" wire:click="setTab('lab')"
            class="px-3.5 py-2 rounded-md text-xs font-bold transition-colors {{ $tab === 'lab' ? 'bg-primary text-on-primary' : 'bg-surface-subtle text-on-surface border border-outline' }}">
            أشعة / تحاليل / سحب منزلي
        </button>
        <button type="button" wire:click="setTab('prescription')"
            class="px-3.5 py-2 rounded-md text-xs font-bold transition-colors {{ $tab === 'prescription' ? 'bg-primary text-on-primary' : 'bg-surface-subtle text-on-surface border border-outline' }}">
            إرسال روشتة على واتساب
        </button>
    </div>

    @if($confirmedBookingCode)
        <div class="p-4 rounded-lg bg-success-container text-on-success-container border border-success/30 flex flex-col gap-2">
            <div class="flex items-center justify-between gap-2">
                <span class="font-bold text-sm">تم تسجيل طلب الحجز بنجاح</span>
                <span class="font-latin font-extrabold text-base tabular-nums" dir="ltr">{{ $confirmedBookingCode }}</span>
            </div>
            <p class="text-xs leading-relaxed">{{ $confirmedMessage }}</p>
            @if($confirmedTotalFormatted)
                <div class="text-xs font-bold">التكلفة التقديرية: {{ $confirmedTotalFormatted }}</div>
            @endif
        </div>
    @elseif($confirmedMessage && $tab === 'prescription')
        <div class="p-4 rounded-lg bg-info-container text-on-info-container border border-info/30 flex flex-col gap-2">
            <p class="text-xs font-bold">{{ $confirmedMessage }}</p>
            @if($whatsappPrescriptionUrl)
                <a href="{{ $whatsappPrescriptionUrl }}" target="_blank" rel="noopener noreferrer"
                    class="self-start inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-primary text-on-primary text-xs font-bold">
                    فتح واتساب الآن
                </a>
            @else
                <span class="text-xs">يرجى التواصل مع الاستقبال على رقم المركز لإرسال الروشتة.</span>
            @endif
        </div>
    @endif

    @if($tab === 'clinic')
        <form wire:submit="submitClinic" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div class="hidden" aria-hidden="true">
                <input type="text" wire:model="websiteUrl" tabindex="-1" autocomplete="off">
            </div>

            <label class="flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">التخصص</span>
                <select wire:model.live="specialtyId" class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface text-sm focus:border-primary outline-none">
                    <option value="">اختر التخصص</option>
                    @foreach($specialties as $specialty)
                        <option value="{{ $specialty->id }}">{{ $specialty->name }}</option>
                    @endforeach
                </select>
            </label>

            <label class="flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">الطبيب</span>
                <select wire:model.live="doctorId" class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface text-sm focus:border-primary outline-none">
                    <option value="">اختر الطبيب</option>
                    @foreach($doctors as $doc)
                        <option value="{{ $doc->id }}">{{ $doc->name }} ({{ $doc->feeFormatted() }})</option>
                    @endforeach
                </select>
                @error('doctorId') <span class="text-xs text-error">{{ $message }}</span> @enderror
            </label>

            <label class="flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">التاريخ</span>
                <input type="date" wire:model.live="appointmentDate" min="{{ $minDate }}" max="{{ $maxDate }}"
                    class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface text-sm focus:border-primary outline-none">
                @error('appointmentDate') <span class="text-xs text-error">{{ $message }}</span> @enderror
            </label>

            <label class="flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">الموعد المتاح</span>
                <select wire:model="slotTime" class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface text-sm focus:border-primary outline-none">
                    <option value="">اختر الموعد</option>
                    @foreach($availableSlotsList as $slot)
                        <option value="{{ $slot['value'] }}" @disabled($slot['taken'])>
                            {{ $slot['label'] }}{{ $slot['taken'] ? ' (محجوز)' : '' }}
                        </option>
                    @endforeach
                </select>
                @if($doctorId && $appointmentDate && $availableSlotsList->isEmpty())
                    <span class="text-xs text-warning">لا توجد مواعيد متاحة في هذا اليوم.</span>
                @endif
                @error('slotTime') <span class="text-xs text-error">{{ $message }}</span> @enderror
            </label>

            <label class="flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">اسم المريض</span>
                <input type="text" wire:model="patientName" required placeholder="الاسم ثلاثي"
                    class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface text-sm focus:border-primary outline-none">
                @error('patientName') <span class="text-xs text-error">{{ $message }}</span> @enderror
            </label>

            <label class="flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">رقم الموبايل</span>
                <input type="tel" wire:model="patientPhone" required dir="ltr" placeholder="010xxxxxxxx"
                    class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface font-latin text-sm focus:border-primary outline-none">
                @error('patientPhone') <span class="text-xs text-error">{{ $message }}</span> @enderror
            </label>

            @if($turnstileEnabled)
                <div class="sm:col-span-2" wire:ignore>
                    <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}"></div>
                </div>
                @error('turnstileToken') <span class="sm:col-span-2 text-xs text-error">{{ $message }}</span> @enderror
            @endif

            @include('livewire._booking-payment-choice')

            <div class="sm:col-span-2">
                <button type="submit" wire:loading.attr="disabled"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-md bg-primary hover:bg-primary-hover text-on-primary text-sm font-bold shadow-sm transition-colors">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">send</span>
                    <span>إرسال طلب الحجز</span>
                </button>
            </div>
        </form>
    @elseif($tab === 'lab')
        <form wire:submit="submitLab" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div class="hidden" aria-hidden="true">
                <input type="text" wire:model="websiteUrl" tabindex="-1" autocomplete="off">
            </div>

            <div class="sm:col-span-2 flex flex-wrap gap-2">
                <label class="inline-flex items-center gap-2 px-3 py-2 rounded-md bg-surface-subtle border border-outline cursor-pointer text-xs font-bold">
                    <input type="radio" wire:model.live="labMode" value="lab">
                    <span>داخل المركز</span>
                </label>
                <label class="inline-flex items-center gap-2 px-3 py-2 rounded-md bg-surface-subtle border border-outline cursor-pointer text-xs font-bold">
                    <input type="radio" wire:model.live="labMode" value="home">
                    <span>سحب منزلي (+ {{ $homeVisitFeeFormatted }})</span>
                </label>
            </div>

            <div class="sm:col-span-2 flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">اختر الأشعة أو التحاليل أو الباقات</span>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto p-2 rounded-md bg-surface-subtle border border-outline">
                    @foreach($services as $service)
                        <label class="flex items-center justify-between gap-2 p-2 rounded bg-surface-card border border-outline text-xs cursor-pointer">
                            <span class="flex items-center gap-2">
                                <input type="checkbox" wire:model.live="selectedServiceIds" value="{{ $service->id }}">
                                <span class="font-bold">{{ $service->name }}</span>
                            </span>
                            <span class="font-latin font-bold text-primary">{{ \App\Support\Money::format($service->price_piasters) }}</span>
                        </label>
                    @endforeach
                </div>
                @error('selectedServiceIds') <span class="text-xs text-error">{{ $message }}</span> @enderror
            </div>

            @if($maxFastingHours > 0)
                <div class="sm:col-span-2 p-2.5 rounded-md bg-warning-container text-on-warning-container text-xs font-bold">
                    تنبيه: التحاليل المختارة تتطلب صيام {{ $maxFastingHours }} ساعة قبل سحب العينة.
                </div>
            @endif

            <div class="sm:col-span-2 p-2.5 rounded-md bg-primary-container text-on-primary-container text-xs font-bold flex items-center justify-between">
                <span>الإجمالي المحسوب:</span>
                <span>{{ $labTotalFormatted }}</span>
            </div>

            <label class="flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">التاريخ</span>
                <input type="date" wire:model="appointmentDate" min="{{ $minDate }}" max="{{ $maxDate }}"
                    class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface text-sm focus:border-primary outline-none">
            </label>

            <label class="flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">الفترة المفضلة</span>
                <select wire:model="labPeriod" class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface text-sm focus:border-primary outline-none">
                    <option value="09:00">صباحاً (09:00 ص)</option>
                    <option value="12:00">ظهراً (12:00 م)</option>
                    <option value="15:00">عصراً (03:00 م)</option>
                    <option value="18:00">مساءً (06:00 م)</option>
                    <option value="20:00">ليلاً (08:00 م)</option>
                </select>
            </label>

            <label class="flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">اسم المريض</span>
                <input type="text" wire:model="patientName" required placeholder="الاسم ثلاثي"
                    class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface text-sm focus:border-primary outline-none">
                @error('patientName') <span class="text-xs text-error">{{ $message }}</span> @enderror
            </label>

            <label class="flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">رقم الموبايل</span>
                <input type="tel" wire:model="patientPhone" required dir="ltr" placeholder="010xxxxxxxx"
                    class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface font-latin text-sm focus:border-primary outline-none">
                @error('patientPhone') <span class="text-xs text-error">{{ $message }}</span> @enderror
            </label>

            @if($labMode === 'home')
                <label class="sm:col-span-2 flex flex-col gap-1">
                    <span class="text-xs font-bold text-on-surface">العنوان بالتفصيل</span>
                    <input type="text" wire:model="address" required placeholder="الشارع، رقم العقار، الدور، الشقة"
                        class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface text-sm focus:border-primary outline-none">
                    @error('address') <span class="text-xs text-error">{{ $message }}</span> @enderror
                </label>
            @endif

            @include('livewire._booking-payment-choice')

            <div class="sm:col-span-2">
                <button type="submit" wire:loading.attr="disabled"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-md bg-primary hover:bg-primary-hover text-on-primary text-sm font-bold shadow-sm transition-colors">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">send</span>
                    <span>إرسال طلب الأشعة / التحليل</span>
                </button>
            </div>
        </form>
    @else
        <form wire:submit="submitPrescription" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <label class="flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">اسم المريض</span>
                <input type="text" wire:model="patientName" required placeholder="الاسم ثلاثي"
                    class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface text-sm focus:border-primary outline-none">
                @error('patientName') <span class="text-xs text-error">{{ $message }}</span> @enderror
            </label>

            <label class="flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">رقم الموبايل</span>
                <input type="tel" wire:model="patientPhone" required dir="ltr" placeholder="010xxxxxxxx"
                    class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface font-latin text-sm focus:border-primary outline-none">
                @error('patientPhone') <span class="text-xs text-error">{{ $message }}</span> @enderror
            </label>

            <label class="sm:col-span-2 flex flex-col gap-1">
                <span class="text-xs font-bold text-on-surface">ملاحظات (اختياري)</span>
                <textarea wire:model="notes" rows="2" placeholder="أي تفاصيل إضافية..."
                    class="px-3 py-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface text-sm focus:border-primary outline-none"></textarea>
            </label>

            <div class="sm:col-span-2">
                <button type="submit"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-md bg-primary hover:bg-primary-hover text-on-primary text-sm font-bold shadow-sm transition-colors">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">chat</span>
                    <span>تجهيز رسالة واتساب</span>
                </button>
            </div>
        </form>
    @endif
</div>
