<?php
/**
 * Hardened php-csrf library (based on php-csrf v1.0.4, MIT License).
 *
 * Security fixes applied:
 * 1. Rejects $_GET token submissions (POST body or explicit X-CSRF-Token header only).
 * 2. Persists single-use token removal immediately via $this->_save() to eliminate token replay.
 * 3. Restricts unserialize() via ['allowed_classes' => ['CSRF_Hash']] and validates structure.
 * 4. Uses CSPRNG random_bytes() and strict string checks before hash_equals().
 * 5. Encodes HTML attributes with ENT_QUOTES UTF-8.
 */
class CSRF
{
    private $name;
    private $hashes;
    private $hashTime2Live;
    private $hashSize;
    private $inputName;

    public function __construct($session_name = 'csrf-lib', $input_name = 'key-awesome', $hashTime2Live = 300, $hashSize = 64)
    {
        $this->name = $session_name;
        $this->inputName = $input_name;
        $this->hashTime2Live = (int) $hashTime2Live;
        $this->hashSize = max(32, (int) $hashSize);
        $this->_load();
    }

    private function generateHash($context = '', $time2Live = -1, $max_hashes = 5)
    {
        if ($time2Live < 0) {
            $time2Live = $this->hashTime2Live;
        }
        $hash = new CSRF_Hash($context, $time2Live, $this->hashSize);
        array_push($this->hashes, $hash);
        if ($this->clearHashes($context, $max_hashes) === 0) {
            $this->_save();
        }
        return $hash;
    }

    public function getHashes($context = '', $max_hashes = -1)
    {
        $len = count($this->hashes);
        $hashes = [];
        for ($i = $len - 1; $i >= 0 && $len > 0; $i--) {
            if ($this->hashes[$i]->inContext($context)) {
                $hashes[] = $this->hashes[$i]->get();
                $len--;
            }
        }
        return $hashes;
    }

    public function clearHashes($context = '', $max_hashes = 0)
    {
        $ignore = (int) $max_hashes;
        $deleted = 0;
        for ($i = count($this->hashes) - 1; $i >= 0; $i--) {
            if ($this->hashes[$i]->inContext($context) && $ignore-- <= 0) {
                array_splice($this->hashes, $i, 1);
                $deleted++;
            }
        }
        if ($deleted > 0) {
            $this->_save();
        }
        return $deleted;
    }

    public function input($context = '', $time2Live = -1, $max_hashes = 5)
    {
        $hash = $this->generateHash($context, $time2Live, $max_hashes);
        $safeName = htmlspecialchars($this->inputName, ENT_QUOTES, 'UTF-8');
        $safeVal = htmlspecialchars($hash->get(), ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="' . $safeName . '" value="' . $safeVal . '"/>';
    }

    public function script($context = '', $name = '', $declaration = 'var', $time2Live = -1, $max_hashes = 5)
    {
        $hash = $this->generateHash($context, $time2Live, $max_hashes);
        if (strlen($name) === 0) {
            $name = $this->inputName;
        }
        return '<script type="text/javascript">' . $declaration . ' ' . $name . ' = ' . json_encode($hash->get()) . ';</script>';
    }

    public function javascript($context = '', $name = '', $declaration = 'var', $time2Live = -1, $max_hashes = 5)
    {
        $hash = $this->generateHash($context, $time2Live, $max_hashes);
        if (strlen($name) === 0) {
            $name = $this->inputName;
        }
        return $declaration . ' ' . $name . ' = ' . json_encode($hash->get()) . ';';
    }

    public function string($context = '', $time2Live = -1, $max_hashes = 5)
    {
        $hash = $this->generateHash($context, $time2Live, $max_hashes);
        return $hash->get();
    }

    /**
     * Validate CSRF token from POST body or X-CSRF-Token header only (never $_GET).
     * Immediately persists consumption to prevent replay attacks.
     */
    public function validate($context = '', $hash = null)
    {
        if (is_null($hash)) {
            if (isset($_POST[$this->inputName]) && is_string($_POST[$this->inputName])) {
                $hash = $_POST[$this->inputName];
            } elseif (!empty($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
                $hash = $_SERVER['HTTP_X_CSRF_TOKEN'];
            } else {
                return false;
            }
        }

        if (!is_string($hash) || $hash === '') {
            return false;
        }

        for ($i = count($this->hashes) - 1; $i >= 0; $i--) {
            if ($this->hashes[$i]->verify($hash, $context)) {
                array_splice($this->hashes, $i, 1);
                $this->_save();
                return true;
            }
        }
        return false;
    }

    private function _load()
    {
        $this->hashes = [];
        if (isset($_SESSION[$this->name]) && is_string($_SESSION[$this->name])) {
            $session_hashes = @unserialize($_SESSION[$this->name], ['allowed_classes' => ['CSRF_Hash']]);
            if (!is_array($session_hashes)) {
                $this->_save();
                return;
            }
            for ($i = count($session_hashes) - 1; $i >= 0; $i--) {
                if (!($session_hashes[$i] instanceof CSRF_Hash)) {
                    continue;
                }
                if ($session_hashes[$i]->hasExpire()) {
                    continue;
                }
                array_unshift($this->hashes, $session_hashes[$i]);
            }
            if (count($this->hashes) !== count($session_hashes)) {
                $this->_save();
            }
        }
    }

    private function _save()
    {
        $_SESSION[$this->name] = serialize($this->hashes);
    }
}

class CSRF_Hash
{
    private $hash;
    private $context;
    private $expire;

    public function __construct($context, $time2Live = 0, $hashSize = 64)
    {
        $this->context = (string) $context;
        $this->hash = $this->_generateHash($hashSize);
        $this->expire = $time2Live > 0 ? (time() + (int) $time2Live) : 0;
    }

    private function _generateHash($n)
    {
        $bytes = max(16, (int) ceil(((int) $n) / 2));
        return bin2hex(random_bytes($bytes));
    }

    public function hasExpire()
    {
        if ($this->expire === 0 || $this->expire > time()) {
            return false;
        }
        return true;
    }

    public function verify($hash, $context = '')
    {
        if (!is_string($hash) || !is_string($context)) {
            return false;
        }
        return strcmp($context, $this->context) === 0
            && !$this->hasExpire()
            && hash_equals($this->hash, $hash);
    }

    public function inContext($context = '')
    {
        return strcmp((string) $context, $this->context) === 0;
    }

    public function get()
    {
        return $this->hash;
    }
}
