<?php
// File: ipp-performance-audit/admin/class-ipp-audit-admin.php

/**
 * Admin functionality class
 */
class IPP_Audit_Admin {
    
    /**
     * Plugin ID
     */
    private $plugin_name;
    
    /**
     * Plugin version
     */
    private $version;
    
    /**
     * Constructor
     */
    public function __construct($plugin_name, $version) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }
    
    /**
     * Register admin styles
     */
    public function enqueue_styles() {
        $screen = get_current_screen();
        
        // Only load on our plugin pages
        if (strpos($screen->id, 'ipp-audit') !== false) {
            wp_enqueue_style(
                $this->plugin_name,
                IPP_AUDIT_PLUGIN_URL . 'admin/css/ipp-audit-admin.css',
                array(),
                $this->version,
                'all'
            );
            
            // Dashboard specific styles
            if ($screen->id === 'toplevel_page_ipp-audit') {
                wp_enqueue_style(
                    $this->plugin_name . '-dashboard',
                    IPP_AUDIT_PLUGIN_URL . 'admin/css/dashboard.css',
                    array($this->plugin_name),
                    $this->version,
                    'all'
                );
            }
        }
    }
    
    /**
     * Register admin scripts
     */
    public function enqueue_scripts() {
        $screen = get_current_screen();
        
        // Only load on our plugin pages
        if (strpos($screen->id, 'ipp-audit') !== false) {
            // Main admin script
            wp_enqueue_script(
                $this->plugin_name,
                IPP_AUDIT_PLUGIN_URL . 'admin/js/ipp-audit-admin.js',
                array('jquery', 'wp-api'),
                $this->version,
                false
            );
            
            // Dashboard specific scripts
            if ($screen->id === 'toplevel_page_ipp-audit') {
                // Chart.js for visualizations
                wp_enqueue_script(
                    'chartjs',
                    'https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js',
                    array(),
                    '3.9.1',
                    false
                );
                
                wp_enqueue_script(
                    $this->plugin_name . '-dashboard',
                    IPP_AUDIT_PLUGIN_URL . 'admin/js/dashboard.js',
                    array($this->plugin_name, 'chartjs'),
                    $this->version,
                    false
                );
            }
            
            // Localize script
            wp_localize_script($this->plugin_name, 'ipp_audit', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('ipp_audit_nonce'),
                'api_url' => rest_url('ipp-audit/v1'),
                'plugin_url' => IPP_AUDIT_PLUGIN_URL,
                'strings' => array(
                    'confirm_clear' => __('Are you sure you want to clear all audit data?', 'ipp-audit'),
                    'loading' => __('Loading...', 'ipp-audit'),
                    'error' => __('An error occurred', 'ipp-audit')
                )
            ));
        }
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        // Main menu
        add_menu_page(
            __('Performance Audit', 'ipp-audit'),
            __('Performance Audit', 'ipp-audit'),
            'ipp_audit_view_reports',
            'ipp-audit',
            array($this, 'display_dashboard_page'),
            'dashicons-performance',
            65
        );
        
        // Dashboard (same as main)
        add_submenu_page(
            'ipp-audit',
            __('Dashboard', 'ipp-audit'),
            __('Dashboard', 'ipp-audit'),
            'ipp_audit_view_reports',
            'ipp-audit',
            array($this, 'display_dashboard_page')
        );
        
        // Plugin Analysis
        add_submenu_page(
            'ipp-audit',
            __('Plugin Analysis', 'ipp-audit'),
            __('Plugin Analysis', 'ipp-audit'),
            'ipp_audit_view_reports',
            'ipp-audit-plugins',
            array($this, 'display_plugins_page')
        );
        
        // Reports
        add_submenu_page(
            'ipp-audit',
            __('Reports', 'ipp-audit'),
            __('Reports', 'ipp-audit'),
            'ipp_audit_view_reports',
            'ipp-audit-reports',
            array($this, 'display_reports_page')
        );
        
        // Settings
        add_submenu_page(
            'ipp-audit',
            __('Settings', 'ipp-audit'),
            __('Settings', 'ipp-audit'),
            'ipp_audit_manage_settings',
            'ipp-audit-settings',
            array($this, 'display_settings_page')
        );
    }
    
    /**
     * Display dashboard page
     */
    public function display_dashboard_page() {
        // Get data for dashboard
        $summary = $this->get_dashboard_summary();
        $recent_scans = $this->get_recent_scans();
        $recommendations = $this->get_top_recommendations();
        
        include IPP_AUDIT_PLUGIN_DIR . 'admin/views/dashboard.php';
    }
    
    /**
     * Display plugins page
     */
    public function display_plugins_page() {
        // Get plugin performance data
        $plugin_data = IPP_Data_Aggregator::calculate_plugin_impact();
        
        include IPP_AUDIT_PLUGIN_DIR . 'admin/views/plugin-details.php';
    }
    
    /**
     * Display reports page
     */
    public function display_reports_page() {
        // Get available reports
        global $wpdb;
        $table_name = $wpdb->prefix . 'ipp_audit_reports';
        
        $reports = $wpdb->get_results(
            "SELECT * FROM $table_name ORDER BY created_at DESC LIMIT 20",
            ARRAY_A
        );
        
        include IPP_AUDIT_PLUGIN_DIR . 'admin/views/reports.php';
    }
    
    /**
     * Display settings page
     */
    public function display_settings_page() {
        include IPP_AUDIT_PLUGIN_DIR . 'admin/views/settings.php';
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        // General settings
        register_setting('ipp_audit_settings', 'ipp_audit_monitoring_mode');
        register_setting('ipp_audit_settings', 'ipp_audit_sample_rate');
        register_setting('ipp_audit_settings', 'ipp_audit_retention_days');
        
        // Notification settings
        register_setting('ipp_audit_settings', 'ipp_audit_enable_notifications');
        register_setting('ipp_audit_settings', 'ipp_audit_notification_email');
        register_setting('ipp_audit_settings', 'ipp_audit_notification_threshold');
        
        // Module settings
        register_setting('ipp_audit_settings', 'ipp_audit_enabled_modules');
        register_setting('ipp_audit_settings', 'ipp_audit_excluded_plugins');
        
        // Performance settings
        register_setting('ipp_audit_settings', 'ipp_audit_slow_query_threshold');
        
        // Add sections
        add_settings_section(
            'ipp_audit_general',
            __('General Settings', 'ipp-audit'),
            array($this, 'render_general_section'),
            'ipp_audit_settings'
        );
        
        add_settings_section(
            'ipp_audit_notifications',
            __('Notifications', 'ipp-audit'),
            array($this, 'render_notifications_section'),
            'ipp_audit_settings'
        );
        
        // Add fields
        add_settings_field(
            'ipp_audit_monitoring_mode',
            __('Monitoring Mode', 'ipp-audit'),
            array($this, 'render_monitoring_mode_field'),
            'ipp_audit_settings',
            'ipp_audit_general'
        );
        
        add_settings_field(
            'ipp_audit_sample_rate',
            __('Sample Rate', 'ipp-audit'),
            array($this, 'render_sample_rate_field'),
            'ipp_audit_settings',
            'ipp_audit_general'
        );
        
        add_settings_field(
            'ipp_audit_retention_days',
            __('Data Retention', 'ipp-audit'),
            array($this, 'render_retention_days_field'),
            'ipp_audit_settings',
            'ipp_audit_general'
        );
    }
    
    /**
     * Render general section
     */
    public function render_general_section() {
        echo '<p>' . __('Configure general audit settings', 'ipp-audit') . '</p>';
    }
    
    /**
     * Render notifications section
     */
    public function render_notifications_section() {
        echo '<p>' . __('Configure performance alert notifications', 'ipp-audit') . '</p>';
    }
    
    /**
     * Render monitoring mode field
     */
    public function render_monitoring_mode_field() {
        $value = get_option('ipp_audit_monitoring_mode', IPP_AUDIT_MODE_PASSIVE);
        ?>
        <select name="ipp_audit_monitoring_mode">
            <option value="<?php echo IPP_AUDIT_MODE_PASSIVE; ?>" <?php selected($value, IPP_AUDIT_MODE_PASSIVE); ?>>
                <?php _e('Passive (Minimal Impact)', 'ipp-audit'); ?>
            </option>
            <option value="<?php echo IPP_AUDIT_MODE_ACTIVE; ?>" <?php selected($value, IPP_AUDIT_MODE_ACTIVE); ?>>
                <?php _e('Active (Standard Monitoring)', 'ipp-audit'); ?>
            </option>
            <option value="<?php echo IPP_AUDIT_MODE_DIAGNOSTIC; ?>" <?php selected($value, IPP_AUDIT_MODE_DIAGNOSTIC); ?>>
                <?php _e('Diagnostic (Deep Analysis)', 'ipp-audit'); ?>
            </option>
        </select>
        <p class="description"><?php _e('Higher modes provide more data but may impact performance', 'ipp-audit'); ?></p>
        <?php
    }
    
    /**
     * Render sample rate field
     */
    public function render_sample_rate_field() {
        $value = get_option('ipp_audit_sample_rate', 0.1);
        ?>
        <input type="number" name="ipp_audit_sample_rate" value="<?php echo esc_attr($value); ?>" 
               min="0.01" max="1" step="0.01" />
        <p class="description"><?php _e('Percentage of requests to monitor (0.01 = 1%, 1 = 100%)', 'ipp-audit'); ?></p>
        <?php
    }
    
    /**
     * Render retention days field
     */
    public function render_retention_days_field() {
        $value = get_option('ipp_audit_retention_days', 30);
        ?>
        <input type="number" name="ipp_audit_retention_days" value="<?php echo esc_attr($value); ?>" 
               min="1" max="365" />
        <p class="description"><?php _e('Number of days to keep audit data', 'ipp-audit'); ?></p>
        <?php
    }
    
    /**
     * Add dashboard widgets
     */
    public function add_dashboard_widgets() {
        if (!current_user_can('ipp_audit_view_reports')) {
            return;
        }
        
        $widgets = get_option('ipp_audit_dashboard_widgets', array(
            'performance_summary' => true,
            'slowest_plugins' => true
        ));
        
        if ($widgets['performance_summary']) {
            wp_add_dashboard_widget(
                'ipp_audit_performance_summary',
                __('Performance Summary', 'ipp-audit'),
                array($this, 'render_performance_summary_widget')
            );
        }
        
        if ($widgets['slowest_plugins']) {
            wp_add_dashboard_widget(
                'ipp_audit_slowest_plugins',
                __('Slowest Plugins', 'ipp-audit'),
                array($this, 'render_slowest_plugins_widget')
            );
        }
    }
    
    /**
     * Render performance summary widget
     */
    public function render_performance_summary_widget() {
        $summary = $this->get_dashboard_summary();
        include IPP_AUDIT_PLUGIN_DIR . 'admin/views/partials/widget-summary.php';
    }
    
    /**
     * Render slowest plugins widget
     */
    public function render_slowest_plugins_widget() {
        $plugins = IPP_Data_Store::get_plugin_performance(null, 5);
        include IPP_AUDIT_PLUGIN_DIR . 'admin/views/partials/widget-plugins.php';
    }
    
    /**
     * Add admin bar menu
     */
    public function add_admin_bar_menu($wp_admin_bar) {
        if (!current_user_can('ipp_audit_view_reports')) {
            return;
        }
        
        // Get current page metrics
        $metrics = $this->get_current_page_metrics();
        
        $wp_admin_bar->add_node(array(
            'id' => 'ipp-audit',
            'title' => sprintf(
                '<span class="ab-icon dashicons dashicons-performance"></span> %s',
                sprintf(__('Load: %sms', 'ipp-audit'), round($metrics['load_time'] * 1000))
            ),
            'href' => admin_url('admin.php?page=ipp-audit')
        ));
        
        // Add sub-items
        $wp_admin_bar->add_node(array(
            'id' => 'ipp-audit-metrics',
            'parent' => 'ipp-audit',
            'title' => sprintf(
                __('Memory: %s | Queries: %d', 'ipp-audit'),
                size_format($metrics['memory']),
                $metrics['queries']
            )
        ));
        
        $wp_admin_bar->add_node(array(
            'id' => 'ipp-audit-start',
            'parent' => 'ipp-audit',
            'title' => __('Start Diagnostic', 'ipp-audit'),
            'href' => '#',
            'meta' => array(
                'onclick' => 'ippAuditStartDiagnostic(); return false;'
            )
        ));
    }
    
    /**
     * AJAX: Get metrics
     */
    public function ajax_get_metrics() {
        check_ajax_referer('ipp_audit_nonce');
        
        $period = isset($_POST['period']) ? sanitize_text_field($_POST['period']) : 'day';
        $metrics = IPP_Data_Aggregator::aggregate_by_period($period);
        
        wp_send_json_success($metrics);
    }
    
    /**
     * AJAX: Start diagnostic
     */
    public function ajax_start_diagnostic() {
        check_ajax_referer('ipp_audit_nonce');
        
        if (!current_user_can('ipp_audit_manage_settings')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        // Set diagnostic mode
        update_option('ipp_audit_monitoring_mode', IPP_AUDIT_MODE_DIAGNOSTIC);
        set_transient('ipp_audit_active_diagnostic', true, 300);
        
        wp_send_json_success(array(
            'message' => __('Diagnostic mode activated for 5 minutes', 'ipp-audit')
        ));
    }
    
    /**
     * AJAX: Export report
     */
    public function ajax_export_report() {
        check_ajax_referer('ipp_audit_nonce');
        
        if (!current_user_can('ipp_audit_export_data')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        $type = isset($_POST['type']) ? sanitize_text_field($_POST['type']) : 'all';
        $data = IPP_Data_Aggregator::export_aggregated_data($type);
        
        // Generate filename
        $filename = 'ipp-audit-' . $type . '-' . date('Y-m-d-His') . '.json';
        
        // Save to uploads directory
        $upload_dir = wp_upload_dir();
        $file_path = $upload_dir['basedir'] . '/ipp-audit-reports/' . $filename;
        $file_url = $upload_dir['baseurl'] . '/ipp-audit-reports/' . $filename;
        
        file_put_contents($file_path, json_encode($data, JSON_PRETTY_PRINT));
        
        wp_send_json_success(array(
            'url' => $file_url,
            'filename' => $filename
        ));
    }
    
    /**
     * AJAX: Clear data
     */
    public function ajax_clear_data() {
        check_ajax_referer('ipp_audit_nonce');
        
        if (!current_user_can('ipp_audit_manage_settings')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        IPP_Data_Store::cleanup_old_data(0);
        
        wp_send_json_success(array(
            'message' => __('All audit data has been cleared', 'ipp-audit')
        ));
    }
    
    /**
     * Get dashboard summary
     */
    private function get_dashboard_summary() {
        global $wpdb;
        
        $metrics_table = $wpdb->prefix . 'ipp_audit_metrics';
        
        // Get averages for last 24 hours
        $summary = $wpdb->get_row(
            "SELECT 
                AVG(total_load_time) as avg_load_time,
                MAX(total_load_time) as max_load_time,
                AVG(memory_peak) as avg_memory,
                AVG(query_count) as avg_queries,
                COUNT(*) as total_requests
            FROM $metrics_table
            WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 24 HOUR)",
            ARRAY_A
        );
        
        // Get plugin count
        $summary['active_plugins'] = count(get_option('active_plugins', array()));
        
        // Get recommendations count
        $rec_table = $wpdb->prefix . 'ipp_audit_recommendations';
        $summary['open_recommendations'] = $wpdb->get_var(
            "SELECT COUNT(*) FROM $rec_table WHERE is_resolved = 0"
        );
        
        return $summary;
    }
    
    /**
     * Get recent scans
     */
    private function get_recent_scans() {
        return IPP_Data_Store::get_metrics(
            date('Y-m-d H:i:s', strtotime('-24 hours')),
            null,
            null
        );
    }
    
    /**
     * Get top recommendations
     */
    private function get_top_recommendations() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_recommendations';
        
        return $wpdb->get_results(
            "SELECT * FROM $table_name 
            WHERE is_resolved = 0 
            ORDER BY impact_score DESC, severity DESC 
            LIMIT 5",
            ARRAY_A
        );
    }
    
    /**
     * Get current page metrics
     */
    private function get_current_page_metrics() {
        return array(
            'load_time' => microtime(true) - (defined('WP_START_TIMESTAMP') ? WP_START_TIMESTAMP : $_SERVER['REQUEST_TIME_FLOAT']),
            'memory' => memory_get_usage(true),
            'queries' => get_num_queries()
        );
    }
}