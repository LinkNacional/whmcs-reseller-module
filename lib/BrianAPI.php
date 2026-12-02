<?php
/**
 * ReliableSite "Brian AI" web-chat client.
 *
 * Wraps the reseller Sales-Engineer web-chat endpoint ("AskBrian") documented in
 * WEBCHAT_API.md. Unlike reliableSiteAPI / OrderAPI, this endpoint does NOT use the
 * Login/Token JWT exchange: it authenticates with the raw reseller API key (a GUID)
 * sent directly in an `x-api-key` header. Different host, different auth scheme, and
 * a plain REST status envelope ({ success, response, ... }) — which is why it is a
 * standalone class.
 *
 * The raw key is the same GUID the reseller enters at install (tbladdonmodules
 * setting 'apiKey'), read directly here the way OrderAPI::loadToken() does.
 *
 * Both the base URL and the key can be overridden from mod_reliablesite_settings
 * (`brian_api_base_url`, `brian_api_key`) so an install can be pointed at a staging
 * environment without a code change. See resolveBaseUrl() / resolveApiKey().
 */
class BrianAPI{

    const DEFAULT_API_URL = 'https://api-brian.reliablesite.net/api/';

    // The API rejects any key that is not GUID-shaped with HTTP 401 before it looks at
    // whether the key is real, so test mode sends this obviously-synthetic GUID to get
    // past that check. It is deliberately all-zeros: it can never collide with a live
    // reseller key, and it is unmistakable in a log.
    const TEST_API_KEY = '00000000-0000-0000-0000-000000000000';

    private $apiUrl = self::DEFAULT_API_URL;

    private $apiKey = '';

    private $errors = [];

    private $warnings = [];

    private $testMode = false;

    const DEFAULT_CONNECT_TIMEOUT = 5;
    const DEFAULT_READ_TIMEOUT = 30;

    // The white-label endpoint may have to pull and rebuild the reseller's catalog
    // (pricing + currencies) on a cache miss before it can answer, so it is given a
    // longer read budget than the internal reseller chat.
    const WHITELABEL_READ_TIMEOUT = 60;

    public function __construct()
    {
        $this->testMode = ($this->setting('brian_test_mode') === '1');
        $this->apiUrl = $this->resolveBaseUrl();
        $this->apiKey = $this->resolveApiKey();
    }

    /**
     * Read a module setting without assuming the settings table exists yet (the client
     * can be built before/during activation).
     *
     * @param string $key
     * @return string
     */
    private function setting($key)
    {
        try {
            return trim((string) rsGetSettings($key));
        } catch (\Exception $e) {
            return '';
        }
    }

    /**
     * Base URL for the API, honouring the `brian_api_base_url` override.
     *
     * @return string Always ends in a slash.
     */
    private function resolveBaseUrl()
    {
        $override = $this->setting('brian_api_base_url');

        if ($override === '') {
            return self::DEFAULT_API_URL;
        }

        if (!preg_match('#^https?://#i', $override) || !filter_var($override, FILTER_VALIDATE_URL)) {
            $this->warnings[] = 'The Brian API base URL override is not a valid URL and was ignored.';
            return self::DEFAULT_API_URL;
        }

        return rtrim($override, '/') . '/';
    }

    /**
     * Resolve the key to authenticate with, preferring the `brian_api_key` override over
     * the module's configured apiKey.
     *
     * Outside test mode a malformed key is passed through untouched and merely flagged —
     * silently swapping a reseller's key for something else would hide a real problem.
     * In test mode a GUID-shaped stand-in is substituted so a missing or wrongly-formatted
     * key cannot produce the 401 that blocks testing.
     *
     * @return string
     */
    private function resolveApiKey()
    {
        $key = $this->setting('brian_api_key');
        $source = 'override';

        if ($key === '') {
            $source = 'module configuration';
            try {
                $key = trim((string) \WHMCS\Database\Capsule::table('tbladdonmodules')
                    ->where('module', 'rspanel')
                    ->where('setting', 'apiKey')
                    ->value('value'));
            } catch (\Exception $e) {
                $key = '';
            }
        }

        if ($key === '') {
            if ($this->testMode) {
                $this->warnings[] = 'Test mode: no API key is configured, so a placeholder test key is being sent.';
                return self::TEST_API_KEY;
            }

            $this->errors[] = 'ReliableSite API key is not configured.';
            return '';
        }

        if (!self::isGuid($key)) {
            if ($this->testMode) {
                $this->warnings[] = 'Test mode: the API key from ' . $source
                    . ' is not GUID-formatted, so a placeholder test key is being sent instead.';
                return self::TEST_API_KEY;
            }

            $this->warnings[] = 'The API key from ' . $source . ' is not in the GUID format the'
                . ' chat API expects, which is what makes it answer HTTP 401.';
        }

        return $key;
    }

