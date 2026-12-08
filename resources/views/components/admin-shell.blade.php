@php
    $adminUser = Auth::user();
    $adminInitial = strtoupper(mb_substr((string) ($adminUser?->name ?? 'A'), 0, 1));

    $navGroups = [
        [
            'title' => 'Overview',
            'items' => [
                [
                    'label' => 'Executive Dashboard',
                    'route' => 'admin.dashboard',
                    'active' => request()->routeIs('admin.dashboard'),
                    'icon' => 'M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z',
                ],
            ],
        ],
        [
            'title' => 'Manajemen Platform',
            'items' => [
                [
                    'label' => 'Users Governance',
                    'route' => 'admin.users.index',
                    'active' => request()->routeIs('admin.users.*'),
                    'icon' => 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z',
                ],
                [
                    'label' => 'Central Courses',
                    'route' => 'admin.courses.index',
                    'active' => request()->routeIs('admin.courses.index', 'admin.courses.curriculum', 'admin.courses.quizzes.*'),
                    'icon' => 'M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25',
                ],
                [
                    'label' => 'Official Class Studio',
                    'route' => 'admin.official-classes.index',
                    'active' => request()->routeIs('admin.official-classes.*'),
                    'icon' => 'M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z',
                ],
                [
                    'label' => 'Categories',
                    'route' => 'admin.categories.index',
                    'active' => request()->routeIs('admin.categories.*'),
                    'icon' => 'M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3z',
                ],
            ],
        ],
        [
            'title' => 'Review & Moderasi',
            'items' => [
                [
                    'label' => 'Review Queue',
                    'route' => 'admin.courses.review',
                    'active' => request()->routeIs('admin.courses.review', 'admin.courses.show-review'),
                    'icon' => 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z',
                ],
                [
                    'label' => 'Review History',
                    'route' => 'admin.courses.history',
                    'active' => request()->routeIs('admin.courses.history'),
                    'icon' => 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z',
                ],
                [
                    'label' => 'Comment Moderation',
                    'route' => 'admin.comments.index',
                    'active' => request()->routeIs('admin.comments.*'),
                    'icon' => 'M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 01.865-.501 48.172 48.172 0 003.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0012 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018z',
                ],
            ],
        ],
    ];
@endphp

<div
    x-data="{ mobileDrawerOpen: false }"
    @keydown.escape.window="mobileDrawerOpen = false"
    class="min-h-screen bg-tut-background text-tut-ink"
