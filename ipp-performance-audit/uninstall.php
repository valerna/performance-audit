<?php
// File: ipp-performance-audit/uninstall.php

/**
 * Fired when the plugin is uninstalled
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Check user permissions
if (!current_user_can('activate_plugins')) {
    return;
}

// Check if it's the correct plugin
if (WP_UNINSTALL_PLUGIN !== 'ipp-performance-audit/ipp-performance-audit.php') {
    return;
}

// Delete plugin options
$options_to_delete = array(
    'ipp_audit_settings',
    'ipp_audit_monitoring_mode',
    'ipp_audit_sample_rate',
    'ipp_audit_retention_days',
    'ipp_audit_enabled_modules',
    'ipp_audit_excluded_plugins',
    'ipp_audit_notification_email',
    'ipp_audit_dashboard_widgets',
    'ipp_audit_last_cleanup',
    'ipp_audit_db_version'
);

foreach ($options_to_delete as $option) {
    delete_option($option);
    delete_site_option($option); // For multisite
}

// Delete transients
global $wpdb;
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ipp_audit_%'");
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_ipp_audit_%'");

// Drop custom tables
$tables = array(
    $wpdb->prefix . 'ipp_audit_metrics',
    $wpdb->prefix . 'ipp_audit_plugin_loads',
    $wpdb->prefix . 'ipp_audit_assets',
    $wpdb->prefix . 'ipp_audit_queries',
    $wpdb->prefix . 'ipp_audit_ajax_calls',
    $wpdb->prefix . 'ipp_audit_cache_hits',
    $wpdb->prefix . 'ipp_audit_recommendations',
    $wpdb->prefix . 'ipp_audit_reports'
);

foreach ($tables as $table) {
    $wpdb->query("DROP TABLE IF EXISTS {$table}");
}

// Clean up scheduled events
wp_clear_scheduled_hook('ipp_audit_cleanup_old_data');
wp_clear_scheduled_hook('ipp_audit_generate_daily_report');
wp_clear_scheduled_hook('ipp_audit_analyze_trends');

// Remove capabilities
$role = get_role('administrator');
if ($role) {
    $role->remove_cap('ipp_audit_view_reports');
    $role->remove_cap('ipp_audit_manage_settings');
    $role->remove_cap('ipp_audit_export_data');
}

// Clean up uploaded files if any
$upload_dir = wp_upload_dir();
$audit_dir = $upload_dir['basedir'] . '/ipp-audit-reports';
if (file_exists($audit_dir)) {
    // Recursively delete directory
    function ipp_audit_delete_directory($dir) {
        if (!file_exists($dir)) {
            return true;
        }
        if (!is_dir($dir)) {
            return unlink($dir);
        }
        foreach (scandir($dir) as $item) {
            if ($item == '.' || $item == '..') {
                continue;
            }
            if (!ipp_audit_delete_directory($dir . DIRECTORY_SEPARATOR . $item)) {
                return false;
            }
        }
        return rmdir($dir);
    }
    ipp_audit_delete_directory($audit_dir);
}

// Clear any cached data
wp_cache_flush();