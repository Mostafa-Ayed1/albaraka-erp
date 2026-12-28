@extends('layouts.public')

@section('title', "{$specialty->name} | مركز البركة الطبي")
@section('meta_description', $specialty->description ?: "أطباء تخصص {$specialty->name} في مركز البركة الطبي — القاهرة والجيزة.")

@section('content')
    <div class="flex flex-col gap-4">
        <a href="{{ route('home') }}#specialties" class="self-start text-xs font-bold text-primary hover:underline">← العودة للتخصصات</a>
        <div class="bg-surface-card rounded-xl border border-outline p-6 flex items-start gap-4">
            <div class="w-12 h-12 rounded-md bg-primary-container text-on-primary-container flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined text-[26px]" aria-hidden="true">{{ $specialty->icon }}</span>
            </div>
            <div>
                <h1 class="font-headline text-2xl font-extrabold text-on-surface">{{ $specialty->name }}</h1>
                @if($specialty->description)
                    <p class="text-sm text-on-surface-subtle mt-1">{{ $specialty->description }}</p>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($doctors as $doctor)
                <article class="bg-surface-card rounded-lg border border-outline overflow-hidden shadow-sm flex flex-col">
                    <div class="aspect-[4/3] bg-surface-subtle flex items-center justify-center overflow-hidden">
                        @if($doctor->photo)
                            <img src="{{ asset('storage/' . $doctor->photo) }}" alt="{{ $doctor->name }}" class="w-full h-full object-contain object-center">
                        @else
                            <span class="text-2xl font-extrabold text-on-primary-container">{{ $doctor->initials() }}</span>
                        @endif
                    </div>
                    <div class="p-4 flex flex-col gap-2 flex-1">
                        <h2 class="font-title text-base font-bold text-on-surface">
                            <a href="{{ route('doctors.show', $doctor) }}" class="hover:text-primary">{{ $doctor->name }}</a>
                        </h2>
                        @if(filled($doctor->title))
                            <p class="text-xs text-on-surface-subtle">{{ $doctor->title }}</p>
                        @endif
                        <div class="text-xs text-on-surface-muted mt-auto pt-2 border-t border-outline flex items-center justify-between">
                            <span>{{ $doctor->scheduleText() }}</span>
                            <span class="font-bold text-primary">{{ $doctor->onlineFeeFormatted() }}</span>
                        </div>
                        <a href="{{ route('doctors.show', $doctor) }}" class="mt-2 text-center px-3 py-2 rounded-md bg-primary hover:bg-primary-hover text-on-primary text-xs font-bold">
                            احجز دورك الآن
                        </a>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
@endsection
