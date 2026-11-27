@props([
    'course',
    'variant' => 'card',
])

@php
    $isOfficial = ($course->course_type ?? null) === 'official';
    $creator = $course->relationLoaded('creator') ? $course->creator : $course->creator()->first();
    $creatorName = $isOfficial
        ? 'TUT.EDU'
        : (filled($creator?->name) ? $creator->name : 'Kreator Komunitas');

    $photoPath = ! $isOfficial && filled($creator?->profile_photo)
        ? trim((string) $creator->profile_photo)
        : null;

    $avatarUrl = null;
    if ($photoPath !== null) {
        $isExternalPhoto = str_starts_with($photoPath, 'http://') || str_starts_with($photoPath, 'https://');
        $normalizedPhoto = ltrim((string) preg_replace('~^/?storage/~', '', $photoPath), '/');
        $avatarUrl = $isExternalPhoto
            ? $photoPath
            : asset('storage/' . $normalizedPhoto);
    }

    $initial = $isOfficial ? 'T' : strtoupper(mb_substr($creatorName, 0, 1));
    $isDetail = $variant === 'detail';
    $profileUrl = (! $isOfficial && filled($creator?->username))
        ? route('profile.show', ['username' => $creator->username])
        : null;
@endphp

<div {{ $attributes->merge(['class' => 'flex min-w-0 items-center gap-3']) }}>
    @if ($isOfficial)
        <div class="flex {{ $isDetail ? 'h-11 w-11 rounded-xl text-xs' : 'h-9 w-9 rounded-lg text-[11px]' }} shrink-0 items-center justify-center bg-tut-accent font-mono font-bold tracking-tight text-tut-ink ring-1 ring-inset {{ $isDetail ? 'ring-white/30' : 'ring-tut-ink/10' }}">
            TUT.
        </div>
    @elseif ($avatarUrl)
        <img
            src="{{ $avatarUrl }}"
            alt="Avatar {{ $creatorName }}"
            class="{{ $isDetail ? 'h-11 w-11 ring-white/30' : 'h-9 w-9 ring-tut-border' }} shrink-0 rounded-full bg-tut-surface object-cover ring-2"
        >
    @else
        <div class="flex {{ $isDetail ? 'h-11 w-11 text-base ring-white/30' : 'h-9 w-9 text-sm ring-tut-primary/15' }} shrink-0 items-center justify-center rounded-full bg-tut-primary-soft font-semibold text-tut-primary ring-1">
            {{ $initial }}
        </div>
    @endif

    <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center gap-1.5">
            @if ($isOfficial)
                <x-official-badge :course="$course" :variant="$isDetail ? 'on-primary' : 'default'" />
            @else
                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium {{ $isDetail ? 'bg-white/15 text-white ring-1 ring-inset ring-white/20' : 'bg-tut-primary-soft text-tut-primary' }}">
                    Community Creator
                </span>
            @endif
        </div>

        @if ($isOfficial)
            <p class="mt-1 truncate {{ $isDetail ? 'text-sm font-semibold text-white' : 'text-sm font-semibold text-tut-ink' }}">
                TUT.EDU
            </p>
        @elseif ($profileUrl)
            <a href="{{ $profileUrl }}"
               class="mt-1 block truncate text-sm font-semibold transition-colors {{ $isDetail ? 'text-white hover:text-tut-accent' : 'text-tut-ink hover:text-tut-primary' }}">
                {{ $creatorName }}
            </a>
        @else
            <p class="mt-1 truncate text-sm font-semibold {{ $isDetail ? 'text-white' : 'text-tut-ink' }}">
                {{ $creatorName }}
            </p>
        @endif
    </div>
</div>