<?php
// Run: php tests/empty-webhook-list-test.php
// A store without webhooks. The real Coinsnap API answers GET /stores/{id}/webhooks with
// 400 {"message":"No webhooks found."}; that is an empty list, so the webhook must be registered.
// Every other failure of that call stays an error.
require __DIR__ . '/lib/api-stubs.php';

$fail = 0;
$check = function ($ok, $label) use (&$fail) { echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n"; if (!$ok) { $fail++; } };
$list = function () {
    try {
        return (new \Coinsnap\Client\Webhook('https://app.coinsnap.io', 'key'))->getWebhooks('store1');
    } catch (\Throwable $e) {
        return get_class($e) . ' ' . $e->getCode();
    }
};
$addon = new CoinsnapGF();
$exists = function () use ($addon) {
    try {
        return $addon->webhookExists('https://app.coinsnap.io', 'key', 'store1');
    } catch (\Throwable $e) {
        return 'exception ' . $e->getCode();
    }
};

// --- a store without webhooks
$check($list() === [], 'store without webhooks (400 "No webhooks found."): empty list');
$check($exists() === false, 'store without webhooks: the check reports "no webhook" instead of an API error');
$check(t_checkout($addon) === 'https://app.coinsnap.io/i/inv1' && $GLOBALS['t_posts'] === 1, 'first checkout on a new store registers the webhook');
$stored = $GLOBALS['t_options']['gravityformsaddon_coinsnap_webhook'] ?? [];
$check(($stored['id'] ?? null) === '7' && ($stored['secret'] ?? null) === 'whsecret', 'its ID and secret are stored');
$check($exists() === true, 'the next check finds it');
$check(t_checkout($addon) === 'https://app.coinsnap.io/i/inv1' && $GLOBALS['t_posts'] === 1, 'the next checkout creates no second webhook');

// --- the stored webhook was deleted on the server and the store has none again
$GLOBALS['t_webhooks'] = [];
$check($exists() === false, 'stored webhook deleted on the server: reported as missing');

// --- real failures of the list call are still errors
foreach ([[401, ['message' => 'Unauthorized']], [429, ['message' => 'Too many requests']], [500, ['error' => 'x']], [400, ['message' => 'Store ID is required.']], [404, []]] as $case) {
    $GLOBALS['t_list'] = $case;
    $result = $list();
    $check(is_string($result) && substr($result, -3) === (string) $case[0], 'list answers ' . $case[0] . ' ' . json_encode($case[1]) . ': still an exception');
    $check($exists() === 'exception ' . $case[0], 'list answers ' . $case[0] . ': the check still reports an API error');
}

echo $fail ? "FAILED: $fail\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
