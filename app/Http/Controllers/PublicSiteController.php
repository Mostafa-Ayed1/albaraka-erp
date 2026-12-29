<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\NewsPost;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Specialty;
use App\Services\SlotService;
use App\Support\PublicDoctorSchedule;
use App\Support\SlotFormatter;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PublicSiteController extends Controller
{
    public function home(): View
    {
        $settings = Setting::allCached();

        $specialties = Specialty::query()
            ->publicVisible()
            ->whereHas('availableDoctors')
            ->withCount('availableDoctors')
            ->orderBy('sort_order')
            ->get();

        $doctors = Doctor::query()
            ->with(['specialty', 'schedules'])
            ->where('is_available', true)
            ->whereHas('specialty', fn ($q) => $q->publicVisible())
            ->orderBy('id')
            ->get();

        $services = Service::query()
            ->publicCatalog()
            ->orderByDesc('is_featured')
            ->orderBy('id')
            ->get();

        $newsPosts = NewsPost::query()
            ->where('is_published', true)
            ->orderByDesc('published_at')
            ->limit(6)
            ->get();

        $dailyScheduleVisible = Setting::getBool('public_schedule_visible', true);
        $dailyScheduleTitle = filled($settings['public_schedule_title'] ?? '')
            ? (string) $settings['public_schedule_title']
            : PublicDoctorSchedule::DEFAULT_TITLE;
        $dailyScheduleSubtitle = filled($settings['public_schedule_subtitle'] ?? '')
            ? (string) $settings['public_schedule_subtitle']
            : PublicDoctorSchedule::DEFAULT_SUBTITLE;
        $dailyScheduleRows = PublicDoctorSchedule::resolvedRowsForPublic();
        $todayWeekday = SlotFormatter::carbonDayToWeekday(Carbon::now('Africa/Cairo')->dayOfWeek);
        $weekdayLabels = PublicDoctorSchedule::weekdayOptions();

        return view('public.home', compact(
            'settings',
            'specialties',
            'doctors',
            'services',
            'newsPosts',
            'dailyScheduleVisible',
            'dailyScheduleTitle',
            'dailyScheduleSubtitle',
            'dailyScheduleRows',
            'todayWeekday',
            'weekdayLabels',
        ));
    }

    public function specialty(Specialty $specialty): View
    {
        abort_unless($specialty->isPublicVisible(), 404);

        $settings = Setting::allCached();
        $doctors = $specialty->availableDoctors()
            ->with(['specialty', 'schedules'])
            ->get();

        return view('public.specialty', compact('settings', 'specialty', 'doctors'));
    }

    public function doctor(Doctor $doctor): View
    {
        $doctor->load(['specialty', 'schedules']);
        abort_unless($doctor->is_available && ($doctor->specialty?->isPublicVisible() ?? false), 404);

        $settings = Setting::allCached();

        return view('public.doctor', compact('settings', 'doctor'));
    }

    public function news(NewsPost $newsPost): View
    {
        abort_unless($newsPost->is_published, 404);

        $settings = Setting::allCached();

        return view('public.news', compact('settings', 'newsPost'));
    }

    public function privacy(): View
    {
        $settings = Setting::allCached();

        return view('public.privacy', compact('settings'));
    }

    public function sitemap(): Response
    {
        $specialties = Specialty::query()->publicVisible()->whereHas('availableDoctors')->get();
        $doctors = Doctor::query()
            ->where('is_available', true)
            ->whereHas('specialty', fn ($q) => $q->publicVisible())
            ->get();
        $newsPosts = NewsPost::query()->where('is_published', true)->get();

        $xml = view('public.sitemap', compact('specialties', 'doctors', 'newsPosts'))->render();

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    public function slots(Doctor $doctor, Request $request, SlotService $slotService): JsonResponse
    {
        $date = $request->query('date', now('Africa/Cairo')->toDateString());

        try {
            $slots = $slotService->availableSlots($doctor, $date);
        } catch (\Throwable) {
            return response()->json(['slots' => []]);
        }

        return response()->json(['slots' => $slots->values()]);
    }
}
