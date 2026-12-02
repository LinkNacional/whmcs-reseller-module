<?php
/**
 * ReliableSite Order API client.
 *
 * Wraps the customer-facing Order API (/v1/...) used to submit dedicated-server
 * orders on the reseller's ReliableSite account. This is a separate API from the
 * v2 dedicated-server API wrapped by reliableSiteAPI: different host, a required
 * per-request Idempotency-Key header on order creation, and plain REST status
 * codes (201/400/409) rather than the v2 {status:1,data} envelope — which is why
 * it is a standalone class.
 *
 * Authentication reuses the same customer API key (GUID) stored in the module
 * config; the resulting bearer JWT is cached separately in mod_reliablesite_settings.
 */
class OrderAPI{

    private $apiUrl = 'https://order-api.reliablesite.dev/v1/';

    private $apiToken = '';

    private $errors = [];

    const DEFAULT_CONNECT_TIMEOUT = 5;
    const DEFAULT_READ_TIMEOUT = 15;

    public function __construct()
    {
        $this->loadToken();
    }

    /**
     * @return array Any setup/auth errors encountered building this client.
     */
    public function getErrors()
    {
        return $this->errors;
    }

    /**
     * POST /v1/Orders — create one unpaid order + invoice.
     * The Idempotency-Key header is required; reuse the same key only when
     * retrying the exact same request.
     *
     * @param array  $request        CreateOrderRequest body
     * @param string $idempotencyKey Unique key for this order attempt
     * @return array Normalized callAPI() response (inspect httpCode + data)
     */
    public function createOrder(array $request, $idempotencyKey)
    {
        return $this->callAPI('Orders', 'POST', [], $request, ['Idempotency-Key' => $idempotencyKey]);
    }

    /**
     * GET /v1/PaymentMethods — gateways available for ordering.
     *
     * @param int|null $productId Optional Inventory Product_Id filter
     */
    public function getPaymentMethods($productId = null)
    {
        $query = [];
        if ($productId !== null && $productId !== '') {
            $query['productId'] = (int) $productId;
        }
        return $this->callAPI('PaymentMethods', 'GET', $query);
    }

    /**
     * GET /v1/Products/{productId}/Stock — live orderable stock.
     */
    public function getProductStock($productId)
    {
        return $this->callAPI('Products/' . (int) $productId . '/Stock', 'GET');
    }

    /**
     * GET /v1/Reseller/PromoCodes — active reseller promo codes + reseller pricing.
     * Returns HTTP 403 when the account is not a reseller (treated as unavailable
     * by callers, not a hard failure).
     *
     * @param int|null $configurationId Optional server configuration id filter
     */
    public function getResellerPromoCodes($configurationId = null)
    {
        $query = [];
        if ($configurationId !== null && $configurationId !== '') {
            $query['configurationId'] = (int) $configurationId;
        }
        return $this->callAPI('Reseller/PromoCodes', 'GET', $query);
    }

    /**
     * GET /v1/Login/VerifyToken — confirm the cached bearer token is valid.
     */
    public function verifyToken()
    {
        return $this->callAPI('Login/VerifyToken', 'GET');
    }

    /**
     * Resolve a valid bearer token, refreshing it from the Order API when the
     * cached one is missing or expired. Reuses the customer API key (GUID) from
     * the module config; caches the JWT + expiry in mod_reliablesite_settings.
     */
    private function loadToken()
    {
        $apiKey = \WHMCS\Database\Capsule::table('tbladdonmodules')
            ->where('module', 'rspanel')
            ->where('setting', 'apiKey')
            ->value('value');

        if (empty($apiKey)) {
            $this->errors[] = 'ReliableSite API key is not configured.';
            return;
        }

        $gmtTimeStamp = strtotime(gmdate("Y-m-d\TH:i:s\Z"));
        $token = rsGetSettings('order_api_token');
        $validity = rsGetSettings('order_api_token_validity');

        // Reuse a cached token while it is still valid (60s safety margin).
        if (!empty($token) && !empty($validity) && (int) $validity > ($gmtTimeStamp + 60)) {
            $this->apiToken = $token;
            return;
        }

        if (!function_exists('curl_version')) {
            $this->errors[] = 'Curl extension is not enabled';
            return;
        }

        $url = $this->apiUrl . 'Login/Token?' . http_build_query(['apiKey' => $apiKey]);

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Length: 0', 'Accept: application/json']);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::DEFAULT_CONNECT_TIMEOUT);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::DEFAULT_READ_TIMEOUT);

        $resp = curl_exec($ch);
        $curlErrNo = curl_errno($ch);
        $curlErrMsg = curl_error($ch);
        curl_close($ch);

        if ($curlErrNo) {
            $this->errors[] = 'Unable to reach the ReliableSite Order API for authentication.';
            logModuleCall('ReliableSite Order API', 'Login/Token', ['apiKey' => '***'], ['curlError' => $curlErrMsg, 'curlErrNo' => $curlErrNo]);
            return;
        }

        $parsed = json_decode($resp, true);

        // LoginTokenResponse: { status: bool, message: JWT, tokenExpirationTimestamp }
        if (is_array($parsed) && !empty($parsed['status']) && !empty($parsed['message'])) {
            $this->apiToken = $parsed['message'];
            $expiry = !empty($parsed['tokenExpirationTimestamp'])
                ? strtotime($parsed['tokenExpirationTimestamp'])
                : ($gmtTimeStamp + 300);
            rsSaveSettings('order_api_token', $this->apiToken);
            rsSaveSettings('order_api_token_validity', $expiry);
        } else {
            $msg = (is_array($parsed) && !empty($parsed['message']))
                ? $parsed['message']
                : 'Invalid API Key or Order API authentication failed.';
            $this->errors[] = $msg;
            logModuleCall('ReliableSite Order API', 'Login/Token', ['apiKey' => '***'], $parsed);
        }
    }