    /**
     * Is $value shaped like a GUID (with or without enclosing braces)?
     *
     * @param string $value
     * @return bool
     */
    public static function isGuid($value)
    {
        return (bool) preg_match('/^\{?[0-9a-f]{8}-([0-9a-f]{4}-){3}[0-9a-f]{12}\}?$/i', (string) $value);
    }

    /**
     * @return array Any setup/auth errors encountered building this client. Non-empty
     *               means no request will be attempted.
     */
    public function getErrors()
    {
        return $this->errors;
    }

    /**
     * @return array Non-blocking configuration problems worth showing an administrator.
     */
    public function getWarnings()
    {
        return $this->warnings;
    }

    /**
     * @return bool Whether this client is running with the test-mode key substitution.
     */
    public function isTestMode()
    {
        return $this->testMode;
    }

    /**
     * @return string The base URL in effect, for display on the admin diagnostics panel.
     */
    public function getApiUrl()
    {
        return $this->apiUrl;
    }

    /**
     * Describe the key in effect without disclosing it.
     *
     * @return string One of 'missing', 'test-placeholder', 'guid', 'malformed'.
     */
    public function getKeyShape()
    {
        if ($this->apiKey === '') {
            return 'missing';
        }
        if ($this->apiKey === self::TEST_API_KEY) {
            return 'test-placeholder';
        }
        return self::isGuid($this->apiKey) ? 'guid' : 'malformed';
    }

    /**
     * POST /api/web-chat-reslr — send one user message and return Brian's reply.
     *
     * @param string $message      The user's message (non-empty, <= 2000 chars).
     * @param string $sessionId    Conversation id to continue (echo it back each turn).
     * @param string $assignmentId Long-lived per-visitor id (echo it back each turn).
     * @param string $clientIp     Optional end-visitor IP, for dashboard geo lookup.
     * @return array {success, response, sessionId, assignmentId, recommendation, customerEmail, errors, httpCode}
     */
    public function sendMessage($message, $sessionId = '', $assignmentId = '', $clientIp = '')
    {
        $body = ['message' => $message];

        if (!empty($sessionId)) {
            $body['sessionId'] = $sessionId;
        }
        if (!empty($assignmentId)) {
            $body['assignmentId'] = $assignmentId;
        }

        $extraHeaders = [];
        if (!empty($clientIp) && filter_var($clientIp, FILTER_VALIDATE_IP)) {
            $extraHeaders['x-client-ip'] = $clientIp;
        }

        return $this->callAPI('web-chat-reslr', $body, $extraHeaders);
    }

