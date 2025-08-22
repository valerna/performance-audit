<?php
// File: ipp-performance-audit/storage/class-data-cleanup.php

/**
 * Data cleanup and maintenance class
 */
class IPP_Data_Cleanup {
    
    /**
     * Initialize cleanup hooks
     */
    public static function init() {
        add_action('ipp_audit_cleanup_old_data', array(__CLASS__, 'run_cleanup'));
        add_action('ipp_audit_optimize_tables', array(__CLASS__, 'optimize_tables'));
        add_action('ipp_audit_aggregate_old_data', array(__CLASS__, 'aggregate_old_data'));
    }
    
    /**
     * Run cleanup process
     */
    public static function run_cleanup() {
        $retention_days = get_option('ipp_audit_retention_days', 30);
        
        // Clean raw data
        self::cleanup_raw_data($retention_days);
        
        // Clean resolved recommendations older than 90 days
        self::cleanup_old_recommendations(90);
        
        // Clean old reports
        self::cleanup_old_reports(180);
        
        // Optimize tables
        self::optimize_tables();
        
        // Update last cleanup timestamp
        update_option('ipp_audit_last_cleanup', current_time('mysql'));
        
        // Log cleanup stats
        self::log_cleanup_stats();
    }
    
    /**
     * Clean up raw data older than retention period
     */
    public static function cleanup_raw_data($days) {
        global $wpdb;
        
        $cutoff_date = date('Y-m-d H:i:s', strtotime("-$days days"));
        
        $tables = array(
            'ipp_audit_metrics',
            'ipp_audit_plugin_loads',
            'ipp_audit_assets',
            'ipp_audit_queries',
            'ipp_audit_ajax_calls',
            'ipp_audit_cache_hits'
        );
        
        $deleted_counts = array();
        
        foreach ($tables as $table) {
            $table_name = $wpdb->prefix . $table;
            
            // Count records to be deleted
            $count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $table_name WHERE timestamp < %s",
                $cutoff_date
            ));
            
