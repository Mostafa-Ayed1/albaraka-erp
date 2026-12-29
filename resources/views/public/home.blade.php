@extends('layouts.public')

@section('title', 'مركز البركة الطبي — القاهرة والجيزة | حجز العيادات والمعمل والخدمات المنزلية')
@section('meta_description', 'مركز البركة الطبي بالقاهرة والجيزة: احجز دورك أونلاين في جميع التخصصات الطبية أو اطلب الكشف المنزلي وجميع الخدمات الطبية المنزلية (تمريض، جراحة، سونار، رسم قلب، متابعة الضغط والسكر)، مع طوارئ 24 ساعة.')

@push('schema')
@php
    $clinicSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'MedicalClinic',
        'name' => 'مركز البركة الطبي — القاهرة والجيزة',
        'url' => url('/'),
        'address' => filled($settings['address'] ?? '') ? $settings['address'] : 'مركز البركة الطبي — القاهرة والجيزة',
        'telephone' => $settings['phone_booking'] ?? null,
    ];
@endphp
<script type="application/ld+json">{!! json_encode($clinicSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endpush

@section('content')
    @php
        $waRaw = filled($settings['phone_whatsapp'] ?? '') ? $settings['phone_whatsapp'] : '01038949414';
        $waDisplay = \App\Support\PhoneNormalizer::normalize($waRaw) ?: '01038949414';
        $waUrl = 'https://wa.me/' . \App\Support\PhoneNormalizer::toWhatsApp($waDisplay);
    @endphp
    {{-- CENTERED HERO BRAND HEADER --}}
    <div class="text-center flex flex-col items-center gap-2 pt-2">
        <div class="font-headline text-3xl sm:text-5xl font-extrabold text-primary tracking-tight leading-tight">
            مركز البركة الطبي
        </div>
        <div class="font-latin text-sm sm:text-base font-bold text-on-surface-muted" dir="ltr">
            Al Baraka Medical Center
        </div>
    </div>

    {{-- 3. HERO WITH CLINIC PHOTO --}}
    <section id="hero" class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-gutter-xl items-center">
        <div class="lg:col-span-6 flex flex-col gap-gutter-md">
            <span class="self-start inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-primary-container text-on-primary-container">
                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">verified</span>
                <span class="font-label text-label-sm">مركز البركة الطبي — خدمات متكاملة في القاهرة والجيزة</span>
            </span>

            <h1 class="font-headline text-headline-lg text-on-surface leading-snug">
                رعاية طبية متكاملة لك ولعائلتك في المركز أو في منزلك بالقاهرة والجيزة
            </h1>

            <p class="font-body text-body-md text-on-surface-subtle max-w-2xl">
                احجز دورك أونلاين فوراً في جميع التخصصات الطبية أو اطلب باقات المعمل والكشف المنزلي وجميع الخدمات الطبية المنزلية (تمريض، جراحة، سونار، رسم قلب، متابعة الضغط والسكر) مع طوارئ 24 ساعة.
            </p>

            <div class="flex flex-wrap items-center gap-3 pt-1">
                <a href="#booking" class="inline-flex items-center gap-2 px-5 py-3 rounded-md bg-primary hover:bg-primary-hover text-on-primary font-label text-label-lg shadow-sm transition-colors">
                    <span class="material-symbols-outlined text-[20px]" aria-hidden="true">event_available</span>
                    <span>احجز كشفك الآن</span>
                </a>
                <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 px-5 py-3 rounded-md bg-success hover:bg-primary-hover text-on-primary font-label text-label-lg shadow-sm transition-colors">
                    <span class="material-symbols-outlined text-[20px]" aria-hidden="true">chat</span>
                    <span>واتساب: <span class="font-latin" dir="ltr">{{ $waDisplay }}</span></span>
                </a>
                <a href="#about" class="inline-flex items-center gap-2 px-5 py-3 rounded-md bg-surface-card hover:bg-surface-subtle text-on-surface border border-outline-strong font-label text-label-lg transition-colors">
                    <span class="material-symbols-outlined text-[20px] text-primary" aria-hidden="true">photo_library</span>
                    <span>جولة داخل المركز</span>
                </a>
            </div>

            <div class="grid grid-cols-3 gap-2 sm:gap-4 pt-4 border-t border-outline tabular-nums">
                <div>
                    <div class="font-headline text-headline-md text-primary"><span dir="ltr">+50</span></div>
                    <div class="font-body text-body-sm text-on-surface-muted">طبيب</div>
                </div>
                <div>
                    <div class="font-headline text-headline-md text-primary"><span dir="ltr">+20</span></div>
                    <div class="font-body text-body-sm text-on-surface-muted">تخصص</div>
                </div>
                <div>
                    <div class="font-headline text-headline-md text-primary"><span dir="ltr">24/7</span></div>
                    <div class="font-body text-body-sm text-on-surface-muted">طوارئ ورعاية مستمرة</div>
                </div>
            </div>
        </div>

        <div class="lg:col-span-6 relative">
            <div class="rounded-xl overflow-hidden border border-outline shadow-sm bg-surface-card">
                @php
                    $heroImgFile = public_path('storage/clinic/baraka-banner.jpeg');
                    $heroImgVersion = file_exists($heroImgFile) ? (string) filemtime($heroImgFile) : '1';
                @endphp
                <img src="{{ asset('storage/clinic/baraka-banner.jpeg') . '?v=' . $heroImgVersion }}"
                    alt="واجهة مركز البركة الطبي — القاهرة والجيزة"
                    class="w-full h-auto max-h-[460px] object-contain object-center bg-surface-subtle">
                <div class="p-4 bg-surface-card border-t border-outline flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-success"></span>
                        <span class="font-label text-label-md text-on-surface">العيادات مفتوحة الآن • طوارئ 24 ساعة</span>
                    </div>
                    <a href="#booking" class="font-label text-label-md text-primary hover:underline">احجز دورك فوراً ←</a>
                </div>
            </div>
        </div>
    </section>

    {{-- 4. ABOUT SECTION WITH 9 REAL CLINIC PHOTOS --}}
    <section id="about" class="bg-surface-card rounded-xl border border-outline p-4 sm:p-gutter-xl shadow-sm flex flex-col gap-gutter-lg">
        <div class="flex flex-col gap-gutter-md">
            <span class="self-start px-3 py-1 rounded-full bg-primary-container text-on-primary-container font-label text-label-sm">عن مركز البركة الطبي</span>
            <h2 class="font-headline text-headline-md text-on-surface">خبرة طبية متكاملة لخدمة أهالينا في القاهرة والجيزة</h2>
            <p class="font-body text-body-md text-on-surface-subtle">
                يجمع المركز بين نخبة الاستشاريين ومعمل تحاليل متكامل ونظام حجز إلكتروني برقم الدور يضمن لك أقل وقت انتظار ودقة متابعة تاريخك المرضي.
            </p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                <div class="p-3 rounded-md bg-surface-subtle border border-outline flex items-center gap-2.5">
                    <span class="material-symbols-outlined text-[20px] text-primary" aria-hidden="true">confirmation_number</span>
                    <span class="font-label text-label-md text-on-surface">حجز فوري برقم الدور وكود الحجز</span>
                </div>
                <div class="p-3 rounded-md bg-surface-subtle border border-outline flex items-center gap-2.5">
                    <span class="material-symbols-outlined text-[20px] text-primary" aria-hidden="true">home_health</span>
                    <span class="font-label text-label-md text-on-surface">كشف وخدمات طبية منزلية يومية في القاهرة والجيزة</span>
                </div>
                <div class="p-3 rounded-md bg-surface-subtle border border-outline flex items-center gap-2.5">
                    <span class="material-symbols-outlined text-[20px] text-primary" aria-hidden="true">folder_shared</span>
                    <span class="font-label text-label-md text-on-surface">ملف طبي موحد وروشتة إلكترونية</span>
                </div>
                <div class="p-3 rounded-md bg-surface-subtle border border-outline flex items-center gap-2.5">
                    <span class="material-symbols-outlined text-[20px] text-primary" aria-hidden="true">emergency</span>
                    <span class="font-label text-label-md text-on-surface">قسم طوارئ ورعاية 24 ساعة يومياً</span>
                </div>
            </div>
        </div>

        <div class="pt-4 border-t border-outline flex flex-col gap-3">
            <div class="flex items-center justify-between gap-2">
                <h3 class="font-title text-title-md text-on-surface">صور حقيقية من داخل العيادات والاستقبال</h3>
                <span class="font-label text-label-sm text-on-surface-muted">القاهرة والجيزة — مركز البركة الطبي</span>
            </div>
            @php
                $gallery = [
                    ['file' => 'WhatsApp Image 2026-12-07 at 1.20.02 PM (1).jpeg', 'caption' => 'مكتب الاستقبال الرئيسي'],
                    ['file' => 'WhatsApp Image 2026-12-07 at 1.20.02 PM (2).jpeg', 'caption' => 'صالة الاستقبال والعيادات'],
                    ['file' => 'WhatsApp Image 2026-12-07 at 1.56.55 PM.jpeg', 'caption' => 'صالة انتظار المرضى'],
                    ['file' => 'WhatsApp Image 2026-12-07 at 1.20.01 PM (3).jpeg', 'caption' => 'غرف الكشف والطوارئ المجهزة'],
                    ['file' => 'WhatsApp Image 2026-12-07 at 1.20.01 PM (1).jpeg', 'caption' => 'عيادة العلاج الطبيعي والتأهيل'],
                    ['file' => 'WhatsApp Image 2026-12-07 at 1.20.01 PM.jpeg', 'caption' => 'عيادة الباطنة والتخصصات'],
                    ['file' => 'WhatsApp Image 2026-12-07 at 1.33.49 PM.jpeg', 'caption' => 'واجهة المركز والمدخل الرئيسي'],
                    ['file' => 'WhatsApp Image 2026-12-07 at 1.20.02 PM (3).jpeg', 'caption' => 'ممرات العيادات وأماكن الانتظار'],
                    ['file' => 'WhatsApp Image 2026-12-07 at 1.20.01 PM (2).jpeg', 'caption' => 'تجهيزات غرف الكشف الطبي'],
                ];
            @endphp
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-md">
                @foreach($gallery as $photo)
                    <figure class="rounded-lg overflow-hidden border border-outline bg-surface-subtle">
                        <img src="{{ asset('storage/clinic/' . $photo['file']) }}" alt="{{ $photo['caption'] }}" class="w-full aspect-[4/3] object-cover object-center" loading="lazy">
                        <figcaption class="px-3 py-2 font-label text-label-sm text-on-surface">{{ $photo['caption'] }}</figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 5. MAIN SERVICES & SPECIALTIES --}}
    <section id="specialties" class="flex flex-col gap-gutter-lg">
        <div class="flex flex-col gap-gutter-sm">
            <div>
                <h2 class="font-headline text-headline-md text-on-surface">الخدمات الرئيسية</h2>
                <p class="font-body text-body-sm text-on-surface-muted">خدمات طبية وتشخيصية متكاملة على مدار اليوم</p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-md">
                <div class="bg-surface-card rounded-lg border border-outline p-gutter-md shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <div class="w-12 h-12 rounded-md bg-error-container text-on-error-container flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]" aria-hidden="true">emergency</span>
                        </div>
                        <div>
                            <h3 class="font-title text-title-md text-on-surface">طوارئ 24 ساعة</h3>
                            <p class="font-body text-body-sm text-on-surface-subtle mt-0.5">استقبال الحالات الحرجة والإسعافات الأولية ورعاية الطوارئ على مدار الساعة.</p>
                        </div>
                    </div>
                    <a href="#contact" class="px-3 py-1.5 rounded-md bg-surface-subtle border border-outline text-on-surface font-label text-label-sm hover:border-primary shrink-0 self-end sm:self-center">اتصل الآن</a>
                </div>
                <div class="bg-surface-card rounded-lg border border-outline p-gutter-md shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <div class="w-12 h-12 rounded-md bg-primary-container text-on-primary-container flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]" aria-hidden="true">biotech</span>
                        </div>
                        <div>
                            <h3 class="font-title text-title-md text-on-surface">التحاليل الطبية والباقات</h3>
                            <p class="font-body text-body-sm text-on-surface-subtle mt-0.5">تحاليل طبية دقيقة وباقات فحص شاملة مع خدمة السحب المنزلي اليومي.</p>
                        </div>
                    </div>
                    <a href="#labs" class="px-3 py-1.5 rounded-md bg-primary text-on-primary font-label text-label-sm hover:bg-primary-hover shrink-0 self-end sm:self-center">الباقات</a>
                </div>
            </div>
        </div>

        {{-- HOME MEDICAL SERVICES SHOWCASE --}}
        <div id="home-services" class="bg-surface-card rounded-xl border border-outline p-4 sm:p-gutter-lg shadow-sm flex flex-col gap-gutter-md">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-primary-container text-on-primary-container font-label text-label-sm mb-2">
                        <span class="material-symbols-outlined text-[16px]" aria-hidden="true">home_health</span>
                        <span>متوفر في القاهرة والجيزة</span>
                    </span>
                    <h2 class="font-headline text-headline-md text-on-surface">الكشف المنزلي والخدمات الطبية المنزلية</h2>
                    <p class="font-body text-body-sm text-on-surface-muted mt-1">
                        نصل إليك أينما كنت في القاهرة والجيزة — كشف منزلي وجميع الخدمات الطبية والتمريضية والتشخيصية داخل منزلك
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-success hover:bg-primary-hover text-on-primary font-label text-label-md transition-colors">
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">chat</span>
                        <span>اطلب خدمة منزلية واتساب</span>
                    </a>
                    <a href="#booking"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-primary hover:bg-primary-hover text-on-primary font-label text-label-md transition-colors">
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">medical_services</span>
                        <span>احجز أونلاين</span>
                    </a>
                </div>
            </div>

            @php
                $homeMedicalServices = [
                    ['icon' => 'stethoscope', 'title' => 'كشف منزلي', 'desc' => 'زيارة أطباء متخصصين للمنزل لتقييم الحالة ومتابعة العلاج'],
                    ['icon' => 'vaccines', 'title' => 'خدمات التمريض المنزلي', 'desc' => 'تركيب محاليل، حقن، كانيولا، وغيار جروح على يد فريق تمريض متخصص'],
                    ['icon' => 'healing', 'title' => 'جراحة صغرى منزلية', 'desc' => 'خياطة الجروح، فتح الخراج، وإزالة الغرز ومتابعة ما بعد العمليات'],
                    ['icon' => 'ultrasound', 'title' => 'سونار منزلي', 'desc' => 'فحص بالموجات فوق الصوتية بأجهزة محمولة حديثة في منزلك'],
                    ['icon' => 'monitor_heart', 'title' => 'رسم قلب بالمنزل', 'desc' => 'عمل رسم قلب كهربائي فوري بالمنزل وتقييم الحالة القلبية'],
                    ['icon' => 'bloodtype', 'title' => 'متابعة الضغط والسكر', 'desc' => 'قياسات دورية دقيقة لمتابعة ضغط الدم ومستوى السكر بالمنزل'],
                    ['icon' => 'biotech', 'title' => 'سحب تحاليل منزلية', 'desc' => 'سحب العينات من المنزل وإرسال نتائج التحاليل فور جاهزيتها'],
                ];
            @endphp

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter-md">
                @foreach($homeMedicalServices as $hms)
                    <div class="p-gutter-md rounded-lg bg-surface-subtle border border-outline flex items-start gap-3">
                        <div class="w-10 h-10 rounded-md bg-primary-container text-on-primary-container flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[21px]" aria-hidden="true">{{ $hms['icon'] }}</span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="font-title text-title-md text-on-surface">{{ $hms['title'] }}</h3>
                            <p class="font-body text-body-sm text-on-surface-subtle mt-1">{{ $hms['desc'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        @if($specialties->isNotEmpty())
            <div class="flex flex-col gap-gutter-md">
                <div class="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h2 class="font-headline text-headline-md text-on-surface">العيادات والتخصصات ({{ $specialties->count() }} قسماً)</h2>
                        <p class="font-body text-body-sm text-on-surface-muted">اضغط على أي تخصص لاستعراض الأطباء وحجز موعد</p>
                    </div>
                    <a href="#doctors" class="font-label text-label-md text-primary hover:underline">عرض كل الأطباء</a>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-md">
                    @foreach($specialties as $specialty)
                        <a href="{{ route('specialties.show', $specialty) }}"
                            class="text-right bg-surface-card hover:border-primary rounded-lg border border-outline p-gutter-md shadow-sm flex items-start gap-3 transition-colors">
                            <div class="w-11 h-11 rounded-md bg-primary-container text-on-primary-container flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined text-[22px]" aria-hidden="true">{{ $specialty->icon }}</span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between gap-2">
                                    <h3 class="font-title text-title-md text-on-surface">{{ $specialty->name }}</h3>
                                    @if($specialty->effectiveFeeLabel())
                                        <span class="font-latin text-latin-sm text-primary font-bold shrink-0">{{ $specialty->effectiveFeeLabel() }}</span>
                                    @endif
                                </div>
                                @if($specialty->description)
                                    <p class="font-body text-body-sm text-on-surface-subtle mt-1">{{ $specialty->description }}</p>
                                @endif
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </section>

    {{-- 6. DOCTORS SECTION --}}
    @if($doctors->isNotEmpty())
        <section id="doctors" x-data="{ spec: 'all' }" class="flex flex-col gap-gutter-md">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="shrink-0">
                    <h2 class="font-headline text-headline-md text-on-surface">نخبة الأطباء والاستشاريين</h2>
                    <p class="font-body text-body-sm text-on-surface-muted">أسعار كشف محددة مسبقاً وحجز فوري برقم الدور</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex flex-nowrap sm:flex-wrap overflow-x-auto pb-1 sm:pb-0 gap-1.5 max-w-full">
                        <button type="button" @click="spec = 'all'"
                            :class="spec === 'all' ? 'bg-primary text-on-primary' : 'bg-surface-card border border-outline text-on-surface hover:border-primary'"
                            class="shrink-0 px-3 py-1.5 rounded-full font-label text-label-sm transition-colors">الكل</button>
                        @foreach($specialties as $specialty)
                            <button type="button" @click="spec = '{{ $specialty->id }}'"
                                :class="spec === '{{ $specialty->id }}' ? 'bg-primary text-on-primary' : 'bg-surface-card border border-outline text-on-surface hover:border-primary'"
                                class="shrink-0 px-3 py-1.5 rounded-full font-label text-label-sm transition-colors">{{ $specialty->name }}</button>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-md">
                @foreach($doctors as $doctor)
                    <article
                        x-show="spec === 'all' || spec === '{{ $doctor->specialty_id }}'"
                        class="bg-surface-card rounded-lg border border-outline overflow-hidden shadow-sm flex flex-col justify-between">
                        <div class="relative aspect-[4/3] bg-surface-subtle overflow-hidden flex items-center justify-center">
                            @if($doctor->photo)
                                <img src="{{ asset('storage/' . $doctor->photo) }}" alt="{{ $doctor->name }}" loading="lazy" class="w-full h-full object-contain object-center">
                            @else
                                <div class="flex flex-col items-center justify-center gap-1 text-on-primary-container">
                                    <span class="text-2xl font-extrabold">{{ $doctor->initials() }}</span>
                                    <span class="font-label text-label-sm">{{ $doctor->specialty?->name }}</span>
                                </div>
                            @endif
                        </div>
                        <div class="p-gutter-md flex flex-col gap-2 flex-1 justify-between">
                            <div>
                                <h3 class="font-title text-title-md text-on-surface">
                                    <a href="{{ route('doctors.show', $doctor) }}" class="hover:text-primary">{{ $doctor->name }}</a>
                                </h3>
                                @if(filled($doctor->title))
                                    <div class="font-body text-body-sm text-primary font-semibold">{{ $doctor->title }}</div>
                                @endif
                                <div class="font-body text-body-sm text-on-surface-subtle mt-1">{{ $doctor->scheduleText() }}</div>
                            </div>
                            <div class="pt-3 border-t border-outline flex flex-wrap items-center justify-between gap-2 tabular-nums">
                                <span class="font-title text-title-md text-on-surface">{{ $doctor->onlineFeeFormatted() }}</span>
                                <div class="flex items-center gap-1.5">
                                    <a href="{{ route('doctors.show', $doctor) }}" class="px-3 py-1.5 rounded-md bg-surface-subtle border border-outline text-on-surface font-label text-label-sm hover:border-primary">التفاصيل</a>
                                    <a href="#booking"
                                        onclick="Livewire.dispatch('select-doctor', { doctorId: {{ $doctor->id }} })"
                                        class="px-3 py-1.5 rounded-md bg-primary text-on-primary font-label text-label-sm hover:bg-primary-hover">احجز الآن</a>
                                </div>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    {{-- 7. LAB PACKAGES & TESTS SECTION --}}
    @if($services->isNotEmpty())
        <section id="labs"
            x-data="{
                tab: 'all',
                selected: [],
                toggle(id) {
                    const idx = this.selected.indexOf(id);
                    if (idx === -1) this.selected.push(id); else this.selected.splice(idx, 1);
                },
                sendToBooking() {
                    Livewire.dispatch('select-lab-services', { serviceIds: this.selected });
                    document.getElementById('booking')?.scrollIntoView({ behavior: 'smooth' });
                }
            }"
            class="bg-surface-card rounded-xl border border-outline p-4 sm:p-gutter-lg shadow-sm flex flex-col gap-gutter-md">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-headline text-headline-md text-on-surface">التحاليل والباقات الطبية</h2>
                    <p class="font-body text-body-sm text-on-surface-muted">باقات فحص شاملة وتحاليل طبية دقيقة مع إمكانية السحب المنزلي</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" @click="tab = 'all'" :class="tab === 'all' ? 'bg-primary text-on-primary' : 'bg-surface-subtle text-on-surface'" class="px-3 py-1.5 rounded-md font-label text-label-sm">الكل</button>
                    <button type="button" @click="tab = 'package'" :class="tab === 'package' ? 'bg-primary text-on-primary' : 'bg-surface-subtle text-on-surface'" class="px-3 py-1.5 rounded-md font-label text-label-sm">الباقات</button>
                    <button type="button" @click="tab = 'lab'" :class="tab === 'lab' ? 'bg-primary text-on-primary' : 'bg-surface-subtle text-on-surface'" class="px-3 py-1.5 rounded-md font-label text-label-sm">التحاليل</button>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-md tabular-nums">
                @foreach($services as $service)
                    <div x-show="tab === 'all' || tab === '{{ $service->type->value }}'"
                        @click="toggle({{ $service->id }})"
                        :class="selected.includes({{ $service->id }}) ? 'border-primary ring-2 ring-primary/30' : 'border-outline'"
                        class="p-gutter-md rounded-md bg-surface-subtle border cursor-pointer flex flex-col justify-between gap-3 transition-colors">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="px-2 py-0.5 rounded-full bg-primary-container text-on-primary-container font-label text-label-sm">
                                    {{ $service->fasting_hours > 0 ? "صيام {$service->fasting_hours} ساعات" : 'بدون صيام' }}
                                </span>
                                @if($service->orig_price_piasters > $service->price_piasters)
                                    <span class="text-body-sm text-on-surface-muted line-through">{{ \App\Support\Money::format($service->orig_price_piasters) }}</span>
                                @endif
                            </div>
                            <h3 class="font-title text-title-md text-on-surface mt-2">{{ $service->name }}</h3>
                            @if($service->details)
                                <p class="font-body text-body-sm text-on-surface-subtle mt-1">{{ $service->details }}</p>
                            @endif
                        </div>
                        <div class="flex items-center justify-between pt-2 border-t border-outline">
                            <span class="font-title text-title-md text-primary">{{ \App\Support\Money::format($service->price_piasters) }}</span>
                            <button type="button"
                                @click.stop="if (!selected.includes({{ $service->id }})) selected.push({{ $service->id }}); sendToBooking();"
                                class="px-3 py-1.5 rounded-md bg-primary text-on-primary font-label text-label-sm hover:bg-primary-hover">
                                {{ $service->type->value === 'package' ? 'طلب الباقة' : 'طلب التحليل' }}
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            <div x-show="selected.length > 0" class="p-3 rounded-lg bg-primary-container text-on-primary-container flex flex-wrap items-center justify-between gap-3 font-label text-label-md">
                <span>تم تحديد <span x-text="selected.length"></span> خدمة للحجز</span>
                <button type="button" @click="sendToBooking()" class="px-4 py-2 rounded-md bg-primary text-on-primary hover:bg-primary-hover">
                    نقل لنموذج الحجز
                </button>
            </div>
        </section>
    @endif

    {{-- 8. NEWS & MEDICAL AWARENESS --}}
    @if($newsPosts->isNotEmpty())
        <section id="news" class="flex flex-col gap-gutter-md">
            <div>
                <h2 class="font-headline text-headline-md text-on-surface">أخبار المركز والتوعية الطبية</h2>
                <p class="font-body text-body-sm text-on-surface-muted">أحدث الإعلانات والنصائح الطبية لمرضانا</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-md">
                @foreach($newsPosts as $post)
                    <article class="bg-surface-card rounded-lg border border-outline overflow-hidden shadow-sm flex flex-col justify-between">
                        @if($post->photo)
                            <div class="aspect-[16/10] bg-surface-subtle overflow-hidden">
                                <img src="{{ asset('storage/' . $post->photo) }}" alt="{{ $post->title }}" loading="lazy" class="w-full h-full object-cover">
                            </div>
                        @endif
                        <div class="p-gutter-md flex flex-col gap-2 flex-1 justify-between">
                            <div>
                                <div class="flex items-center justify-between text-label-sm text-on-surface-muted">
                                    <span class="text-primary font-bold">{{ $post->category }}</span>
                                    <span class="font-latin" dir="ltr">{{ $post->published_at->format('Y-m-d') }}</span>
                                </div>
                                <h3 class="font-title text-title-md text-on-surface mt-1">{{ $post->title }}</h3>
                                @if($post->excerpt)
                                    <p class="font-body text-body-sm text-on-surface-subtle mt-1">{{ $post->excerpt }}</p>
                                @endif
                            </div>
                            <a href="{{ route('news.show', $post) }}" class="self-start font-label text-label-md text-primary hover:underline pt-2">اقرأ المقال كاملاً ←</a>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    {{-- 8.5 DAILY DOCTORS SCHEDULE --}}
    @if($dailyScheduleVisible && $dailyScheduleRows->isNotEmpty())
        @php
            $scheduleSpecialties = $dailyScheduleRows
                ->map(fn (array $row): array => ['id' => $row['specialty_id'], 'name' => $row['specialty_name']])
                ->unique('id')
                ->values();
            $scheduleJsRows = $dailyScheduleRows->map(fn (array $row): array => [
                'id' => $row['doctor_id'],
                'spec' => $row['specialty_id'],
                'days' => $row['weekdays'],
            ])->values();
        @endphp
        <section id="daily-schedule"
            x-data='{
                day: @json((string) $todayWeekday),
                spec: "all",
                rows: @json($scheduleJsRows),
                matches(specId, days) {
                    const specOk = this.spec === "all" || String(specId) === String(this.spec);
                    const dayOk = this.day === "all" || days.includes(Number(this.day));
                    return specOk && dayOk;
                },
                hasAnyVisible() {
                    return this.rows.some((r) => this.matches(r.spec, r.days));
                }
            }'
            class="bg-surface-card rounded-xl border border-outline p-4 sm:p-gutter-lg shadow-sm flex flex-col gap-gutter-md">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-primary-container text-on-primary-container font-label text-label-sm mb-2">
                        <span class="material-symbols-outlined text-[16px]" aria-hidden="true">calendar_month</span>
                        <span>اليوم: {{ $weekdayLabels[$todayWeekday] ?? '' }}</span>
                    </span>
                    <h2 class="font-headline text-headline-md text-on-surface">{{ $dailyScheduleTitle }}</h2>
                    @if(filled($dailyScheduleSubtitle))
                        <p class="font-body text-body-sm text-on-surface-muted mt-1">{{ $dailyScheduleSubtitle }}</p>
                    @endif
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <label class="flex items-center gap-2 text-sm font-bold text-on-surface">
                        <span>التخصص:</span>
                        <select x-model="spec" class="px-3 py-2 rounded-md bg-surface-subtle border border-outline text-on-surface text-sm font-bold focus:border-primary outline-none">
                            <option value="all">كل التخصصات</option>
                            @foreach($scheduleSpecialties as $specItem)
                                <option value="{{ $specItem['id'] }}">{{ $specItem['name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </div>

            <div class="flex flex-nowrap sm:flex-wrap overflow-x-auto pb-1 sm:pb-0 gap-2">
                @foreach($weekdayLabels as $dayKey => $dayLabel)
                    <button type="button" @click="day = '{{ $dayKey }}'"
                        :class="day === '{{ $dayKey }}' ? 'bg-primary text-on-primary border-primary' : 'bg-surface-subtle text-on-surface border-outline hover:border-primary'"
                        class="shrink-0 px-3.5 py-2 rounded-full border font-label text-label-md transition-colors">
                        {{ $dayLabel }}@if((int) $dayKey === (int) $todayWeekday) (اليوم)@endif
                    </button>
                @endforeach
                <button type="button" @click="day = 'all'"
                    :class="day === 'all' ? 'bg-primary text-on-primary border-primary' : 'bg-surface-subtle text-on-surface border-outline hover:border-primary'"
                    class="shrink-0 px-3.5 py-2 rounded-full border font-label text-label-md transition-colors">
                    كل الأسبوع
                </button>
            </div>

            {{-- Desktop Table --}}
            <div class="hidden md:block overflow-x-auto rounded-lg border border-outline">
                <table class="w-full text-right border-collapse">
                    <thead class="bg-surface-subtle border-b border-outline text-on-surface text-sm font-extrabold">
                        <tr>
                            <th class="py-3 px-4">الطبيب</th>
                            <th class="py-3 px-4">التخصص</th>
                            <th class="py-3 px-4">سعر الكشف</th>
                            <th class="py-3 px-4">مواعيد التواجد</th>
                            <th class="py-3 px-4">الأيام</th>
                            <th class="py-3 px-4 text-center">الحجز</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline text-base">
                        @foreach($dailyScheduleRows as $row)
                            <tr x-show="matches({{ $row['specialty_id'] }}, {{ json_encode($row['weekdays']) }})" class="hover:bg-surface-subtle/60 transition-colors">
                                <td class="py-3.5 px-4">
                                    <a href="{{ route('doctors.show', $row['doctor']) }}" class="font-bold text-on-surface hover:text-primary">{{ $row['doctor']->name }}</a>
                                    @if(filled($row['doctor']->title))
                                        <div class="text-xs font-semibold text-on-surface-muted mt-0.5">{{ $row['doctor']->title }}</div>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4">
                                    <span class="px-2.5 py-1 rounded-full bg-primary-container text-on-primary-container text-xs font-bold">{{ $row['specialty_name'] }}</span>
                                </td>
                                <td class="py-3.5 px-4 font-bold text-primary tabular-nums">{{ $row['fee_label'] }}</td>
                                <td class="py-3.5 px-4 font-bold text-on-surface tabular-nums">
                                    <div>{{ $row['time_label'] }}</div>
                                    @if(filled($row['note']))
                                        <span class="inline-block mt-1 px-2 py-0.5 rounded bg-warning-container text-on-warning-container text-xs font-bold">{{ $row['note'] }}</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-sm font-semibold text-on-surface-subtle">
                                    <span>{{ $row['weekdays_label'] }}</span>
                                    @if(in_array($todayWeekday, $row['weekdays'], true))
                                        <span class="inline-block mr-1 px-2 py-0.5 rounded-full bg-success-container text-on-success-container text-xs font-bold">متاح اليوم</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <a href="#booking"
                                        onclick="Livewire.dispatch('select-doctor', { doctorId: {{ $row['doctor_id'] }} })"
                                        class="inline-flex items-center gap-1 px-4 py-2 rounded-md bg-primary hover:bg-primary-hover text-on-primary text-sm font-bold transition-colors whitespace-nowrap">
                                        احجز الآن
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile Cards --}}
            <div class="md:hidden grid grid-cols-1 gap-3">
                @foreach($dailyScheduleRows as $row)
                    <div x-show="matches({{ $row['specialty_id'] }}, {{ json_encode($row['weekdays']) }})" class="p-4 rounded-lg bg-surface-subtle border border-outline flex flex-col gap-2">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <a href="{{ route('doctors.show', $row['doctor']) }}" class="font-title text-base font-extrabold text-on-surface hover:text-primary">{{ $row['doctor']->name }}</a>
                                <div class="text-xs font-bold text-primary mt-0.5">{{ $row['specialty_name'] }} • {{ $row['fee_label'] }}</div>
                            </div>
                            @if(in_array($todayWeekday, $row['weekdays'], true))
                                <span class="px-2 py-0.5 rounded-full bg-success-container text-on-success-container text-xs font-bold shrink-0">متاح اليوم</span>
                            @endif
                        </div>
                        <div class="text-sm font-bold text-on-surface tabular-nums">{{ $row['time_label'] }}</div>
                        <div class="text-xs font-semibold text-on-surface-subtle">{{ $row['weekdays_label'] }}@if(filled($row['note'])) — {{ $row['note'] }}@endif</div>
                        <a href="#booking"
                            onclick="Livewire.dispatch('select-doctor', { doctorId: {{ $row['doctor_id'] }} })"
                            class="mt-1 text-center px-4 py-2.5 rounded-md bg-primary hover:bg-primary-hover text-on-primary text-sm font-bold transition-colors">
                            احجز الآن
                        </a>
                    </div>
                @endforeach
            </div>

            <div x-show="!hasAnyVisible()" class="p-6 text-center rounded-lg bg-surface-subtle border border-outline text-sm font-bold text-on-surface-muted">
                لا توجد مواعيد أطباء مسجلة لهذا اليوم والتخصص — اختر يوماً آخر أو عرض كل الأسبوع.
            </div>
        </section>
    @endif

    {{-- 9. INTERACTIVE BOOKING SECTION --}}
    <section id="booking" class="bg-surface-card rounded-xl border border-outline p-4 sm:p-gutter-xl shadow-sm grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-gutter-xl items-start">
        <div class="lg:col-span-5 flex flex-col gap-3">
            <span class="self-start px-3 py-1 rounded-full bg-primary-container text-on-primary-container font-label text-label-sm">حجز فوري أونلاين</span>
            <h2 class="font-headline text-headline-md text-on-surface">احجز دورك في العيادة أو اطلب خدمة منزلية</h2>
            <p class="font-body text-body-sm text-on-surface-subtle">
                بمجرد إرسال الطلب، يظهر لك مباشرة <strong>رقم الدور</strong> و<strong>كود الحجز</strong> لتتوجه لدفع الرسوم بالمركز أو التحويل الإلكتروني.
            </p>
            <div class="p-4 rounded-md bg-surface-subtle border border-outline flex flex-col gap-2 text-body-sm">
                <div class="flex items-center gap-2 font-label text-label-md text-on-surface">
                    <span class="material-symbols-outlined text-[18px] text-primary" aria-hidden="true">location_on</span>
                    <span>{{ filled($settings['address'] ?? '') ? $settings['address'] : 'مركز البركة الطبي — القاهرة والجيزة' }}</span>
                </div>
                <div class="flex items-start gap-2 text-on-surface-subtle">
                    <span class="material-symbols-outlined text-[18px] text-primary mt-0.5" aria-hidden="true">call</span>
                    <div class="flex flex-col gap-1 font-latin tabular-nums text-right">
                        <div class="flex flex-wrap items-center gap-1.5" dir="ltr">
                            <a href="tel:01038949414" class="hover:text-primary transition-colors">01038949414</a>
                            <span class="text-on-surface-muted">-</span>
                            <a href="tel:01038949415" class="hover:text-primary transition-colors">01038949415</a>
                        </div>
                        <div dir="ltr">
                            <a href="tel:0233835778" class="hover:text-primary transition-colors">0233835778</a>
                            <span class="font-body text-label-sm text-on-surface-muted" dir="rtl">(أرضي)</span>
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-2 text-on-surface-subtle">
                    <span class="material-symbols-outlined text-[18px] text-success" aria-hidden="true">chat</span>
                    <span class="font-label text-label-md text-on-surface">واتساب:</span>
                    <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer" class="font-latin text-latin-md text-success hover:underline tabular-nums" dir="ltr">{{ $waDisplay }}</a>
                </div>
            </div>
        </div>

        <div class="lg:col-span-7">
            <livewire:public-booking-form />
        </div>
    </section>

    {{-- 10. LOCATION MAP & WORKING HOURS --}}
    <section id="contact" class="bg-surface-card rounded-xl border border-outline p-4 sm:p-gutter-xl shadow-sm grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-gutter-xl items-stretch">
        <div class="lg:col-span-5 flex flex-col justify-between gap-4">
            <div class="flex flex-col gap-2">
                <span class="self-start px-3 py-1 rounded-full bg-primary-container text-on-primary-container font-label text-label-sm">موقع الفرع ومواعيد العمل</span>
                <h2 class="font-headline text-headline-md text-on-surface">زورونا في مركز البركة الطبي — القاهرة والجيزة</h2>
                <p class="font-body text-body-sm text-on-surface-subtle">
                    {{ filled($settings['address'] ?? '') ? $settings['address'] : 'مركز البركة الطبي — القاهرة والجيزة (عيادات متخصصة وخدمات طبية منزلية).' }}
                </p>
            </div>
            <div class="flex flex-col gap-2.5 text-body-sm">
                <div class="p-3 rounded-md bg-surface-subtle border border-outline flex flex-wrap items-center justify-between gap-2">
                    <span class="font-label text-label-md text-on-surface">مواعيد العمل</span>
                    <span class="font-body text-body-sm text-primary font-bold">
                        {{ filled($settings['working_hours'] ?? '') ? $settings['working_hours'] : 'تُحدد من لوحة التحكم' }}
                    </span>
                </div>
                <div class="p-3 rounded-md bg-surface-subtle border border-outline flex flex-wrap items-start justify-between gap-2">
                    <span class="font-label text-label-md text-on-surface">أرقام الحجز والطوارئ</span>
                    <div class="flex flex-col gap-1 items-end font-latin text-latin-md text-on-surface tabular-nums">
                        <div class="flex flex-wrap items-center justify-end gap-1.5" dir="ltr">
                            <a href="tel:01038949414" class="hover:text-primary transition-colors">01038949414</a>
                            <span class="text-on-surface-muted">-</span>
                            <a href="tel:01038949415" class="hover:text-primary transition-colors">01038949415</a>
                        </div>
                        <div dir="ltr">
                            <a href="tel:0233835778" class="hover:text-primary transition-colors">0233835778</a>
                            <span class="font-body text-label-sm text-on-surface-muted" dir="rtl">(أرضي)</span>
                        </div>
                    </div>
                </div>
                <div class="p-3 rounded-md bg-surface-subtle border border-outline flex flex-wrap items-center justify-between gap-2">
                    <span class="font-label text-label-md text-on-surface">واتساب المركز</span>
                    <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 font-latin text-latin-md text-success hover:underline tabular-nums" dir="ltr">
                        <span>{{ $waDisplay }}</span>
                        <span class="font-body text-label-sm px-2 py-0.5 rounded bg-success-container text-on-success-container" dir="rtl">محادثة واتساب</span>
                    </a>
                </div>
            </div>
        </div>

        <div class="lg:col-span-7 rounded-lg overflow-hidden border border-outline bg-surface-subtle min-h-[300px] flex flex-col justify-between p-4 gap-3">
            @php
                $mapUrl = filled($settings['map_url'] ?? '')
                    ? $settings['map_url']
                    : 'https://www.google.com/maps/place/%D9%85%D8%B1%D9%83%D8%B2+%D8%A7%D9%84%D8%A8%D8%B1%D9%83%D8%A9+%D8%A7%D9%84%D8%B7%D8%A8%D9%8A+%D8%A8%D8%A7%D9%84%D8%AC%D8%A7%D9%85%D8%B9+%D8%A7%D9%84%D9%83%D8%A8%D9%8A%D8%B1%E2%80%AD/@29.9972626,31.1488612,17z';
            @endphp
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-[24px] text-primary" aria-hidden="true">map</span>
                    <div>
                        <div class="font-title text-title-md text-on-surface">مركز البركة الطبي — القاهرة والجيزة</div>
                        <div class="font-latin text-latin-sm text-on-surface-muted" dir="ltr">29.9973° N, 31.1489° E • Cairo & Giza, Egypt</div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="https://www.google.com/maps/dir/?api=1&destination=29.9972626,31.1488612" target="_blank" rel="noopener noreferrer" class="px-3 py-2 rounded-md bg-surface-card border border-outline text-on-surface font-label text-label-sm hover:border-primary whitespace-nowrap">توجيهات الوصول</a>
                    <a href="{{ $mapUrl }}" target="_blank" rel="noopener noreferrer" class="px-3.5 py-2 rounded-md bg-primary text-on-primary font-label text-label-sm hover:bg-primary-hover whitespace-nowrap">فتح في Google Maps</a>
                </div>
            </div>
            <a href="{{ $mapUrl }}" target="_blank" rel="noopener noreferrer" aria-label="فتح موقع مركز البركة الطبي — القاهرة والجيزة على خرائط جوجل" class="block flex-1 rounded-md overflow-hidden border border-outline bg-surface-card min-h-[240px] relative group">
                <svg viewBox="0 0 640 260" class="w-full h-full min-h-[240px] block" role="img" aria-label="خريطة مركز البركة الطبي — القاهرة والجيزة">
                    <rect width="640" height="260" fill="#F1F5F9"></rect>
                    <rect x="24" y="20" width="170" height="78" rx="8" fill="#E2E8F0"></rect>
                    <rect x="218" y="20" width="190" height="78" rx="8" fill="#E2E8F0"></rect>
                    <rect x="432" y="20" width="184" height="78" rx="8" fill="#E2E8F0"></rect>
                    <rect x="24" y="162" width="170" height="78" rx="8" fill="#E2E8F0"></rect>
                    <rect x="218" y="162" width="190" height="78" rx="8" fill="#E2E8F0"></rect>
                    <rect x="432" y="162" width="184" height="78" rx="8" fill="#E2E8F0"></rect>
                    <rect x="194" y="0" width="24" height="260" fill="#FFFFFF"></rect>
                    <rect x="408" y="0" width="24" height="260" fill="#FFFFFF"></rect>
                    <rect x="0" y="108" width="640" height="44" fill="#FFFFFF"></rect>
                    <line x1="0" y1="130" x2="640" y2="130" stroke="#CBD5E1" stroke-width="2" stroke-dasharray="10 8"></line>
                    <text x="115" y="135" text-anchor="middle" fill="#475569" font-size="13" font-weight="700" font-family="Tajawal, Noto Sans Arabic, sans-serif">محور القاهرة الرئيسي</text>
                    <text x="520" y="135" text-anchor="middle" fill="#475569" font-size="12" font-weight="600" font-family="Tajawal, Noto Sans Arabic, sans-serif">اتجاه الجيزة</text>
                    <rect x="456" y="42" width="136" height="36" rx="6" fill="#CFE2FF" stroke="#0A3D8F" stroke-width="1.5"></rect>
                    <text x="524" y="64" text-anchor="middle" fill="#051E47" font-size="12" font-weight="700" font-family="Tajawal, Noto Sans Arabic, sans-serif">مركز البركة الطبي</text>
                    <circle cx="313" cy="96" r="24" fill="#0A3D8F" opacity="0.16"></circle>
                    <path d="M313 44 C298 44 287 55 287 70 C287 89 313 114 313 114 C313 114 339 89 339 70 C339 55 328 44 313 44 Z" fill="#0A3D8F"></path>
                    <circle cx="313" cy="69" r="9" fill="#FFFFFF"></circle>
                    <rect x="210" y="176" width="206" height="38" rx="8" fill="#051E47"></rect>
                    <text x="313" y="199" text-anchor="middle" fill="#FFFFFF" font-size="12" font-weight="700" font-family="Tajawal, Noto Sans Arabic, sans-serif">مركز البركة — القاهرة والجيزة</text>
                </svg>
            </a>
            <div class="text-label-sm text-on-surface-muted font-body">مركز البركة الطبي — القاهرة والجيزة • موقف سيارات متاح أمام المركز.</div>
        </div>
    </section>
@endsection