    /**
     * POST /api/reseller-chat-whitelabel — send one end-visitor message on behalf of
     * the reseller and return the branded reply.
     *
     * Unlike sendMessage(), this runs the white-label system prompt and answers from
     * the reseller's OWN WHMCS catalog: Brian reads $reseller['billingBaseUrl'] server
     * side (module actions `pricing` and `currencies`) for prices, stock and currency,
     * and builds purchase links through the module's `action=widget` handoff. Anything
     * out of stock in the reseller's WHMCS is therefore never recommended.
     *
     * @param string $message      The visitor's message (non-empty, <= 2000 chars).
     * @param array  $reseller     Branding/billing block. Requires agentName,
     *                             companyName, billingPlatform and billingBaseUrl;
     *                             currency is optional. See rs_brian_chat_reseller_block().
     * @param string $sessionId    Conversation id to continue (echo it back each turn).
     * @param string $assignmentId Long-lived per-visitor id (echo it back each turn).
     * @param string $email        Optional visitor email captured by the reseller's site.
     * @param string $clientIp     Optional end-visitor IP, for dashboard geo lookup.
     * @return array {success, response, sessionId, assignmentId, recommendation, customerEmail, errors, httpCode}
     */
    public function sendWhitelabelMessage($message, array $reseller, $sessionId = '', $assignmentId = '', $email = '', $clientIp = '')
    {
        // Every value is cast to string: the API's schema types these as strings, and a
        // caller handing us an int id would otherwise serialise as a JSON number.
        // Presence is tested with !== '' rather than empty(), which would also discard a
        // legitimate value of "0".
        $body = ['message' => (string) $message];

        if ((string) $sessionId !== '') {
            $body['sessionId'] = (string) $sessionId;
        }
        if ((string) $assignmentId !== '') {
            $body['assignmentId'] = (string) $assignmentId;
        }
        if ((string) $email !== '') {
            $body['email'] = (string) $email;
        }

        // Fail before the round trip if the branding block is incomplete — the API
        // rejects these outright and a local message is far clearer than its 400.
        $missing = [];
        foreach (['agentName', 'companyName', 'billingPlatform', 'billingBaseUrl'] as $field) {
            if (!isset($reseller[$field]) || trim((string) $reseller[$field]) === '') {
                $missing[] = $field;
            }
        }
        if (!empty($missing)) {
            $response = $this->newResponse($body);
            $response['errors'][] = 'The sales assistant is not fully configured (missing: ' . implode(', ', $missing) . ').';
            return $response;
        }

        // The reseller block is a fixed set of string fields; cast so a value that
        // arrived as an int or bool cannot change the JSON types the API validates.
        foreach ($reseller as $field => $value) {
            $reseller[$field] = trim((string) $value);
        }

        $body['reseller'] = $reseller;

        $extraHeaders = [];
        if (!empty($clientIp) && filter_var($clientIp, FILTER_VALIDATE_IP)) {
            $extraHeaders['x-client-ip'] = $clientIp;
        }

        return $this->callAPI('reseller-chat-whitelabel', $body, $extraHeaders, self::WHITELABEL_READ_TIMEOUT);
    }

    /**
     * Build the normalized response envelope every call returns, pre-seeded with the
     * ids from the request so a caller can echo them back even on a local failure.
     *
     * @param array $jsonBody The request body being sent.
     * @return array
     */
    private function newResponse(array $jsonBody)
    {
        return [
            'success'        => false,
            'response'       => '',
            'sessionId'      => isset($jsonBody['sessionId']) ? $jsonBody['sessionId'] : '',
            'assignmentId'   => isset($jsonBody['assignmentId']) ? $jsonBody['assignmentId'] : '',
            'recommendation' => null,
            'customerEmail'  => null,
            'errors'         => [],
            'httpCode'       => 0,
        ];
    }

    /**
     * Perform a cURL request against the Brian web-chat API and normalize the response.
     *
     * @param string $endpoint     Path after the /api/ base.
     * @param array  $jsonBody     JSON request body.
     * @param array  $extraHeaders Additional headers as [name => value].
     * @param int    $readTimeout  Seconds to wait for the response body.
     * @return array Normalized response (see sendMessage()).
     */
    private function callAPI($endpoint, array $jsonBody, array $extraHeaders = [], $readTimeout = self::DEFAULT_READ_TIMEOUT)
    {
        $response = $this->newResponse($jsonBody);

        if (!empty($this->errors)) {
            $response['errors'] = $this->errors;
            return $response;
        }

        $url = $this->apiUrl . $endpoint;
        $body = json_encode($jsonBody, JSON_UNESCAPED_SLASHES);

        // json_encode() returns false on malformed UTF-8. Sending that as-is produced an
        // empty request body with Content-Length: 0 and an opaque upstream 400, so stop
        // here with a cause the log can actually explain.
        if ($body === false) {
            $response['errors'][] = 'Your message contained characters that could not be processed.';
            logModuleCall('ReliableSite Brian', $endpoint,
                ['url' => $url, 'jsonError' => json_last_error_msg()], $response);
            return $response;
        }

        $headers = [
            'x-api-key: ' . $this->apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
            'Content-Length: ' . strlen($body),
        ];
        foreach ($extraHeaders as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::DEFAULT_CONNECT_TIMEOUT);
        curl_setopt($ch, CURLOPT_TIMEOUT, (int) $readTimeout);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);