            if ($count > 0) {
                // Delete in batches to avoid timeouts
                $batch_size = 1000;
                $deleted = 0;
                
                while ($deleted < $count) {
                    $wpdb->query($wpdb->prepare(
                        "DELETE FROM $table_name WHERE timestamp < %s LIMIT %d",
                        $cutoff_date,
                        $batch_size
                    ));
                    
                    $deleted += $wpdb->rows_affected;
                    
                    // Sleep briefly to avoid overloading
                    if ($deleted < $count) {
                        usleep(100000); // 0.1 second
                    }
                }
                
                $deleted_counts[$table] = $deleted;
            }
        }
        
        return $deleted_counts;
    }
    
    /**
     * Clean up old recommendations
     */
    public static function cleanup_old_recommendations($days) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_recommendations';
        $cutoff_date = date('Y-m-d H:i:s', strtotime("-$days days"));
        
        // Delete resolved recommendations older than cutoff
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM $table_name 
            WHERE is_resolved = 1 AND resolved_at < %s",
            $cutoff_date
        ));
        
        // Delete duplicate unresolved recommendations (keep most recent)
        $wpdb->query(
            "DELETE r1 FROM $table_name r1
            INNER JOIN $table_name r2
            WHERE r1.id < r2.id
            AND r1.type = r2.type
            AND r1.plugin_name = r2.plugin_name
            AND r1.title = r2.title
            AND r1.is_resolved = 0
            AND r2.is_resolved = 0"
        );
        
        return $deleted;
    }
    
    /**
     * Clean up old reports
     */
    public static function cleanup_old_reports($days) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_reports';
        $cutoff_date = date('Y-m-d H:i:s', strtotime("-$days days"));
        
        // Get reports to be deleted
        $reports = $wpdb->get_results($wpdb->prepare(
            "SELECT id, report_type FROM $table_name WHERE created_at < %s",
            $cutoff_date
        ));
        
        $deleted = 0;
        
        foreach ($reports as $report) {
            // Delete associated files if any
            self::delete_report_files($report->id);
            
            // Delete report record
            $wpdb->delete($table_name, array('id' => $report->id));
            $deleted++;
        }
        
        return $deleted;
    }
    
    /**
     * Delete report files
     */
    private static function delete_report_files($report_id) {
        $upload_dir = wp_upload_dir();
        $report_dir = $upload_dir['basedir'] . '/ipp-audit-reports';
        
        $patterns = array(
            $report_dir . '/report-' . $report_id . '-*.json',
            $report_dir . '/report-' . $report_id . '-*.csv',
            $report_dir . '/report-' . $report_id . '-*.pdf'
        );
        
        foreach ($patterns as $pattern) {
            $files = glob($pattern);
            if ($files) {
                foreach ($files as $file) {
                    @unlink($file);
                }
            }
        }
    }
    
    /**
     * Aggregate old data before deletion
     */
    public static function aggregate_old_data() {
        global $wpdb;
        
        $retention_days = get_option('ipp_audit_retention_days', 30);
        $aggregate_after = max(7, $retention_days / 2); // Aggregate data older than half retention period
        
        $start_date = date('Y-m-d', strtotime("-$retention_days days"));
        $end_date = date('Y-m-d', strtotime("-$aggregate_after days"));
        
        // Check if we have data to aggregate
        $metrics_table = $wpdb->prefix . 'ipp_audit_metrics';
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $metrics_table 
            WHERE timestamp BETWEEN %s AND %s",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ));
        
        if ($count > 0) {
            // Create aggregation summary
            $aggregation = array(
                'period' => array('start' => $start_date, 'end' => $end_date),
                'metrics' => IPP_Data_Aggregator::aggregate_by_period('day', $start_date, $end_date),
                'plugin_impact' => IPP_Data_Aggregator::calculate_plugin_impact(),
                'page_stats' => IPP_Data_Aggregator::get_page_type_stats()
            );
            
            // Save aggregation as a report
            IPP_Data_Store::save_report(array(
                'report_type' => 'aggregation',
                'title' => sprintf('Data Aggregation: %s to %s', $start_date, $end_date),
                'data' => $aggregation
            ));
        }
    }
    
    /**
     * Optimize database tables
     */
    public static function optimize_tables() {
        global $wpdb;
        
        $tables = array(
            'ipp_audit_metrics',
            'ipp_audit_plugin_loads',
            'ipp_audit_assets',
            'ipp_audit_queries',
            'ipp_audit_ajax_calls',
            'ipp_audit_cache_hits',
            'ipp_audit_recommendations',
            'ipp_audit_reports'
        );
        
        foreach ($tables as $table) {
            $table_name = $wpdb->prefix . $table;
            
            // Check if table exists
            if ($wpdb->get_var("SHOW TABLES LIKE '$table_name'") == $table_name) {
                // Optimize table
                $wpdb->query("OPTIMIZE TABLE $table_name");
                
                // Analyze table for better query planning
                $wpdb->query("ANALYZE TABLE $table_name");
            }
        }
    }
    
    /**
     * Get database size statistics
     */
    public static function get_database_stats() {
        global $wpdb;
        
        $stats = array();
        $total_size = 0;
        $total_rows = 0;
        
        $tables = array(
            'ipp_audit_metrics',
            'ipp_audit_plugin_loads',
            'ipp_audit_assets',
            'ipp_audit_queries',
            'ipp_audit_ajax_calls',
            'ipp_audit_cache_hits',
            'ipp_audit_recommendations',
            'ipp_audit_reports'
        );
        
        foreach ($tables as $table) {
            $table_name = $wpdb->prefix . $table;
            
            // Get table size and row count
            $info = $wpdb->get_row(
                "SELECT 
                    table_rows as row_count,
                    data_length + index_length as size
                FROM information_schema.TABLES 
                WHERE table_schema = DATABASE() 
                AND table_name = '$table_name'",
                ARRAY_A
            );
            
            if ($info) {
                $stats[$table] = array(
                    'rows' => $info['row_count'],
                    'size' => $info['size'],
                    'size_formatted' => size_format($info['size'])
                );
                
                $total_size += $info['size'];
                $total_rows += $info['row_count'];
            }
        }
        
        $stats['total'] = array(
            'rows' => $total_rows,
            'size' => $total_size,
            'size_formatted' => size_format($total_size)
        );
        
        return $stats;
    }
    
    /**
     * Archive old data to file
     */
    public static function archive_old_data($days = 30) {
        global $wpdb;
        
        $cutoff_date = date('Y-m-d H:i:s', strtotime("-$days days"));
        $upload_dir = wp_upload_dir();
        $archive_dir = $upload_dir['basedir'] . '/ipp-audit-archives';
        
        // Create archive directory if it doesn't exist
        if (!file_exists($archive_dir)) {
            wp_mkdir_p($archive_dir);
        }
        
        $archive_file = $archive_dir . '/archive-' . date('Y-m-d-His') . '.json';
        $archive_data = array(
            'created' => current_time('mysql'),
            'cutoff_date' => $cutoff_date,
            'data' => array()
        );
        
        // Archive metrics
        $metrics_table = $wpdb->prefix . 'ipp_audit_metrics';
        $archive_data['data']['metrics'] = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $metrics_table WHERE timestamp < %s",
            $cutoff_date
        ), ARRAY_A);
        
        // Archive plugin loads
        $plugin_table = $wpdb->prefix . 'ipp_audit_plugin_loads';
        $archive_data['data']['plugin_loads'] = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $plugin_table WHERE timestamp < %s",
            $cutoff_date
        ), ARRAY_A);
        
        // Save archive file
        file_put_contents($archive_file, json_encode($archive_data));
        
        // Compress archive
        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            $zip_file = $archive_file . '.zip';
            
            if ($zip->open($zip_file, ZipArchive::CREATE) === TRUE) {
                $zip->addFile($archive_file, basename($archive_file));
                $zip->close();
                
                // Delete uncompressed file
                @unlink($archive_file);
                
                return $zip_file;
            }
        }
        
        return $archive_file;
    }
    
    /**
     * Log cleanup statistics
     */
    private static function log_cleanup_stats() {
        $stats = self::get_database_stats();
        
        // Store cleanup stats
        update_option('ipp_audit_last_cleanup_stats', array(
            'timestamp' => current_time('mysql'),
            'database_stats' => $stats
        ));
        
        // Trigger action for other components to hook into
        do_action('ipp_audit_cleanup_completed', $stats);
    }
    
    /**
     * Check if cleanup is needed
     */
    public static function needs_cleanup() {
        $last_cleanup = get_option('ipp_audit_last_cleanup');
        
        if (!$last_cleanup) {
            return true;
        }
        
        $hours_since = (time() - strtotime($last_cleanup)) / 3600;
        
        // Run cleanup if more than 24 hours have passed
        return $hours_since > 24;
    }
    
    /**
     * Get cleanup schedule status
     */
    public static function get_cleanup_status() {
        $next_scheduled = wp_next_scheduled('ipp_audit_cleanup_old_data');
        $last_cleanup = get_option('ipp_audit_last_cleanup');
        $last_stats = get_option('ipp_audit_last_cleanup_stats', array());
        
        return array(
            'next_scheduled' => $next_scheduled ? date('Y-m-d H:i:s', $next_scheduled) : 'Not scheduled',
            'last_cleanup' => $last_cleanup ?: 'Never',
            'last_stats' => $last_stats,
            'needs_cleanup' => self::needs_cleanup()
        );
    }
}