<?php
// File: ipp-performance-audit/includes/class-ipp-audit-deactivator.php

/**
 * Fired during plugin deactivation
 */
class IPP_Audit_Deactivator {
    
    /**
     * Plugin deactivation
     */
    public static function deactivate() {
        self::unschedule_cron_events();
        self::cleanup_transients();
        self::deactivate_monitoring();
        self::flush_cache();
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Unschedule cron events
     */
    private static function unschedule_cron_events() {
        $events = array(
            'ipp_audit_cleanup_old_data',
            'ipp_audit_generate_daily_report',
            'ipp_audit_analyze_trends'
        );
        
        foreach ($events as $event) {
            $timestamp = wp_next_scheduled($event);
            if ($timestamp) {
                wp_unschedule_event($timestamp, $event);
            }
        }
    }
    
    /**
     * Clean up transients
     */
    private static function cleanup_transients() {
        global $wpdb;
        
        // Delete all plugin transients
        $wpdb->query(
            "DELETE FROM {$wpdb->options} 
            WHERE option_name LIKE '_transient_ipp_audit_%' 
            OR option_name LIKE '_transient_timeout_ipp_audit_%'"
        );
    }
    
    /**
     * Deactivate monitoring
     */
    private static function deactivate_monitoring() {
        // Set monitoring mode to passive
        update_option('ipp_audit_monitoring_mode', IPP_AUDIT_MODE_PASSIVE);
        
        // Clear any active monitoring sessions
        delete_transient('ipp_audit_active_diagnostic');
        delete_transient('ipp_audit_monitoring_session');
    }
    
    /**
     * Flush cache
     */
    private static function flush_cache() {
        // Flush object cache if available
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }
        
        // Clear any plugin-specific cache
        delete_transient('ipp_audit_plugin_list');
        delete_transient('ipp_audit_asset_cache');
        delete_transient('ipp_audit_recommendations_cache');
    }
}