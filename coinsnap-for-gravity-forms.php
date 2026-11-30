<?php
/*
 * Plugin Name:     Bitcoin payment for Gravity Forms
 * Plugin URI:      https://coinsnap.io/wp-add-ons/gravity-forms/
 * Description:     With this Bitcoin payment plugin for Gravity Forms you can now offer products, downloads, bookings or get donations in Bitcoin right in your forms!
 * Version:         1.3.5
 * Author:          Coinsnap
 * Author URI:      https://coinsnap.io/
 * Text Domain:     coinsnap-for-gravity-forms
 * Domain Path:     /languages
 * Requires PHP:    7.4
 * Tested up to:    6.9
 * Requires at least: 5.2
 * GF requires at least: 1.9.3
 * GF tested up to: 2.9.31
 * License:         GPL2
 * License URI:     https://www.gnu.org/licenses/gpl-2.0.html
 *
 * Network:         true
 */ 

if (!defined( 'ABSPATH' )){
    exit;
}

if(!defined('COINSNAPGF_PHP_VERSION')){ define( 'COINSNAPGF_PHP_VERSION', '7.4' ); }
if(!defined('COINSNAPGF_MIN_VERSION')){ define( 'COINSNAPGF_MIN_VERSION', '1.9.3' ); }
if(!defined('COINSNAPGF_VERSION')){ define( 'COINSNAPGF_VERSION', '1.3.5' ); }
if(!defined('COINSNAPGF_REFERRAL_CODE')){define( 'COINSNAPGF_REFERRAL_CODE', 'D19826' );}
if(!defined('COINSNAPGF_PLUGIN_SLUG')){define( 'COINSNAPGF_PLUGIN_SLUG', 'coinsnap-for-gravity-forms' );}
if(!defined('COINSNAP_SERVER_URL')){define( 'COINSNAP_SERVER_URL', 'https://app.coinsnap.io' );}
if(!defined('COINSNAP_CURRENCIES')){define( 'COINSNAP_CURRENCIES', array("EUR","USD","SATS","BTC","CAD","JPY","GBP","CHF","RUB") );}

add_action('admin_init', 'coinsnapgf_dependency_check');

// From this moment every new invoice is recorded on its entry. Entries from before are paid only
// during one day after the upgrade, when every invoice opened before it has expired.
add_action('plugins_loaded', function () {
    if (!get_option('coinsnapgf_records_since')) {
        update_option('coinsnapgf_records_since', time(), true);
    }
});
add_action('gform_loaded', array('CoinsnapGForm', 'load'), 5);

// Gravity Forms is found by what it provides, not by the folder it is installed in.
function coinsnapgf_gravityforms_ready(){
    return class_exists('GFForms') && method_exists('GFForms', 'include_payment_addon_framework');
}

function coinsnapgf_dependency_check(){
    if (!coinsnapgf_gravityforms_ready()) {
        add_action('admin_notices', 'coinsnapgf_dependency_notice');
        deactivate_plugins(plugin_basename(__FILE__));
        // Without this WordPress prints "Plugin activated." next to the notice.
        unset($_GET['activate']);
    }
}
    
function coinsnapgf_dependency_notice(){?>
    <div class="notice notice-error">
        <p><?php echo sprintf( 
            /* translators: 1: Gravity Forms version */
            esc_html__( 'Bitcoin payment for Gravity Forms was deactivated: it needs Gravity Forms %1$s or newer, installed and active. Gravity Forms is a paid plugin from gravityforms.com; install and activate it first, then activate this plugin again.', 'coinsnap-for-gravity-forms' ), esc_html(COINSNAPGF_MIN_VERSION));?></p>
    </div>
    <?php        
}

class CoinsnapGForm {
    public static function load(){
        if ( ! method_exists('GFForms', 'include_payment_addon_framework')) {
            return;
        }
        require_once (plugin_dir_path(__FILE__) . '/library/loader.php');	
        require_once (plugin_dir_path(__FILE__) . 'includes/BtcpayKey.php');
        require_once (plugin_dir_path(__FILE__) . 'includes/InvoiceMetadata.php');
        require_once (plugin_dir_path(__FILE__) . 'includes/Webhook/Signature.php');
        require_once (plugin_dir_path(__FILE__) . 'includes/Webhook/InvoiceDecision.php');
        require_once (plugin_dir_path(__FILE__) . 'includes/Webhook/WebhookHandler.php');
        require_once('class-gf-coinsnap.php');

        GFAddOn::register('CoinsnapGF');
    }
}

add_action('init', function() {
    
// Setting up and handling custom endpoint for api key redirect from BTCPay Server.
    add_rewrite_endpoint('coinsnap-for-gravity-forms-btcpay-settings-callback', EP_ROOT);
});

// To be able to use the endpoint without appended url segments we need to do this.
add_filter('request', function($vars) {
    if (isset($vars['coinsnap-for-gravity-forms-btcpay-settings-callback'])) {
        $vars['coinsnap-for-gravity-forms-btcpay-settings-callback'] = true;
    }
    return $vars;
});