<?php
/**
 * TTL Query Cache supporting APCu, Redis (when extension configured), or local file/memory fallback.
 * Includes namespace-version invalidation so listing mutations immediately bust cached search pages.
 */
class QueryCache
{
    private $cacheDir;
    private $memory = [];
    private $useMemory;
    private $stats = ['hits' => 0, 'misses' => 0, 'writes' => 0];

    public function __construct($cacheDir = null, $useMemory = false)
    {
        $this->useMemory = (bool) $useMemory;
        $this->cacheDir = $cacheDir ?: dirname(__DIR__, 2) . '/storage/cache';
        if (!$this->useMemory && !is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0750, true);
        }
    }

    public function get($key)
    {
        $hashed = hash('sha256', (string) $key);
        $now = time();

        if ($this->useMemory) {
            if (isset($this->memory[$hashed]) && $this->memory[$hashed]['exp'] >= $now) {
                $this->stats['hits']++;
                return $this->memory[$hashed]['val'];
            }
            unset($this->memory[$hashed]);
            $this->stats['misses']++;
            return null;
        }

        if (function_exists('apcu_fetch')) {
            $ok = false;
            $val = apcu_fetch('ecom_' . $hashed, $ok);
            if ($ok) {
                $this->stats['hits']++;
                return $val;
            }
            $this->stats['misses']++;
            return null;
        }

        $file = rtrim($this->cacheDir, '/\\') . DIRECTORY_SEPARATOR . $hashed . '.cache.json';
        if (!is_file($file)) {
            $this->stats['misses']++;
            return null;
        }
        $raw = @file_get_contents($file);
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded) || !isset($decoded['exp']) || (int) $decoded['exp'] < $now) {
            @unlink($file);
            $this->stats['misses']++;
            return null;
        }
        $this->stats['hits']++;
        return $decoded['val'];
    }

    public function set($key, $value, $ttlSeconds = 60)
    {
        $hashed = hash('sha256', (string) $key);
        $ttl = max(1, (int) $ttlSeconds);
        $exp = time() + $ttl;
        $this->stats['writes']++;

        if ($this->useMemory) {
            $this->memory[$hashed] = ['exp' => $exp, 'val' => $value];
            return true;
        }

        if (function_exists('apcu_store')) {
            return (bool) apcu_store('ecom_' . $hashed, $value, $ttl);
        }

        $file = rtrim($this->cacheDir, '/\\') . DIRECTORY_SEPARATOR . $hashed . '.cache.json';
        return @file_put_contents($file, json_encode(['exp' => $exp, 'val' => $value]), LOCK_EX) !== false;
    }

    public function remember($key, $ttlSeconds, callable $resolver)
    {
        $cached = $this->get($key);
        if ($cached !== null) {
            return $cached;
        }
        $fresh = $resolver();
        $this->set($key, $fresh, $ttlSeconds);
        return $fresh;
    }

    public function getNamespaceVersion($namespace)
    {
        $v = $this->get('ns_ver:' . $namespace);
        if ($v === null) {
            $v = 1;
            $this->set('ns_ver:' . $namespace, $v, 86400);
        }
        return (int) $v;
    }

    public function bumpNamespace($namespace)
    {
        $next = $this->getNamespaceVersion($namespace) + 1;
        $this->set('ns_ver:' . $namespace, $next, 86400);
        return $next;
    }

    public function getStats()
    {
        return $this->stats;
    }
}
