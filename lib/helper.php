<?php

use WHMCS\Database\Capsule;

require_once __DIR__ . '/reliableSiteAPI.php';
require_once __DIR__ . '/instant_kvm.php';
require_once __DIR__ . '/OrderAPI.php';
require_once __DIR__ . '/BrianAPI.php';
require_once __DIR__ . '/Inventory_API.php';
require_once __DIR__. '/Inventory_Sync_Product.php';

function rs_getInventoryAPIObj(){
    return new Inventory_API();
}

function rs_getInventorySyncProductObj(){
    return new Inventory_Sync_Product();
}

function rs_getAPIObj(){

    $apiTokenResp = rs_getAPIToken();

    $apiToken = $apiTokenResp['apiToken'];
    $errors = $apiTokenResp['errors'];

    $apiObj = new reliableSiteAPI($apiToken);

    $apiObj->setError($errors);

    return $apiObj;
}

/**
 * Build an Order API client. The client resolves and caches its own bearer
 * token (separate from the v2 token used by rs_getAPIObj). Any auth/setup
 * problems are exposed via $obj->getErrors().
 *
 * @return OrderAPI
 */
function rs_getOrderAPIObj(){
    return new OrderAPI();
}

/**
 * Build a Brian AI web-chat client. Reuses the reseller API key (GUID) from the
 * module config and sends it via the x-api-key header (no JWT exchange). Any
 * setup problems are exposed via $obj->getErrors().
 *
 * @return BrianAPI
 */
function rs_getBrianAPIObj(){
    return new BrianAPI();
}

/**
 * Resolve the WHMCS installation host for embedding in a Brian session id.
 * Prefers the configured System URL; falls back to the request host.
 *
 * @return string A sanitized host (e.g. "billing.example.com"), or "unknown".
 */
function rs_brian_session_host()
{
    global $CONFIG;

    $url = (isset($CONFIG['SystemURL']) && !empty($CONFIG['SystemURL'])) ? $CONFIG['SystemURL'] : '';

    $host = '';
    if (!empty($url)) {
        $parsed = parse_url($url);
        $host = !empty($parsed['host']) ? $parsed['host'] : $url;
    }
    if (empty($host) && !empty($_SERVER['HTTP_HOST'])) {
        $host = $_SERVER['HTTP_HOST'];
    }

    $host = strtolower($host);
    $host = preg_replace('/:\d+$/', '', $host); // drop any :port
    $host = preg_replace('/[^a-z0-9.\-]/', '', $host);
    $host = trim($host, '.-');

    return $host !== '' ? $host : 'unknown';
}

/**
 * Build a structured, self-describing Brian web-chat session id so the API
 * dashboard can see where each conversation originated. Shape:
 *
 *     web-res-whmcs-{area}-{uid}-{host}
 *
 *     web    = web-chat channel
 *     res    = reseller module (vs. other integrations)
 *     whmcs  = platform (distinguishes from blesta, etc.)
 *     area   = admin | client (source surface within the platform)
 *     uid    = hyphen-free unique token (keeps each conversation distinct and,
 *              sitting at a fixed position, lets the host be parsed unambiguously)
 *     host   = the reseller's WHMCS install host (the "URL")
 *
 * @param string $area Source surface, e.g. 'admin' or 'client'.
 * @return string
 */
function rs_brian_generate_session_id($area = 'admin')
{
    $area = preg_replace('/[^a-z0-9]/', '', strtolower($area));
    if ($area === '') {
        $area = 'admin';
    }

    try {
        $uid = bin2hex(random_bytes(6)); // 12 hex chars, no hyphens
    } catch (Exception $e) {
        $uid = substr(md5(uniqid('', true)), 0, 12);
    }

    return 'web-res-whmcs-' . $area . '-' . $uid . '-' . rs_brian_session_host();
}

/**
 * Map an upstream Brian failure to the status the public chat endpoint should return.
 *
 * @param int $upstreamHttpCode The HTTP code Brian answered with (0 = never answered).
 * @return int
 */
function rs_brian_chat_error_status($upstreamHttpCode)
{
    switch ((int) $upstreamHttpCode) {
        case 0:   // network failure or timeout — nothing came back
            return 504;
        case 401: // bad/missing reseller key
        case 403:
        case 404: // channel not enabled for this reseller
            return 503;
        case 429:
            return 429;
        default:
            return 502;
    }
}

/**
 * Brand-neutral, visitor-safe message for a chat failure. Deliberately says nothing
 * about ReliableSite, the agent's real name, or what the reseller should reconfigure —
 * these strings are rendered on the reseller's own storefront.
 *
 * @param int $status The status rs_brian_chat_error_status() chose.
 * @return string
 */
function rs_brian_chat_visitor_error($status)
{
    switch ((int) $status) {
        case 504:
            return 'The assistant is taking longer than usual to reply. Please try again in a moment.';
        case 503:
            return 'The assistant is temporarily unavailable. Please try again later.';
        case 429:
            return 'The assistant is busy right now. Please try again shortly.';
        default:
            return 'Something went wrong while answering. Please try again.';
    }
}

/**
 * Settings for the white-label sales assistant (the public `action=chat` endpoint),
 * with defaults applied. Stored in mod_reliablesite_settings under `chat_*` keys and
 * edited on the admin Brian AI tab.
 *
 * @return array
 */
function rs_brian_chat_settings()
{
    global $CONFIG;

    $agentName = trim((string) rsGetSettings('chat_agent_name'));
    if ($agentName === '') {
        $agentName = 'Alex';
    }

    // Default the storefront name to the WHMCS company name so the assistant is
    // branded correctly even before the reseller edits anything.
    $companyName = trim((string) rsGetSettings('chat_company_name'));
    if ($companyName === '' && !empty($CONFIG['CompanyName'])) {
        $companyName = trim((string) $CONFIG['CompanyName']);
    }

    $rateLimit = (int) rsGetSettings('chat_rate_limit');
    $rateWindow = (int) rsGetSettings('chat_rate_window');
    $dailyCap = (int) rsGetSettings('chat_daily_cap');

    return [
        'enabled'          => rsGetSettings('chat_enabled') === '1',
        'agent_name'       => $agentName,
        'company_name'     => $companyName,
        'currency'         => trim((string) rsGetSettings('chat_currency')),
        'allowed_origins'  => rs_brian_chat_parse_origins(rsGetSettings('chat_allowed_origins')),
        'rate_limit'       => $rateLimit > 0 ? $rateLimit : 20,
        'rate_window'      => $rateWindow > 0 ? $rateWindow : 600,
        'daily_cap'        => $dailyCap > 0 ? $dailyCap : 0, // 0 = no install-wide cap
        'trust_proxy'      => rsGetSettings('chat_trust_proxy') === '1',
    ];
}

/**
 * Build the `reseller` block the white-label endpoint requires.
 *
 * billingBaseUrl is taken from the WHMCS System URL rather than from the request, so
 * a caller cannot point Brian at a third party's catalog. Currency falls back to the
 * install's default currency code.
 *
 * @param array $settings Result of rs_brian_chat_settings().
 * @return array
 */
function rs_brian_chat_reseller_block(array $settings)
{
    $block = [
        'agentName'       => $settings['agent_name'],
        'companyName'     => $settings['company_name'],
        'billingPlatform' => 'whmcs',
        'billingBaseUrl'  => rs_brian_chat_billing_base_url(),
    ];

    $currency = $settings['currency'] !== '' ? $settings['currency'] : rs_brian_chat_default_currency();
    if ($currency !== '') {
        $block['currency'] = $currency;
    }

    return $block;
}

/**
 * The WHMCS System URL, normalized for use as billingBaseUrl (no trailing slash, no
 * trailing /index.php). Returns '' when the System URL is unset.
 *
 * @return string
 */
function rs_brian_chat_billing_base_url()
{
    global $CONFIG;

    $url = !empty($CONFIG['SystemURL']) ? trim((string) $CONFIG['SystemURL']) : '';
    if ($url === '') {
        return '';
    }

    // Order matters: strip trailing slashes first so a System URL saved as
    // ".../index.php/" still has its index.php recognised and removed. Leaving it in
    // would make the API derive ".../index.php/index.php?m=rspanel&action=pricing",
    // which 404s and silently costs the assistant every price and purchase link.
    $url = rtrim($url, '/');
    $url = preg_replace('#/index\.php$#i', '', $url);

    return rtrim($url, '/');
}

/**
 * Check the billing base URL against the rules the chat API enforces, so a bad System
 * URL is reported here with a specific cause instead of being rejected upstream.
 *
 * The API requires HTTPS and a publicly resolvable host, and refuses credential-bearing,
 * localhost, private-network and link-local URLs. DNS resolution is left to the API;
 * this catches the literal misconfigurations, which are the common ones.
 *
 * @param string $url Result of rs_brian_chat_billing_base_url().
 * @return string A description of the problem, or '' when the URL is usable.
 */
