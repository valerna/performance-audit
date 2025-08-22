<?php
// File: ipp-performance-audit/api/class-ipp-audit-api.php

/**
 * REST API functionality
 */
class IPP_Audit_API {
    
    /**
     * Plugin ID
     */
    private $plugin_name;
    
    /**
     * Plugin version
     */
    private $version;
    
    /**
     * API namespace
     */
    private $namespace;
    
    /**
     * Constructor
     */
    public function __construct($plugin_name, $version) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
        $this->namespace = 'ipp-audit/v1';
    }
    
    /**
     * Register REST API routes
     */
    public function register_routes() {
        // Metrics endpoints
        register_rest_route($this->namespace, '/metrics', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'get_metrics'),
                'permission_callback' => array($this, 'check_read_permission'),
                'args' => $this->get_metrics_args()
            )
        ));
        
        register_rest_route($this->namespace, '/metrics/summary', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'get_metrics_summary'),
                'permission_callback' => array($this, 'check_read_permission')
            )
        ));
        
        // Plugin performance endpoints
        register_rest_route($this->namespace, '/plugins', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'get_plugin_performance'),
                'permission_callback' => array($this, 'check_read_permission')
            )
        ));
        
        register_rest_route($this->namespace, '/plugins/(?P<plugin>[a-zA-Z0-9\-_]+)', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'get_single_plugin_performance'),
                'permission_callback' => array($this, 'check_read_permission'),
                'args' => array(
                    'plugin' => array(
                        'required' => true,
                        'validate_callback' => function($param) {
                            return is_string($param);
                        }
                    )
                )
            )
        ));
        
        // Recommendations endpoints
        register_rest_route($this->namespace, '/recommendations', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'get_recommendations'),
                'permission_callback' => array($this, 'check_read_permission'),
                'args' => array(
                    'severity' => array(
                        'default' => null,
                        'validate_callback' => function($param) {
                            return in_array($param, array('critical', 'high', 'medium', 'low'));
                        }
                    ),
                    'resolved' => array(
                        'default' => false,
                        'validate_callback' => function($param) {
                            return is_bool($param);
                        }
                    )
                )
            ),
            array(
                'methods' => WP_REST_Server::EDITABLE,
                'callback' => array($this, 'update_recommendation'),
                'permission_callback' => array($this, 'check_write_permission')
            )
        ));
        
        // Reports endpoints
        register_rest_route($this->namespace, '/reports', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'get_reports'),
                'permission_callback' => array($this, 'check_read_permission')
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'create_report'),
                'permission_callback' => array($this, 'check_write_permission'),
                'args' => array(
                    'type' => array(
                        'required' => true,
                        'validate_callback' => function($param) {
                            return array_key_exists($param, IPP_Audit_Constants::REPORT_TYPES);
                        }
                    ),
                    'title' => array(
                        'required' => true,
                        'sanitize_callback' => 'sanitize_text_field'
                    )
                )
            )
        ));
        
        // Analysis endpoints
        register_rest_route($this->namespace, '/analyze', array(
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'run_analysis'),
                'permission_callback' => array($this, 'check_write_permission'),
                'args' => array(
                    'type' => array(
                        'default' => 'full',
                        'validate_callback' => function($param) {
                            return in_array($param, array('full', 'plugins', 'queries', 'assets', 'quick'));
                        }
                    )
                )
            )
        ));
        
        // Settings endpoints
        register_rest_route($this->namespace, '/settings', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'get_settings'),
                'permission_callback' => array($this, 'check_admin_permission')
            ),
            array(
                'methods' => WP_REST_Server::EDITABLE,
                'callback' => array($this, 'update_settings'),
                'permission_callback' => array($this, 'check_admin_permission')
            )
        ));
        
        // Data management endpoints
        register_rest_route($this->namespace, '/data/export', array(
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'export_data'),
                'permission_callback' => array($this, 'check_admin_permission'),
                'args' => array(
                    'format' => array(
                        'default' => 'json',
                        'validate_callback' => function($param) {
                            return in_array($param, array('json', 'csv'));
                        }
                    ),
                    'type' => array(
                        'default' => 'all',
                        'validate_callback' => function($param) {
                            return in_array($param, array('all', 'metrics', 'plugins', 'queries', 'assets'));
                        }
                    )
                )
            )
        ));
        
        register_rest_route($this->namespace, '/data/cleanup', array(
            array(
                'methods' => WP_REST_Server::DELETABLE,
                'callback' => array($this, 'cleanup_data'),
                'permission_callback' => array($this, 'check_admin_permission'),
                'args' => array(
                    'days' => array(
                        'default' => 30,
                        'validate_callback' => function($param) {
                            return is_numeric($param) && $param >= 0;
                        }
                    )
                )
            )
        ));
        
        // Real-time monitoring endpoints
        register_rest_route($this->namespace, '/monitor/start', array(
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'start_monitoring'),
                'permission_callback' => array($this, 'check_admin_permission'),
                'args' => array(
                    'duration' => array(
                        'default' => 300,
                        'validate_callback' => function($param) {
                            return is_numeric($param) && $param > 0 && $param <= 3600;
                        }
                    )
                )
            )
        ));
        
        register_rest_route($this->namespace, '/monitor/stop', array(
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'stop_monitoring'),
                'permission_callback' => array($this, 'check_admin_permission')
            )
        ));
        
        register_rest_route($this->namespace, '/monitor/status', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'get_monitoring_status'),
                'permission_callback' => array($this, 'check_read_permission')
            )
        ));
    }
    
    /**
     * Get metrics arguments
     */
    private function get_metrics_args() {
        return array(
            'period' => array(
                'default' => 'day',
                'validate_callback' => function($param) {
                    return in_array($param, array('hour', 'day', 'week', 'month'));
                }
            ),
            'start_date' => array(
                'default' => date('Y-m-d', strtotime('-7 days')),
                'validate_callback' => function($param) {
                    return strtotime($param) !== false;
                }
            ),
            'end_date' => array(
                'default' => date('Y-m-d'),
                'validate_callback' => function($param) {
                    return strtotime($param) !== false;
                }
            ),
            'page_type' => array(
                'default' => null,
                'validate_callback' => function($param) {
                    return array_key_exists($param, IPP_Audit_Constants::PAGE_TYPES);
                }
            )
        );
    }
    
    /**
     * Check read permission
     */
    public function check_read_permission() {
        return current_user_can('ipp_audit_view_reports');
    }
    
    /**
     * Check write permission
     */
    public function check_write_permission() {
        return current_user_can('ipp_audit_manage_settings');
    }
    
    /**
     * Check admin permission
     */
    public function check_admin_permission() {
        return current_user_can('manage_options');
    }
    
    /**
     * Get metrics
     */
    public function get_metrics(WP_REST_Request $request) {
        $period = $request->get_param('period');
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        $page_type = $request->get_param('page_type');
        
        $metrics = IPP_Data_Aggregator::aggregate_by_period($period, $start_date, $end_date);
        
        if ($page_type) {
            // Filter by page type
            $metrics = array_filter($metrics, function($metric) use ($page_type) {
                return isset($metric['page_type']) && $metric['page_type'] === $page_type;
            });
        }
        
        return new WP_REST_Response($metrics, 200);
    }
    
    /**
     * Get metrics summary
     */
    public function get_metrics_summary() {
        global $wpdb;
        
        $metrics_table = $wpdb->prefix . 'ipp_audit_metrics';
        
        $summary = $wpdb->get_row(
            "SELECT 
                COUNT(*) as total_requests,
                AVG(total_load_time) as avg_load_time,
                MAX(total_load_time) as max_load_time,
                MIN(total_load_time) as min_load_time,
                AVG(memory_peak) as avg_memory,
                AVG(query_count) as avg_queries
            FROM $metrics_table
            WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 24 HOUR)",
            ARRAY_A
        );
        
        // Add additional context
        $summary['performance_grade'] = $this->calculate_performance_grade($summary);
        $summary['trends'] = IPP_Data_Aggregator::get_performance_trends(7);
        
        return new WP_REST_Response($summary, 200);
    }
    
    /**
     * Get plugin performance
     */
    public function get_plugin_performance() {
        $plugin_data = IPP_Data_Aggregator::calculate_plugin_impact();
        
        return new WP_REST_Response($plugin_data, 200);
    }
    
    /**
     * Get single plugin performance
     */
    public function get_single_plugin_performance(WP_REST_Request $request) {
        $plugin_name = $request->get_param('plugin');
        
        $performance_data = IPP_Data_Store::get_plugin_performance($plugin_name, 100);
        
        if (empty($performance_data)) {
            return new WP_Error('not_found', 'Plugin performance data not found', array('status' => 404));
        }
        
        // Add aggregated stats
        $stats = array(
            'raw_data' => $performance_data,
            'summary' => $this->aggregate_plugin_stats($performance_data)
        );
        
        return new WP_REST_Response($stats, 200);
    }
    
    /**
     * Get recommendations
     */
    public function get_recommendations(WP_REST_Request $request) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_recommendations';
        
        $where = array('1=1');
        $values = array();
        
        $severity = $request->get_param('severity');
        if ($severity) {
            $where[] = 'severity = %s';
            $values[] = $severity;
        }
        
        $resolved = $request->get_param('resolved');
        $where[] = 'is_resolved = %d';
        $values[] = $resolved ? 1 : 0;
        
        $where_clause = implode(' AND ', $where);
        
        $query = "SELECT * FROM $table_name WHERE $where_clause ORDER BY impact_score DESC LIMIT 50";
        
        if (!empty($values)) {
            $query = $wpdb->prepare($query, $values);
        }
        
        $recommendations = $wpdb->get_results($query, ARRAY_A);
        
        // Decode JSON data fields
        foreach ($recommendations as &$rec) {
            if (!empty($rec['data'])) {
                $rec['data'] = json_decode($rec['data'], true);
            }
        }
        
        return new WP_REST_Response($recommendations, 200);
    }
    
    /**
     * Update recommendation
     */
    public function update_recommendation(WP_REST_Request $request) {
        global $wpdb;
        
        $id = $request->get_param('id');
        $is_resolved = $request->get_param('is_resolved');
        
        if (!$id) {
            return new WP_Error('missing_param', 'Recommendation ID is required', array('status' => 400));
        }
        
        $table_name = $wpdb->prefix . 'ipp_audit_recommendations';
        
        $updated = $wpdb->update(
            $table_name,
            array(
                'is_resolved' => $is_resolved ? 1 : 0,
                'resolved_at' => $is_resolved ? current_time('mysql') : null
            ),
            array('id' => $id)
        );
        
        if ($updated === false) {
            return new WP_Error('update_failed', 'Failed to update recommendation', array('status' => 500));
        }
        
        return new WP_REST_Response(array('success' => true), 200);
    }
    
    /**
     * Get reports
     */
    public function get_reports() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_reports';
        
        $reports = $wpdb->get_results(
            "SELECT id, report_type, title, generated_by, created_at 
            FROM $table_name 
            ORDER BY created_at DESC 
            LIMIT 20",
            ARRAY_A
        );
        
        return new WP_REST_Response($reports, 200);
    }
    
    /**
     * Create report
     */
    public function create_report(WP_REST_Request $request) {
        $type = $request->get_param('type');
        $title = $request->get_param('title');
        
        // Generate report data based on type
        $data = $this->generate_report_data($type);
        
        $report_id = IPP_Data_Store::save_report(array(
            'report_type' => $type,
            'title' => $title,
            'data' => $data
        ));
        
        if (!$report_id) {
            return new WP_Error('create_failed', 'Failed to create report', array('status' => 500));
        }
        
        return new WP_REST_Response(array(
            'id' => $report_id,
            'message' => 'Report created successfully'
        ), 201);
    }
    
    /**
     * Run analysis
     */
    public function run_analysis(WP_REST_Request $request) {
        $type = $request->get_param('type');
        
        set_time_limit(300); // Allow 5 minutes for analysis
        
        $results = array();
        
        switch ($type) {
            case 'full':
                $results['plugins'] = IPP_Data_Aggregator::calculate_plugin_impact();
                $results['queries'] = IPP_Data_Aggregator::analyze_slow_queries();
                $results['assets'] = IPP_Data_Aggregator::analyze_duplicate_assets();
                $results['cache'] = IPP_Data_Aggregator::analyze_cache_effectiveness();
                $results['ajax'] = IPP_Data_Aggregator::analyze_ajax_performance();
                break;
                
            case 'plugins':
                $results = IPP_Data_Aggregator::calculate_plugin_impact();
                break;
                
            case 'queries':
                $results = IPP_Data_Aggregator::analyze_slow_queries();
                break;
                
            case 'assets':
                $results = IPP_Data_Aggregator::analyze_duplicate_assets();
                break;
                
            case 'quick':
                $results = IPP_Data_Aggregator::get_page_type_stats();
                break;
        }
        
        return new WP_REST_Response($results, 200);
    }
    
    /**
     * Get settings
     */
    public function get_settings() {
        $settings = array(
            'monitoring_mode' => get_option('ipp_audit_monitoring_mode', IPP_AUDIT_MODE_PASSIVE),
            'sample_rate' => get_option('ipp_audit_sample_rate', 0.1),
            'retention_days' => get_option('ipp_audit_retention_days', 30),
            'enable_notifications' => get_option('ipp_audit_enable_notifications', true),
            'notification_email' => get_option('ipp_audit_notification_email', get_option('admin_email')),
            'notification_threshold' => get_option('ipp_audit_notification_threshold', array()),
            'enabled_modules' => get_option('ipp_audit_enabled_modules', array()),
            'excluded_plugins' => get_option('ipp_audit_excluded_plugins', array()),
            'slow_query_threshold' => get_option('ipp_audit_slow_query_threshold', 0.05)
        );
        
        return new WP_REST_Response($settings, 200);
    }
    
    /**
     * Update settings
     */
    public function update_settings(WP_REST_Request $request) {
        $settings = $request->get_params();
        
        $allowed_settings = array(
            'monitoring_mode',
            'sample_rate',
            'retention_days',
            'enable_notifications',
            'notification_email',
            'notification_threshold',
            'enabled_modules',
            'excluded_plugins',
            'slow_query_threshold'
        );
        
        foreach ($settings as $key => $value) {
            if (in_array($key, $allowed_settings)) {
                update_option('ipp_audit_' . $key, $value);
            }
        }
        
        return new WP_REST_Response(array('success' => true), 200);
    }
    
    /**
     * Export data
     */
    public function export_data(WP_REST_Request $request) {
        $format = $request->get_param('format');
        $type = $request->get_param('type');
        
        $data = IPP_Data_Aggregator::export_aggregated_data($type);
        
        if ($format === 'csv') {
            $csv_data = $this->convert_to_csv($data);
            $filename = 'ipp-audit-export-' . date('Y-m-d-His') . '.csv';
            
            // Save file
            $upload_dir = wp_upload_dir();
            $file_path = $upload_dir['basedir'] . '/ipp-audit-reports/' . $filename;
            file_put_contents($file_path, $csv_data);
            
            $file_url = $upload_dir['baseurl'] . '/ipp-audit-reports/' . $filename;
        } else {
            $filename = 'ipp-audit-export-' . date('Y-m-d-His') . '.json';
            
            // Save file
            $upload_dir = wp_upload_dir();
            $file_path = $upload_dir['basedir'] . '/ipp-audit-reports/' . $filename;
            file_put_contents($file_path, json_encode($data, JSON_PRETTY_PRINT));
            
            $file_url = $upload_dir['baseurl'] . '/ipp-audit-reports/' . $filename;
        }
        
        return new WP_REST_Response(array(
            'url' => $file_url,
            'filename' => $filename
        ), 200);
    }
    
    /**
     * Cleanup data
     */
    public function cleanup_data(WP_REST_Request $request) {
        $days = $request->get_param('days');
        
        IPP_Data_Store::cleanup_old_data($days);
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => sprintf('Data older than %d days has been removed', $days)
        ), 200);
    }
    
    /**
     * Start monitoring
     */
    public function start_monitoring(WP_REST_Request $request) {
        $duration = $request->get_param('duration');
        
        // Set diagnostic mode
        update_option('ipp_audit_monitoring_mode', IPP_AUDIT_MODE_DIAGNOSTIC);
        
        // Set expiration
        set_transient('ipp_audit_diagnostic_active', true, $duration);
        set_transient('ipp_audit_diagnostic_started', time(), $duration);
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => sprintf('Diagnostic monitoring activated for %d seconds', $duration),
            'expires_at' => time() + $duration
        ), 200);
    }
    
    /**
     * Stop monitoring
     */
    public function stop_monitoring() {
        // Revert to passive mode
        update_option('ipp_audit_monitoring_mode', IPP_AUDIT_MODE_PASSIVE);
        
        // Clear transients
        delete_transient('ipp_audit_diagnostic_active');
        delete_transient('ipp_audit_diagnostic_started');
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Monitoring stopped'
        ), 200);
    }
    
    /**
     * Get monitoring status
     */
    public function get_monitoring_status() {
        $mode = get_option('ipp_audit_monitoring_mode', IPP_AUDIT_MODE_PASSIVE);
        $diagnostic_active = get_transient('ipp_audit_diagnostic_active');
        $diagnostic_started = get_transient('ipp_audit_diagnostic_started');
        
        $status = array(
            'mode' => $mode,
            'mode_label' => $this->get_mode_label($mode),
            'diagnostic_active' => $diagnostic_active ? true : false,
            'sample_rate' => get_option('ipp_audit_sample_rate', 0.1)
        );
        
        if ($diagnostic_active && $diagnostic_started) {
            $status['diagnostic_remaining'] = max(0, 300 - (time() - $diagnostic_started));
        }
        
        // Add database stats
        $status['database_stats'] = IPP_Data_Cleanup::get_database_stats();
        
        return new WP_REST_Response($status, 200);
    }
    
    /**
     * Calculate performance grade
     */
    private function calculate_performance_grade($summary) {
        $score = 100;
        
        // Deduct points based on metrics
        if ($summary['avg_load_time'] > 3) {
            $score -= 30;
        } elseif ($summary['avg_load_time'] > 2) {
            $score -= 20;
        } elseif ($summary['avg_load_time'] > 1) {
            $score -= 10;
        }
        
        if ($summary['avg_memory'] > 128) {
            $score -= 20;
        } elseif ($summary['avg_memory'] > 64) {
            $score -= 10;
        }
        
        if ($summary['avg_queries'] > 100) {
            $score -= 20;
        } elseif ($summary['avg_queries'] > 50) {
            $score -= 10;
        }
        
        if ($score >= 90) return 'A';
        if ($score >= 80) return 'B';
        if ($score >= 70) return 'C';
        if ($score >= 60) return 'D';
        return 'F';
    }
    
    /**
     * Aggregate plugin stats
     */
    private function aggregate_plugin_stats($data) {
        if (empty($data) || !isset($data[0]['avg_load_time'])) {
            // Raw data, needs aggregation
            $load_times = array_column($data, 'load_time');
            $memory_impacts = array();
            
            foreach ($data as $row) {
                $memory_impacts[] = $row['memory_after'] - $row['memory_before'];
            }
            
            return array(
                'avg_load_time' => array_sum($load_times) / count($load_times),
                'max_load_time' => max($load_times),
                'min_load_time' => min($load_times),
                'avg_memory_impact' => array_sum($memory_impacts) / count($memory_impacts),
                'sample_count' => count($data)
            );
        }
        
        return $data[0]; // Already aggregated
    }
    
    /**
     * Generate report data
     */
    private function generate_report_data($type) {
        switch ($type) {
            case 'daily_summary':
                return array(
                    'metrics' => IPP_Data_Aggregator::aggregate_by_period('hour', date('Y-m-d'), date('Y-m-d')),
                    'plugins' => IPP_Data_Aggregator::calculate_plugin_impact(),
                    'issues' => $this->get_top_issues()
                );
                
            case 'weekly_analysis':
                return array(
                    'metrics' => IPP_Data_Aggregator::aggregate_by_period('day', date('Y-m-d', strtotime('-7 days')), date('Y-m-d')),
                    'trends' => IPP_Data_Aggregator::get_performance_trends(7),
                    'plugins' => IPP_Data_Aggregator::calculate_plugin_impact()
                );
                
            case 'plugin_impact':
                return IPP_Data_Aggregator::calculate_plugin_impact();
                
            case 'optimization':
                return array(
                    'recommendations' => $this->get_all_recommendations(),
                    'opportunities' => $this->calculate_optimization_opportunities()
                );
                
            case 'performance_audit':
                return IPP_Data_Aggregator::export_aggregated_data('all');
                
            default:
                return array();
        }
    }
    
    /**
     * Get top issues
     */
    private function get_top_issues() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_recommendations';
        
        return $wpdb->get_results(
            "SELECT * FROM $table_name 
            WHERE is_resolved = 0 
            ORDER BY severity DESC, impact_score DESC 
            LIMIT 10",
            ARRAY_A
        );
    }
    
    /**
     * Get all recommendations
     */
    private function get_all_recommendations() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ipp_audit_recommendations';
        
        return $wpdb->get_results(
            "SELECT * FROM $table_name WHERE is_resolved = 0 ORDER BY impact_score DESC",
            ARRAY_A
        );
    }
    
    /**
     * Calculate optimization opportunities
     */
    private function calculate_optimization_opportunities() {
        $opportunities = array();
        
        // Check for plugin optimization opportunities
        $plugin_data = IPP_Data_Aggregator::calculate_plugin_impact();
        $slow_plugins = array_filter($plugin_data, function($plugin) {
            return $plugin['avg_load_time'] > 0.1;
        });
        
        if (count($slow_plugins) > 0) {
            $opportunities['slow_plugins'] = array(
                'count' => count($slow_plugins),
                'potential_savings' => array_sum(array_column($slow_plugins, 'avg_load_time')) * 0.5,
                'plugins' => array_slice($slow_plugins, 0, 5)
            );
        }
        
        // Check for query optimization opportunities
        $slow_queries = IPP_Data_Aggregator::analyze_slow_queries();
        if (count($slow_queries) > 0) {
            $opportunities['slow_queries'] = array(
                'count' => count($slow_queries),
                'potential_savings' => array_sum(array_column($slow_queries, 'total_time')) * 0.3,
                'queries' => array_slice($slow_queries, 0, 5)
            );
        }
        
        return $opportunities;
    }
    
    /**
     * Convert data to CSV
     */
    private function convert_to_csv($data) {
        if (!is_array($data) || empty($data)) {
            return '';
        }
        
        $output = fopen('php://temp', 'r+');
        
        // Handle nested arrays
        if (isset($data[0]) && is_array($data[0])) {
            // Array of arrays - standard CSV
            fputcsv($output, array_keys($data[0]));
            foreach ($data as $row) {
                fputcsv($output, $row);
            }
        } else {
            // Single array - key-value pairs
            fputcsv($output, array('Key', 'Value'));
            foreach ($data as $key => $value) {
                fputcsv($output, array($key, is_array($value) ? json_encode($value) : $value));
            }
        }
        
        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);
        
        return $csv;
    }
    
    /**
     * Get mode label
     */
    private function get_mode_label($mode) {
        switch ($mode) {
            case IPP_AUDIT_MODE_PASSIVE:
                return 'Passive';
            case IPP_AUDIT_MODE_ACTIVE:
                return 'Active';
            case IPP_AUDIT_MODE_DIAGNOSTIC:
                return 'Diagnostic';
            default:
                return 'Unknown';
        }
    }
}