<?php

class Inventory_API {

    private const BASE_URL = 'https://inventory-widget.reliablesite.net';

    // Inventory option group for Operating System selection (synced as an order-flow config option).
    public const OS_GROUP_ID = 577;

    // Profile group assignments
    // 577 (Operating System) is universal so every server product offers an OS at order time.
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
     * Determine the product profile based on storage types.
     *
     * @param array $product Product data from API
     * @return string 'efi', 'storage', or 'standard'
     */
    public static function getProductProfile(array $product) {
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
     * Get the option group IDs applicable to a given profile and product.
     *
     * Build-to-order products (empty ram capacity) get hardware upgrade groups.
     * Pre-configured products (ram capacity set) only get universal + profile groups.
     *
     * @param string $profile 'efi', 'standard', or 'storage'
     * @param array  $product Product data from API
     * @return array Array of integer group IDs
     */
    public static function getGroupsForProfile($profile, array $product = []) {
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
