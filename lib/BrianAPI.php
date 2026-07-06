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
 */
class BrianAPI{

    private $apiUrl = 'https://api-brian.reliablesite.net/api/';

    private $apiKey = '';

    private $errors = [];

    const DEFAULT_CONNECT_TIMEOUT = 5;
    const DEFAULT_READ_TIMEOUT = 30;

    public function __construct()
    {
        $this->apiKey = \WHMCS\Database\Capsule::table('tbladdonmodules')
            ->where('module', 'rspanel')
            ->where('setting', 'apiKey')
            ->value('value');

        if (empty($this->apiKey)) {
            $this->errors[] = 'ReliableSite API key is not configured.';
        }
    }

    /**
     * @return array Any setup/auth errors encountered building this client.
     */
    public function getErrors()
    {
        return $this->errors;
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
     * Perform a cURL request against the Brian web-chat API and normalize the response.
     *
     * @param string $endpoint     Path after the /api/ base.
     * @param array  $jsonBody     JSON request body.
     * @param array  $extraHeaders Additional headers as [name => value].
     * @return array Normalized response (see sendMessage()).
     */
    private function callAPI($endpoint, array $jsonBody, array $extraHeaders = [])
    {
        $response = [
            'success'        => false,
            'response'       => '',
            'sessionId'      => isset($jsonBody['sessionId']) ? $jsonBody['sessionId'] : '',
            'assignmentId'   => isset($jsonBody['assignmentId']) ? $jsonBody['assignmentId'] : '',
            'recommendation' => null,
            'customerEmail'  => null,
            'errors'         => [],
            'httpCode'       => 0,
        ];

        if (!empty($this->errors)) {
            $response['errors'] = $this->errors;
            return $response;
        }

        $url = $this->apiUrl . $endpoint;
        $body = json_encode($jsonBody);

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
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::DEFAULT_CONNECT_TIMEOUT);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::DEFAULT_READ_TIMEOUT);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);

        $resp = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErrNo = curl_errno($ch);
        $curlErrMsg = curl_error($ch);
        curl_close($ch);

        $response['httpCode'] = (int) $httpCode;

        // Never log the raw API key.
        $logHeaders = ['x-api-key' => '***'] + $extraHeaders;
        $logRequest = ['headers' => $logHeaders, 'body' => $jsonBody];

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
                $response['errors'][] = "Brian rejected the API key. Check the module's API Key setting.";
                break;
            case 404:
                $response['errors'][] = "The Brian chat channel is not enabled for this environment yet.";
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