>
    {{-- MOBILE TOP BAR --}}
    <header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-tut-border bg-tut-surface/95 px-4 backdrop-blur-md lg:hidden">
        <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5">
            <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-tut-primary font-mono text-xs font-bold text-white">
                T<span class="text-tut-accent">.</span>
            </div>
            <div class="leading-none">
                <div class="text-sm font-bold tracking-tight text-tut-ink">
                    TUT<span class="text-tut-primary">.EDU</span>
                </div>
                <div class="mt-0.5 font-mono text-[9px] font-semibold uppercase tracking-widest text-tut-muted">
                    Admin Console
                </div>
            </div>
        </a>

        <button
            type="button"
            @click="mobileDrawerOpen = !mobileDrawerOpen"
            :aria-expanded="mobileDrawerOpen.toString()"
            aria-controls="admin-mobile-drawer"
            class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-tut-border bg-tut-surface text-tut-ink-soft hover:bg-tut-surface-subtle"
            aria-label="Toggle menu admin"
        >
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
            </svg>
        </button>
    </header>

    {{-- MOBILE DRAWER --}}
    <div
        id="admin-mobile-drawer"
        x-cloak
        x-show="mobileDrawerOpen"
        x-transition.opacity
        role="dialog"
        aria-modal="true"
        aria-label="Menu Navigasi Admin"
        class="fixed inset-0 z-50 lg:hidden"
    >
        <div
            class="fixed inset-0 bg-slate-950/50 backdrop-blur-xs"
            @click="mobileDrawerOpen = false"
        ></div>

        <aside class="relative flex h-full w-72 max-w-[85vw] flex-col border-r border-tut-border bg-tut-surface shadow-xl">
            <div class="flex h-16 items-center justify-between border-b border-tut-border px-5">
                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5">
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-tut-primary font-mono text-xs font-bold text-white">
                        T<span class="text-tut-accent">.</span>
                    </div>
                    <span class="text-sm font-bold tracking-tight">TUT<span class="text-tut-primary">.EDU</span> Admin</span>
                </a>
                <button
                    type="button"
                    @click="mobileDrawerOpen = false"
                    class="rounded-lg p-1.5 text-tut-muted hover:bg-tut-surface-subtle"
                    aria-label="Tutup menu"
                >
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-4">
                @foreach ($navGroups as $group)
                    <div>
                        <p class="px-3 pb-1.5 font-mono text-[10px] font-semibold uppercase tracking-widest text-tut-muted">
                            {{ $group['title'] }}
                        </p>
                        <div class="space-y-1">
                            @foreach ($group['items'] as $item)
                                <a
                                    href="{{ route($item['route']) }}"
                                    class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-semibold transition-colors {{ $item['active'] ? 'bg-tut-primary text-white shadow-tut-xs' : 'text-tut-ink-soft hover:bg-tut-surface-subtle hover:text-tut-ink' }}"
                                >
                                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                                    </svg>
                                    <span class="truncate">{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            <div class="border-t border-tut-border p-3 space-y-2">
                <a href="{{ route('dashboard') }}" class="tut-btn-secondary w-full py-2 text-xs">
                    ← Mode User
                </a>
                @if (Route::has('logout'))
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="flex w-full items-center justify-center gap-2 rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-2 text-xs font-semibold text-tut-danger hover:bg-red-100">
                            Logout
                        </button>
                    </form>
                @endif
            </div>
        </aside>
    </div>

    {{-- DESKTOP FIXED SIDEBAR --}}
    <aside class="fixed inset-y-0 left-0 z-30 hidden w-64 flex-col border-r border-tut-border bg-tut-surface lg:flex">
        <div class="flex h-16 items-center gap-2.5 border-b border-tut-border px-5">
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5">
                <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-tut-primary font-mono text-sm font-bold text-white shadow-tut-xs">
                    T<span class="text-tut-accent">.</span>
                </div>
                <div class="leading-none">
                    <div class="text-base font-bold tracking-tight text-tut-ink">
                        TUT<span class="text-tut-primary">.EDU</span>
                    </div>
                    <div class="mt-0.5 font-mono text-[10px] font-semibold uppercase tracking-widest text-tut-muted">
                        Admin Console
                    </div>
                </div>
            </a>
        </div>

        <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-5" aria-label="Navigasi Admin">
            @foreach ($navGroups as $group)
                <div>
                    <p class="px-3 pb-1.5 font-mono text-[10px] font-semibold uppercase tracking-widest text-tut-muted">
                        {{ $group['title'] }}
                    </p>
                    <div class="space-y-1">
                        @foreach ($group['items'] as $item)
                            <a
                                href="{{ route($item['route']) }}"
                                class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-xs font-semibold transition-colors {{ $item['active'] ? 'bg-tut-primary text-white shadow-tut-xs' : 'text-tut-ink-soft hover:bg-tut-surface-subtle hover:text-tut-ink' }}"
                            >
                                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                                </svg>
                                <span class="truncate">{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>

        {{-- SIDEBAR FOOTER --}}
        <div class="border-t border-tut-border p-3.5">
            <div class="mb-3 flex items-center gap-2.5 rounded-xl bg-tut-background px-3 py-2.5">
                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-tut-accent text-xs font-bold text-tut-ink">
                    {{ $adminInitial }}
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-xs font-semibold text-tut-ink">{{ $adminUser?->name }}</p>
                    <p class="truncate font-mono text-[10px] text-tut-primary">Administrator</p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('dashboard') }}" class="tut-btn-secondary flex-1 py-2 text-xs">
                    Mode User
                </a>
                @if (Route::has('logout'))
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button
                            type="submit"
                            title="Logout"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft text-tut-danger transition-colors hover:bg-red-100"
                        >
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" />
                            </svg>
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </aside>

    {{-- MAIN VIEWPORT --}}
    <div class="lg:pl-64">
        <main class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            {{ $slot }}
        </main>
    </div>
</div>