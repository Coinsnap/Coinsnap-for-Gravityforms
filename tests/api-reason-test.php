<?php
// Run: php tests/api-reason-test.php
// When the API refuses the webhook or the invoice, its reason ("Webhook URL must be a valid HTTPS URL.")
// must reach the Gravity Forms log and the admin's connection check, as escaped plain text of limited length.
// The buyer keeps the generic outcome. API keys never reach the log or the admin message.
require __DIR__ . '/lib/api-stubs.php';

// Child mode: run the admin connection check (it ends with exit) for one answer of the create call,
// then print the log after the JSON answer.
if (isset($argv[1])) {
    $GLOBALS['t_create'] = json_decode($argv[1], true);
    register_shutdown_function(function () { echo "\n" . json_encode($GLOBALS['t_log']); });
    (new CoinsnapGF())->coinsnapConnectionHandler();
    exit;
}

$fail = 0;
$check = function ($ok, $label) use (&$fail) { echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n"; if (!$ok) { $fail++; } };
// Returns [answer of the connection check, log lines as one string].
$connectionCheck = function (array $createAnswer) {
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg(json_encode($createAnswer)));
    $parts = explode("\n", trim($out));
    return [json_decode($parts[0] ?? '', true), implode("\n", (array) json_decode($parts[1] ?? '[]', true))];
};

// --- webhook refused: not an HTTPS URL
[$r, $l] = $connectionCheck([400, ['message' => 'Webhook URL must be a valid HTTPS URL.', 'field' => 'url']]);
$check(is_array($r) && $r['result'] === false && strpos($r['message'], 'Webhook URL must be a valid HTTPS URL.') !== false, 'admin connection check shows why the webhook was refused (HTTPS)');
$check(strpos($l, '400') !== false && strpos($l, 'Webhook URL must be a valid HTTPS URL.') !== false, 'the log has the status and the reason');
$check(strpos($l, 'SECRETAPIKEY') === false && strpos((string) ($r['message'] ?? ''), 'SECRETAPIKEY') === false, 'no API key in the log or the message');

// --- webhook refused: limit reached
[$r, $l] = $connectionCheck([403, ['message' => 'This store has reached its webhook limit']]);
$check(is_array($r) && $r['result'] === false && strpos($r['message'], 'This store has reached its webhook limit') !== false, 'admin connection check shows the webhook limit');

// --- a hostile or very long reason is shown as short plain text
[$r, $l] = $connectionCheck([400, ['message' => '<script>alert(1)</script>' . str_repeat('A', 500)]]);
$check(is_array($r) && strpos($r['message'], '<script') === false && strlen($r['message']) < 320, 'the reason is plain text and capped');

// --- no reason in the answer: the message is as before
[$r, $l] = $connectionCheck([500, ['error' => 'x']]);
$check(is_array($r) && $r['result'] === false && $r['message'] === 'Gravity Forms: Coinsnap server is disconnected (Webhook)', 'no reason from the API: the old message');

// --- webhook accepted: unchanged
[$r, $l] = $connectionCheck([200, ['id' => '7', 'secret' => 'whsecret', 'url' => 'https://shop.test/?page=gf_coinsnap_webhook']]);
$check(is_array($r) && $r['result'] === true, 'webhook accepted: connected');

// --- invoice refused at checkout: reason in the log, no payment page for the buyer
$GLOBALS['t_webhooks'] = ['7' => ['id' => '7', 'enabled' => 1, 'url' => 'https://shop.test/?page=gf_coinsnap_webhook', 'events' => ['New']]];
$GLOBALS['t_options']['gravityformsaddon_coinsnap_webhook'] = ['id' => '7', 'secret' => 'whsecret'];
$GLOBALS['t_invoice'] = [400, ['message' => 'redirectUrl must be an absolute http or https URL', 'field' => 'redirectUrl']];
$GLOBALS['t_log'] = [];
$check(t_checkout(new CoinsnapGF()) === false, 'invoice refused: the buyer gets no payment page, as before');
$l = implode("\n", $GLOBALS['t_log']);
$check(strpos($l, '400') !== false && strpos($l, 'redirectUrl must be an absolute http or https URL') !== false, 'invoice refused: the log has the status and the reason');
$check(strpos($l, 'SECRETAPIKEY') === false && strpos($l, 'buyer@example.com') === false, 'invoice refused: no API key or buyer data in the log');

echo $fail ? "FAILED: $fail\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
