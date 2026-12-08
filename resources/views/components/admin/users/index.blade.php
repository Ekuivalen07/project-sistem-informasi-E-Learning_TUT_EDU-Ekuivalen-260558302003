<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('User Life-cycle Governance | TUT.EDU')]
class extends Component {
    use WithPagination;

    public string $search = '';

    public string $roleFilter = 'all';

    public string $statusFilter = 'all';

    #[Locked]
    public ?int $confirmingUserId = null;

    #[Locked]
    public string $confirmingAction = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function requestStatusChange(int $userId, string $action): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        if (! in_array($action, ['block', 'activate'], true)) {
            session()->flash('error', 'Tindakan status akun tidak valid.');

            return;
        }

        $targetUser = User::findOrFail($userId);

        if (! $this->canManageTargetStatus($targetUser)) {
            return;
        }

        $this->confirmingUserId = $targetUser->id;
        $this->confirmingAction = $action;
    }

    public function cancelStatusChange(): void
    {
        $this->confirmingUserId = null;
        $this->confirmingAction = '';
    }

    public function confirmStatusChange(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        if ($this->confirmingUserId === null || ! in_array($this->confirmingAction, ['block', 'activate'], true)) {
            session()->flash('error', 'Tidak ada tindakan status akun yang dikonfirmasi.');
            $this->cancelStatusChange();

            return;
        }

        $targetUser = User::findOrFail($this->confirmingUserId);

        if (! $this->canManageTargetStatus($targetUser)) {
            $this->cancelStatusChange();

            return;
        }

        $newStatus = $this->confirmingAction === 'block' ? 'blocked' : 'active';

        DB::transaction(function () use ($targetUser, $newStatus): void {
            $targetUser->status = $newStatus;
            $targetUser->save();
        });

        session()->flash(
            'success',
            $newStatus === 'blocked'
                ? "Akun \"{$targetUser->name}\" berhasil diblokir."
                : "Akun \"{$targetUser->name}\" berhasil diaktifkan kembali."
        );

        $this->cancelStatusChange();
    }

    private function canManageTargetStatus(User $targetUser): bool
    {
        if ((int) $targetUser->id === (int) Auth::id()) {
            session()->flash('error', 'Kamu tidak dapat memblokir atau mengubah status akunmu sendiri.');

            return false;
        }

        if ($targetUser->role === 'admin') {
            session()->flash('error', 'Akun Admin dilindungi dan tidak dapat diblokir melalui fitur ini.');

            return false;
        }

        return true;
    }

    public function render()
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $stats = User::query()
            ->selectRaw("
                SUM(CASE WHEN role = 'user' THEN 1 ELSE 0 END) as total_users,
                SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as total_admins,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as total_active,
                SUM(CASE WHEN status = 'blocked' THEN 1 ELSE 0 END) as total_blocked
            ")
            ->first();

        $users = User::query()
            ->select(['id', 'name', 'username', 'email', 'role', 'status', 'created_at'])
            ->when(trim($this->search) !== '', function ($query) {
                $escapedSearch = addcslashes(trim($this->search), '%_\\');

                $query->where(function ($subQuery) use ($escapedSearch) {
                    $subQuery->where('name', 'like', "%{$escapedSearch}%")
                        ->orWhere('username', 'like', "%{$escapedSearch}%")
                        ->orWhere('email', 'like', "%{$escapedSearch}%");
                });
            })
            ->when($this->roleFilter !== 'all', function ($query) {
                $query->where('role', $this->roleFilter);
            })
            ->when(in_array($this->statusFilter, ['active', 'blocked'], true), function ($query) {
                $query->where('status', $this->statusFilter);
            })
            ->latest()
            ->paginate(10);

        $confirmingUser = $this->confirmingUserId !== null
            ? User::select(['id', 'name', 'username', 'email', 'role', 'status'])->find($this->confirmingUserId)
            : null;

        return view('components.admin.users.index', [
            'users' => $users,
            'totalUsers' => (int) ($stats->total_users ?? 0),
            'totalAdmins' => (int) ($stats->total_admins ?? 0),
            'totalActive' => (int) ($stats->total_active ?? 0),
            'totalBlocked' => (int) ($stats->total_blocked ?? 0),
            'confirmingUser' => $confirmingUser,
        ]);
    }
};
?>

