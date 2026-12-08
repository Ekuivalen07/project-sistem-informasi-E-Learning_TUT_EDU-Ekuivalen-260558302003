<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiChatService
{
    /**
     * Kirim prompt ke Gemini API dengan budget timeout aman, failover cepat
     * ke fallback model bila model utama mengalami lonjakan beban (503) atau timeout,
     * serta retry terbatas untuk error sementara lainnya.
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

        $primaryModel = trim((string) config('services.gemini.model', 'gemini-3.5-flash-lite')) ?: 'gemini-3.5-flash-lite';
        $fallbackModels = array_values(array_unique(array_filter(
            array_map(
                fn ($item) => trim((string) $item),
                (array) config('services.gemini.fallback_models', ['gemini-3.6-flash', 'gemini-3.8-flash', 'gemini-4-hydrogen'])
            ),
            fn (string $item) => $item !== '' && $item !== $primaryModel
        )));

        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $configuredTimeout = max(15, (int) config('services.gemini.timeout', 55));
        $maxRetries = max(0, min(2, (int) config('services.gemini.max_retries', 1)));
        $baseDelayMs = max(0, min(2000, (int) config('services.gemini.retry_delay_ms', 400)));

        // Perpanjang batas eksekusi PHP khusus request AI bila default masih 30 detik
        $phpMaxExec = (int) ini_get('max_execution_time');
        if (function_exists('set_time_limit') && $phpMaxExec > 0 && $phpMaxExec < ($configuredTimeout + 10)) {
            @set_time_limit($configuredTimeout + 15);
            $phpMaxExec = (int) ini_get('max_execution_time');
        }

        $totalBudgetSeconds = $phpMaxExec > 0
            ? max(15, min($configuredTimeout, $phpMaxExec - 4))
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
                'maxOutputTokens' => 1536,
            ],
        ];

        $httpOptions = [
            'force_ip_resolve' => 'v4',
        ];

        $lastHttpStatus = null;
        $lastErrorStatus = null;
        $lastExceptionClass = null;
        $lastExceptionMessage = null;
        $sawEmptyResponse = false;

        $modelsQueue = [$primaryModel, ...$fallbackModels];
        $totalModels = count($modelsQueue);

        foreach ($modelsQueue as $modelIndex => $modelName) {
            $isFallback = $modelIndex > 0;
            $hasNextFallback = ($modelIndex + 1) < $totalModels;
            $remainingModels = $totalModels - $modelIndex;
            $attemptsForModel = ($isFallback || $hasNextFallback) ? 1 : (1 + $maxRetries);

            for ($attempt = 1; $attempt <= $attemptsForModel; $attempt++) {
                $remainingSeconds = $deadline - microtime(true);

                if ($remainingSeconds < 5.0) {
                    break 2;
                }

                // Bagi budget secara adil agar setiap model fallback tetap kebagian waktu lega (maks. 22 detik/percobaan)
                $fairShareSeconds = $remainingModels > 1
                    ? max(12.0, $remainingSeconds / $remainingModels)
                    : $remainingSeconds;

                $attemptTimeout = max(6, min(22, (int) floor(min($remainingSeconds, $fairShareSeconds + 4.0))));
                $connectTimeout = min(6, $attemptTimeout);
                $endpoint = "{$baseUrl}/models/{$modelName}:generateContent";
                $attemptStartedAt = microtime(true);

                try {
                    /** @var Response $response */
                    $response = Http::withOptions($httpOptions)
                        ->timeout($attemptTimeout)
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
                        'timeout_s' => $attemptTimeout,
                        'duration_ms' => $durationMs,
                        'http_status' => null,
                        'exception_class' => $lastExceptionClass,
                        'message' => $lastExceptionMessage,
                    ]);

                    // Bila ada model fallback berikutnya, langsung pindah model agar tidak buang waktu
                    if ($hasNextFallback) {
                        break;
                    }

                    if ($attempt < $attemptsForModel) {
                        $this->sleepWithinBudget($baseDelayMs * $attempt, $deadline);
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

                    if ($hasNextFallback) {
                        break;
                    }

                    if ($attempt < $attemptsForModel) {
                        $this->sleepWithinBudget($baseDelayMs * $attempt, $deadline);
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

                // Error kredensial atau payload tidak valid: hentikan langsung
                if (in_array($status, [400, 401, 403], true)) {
                    return [
                        'ok' => false,
                        'status' => $status,
                        'error' => $this->formatErrorMessage($status),
                    ];
                }

                // Model tidak ditemukan atau sedang overload (503): langsung pindah ke fallback model
                if (in_array($status, [404, 503], true) && $hasNextFallback) {
                    break;
                }

                // Status transient (429 / 5xx): retry terbatas bila masih ada jatah
                if ($this->isTransientStatus($status) && $attempt < $attemptsForModel) {
                    $this->sleepWithinBudget($baseDelayMs * $attempt, $deadline);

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
                'error' => 'Respons dari layanan TUT AI kosong atau tidak valid. Teks pertanyaanmu masih ada di kolom input — silakan coba kirim ulang.',
            ];
        }

        return [
            'ok' => false,
            'status' => null,
            'error' => 'Gagal terhubung ke layanan TUT AI setelah percobaan ulang (koneksi timeout atau gangguan jaringan). Teks pertanyaanmu masih ada di kolom input — silakan coba beberapa saat lagi.',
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
            $status === 503 => 'Layanan TUT AI tidak dapat memproses permintaan saat ini karena server Gemini AI sedang mengalami lonjakan permintaan sementara (Status HTTP 503). Sistem telah mencoba ulang secara otomatis. Teks pertanyaanmu masih ada di kolom input — silakan kirim ulang beberapa saat lagi.',
            $status === 429 => 'Batas permintaan layanan TUT AI sedang tercapai / rate limit (Status HTTP 429). Teks pertanyaanmu masih ada di kolom input — silakan tunggu sebentar lalu coba kembali.',
            in_array($status, [401, 403], true) => "Konfigurasi akses layanan TUT AI ditolak oleh penyedia API (Status HTTP {$status}). Silakan hubungi Administrator.",
            $status === 404 => 'Model AI yang dikonfigurasi pada server tidak tersedia (Status HTTP 404). Silakan hubungi Administrator.',
            default => "Layanan TUT AI tidak dapat memproses permintaan saat ini (Status HTTP {$status}). Teks pertanyaanmu masih ada di kolom input — silakan coba kembali.",
        };
    }

    private function sleepWithinBudget(int $delayMs, float $deadline): void
    {
        if ($delayMs <= 0) {
            return;
        }

        $maxSleepMs = (int) floor(($deadline - microtime(true) - 4.0) * 1000);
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
