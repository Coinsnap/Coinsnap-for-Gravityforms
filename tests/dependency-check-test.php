<?php
// Run: php tests/dependency-check-test.php
// Gravity Forms is found by what it provides (the GFForms class with the payment add-on framework), not by
// the folder it is installed in. Without it the plugin deactivates itself with one clear notice, and
// WordPress does not print "Plugin activated." next to it.
if (PHP_SAPI !== 'cli') { exit; }
$case = $argv[1] ?? '';
if ($case === '') {
    $fail = 0;
    foreach (['other-folder', 'missing', 'too-old'] as $c) {
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . $c, $code);
        $fail += $code;
    }
    echo $fail ? "FAILED: $fail\n" : "ALL PASS\n";
    exit($fail ? 1 : 0);
}

define('ABSPATH', '/');
$GLOBALS['hooks'] = [];
$GLOBALS['deactivated'] = [];
function add_action($h, $cb, $p = 10, $a = 1) { $GLOBALS['hooks'][$h][] = $cb; }
function add_filter($h, $cb, $p = 10, $a = 1) { $GLOBALS['hooks'][$h][] = $cb; }
function hooked($h, $cb) { return in_array($cb, $GLOBALS['hooks'][$h] ?? [], true); }
function plugin_basename($f) { return 'coinsnap-for-gravity-forms/' . basename($f); }
function plugin_dir_path($f) { return dirname($f) . '/'; }
// Gravity Forms is never in the folder "gravityforms" in this test.
function is_plugin_active($p) { return false; }
function deactivate_plugins($p) { $GLOBALS['deactivated'][] = $p; }
function esc_html__($s, $d = null) { return $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
if ($case === 'other-folder') {
    class GFForms { public static function include_payment_addon_framework() {} }
}
if ($case === 'too-old') {
    // Gravity Forms before the payment add-on framework.
    class GFForms {}
}
require dirname(__DIR__) . '/coinsnap-for-gravity-forms.php';

$fail = 0;
function ok($c, $m) { global $fail, $case; echo ($c ? 'PASS ' : 'FAIL ') . "[$case] $m\n"; if (!$c) { $fail++; } }

$_GET['activate'] = 'true';
coinsnapgf_dependency_check();
ob_start();
coinsnapgf_dependency_notice();
$notice = trim(preg_replace('/\s+/', ' ', strip_tags(ob_get_clean())));

if ($case === 'other-folder') {
    ok($GLOBALS['deactivated'] === [], 'Gravity Forms in another folder: the plugin stays active');
    ok(!hooked('admin_notices', 'coinsnapgf_dependency_notice'), 'no notice');
    ok(isset($_GET['activate']), 'WordPress still reports the activation');
} else {
    ok($GLOBALS['deactivated'] === ['coinsnap-for-gravity-forms/coinsnap-for-gravity-forms.php'], 'the plugin deactivates itself');
    ok(hooked('admin_notices', 'coinsnapgf_dependency_notice'), 'the admin gets the notice');
    ok(!isset($_GET['activate']), '"Plugin activated." is not printed next to the notice');
}
ok(strpos($notice, 'gravityforms.com') !== false, 'the notice says where Gravity Forms comes from');
ok(strpos($notice, 'paid') !== false, 'the notice says Gravity Forms is a paid plugin');
ok(strpos($notice, '1.9.3') !== false, 'the notice names the minimum version');
ok(strpos($notice, 'Gravity Forms Pro') === false, 'no product name "Gravity Forms Pro"');
exit($fail ? 1 : 0);
