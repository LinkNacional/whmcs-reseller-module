<?php

class Inventory_API {

    private const BASE_URL = 'https://inventory-widget.reliablesite.net';

    // Inventory option groups that carry an Operating System selection (synced as an
    // order-flow config option). The feed assigns exactly one of these per product:
    // 577 is the legacy group, 651 and 655 (EFI) are the current ones.
    public const OS_GROUP_IDS = [577, 651, 655];

    // @deprecated Only ever matched the legacy group. Use OS_GROUP_IDS.
    public const OS_GROUP_ID = 577;

    // Fallback group assignments, used only for feed entries that carry no option_group_ids.
    // The feed's own per-product assignment takes precedence — see getGroupsForProfile().
    private const UNIVERSAL_GROUPS = [577, 578, 579, 580, 618, 642, 643, 645, 654];
    private const HARDWARE_GROUPS  = [576, 621, 626, 627, 631, 632, 649, 652];

    private const PROFILE_GROUPS = [
        'efi'      => [565, 622, 653, 655],
        'standard' => [565, 622, 653, 651],
        'storage'  => [647],
    ];

    /**
     * Fetch products from the JSON API. Returns null if data unchanged (hash match).
     *
     * @param bool $forceRefresh Skip hash comparison
     * @return array|null Array of product objects, or null if unchanged
     * @throws Exception
     */
    public static function fetchProducts($forceRefresh = false) {
        $manifest = self::httpGetJson(self::BASE_URL . '/full-latest.json');
        $hash = $manifest['latest_hash'] ?? null;

        if (!$hash) {
            throw new \Exception('Invalid products manifest: missing latest_hash');
        }

        if (!$forceRefresh) {
            $storedHash = rsGetSettings('import_products_hash');
            if ($storedHash === $hash) {
                return null;
            }
        }

        $products = self::httpGetJson(self::BASE_URL . '/full-' . $hash . '.json');

        if (!is_array($products)) {
            throw new \Exception('Invalid products data: expected array');
        }

        rsSaveSettings('import_products_hash', $hash);

        return $products;
    }

    /**
     * Fetch option groups from the JSON API. Returns null if data unchanged (hash match).
     *
     * @param bool $forceRefresh Skip hash comparison
     * @return array|null Associative array keyed by group_id, or null if unchanged
     * @throws Exception
     */
    public static function fetchOptions($forceRefresh = false) {
        $manifest = self::httpGetJson(self::BASE_URL . '/full-options-latest.json');
        $hash = $manifest['latest_hash'] ?? null;

        if (!$hash) {
            throw new \Exception('Invalid options manifest: missing latest_hash');
        }

        if (!$forceRefresh) {
            $storedHash = rsGetSettings('import_options_hash');
            if ($storedHash === $hash) {
                return null;
            }
        }

        $options = self::httpGetJson(self::BASE_URL . '/full-options-' . $hash . '.json');

        if (!is_array($options)) {
            throw new \Exception('Invalid options data: expected object');
        }

        rsSaveSettings('import_options_hash', $hash);

        return $options;
    }

    /**
     * Determine the product profile.
     *
     * The feed publishes the profile it assigned in option_profile; that value wins.
     * Deriving it from storage types is only a fallback for entries without the field,
     * and disagrees with the feed on the majority of products.
     *
     * @param array $product Product data from API
     * @return string 'efi', 'storage', or 'standard'
     */
    public static function getProductProfile(array $product) {
        $profile = strtolower(trim((string) ($product['option_profile'] ?? '')));
        if (isset(self::PROFILE_GROUPS[$profile])) {
            return $profile;
        }

        $storage = $product['storage'] ?? [];

        if (empty($storage)) {
            return 'standard';
        }

        foreach ($storage as $disk) {
            $type = $disk['type'] ?? '';
            if (strcasecmp($type, 'NVMe') === 0) {
                return 'efi';
            }
        }

        $allHDD = true;
        foreach ($storage as $disk) {
            $type = $disk['type'] ?? '';
            if (strcasecmp($type, 'HDD') !== 0) {
                $allHDD = false;
                break;
            }
        }

        return $allHDD ? 'storage' : 'standard';
    }

    /**
     * Get the option group IDs applicable to a given product.
     *
     * The feed assigns option groups per product in option_group_ids, and that assignment
     * is authoritative — it is the only source that knows, for example, that a 5TB-capped
     * server takes bandwidth group 634 rather than the unmetered ladder in 622.
     *
     * The profile/hardware lists below are a fallback for entries without the field. They
     * cannot express per-model groups (most Memory groups, four of the six Bandwidth
     * groups) and so can never reproduce the feed's assignment on their own.
     *
     * @param string $profile 'efi', 'standard', or 'storage'
     * @param array  $product Product data from API
     * @return array Array of integer group IDs
     */
    public static function getGroupsForProfile($profile, array $product = []) {
        $assigned = $product['option_group_ids'] ?? null;

        if (is_array($assigned)) {
            $groups = [];
            foreach ($assigned as $groupId) {
                $groupId = (int) $groupId;
                if ($groupId > 0) {
                    $groups[] = $groupId;
                }
            }

            if (!empty($groups)) {
                return array_values(array_unique($groups));
            }
        }

        $profileSpecific = self::PROFILE_GROUPS[$profile] ?? self::PROFILE_GROUPS['standard'];
        $groups = array_merge(self::UNIVERSAL_GROUPS, $profileSpecific);

        // Only include hardware upgrade groups for build-to-order products
        $ramCapacity = trim($product['ram']['capacity'] ?? '');
        if ($ramCapacity === '') {
            $groups = array_merge($groups, self::HARDWARE_GROUPS);
        }

        // Dedupe so an overlap between the universal and profile/hardware lists can never
        // produce duplicate config options during sync.
        return array_values(array_unique($groups));
    }

    /**
     * Perform an HTTP GET and decode the JSON response.
     *
     * @param string $url
     * @return array
     * @throws Exception
     */
    private static function httpGetJson($url) {
        // Use cURL: some hosts disable allow_url_fopen, which breaks file_get_contents.
        $response = false;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);
            $response = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($response === false || $status < 200 || $status >= 300) {
                $response = false;
            }
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'timeout' => 30,
                    'header' => "Accept: application/json\r\n",
                ],
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                ],
            ]);
            $response = @file_get_contents($url, false, $context);
        }

        if ($response === false) {
            throw new \Exception('HTTP request failed: ' . $url);
        }

        $data = json_decode($response, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception('JSON decode error: ' . json_last_error_msg());
        }

        return $data;
    }
}