<x-admin-shell>
    {{-- HEADER --}}
    <header class="mb-7">
        <span class="tut-eyebrow">TUT.EDU Admin</span>
        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
            User Life-cycle Governance
        </h1>
        <p class="mt-1 text-sm text-tut-muted">
            Kelola status aktif dan pemblokiran akun pengguna terdaftar di TUT.EDU.
        </p>
    </header>

    {{-- FLASH ALERTS --}}
    @if (session('success'))
        <div class="mb-6 flex items-center gap-2.5 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-sm font-medium text-tut-success">
            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if (session('error'))
        <div class="mb-6 flex items-center gap-2.5 rounded-tut-md border border-red-200 bg-tut-danger-soft px-4 py-3 text-sm font-medium text-tut-danger">
            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
            </svg>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    {{-- CONFIRMATION DIALOG BANNER --}}
    @if ($confirmingUser !== null)
        <div
            class="mb-6 rounded-tut-card border {{ $confirmingAction === 'block' ? 'border-red-300 bg-tut-danger-soft/75' : 'border-emerald-300 bg-tut-success-soft/75' }} p-5 shadow-tut-soft"
            role="dialog"
            aria-modal="true"
            aria-labelledby="confirm-status-heading"
        >
            <h2 id="confirm-status-heading" class="text-base font-bold text-tut-ink">
                {{ $confirmingAction === 'block' ? 'Konfirmasi Pemblokiran Akun' : 'Konfirmasi Aktivasi Akun' }}
            </h2>
            <p class="mt-1.5 text-sm leading-relaxed text-tut-ink-soft">
                @if ($confirmingAction === 'block')
                    Yakin ingin memblokir akun <strong class="text-tut-ink">{{ $confirmingUser->name }}</strong> ({{ $confirmingUser->email }})? Pengguna ini tidak akan dapat login maupun mengakses aplikasi sampai diaktifkan kembali. Data belajar pengguna tetap dipertahankan.
                @else
                    Yakin ingin mengaktifkan kembali akun <strong class="text-tut-ink">{{ $confirmingUser->name }}</strong> ({{ $confirmingUser->email }})? Pengguna ini akan dapat login kembali dengan seluruh data sebelumnya.
                @endif
            </p>
            <div class="mt-4 flex flex-wrap gap-2.5">
                <button
                    type="button"
                    wire:click="confirmStatusChange"
                    class="{{ $confirmingAction === 'block' ? 'tut-btn-danger' : 'tut-btn-primary' }} py-2 text-xs"
                >
                    {{ $confirmingAction === 'block' ? 'Ya, Block Account' : 'Ya, Activate Account' }}
                </button>
                <button
                    type="button"
                    wire:click="cancelStatusChange"
                    class="tut-btn-secondary py-2 text-xs"
                >
                    Batal
                </button>
            </div>
        </div>
    @endif

    {{-- KPI STATS --}}
    <section class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Total Users</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-ink">{{ $totalUsers }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Total Admin</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-primary">{{ $totalAdmins }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Akun Active</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-success">{{ $totalActive }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Akun Blocked</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-danger">{{ $totalBlocked }}</p>
        </div>
    </section>

    {{-- SEARCH & FILTER TOOLBAR --}}
    <section class="tut-card mb-6 p-4">
        <div class="flex flex-col gap-3 md:flex-row">
            <div class="relative flex-1">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-tut-muted">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                    </svg>
                </span>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Cari nama, username, atau email pengguna..."
                    class="tut-input pl-10"
                >
            </div>

            <select wire:model.live="roleFilter" class="tut-input md:w-44">
                <option value="all">Semua Role</option>
                <option value="user">User</option>
                <option value="admin">Admin</option>
            </select>

            <select wire:model.live="statusFilter" class="tut-input md:w-44">
                <option value="all">Semua Status</option>
                <option value="active">Active</option>
                <option value="blocked">Blocked</option>
            </select>
        </div>
    </section>

    {{-- USERS TABLE --}}
    <section class="tut-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[860px] text-left text-sm">
                <thead class="border-b border-tut-border bg-tut-surface-subtle/70 text-xs font-semibold uppercase tracking-wider text-tut-muted">
                    <tr>
                        <th class="px-5 py-3.5">No.</th>
                        <th class="px-5 py-3.5">Pengguna</th>
                        <th class="px-5 py-3.5">Email</th>
                        <th class="px-5 py-3.5">Role</th>
                        <th class="px-5 py-3.5">Status</th>
                        <th class="px-5 py-3.5">Terdaftar</th>
                        <th class="px-5 py-3.5 text-right">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-tut-border">
                    @forelse ($users as $user)
                        @php
                            $isBlocked = ($user->status ?? 'active') === 'blocked';
                            $isProtectedAdmin = $user->role === 'admin' || (int) $user->id === (int) auth()->id();
                        @endphp
                        <tr wire:key="user-{{ $user->id }}" class="transition-colors hover:bg-tut-background/70">
                            <td class="px-5 py-3.5 font-mono text-xs text-tut-muted">
                                {{ ($users->firstItem() ?? 0) + $loop->index }}
                            </td>

                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-tut-ink">{{ $user->name }}</p>
                                <p class="font-mono text-xs text-tut-primary">
                                    {{ filled($user->username) ? '@' . $user->username : '-' }}
                                </p>
                            </td>

                            <td class="px-5 py-3.5 text-xs text-tut-ink-soft">{{ $user->email }}</td>

                            <td class="px-5 py-3.5">
                                @if ($user->role === 'admin')
                                    <span class="tut-badge-primary text-[10px] uppercase">ADMIN</span>
                                @else
                                    <span class="tut-badge-neutral text-[10px] uppercase">USER</span>
                                @endif
                            </td>

                            <td class="px-5 py-3.5">
                                @if ($isBlocked)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-tut-danger-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-danger">
                                        Blocked
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 rounded-full bg-tut-success-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-success">
                                        Active
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-3.5 font-mono text-xs text-tut-muted">
                                {{ $user->created_at?->format('d M Y') ?? '-' }}
                            </td>

                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap items-center justify-end gap-2">
                                    <a
                                        href="{{ route('admin.users.show', ['user' => $user->id]) }}"
                                        class="tut-btn-secondary px-3 py-1.5 text-xs"
                                    >
                                        Detail &rarr;
                                    </a>

                                    @if (! $isProtectedAdmin)
                                        @if ($isBlocked)
                                            <button
                                                type="button"
                                                wire:click="requestStatusChange({{ $user->id }}, 'activate')"
                                                class="tut-btn-accent px-3 py-1.5 text-xs"
                                            >
                                                Activate Account
                                            </button>
                                        @else
                                            <button
                                                type="button"
                                                wire:click="requestStatusChange({{ $user->id }}, 'block')"
                                                class="inline-flex items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-1.5 text-xs font-semibold text-tut-danger transition-colors hover:bg-red-100"
                                            >
                                                Block Account
                                            </button>
                                        @endif
                                    @else
                                        <span class="rounded-md bg-tut-surface-subtle px-2.5 py-1 text-[11px] font-medium text-tut-muted">
                                            Dilindungi
                                        </span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-12 text-center">
                                <p class="text-base font-bold text-tut-ink">Pengguna tidak ditemukan</p>
                                <p class="mt-1 text-xs text-tut-muted">
                                    Coba gunakan kata kunci atau filter role/status yang berbeda.
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($users->hasPages())
        <div class="mt-6">
            {{ $users->links() }}
        </div>
    @endif

    <p class="mt-4 text-xs text-tut-muted">
        Menampilkan {{ $users->firstItem() ?? 0 }}–{{ $users->lastItem() ?? 0 }} dari {{ $users->total() }} pengguna.
    </p>
</x-admin-shell>