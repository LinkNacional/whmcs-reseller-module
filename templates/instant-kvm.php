<?php
if (!defined('WHMCS')) { http_response_code(403); exit; }
$escape = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Instant KVM console</title>
    <link rel="stylesheet" href="templates/css/instant-kvm.css">
    <script src="templates/js/instant-kvm.js" defer></script>
</head>
<body>
<main>
    <header><h1>Instant KVM console</h1><p>A privileged console with keyboard, mouse, media and power controls.</p></header>
    <section class="console-controls" aria-label="Console launch">
        <p>Keep this page open while using the console. Use the console's Disconnect control before closing this tab.</p>
        <p>Your current browser IP will be bound to the launch. If your VPN or network changes, close this tab and request a fresh launch.</p>
        <p id="console-status" role="status" aria-live="polite"><?= $escape($error ?: 'Ready. Launch only when you intend to control this server.') ?></p>
        <?php if ($available && !$error): ?>
        <form id="console-launch" method="post" data-origins="<?= $escape(json_encode($config['origins'])) ?>">
            <input type="hidden" name="csrf" value="<?= $escape($csrf) ?>">
            <button type="submit">Launch Instant KVM</button>
        </form>
        <?php endif; ?>
        <p class="console-note">Legacy KVM is managed separately in the server's KVM tab. Closing this page is not proof that an unused launch token was revoked.</p>
    </section>
    <div id="instant-kvm" aria-label="Remote server console"></div>
</main>
</body>
</html>
