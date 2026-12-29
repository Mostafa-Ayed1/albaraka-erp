<!DOCTYPE html>
<html lang="ar" dir="rtl" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'مركز البركة الطبي — القاهرة والجيزة')</title>
    <meta name="description" content="@yield('meta_description', 'مركز البركة الطبي — القاهرة والجيزة: حجز عيادات أونلاين برقم الدور، تحاليل طبية، وكشف وخدمات طبية منزلية شاملة.')">
    <link rel="canonical" href="@yield('canonical', url()->current())">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Arabic:wght@400;500;600;700&family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('albaraka_theme');
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (saved === 'dark' || (!saved && prefersDark)) {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
    </script>
    @stack('schema')
</head>
<body class="bg-surface text-on-surface font-body antialiased overflow-x-hidden">

    @if(($settings['topbar_visible'] ?? '0') === '1' && filled($settings['topbar_message'] ?? ''))
        <div class="bg-primary text-on-primary border-b border-primary-hover">
            <div class="max-w-[1560px] mx-auto px-4 sm:px-8 py-2 flex flex-wrap items-center justify-between gap-2 text-xs font-bold">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="material-symbols-outlined text-[16px] shrink-0" aria-hidden="true">campaign</span>
                    <span>{{ $settings['topbar_message'] }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-3 tabular-nums">
                    @if(filled($settings['phone_booking'] ?? ''))
                        <span class="font-latin" dir="ltr">{{ $settings['phone_booking'] }}</span>
                    @endif
                    @if(filled($settings['working_hours'] ?? ''))
                        <span>{{ $settings['working_hours'] }}</span>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <header class="sticky top-0 z-30 h-[82px] sm:h-[88px] bg-surface-card border-b border-outline shadow-sm">
        <div class="max-w-[1560px] mx-auto h-full px-4 sm:px-8 flex items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="flex items-center gap-3.5 min-w-0">
                <img src="{{ asset('storage/clinic/logo.jpeg') }}" alt="شعار مركز البركة الطبي" class="w-12 h-12 sm:w-14 sm:h-14 rounded-full object-cover border border-outline bg-surface-card shrink-0">
                <div class="min-w-0">
                    <div class="font-title text-xl sm:text-2xl font-extrabold text-primary leading-tight truncate">مركز البركة الطبي</div>
                    <div class="font-latin text-xs sm:text-sm font-bold text-on-surface-muted truncate" dir="ltr">Al Baraka Medical Center</div>
                </div>
            </a>

            <nav aria-label="تصفح الموقع" class="hidden lg:flex items-center gap-2 text-base font-bold">
                <a href="{{ route('home') }}#hero" class="px-4 py-2.5 rounded-md bg-primary-container text-on-primary-container">الرئيسية</a>
                <a href="{{ route('home') }}#about" class="px-4 py-2.5 rounded-md text-on-surface-subtle hover:bg-surface-subtle">عن المركز</a>
                <a href="{{ route('home') }}#specialties" class="px-4 py-2.5 rounded-md text-on-surface-subtle hover:bg-surface-subtle">التخصصات</a>
                <a href="{{ route('home') }}#doctors" class="px-4 py-2.5 rounded-md text-on-surface-subtle hover:bg-surface-subtle">الأطباء</a>
                <a href="{{ route('home') }}#daily-schedule" class="px-4 py-2.5 rounded-md text-on-surface-subtle hover:bg-surface-subtle">جدول الأطباء</a>
                <a href="{{ route('home') }}#labs" class="px-4 py-2.5 rounded-md text-on-surface-subtle hover:bg-surface-subtle">التحاليل والباقات</a>
                <a href="{{ route('home') }}#contact" class="px-4 py-2.5 rounded-md text-on-surface-subtle hover:bg-surface-subtle">تواصل معنا</a>
            </nav>

            <div class="flex items-center gap-2.5 shrink-0">
                <button type="button" onclick="toggleDarkMode()" class="p-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface hover:border-primary transition-colors" aria-label="تبديل الوضع الليلي">
                    <span id="theme-toggle-icon" class="material-symbols-outlined text-[22px]" aria-hidden="true">dark_mode</span>
                </button>
                <a href="{{ route('home') }}#booking" class="inline-flex items-center gap-2 px-5 py-3 rounded-md bg-primary hover:bg-primary-hover text-on-primary text-base font-bold shadow-sm transition-colors">
                    <span class="material-symbols-outlined text-[21px]" aria-hidden="true">calendar_add_on</span>
                    <span>احجز الآن</span>
                </a>
                <button type="button" onclick="document.getElementById('pub-mobile-menu').classList.toggle('hidden')" class="lg:hidden p-2.5 rounded-md bg-surface-subtle border border-outline text-on-surface" aria-label="فتح القائمة">
                    <span class="material-symbols-outlined text-[22px]">menu</span>
                </button>
            </div>
        </div>

        <div id="pub-mobile-menu" class="hidden lg:hidden bg-surface-card border-b border-outline px-4 py-3 flex flex-col gap-1.5 shadow-md text-base font-bold">
            <a href="{{ route('home') }}#hero" class="px-3 py-2 rounded-md bg-primary-container text-on-primary-container">الرئيسية</a>
            <a href="{{ route('home') }}#about" class="px-3 py-2 rounded-md text-on-surface hover:bg-surface-subtle">عن المركز</a>
            <a href="{{ route('home') }}#specialties" class="px-3 py-2 rounded-md text-on-surface hover:bg-surface-subtle">التخصصات</a>
            <a href="{{ route('home') }}#doctors" class="px-3 py-2 rounded-md text-on-surface hover:bg-surface-subtle">الأطباء</a>
            <a href="{{ route('home') }}#daily-schedule" class="px-3 py-2 rounded-md text-on-surface hover:bg-surface-subtle">جدول الأطباء</a>
            <a href="{{ route('home') }}#labs" class="px-3 py-2 rounded-md text-on-surface hover:bg-surface-subtle">التحاليل والباقات</a>
            <a href="{{ route('home') }}#contact" class="px-3 py-2 rounded-md text-on-surface hover:bg-surface-subtle">تواصل معنا</a>
        </div>
    </header>

    <main class="max-w-[1560px] mx-auto px-4 sm:px-8 py-6 sm:py-8 flex flex-col gap-8 sm:gap-12">
        @yield('content')
    </main>

    @php
        $footerWaRaw = filled($settings['phone_whatsapp'] ?? '') ? $settings['phone_whatsapp'] : '01038949414';
        $footerWaDisplay = \App\Support\PhoneNormalizer::normalize($footerWaRaw) ?: '01038949414';
        $footerWaUrl = 'https://wa.me/' . \App\Support\PhoneNormalizer::toWhatsApp($footerWaDisplay);
    @endphp
    <footer class="bg-secondary text-on-secondary border-t border-outline-strong mt-8">
        <div class="max-w-[1560px] mx-auto px-4 sm:px-8 py-8 flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <img src="{{ asset('storage/clinic/logo.jpeg') }}" alt="شعار مركز البركة الطبي" class="w-12 h-12 rounded-full object-cover border border-outline bg-surface-card shrink-0">
                <div>
                    <div class="font-title text-lg font-bold text-on-secondary">مركز البركة الطبي — القاهرة والجيزة</div>
                    <p class="text-sm text-on-secondary-deep">{{ filled($settings['address'] ?? '') ? $settings['address'] : 'مركز البركة الطبي — القاهرة والجيزة (عيادات وخدمات طبية منزلية)' }}</p>
                    <div class="flex flex-col gap-0.5 mt-1 font-latin text-latin-sm text-on-secondary-deep tabular-nums">
                        <div class="flex flex-wrap items-center gap-1.5" dir="ltr">
                            <a href="tel:01038949414" class="hover:text-on-secondary transition-colors">01038949414</a>
                            <span class="opacity-70">-</span>
                            <a href="tel:01038949415" class="hover:text-on-secondary transition-colors">01038949415</a>
                        </div>
                        <div dir="ltr">
                            <a href="tel:0233835778" class="hover:text-on-secondary transition-colors">0233835778</a>
                            <span class="font-body text-label-sm opacity-80" dir="rtl">(أرضي)</span>
                        </div>
                        <div class="flex items-center gap-1.5 mt-0.5">
                            <span class="font-body text-label-sm opacity-90">واتساب:</span>
                            <a href="{{ $footerWaUrl }}" target="_blank" rel="noopener noreferrer" class="hover:text-on-secondary underline" dir="ltr">{{ $footerWaDisplay }}</a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-xs font-bold">
                <a href="{{ route('privacy') }}" class="text-on-secondary-deep hover:underline">سياسة الخصوصية</a>
                <a href="{{ $footerWaUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-success hover:bg-primary-hover text-on-primary transition-colors">
                    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">chat</span>
                    <span>واتساب</span>
                </a>
                <a href="{{ route('home') }}#booking" class="px-4 py-2 rounded-md bg-primary hover:bg-primary-hover text-on-primary transition-colors">احجز كشفك الآن</a>
            </div>
        </div>
    </footer>

    @livewireScripts
    @stack('scripts')
</body>
</html>