    /**
     * Perform a cURL request against the Order API and normalize the response.
     *
     * @param string     $endpoint     Path after the /v1/ base
     * @param string     $method       GET | POST | DELETE | ...
     * @param array      $query        Query-string parameters
     * @param array|null $jsonBody     JSON request body (POST/PUT), or null
     * @param array      $extraHeaders Additional headers as [name => value]
     * @return array {success, httpCode, data, errors, status, message}
     */
    private function callAPI($endpoint, $method = 'GET', $query = [], $jsonBody = null, $extraHeaders = [])
    {
        $response = [
            'success'  => false,
            'httpCode' => 0,
            'data'     => null,
            'errors'   => [],
            'status'   => null,
            'message'  => null,
        ];

        if (!empty($this->errors)) {
            $response['errors'] = $this->errors;
            return $response;
        }

        $url = $this->apiUrl . $endpoint;
        if (!empty($query)) {
            $url .= '?' . http_build_query($query);
        }

        $headers = [
            'Authorization: Bearer ' . $this->apiToken,
            'Accept: application/json',
        ];
        foreach ($extraHeaders as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }

        $body = null;
        if ($jsonBody !== null) {
            $body = json_encode($jsonBody);
            $headers[] = 'Content-Type: application/json';
            $headers[] = 'Content-Length: ' . strlen($body);
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::DEFAULT_CONNECT_TIMEOUT);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::DEFAULT_READ_TIMEOUT);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, 1);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
        } elseif ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
        }

        $resp = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErrNo = curl_errno($ch);
        $curlErrMsg = curl_error($ch);
        curl_close($ch);

        $response['httpCode'] = (int) $httpCode;

        $logRequest = ['query' => $query, 'body' => $jsonBody];

        if ($curlErrNo) {
            if ($curlErrNo === CURLE_OPERATION_TIMEDOUT) {
                $response['errors'][] = "The ReliableSite Order API did not respond in time. Please try again in a moment.";
            } elseif ($curlErrNo === CURLE_COULDNT_CONNECT || $curlErrNo === CURLE_COULDNT_RESOLVE_HOST) {
                $response['errors'][] = "Unable to reach the ReliableSite Order API. Please try again shortly.";
            } else {
                $response['errors'][] = "ReliableSite Order API request failed. Please try again.";
            }
            logModuleCall('ReliableSite Order API', $endpoint, $logRequest, array_merge($response, ['curlError' => $curlErrMsg, 'curlErrNo' => $curlErrNo]));
            return $response;
        }

        $parsed = json_decode($resp, true);
        $response['data'] = $parsed;

        if (is_array($parsed)) {
            if (array_key_exists('status', $parsed)) {
                $response['status'] = $parsed['status'];
            }
            if (array_key_exists('message', $parsed)) {
                $response['message'] = $parsed['message'];
            }
        }

        $response['success'] = ($httpCode >= 200 && $httpCode < 300);

        if (!$response['success']) {
            $err = '';
            if (is_array($parsed)) {
                if (!empty($parsed['message'])) {
                    $err = $parsed['message'];
                } elseif (!empty($parsed['title'])) {
                    $err = $parsed['title'];
                }
            }
            if ($err === '') {
                $err = "ReliableSite Order API returned HTTP {$httpCode}.";
            }
            $response['errors'][] = $err;
        }

        logModuleCall('ReliableSite Order API', $endpoint, $logRequest, $response);

        return $response;
    }
}
