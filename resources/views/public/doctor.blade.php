@extends('layouts.public')

@section('title', "{$doctor->name} — {$doctor->specialty?->name} | مركز البركة الطبي")
@section('meta_description', $doctor->bio ?: ($doctor->title ? "{$doctor->name} — {$doctor->title} في مركز البركة الطبي." : "{$doctor->name} — {$doctor->specialty?->name} في مركز البركة الطبي."))

@push('schema')
@php
    $physicianSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'Physician',
        'name' => $doctor->name,
        'medicalSpecialty' => $doctor->specialty?->name,
        'url' => route('doctors.show', $doctor),
    ];
@endphp
<script type="application/ld+json">{!! json_encode($physicianSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endpush

@section('content')
    <div class="flex flex-col gap-6">
        <a href="{{ route('home') }}#doctors" class="self-start text-xs font-bold text-primary hover:underline">← العودة لقائمة الأطباء</a>

        <div class="bg-surface-card rounded-xl border border-outline p-6 grid grid-cols-1 md:grid-cols-12 gap-6 items-start">
            <div class="md:col-span-4 aspect-[4/3] rounded-lg overflow-hidden bg-surface-subtle flex items-center justify-center">
                @if($doctor->photo)
                    <img src="{{ asset('storage/' . $doctor->photo) }}" alt="{{ $doctor->name }}" class="w-full h-full object-contain object-center">
                @else
                    <span class="text-4xl font-extrabold text-on-primary-container">{{ $doctor->initials() }}</span>
                @endif
            </div>
            <div class="md:col-span-8 flex flex-col gap-3">
                <span class="self-start px-3 py-1 rounded-full bg-primary-container text-on-primary-container text-xs font-bold">{{ $doctor->specialty?->name }}</span>
                <h1 class="font-headline text-2xl font-extrabold text-on-surface">{{ $doctor->name }}</h1>
                @if(filled($doctor->title))
                    <p class="text-sm font-bold text-on-surface-subtle">{{ $doctor->title }}</p>
                @endif
                @if($doctor->bio)
                    <p class="text-sm text-on-surface-subtle leading-relaxed">{{ $doctor->bio }}</p>
                @endif
                <div class="flex flex-wrap gap-4 pt-2 border-t border-outline text-xs font-bold">
                    <span>المواعيد: {{ $doctor->scheduleText() }}</span>
                    <span class="text-primary">سعر الكشف: {{ $doctor->onlineFeeFormatted() }}</span>
                </div>
            </div>
        </div>

        <section class="bg-surface-card rounded-xl border border-outline p-6">
            <h2 class="font-headline text-lg font-extrabold text-on-surface mb-4">احجز دورك مع {{ $doctor->name }}</h2>
            <livewire:public-booking-form :initial-doctor-id="$doctor->id" />
        </section>
    </div>
@endsection
