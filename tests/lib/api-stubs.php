<?php
// Minimal WordPress / Gravity Forms stubs and a fake HTTP API that answers the webhook and invoice calls the
// way the real Coinsnap backend does. Included by the standalone tests; not a test itself.
if (PHP_SAPI !== 'cli') { exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
define('ABSPATH', '/');
define('COINSNAPGF_VERSION', 'test');
define('COINSNAPGF_MIN_VERSION', '2.5');
define('COINSNAPGF_REFERRAL_CODE', 'TEST');
define('COINSNAP_SERVER_URL', 'https://app.coinsnap.io');
define('COINSNAP_SERVER_PATH', 'stores');
define('COINSNAP_API_PATH', '/api/v1/');
$GLOBALS['t_options'] = [
    'rg_gforms_currency' => 'EUR',
    'gravityformsaddon_gravityforms_coinsnap_settings' => ['coinsnap_provider' => 'coinsnap', 'coinsnap_store_id' => 'store1', 'coinsnap_api_key' => 'SECRETAPIKEY', 'coinsnap_autoredirect' => true, 'coinsnap_returnurl' => 'https://shop.test/thanks'],
];
$GLOBALS['t_webhooks'] = [];     // webhooks on the server
$GLOBALS['t_list'] = null;       // [status, body] overrides the answer to the list call
$GLOBALS['t_create'] = null;     // [status, body] overrides the answer to the create call
$GLOBALS['t_invoice'] = null;    // [status, body] overrides the answer to the create-invoice call
$GLOBALS['t_posts'] = 0;
$GLOBALS['t_log'] = [];          // what the add-on wrote to the Gravity Forms log
$GLOBALS['t_gform_meta'] = [];
// The library reads the host with wp_parse_url() (Plugin Check asks for it instead of parse_url()).
if (!function_exists('wp_parse_url')) { function wp_parse_url($url, $component = -1) { return parse_url($url, $component); } }
function add_action(...$a) {}
function is_admin() { return true; }
function __($s, $d = null) { return $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function wp_specialchars_decode($s, $q = ENT_NOQUOTES) { return htmlspecialchars_decode((string) $s, $q); }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); }
function esc_url($s) { return $s; }
function get_bloginfo($k) { return 'https://shop.test'; }
function admin_url($p) { return 'https://shop.test/wp-admin/' . $p; }
function determine_locale() { return 'en_US'; }
function get_option($k, $d = false) { return $GLOBALS['t_options'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['t_options'][$k] = $v; return true; }
function rgar($a, $k, $d = '') { return (is_array($a) && isset($a[$k])) ? $a[$k] : $d; }
function rgget($k) { return $_GET[$k] ?? ''; }
function rgempty($k, $a = null) { return empty($_GET[$k]); }
function gform_get_meta($id, $k) { return $GLOBALS['t_gform_meta'][$id][$k] ?? false; }
function gform_update_meta($id, $k, $v) { $GLOBALS['t_gform_meta'][$id][$k] = $v; }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function is_wp_error($v) { return false; }
function wp_verify_nonce($n, $a) { return true; }
function current_user_can($c) { return true; }
class T_Headers { public function getAll() { return []; } }
function wp_remote_retrieve_headers($r) { return new T_Headers(); }
function wp_remote_request($url, $args) {
    $json = function ($v, $code = 200) { return ['response' => ['code' => $code], 'body' => json_encode($v)]; };
    $m = $args['method'];
    if ($m === 'GET' && substr($url, -14) === '/stores/store1') { return $json(['storeId' => 'store1', 'name' => 'Test store']); }
    if ($m === 'GET' && substr($url, -9) === '/webhooks') {
        if ($GLOBALS['t_list'] !== null) { return $json($GLOBALS['t_list'][1], $GLOBALS['t_list'][0]); }
        return $GLOBALS['t_webhooks'] ? $json(array_values($GLOBALS['t_webhooks'])) : $json(['message' => 'No webhooks found.'], 400);
    }
    if ($m === 'GET' && preg_match('#/webhooks/(\w+)$#', $url, $mm)) {
        return isset($GLOBALS['t_webhooks'][$mm[1]]) ? $json($GLOBALS['t_webhooks'][$mm[1]]) : $json(['message' => "Webhook doesn't exist"], 400);
    }
    if ($m === 'POST' && substr($url, -9) === '/webhooks') {
        $GLOBALS['t_posts']++;
        if ($GLOBALS['t_create'] !== null) { return $json($GLOBALS['t_create'][1], $GLOBALS['t_create'][0]); }
        $body = json_decode($args['body'], true);
        $GLOBALS['t_webhooks']['7'] = ['id' => '7', 'enabled' => 1, 'url' => $body['url'], 'events' => ['New']];
        return $json(['id' => '7', 'secret' => 'whsecret', 'url' => $body['url'], 'events' => ['New']]);
    }
    if ($m === 'POST' && substr($url, -9) === '/invoices') {
        if ($GLOBALS['t_invoice'] !== null) { return $json($GLOBALS['t_invoice'][1], $GLOBALS['t_invoice'][0]); }
        return $json(['id' => 'inv1', 'checkoutLink' => 'https://app.coinsnap.io/i/inv1']);
    }
    return ['response' => ['code' => 404], 'body' => '{}'];
}
class GFForms { public static function include_payment_addon_framework() {} }
class GFCommon { public static function log_debug($m) {} }
class GFAPI { public static function update_entry_property(...$a) { return true; } }
class GFPaymentAddOn {
    public function __construct() {}
    public function log_error($m) { $GLOBALS['t_log'][] = $m; }
}
require dirname(__DIR__, 2) . '/library/loader.php';
require dirname(__DIR__, 2) . '/includes/InvoiceMetadata.php';
require dirname(__DIR__, 2) . '/class-gf-coinsnap.php';
// One checkout of a 10 EUR form; returns what redirect_url() returns (the payment page URL or false).
function t_checkout(CoinsnapGF $addon) {
    $form = ['id' => 2, 'title' => 'Order', 'fields' => []];
    $entry = ['id' => 5, 'currency' => 'EUR', 'source_url' => 'https://shop.test/order'];
    $submission = ['payment_amount' => 10, 'email' => 'buyer@example.com', 'full_name' => 'A B', 'line_items' => [], 'discounts' => []];
    return $addon->redirect_url(['meta' => []], $submission, $form, $entry);
}