function rs_brian_chat_billing_url_problem($url)
{
    $url = trim((string) $url);

    if ($url === '') {
        return 'the WHMCS System URL is not set';
    }

    $parts = parse_url($url);
    if (empty($parts['host'])) {
        return 'the WHMCS System URL is not a valid URL';
    }

    $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
    if ($scheme !== 'https') {
        return 'the WHMCS System URL must use https://';
    }

    if (!empty($parts['user']) || !empty($parts['pass'])) {
        return 'the WHMCS System URL must not contain a username or password';
    }

    $host = strtolower(trim($parts['host'], '[]')); // strip the brackets around an IPv6 literal

    if ($host === 'localhost' || substr($host, -10) === '.localhost' || substr($host, -6) === '.local') {
        return 'the WHMCS System URL must be a public address, not "' . $host . '"';
    }

    if (filter_var($host, FILTER_VALIDATE_IP)
        && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return 'the WHMCS System URL points at a private or reserved IP address (' . $host . ')';
    }

    return '';
}

/**
 * The install's default currency code (e.g. "USD"), or '' if none is set.
 *
 * @return string
 */
function rs_brian_chat_default_currency()
{
    try {
        $code = Capsule::table('tblcurrencies')->where('default', 1)->value('code');
        return $code ? trim((string) $code) : '';
    } catch (Exception $e) {
        return '';
    }
}

/**
 * Parse the configured origin allowlist into normalized "scheme://host[:port]" entries.
 * Accepts one entry per line or comma separated, with or without a scheme, and allows a
 * leading "*." wildcard for subdomains (e.g. "*.example.com").
 *
 * @param string $raw
 * @return array
 */
function rs_brian_chat_parse_origins($raw)
{
    $origins = [];

    foreach (preg_split('/[\r\n,]+/', (string) $raw) as $entry) {
        $entry = trim(strtolower($entry));
        if ($entry === '') {
            continue;
        }

        // Bare hosts are assumed https — the endpoint is only advertised over TLS.
        if (strpos($entry, '://') === false) {
            $entry = 'https://' . $entry;
        }

        $parts = parse_url(rtrim($entry, '/'));
        if (empty($parts['host']) || empty($parts['scheme'])) {
            continue;
        }

        // Reject anything that isn't a hostname (or "*."-prefixed hostname) so typos
        // are reported at save time instead of being stored as dead allowlist entries.
        // A bare "*" fails this, so allow-all cannot be configured by accident.
        if (!preg_match('/^(\*\.)?[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)*$/', $parts['host'])) {
            continue;
        }

        $origin = $parts['scheme'] . '://' . $parts['host'];
        if (!empty($parts['port'])) {
            $origin .= ':' . (int) $parts['port'];
        }

        $origins[$origin] = true;
    }

    return array_keys($origins);
}

/**
 * Decide whether a browser Origin header may use the chat endpoint.
 *
 * The install's own origin is always permitted so the assistant can be embedded on the
 * WHMCS site itself without extra configuration. Matching is exact on scheme/host/port,
 * except for "*." entries which also match one or more subdomain levels.
 *
 * @param string $origin  The raw Origin request header.
 * @param array  $allowed Normalized allowlist from rs_brian_chat_parse_origins().
 * @return bool
 */
