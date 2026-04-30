<?php
/**
 * Plugin Name: Brand Sales Analytics for WooCommerce
 * Description: Admin sales analytics by product brand taxonomy with flexible date filtering and best-selling products.
 * Version: 1.0.1
 * Author: Neevalex
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: woo-brand-sales
 */

if (!defined('ABSPATH')) {
    exit;
}

define('BSA_PLUGIN_FILE', __FILE__);
define('BSA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('BSA_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once BSA_PLUGIN_DIR . 'includes/class-woo-brand-sales.php';

add_action('plugins_loaded', static function () {
    Brand_Sales_Analytics::get_instance();
});
