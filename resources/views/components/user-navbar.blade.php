@php
    $navUser = Auth::user();
    $navAvatarUrl = null;
    if (filled($navUser?->profile_photo)) {
        $rawNavPhoto = trim((string) $navUser->profile_photo);
        $isNavExternal = str_starts_with($rawNavPhoto, 'http://') || str_starts_with($rawNavPhoto, 'https://');
        $normalizedNavPhoto = ltrim((string) preg_replace('~^/?storage/~', '', $rawNavPhoto), '/');
        $navAvatarUrl = $isNavExternal ? $rawNavPhoto : asset('storage/' . $normalizedNavPhoto);
    }
    $navInitial = strtoupper(mb_substr((string) ($navUser?->name ?? 'U'), 0, 1));

    $navItems = [
        ['label' => 'Dashboard', 'route' => 'dashboard', 'active' => request()->routeIs('dashboard')],
        ['label' => 'Explore Classes', 'route' => 'courses.index', 'active' => request()->routeIs('courses.index', 'courses.show')],
        ['label' => 'My Classes', 'route' => 'courses.my-classes', 'active' => request()->routeIs('courses.my-classes', 'courses.curriculum', 'courses.quizzes')],
        ['label' => 'TUT AI', 'route' => 'learning.ai', 'active' => request()->routeIs('learning.ai')],
    ];
@endphp

<header
    x-data="{ profileOpen: false, mobileOpen: false }"
    class="sticky top-0 z-40 border-b border-tut-border bg-tut-surface/90 backdrop-blur-md"
