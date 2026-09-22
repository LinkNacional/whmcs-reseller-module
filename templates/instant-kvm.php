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
    <section id="console-state" class="console-controls" aria-label="Console status">
        <p id="console-status" role="status" aria-live="polite"><?= $escape($error ?: 'Requesting console launch…') ?></p>
        <?php if ($available && !$error): ?>
        <form id="console-launch" method="post" data-origins="<?= $escape(json_encode($config['origins'])) ?>">
            <input type="hidden" name="csrf" value="<?= $escape($csrf) ?>">
            <button type="submit" hidden>Request a fresh launch</button>
        </form>
        <noscript>JavaScript is required to open the console.</noscript>
        <?php endif; ?>
    </section>
    <div id="instant-kvm" aria-label="Remote server console"></div>
</main>
</body>
</html>
