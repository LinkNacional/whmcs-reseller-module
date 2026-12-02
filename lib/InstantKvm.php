<?php
namespace WHMCS\Module\Addon\rspanel;

class InstantKvmException extends \RuntimeException {}

/** Isolated from the legacy API wrapper: it logs raw responses and disables TLS verification. */
class InstantKvm
{
    private $apiKey;
    private $origins;
    private $transport;
    private $token = '';

    public function __construct($apiKey, array $origins, $transport = null)
    {
        $this->apiKey = $apiKey;
        $this->origins = $origins;
        $this->transport = $transport;
    }

    /**
     * Exact allowlist entries plus the provider's per-datacenter KVM proxies
     * (kvmproxy-<dc>.reliablesite.net). The provider rotates the DC host, so a
     * fixed list breaks consoles outside the original NY proxy.
     */
    public static function originAllowed($origin, array $origins)
    {
        if (in_array($origin, $origins, true)) {
            return true;
        }
        return is_string($origin)
            && preg_match('~^https://kvmproxy-[a-z0-9-]+\.reliablesite\.net$~D', $origin) === 1;
    }

    public static function javascriptUrl($url, array $origins)
    {
        if (!is_string($url) || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            throw new InstantKvmException('Unexpected console URL.', 502);
        }
        $parts = parse_url($url);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            throw new InstantKvmException('Unexpected console URL.', 502);
        }
        $origin = 'https://'.$parts['host'].(isset($parts['port']) && $parts['port'] !== 443 ? ':'.$parts['port'] : '');
        if (!self::originAllowed($origin, $origins)) {
            throw new InstantKvmException('Console provider origin is not approved. Contact support.', 502);
        }
        return $url;
    }

    public function eligible($serverId)
    {
        $id = self::serverId($serverId);
        $response = $this->request('Server/'.$id, 'GET');
        $server = $response['data']['server'] ?? [];
        return isset($server['serverId']) && self::serverId($server['serverId']) === $id
            && ($server['status'] ?? '') === 'Active' && ($server['instantKvmAvailable'] ?? null) === true;
    }

    public function launch($serverId, $sourceIp)
    {
        $id = self::serverId($serverId);
        self::sourceIp(['REMOTE_ADDR'=>$sourceIp], []);
        if (!$this->eligible($id)) {
            throw new InstantKvmException('Instant KVM is not available for this active server.', 409);
        }
        $response = $this->request('Server/'.$id.'/LaunchInstantKVM?'.http_build_query(['sourceIP'=>$sourceIp], '', '&', PHP_QUERY_RFC3986), 'POST');
        return self::javascriptUrl($response['data']['JavascriptUrl'] ?? null, $this->origins);
    }

    private function request($path, $method)
    {
        if ($this->token === '') {
            if (!is_string($this->apiKey) || $this->apiKey === '') {
                throw new InstantKvmException('Instant KVM API is not configured.', 503);
            }
            $auth = $this->send('Login/Token?'.http_build_query(['ApiKey'=>$this->apiKey], '', '&', PHP_QUERY_RFC3986), 'POST', '');
            if (empty($auth['message']) || !is_string($auth['message'])
                || preg_match('/[\r\n]/', $auth['message'])
                || strtotime($auth['tokenExpirationTimestamp'] ?? '') <= time()) {
                throw new InstantKvmException('Instant KVM authentication failed.', 502);
            }
            $this->token = $auth['message']; // Request-local only; never persist or log.
        }
        return $this->send($path, $method, $this->token);
    }

    private function send($path, $method, $token)
    {
        // No automatic retries, redirects, raw error strings or module logging.
        if ($this->transport) {
            list($status, $type, $body) = call_user_func($this->transport, $path, $method, $token);
        } else {
            $ch = curl_init('https://dedicated-servers.reliablesite.dev/v2/'.$path);
            $headers = ['Accept: application/json'];
            if ($token !== '') $headers[] = 'Authorization: Bearer '.$token;
            if ($method === 'POST') $headers[] = 'Content-Length: 0';
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>$headers,
                CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>20]);
            $body = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $failed = curl_errno($ch) !== 0;
            curl_close($ch);
            if ($failed) throw new InstantKvmException('Provider response was not received. A launch may have been created. Wait before requesting a fresh launch.', 502);
        }
        $messages = [400=>'Provider rejected the browser IP.', 401=>'Provider denied access; check authentication and server assignment.',
            409=>'This server is not eligible for Instant KVM.', 429=>'Provider rate limit reached. Wait before trying again.',
            502=>'Console provider is temporarily unavailable.'];
        if ($status !== 200) throw new InstantKvmException($messages[$status] ?? 'Instant KVM provider request failed.', isset($messages[$status]) ? $status : 502);
        if (!preg_match('~^application/(?:json|problem\+json)(?:\s*;|$)~i', $type) || !is_string($body)) {
            throw new InstantKvmException('Invalid response from Instant KVM provider.', 502);
        }
        $data = json_decode($body, true);
        if (!is_array($data) || ($data['status'] ?? null) !== true) {
            throw new InstantKvmException('Instant KVM provider did not accept the request.', 502);
        }
        return $data;
    }

    public static function authorize($mode, array $actor, array $mapping, array $allowedRoles)
    {
        if (empty($actor['id'])) throw new InstantKvmException('Sign in to access this console.', 401);
        if ($mode === 'admin') {
            if (!empty($actor['disabled']) || !in_array((string)($actor['roleId'] ?? ''), $allowedRoles, true)) {
                throw new InstantKvmException('Your administrator role cannot access this module.', 403);
            }
        } elseif ($mode === 'client') {
            if (empty($actor['clientId']) || (string)$actor['clientId'] !== (string)($mapping['clientId'] ?? '')
                || ($mapping['status'] ?? '') !== 'Active'
                || (isset($mapping['addonStatus']) && $mapping['addonStatus'] !== 'Active')) {
                throw new InstantKvmException('You cannot access this active service.', 403);
            }
        } else {
            throw new InstantKvmException('Invalid console context.', 400);
        }
        return self::serverId($mapping['serverId'] ?? null);
    }

    public static function csrfValid($method, $provided, $expected)
    {
        return $method === 'POST' && is_string($provided) && is_string($expected)
            && $expected !== '' && hash_equals($expected, $provided);
    }

    /** Across sessions: three attempts per principal per minute, including failures. */
    public static function rateLimit($directory, $principal, $now = null)
    {
        $now = $now ?? time();
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new InstantKvmException('Console rate limiter unavailable.', 503);
        }
        $file = $directory.'/'.hash('sha256', $principal);
        $handle = @fopen($file, 'c+');
        if (!$handle) throw new InstantKvmException('Console rate limiter unavailable.', 503);
        @chmod($file, 0600);
        try {
            if (!flock($handle, LOCK_EX)) throw new InstantKvmException('Console rate limiter unavailable.', 503);
            $state = json_decode(stream_get_contents($handle), true);
            if (!is_array($state) || ($state['start'] ?? 0) + 60 <= $now) $state = ['start'=>$now,'hits'=>0];
            if ($state['hits'] >= 3) throw new InstantKvmException('Too many console requests. Wait one minute before trying again.', 429);
            ++$state['hits'];
            rewind($handle);
            if (!ftruncate($handle, 0) || fwrite($handle, json_encode($state)) === false || !fflush($handle)) {
                throw new InstantKvmException('Console rate limiter unavailable.', 503);
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public static function serverId($value)
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$value)
            || (float)$value > 2147483647) {
            throw new InstantKvmException('Invalid server identifier.', 400);
        }
        return (int)$value;
    }

    public static function sourceIp(array $server, array $trustedProxies)
    {
        $ip = $server['REMOTE_ADDR'] ?? '';
        if (!is_string($ip) || !filter_var($ip, FILTER_VALIDATE_IP)) {
            throw new InstantKvmException('Cannot determine your browser IP.', 400);
        }
        // The trusted edge MUST overwrite X-Forwarded-For with one literal, not append a chain.
        if (in_array($ip, $trustedProxies, true)) {
            $ip = $server['HTTP_X_FORWARDED_FOR'] ?? '';
        }
        if (!is_string($ip) || !filter_var($ip, FILTER_VALIDATE_IP)) {
            throw new InstantKvmException('Browser IP must be one literal IPv4 or IPv6 address.', 400);
        }
        return $ip; // Do not normalize IPv6 or accept a browser-supplied form value.
    }
}
