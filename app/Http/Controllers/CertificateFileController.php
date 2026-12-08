<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class CertificateFileController extends Controller
{
    /**
     * Sajikan dokumen sertifikat yang terverifikasi milik pemilik profil publik.
     */
    public function __invoke(string $username, int $certificate): Response
    {
        $profileUser = User::query()
            ->select(['id', 'username', 'status'])
            ->where('username', $username)
            ->where(function ($query): void {
                $query->whereNull('status')->orWhere('status', '!=', 'blocked');
            })
            ->firstOrFail();

        $record = Certificate::query()
            ->whereKey($certificate)
            ->where('user_id', $profileUser->id)
            ->firstOrFail();

        $rawPath = str_replace('\\', '/', (string) $record->file);
        $relativePath = ltrim($rawPath, '/');
        $expectedPrefix = 'certificates/'.$profileUser->id.'/';

        // Cegah path traversal dan akses file di luar direktori pemilik profil
        abort_if(
            $relativePath === ''
            || str_contains($relativePath, '..')
            || str_contains($relativePath, "\0")
            || ! str_starts_with($relativePath, $expectedPrefix),
            404
        );

        abort_unless(Storage::disk('public')->exists($relativePath), 404);

        return Storage::disk('public')->response($relativePath, null, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
