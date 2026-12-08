@extends('layouts.public')

@section('title', "{$newsPost->title} | مركز البركة الطبي")
@section('meta_description', $newsPost->excerpt ?: $newsPost->title)

@section('content')
    <article class="bg-surface-card rounded-xl border border-outline p-6 flex flex-col gap-4 max-w-3xl mx-auto w-full">
        <a href="{{ route('home') }}#news" class="self-start text-xs font-bold text-primary hover:underline">← العودة للأخبار</a>
        <div class="flex items-center gap-3 text-xs text-on-surface-muted">
            <span class="px-2.5 py-0.5 rounded bg-primary-container text-on-primary-container font-bold">{{ $newsPost->category }}</span>
            <span>{{ $newsPost->published_at->format('Y-m-d') }}</span>
        </div>
        <h1 class="font-headline text-2xl font-extrabold text-on-surface">{{ $newsPost->title }}</h1>
        @if($newsPost->photo)
            <img src="{{ asset('storage/' . $newsPost->photo) }}" alt="{{ $newsPost->title }}" class="w-full rounded-lg object-cover max-h-96">
        @endif
        <div class="text-sm text-on-surface-subtle leading-relaxed whitespace-pre-line">{{ $newsPost->body }}</div>
    </article>
@endsection
