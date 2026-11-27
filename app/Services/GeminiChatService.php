<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiChatService
{
    /**
     * Kirim prompt ke Gemini API dengan budget timeout aman, retry terbatas
     * untuk error sementara (429/500/502/503/504/koneksi), serta fallback model
     * Gemini bila model utama sedang mengalami lonjakan beban (503 UNAVAILABLE).
     *
     * @param  array<int, array<string, mixed>>  $contents
     * @return array{ok: true, answer: string, model: string}|array{ok: false, status: ?int, error: string}
     */
    public function generateAnswer(string $systemInstruction, array $contents, ?int $userId = null): array
    {
        $apiKey = trim((string) config('services.gemini.key', ''));

        if ($apiKey === '') {
            return [
                'ok' => false,
                'status' => null,
                'error' => 'Layanan TUT AI belum dikonfigurasi (GEMINI_API_KEY belum tersedia di environment server).',
            ];
        }

        $primaryModel = trim((string) config('services.gemini.model', 'gemini-3.8-flash')) ?: 'gemini-3.8-flash';
        $fallbackModels = array_values(array_unique(array_filter(
            array_map(
                fn ($item) => trim((string) $item),
                (array) config('services.gemini.fallback_models', [])
            ),
            fn (string $item) => $item !== '' && $item !== $primaryModel
        )));

        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $configuredTimeout = max(5, (int) config('services.gemini.timeout', 30));
        $maxRetries = max(0, min(3, (int) config('services.gemini.max_retries', 2)));
        $baseDelayMs = max(0, min(2000, (int) config('services.gemini.retry_delay_ms', 400)));

        // Pastikan total durasi HTTP + retry tetap di bawah max_execution_time PHP web SAPI
        // agar tidak memicu FatalError 30 detik sebelum error ditangani dengan ramah.
        $phpMaxExec = (int) ini_get('max_execution_time');
        $totalBudgetSeconds = $phpMaxExec > 0
            ? max(8, min($configuredTimeout, $phpMaxExec - 5))
            : $configuredTimeout;
        $deadline = microtime(true) + $totalBudgetSeconds;

        $payload = [
            'systemInstruction' => [
                'parts' => [
                    ['text' => $systemInstruction],
                ],
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => 0.4,
                'maxOutputTokens' => 2048,
            ],
        ];

        $lastHttpStatus = null;
        $lastErrorStatus = null;
        $lastExceptionClass = null;
        $lastExceptionMessage = null;
        $sawEmptyResponse = false;

        // Cadangkan porsi waktu untuk model fallback bila model utama mengalami read-timeout berulang,
        // agar fallback model tetap kebagian waktu sebelum batas PHP max_execution_time.
        $fallbackReserveSeconds = ! empty($fallbackModels)
            ? min(9.0, $totalBudgetSeconds * 0.4)
            : 0.0;

        // Bangun antrean percobaan: model utama (1 + maxRetries), lalu fallback model (masing-masing 1 kali)
        $modelsQueue = [$primaryModel, ...$fallbackModels];

        foreach ($modelsQueue as $modelIndex => $modelName) {
            $isFallback = $modelIndex > 0;
            $attemptsForModel = $isFallback ? 1 : (1 + $maxRetries);

            for ($attempt = 1; $attempt <= $attemptsForModel; $attempt++) {
                $remainingSeconds = $deadline - microtime(true);
                $minRequired = $isFallback ? 3.0 : (3.0 + ($attempt > 1 ? $fallbackReserveSeconds : 0.0));

                if ($remainingSeconds < $minRequired) {
                    break;
                }

                $usableBudget = $isFallback
                    ? $remainingSeconds
                    : max(4.0, $remainingSeconds - $fallbackReserveSeconds);
                $attemptTimeout = $isFallback
                    ? max(3, min(10, (int) floor($remainingSeconds)))
                    : max(4, min(8, (int) floor($usableBudget)));
                $connectTimeout = min(4, $attemptTimeout);
                $endpoint = "{$baseUrl}/models/{$modelName}:generateContent";
                $attemptStartedAt = microtime(true);

                try {
                    /** @var Response $response */
                    $response = Http::timeout($attemptTimeout)
                        ->connectTimeout($connectTimeout)
                        ->withHeaders([
                            'x-goog-api-key' => $apiKey,
                            'Content-Type' => 'application/json',
                            'Accept' => 'application/json',
                        ])
                        ->post($endpoint, $payload);
                } catch (\Throwable $e) {
                    $durationMs = (int) round((microtime(true) - $attemptStartedAt) * 1000);
                    $lastExceptionClass = $e::class;
                    $lastExceptionMessage = $this->sanitize($e->getMessage(), $apiKey);

                    Log::warning('TUT AI Gemini request exception', [
                        'user_id' => $userId,
                        'model' => $modelName,
                        'is_fallback' => $isFallback,
                        'attempt' => $attempt,
                        'duration_ms' => $durationMs,
                        'http_status' => null,
                        'exception_class' => $lastExceptionClass,
                        'message' => $lastExceptionMessage,
                    ]);

                    if ($attempt < $attemptsForModel) {
                        $this->sleepWithinBudget($baseDelayMs * $attempt, $deadline - $fallbackReserveSeconds);
                    }

                    continue;
                }

                $durationMs = (int) round((microtime(true) - $attemptStartedAt) * 1000);

                if ($response->successful()) {
                    $answerText = $this->extractAnswerText($response);

                    if ($answerText !== '') {
                        if ($isFallback || $attempt > 1) {
                            Log::info('TUT AI Gemini request succeeded after recovery', [
                                'user_id' => $userId,
                                'model' => $modelName,
                                'is_fallback' => $isFallback,
                                'attempt' => $attempt,
                                'duration_ms' => $durationMs,
                                'http_status' => $response->status(),
                            ]);
                        }

                        return [
                            'ok' => true,
                            'answer' => $answerText,
                            'model' => $modelName,
                        ];
                    }

                    $sawEmptyResponse = true;
                    Log::warning('TUT AI Gemini returned empty candidate text', [
                        'user_id' => $userId,
                        'model' => $modelName,
                        'is_fallback' => $isFallback,
                        'attempt' => $attempt,
                        'duration_ms' => $durationMs,
                        'http_status' => $response->status(),
                    ]);

                    if ($attempt < $attemptsForModel) {
                        $this->sleepWithinBudget($baseDelayMs * $attempt, $deadline - ($isFallback ? 0.0 : $fallbackReserveSeconds));
                    }

                    continue;
                }

                $status = $response->status();
                $errorStatus = (string) $response->json('error.status', '');
                $rawMessage = (string) $response->json('error.message', '');
                $safeMessage = $this->sanitize($rawMessage !== '' ? $rawMessage : mb_substr($response->body(), 0, 250), $apiKey);

                $lastHttpStatus = $status;
                $lastErrorStatus = $errorStatus;

                Log::warning('TUT AI Gemini HTTP error', [
                    'user_id' => $userId,
                    'model' => $modelName,
                    'is_fallback' => $isFallback,
                    'attempt' => $attempt,
                    'duration_ms' => $durationMs,
                    'http_status' => $status,
                    'exception_class' => null,
                    'error_status' => $errorStatus,
                    'error_message' => $safeMessage,
                ]);

                // Error kredensial atau payload tidak valid: jangan retry dan jangan fallback
                if (in_array($status, [400, 401, 403], true)) {
                    return [
                        'ok' => false,
                        'status' => $status,
                        'error' => $this->formatErrorMessage($status),
                    ];
                }

                // Model tidak ditemukan: langsung lanjut coba fallback model bila ada
                if ($status === 404) {
                    break;
                }

                // Status transient (429 / 5xx): retry terbatas dengan jeda singkat
                if ($this->isTransientStatus($status) && $attempt < $attemptsForModel) {
                    $this->sleepWithinBudget($baseDelayMs * $attempt, $deadline - ($isFallback ? 0.0 : $fallbackReserveSeconds));

                    continue;
                }

                // Status non-transient lainnya: hentikan percobaan
                if (! $this->isTransientStatus($status)) {
                    break 2;
                }
            }
        }

        Log::error('TUT AI Gemini failed after retries and fallbacks', [
            'user_id' => $userId,
            'primary_model' => $primaryModel,
            'last_http_status' => $lastHttpStatus,
            'last_error_status' => $lastErrorStatus,
            'last_exception_class' => $lastExceptionClass,
            'had_empty_response' => $sawEmptyResponse,
        ]);

        if ($lastHttpStatus !== null) {
            return [
                'ok' => false,
                'status' => $lastHttpStatus,
                'error' => $this->formatErrorMessage($lastHttpStatus),
            ];
        }

        if ($sawEmptyResponse) {
            return [
                'ok' => false,
                'status' => null,
                'error' => 'Respons dari layanan TUT AI kosong atau tidak valid. Pertanyaanmu tetap tersimpan — silakan coba kirim ulang pertanyaanmu.',
            ];
        }

        return [
            'ok' => false,
            'status' => null,
            'error' => 'Gagal terhubung ke layanan TUT AI setelah percobaan ulang (koneksi timeout atau gangguan jaringan). Pertanyaanmu tetap tersimpan — silakan coba beberapa saat lagi.',
        ];
    }

    private function extractAnswerText(Response $response): string
    {
        $parts = $response->json('candidates.0.content.parts', []);
        $answerText = '';

        if (is_array($parts)) {
            foreach ($parts as $part) {
                if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                    $answerText .= $part['text'];
                }
            }
        }

        return trim($answerText);
    }

    private function isTransientStatus(int $status): bool
    {
        return in_array($status, [429, 500, 502, 503, 504], true);
    }

    private function formatErrorMessage(int $status): string
    {
        return match (true) {
            $status === 503 => 'Layanan TUT AI tidak dapat memproses permintaan saat ini karena server Gemini AI sedang mengalami lonjakan permintaan sementara (Status HTTP 503). Sistem telah mencoba ulang secara otomatis. Pertanyaanmu tetap tersimpan — silakan kirim ulang beberapa saat lagi.',
            $status === 429 => 'Batas permintaan layanan TUT AI sedang tercapai / rate limit (Status HTTP 429). Pertanyaanmu tetap tersimpan — silakan tunggu sebentar lalu coba kembali.',
            in_array($status, [401, 403], true) => "Konfigurasi akses layanan TUT AI ditolak oleh penyedia API (Status HTTP {$status}). Silakan hubungi Administrator.",
            $status === 404 => 'Model AI yang dikonfigurasi pada server tidak tersedia (Status HTTP 404). Silakan hubungi Administrator.',
            default => "Layanan TUT AI tidak dapat memproses permintaan saat ini (Status HTTP {$status}). Pertanyaanmu tetap tersimpan — silakan coba kembali.",
        };
    }

    private function sleepWithinBudget(int $delayMs, float $deadline): void
    {
        if ($delayMs <= 0) {
            return;
        }

        $maxSleepMs = (int) floor(($deadline - microtime(true) - 3.5) * 1000);
        $actualSleepMs = min($delayMs, max(0, $maxSleepMs));

        if ($actualSleepMs > 0) {
            usleep($actualSleepMs * 1000);
        }
    }

    private function sanitize(string $text, string $apiKey): string
    {
        if ($apiKey !== '') {
            $text = str_replace($apiKey, '[REDACTED_API_KEY]', $text);
        }

        return (string) preg_replace('/([?&]key=)[^&\s"\']+/i', '$1[REDACTED_API_KEY]', $text);
    }
}
