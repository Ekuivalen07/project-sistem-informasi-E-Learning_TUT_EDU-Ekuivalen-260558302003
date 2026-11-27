<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#FDFBF7">
    <title>TUT.EDU — Learn. Build. Share.</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen overflow-x-hidden bg-tut-background font-sans text-tut-ink antialiased">

    <!-- Navbar -->
    <header class="sticky top-0 z-40 border-b border-tut-border bg-tut-surface/90 backdrop-blur-md">
        <div class="tut-container flex h-16 items-center justify-between gap-4">
            <a href="/" class="flex items-center gap-2.5">
                <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-tut-primary font-mono text-sm font-bold text-white shadow-tut-xs">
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

            <nav class="hidden items-center gap-6 text-sm font-medium text-tut-ink-soft md:flex">
                <a href="#ekosistem" class="transition-colors hover:text-tut-primary">Ekosistem</a>
                <a href="#cara-kerja" class="transition-colors hover:text-tut-primary">Cara Kerja</a>
                <a href="#tut-ai" class="transition-colors hover:text-tut-primary">TUT AI</a>
            </nav>

            <div class="flex items-center gap-2.5">
                @auth
                    <a
                        href="{{ auth()->user()->role === 'admin' ? route('admin.dashboard') : route('dashboard') }}"
                        class="tut-btn-primary"
                    >
                        Buka Dashboard
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                        </svg>
                    </a>
                @else
                    <a href="{{ route('login') }}" class="tut-btn-ghost">
                        Masuk
                    </a>
                    <a href="{{ route('register') }}" class="tut-btn-primary">
                        Mulai Gratis
                    </a>
                @endauth
            </div>
        </div>
    </header>

    <main>
        <!-- Hero Section -->
        <section class="relative overflow-hidden py-16 sm:py-24">
            <div class="tut-container grid items-center gap-12 lg:grid-cols-12">
                <!-- Left Copy -->
                <div class="lg:col-span-7">
                    <div class="inline-flex items-center gap-2 rounded-full border border-tut-primary/20 bg-tut-primary-soft px-3.5 py-1.5 text-xs font-semibold text-tut-primary">
                        <span class="h-2 w-2 rounded-full bg-tut-primary"></span>
                        <span>Tech Up Training &amp; Education</span>
                    </div>

                    <h1 class="mt-6 text-4xl font-bold tracking-tight text-tut-ink sm:text-5xl lg:text-[3.4rem] lg:leading-[1.1]">
                        Belajar IT lebih terarah.
                        <span class="text-tut-primary">Bangun kelasmu,</span>
                        pamerkan karyamu.
                    </h1>

                    <p class="mt-6 max-w-2xl text-base leading-relaxed text-tut-muted sm:text-lg">
                        TUT.EDU menyatukan katalog kelas teknologi interaktif, asisten coding <strong class="font-semibold text-tut-ink">TUT AI</strong>, ruang kreator untuk membuat kelas sendiri, dan portofolio publik dalam satu ekosistem terpadu.
                    </p>

                    <div class="mt-8 flex flex-wrap items-center gap-3.5">
                        @auth
                            <a href="{{ route('courses.index') }}" class="tut-btn-primary px-6 py-3">
                                Jelajahi Kelas IT
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                                </svg>
                            </a>
                            <a href="{{ route('dashboard') }}" class="tut-btn-secondary px-6 py-3">
                                Masuk ke Workspace
                            </a>
                        @else
                            <a href="{{ route('register') }}" class="tut-btn-primary px-6 py-3">
                                Daftar Sekarang
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                                </svg>
                            </a>
                            <a href="{{ route('login') }}" class="tut-btn-secondary px-6 py-3">
                                Sudah Punya Akun
                            </a>
                        @endauth
                    </div>

                    <!-- Mini Highlights -->
                    <div class="mt-10 grid max-w-lg grid-cols-3 gap-4 border-t border-tut-border pt-6">
                        <div>
                            <div class="font-mono text-xs font-semibold uppercase tracking-wider text-tut-primary">01 · Learn</div>
                            <p class="mt-1 text-xs text-tut-muted">Video, artikel, kode &amp; kuis</p>
                        </div>
                        <div>
                            <div class="font-mono text-xs font-semibold uppercase tracking-wider text-tut-primary">02 · Build</div>
                            <p class="mt-1 text-xs text-tut-muted">Creator Studio &amp; Review</p>
                        </div>
                        <div>
                            <div class="font-mono text-xs font-semibold uppercase tracking-wider text-tut-primary">03 · Share</div>
                            <p class="mt-1 text-xs text-tut-muted">Portofolio &amp; Sertifikat</p>
                        </div>
                    </div>
                </div>

                <!-- Right Product Preview -->
                <div class="lg:col-span-5">
                    <div class="relative rounded-tut-lg border border-tut-border bg-tut-surface p-5 shadow-tut-card sm:p-6">
                        <div class="flex items-center justify-between border-b border-tut-border pb-4">
                            <div class="flex items-center gap-2">
                                <span class="h-2.5 w-2.5 rounded-full bg-tut-danger/70"></span>
                                <span class="h-2.5 w-2.5 rounded-full bg-tut-warning/70"></span>
                                <span class="h-2.5 w-2.5 rounded-full bg-tut-success/70"></span>
                            </div>
                            <span class="rounded-full bg-tut-primary-soft px-2.5 py-0.5 font-mono text-[11px] font-semibold text-tut-primary">
                                workspace.tut.edu
                            </span>
                        </div>

                        <!-- Simulated Course Progress Card -->
                        <div class="mt-5 rounded-tut-card bg-tut-hero-surface p-5 text-white">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1 rounded-full bg-white/15 px-2.5 py-0.5 text-[11px] font-semibold text-white ring-1 ring-white/25">
                                    TUT.EDU <span class="text-tut-accent">Official</span>
                                </span>
                                <span class="font-mono text-xs text-white/80">78% selesai</span>
                            </div>

                            <h2 class="mt-3 text-lg font-bold tracking-tight">
                                Full-Stack Web dengan Laravel &amp; Tailwind
                            </h2>
                            <p class="mt-1 text-xs text-white/80">
                                4 Chapter · 12 Lesson · Interactive Quiz
                            </p>

                            <div class="mt-4 h-2 overflow-hidden rounded-full bg-white/20">
                                <div class="h-full w-[78%] rounded-full bg-tut-accent"></div>
                            </div>
                        </div>

                        <!-- Simulated Code & AI Hint -->
                        <div class="mt-4 rounded-xl border border-tut-border bg-slate-950 p-4 font-mono text-xs text-slate-200">
                            <div class="flex items-center justify-between text-[10px] text-slate-400">
                                <span>LessonViewer.blade.php</span>
                                <span class="rounded bg-tut-accent/15 px-1.5 py-0.5 text-tut-accent">Livewire</span>
                            </div>
                            <pre class="mt-2.5 overflow-x-auto leading-relaxed"><code><span class="text-sky-400">Route</span>::<span class="text-tut-accent">livewire</span>(<span class="text-emerald-400">'/learn/{course}'</span>, <span class="text-emerald-400">'learning.show'</span>);</code></pre>
                        </div>

                        <!-- Simulated TUT AI Bar -->
                        <div class="mt-4 flex items-center justify-between gap-3 rounded-xl border border-tut-primary/15 bg-tut-primary-soft/60 px-4 py-3">
                            <div class="flex items-center gap-2.5">
                                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-tut-primary text-tut-accent">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z" />
                                    </svg>
                                </div>
                                <div>
                                    <p class="text-xs font-semibold text-tut-ink">TUT AI Siap Membantu</p>
                                    <p class="text-[11px] text-tut-muted">Tanya error, konsep kode, atau latihan soal</p>
                                </div>
                            </div>
                            <span class="rounded-full bg-tut-accent px-2.5 py-1 text-[10px] font-semibold text-tut-ink">
                                Aktif
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Ekosistem Learn · Build · Share -->
        <section id="ekosistem" class="border-t border-tut-border bg-tut-surface py-16 sm:py-20">
            <div class="tut-container">
                <div class="max-w-2xl">
                    <span class="tut-eyebrow">Siklus Ekosistem Terpadu</span>
                    <h2 class="mt-2 text-3xl font-bold tracking-tight text-tut-ink sm:text-4xl">
                        Satu platform untuk seluruh perjalanan belajarmu.
                    </h2>
                    <p class="mt-3 text-base text-tut-muted">
                        Tidak perlu berpindah tempat antara belajar materi, membuat kelas sendiri, dan membangun rekam jejak kompetensi publik.
                    </p>
                </div>

                <div class="mt-10 grid gap-6 md:grid-cols-3">
                    <!-- LEARN -->
                    <article class="tut-card p-6 sm:p-7">
                        <div class="flex items-center justify-between">
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-tut-primary-soft text-tut-primary">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" />
                                </svg>
                            </div>
                            <span class="tut-badge-primary font-mono">01 · LEARN</span>
                        </div>

                        <h3 class="mt-5 text-xl font-bold text-tut-ink">Eksplorasi &amp; Pembelajaran</h3>
                        <p class="mt-2.5 text-sm leading-relaxed text-tut-muted">
                            Ikuti kelas Official TUT.EDU maupun kelas komunitas dengan artikel teknis, video YouTube terintegrasi, blok kode, kuis instan, dan pelacakan progres otomatis.
                        </p>
                    </article>

                    <!-- BUILD -->
                    <article class="tut-card p-6 sm:p-7">
                        <div class="flex items-center justify-between">
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-tut-accent text-tut-ink">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.25 9.75L16.5 12l-2.25 2.25m-4.5 0L7.5 12l2.25-2.25M6 20.25h12A2.25 2.25 0 0020.25 18V6A2.25 2.25 0 0018 3.75H6A2.25 2.25 0 003.75 6v12A2.25 2.25 0 006 20.25z" />
                                </svg>
                            </div>
                            <span class="tut-badge-accent font-mono">02 · BUILD</span>
                        </div>

                        <h3 class="mt-5 text-xl font-bold text-tut-ink">Creator Studio</h3>
                        <p class="mt-2.5 text-sm leading-relaxed text-tut-muted">
                            Susun kurikulum sendiri mulai dari silabus, chapter, lesson, hingga kuis. Simpan sebagai draf kapan saja dan ajukan ke Admin untuk direview sebelum dipublikasikan.
                        </p>
                    </article>

                    <!-- SHARE -->
                    <article class="tut-card p-6 sm:p-7">
                        <div class="flex items-center justify-between">
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-tut-primary text-white">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 100 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186l9.566-5.314m-9.566 7.5l9.566 5.314m0 0a2.25 2.25 0 103.935 2.186 2.25 2.25 0 00-3.935-2.186zm0-12.814a2.25 2.25 0 103.933-2.185 2.25 2.25 0 00-3.933 2.185z" />
                                </svg>
                            </div>
                            <span class="tut-badge-neutral font-mono">03 · SHARE</span>
                        </div>

                        <h3 class="mt-5 text-xl font-bold text-tut-ink">Portofolio Publik</h3>
                        <p class="mt-2.5 text-sm leading-relaxed text-tut-muted">
                            Tampilkan progres belajar, kelas yang kamu ciptakan, koleksi sertifikat, serta tautan GitHub dan LinkedIn lewat satu halaman profil publik yang rapi.
                        </p>
                    </article>
                </div>
            </div>
        </section>

        <!-- Cara Kerja & TUT AI Spotlight -->
        <section id="cara-kerja" class="py-16 sm:py-20">
            <div class="tut-container grid gap-8 lg:grid-cols-12">
                <!-- Steps -->
                <div class="tut-card p-6 sm:p-8 lg:col-span-7">
                    <span class="tut-eyebrow">Cara Kerja</span>
                    <h2 class="mt-2 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                        Mulai dalam hitungan menit
                    </h2>

                    <div class="mt-8 space-y-6">
                        <div class="flex gap-4">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-tut-primary-soft font-mono text-sm font-bold text-tut-primary">
                                01
                            </div>
                            <div>
                                <h3 class="text-base font-semibold text-tut-ink">Pilih jalur belajarmu di Katalog</h3>
                                <p class="mt-1 text-sm text-tut-muted">
                                    Filter kelas berdasarkan kategori, tingkat kesulitan, rating, atau pilih kurikulum resmi TUT.EDU Official.
                                </p>
                            </div>
                        </div>

                        <div class="flex gap-4">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-tut-primary-soft font-mono text-sm font-bold text-tut-primary">
                                02
                            </div>
                            <div>
                                <h3 class="text-base font-semibold text-tut-ink">Tuntaskan lesson &amp; uji lewat kuis</h3>
                                <p class="mt-1 text-sm text-tut-muted">
                                    Tandai tiap modul selesai, kerjakan kuis interaktif dengan skor instan, dan tanyakan error langsung ke TUT AI.
                                </p>
                            </div>
                        </div>

                        <div class="flex gap-4">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-tut-primary-soft font-mono text-sm font-bold text-tut-primary">
                                03
                            </div>
                            <div>
                                <h3 class="text-base font-semibold text-tut-ink">Bagikan kelas &amp; portofolio publik</h3>
                                <p class="mt-1 text-sm text-tut-muted">
                                    Publikasikan kelas buatanmu setelah disetujui Admin dan bagikan tautan profil publikmu ke komunitas atau rekruter.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TUT AI Spotlight -->
                <div id="tut-ai" class="relative overflow-hidden rounded-tut-lg bg-slate-950 p-6 text-white shadow-tut-card sm:p-8 lg:col-span-5">
                    <div class="inline-flex items-center gap-1.5 rounded-full bg-tut-accent px-3 py-1 text-xs font-semibold text-tut-ink">
                        TUT AI Assistant
                    </div>

                    <h2 class="mt-5 text-2xl font-bold tracking-tight">
                        Teman belajar coding yang selalu siap membantu.
                    </h2>

                    <p class="mt-3 text-sm leading-relaxed text-slate-300">
                        Stuck saat membaca error atau bingung memahami konsep algoritma? Diskusikan langsung dengan TUT AI di dalam platform tanpa harus membuka banyak tab.
                    </p>

                    <ul class="mt-6 space-y-2.5 text-sm text-slate-200">
                        <li class="flex items-center gap-2.5">
                            <span class="h-1.5 w-1.5 rounded-full bg-tut-accent"></span>
                            Penjelasan konsep pemrograman langkah demi langkah
                        </li>
                        <li class="flex items-center gap-2.5">
                            <span class="h-1.5 w-1.5 rounded-full bg-tut-accent"></span>
                            Analisis pesan error dan saran perbaikan kode
                        </li>
                        <li class="flex items-center gap-2.5">
                            <span class="h-1.5 w-1.5 rounded-full bg-tut-accent"></span>
                            Terintegrasi langsung dengan ekosistem belajar TUT.EDU
                        </li>
                    </ul>

                    <div class="mt-8">
                        <a
                            href="{{ auth()->check() ? route('learning.ai') : route('register') }}"
                            class="tut-btn-accent"
                        >
                            Coba TUT AI Sekarang
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                            </svg>
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <!-- Bottom CTA -->
        <section class="pb-16 sm:pb-24">
            <div class="tut-container">
                <div class="tut-hero-surface rounded-tut-lg px-6 py-12 text-center text-white shadow-tut-card sm:px-12 sm:py-16">
                    <span class="inline-flex rounded-full bg-white/15 px-3 py-1 font-mono text-xs font-semibold uppercase tracking-wider text-tut-accent ring-1 ring-white/20">
                        Learn. Build. Share.
                    </span>
                    <h2 class="mx-auto mt-4 max-w-2xl text-3xl font-bold tracking-tight sm:text-4xl">
                        Siap naik level bersama komunitas TUT.EDU?
                    </h2>
                    <p class="mx-auto mt-3 max-w-xl text-sm text-white/85 sm:text-base">
                        Buat akun gratis sekarang untuk mengakses seluruh kelas IT, TUT AI, Creator Studio, dan halaman portofolio publikmu.
                    </p>
                    <div class="mt-8 flex flex-wrap justify-center gap-3.5">
                        @auth
                            <a href="{{ route('dashboard') }}" class="tut-btn-accent px-6 py-3">
                                Lanjut ke Dashboard
                            </a>
                        @else
                            <a href="{{ route('register') }}" class="tut-btn-accent px-6 py-3">
                                Buat Akun Gratis
                            </a>
                            <a href="{{ route('login') }}" class="inline-flex items-center justify-center rounded-tut-md bg-white/15 px-6 py-3 text-sm font-semibold text-white ring-1 ring-inset ring-white/25 transition-colors hover:bg-white/25">
                                Masuk ke Akun
                            </a>
                        @endauth
                    </div>
                </div>
            </div>
        </section>
    </main>

    <!-- Footer -->
    <footer class="border-t border-tut-border bg-tut-surface py-8">
        <div class="tut-container flex flex-col items-center justify-between gap-4 sm:flex-row">
            <div class="flex items-center gap-2">
                <span class="font-bold tracking-tight text-tut-ink">TUT<span class="text-tut-primary">.EDU</span></span>
                <span class="text-xs text-tut-muted">· Tech Up Training &amp; Education</span>
            </div>
            <p class="text-xs text-tut-muted">
                &copy; {{ date('Y') }} TUT.EDU. Learn. Build. Share.
            </p>
        </div>
    </footer>

</body>
</html>