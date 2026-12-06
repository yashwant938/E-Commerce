<?php
/**
 * Sliding-window Rate Limiter with in-memory or file-backed (flock) persistence.
 * Mitigates credential stuffing, OTP brute force, signup spam, and API abuse.
 */
class RateLimiter
{
    private $storageDir;
    private $memoryStore = [];
    private $useMemory;

    public function __construct($storageDir = null, $useMemory = false)
    {
        $this->useMemory = (bool) $useMemory;
        $this->storageDir = $storageDir ?: dirname(__DIR__, 2) . '/storage/ratelimit';
        if (!$this->useMemory && !is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0750, true);
        }
    }

    /**
     * Consume one quota token for ($bucket, $identifier).
     * Returns ['allowed' => bool, 'remaining' => int, 'retry_after' => int, 'count' => int].
     */
    public function consume($bucket, $identifier, $maxAttempts, $windowSeconds, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $windowSeconds = max(1, (int) $windowSeconds);
        $maxAttempts = max(1, (int) $maxAttempts);
        $key = hash('sha256', $bucket . '|' . $identifier);
        $cutoff = $now - $windowSeconds;

        if ($this->useMemory) {
            $timestamps = $this->memoryStore[$key] ?? [];
            $timestamps = array_values(array_filter($timestamps, function ($ts) use ($cutoff) {
                return $ts > $cutoff;
            }));
            if (count($timestamps) >= $maxAttempts) {
                $retryAfter = max(1, ($timestamps[0] + $windowSeconds) - $now);
                $this->memoryStore[$key] = $timestamps;
                return [
                    'allowed' => false,
                    'remaining' => 0,
                    'retry_after' => $retryAfter,
                    'count' => count($timestamps),
                ];
            }
            $timestamps[] = $now;
            $this->memoryStore[$key] = $timestamps;
            return [
                'allowed' => true,
                'remaining' => max(0, $maxAttempts - count($timestamps)),
                'retry_after' => 0,
                'count' => count($timestamps),
            ];
        }

        $file = rtrim($this->storageDir, '/\\') . DIRECTORY_SEPARATOR . $key . '.json';
        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            // Fail-safe fallback to memory if filesystem unavailable
            $this->useMemory = true;
            return $this->consume($bucket, $identifier, $maxAttempts, $windowSeconds, $now);
        }
        try {
            flock($fh, LOCK_EX);
            $raw = stream_get_contents($fh);
            $timestamps = json_decode((string) $raw, true);
            if (!is_array($timestamps)) {
                $timestamps = [];
            }
            $timestamps = array_values(array_filter($timestamps, function ($ts) use ($cutoff) {
                return is_int($ts) && $ts > $cutoff;
            }));

            if (count($timestamps) >= $maxAttempts) {
                $retryAfter = max(1, ($timestamps[0] + $windowSeconds) - $now);
                return [
                    'allowed' => false,
                    'remaining' => 0,
                    'retry_after' => $retryAfter,
                    'count' => count($timestamps),
                ];
            }

            $timestamps[] = $now;
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, json_encode($timestamps));
            fflush($fh);
            return [
                'allowed' => true,
                'remaining' => max(0, $maxAttempts - count($timestamps)),
                'retry_after' => 0,
                'count' => count($timestamps),
            ];
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    public function reset($bucket, $identifier)
    {
        $key = hash('sha256', $bucket . '|' . $identifier);
        unset($this->memoryStore[$key]);
        if (!$this->useMemory) {
            $file = rtrim($this->storageDir, '/\\') . DIRECTORY_SEPARATOR . $key . '.json';
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }
}
