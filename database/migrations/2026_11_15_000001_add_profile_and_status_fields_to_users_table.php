<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Strategi Pemulihan Jika Gagal di Tengah Proses (Mid-Migration Recovery):
     * 1. Langkah 1 (DDL penambahan kolom) menggunakan pengecekan idempoten Schema::hasColumn().
     * 2. Langkah 2 (Backfill DML) dan Langkah 3 (Validasi ketat alpha_dash, panjang 3-50, unik)
     *    dibungkus di dalam DB::transaction(). Karena Langkah 2 dan 3 murni operasi DML/SELECT
     *    pada InnoDB, apabila terjadi kegagalan atau exception pada Langkah 2 atau Langkah 3,
     *    seluruh perubahan nilai kolom `username` akan di-rollback otomatis (atomik) tanpa
     *    mengubah kolom `name`, `email`, `password`, `role`, atau timestamp pengguna.
     * 3. Langkah 4 (DDL penerapan NOT NULL dan UNIQUE) hanya dieksekusi setelah transaksi
     *    Langkah 2 & 3 berhasil 100%. Jika migrasi terhenti sebelum Langkah 4 selesai,
     *    migrasi dapat langsung dijalankan ulang secara aman (idempoten) atau dipulihkan
     *    menggunakan method down() / file cadangan db_backup_before_step_1_2.json.
     */
    public function up(): void
    {
        // Langkah 1: Tambahkan 6 kolom baru secara idempoten (username dibuat nullable terlebih dahulu)
        // Sesuai struktur aktual tabel `users` (id, name, email, email_verified_at, password, role, remember_token, created_at, updated_at)
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'username')) {
                $table->string('username', 50)->nullable()->after('name');
            }

            if (! Schema::hasColumn('users', 'status')) {
                $table->string('status', 20)->default('active')->after('role');
            }

            if (! Schema::hasColumn('users', 'profile_photo')) {
                $table->string('profile_photo', 255)->nullable()->after('status');
            }

            if (! Schema::hasColumn('users', 'bio')) {
                $table->text('bio')->nullable()->after('profile_photo');
            }

            if (! Schema::hasColumn('users', 'show_progress')) {
                $table->boolean('show_progress')->default(true)->after('bio');
            }

            if (! Schema::hasColumn('users', 'show_learning')) {
                $table->boolean('show_learning')->default(true)->after('show_progress');
            }
        });

        // Langkah 2 & 3: Backfill username dan validasi ketat di dalam transaksi database (atomik)
        // Hanya memperbarui kolom `username` tanpa menyentuh `name`, `email`, `password`, `role`, atau kolom lainnya.
        DB::transaction(function (): void {
            $usedUsernames = [];

            $existingUsers = DB::table('users')
                ->whereNotNull('username')
                ->where('username', '!=', '')
                ->orderBy('id')
                ->get(['id', 'username']);

            foreach ($existingUsers as $existingUser) {
                $normalizedExisting = strtolower(trim((string) $existingUser->username));
                if ($this->isValidUsername($normalizedExisting) && ! isset($usedUsernames[$normalizedExisting])) {
                    $usedUsernames[$normalizedExisting] = (int) $existingUser->id;
                }
            }

            $allUsers = DB::table('users')
                ->orderBy('id')
                ->get(['id', 'name', 'email', 'username']);

            foreach ($allUsers as $user) {
                $currentUsername = strtolower(trim((string) ($user->username ?? '')));

                // Jika pengguna sudah memiliki username yang valid dan unik, pertahankan
                if (
                    $currentUsername !== ''
                    && $this->isValidUsername($currentUsername)
                    && ($usedUsernames[$currentUsername] ?? null) === (int) $user->id
                ) {
                    continue;
                }

                $base = $this->normalizeBaseUsername((string) $user->name, (string) $user->email, (int) $user->id);
                $candidate = $this->resolveUniqueUsername($base, $usedUsernames, (int) $user->id);

                $usedUsernames[strtolower($candidate)] = (int) $user->id;

                // Hanya mengubah kolom `username`; tidak mengubah `name`, `email`, `password`, `role`, atau `updated_at`
                DB::table('users')
                    ->where('id', $user->id)
                    ->update([
                        'username' => $candidate,
                    ]);
            }

            // Langkah 3: Verifikasi menyeluruh seluruh baris `users` sebelum menerapkan NOT NULL dan UNIQUE
            $verifiedUsers = DB::table('users')
                ->orderBy('id')
                ->get(['id', 'username']);

            $seenUsernames = [];

            foreach ($verifiedUsers as $verifiedUser) {
                $uname = (string) ($verifiedUser->username ?? '');

                if (! $this->isValidUsername($uname)) {
                    throw new RuntimeException(
                        "Migrasi dibatalkan: pengguna ID #{$verifiedUser->id} memiliki username tidak valid ('{$uname}'). "
                        . 'Username wajib memenuhi alpha_dash, panjang 3-50 karakter.'
                    );
                }

                $lowerUname = strtolower($uname);

                if (isset($seenUsernames[$lowerUname])) {
                    throw new RuntimeException(
                        "Migrasi dibatalkan: ditemukan username duplikat '{$uname}' pada pengguna ID #{$verifiedUser->id} dan ID #{$seenUsernames[$lowerUname]}."
                    );
                }

                $seenUsernames[$lowerUname] = (int) $verifiedUser->id;
            }
        });

        // Langkah 4: Terapkan constraint NOT NULL dan UNIQUE pada kolom username
        Schema::table('users', function (Blueprint $table) {
            $indexes = collect(Schema::getIndexes('users'))->pluck('name')->all();

            if (in_array('users_username_unique', $indexes, true)) {
                $table->string('username', 50)->nullable(false)->change();
            } else {
                $table->string('username', 50)->nullable(false)->unique('users_username_unique')->change();
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * PERINGATAN PENTING SEBELUM ROLLBACK:
     * Method down() ini akan menghapus index `users_username_unique` serta menghapus 6 kolom:
     * (`username`, `status`, `profile_photo`, `bio`, `show_progress`, `show_learning`)
     * beserta seluruh data yang tersimpan di dalam keenam kolom tersebut.
     * Rollback TIDAK BOLEH dijalankan tanpa tersedianya backup database terbaru dan
     * persetujuan eksplisit dari pemilik proyek.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $indexes = collect(Schema::getIndexes('users'))->pluck('name')->all();

            if (in_array('users_username_unique', $indexes, true)) {
                $table->dropUnique('users_username_unique');
            }

            $columnsToDrop = array_values(array_filter([
                'username',
                'status',
                'profile_photo',
                'bio',
                'show_progress',
                'show_learning',
            ], fn (string $column) => Schema::hasColumn('users', $column)));

            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }

    /**
     * Bentuk base username yang selalu memenuhi alpha_dash (a-z, 0-9, _, -),
     * minimal 3 karakter dan maksimal 50 karakter.
     */
    private function normalizeBaseUsername(string $name, string $email, int $userId): string
    {
        $base = Str::slug($name, '_');
        $base = (string) preg_replace('/[^a-z0-9_-]/', '', strtolower($base));
        $base = trim((string) preg_replace('/[_-]+/', '_', $base), '_-');

        if ($base === '') {
            $emailPrefix = Str::before($email, '@');
            $base = Str::slug($emailPrefix, '_');
            $base = (string) preg_replace('/[^a-z0-9_-]/', '', strtolower($base));
            $base = trim((string) preg_replace('/[_-]+/', '_', $base), '_-');
        }

        if ($base === '') {
            $base = 'user_' . $userId;
        }

        if (strlen($base) < 3) {
            $base = rtrim($base . '_user_' . $userId, '_-');
        }

        // Potong maksimal 50 karakter dan pastikan ujungnya tidak menggantung dengan '_' atau '-'
        $base = rtrim(substr($base, 0, 50), '_-');

        if (strlen($base) < 3) {
            $base = substr('user_' . $userId . '_tut', 0, 50);
        }

        return $base;
    }

    /**
     * Resolusi konflik username dengan suffix unik (_1, _2, dst.) yang menjamin
     * panjang akhir selalu berada di rentang 3 s/d 50 karakter dan valid alpha_dash.
     *
     * @param  array<string, int>  $usedUsernames
     */
    private function resolveUniqueUsername(string $base, array $usedUsernames, int $userId): string
    {
        $candidate = substr($base, 0, 50);
        $suffix = 1;

        while (isset($usedUsernames[strtolower($candidate)]) || ! $this->isValidUsername($candidate)) {
            $suffixPart = '_' . $suffix;
            $maxBaseLength = 50 - strlen($suffixPart);

            $trimmedBase = rtrim(substr($base, 0, max(3, $maxBaseLength)), '_-');

            if ($trimmedBase === '') {
                $trimmedBase = 'u' . $userId;
            }

            $candidate = substr($trimmedBase, 0, $maxBaseLength) . $suffixPart;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Validasi ketat: wajib string 3-50 karakter dan hanya terdiri dari ASCII alpha_dash (a-z, A-Z, 0-9, _, -).
     */
    private function isValidUsername(string $username): bool
    {
        $length = strlen($username);

        if ($length < 3 || $length > 50) {
            return false;
        }

        return preg_match('/^[a-zA-Z0-9_-]+$/', $username) === 1;
    }
};