        $resp = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErrNo = curl_errno($ch);
        $curlErrMsg = curl_error($ch);
        curl_close($ch);

        $response['httpCode'] = (int) $httpCode;

        // Never log the raw API key — record only its shape, plus the URL and test-mode
        // state, which are what an administrator actually needs to diagnose a 401/404.
        $logHeaders = ['x-api-key' => '***'] + $extraHeaders;
        $logRequest = [
            'url'      => $url,
            'headers'  => $logHeaders,
            'keyShape' => $this->getKeyShape(),
            'testMode' => $this->testMode,
            'body'     => $jsonBody,
        ];

        if ($curlErrNo) {
            if ($curlErrNo === CURLE_OPERATION_TIMEDOUT) {
                $response['errors'][] = "Brian did not respond in time. Please try again in a moment.";
            } elseif ($curlErrNo === CURLE_COULDNT_CONNECT || $curlErrNo === CURLE_COULDNT_RESOLVE_HOST) {
                $response['errors'][] = "Unable to reach the Brian chat service. Please try again shortly.";
            } else {
                $response['errors'][] = "The Brian chat request failed. Please try again.";
            }
            logModuleCall('ReliableSite Brian', $endpoint, $logRequest, array_merge($response, ['curlError' => $curlErrMsg, 'curlErrNo' => $curlErrNo]));
            return $response;
        }

        $parsed = json_decode($resp, true);

        if ($httpCode >= 200 && $httpCode < 300 && is_array($parsed) && !empty($parsed['success'])) {
            $response['success']        = true;
            $response['response']       = isset($parsed['response']) ? $parsed['response'] : '';
            $response['sessionId']      = isset($parsed['sessionId']) ? $parsed['sessionId'] : $response['sessionId'];
            $response['assignmentId']   = isset($parsed['assignmentId']) ? $parsed['assignmentId'] : $response['assignmentId'];
            $response['recommendation'] = isset($parsed['recommendation']) ? $parsed['recommendation'] : null;
            $response['customerEmail']  = isset($parsed['customerEmail']) ? $parsed['customerEmail'] : null;

            logModuleCall('ReliableSite Brian', $endpoint, $logRequest, $response);
            return $response;
        }

        // Non-success: map the documented status codes to friendly messages.
        $apiMessage = (is_array($parsed) && !empty($parsed['message'])) ? $parsed['message'] : '';

        switch ((int) $httpCode) {
            case 400:
                $response['errors'][] = $apiMessage !== '' ? $apiMessage : "Your message could not be sent. Please revise it and try again.";
                break;
            case 401:
                $response['errors'][] = "Brian rejected the API key. Check the module's API Key setting."
                    . ($this->getKeyShape() === 'malformed'
                        ? ' The configured key is not GUID-formatted, which is what the API rejects.'
                        : '');
                break;
            case 404:
                // 404 here means the route itself is absent at $this->apiUrl — not that the
                // reseller lacks access. Name the URL so it is obvious which host answered.
                $response['errors'][] = "No such endpoint at {$url} — this API environment does not"
                    . " publish that channel. Check the Brian API base URL.";
                break;
            case 500:
                $response['errors'][] = "Brian ran into a problem processing your request. Please try again.";
                break;
            default:
                $response['errors'][] = $apiMessage !== '' ? $apiMessage : "The Brian chat service returned HTTP {$httpCode}.";
                break;
        }

        logModuleCall('ReliableSite Brian', $endpoint, $logRequest, $response);

        return $response;
    }
}