>
    <div class="tut-container flex h-16 items-center justify-between gap-4">
        <!-- Brand -->
        <a href="{{ route('dashboard') }}" class="flex shrink-0 items-center gap-2.5 group">
            <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-tut-primary font-mono text-sm font-bold text-white shadow-tut-xs transition-transform duration-150 group-hover:scale-105">
                T<span class="text-tut-accent">.</span>
            </div>
            <div class="leading-none">
                <div class="text-base font-bold tracking-tight text-tut-ink">
                    TUT<span class="text-tut-primary">.EDU</span>
                </div>
                <div class="mt-0.5 font-mono text-[10px] font-medium uppercase tracking-widest text-tut-muted">
                    Learn · Build · Share
                </div>
            </div>
        </a>

        <!-- Desktop Navigation -->
        <nav class="hidden items-center gap-1 lg:flex" aria-label="Navigasi utama">
            @foreach ($navItems as $item)
                <a
                    href="{{ route($item['route']) }}"
                    class="rounded-lg px-3.5 py-2 text-sm font-medium transition-colors {{ $item['active'] ? 'bg-tut-primary-soft font-semibold text-tut-primary' : 'text-tut-ink-soft hover:bg-tut-surface-subtle hover:text-tut-ink' }}"
                >
                    {{ $item['label'] }}
                </a>
            @endforeach
        </nav>

        <!-- Right Actions -->
        <div class="flex items-center gap-2.5">
            <a
                href="{{ route('courses.create') }}"
                class="hidden items-center gap-1.5 rounded-tut-md bg-tut-primary px-3.5 py-2 text-xs font-semibold text-white shadow-tut-xs transition-all hover:bg-tut-primary-hover sm:inline-flex"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                <span>Create Class</span>
            </a>

            <!-- Profile Dropdown -->
            <div class="relative" @click.outside="profileOpen = false">
                <button
                    type="button"
                    @click="profileOpen = !profileOpen"
                    :aria-expanded="profileOpen"
                    class="flex items-center gap-2 rounded-full border border-tut-border bg-tut-surface p-1 pr-2.5 text-left transition-colors hover:border-tut-border-strong hover:bg-tut-surface-subtle"
                >
                    @if ($navAvatarUrl)
                        <img
                            src="{{ $navAvatarUrl }}"
                            alt="Avatar {{ $navUser?->name }}"
                            class="h-8 w-8 rounded-full object-cover"
                        >
                    @else
                        <div class="flex h-8 w-8 items-center justify-center rounded-full bg-tut-accent text-xs font-bold text-tut-ink">
                            {{ $navInitial }}
                        </div>
                    @endif

                    <span class="hidden max-w-[120px] truncate text-xs font-semibold text-tut-ink md:block">
                        {{ $navUser?->name }}
                    </span>

                    <svg class="h-4 w-4 text-tut-muted transition-transform duration-150" :class="profileOpen && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                    </svg>
                </button>

                <div
                    x-cloak
                    x-show="profileOpen"
                    x-transition.opacity.duration.150ms
                    class="absolute right-0 mt-2 w-60 origin-top-right rounded-tut-card border border-tut-border bg-tut-surface p-1.5 shadow-tut-card"
                >
                    <div class="border-b border-tut-border px-3 py-2.5">
                        <p class="truncate text-sm font-semibold text-tut-ink">{{ $navUser?->name }}</p>
                        <p class="truncate text-xs text-tut-muted">{{ $navUser?->email }}</p>
                    </div>

                    <div class="py-1">
                        @if (filled($navUser?->username))
                            <a
                                href="{{ route('profile.show', ['username' => $navUser->username]) }}"
                                class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-tut-ink-soft transition-colors hover:bg-tut-surface-subtle hover:text-tut-ink"
                            >
                                <svg class="h-4 w-4 text-tut-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
                                </svg>
                                <span>Portofolio Publik</span>
                            </a>
                        @endif

                        <a
                            href="{{ route('profile.certificates') }}"
                            class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-tut-ink-soft transition-colors hover:bg-tut-surface-subtle hover:text-tut-ink"
                        >
                            <svg class="h-4 w-4 text-tut-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" />
                            </svg>
                            <span>Sertifikat</span>
                        </a>

                        <a
                            href="{{ route('profile.settings') }}"
                            class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-tut-ink-soft transition-colors hover:bg-tut-surface-subtle hover:text-tut-ink"
                        >
                            <svg class="h-4 w-4 text-tut-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span>Pengaturan Profil</span>
                        </a>

                        @if (($navUser?->role ?? null) === 'admin')
                            <a
                                href="{{ route('admin.dashboard') }}"
                                class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-tut-primary transition-colors hover:bg-tut-primary-soft"
                            >
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
                                </svg>
                                <span>Panel Admin</span>
                            </a>
                        @endif
                    </div>

                    <div class="border-t border-tut-border pt-1">
                        @if (Route::has('logout'))
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button
                                    type="submit"
                                    class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-tut-danger transition-colors hover:bg-tut-danger-soft"
                                >
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" />
                                    </svg>
                                    <span>Logout</span>
                                </button>
                            </form>
                        @else
                            <button
                                type="button"
                                wire:click="logout"
                                wire:loading.attr="disabled"
                                class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-tut-danger transition-colors hover:bg-tut-danger-soft disabled:opacity-50"
                            >
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" />
                                </svg>
                                <span wire:loading.remove wire:target="logout">Logout</span>
                                <span wire:loading wire:target="logout">Keluar...</span>
                            </button>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Mobile Hamburger -->
            <button
                type="button"
                @click="mobileOpen = !mobileOpen"
                class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-tut-border bg-tut-surface text-tut-ink-soft hover:bg-tut-surface-subtle lg:hidden"
                aria-label="Buka menu"
            >
                <svg x-show="!mobileOpen" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                </svg>
                <svg x-cloak x-show="mobileOpen" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    </div>

    <!-- Mobile Navigation Panel -->
    <div
        x-cloak
        x-show="mobileOpen"
        x-transition.opacity.duration.150ms
        class="border-t border-tut-border bg-tut-surface px-4 py-3 lg:hidden"
    >
        <nav class="flex flex-col gap-1">
            @foreach ($navItems as $item)
                <a
                    href="{{ route($item['route']) }}"
                    class="rounded-lg px-3 py-2 text-sm font-medium {{ $item['active'] ? 'bg-tut-primary-soft font-semibold text-tut-primary' : 'text-tut-ink-soft hover:bg-tut-surface-subtle' }}"
                >
                    {{ $item['label'] }}
                </a>
            @endforeach
            <a
                href="{{ route('courses.create') }}"
                class="mt-1 inline-flex items-center justify-center gap-1.5 rounded-tut-md bg-tut-primary px-3.5 py-2.5 text-sm font-semibold text-white"
            >
                + Create Class
            </a>
        </nav>
    </div>
</header>