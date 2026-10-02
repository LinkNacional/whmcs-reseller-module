<?php

namespace WHMCS\Module\Addon\rspanel\Admin;

use InvalidArgumentException;

/** Fetch and present the public, fixed-origin module version feed. */
class VersionFeed
{
    const URL = 'https://inventory-widget.reliablesite.net/versions/whmcs-reseller-module.json';

    public static function parse($body)
    {
        $data = json_decode($body, true);
        if (!is_array($data)
            || !isset($data['version']) || !is_string($data['version'])
            || !preg_match('/^[0-9]+(?:\.[0-9]+)+$/', $data['version'])
            || !isset($data['changes']) || !is_array($data['changes'])
            || !$data['changes'] || count($data['changes']) > 30) {
            throw new InvalidArgumentException('Invalid version feed');
        }
        foreach ($data['changes'] as $change) {
            if (!is_string($change) || trim($change) === '' || strlen($change) > 2000) {
                throw new InvalidArgumentException('Invalid version feed change');
            }
        }
        return ['version' => $data['version'], 'changes' => array_values($data['changes'])];
    }

    public static function fetch()
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $curl = curl_init(self::URL);
        $body = '';
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => function ($handle, $chunk) use (&$body) {
                if (strlen($body) + strlen($chunk) > 65536) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if ($ok === false || $httpCode !== 200) {
            return null;
        }
        try {
            return self::parse($body);
        } catch (InvalidArgumentException $e) {
            return null;
        }
    }

    public static function status($installed, array $feed)
    {
        $comparison = version_compare($feed['version'], $installed);
        return $comparison > 0 ? 'update' : ($comparison < 0 ? 'ahead' : 'current');
    }

    public static function render($installed, $feed)
    {
        $escape = function ($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); };
        $html = '<p><strong>Installed version:</strong> ' . $escape($installed) . '</p>';
        if ($feed === null) {
            return $html . '<p class="rs-card-note">Latest version and changelog are temporarily unavailable. Check again later.</p>';
        }
        $state = self::status($installed, $feed);
        $html .= '<p><strong>Latest published version:</strong> ' . $escape($feed['version']) . '</p>';
        if ($state === 'update') {
            $html .= '<p class="rs-version-notice"><i class="fa fa-arrow-circle-up" aria-hidden="true"></i> Update available</p>';
        } elseif ($state === 'current') {
            $html .= '<p class="rs-version-current"><i class="fa fa-check-circle" aria-hidden="true"></i> Up to date</p>';
        } else {
            $html .= '<p class="rs-card-note">This installation is newer than the published version.</p>';
        }
        return $html . '<a href="#rsChangelogModal" data-toggle="modal" data-target="#rsChangelogModal">View changelog &rarr;</a>';
    }

    public static function renderModal($feed)
    {
        if ($feed === null) {
            return '';
        }
        $escape = function ($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); };
        $html = '<div class="modal fade rs-changelog-modal" id="rsChangelogModal" tabindex="-1" role="dialog" aria-labelledby="rsChangelogTitle" aria-hidden="true">'
            . '<div class="modal-dialog" role="document"><div class="modal-content">'
            . '<div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>'
            . '<h4 class="modal-title" id="rsChangelogTitle">Latest changelog — v' . $escape($feed['version']) . '</h4></div>'
            . '<div class="modal-body"><ul class="rs-version-changes">';
        foreach ($feed['changes'] as $change) {
            $html .= '<li>' . $escape($change) . '</li>';
        }
        return $html . '</ul></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div></div></div></div>';
    }
}
