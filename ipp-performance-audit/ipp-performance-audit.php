<?php
/**
 * Plugin Name: IPP Performance Audit Tool
 * Plugin URI: https://ippmusic.com/
 * Description: Comprehensive performance audit tool for analyzing WordPress plugin impact and optimization opportunities
 * Version: 1.1.0
 * Author: RJ Buchanan
 * Author URI: https://ippmusic.com/
 * License: GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: ipp-audit
 * Domain Path: /languages
 */

// Prevent direct access
if (!defined('WPINC')) {
    die;
}

// Define plugin constants
define('IPP_AUDIT_VERSION', '1.0.0');
define('IPP_AUDIT_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('IPP_AUDIT_PLUGIN_URL', plugin_dir_url(__FILE__));
define('IPP_AUDIT_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Monitoring modes
define('IPP_AUDIT_MODE_PASSIVE', 1);
define('IPP_AUDIT_MODE_ACTIVE', 2);
define('IPP_AUDIT_MODE_DIAGNOSTIC', 3);

// Sampling rate for production
define('IPP_AUDIT_SAMPLE_RATE', 0.1);

/**
 * Plugin activation hook
 */
function activate_ipp_performance_audit() {
    require_once IPP_AUDIT_PLUGIN_DIR . 'includes/class-ipp-audit-activator.php';
    IPP_Audit_Activator::activate();
}

/**
 * Plugin deactivation hook
 */
function deactivate_ipp_performance_audit() {
    require_once IPP_AUDIT_PLUGIN_DIR . 'includes/class-ipp-audit-deactivator.php';
    IPP_Audit_Deactivator::deactivate();
}

register_activation_hook(__FILE__, 'activate_ipp_performance_audit');
register_deactivation_hook(__FILE__, 'deactivate_ipp_performance_audit');

/**
 * Core plugin class
 */
require IPP_AUDIT_PLUGIN_DIR . 'includes/class-ipp-audit-core.php';

/**
 * Begin execution of the plugin
 */
function run_ipp_performance_audit() {
    $plugin = new IPP_Audit_Core();
    $plugin->run();
}

// Initialize the plugin after all plugins have loaded to ensure we can monitor them
add_action('plugins_loaded', 'run_ipp_performance_audit', 1);