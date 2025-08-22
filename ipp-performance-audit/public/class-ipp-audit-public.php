<?php
// File: ipp-performance-audit/public/class-ipp-audit-public.php

/**
 * Public-facing functionality
 */
class IPP_Audit_Public {
    
    /**
     * Plugin ID
     */
    private $plugin_name;
    
    /**
     * Plugin version
     */
    private $version;
    
    /**
     * Performance metrics
     */
    private $metrics = array();
    
    /**
     * Constructor
     */
    public function __construct($plugin_name, $version) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
        
        $this->init_metrics();
    }
    
    /**
     * Initialize metrics collection
     */
    private function init_metrics() {
        $this->metrics = array(
            'start_time' => defined('WP_START_TIMESTAMP') ? WP_START_TIMESTAMP : $_SERVER['REQUEST_TIME_FLOAT'],
            'start_memory' => memory_get_usage(true),
            'marks' => array()
        );
    }
    
    /**
     * Enqueue public scripts
     */
    public function enqueue_scripts() {
        // Only load in diagnostic mode
        $mode = get_option('ipp_audit_monitoring_mode', IPP_AUDIT_MODE_PASSIVE);
        
        if ($mode >= IPP_AUDIT_MODE_ACTIVE) {
            wp_enqueue_script(
                $this->plugin_name . '-beacon',
                IPP_AUDIT_PLUGIN_URL . 'public/js/ipp-audit-beacon.js',
                array(),
                $this->version,
                true
            );
            
            // Pass data to JavaScript
            wp_localize_script($this->plugin_name . '-beacon', 'ippAuditBeacon', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'apiUrl' => rest_url('ipp-audit/v1'),
                'nonce' => wp_create_nonce('ipp_audit_beacon'),
                'mode' => $mode,
                'requestId' => IPP_Data_Store::get_request_id(),
                'pageType' => IPP_Audit_Constants::get_current_page_type()
            ));
        }
    }
    
    /**
     * Output performance metrics in footer
     */
    public function output_performance_metrics() {
        // Only output for administrators or in diagnostic mode
        if (!current_user_can('ipp_audit_view_reports')) {
            $mode = get_option('ipp_audit_monitoring_mode', IPP_AUDIT_MODE_PASSIVE);
            if ($mode != IPP_AUDIT_MODE_DIAGNOSTIC) {
                return;
            }
        }
        
        $this->metrics['end_time'] = microtime(true);
        $this->metrics['end_memory'] = memory_get_usage(true);
        $this->metrics['peak_memory'] = memory_get_peak_usage(true);
        $this->metrics['queries'] = get_num_queries();
        
        // Calculate totals
        $load_time = $this->metrics['end_time'] - $this->metrics['start_time'];
        $memory_used = $this->metrics['end_memory'] - $this->metrics['start_memory'];
        
        // Output metrics as JSON for JavaScript consumption
        ?>
        <script type="application/json" id="ipp-audit-metrics">
        <?php echo json_encode(array(
            'loadTime' => $load_time,
            'loadTimeMs' => round($load_time * 1000, 2),
            'memoryUsed' => $memory_used,
            'memoryUsedMb' => round($memory_used / 1048576, 2),
            'peakMemory' => $this->metrics['peak_memory'],
            'peakMemoryMb' => round($this->metrics['peak_memory'] / 1048576, 2),
            'queries' => $this->metrics['queries'],
            'requestId' => IPP_Data_Store::get_request_id(),
            'pageType' => IPP_Audit_Constants::get_current_page_type(),
            'timestamp' => current_time('mysql')
        )); ?>
        </script>
        <?php
        
        // Output visual indicator if in diagnostic mode
        $mode = get_option('ipp_audit_monitoring_mode', IPP_AUDIT_MODE_PASSIVE);
        if ($mode == IPP_AUDIT_MODE_DIAGNOSTIC && current_user_can('ipp_audit_view_reports')) {
            $this->output_diagnostic_bar($load_time, $memory_used);
        }
    }
    
    /**
     * Output diagnostic bar
     */
    private function output_diagnostic_bar($load_time, $memory_used) {
        $rating = IPP_Audit_Constants::get_performance_rating($load_time, 'load_time');
        $color = $this->get_rating_color($rating);
        
        ?>
        <div id="ipp-audit-diagnostic-bar" style="
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: <?php echo esc_attr($color); ?>;
            color: white;
            padding: 10px;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            font-size: 13px;
            z-index: 99999;
            box-shadow: 0 -2px 10px rgba(0,0,0,0.1);
        ">
            <div style="max-width: 1200px; margin: 0 auto; display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <strong>IPP Performance Audit - Diagnostic Mode</strong>
                </div>
                <div style="display: flex; gap: 20px;">
                    <span>⏱️ Load: <?php echo round($load_time * 1000, 2); ?>ms</span>
                    <span>💾 Memory: <?php echo round($memory_used / 1048576, 2); ?>MB</span>
                    <span>🗄️ Queries: <?php echo $this->metrics['queries']; ?></span>
                    <span>📊 Rating: <?php echo strtoupper($rating); ?></span>
                </div>
                <div>
                    <button onclick="document.getElementById('ipp-audit-diagnostic-bar').style.display='none';" 
                            style="background: rgba(255,255,255,0.2); border: none; color: white; padding: 5px 10px; cursor: pointer; border-radius: 3px;">
                        ✕ Close
                    </button>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Get rating color
     */
    private function get_rating_color($rating) {
        switch ($rating) {
            case 'excellent':
                return '#22c55e'; // green
            case 'good':
                return '#84cc16'; // lime
            case 'average':
                return '#eab308'; // yellow
            case 'poor':
                return '#f97316'; // orange
            case 'critical':
                return '#ef4444'; // red
            default:
                return '#6b7280'; // gray
        }
    }
    
    /**
     * Collect final metrics
     */
    public function collect_final_metrics() {
        // Flush any remaining batch data
        IPP_Data_Store::flush_batch();
        
        // Collect final metrics
        $final_metrics = array(
            'total_load_time' => microtime(true) - $this->metrics['start_time'],
            'memory_peak' => memory_get_peak_usage(true) / 1048576,
            'memory_usage' => memory_get_usage(true) / 1048576,
            'query_count' => get_num_queries(),
            'query_time' => $this->calculate_query_time(),
            'asset_count' => $this->count_assets()
        );
        
        // Save metrics
        IPP_Data_Store::save_metrics($final_metrics);
        
        // Send beacon if configured
        if (get_option('ipp_audit_send_beacon', false)) {
            $this->send_performance_beacon($final_metrics);
        }
    }
    
    /**
     * Calculate total query time
     */
    private function calculate_query_time() {
        global $wpdb;
        
        $total_time = 0;
        
        if (defined('SAVEQUERIES') && SAVEQUERIES && !empty($wpdb->queries)) {
            foreach ($wpdb->queries as $query) {
                $total_time += $query[1];
            }
        }
        
        return $total_time;
    }
    
    /**
     * Count loaded assets
     */
    private function count_assets() {
        global $wp_scripts, $wp_styles;
        
        $count = 0;
        
        if (isset($wp_scripts->done)) {
            $count += count($wp_scripts->done);
        }
        
        if (isset($wp_styles->done)) {
            $count += count($wp_styles->done);
        }
        
        return $count;
    }
    
    /**
     * Send performance beacon
     */
    private function send_performance_beacon($metrics) {
        // This would typically send data to an external monitoring service
        // For now, we'll just log it
        
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('IPP Audit Performance Beacon: ' . json_encode($metrics));
        }
    }
    
    /**
     * Handle AJAX beacon data
     */
    public function handle_beacon_data() {
        check_ajax_referer('ipp_audit_beacon', 'nonce');
        
        $data = json_decode(stripslashes($_POST['data']), true);
        
        if (!$data) {
            wp_send_json_error('Invalid data');
        }
        
        // Process client-side performance data
        if (isset($data['navigation'])) {
            $this->process_navigation_timing($data['navigation']);
        }
        
        if (isset($data['resources'])) {
            $this->process_resource_timing($data['resources']);
        }
        
        if (isset($data['paint'])) {
            $this->process_paint_timing($data['paint']);
        }
        
        if (isset($data['vitals'])) {
            $this->process_web_vitals($data['vitals']);
        }
        
        wp_send_json_success('Data received');
    }
    
    /**
     * Process navigation timing data
     */
    private function process_navigation_timing($data) {
        // Store navigation timing metrics
        set_transient('ipp_audit_nav_timing_' . IPP_Data_Store::get_request_id(), $data, 300);
        
        // Calculate key metrics
        $metrics = array(
            'dns_time' => $data['domainLookupEnd'] - $data['domainLookupStart'],
            'tcp_time' => $data['connectEnd'] - $data['connectStart'],
            'ttfb' => $data['responseStart'] - $data['requestStart'],
            'download_time' => $data['responseEnd'] - $data['responseStart'],
            'dom_processing' => $data['domComplete'] - $data['domLoading'],
            'onload_time' => $data['loadEventEnd'] - $data['loadEventStart']
        );
        
        // Check for performance issues
        if ($metrics['ttfb'] > 600) {
            IPP_Data_Store::save_recommendation(array(
                'type' => 'slow_ttfb',
                'severity' => 'high',
                'title' => 'Slow Time to First Byte',
                'description' => sprintf(
                    'TTFB is %.2fms. This indicates server response time issues. Consider server optimization or caching.',
                    $metrics['ttfb']
                ),
                'impact_score' => min(100, $metrics['ttfb'] / 10),
                'fix_difficulty' => 'medium'
            ));
        }
    }
    
    /**
     * Process resource timing data
     */
    private function process_resource_timing($resources) {
        $slow_resources = array();
        $large_resources = array();
        
        foreach ($resources as $resource) {
            $duration = $resource['responseEnd'] - $resource['startTime'];
            
            // Track slow resources (> 1 second)
            if ($duration > 1000) {
                $slow_resources[] = array(
                    'name' => $resource['name'],
                    'type' => $resource['initiatorType'],
                    'duration' => $duration,
                    'size' => $resource['transferSize']
                );
            }
            
            // Track large resources (> 500KB)
            if ($resource['transferSize'] > 512000) {
                $large_resources[] = array(
                    'name' => $resource['name'],
                    'type' => $resource['initiatorType'],
                    'size' => $resource['transferSize'],
                    'duration' => $duration
                );
            }
        }
        
        // Generate recommendations for slow resources
        if (count($slow_resources) > 0) {
            IPP_Data_Store::save_recommendation(array(
                'type' => 'slow_resources',
                'severity' => 'medium',
                'title' => 'Slow Loading Resources',
                'description' => sprintf(
                    '%d resources are taking over 1 second to load. Consider optimizing or lazy-loading these resources.',
                    count($slow_resources)
                ),
                'impact_score' => min(100, count($slow_resources) * 20),
                'fix_difficulty' => 'medium',
                'data' => $slow_resources
            ));
        }
        
        // Generate recommendations for large resources
        if (count($large_resources) > 0) {
            IPP_Data_Store::save_recommendation(array(
                'type' => 'large_resources',
                'severity' => 'medium',
                'title' => 'Large Resource Files',
                'description' => sprintf(
                    '%d resources are over 500KB. Consider compressing or optimizing these files.',
                    count($large_resources)
                ),
                'impact_score' => min(100, array_sum(array_column($large_resources, 'size')) / 100000),
                'fix_difficulty' => 'easy',
                'data' => $large_resources
            ));
        }
    }
    
    /**
     * Process paint timing data
     */
    private function process_paint_timing($data) {
        // Check First Contentful Paint
        if (isset($data['first-contentful-paint']) && $data['first-contentful-paint'] > 2500) {
            IPP_Data_Store::save_recommendation(array(
                'type' => 'slow_fcp',
                'severity' => 'high',
                'title' => 'Slow First Contentful Paint',
                'description' => sprintf(
                    'First Contentful Paint is %.2fms. Users are waiting too long to see content. Target is under 1.8 seconds.',
                    $data['first-contentful-paint']
                ),
                'impact_score' => min(100, $data['first-contentful-paint'] / 50),
                'fix_difficulty' => 'medium'
            ));
        }
    }
    
    /**
     * Process Web Vitals data
     */
    private function process_web_vitals($vitals) {
        // Check Largest Contentful Paint
        if (isset($vitals['lcp']) && $vitals['lcp'] > 2500) {
            IPP_Data_Store::save_recommendation(array(
                'type' => 'poor_lcp',
                'severity' => 'high',
                'title' => 'Poor Largest Contentful Paint',
                'description' => sprintf(
                    'LCP is %.2fms. This is above the recommended 2.5 seconds. Optimize your largest content element.',
                    $vitals['lcp']
                ),
                'impact_score' => min(100, $vitals['lcp'] / 50),
                'fix_difficulty' => 'medium'
            ));
        }
        
        // Check First Input Delay
        if (isset($vitals['fid']) && $vitals['fid'] > 100) {
            IPP_Data_Store::save_recommendation(array(
                'type' => 'poor_fid',
                'severity' => 'high',
                'title' => 'Poor First Input Delay',
                'description' => sprintf(
                    'FID is %.2fms. Users are experiencing delays when interacting. Target is under 100ms.',
                    $vitals['fid']
                ),
                'impact_score' => min(100, $vitals['fid'] / 5),
                'fix_difficulty' => 'hard'
            ));
        }
        
        // Check Cumulative Layout Shift
        if (isset($vitals['cls']) && $vitals['cls'] > 0.1) {
            IPP_Data_Store::save_recommendation(array(
                'type' => 'poor_cls',
                'severity' => 'medium',
                'title' => 'Poor Cumulative Layout Shift',
                'description' => sprintf(
                    'CLS score is %.3f. Content is shifting too much during load. Target is under 0.1.',
                    $vitals['cls']
                ),
                'impact_score' => min(100, $vitals['cls'] * 200),
                'fix_difficulty' => 'medium'
            ));
        }
    }
}