function rs_brian_chat_origin_allowed($origin, array $allowed)
{
    $origin = strtolower(trim((string) $origin));
    if ($origin === '') {
        return false;
    }

    $parts = parse_url($origin);
    if (empty($parts['host']) || empty($parts['scheme'])) {
        return false;
    }

    $normalized = $parts['scheme'] . '://' . $parts['host'];
    if (!empty($parts['port'])) {
        $normalized .= ':' . (int) $parts['port'];
    }

    $self = rs_brian_chat_parse_origins(rs_brian_chat_billing_base_url());
    foreach (array_merge($allowed, $self) as $candidate) {
        if ($candidate === $normalized) {
            return true;
        }

        // "https://*.example.com" also matches https://shop.example.com and deeper.
        if (strpos($candidate, '://*.') !== false) {
            $suffix = str_replace('://*.', '://', $candidate);
            $suffixHost = parse_url($suffix, PHP_URL_HOST);
            if ($suffixHost && parse_url($suffix, PHP_URL_SCHEME) === $parts['scheme']
                && substr($parts['host'], -(strlen($suffixHost) + 1)) === '.' . $suffixHost) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Resolve the end visitor's IP for rate limiting and Brian's geo lookup.
 *
 * Forwarded headers are only honoured when the reseller has confirmed the install sits
 * behind a trusted proxy/CDN — otherwise any client could spoof its way past the limiter.
 *
 * @param bool $trustProxy
 * @return string
 */
function rs_brian_chat_client_ip($trustProxy = false)
{
    if ($trustProxy) {
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && filter_var($_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP)) {
            return $_SERVER['HTTP_CF_CONNECTING_IP'];
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $first = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }
        if (!empty($_SERVER['HTTP_X_REAL_IP']) && filter_var($_SERVER['HTTP_X_REAL_IP'], FILTER_VALIDATE_IP)) {
            return $_SERVER['HTTP_X_REAL_IP'];
        }
    }

    return !empty($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
}

/**
 * Fixed-window rate limiter backed by mod_reliablesite_chat_limits.
 *
 * Consumes one hit from $bucket when the request is allowed. Returns the seconds the
 * caller must wait when it is not, so the endpoint can answer with Retry-After.
 *
 * @param string $bucket Bucket key, e.g. "ip:203.0.113.7" or "install:day".
 * @param int    $limit  Maximum hits per window.
 * @param int    $window Window length in seconds.
 * @return array {allowed: bool, retryAfter: int}
 */
function rs_brian_chat_rate_check($bucket, $limit, $window)
{
    $allowed = ['allowed' => true, 'retryAfter' => 0];

    $limit = (int) $limit;
    $window = (int) $window;
    if ($limit <= 0 || $window <= 0) {
        return $allowed;
    }

    try {
        $now = time();
        $bucket = substr($bucket, 0, 64);

        $row = Capsule::table('mod_reliablesite_chat_limits')->where('bucket', $bucket)->first();

        if (!$row || ($now - (int) $row->window_start) >= $window) {
            Capsule::table('mod_reliablesite_chat_limits')->updateOrInsert(
                ['bucket' => $bucket],
                ['window_start' => $now, 'hits' => 1]
            );
            rs_brian_chat_rate_gc();
            return $allowed;
        }

        if ((int) $row->hits >= $limit) {
            $retryAfter = $window - ($now - (int) $row->window_start);
            return ['allowed' => false, 'retryAfter' => max(1, $retryAfter)];
        }

        // Atomic in SQL, so parallel requests cannot both read the same count and
        // each write back count+1.
        Capsule::table('mod_reliablesite_chat_limits')->where('bucket', $bucket)->increment('hits');

        return $allowed;
    } catch (Exception $e) {
        // A limiter outage must not take the assistant down with it.
        logActivity("ReliableSite: Chat rate limit check failed: {$e->getMessage()}");
        return $allowed;
    }
}

/**
 * Drop rate-limit rows whose window closed over a day ago. Runs on roughly 1% of
 * limiter writes so the table stays small without adding a query to every request.
 */
function rs_brian_chat_rate_gc()
{
    try {
        if (mt_rand(1, 100) !== 1) {
            return;
        }
        Capsule::table('mod_reliablesite_chat_limits')
            ->where('window_start', '<', time() - 86400)
            ->delete();
    } catch (Exception $e) {
        // Non-fatal — the table is self-limiting by bucket key anyway.
    }
}

/**
 * Resolve the operating system a customer selected at order time for a given
 * ReliableSite server, by reading the synced "Operating System" config option
 * selection. Returns the human-readable OS label, or null when the server is
 * not tied to an order, the product has no OS option, or none was selected.
 *
 * @param int $rsServerId ReliableSite server id (as used in the admin server nav)
 * @return string|null
 */
function rs_getOrderedOS($rsServerId)
{
    try {
        $rsServerId = (int) $rsServerId;
        if ($rsServerId <= 0) {
            return null;
        }

        // Server -> WHMCS service
        $order = Capsule::table('mod_reliablesite_orders')
            ->where('rsServerId', $rsServerId)
            ->first();
        if (!$order || empty($order->hostingId)) {
            return null;
        }
        $hostingId = (int) $order->hostingId;

        // Service -> WHMCS product
        $hosting = Capsule::table('tblhosting')
            ->where('id', $hostingId)
            ->first(['packageid']);
        if (!$hosting || empty($hosting->packageid)) {
            return null;
        }

        // Product -> OS config option id. Several inventory groups carry an OS selection
        // (577 legacy, 651/655 current) and the feed assigns whichever one fits the product,
        // so match on all of them rather than assuming the legacy group.
        $osConfigOptionIds = Capsule::table('mod_reliablesite_sync_addongroups')
            ->where('whmcs_product_id', $hosting->packageid)
            ->whereIn('addon_group_id', Inventory_API::OS_GROUP_IDS)
            ->pluck('configoption_id')->toArray();
        if (empty($osConfigOptionIds)) {
            return null;
        }

        // Service's selected sub-option for that config option. A product can briefly carry
        // more than one OS group while an old one is retained for existing services, so take
        // the group this service actually has a selection under.
        $selection = Capsule::table('tblhostingconfigoptions')
            ->where('relid', $hostingId)
            ->whereIn('configid', $osConfigOptionIds)
            ->where('optionid', '>', 0)
            ->first(['optionid']);
        if (!$selection || empty($selection->optionid)) {
            return null;
        }

        // Sub-option -> label
        $sub = Capsule::table('tblproductconfigoptionssub')
            ->where('id', $selection->optionid)
            ->first(['optionname']);

        return ($sub && $sub->optionname !== '') ? $sub->optionname : null;
    }
    catch (Exception $e) {
        logActivity("ReliableSite: Error in rs_getOrderedOS {$e->getMessage()} ");
        return null;
    }
}

/**
 * Reverse-map a WHMCS service into an Order API CreateOrderRequest.
 *
 * Uses the same sync mapping tables that drive product import:
 *   - mod_reliablesite_sync           : WHMCS product  -> Inventory Product_Id
 *   - mod_reliablesite_sync_addongroups: WHMCS config option -> Inventory Group_Id
 *   - mod_reliablesite_sync_addons    : WHMCS sub-option     -> Inventory Addon_Id
 *
 * @param object $hosting               Row with id, packageid, billingcycle, domain
 * @param string $paymentMethodOverride Gateway module chosen in the modal (optional)
 * @param string $promoCode             Promo code to attach (optional)
 * @return array [array|null $request, array $errors]
 */
/**
 * Build the deterministic default hostname for a dedicated-server order:
 * srv-<hostingId>.<order_hostname_base>. Returns '' if the base is invalid.
 */
function rs_generate_order_hostname($hostingId)
{
    $base = strtolower(trim((string) rsGetSettings('order_hostname_base')));
    $base = rtrim($base, ".");
    if ($base === '') {
        $base = 'dedicados.linknacional.com';
    }
    if (!preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/', $base)) {
        return '';
    }
    $host = 'srv-' . (int) $hostingId . '.' . $base;
    return strlen($host) <= 253 ? $host : '';
}

function rs_buildCreateOrderRequest($hosting, $paymentMethodOverride = '', $promoCode = '')
{
    $errors = [];

    // productId: WHMCS package -> Inventory Product_Id
    $sync = Capsule::table('mod_reliablesite_sync')
        ->where('product_id', $hosting->packageid)
        ->first(['inventory_id']);
    if (!$sync || empty($sync->inventory_id)) {
        $errors[] = "This product is not synced from ReliableSite inventory; an Order API order cannot be created for it.";
        return [null, $errors];
    }
    $request = ['productId' => (int) $sync->inventory_id];

    // billingCycle: WHMCS value -> Order API enum (strict; never guess)
    $cycleMap = [
        'Monthly'       => 'monthly',
        'Quarterly'     => 'quarterly',
        'Semi-Annually' => 'semiannually',
        'Annually'      => 'annually',
        'Biennially'    => 'biennially',
        'Triennially'   => 'triennially',
    ];
    $cycle = isset($hosting->billingcycle) ? trim($hosting->billingcycle) : '';
    if (!isset($cycleMap[$cycle])) {
        $errors[] = "Billing cycle '" . ($cycle === '' ? '(empty)' : $cycle) . "' is not supported by the Order API.";
        return [null, $errors];
    }
    $request['billingCycle'] = $cycleMap[$cycle];

    // hostname: stored in tblhosting.domain for dedicated-server products
    $hostname = isset($hosting->domain) ? trim($hosting->domain) : '';
    if ($hostname === '') {
        // Generate a deterministic default when the service has no hostname.
        $hostname = rs_generate_order_hostname((int) $hosting->id);
        if ($hostname !== '') {
            try {
                Capsule::table('tblhosting')->where('id', (int) $hosting->id)->update(['domain' => $hostname]);
            } catch (\Throwable $e) {
                // Non-fatal: the order can still proceed with the generated value.
            }
        }
    }
    if ($hostname === '') {
        $errors[] = "This service has no hostname set and the configured hostname base is invalid.";
        return [null, $errors];
    }
    $request['hostname'] = $hostname;

    // paymentMethod: explicit modal override -> configured default
    $paymentMethod = ($paymentMethodOverride !== '') ? $paymentMethodOverride : rsGetSettings('order_default_payment_method');
    if (empty($paymentMethod)) {
        $errors[] = "No payment method selected and no default is configured under Products / Settings.";
        return [null, $errors];
    }
    $request['paymentMethod'] = $paymentMethod;

    // configOptions: { Group_Id : Addon_Id } from the customer's selections (strict)
    $configOptions = [];
    $unmapped = [];
    $selections = Capsule::table('tblhostingconfigoptions')
        ->where('relid', $hosting->id)
        ->get(['configid', 'optionid']);

    foreach ($selections as $sel) {
        if (empty($sel->optionid)) {
            continue; // quantity-type / unset option — nothing to map
        }
        $grp = Capsule::table('mod_reliablesite_sync_addongroups')
            ->where('configoption_id', $sel->configid)
            ->where('whmcs_product_id', $hosting->packageid)
            ->first(['addon_group_id']);
        $sub = Capsule::table('mod_reliablesite_sync_addons')
            ->where('configoptionsub_id', $sel->optionid)
            ->where('whmcs_product_id', $hosting->packageid)
            ->first(['inventory_addon_id']);

        if ($grp && $sub) {
            $configOptions[(string) $grp->addon_group_id] = (int) $sub->inventory_addon_id;
        } else {
            $optName = Capsule::table('tblproductconfigoptions')
                ->where('id', $sel->configid)
                ->value('optionname');
            $unmapped[] = $optName ? $optName : ('config option #' . $sel->configid);
        }
    }

    if (!empty($unmapped)) {
        $errors[] = "These configuration options are not mapped to ReliableSite inventory (re-sync the product): " . implode(', ', $unmapped);
        return [null, $errors];
    }

    // Cast to object so an empty selection serializes as {} not [].
    $request['configOptions'] = (object) $configOptions;

    if ($promoCode !== '') {
        $request['promoCode'] = $promoCode;
    }

    return [$request, $errors];
}

/**
 * Normalize the promoCodes array from a getResellerPromoCodes() response.
 *
 * @return array List of ['configurationId','promoCode','regularPrice','salePrice']
 */
function rs_resellerPromoRows($resp)
{
    $rows = [];
    if (isset($resp['data']['promoCodes']) && is_array($resp['data']['promoCodes'])) {
        foreach ($resp['data']['promoCodes'] as $pc) {
            $rows[] = [
                'configurationId' => isset($pc['configurationId']) ? (int) $pc['configurationId'] : 0,
                'promoCode'       => isset($pc['promoCode']) ? $pc['promoCode'] : null,
                'regularPrice'    => isset($pc['regularPrice']) ? (float) $pc['regularPrice'] : null,
                'salePrice'       => isset($pc['salePrice']) ? (float) $pc['salePrice'] : null,
            ];
        }
    }
    return $rows;
}

/**
 * Persist a learned WHMCS product -> reseller configurationId mapping so future
 * orders for the product auto-apply the matching reseller promo.
 */
function rs_setProductConfigurationId($whmcsProductId, $configurationId)
{
    try {
        Capsule::table('mod_reliablesite_sync')
            ->where('product_id', $whmcsProductId)
            ->update(['configuration_id' => (int) $configurationId]);
    } catch (Exception $e) {
        logActivity("ReliableSite: Error saving configuration_id {$e->getMessage()}");
    }
}

/**
 * Resolve the reseller promo to auto-apply for a product, built defensively
 * because the reseller pricing feed's configurationId is not guaranteed to equal
 * the Inventory Product_Id:
 *   1. use a previously learned configuration_id if present;
 *   2. else try configurationId == Inventory Product_Id;
 *   3. else flag needsSelection so the admin picks once (and we then learn it).
 *
 * @return array {available, promoCode, salePrice, regularPrice, configurationId,
 *                needsSelection, message}
 */
function rs_resolveResellerPromo($whmcsProductId, $inventoryId)
{
    $result = [
        'available'       => true,
        'promoCode'       => null,
        'salePrice'       => null,
        'regularPrice'    => null,
        'configurationId' => null,
        'needsSelection'  => false,
        'message'         => '',
    ];

    try {
        $api = rs_getOrderAPIObj();
        $setupErrors = $api->getErrors();
        if (!empty($setupErrors)) {
            $result['available'] = false;
            $result['message'] = implode('; ', $setupErrors);
            return $result;
        }

        // 1. Previously learned configuration id.
        $storedConfigId = Capsule::table('mod_reliablesite_sync')
            ->where('product_id', $whmcsProductId)
            ->value('configuration_id');

        if (!empty($storedConfigId)) {
            $resp = $api->getResellerPromoCodes((int) $storedConfigId);
            $rows = rs_resellerPromoRows($resp);
            if (!empty($rows)) {
                $row = $rows[0];
                $result['promoCode'] = $row['promoCode'];
                $result['salePrice'] = $row['salePrice'];
                $result['regularPrice'] = $row['regularPrice'];
                $result['configurationId'] = (int) $storedConfigId;
                return $result;
            }
        }

        // 2. Assume configurationId == Inventory Product_Id.
        $resp = $api->getResellerPromoCodes((int) $inventoryId);

        if (isset($resp['httpCode']) && (int) $resp['httpCode'] === 403) {
            $result['available'] = false;
            $result['message'] = 'Reseller promo codes are not available for this account.';
            return $result;
        }

        $rows = rs_resellerPromoRows($resp);

        // Exact match on the guessed id.
        foreach ($rows as $row) {
            if ((int) $row['configurationId'] === (int) $inventoryId) {
                rs_setProductConfigurationId($whmcsProductId, (int) $inventoryId);
                $result['promoCode'] = $row['promoCode'];
                $result['salePrice'] = $row['salePrice'];
                $result['regularPrice'] = $row['regularPrice'];
                $result['configurationId'] = (int) $inventoryId;
                return $result;
            }
        }

        // Single row returned (server-side filtered) -> trust and learn it.
        if (count($rows) === 1) {
            $row = $rows[0];
            rs_setProductConfigurationId($whmcsProductId, (int) $row['configurationId']);
            $result['promoCode'] = $row['promoCode'];
            $result['salePrice'] = $row['salePrice'];
            $result['regularPrice'] = $row['regularPrice'];
            $result['configurationId'] = (int) $row['configurationId'];
            return $result;
        }

        if (count($rows) > 1) {
            $result['needsSelection'] = true;
            $result['message'] = 'Multiple reseller configurations found; select the matching one.';
        } else {
            $result['message'] = 'No reseller promo found for this product; the order will use regular pricing.';
        }
        return $result;
    }
    catch (Exception $e) {
        logActivity("ReliableSite: Error in rs_resolveResellerPromo {$e->getMessage()}");
        $result['available'] = false;
        $result['message'] = 'Could not load reseller promo codes.';
        return $result;
    }
}

/**
 * Derive a ReliableSite customer username from a WHMCS client. Uses the email
 * local-part (alphanumeric only) plus the client id for uniqueness, padded to
 * the 5-character minimum the customer API expects.
 */
function rs_deriveResellerUsername($email, $clientId)
{
    $local = strtolower(explode('@', (string) $email)[0]);
    $base = preg_replace('/[^a-z0-9]/', '', $local);
    if (strlen($base) < 3) {
        $base = 'user';
    }
    $username = $base . (int) $clientId;
    if (strlen($username) < 5) {
        $username = str_pad($username, 5, '0');
    }
    return $username;
}

/**
 * Look up an existing ReliableSite reseller customer by email address.
 *
 * @return array|null ['userId','userName'] or null when not found
 */
function rs_findResellerCustomerByEmail($api, $email)
{
    $resp = $api->getCustomers(1, $email, 'EmailAddress');
    if (!empty($resp['success']) && isset($resp['data']) && is_array($resp['data'])) {
        foreach ($resp['data'] as $cust) {
            if (isset($cust['userId'])) {
                return [
                    'userId' => $cust['userId'],
                    'userName' => isset($cust['userName']) ? $cust['userName'] : '',
                ];
            }
        }
    }
    return null;
}

/**
 * Ensure a ReliableSite reseller customer exists for a WHMCS client and is
 * mapped locally, creating the customer automatically when needed. Resolves the
 * "exists remotely but unmapped locally" case by matching on email first.
 *
 * @return array ['success'=>bool, 'rsUserId'=>int|null, 'rsUserName'=>string|null, 'errors'=>[]]
 */
function rs_ensureResellerCustomer($clientId)
{
    $result = ['success' => false, 'rsUserId' => null, 'rsUserName' => null, 'errors' => []];

    try {
        $clientId = (int) $clientId;
        if ($clientId <= 0) {
            $result['errors'][] = 'Invalid client.';
            return $result;
        }

        // Already mapped locally?
        $existing = Capsule::table('mod_reliablesite_customers')
            ->where('clientId', $clientId)
            ->first(['rsUserId', 'rsUserName']);
        if ($existing) {
            $result['success'] = true;
            $result['rsUserId'] = $existing->rsUserId;
            $result['rsUserName'] = $existing->rsUserName;
            return $result;
        }

        $client = Capsule::table('tblclients')->where('id', $clientId)->first(['email']);
        if (!$client || empty($client->email)) {
            $result['errors'][] = 'Could not load the WHMCS client email to create a ReliableSite customer.';
            return $result;
        }

        $api = rs_getAPIObj();

        // 1. Reuse a ReliableSite customer that already exists for this email.
        $rsUser = rs_findResellerCustomerByEmail($api, $client->email);

        // 2. Otherwise create one.
        if (!$rsUser) {
            $username = rs_deriveResellerUsername($client->email, $clientId);
            $password = bin2hex(random_bytes(8));
            $addResp = $api->addCustomer($username, $client->email, $password);

            if (!empty($addResp['success']) && $addResp['success'] === true) {
                // Resolve the id of the freshly created customer.
                $rsUser = rs_findResellerCustomerByEmail($api, $client->email);
                if (!$rsUser) {
                    // Created but could not resolve the id; fall back to the username.
                    $rsUser = ['userId' => 0, 'userName' => $username];
                }
            } else {
                // Creation failed — it may already exist remotely; try once more.
                $rsUser = rs_findResellerCustomerByEmail($api, $client->email);
                if (!$rsUser) {
                    $result['errors'] = !empty($addResp['errors']) ? $addResp['errors'] : ['Failed to create the ReliableSite customer.'];
                    return $result;
                }
            }
        }

        // 3. Persist the WHMCS client -> ReliableSite customer mapping.
        Capsule::connection()->table('mod_reliablesite_customers')->insert([
            'clientId' => $clientId,
            'rsUserId' => (int) $rsUser['userId'],
            'rsUserName' => $rsUser['userName'],
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $result['success'] = true;
        $result['rsUserId'] = (int) $rsUser['userId'];
        $result['rsUserName'] = $rsUser['userName'];
        return $result;
    }
    catch (Exception $e) {
        logActivity("ReliableSite: Error in rs_ensureResellerCustomer {$e->getMessage()}");
        $result['errors'][] = 'An unexpected error occurred while creating the ReliableSite customer.';
        return $result;
    }
}

/**
 * Render a module Smarty template to a string.
 *
 * Used to return tab fragments for AJAX requests without the surrounding
 * WHMCS client-area chrome.
 *
 * @param string $templateFile Template name without the .tpl extension
 * @param array  $vars         Variables assigned to the template
 *
 * @return string Rendered HTML
 */
function rspanel_renderTemplate($templateFile, array $vars = array())
{
    $templateDir = __DIR__ . '/../templates';
    $compileDir = (defined('ROOTDIR') ? ROOTDIR : __DIR__ . '/../../../..') . '/templates_c';

    $smarty = new Smarty();
    $smarty->setTemplateDir($templateDir);
    $smarty->setCompileDir($compileDir);
    $smarty->assign($vars);

    return $smarty->fetch($templateFile . '.tpl');
}

function rs_getAPIToken(){
    try{

        $return = [
            'success' => true,
            'apiToken' => '',
            'errors' => []
        ];

        $apiData = Capsule::table('tbladdonmodules')
            ->where('module', '=', 'rspanel')
            ->whereIn('setting',['apiKey', 'apiToken', 'apiTokenValidity'])
            ->get(['setting','value']);

        $apiKey = '';
        $apiToken = '';
        $apiTokenExpiry = '';

        foreach($apiData as $data){
            if($data->setting == 'apiKey'){
                $apiKey = $data->value;
            }
            else if($data->setting == 'apiToken'){
                $apiToken = $data->value;
            }
            else if($data->setting == 'apiTokenValidity'){
                $apiTokenExpiry = $data->value;
            }
        }

        $gmtTimeStamp = strtotime(gmdate("Y-m-d\TH:i:s\Z")); /*Get UTC/GMT time*/

        if($apiTokenExpiry < $gmtTimeStamp){

            $url = 'https://dedicated-servers.reliablesite.dev/v2/Login/Token?ApiKey='.$apiKey;
            // Never write the API key to the module log.
            $logUrl = 'https://dedicated-servers.reliablesite.dev/v2/Login/Token?ApiKey=***';
            if(function_exists('curl_version')){
                $ch = curl_init($url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Length: 0'));
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

                //Execute the cURL request.
                $curlResponse = curl_exec($ch);

                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

                $response = json_decode($curlResponse, true);


                if(curl_error($ch)){
                    $error = "Error in curl calling: ".curl_error($ch);
                    $return['success'] = false;
                    $return['errors'][] = $error;

                    logActivity("ReliableSite: Error in get API Token {$error}");
                    logModuleCall(
                        'ReliableSite',
                        $logUrl,
                        null,
                        $response
                    );
                }
                else if(is_array($response)){

                    if($response['status'] == 1){

                        $apiToken = $response['message'];
                        $apiTokenExpiry = strtotime($response['tokenExpirationTimestamp']);

                        Capsule::table('tbladdonmodules')
                            ->where('module', 'rspanel')
                            ->where('setting', 'apiToken')
                            ->update(['value' => $apiToken]);

                        Capsule::table('tbladdonmodules')
                            ->where('module', 'rspanel')
                            ->where('setting', 'apiTokenValidity')
                            ->update(['value' => $apiTokenExpiry]);
                    }
                    else if($response['status'] == 400){

                        $return['success'] = false;
                        $return['errors'][] = "Invalid API Key";

                        logActivity("ReliableSite: Error in get API Token: Invalid API Key");
                        logModuleCall(
                            'ReliableSite',
                            $logUrl,
                            null,
                            $response
                        );
                    }
                    else{

                        $return['success'] = false;
                        $return['errors'][] = $response['message'];

                        logActivity("ReliableSite: Error in get API Token {$response['message']}");
                        logModuleCall(
                            'ReliableSite',
                            $logUrl,
                            null,
                            $response
                        );
                    }

                }
                else{
                    logActivity("ReliableSite: Error in get API Token: can not parse curl response:".var_export($curlResponse, true));
                    logModuleCall(
                        'ReliableSite',
                        $logUrl,
                        null,
                        var_export($curlResponse, true)
                    );

                    $return['success'] = false;
                    $return['errors'][] = 'Can not parse curl response';
                }

            }
            else{
                $return['success'] = false;
                $return['errors'][] = 'Curl extension is not enabled';

                logActivity("ReliableSite: Curl extension is not enabled.");
                logModuleCall(
                    'ReliableSite',
                    $logUrl,
                    null,
                    'Curl extension is not enabled.'
                );
            }

        }

        $return['apiToken'] = $apiToken;

        return $return;
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in {$e->getMessage()} ");
    }
}

function CidrToIpRange($ipv4, $gateway) {
    $ips = [];
    $cidr = explode('/', $ipv4);

    if(count($cidr) == 2){
        $prefix = $cidr[1];

        $ip_count = 1 << (32 - $prefix);

        $startRange = long2ip((ip2long($cidr[0])) & ((-1 << (32 - (int)$prefix))));
        $endRange = long2ip((ip2long($cidr[0])) + pow(2, (32 - (int)$prefix)) - 1);

        $longStartRange = ip2long($startRange);
        $longEndRange = ip2long($endRange);

        $start = ip2long($gateway);

        for ($i = 1; $i < $ip_count; $i++) {
            $longIp = $start + $i;
            $ip = long2ip($longIp);
            if($longIp > $longStartRange &&  $longIp < $longEndRange){
               $ips[] = $ip;
            }

        }
    }
    else{
        $ips[] = $ipv4;
    }

    return $ips;
}

/**
 * Resolve the list of usable IP addresses for an IP block, used by the reverse
 * DNS and DDoS single-IP pickers.
 *
 * The primary source is the API's rDNS GetIPs endpoint. Some IP blocks return
 * no IPs from that endpoint (observed for certain customer assignments such as
 * single-IP /32 blocks), which left the picker showing "No IPs available" with
 * no usable options. When the API yields nothing we fall back to deriving the
 * block's IPs locally from its CIDR description — the same expansion the admin
 * "Block IPs" page uses — including the single-host case CidrToIpRange skips.
 *
 * @param object $apiObj        reliableSiteAPI instance (from rs_getAPIObj)
 * @param int    $ipAddressId   The IP block id
 * @param array  $ipAddressList The server's ipAddressList (from getServerDetails)
 * @return array Flat list of IP address strings (may be empty)
 */
function rs_getBlockIps($apiObj, $ipAddressId, $ipAddressList = [])
{
    $ipAddressId = (int) $ipAddressId;
    if ($ipAddressId <= 0) {
        return [];
    }

    // 1. Primary source: the API GetIPs endpoint.
    $resp = $apiObj->getReverseDNSIPs($ipAddressId);
    if (!empty($resp['success']) && !empty($resp['data']) && is_array($resp['data'])) {
        return array_values($resp['data']);
    }

    // 2. Fallback: derive the block's usable IPs locally from its CIDR.
    foreach ($ipAddressList as $ipData) {
        if ((int) $ipData['ipAddressId'] !== $ipAddressId) {
            continue;
        }

        $cidr = isset($ipData['ipDescription']) ? trim($ipData['ipDescription']) : '';
        $gateway = isset($ipData['ipGateway']) ? trim($ipData['ipGateway']) : '';
        if ($cidr === '') {
            return [];
        }

        $ips = CidrToIpRange($cidr, $gateway);

        // CidrToIpRange yields nothing for a single-host block (e.g. /32),
        // so derive the host address directly in that case.
        if (empty($ips)) {
            $host = (strpos($cidr, '/') !== false) ? substr($cidr, 0, strpos($cidr, '/')) : $cidr;
            if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $ips = [$host];
            }
        }

        return $ips;
    }

    return [];
}

function rsgetTimeZoneList(){
    $timeZones = array(
        1 => [ "utc" => "UTC-12:00", "timezone" => "(UTC-12:00) International Date Line West"],
        2 => [ "utc" => "UTC-11:00", "timezone" => "(UTC-11:00) Coordinated Universal Time-11"],
        3 => [ "utc" => "UTC-10:00", "timezone" => "(UTC-10:00) Aleutian Islands"],
        4 => [ "utc" => "UTC-10:00", "timezone" => "(UTC-10:00) Hawaii"],
        5 => [ "utc" => "UTC-09:30", "timezone" => "(UTC-09:30) Marquesas Islands"],
        6 => [ "utc" => "UTC-09:00", "timezone" => "(UTC-09:00) Alaska"],
        7 => [ "utc" => "UTC-09:00", "timezone" => "(UTC-09:00) Coordinated Universal Time-09"],
        8 => [ "utc" => "UTC-08:00", "timezone" => "(UTC-08:00) Baja California"],
        9 => [ "utc" => "UTC-08:00", "timezone" => "(UTC-08:00) Coordinated Universal Time-08"],
        10 => [ "utc" => "UTC-08:00", "timezone" => "(UTC-08:00) Pacific Time (US & Canada)"],
        11 => [ "utc" => "UTC-07:00", "timezone" => "(UTC-07:00) Arizona"],
        12 => [ "utc" => "UTC-07:00", "timezone" => "(UTC-07:00) Chihuahua, La Paz, Mazatlan"],
        13 => [ "utc" => "UTC-07:00", "timezone" => "(UTC-07:00) Mountain Time (US & Canada)"],
        14 => [ "utc" => "UTC-06:00", "timezone" => "(UTC-06:00) Central America"],
        15 => [ "utc" => "UTC-06:00", "timezone" => "(UTC-06:00) Central Time (US & Canada)"],
        16 => [ "utc" => "UTC-06:00", "timezone" => "(UTC-06:00) Easter Island"],
        17 => [ "utc" => "UTC-06:00", "timezone" => "(UTC-06:00) Guadalajara, Mexico City, Monterrey"],
        18 => [ "utc" => "UTC-06:00", "timezone" => "(UTC-06:00) Saskatchewan"],
        19 => [ "utc" => "UTC-05:00", "timezone" => "(UTC-05:00) Bogota, Lima, Quito, Rio Branco"],
        20 => [ "utc" => "UTC-05:00", "timezone" => "(UTC-05:00) Chetumal"],
        21 => [ "utc" => "UTC-05:00", "timezone" => "(UTC-05:00) Eastern Time (US & Canada)"],
        22 => [ "utc" => "UTC-05:00", "timezone" => "(UTC-05:00) Haiti"],
        23 => [ "utc" => "UTC-05:00", "timezone" => "(UTC-05:00) Havana"],
        24 => [ "utc" => "UTC-05:00", "timezone" => "(UTC-05:00) Indiana (East)"],
        25 => [ "utc" => "UTC-05:00", "timezone" => "(UTC-05:00) Turks and Caicos"],
        26 => [ "utc" => "UTC-04:00", "timezone" => "(UTC-04:00) Asuncion"],
        27 => [ "utc" => "UTC-04:00", "timezone" => "(UTC-04:00) Atlantic Time (Canada)"],
        28 => [ "utc" => "UTC-04:00", "timezone" => "(UTC-04:00) Caracas"],
        29 => [ "utc" => "UTC-04:00", "timezone" => "(UTC-04:00) Cuiaba"],
        30 => [ "utc" => "UTC-04:00", "timezone" => "(UTC-04:00) Georgetown, La Paz, Manaus, San Juan"],
        31 => [ "utc" => "UTC-04:00", "timezone" => "(UTC-04:00) Santiago"],
        32 => [ "utc" => "UTC-03:30", "timezone" => "(UTC-03:30) Newfoundland"],
        33 => [ "utc" => "UTC-03:00", "timezone" => "(UTC-03:00) Araguaina"],
        34 => [ "utc" => "UTC-03:00", "timezone" => "(UTC-03:00) Brasilia"],
        35 => [ "utc" => "UTC-03:00", "timezone" => "(UTC-03:00) Cayenne, Fortaleza"],
        36 => [ "utc" => "UTC-03:00", "timezone" => "(UTC-03:00) City of Buenos Aires"],
        37 => [ "utc" => "UTC-03:00", "timezone" => "(UTC-03:00) Greenland"],
        38 => [ "utc" => "UTC-03:00", "timezone" => "(UTC-03:00) Montevideo"],
        39 => [ "utc" => "UTC-03:00", "timezone" => "(UTC-03:00) Punta Arenas"],
        40 => [ "utc" => "UTC-03:00", "timezone" => "(UTC-03:00) Saint Pierre and Miquelon"],
        41 => [ "utc" => "UTC-03:00", "timezone" => "(UTC-03:00) Salvador"],
        42 => [ "utc" => "UTC-02:00", "timezone" => "(UTC-02:00) Coordinated Universal Time-02"],
        43 => [ "utc" => "UTC-02:00", "timezone" => "(UTC-02:00) Mid-Atlantic - Old"],
        44 => [ "utc" => "UTC-01:00", "timezone" => "(UTC-01:00) Azores"],
        45 => [ "utc" => "UTC-01:00", "timezone" => "(UTC-01:00) Cabo Verde Is."],
        46 => [ "utc" => "UTC", "timezone" => "(UTC) Coordinated Universal Time"],
        47 => [ "utc" => "UTC+00:00", "timezone" => "(UTC+00:00) Dublin, Edinburgh, Lisbon, London"],
        48 => [ "utc" => "UTC+00:00", "timezone" => "(UTC+00:00) Monrovia, Reykjavik"],
        49 => [ "utc" => "UTC+00:00", "timezone" => "(UTC+00:00) Sao Tome"],
        50 => [ "utc" => "UTC+01:00", "timezone" => "(UTC+01:00) Amsterdam, Berlin, Bern, Rome, Stockholm, Vienna"],
        51 => [ "utc" => "UTC+01:00", "timezone" => "(UTC+01:00) Belgrade, Bratislava, Budapest, Ljubljana, Prague"],
        52 => [ "utc" => "UTC+01:00", "timezone" => "(UTC+01:00) Brussels, Copenhagen, Madrid, Paris"],
        53 => [ "utc" => "UTC+01:00", "timezone" => "(UTC+01:00) Casablanca"],
        54 => [ "utc" => "UTC+01:00", "timezone" => "(UTC+01:00) Sarajevo, Skopje, Warsaw, Zagreb"],
        55 => [ "utc" => "UTC+01:00", "timezone" => "(UTC+01:00) West Central Africa"],
        56 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Amman"],
        57 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Athens, Bucharest"],
        58 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Beirut"],
        59 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Cairo"],
        60 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Chisinau"],
        61 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Damascus"],
        62 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Gaza, Hebron"],
        63 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Harare, Pretoria"],
        64 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Helsinki, Kyiv, Riga, Sofia, Tallinn, Vilnius"],
        65 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Jerusalem"],
        66 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Kaliningrad"],
        67 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Khartoum"],
        68 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Tripoli"],
        69 => [ "utc" => "UTC+02:00", "timezone" => "(UTC+02:00) Windhoek"],
        70 => [ "utc" => "UTC+03:00", "timezone" => "(UTC+03:00) Baghdad"],
        71 => [ "utc" => "UTC+03:00", "timezone" => "(UTC+03:00) Istanbul"],
        72 => [ "utc" => "UTC+03:00", "timezone" => "(UTC+03:00) Kuwait, Riyadh"],
        73 => [ "utc" => "UTC+03:00", "timezone" => "(UTC+03:00) Minsk"],
        74 => [ "utc" => "UTC+03:00", "timezone" => "(UTC+03:00) Moscow, St. Petersburg"],
        75 => [ "utc" => "UTC+03:00", "timezone" => "(UTC+03:00) Nairobi"],
        76 => [ "utc" => "UTC+03:30", "timezone" => "(UTC+03:30) Tehran"],
        77 => [ "utc" => "UTC+04:00", "timezone" => "(UTC+04:00) Abu Dhabi, Muscat"],
        78 => [ "utc" => "UTC+04:00", "timezone" => "(UTC+04:00) Astrakhan, Ulyanovsk"],
        79 => [ "utc" => "UTC+04:00", "timezone" => "(UTC+04:00) Baku"],
        80 => [ "utc" => "UTC+04:00", "timezone" => "(UTC+04:00) Izhevsk, Samara"],
        81 => [ "utc" => "UTC+04:00", "timezone" => "(UTC+04:00) Port Louis"],
        82 => [ "utc" => "UTC+04:00", "timezone" => "(UTC+04:00) Saratov"],
        83 => [ "utc" => "UTC+04:00", "timezone" => "(UTC+04:00) Tbilisi"],
        84 => [ "utc" => "UTC+04:00", "timezone" => "(UTC+04:00) Volgograd"],
        85 => [ "utc" => "UTC+04:00", "timezone" => "(UTC+04:00) Yerevan"],
        86 => [ "utc" => "UTC+04:30", "timezone" => "(UTC+04:30) Kabul"],
        87 => [ "utc" => "UTC+05:00", "timezone" => "(UTC+05:00) Ashgabat, Tashkent"],
        88 => [ "utc" => "UTC+05:00", "timezone" => "(UTC+05:00) Ekaterinburg"],
        89 => [ "utc" => "UTC+05:00", "timezone" => "(UTC+05:00) Islamabad, Karachi"],
        90 => [ "utc" => "UTC+05:00", "timezone" => "(UTC+05:00) Qyzylorda"],
        91 => [ "utc" => "UTC+05:30", "timezone" => "(UTC+05:30) Chennai, Kolkata, Mumbai, New Delhi"],
        92 => [ "utc" => "UTC+05:30", "timezone" => "(UTC+05:30) Sri Jayawardenepura"],
        93 => [ "utc" => "UTC+05:45", "timezone" => "(UTC+05:45) Kathmandu"],
        94 => [ "utc" => "UTC+06:00", "timezone" => "(UTC+06:00) Astana"],
        95 => [ "utc" => "UTC+06:00", "timezone" => "(UTC+06:00) Dhaka"],
        96 => [ "utc" => "UTC+06:00", "timezone" => "(UTC+06:00) Omsk"],
        97 => [ "utc" => "UTC+06:30", "timezone" => "(UTC+06:30) Yangon (Rangoon)"],
        98 => [ "utc" => "UTC+07:00", "timezone" => "(UTC+07:00) Bangkok, Hanoi, Jakarta"],
        99 => [ "utc" => "UTC+07:00", "timezone" => "(UTC+07:00) Barnaul, Gorno-Altaysk"],
        100 => [ "utc" => "UTC+07:00", "timezone" => "(UTC+07:00) Hovd"],
        101 => [ "utc" => "UTC+07:00", "timezone" => "(UTC+07:00) Krasnoyarsk"],
        102 => [ "utc" => "UTC+07:00", "timezone" => "(UTC+07:00) Novosibirsk"],
        103 => [ "utc" => "UTC+07:00", "timezone" => "(UTC+07:00) Tomsk"],
        104 => [ "utc" => "UTC+08:00", "timezone" => "(UTC+08:00) Beijing, Chongqing, Hong Kong, Urumqi"],
        105 => [ "utc" => "UTC+08:00", "timezone" => "(UTC+08:00) Irkutsk"],
        106 => [ "utc" => "UTC+08:00", "timezone" => "(UTC+08:00) Kuala Lumpur, Singapore"],
        107 => [ "utc" => "UTC+08:00", "timezone" => "(UTC+08:00) Perth"],
        108 => [ "utc" => "UTC+08:00", "timezone" => "(UTC+08:00) Taipei"],
        109 => [ "utc" => "UTC+08:00", "timezone" => "(UTC+08:00) Ulaanbaatar"],
        110 => [ "utc" => "UTC+08:45", "timezone" => "(UTC+08:45) Eucla"],
        111 => [ "utc" => "UTC+09:00", "timezone" => "(UTC+09:00) Chita"],
        112 => [ "utc" => "UTC+09:00", "timezone" => "(UTC+09:00) Osaka, Sapporo, Tokyo"],
        113 => [ "utc" => "UTC+09:00", "timezone" => "(UTC+09:00) Pyongyang"],
        114 => [ "utc" => "UTC+09:00", "timezone" => "(UTC+09:00) Seoul"],
        115 => [ "utc" => "UTC+09:00", "timezone" => "(UTC+09:00) Yakutsk"],
        116 => [ "utc" => "UTC+09:30", "timezone" => "(UTC+09:30) Adelaide"],
        117 => [ "utc" => "UTC+09:30", "timezone" => "(UTC+09:30) Darwin"],
        118 => [ "utc" => "UTC+10:00", "timezone" => "(UTC+10:00) Brisbane"],
        119 => [ "utc" => "UTC+10:00", "timezone" => "(UTC+10:00) Canberra, Melbourne, Sydney"],
        120 => [ "utc" => "UTC+10:00", "timezone" => "(UTC+10:00) Guam, Port Moresby"],
        121 => [ "utc" => "UTC+10:00", "timezone" => "(UTC+10:00) Hobart"],
        122 => [ "utc" => "UTC+10:00", "timezone" => "(UTC+10:00) Vladivostok"],
        123 => [ "utc" => "UTC+10:30", "timezone" => "(UTC+10:30) Lord Howe Island"],
        124 => [ "utc" => "UTC+11:00", "timezone" => "(UTC+11:00) Bougainville Island"],
        125 => [ "utc" => "UTC+11:00", "timezone" => "(UTC+11:00) Chokurdakh"],
        126 => [ "utc" => "UTC+11:00", "timezone" => "(UTC+11:00) Magadan"],
        127 => [ "utc" => "UTC+11:00", "timezone" => "(UTC+11:00) Norfolk Island"],
        128 => [ "utc" => "UTC+11:00", "timezone" => "(UTC+11:00) Sakhalin"],
        129 => [ "utc" => "UTC+11:00", "timezone" => "(UTC+11:00) Solomon Is., New Caledonia"],
        130 => [ "utc" => "UTC+12:00", "timezone" => "(UTC+12:00) Anadyr, Petropavlovsk-Kamchatsky"],
        131 => [ "utc" => "UTC+12:00", "timezone" => "(UTC+12:00) Auckland, Wellington"],
        132 => [ "utc" => "UTC+12:00", "timezone" => "(UTC+12:00) Coordinated Universal Time+12"],
        133 => [ "utc" => "UTC+12:00", "timezone" => "(UTC+12:00) Fiji"],
        134 => [ "utc" => "UTC+12:00", "timezone" => "(UTC+12:00) Petropavlovsk-Kamchatsky - Old"],
        135 => [ "utc" => "UTC+12:45", "timezone" => "(UTC+12:45) Chatham Islands"],
        136 => [ "utc" => "UTC+13:00", "timezone" => "(UTC+13:00) Coordinated Universal Time+13"],
        137 => [ "utc" => "UTC+13:00", "timezone" => "(UTC+13:00) Nuku'alofa"],
        138 => [ "utc" => "UTC+13:00", "timezone" => "(UTC+13:00) Samoa"],
        139 => [ "utc" => "UTC+14:00", "timezone" => "(UTC+14:00) Kiritimati Island"]
    );

    return $timeZones;
}

function rsSaveSettings($key, $value){

    Capsule::connection()->table('mod_reliablesite_settings')->updateOrInsert(
        array(
            'key' => $key,
        ),
        array(
            'value' => $value,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ),

    );

}

function rsGetSettings($key){
    $value = '';
    $record = Capsule::table("mod_reliablesite_settings")
        ->select('value')
        ->where('key',$key)
        ->first();
    if($record){
        $value = $record->value;
    }

    return $value;

}

/**
 * Acquire a sync lock using the database. Returns true on success.
 * Throws an exception if another sync is already running (unless it's stale).
 *
 * Stale locks older than 30 minutes are automatically cleared so a crashed
 * process doesn't permanently block future syncs.
 */
function rs_acquire_sync_lock() {
    $lockKey = 'sync_lock';
    $maxAge = 30 * 60; // 30 minutes — stale if not released by then

    $existing = Capsule::table('mod_reliablesite_settings')
        ->where('key', $lockKey)
        ->first();

    if ($existing) {
        $pid = json_decode($existing->value, true);
        $lockedAt = isset($pid['locked_at']) ? (int)$pid['locked_at'] : 0;

        // Clear stale locks from crashed/abandoned processes
        if (time() - $lockedAt > $maxAge) {
            Capsule::table('mod_reliablesite_settings')
                ->where('key', $lockKey)
                ->delete();
        } else {
            throw new Exception('Another sync is already in progress. Please wait for it to finish.');
        }
    }

    rsSaveSettings($lockKey, json_encode([
        'pid' => getmypid(),
        'locked_at' => time(),
    ]));

    return true;
}

/**
 * Release the sync lock.
 * Safe to call even if no lock exists or if it was already cleared.
 */
function rs_release_sync_lock() {
    $lockKey = 'sync_lock';
    Capsule::table('mod_reliablesite_settings')
        ->where('key', $lockKey)
        ->delete();
}

/**
 * Ensure the ReliableSite Sync Report email template exists.
 * Idempotent — safe to call on every sync. Protects against the template
 * being missing for installs that were activated before the template code
 * landed, or if an admin manually deleted it.
 */
function rs_ensure_sync_report_template() {
    $exists = Capsule::table('tblemailtemplates')
        ->where('name', 'ReliableSite Sync Report')
        ->exists();
    if ($exists) {
        return;
    }
    Capsule::table('tblemailtemplates')->insert([
        'type' => 'admin',
        'name' => 'ReliableSite Sync Report',
        'subject' => 'ReliableSite Inventory Sync Report',
        'message' => '<p>Hello,</p>
<p>The scheduled ReliableSite product inventory sync has completed. See the full log below:</p>
<pre>{$sync_log}</pre>
<p>— ReliableSite Reseller Module</p>',
        'disabled' => 0,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
}

/**
 * Send the inventory sync report.
 *
 * Recipient is controlled by the `import_sync_admin_id` setting:
 *   - a specific admin id  → the report template is sent to that admin only;
 *   - 0 / "All administrators" → broadcast via WHMCS's Administrator mailer,
 *     which emails every admin user with System Emails enabled.
 *
 * For backwards compatibility, installs configured before the admin dropdown
 * (which stored a free-text address in `import_sync_email_to`) keep delivering
 * to that address until the new setting is saved.
 */
function rs_send_sync_report($template, $variables) {
    $message = $variables['sync_log'] ?? '';

    rs_ensure_sync_report_template();

    $adminIdRaw = rsGetSettings('import_sync_admin_id');
    $adminId = (int) $adminIdRaw;

    // A specific admin was chosen — send the report template to that admin only.
    if ($adminId > 0) {
        $admin = Capsule::table('tbladmins')->where('id', $adminId)->first();
        if ($admin && filter_var($admin->email, FILTER_VALIDATE_EMAIL)) {
            $rendered = rs_render_sync_report_template($message);
            $adminName = trim(($admin->firstname ?? '') . ' ' . ($admin->lastname ?? ''));
            rs_send_report_email($admin->email, $adminName, $rendered['subject'], $rendered['body']);
            return;
        }
        // Chosen admin missing/invalid — fall through to broadcasting to all admins.
    }
    // Backwards compatibility: honor a legacy free-text recipient when the new
    // setting has never been saved (raw value is empty string / null).
    elseif ($adminIdRaw === '' || $adminIdRaw === null) {
        $legacyEmail = trim((string) rsGetSettings('import_sync_email_to'));
        if ($legacyEmail !== '' && filter_var($legacyEmail, FILTER_VALIDATE_EMAIL)) {
            $rendered = rs_render_sync_report_template($message);
            rs_send_report_email($legacyEmail, '', $rendered['subject'], $rendered['body']);
            return;
        }
    }

    // All administrators — broadcast via the Administrator mailer (honors SMTP).
    if (class_exists('\WHMCS\Mail\Administrator')) {
        try {
            $mail = \WHMCS\Mail\Administrator::factory($template, [
                'sync_log' => $message,
            ]);
            $mail->send();
            return;
        } catch (\Throwable $e) {
            // Fall through to fallback
        }
    }

    localAPI('SendAdminEmail', [
        'customsubject' => 'ReliableSite Inventory Sync Report',
        'custommessage' => nl2br($message),
    ]);
}

/**
 * Render the stored "ReliableSite Sync Report" email template, substituting the
 * {$sync_log} merge field. Falls back to a built-in body if the template row is
 * missing or empty.
 *
 * @param string $log Sync log text
 * @return array{subject:string, body:string}
 */
function rs_render_sync_report_template($log) {
    $subject = 'ReliableSite Inventory Sync Report';
    $logHtml = '<pre>' . htmlspecialchars((string) $log, ENT_QUOTES) . '</pre>';

    $tpl = Capsule::table('tblemailtemplates')
        ->where('name', 'ReliableSite Sync Report')
        ->first(['subject', 'message']);

    if ($tpl && trim((string) $tpl->message) !== '') {
        if (trim((string) $tpl->subject) !== '') {
            $subject = $tpl->subject;
        }
        // The template wraps the log in <pre>{$sync_log}</pre>; replace just the
        // merge field with the escaped log so the template markup is preserved.
        $body = str_replace('{$sync_log}', htmlspecialchars((string) $log, ENT_QUOTES), $tpl->message);
    } else {
        $body = '<p>Hello,</p>'
            . '<p>The ReliableSite product inventory sync has completed. See the full log below:</p>'
            . $logHtml
            . '<p>— ReliableSite Reseller Module</p>';
    }

    return ['subject' => $subject, 'body' => $body];
}

/**
 * Send an HTML email to a single address using WHMCS's mailer when available
 * (so the system SMTP config is honored), falling back to PHP mail(). Mail
 * method names differ across WHMCS versions, so methods are probed and any
 * failure is caught (\Throwable — a missing method raises an Error) so the
 * sync can never be broken by a mail problem.
 */
function rs_send_report_email($to, $name, $subject, $body) {
    if (rs_send_via_whmcs_mailer($to, $name, $subject, $body)) {
        return;
    }

    // Fallback — hand off to the server MTA directly.
    rs_mail_fallback($to, $subject, $body);
}

/**
 * Attempt to send via WHMCS's mailer so the system SMTP config is honored.
 *
 * WHMCS\Mail\Message is a value object that does not send itself on current
 * versions — it is dispatched by the \WHMCS\Mailer service. Older builds let
 * the message send itself. Both the message API and the mailer differ across
 * versions, so everything is probed with class_exists()/method_exists() and the
 * function returns false (without logging) when the API simply isn't available,
 * so the caller can fall back quietly. Only a genuine send exception is logged.
 *
 * @return bool True if the message was handed to WHMCS for delivery.
 */
function rs_send_via_whmcs_mailer($to, $name, $subject, $body) {
    if (!class_exists('\WHMCS\Mail\Message')) {
        return false;
    }

    $displayName = ($name !== '' && $name !== null) ? $name : $to;

    try {
        $message = new \WHMCS\Mail\Message();

        // Recipient — method name varies across versions.
        if (method_exists($message, 'setTo')) {
            $message->setTo([$to => $displayName]);
        } elseif (method_exists($message, 'addRecipient')) {
            $message->addRecipient('to', $to, $displayName);
        } else {
            return false;
        }

        if (method_exists($message, 'setSubject')) {
            $message->setSubject($subject);
        }

        if (method_exists($message, 'setBodyHtml')) {
            $message->setBodyHtml($body);
        } elseif (method_exists($message, 'setBody')) {
            $message->setBody($body);
        }

        // Dispatch via the mailer service (current versions)...
        if (class_exists('\WHMCS\Mailer')) {
            $mailer = new \WHMCS\Mailer();
            $mailer->send($message);
            return true;
        }

        // ...or let the message send itself (older versions).
        if (method_exists($message, 'send')) {
            $message->send();
            return true;
        }

        // No dispatcher available on this version — fall back quietly.
        return false;
    } catch (\Throwable $e) {
        logActivity('ReliableSite: Sync report via WHMCS mailer failed (' . $e->getMessage() . '). Falling back to mail().');
        return false;
    }
}

/**
 * Last-resort HTML email via the server MTA. Adds a From header from the WHMCS
 * system email address for deliverability when available.
 */
function rs_mail_fallback($to, $subject, $body) {
    $headers = "MIME-Version: 1.0\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n";

    try {
        $from = Capsule::table('tblconfiguration')->where('setting', 'Email')->value('value');
        if ($from && filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $headers .= 'From: ' . $from . "\r\n";
        }
    } catch (\Throwable $e) {
        // Send without a From header rather than fail.
    }

    @mail($to, $subject, $body, $headers);
}

/**
 * Generate the top-level admin navigation tabs.
 */
function rs_adminNavTabs($modulelink, $currentAction)
{
    $tabs = [
        'index' => ['label' => 'Overview', 'icon' => 'fa-home'],
        'customers' => ['label' => 'Manage Users', 'icon' => 'fa-users'],
        'servers' => ['label' => 'Manage Servers', 'icon' => 'fa-server'],
        'pendingorders' => ['label' => 'Pending Orders', 'icon' => 'fa-shopping-cart'],
        'nullroutes' => ['label' => 'Null Routes', 'icon' => 'fa-ban'],
        'ddoshistory' => ['label' => 'DDoS History', 'icon' => 'fa-shield'],
        'products' => ['label' => 'Products / Settings', 'icon' => 'fa-cube'],
        'brianai' => ['label' => 'Brian AI', 'icon' => 'fa-magic'],
    ];

    $html = '<ul class="nav nav-tabs admin-tabs" style="margin-bottom:15px;">';
    foreach ($tabs as $action => $tab) {
        $active = ($currentAction === $action) ? ' class="active"' : '';
        $url = htmlspecialchars($modulelink . '&action=' . $action);
        $html .= '<li' . $active . '><a href="' . $url . '"><i class="fa ' . $tab['icon'] . '" style="margin-right:6px;"></i>' . $tab['label'] . '</a></li>';
    }
    $html .= '</ul>';

    return $html;
}

/**
 * Generate server-level sub-navigation tabs.
 */
function rs_adminServerNavTabs($modulelink, $rsServerId, $currentAction)
{
    $tabs = [
        'manageserver' => ['label' => 'Server Info', 'icon' => 'fa-info-circle'],
        'manageos' => ['label' => 'Install OS', 'icon' => 'fa-cogs'],
        'managekvm' => ['label' => 'KVM', 'icon' => 'fa-desktop'],
        'bwstats' => ['label' => 'Bandwidth', 'icon' => 'fa-area-chart'],
        'backupstorage' => ['label' => 'Backup Storage', 'icon' => 'fa-hdd-o'],
        'reversedns' => ['label' => 'Reverse DNS', 'icon' => 'fa-exchange'],
        'ddosprofile' => ['label' => 'DDoS Profile', 'icon' => 'fa-shield'],
    ];

    $html = '<ul class="nav nav-tabs admin-tabs" style="margin-bottom:15px;">';
    foreach ($tabs as $action => $tab) {
        $active = ($currentAction === $action) ? ' class="active"' : '';
        $url = htmlspecialchars($modulelink . '&action=' . $action . '&rsid=' . $rsServerId);
        $html .= '<li' . $active . '><a href="' . $url . '"><i class="fa ' . $tab['icon'] . '" style="margin-right:6px;"></i>' . $tab['label'] . '</a></li>';
    }
    $html .= '</ul>';

    return $html;
}

/**
 * Parse an IPv4 address or CIDR into [network_long, mask_bits].
 * Returns null on parse failure. Plain IPs are treated as /32.
 */
function rs_parseCidr($input)
{
    $input = trim((string)$input);
    if ($input === '') {
        return null;
    }
    if (strpos($input, '/') === false) {
        $ip = $input;
        $mask = 32;
    } else {
        list($ip, $mask) = explode('/', $input, 2);
        $mask = (int)$mask;
    }
    if ($mask < 0 || $mask > 32) {
        return null;
    }
    $ipLong = ip2long($ip);
    if ($ipLong === false) {
        return null;
    }
    return [$ipLong, $mask];
}

/**
 * Returns true if range $a is fully contained within range $b.
 * Both inputs may be a single IPv4 or a CIDR (/0–/32).
 */
function rs_cidrInCidr($a, $b)
{
    $pa = rs_parseCidr($a);
    $pb = rs_parseCidr($b);
    if ($pa === null || $pb === null) {
        return false;
    }
    list($aNet, $aMask) = $pa;
    list($bNet, $bMask) = $pb;
    if ($aMask < $bMask) {
        return false; // $a is larger than $b
    }
    if ($bMask === 0) {
        return true;
    }
    $maskLong = -1 << (32 - $bMask);
    return (($aNet & $maskLong) === ($bNet & $maskLong));
}

/**
 * Returns true if $ip (single IP or CIDR) is contained within any of the
 * server's IP blocks in $serverIpAddressList (from getServerDetails).
 */
function rs_ipBelongsToServer($ip, $serverIpAddressList)
{
    if (empty($ip) || empty($serverIpAddressList)) {
        return false;
    }
    foreach ($serverIpAddressList as $ipData) {
        $cidr = isset($ipData['ipDescription']) ? trim($ipData['ipDescription']) : '';
        if ($cidr === '') {
            continue;
        }
        if (rs_cidrInCidr($ip, $cidr)) {
            return true;
        }
    }
    return false;
}


/**
 * Per-session CSRF token for the reseller module.
 */
function rs_csrf_token()
{
    if (!isset($_SESSION) || !is_array($_SESSION)) {
        return '';
    }
    if (empty($_SESSION['rspanel_csrf'])) {
        $_SESSION['rspanel_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['rspanel_csrf'];
}

function rs_csrf_valid($token = null)
{
    $expected = isset($_SESSION['rspanel_csrf']) ? (string) $_SESSION['rspanel_csrf'] : '';
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? ($_REQUEST['csrf_token'] ?? '');
    }
    return $expected !== '' && is_string($token) && hash_equals($expected, $token);
}

function rs_csrf_fail_json()
{
    if (!headers_sent()) {
        http_response_code(403);
        header('Content-Type: application/json');
    }
    echo json_encode(['success' => false, 'errors' => ['Session verification failed. Reload the page and try again.']]);
    exit;
}

function rs_csrf_admin_script()
{
    $token = json_encode(rs_csrf_token());
    return '<script>(function(w,d){w.RS_CSRF=' . $token . ';var $=w.jQuery;if(!$){return;}'
        . '$.ajaxPrefilter(function(o,orig,jq){if((o.type||"").toUpperCase()!=="POST"||!w.RS_CSRF){return;}'
        . 'if(o.data instanceof FormData){o.data.append("csrf_token",w.RS_CSRF);}'
        . 'else if(typeof o.data==="string"){o.data+=(o.data?"&":"")+"csrf_token="+encodeURIComponent(w.RS_CSRF);}'
        . 'else {o.data=o.data||{};o.data.csrf_token=w.RS_CSRF;}});'
        . '$(d).on("submit","form",function(){var f=$(this);if(!f.find("input[name=csrf_token]").length){$("<input type=hidden name=csrf_token>").val(w.RS_CSRF).appendTo(f);}});'
        . '})(window,document);</script>';
}
