<?php
/**
 * File: /api/endpoints/class-endpoint-control.php
 * Monitoring Control Endpoint
 */

namespace IPPAudit\API\Endpoints;

use WP_REST_Controller;
use WP_REST_Response;
use WP_REST_Request;
use WP_Error;

class Endpoint_Control extends WP_REST_Controller {
    
    protected $namespace = 'ipp-audit/v1';
    protected $rest_base = 'control';
    
    public function register_routes() {
        register_rest_route($this->namespace, '/' . $this->rest_base . '/status', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'           => [$this, 'get_status'],
                'permission_callback' => [$this, 'control_permissions_check'],
            ],
        ]);
        
        register_rest_route($this->namespace, '/' . $this->rest_base . '/start', [
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'           => [$this, 'start_monitoring'],
                'permission_callback' => [$this, 'control_permissions_check'],
                'args'               => $this->get_start_args(),
            ],
        ]);
        
        register_rest_route($this->namespace, '/' . $this->rest_base . '/stop', [
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'           => [$this, 'stop_monitoring'],
                'permission_callback' => [$this, 'control_permissions_check'],
            ],
        ]);
        
        register_rest_route($this->namespace, '/' . $this->rest_base . '/reset', [
            [
                'methods'             => \WP_REST_Server::DELETABLE,
                'callback'           => [$this, 'reset_data'],
                'permission_callback' => [$this, 'control_permissions_check'],
                'args'               => $this->get_reset_args(),
            ],
        ]);
        
        register_rest_route($this->namespace, '/' . $this->rest_base . '/configure', [
            [
                'methods'             => \WP_REST_Server::EDITABLE,
                'callback'           => [$this, 'configure_monitoring'],
                'permission_callback' => [$this, 'control_permissions_check'],
                'args'               => $this->get_configure_args(),
            ],
        ]);
    }
    
    public function get_status($request) {
        $status = get_option('ipp_audit_status', [
            'active' => false,
            'mode' => 'passive',
            'started_at' => null,
            'modules' => [],
        ]);
        
        // Add real-time information
        $status['current_memory'] = memory_get_usage(true);
        $status['peak_memory'] = memory_get_peak_usage(true);
        $status['database_queries'] = get_num_queries();
        $status['execution_time'] = timer_stop(0, 3);
        
        // Get module statuses
        $modules = [
            'plugins' => $this->is_module_active('plugins'),
            'database' => $this->is_module_active('database'),
            'assets' => $this->is_module_active('assets'),
            'ajax' => $this->is_module_active('ajax'),
            'cache' => $this->is_module_active('cache'),
        ];
        
        $status['modules'] = $modules;
        
        // Get data statistics
        $status['statistics'] = $this->get_statistics();
        
        return new WP_REST_Response($status, 200);
    }
    
    public function start_monitoring($request) {
        $mode = $request->get_param('mode');
        $modules = $request->get_param('modules');
        $duration = $request->get_param('duration');
        
        // Check if already running
        $current_status = get_option('ipp_audit_status', []);
        if (!empty($current_status['active'])) {
            return new WP_Error('already_running', 'Monitoring is already active', ['status' => 409]);
        }
        
        // Configure monitoring settings
        $settings = [
            'active' => true,
            'mode' => $mode,
            'started_at' => current_time('mysql'),
            'modules' => $modules,
            'user_id' => get_current_user_id(),
        ];
        
        // If duration is specified, schedule automatic stop
        if ($duration) {
            $stop_time = time() + ($duration * 60); // Duration in minutes
            wp_schedule_single_event($stop_time, 'ipp_audit_auto_stop');
            $settings['scheduled_stop'] = $stop_time;
        }
        
        // Save status
        update_option('ipp_audit_status', $settings);
        
        // Activate modules
        foreach ($modules as $module) {
            $this->activate_module($module, $mode);
        }
        
        // Clear any existing cache
        $this->clear_monitoring_cache();
        
        // Log start event
        $this->log_event('monitoring_started', [
            'mode' => $mode,
            'modules' => $modules,
            'duration' => $duration,
        ]);
        
        return new WP_REST_Response([
            'status' => 'started',
            'mode' => $mode,
            'modules' => $modules,
            'started_at' => $settings['started_at'],
            'scheduled_stop' => isset($settings['scheduled_stop']) ? date('Y-m-d H:i:s', $settings['scheduled_stop']) : null,
        ], 200);
    }
    
    public function stop_monitoring($request) {
        $current_status = get_option('ipp_audit_status', []);
        
        if (empty($current_status['active'])) {
            return new WP_Error('not_running', 'Monitoring is not active', ['status' => 409]);
        }
        
        // Deactivate all modules
        if (!empty($current_status['modules'])) {
            foreach ($current_status['modules'] as $module) {
                $this->deactivate_module($module);
            }
        }
        
        // Calculate monitoring duration
        $started_at = strtotime($current_status['started_at']);
        $duration = time() - $started_at;
        
        // Update status
        $current_status['active'] = false;
        $current_status['stopped_at'] = current_time('mysql');
        $current_status['last_duration'] = $duration;
        
        update_option('ipp_audit_status', $current_status);
        
        // Cancel any scheduled stop
        if (!empty($current_status['scheduled_stop'])) {
            wp_clear_scheduled_hook('ipp_audit_auto_stop');
        }
        
        // Generate summary report
        $summary = $this->generate_monitoring_summary($started_at, time());
        
        // Log stop event
        $this->log_event('monitoring_stopped', [
            'duration' => $duration,
            'summary' => $summary,
        ]);
        
        return new WP_REST_Response([
            'status' => 'stopped',
            'duration' => $duration,
            'stopped_at' => $current_status['stopped_at'],
            'summary' => $summary,
        ], 200);
    }
    
    public function reset_data($request) {
        global $wpdb;
        
        $data_types = $request->get_param('data_types');
        $confirm = $request->get_param('confirm');
        
        if (!$confirm) {
            return new WP_Error('confirmation_required', 'Please confirm data deletion', ['status' => 400]);
        }
        
        $tables_map = [
            'metrics' => 'ipp_audit_metrics',
            'plugins' => 'ipp_audit_plugin_metrics',
            'database' => 'ipp_audit_query_log',
            'assets' => 'ipp_audit_assets',
            'ajax' => 'ipp_audit_ajax',
            'cache' => 'ipp_audit_cache_metrics',
            'logs' => 'ipp_audit_logs',
        ];
        
        $cleared = [];
        
        foreach ($data_types as $type) {
            if (isset($tables_map[$type])) {
                $table = $wpdb->prefix . $tables_map[$type];
                $result = $wpdb->query("TRUNCATE TABLE {$table}");
                
                if ($result !== false) {
                    $cleared[] = $type;
                }
            }
        }
        
        // Clear transients
        $this->clear_monitoring_cache();
        
        // Log reset event
        $this->log_event('data_reset', [
            'types' => $cleared,
            'user_id' => get_current_user_id(),
        ]);
        
        return new WP_REST_Response([
            'status' => 'success',
            'cleared' => $cleared,
            'timestamp' => current_time('mysql'),
        ], 200);
    }
    
    public function configure_monitoring($request) {
        $config = $request->get_params();
        
        // Validate configuration
        $valid_settings = [
            'sample_rate',
            'max_query_time',
            'memory_threshold',
            'slow_query_threshold',
            'ajax_tracking',
            'asset_tracking',
            'cache_tracking',
            'debug_mode',
        ];
        
        $settings = [];
        foreach ($valid_settings as $setting) {
            if (isset($config[$setting])) {
                $settings[$setting] = $config[$setting];
            }
        }
        
        // Update configuration
        $current_config = get_option('ipp_audit_config', []);
        $updated_config = array_merge($current_config, $settings);
        update_option('ipp_audit_config', $updated_config);
        
        // Apply immediate changes if monitoring is active
        $status = get_option('ipp_audit_status', []);
        if (!empty($status['active'])) {
            $this->apply_configuration_changes($settings);
        }
        
        return new WP_REST_Response([
            'status' => 'configured',
            'settings' => $updated_config,
            'applied' => !empty($status['active']),
        ], 200);
    }
    
    protected function is_module_active($module) {
        $status = get_option('ipp_audit_status', []);
        return !empty($status['active']) && in_array($module, $status['modules'] ?? []);
    }
    
    protected function activate_module($module, $mode) {
        switch ($module) {
            case 'plugins':
                add_action('plugins_loaded', ['IPPAudit\Modules\Profiler\Plugin_Profiler', 'init'], 1);
                break;
            case 'database':
                add_filter('query', ['IPPAudit\Modules\Database\Query_Monitor', 'log_query'], 10, 1);
                break;
            case 'assets':
                add_action('wp_enqueue_scripts', ['IPPAudit\Modules\Assets\Asset_Scanner', 'scan'], 999);
                add_action('admin_enqueue_scripts', ['IPPAudit\Modules\Assets\Asset_Scanner', 'scan'], 999);
                break;
            case 'ajax':
                add_action('wp_ajax_nopriv_*', ['IPPAudit\Modules\Ajax\Ajax_Tracker', 'track'], 1);
                add_action('wp_ajax_*', ['IPPAudit\Modules\Ajax\Ajax_Tracker', 'track'], 1);
                break;
            case 'cache':
                add_action('init', ['IPPAudit\Modules\Cache\Cache_Compatibility', 'init']);
                break;
        }
    }
    
    protected function deactivate_module($module) {
        switch ($module) {
            case 'plugins':
                remove_action('plugins_loaded', ['IPPAudit\Modules\Profiler\Plugin_Profiler', 'init'], 1);
                break;
            case 'database':
                remove_filter('query', ['IPPAudit\Modules\Database\Query_Monitor', 'log_query'], 10);
                break;
            case 'assets':
                remove_action('wp_enqueue_scripts', ['IPPAudit\Modules\Assets\Asset_Scanner', 'scan'], 999);
                remove_action('admin_enqueue_scripts', ['IPPAudit\Modules\Assets\Asset_Scanner', 'scan'], 999);
                break;
            case 'ajax':
                remove_action('wp_ajax_nopriv_*', ['IPPAudit\Modules\Ajax\Ajax_Tracker', 'track'], 1);
                remove_action('wp_ajax_*', ['IPPAudit\Modules\Ajax\Ajax_Tracker', 'track'], 1);
                break;
            case 'cache':
                // Cache module cleanup
                break;
        }
    }
    
    protected function get_statistics() {
        global $wpdb;
        
        $stats = [];
        
        $tables = [
            'metrics' => 'ipp_audit_metrics',
            'plugins' => 'ipp_audit_plugin_metrics',
            'queries' => 'ipp_audit_query_log',
            'assets' => 'ipp_audit_assets',
            'ajax' => 'ipp_audit_ajax',
        ];
        
        foreach ($tables as $key => $table) {
            $table_name = $wpdb->prefix . $table;
            $count = $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}");
            $stats[$key . '_count'] = (int) $count;
            
            // Get size
            $size = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT 
                        ROUND(((data_length + index_length) / 1024 / 1024), 2) AS size_mb
                     FROM information_schema.TABLES 
                     WHERE table_schema = %s 
                     AND table_name = %s",
                    DB_NAME,
                    $table_name
                )
            );
            $stats[$key . '_size_mb'] = (float) $size;
        }
        
        return $stats;
    }
    
    protected function generate_monitoring_summary($start_time, $end_time) {
        global $wpdb;
        
        $summary = [
            'duration_seconds' => $end_time - $start_time,
            'period' => [
                'start' => date('Y-m-d H:i:s', $start_time),
                'end' => date('Y-m-d H:i:s', $end_time),
            ],
        ];
        
        // Get plugin metrics summary
        $plugin_table = $wpdb->prefix . 'ipp_audit_plugin_metrics';
        $summary['plugins'] = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT 
                    plugin_name,
                    COUNT(*) as executions,
                    AVG(load_time) as avg_load_time,
                    MAX(load_time) as max_load_time,
                    AVG(memory_usage) as avg_memory
                 FROM {$plugin_table}
                 WHERE created_at BETWEEN %s AND %s
                 GROUP BY plugin_name
                 ORDER BY avg_load_time DESC
                 LIMIT 10",
                date('Y-m-d H:i:s', $start_time),
                date('Y-m-d H:i:s', $end_time)
            )
        );
        
        // Get query metrics summary
        $query_table = $wpdb->prefix . 'ipp_audit_query_log';
        $summary['database'] = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT 
                    COUNT(*) as total_queries,
                    AVG(query_time) as avg_query_time,
                    MAX(query_time) as max_query_time,
                    SUM(CASE WHEN query_time > 0.05 THEN 1 ELSE 0 END) as slow_queries
                 FROM {$query_table}
                 WHERE created_at BETWEEN %s AND %s",
                date('Y-m-d H:i:s', $start_time),
                date('Y-m-d H:i:s', $end_time)
            )
        );
        
        return $summary;
    }
    
    protected function clear_monitoring_cache() {
        // Clear object cache groups
        wp_cache_delete_group('ipp_audit');
        
        // Clear transients
        global $wpdb;
        $wpdb->query(
            "DELETE FROM {$wpdb->options} 
             WHERE option_name LIKE '_transient_ipp_audit_%' 
             OR option_name LIKE '_transient_timeout_ipp_audit_%'"
        );
    }
    
    protected function apply_configuration_changes($settings) {
        // Apply configuration changes to active monitoring
        foreach ($settings as $key => $value) {
            switch ($key) {
                case 'debug_mode':
                    if ($value) {
                        define('IPP_AUDIT_DEBUG', true);
                    }
                    break;
                case 'sample_rate':
                    update_option('ipp_audit_sample_rate', $value);
                    break;
                // Add more configuration applications as needed
            }
        }
    }
    
    protected function log_event($event_type, $data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ipp_audit_logs';
        
        $wpdb->insert(
            $table,
            [
                'event_type' => $event_type,
                'event_data' => wp_json_encode($data),
                'user_id' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ],
            ['%s', '%s', '%d', '%s']
        );
    }
    
    public function get_start_args() {
        return [
            'mode' => [
                'required'    => true,
                'type'        => 'string',
                'enum'        => ['passive', 'active', 'debug'],
                'description' => 'Monitoring mode',
            ],
            'modules' => [
                'required'    => true,
                'type'        => 'array',
                'items'       => [
                    'type' => 'string',
                    'enum' => ['plugins', 'database', 'assets', 'ajax', 'cache'],
                ],
                'description' => 'Modules to activate',
            ],
            'duration' => [
                'type'        => 'integer',
                'description' => 'Auto-stop after X minutes',
                'minimum'     => 1,
                'maximum'     => 1440, // 24 hours
            ],
        ];
    }
    
    public function get_reset_args() {
        return [
            'data_types' => [
                'required'    => true,
                'type'        => 'array',
                'items'       => [
                    'type' => 'string',
                    'enum' => ['metrics', 'plugins', 'database', 'assets', 'ajax', 'cache', 'logs'],
                ],
                'description' => 'Types of data to reset',
            ],
            'confirm' => [
                'required'    => true,
                'type'        => 'boolean',
                'description' => 'Confirmation flag',
            ],
        ];
    }
    
    public function get_configure_args() {
        return [
            'sample_rate' => [
                'type'        => 'number',
                'minimum'     => 0.01,
                'maximum'     => 1,
                'description' => 'Sampling rate (0.01 to 1)',
            ],
            'max_query_time' => [
                'type'        => 'number',
                'description' => 'Maximum query time to log (seconds)',
            ],
            'memory_threshold' => [
                'type'        => 'integer',
                'description' => 'Memory usage threshold (MB)',
            ],
            'slow_query_threshold' => [
                'type'        => 'number',
                'description' => 'Slow query threshold (seconds)',
            ],
            'ajax_tracking' => [
                'type'        => 'boolean',
                'description' => 'Enable AJAX tracking',
            ],
            'asset_tracking' => [
                'type'        => 'boolean',
                'description' => 'Enable asset tracking',
            ],
            'cache_tracking' => [
                'type'        => 'boolean',
                'description' => 'Enable cache tracking',
            ],
            'debug_mode' => [
                'type'        => 'boolean',
                'description' => 'Enable debug mode',
            ],
        ];
    }
    
    public function control_permissions_check($request) {
        return current_user_can('manage_options');
    }
}