<?php
// File: ipp-performance-audit/includes/class-ipp-audit-core.php

/**
 * The core plugin class
 */
class IPP_Audit_Core {
    
    /**
     * The loader that's responsible for maintaining and registering hooks
     */
    protected $loader;
    
    /**
     * The unique identifier of this plugin
     */
    protected $plugin_name;
    
    /**
     * The current version of the plugin
     */
    protected $version;
    
    /**
     * Monitoring start time
     */
    protected $start_time;
    
    /**
     * Initial memory usage
     */
    protected $start_memory;
    
    /**
     * Active modules
     */
    protected $modules = array();
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->version = IPP_AUDIT_VERSION;
        $this->plugin_name = 'ipp-audit';
        
        $this->start_time = microtime(true);
        $this->start_memory = memory_get_usage(true);
        
        $this->load_dependencies();
        $this->set_locale();
        $this->define_admin_hooks();
        $this->define_public_hooks();
        $this->init_modules();
        $this->define_api_hooks();
    }
    
    /**
     * Load required dependencies
     */
    private function load_dependencies() {
        // Core includes
        require_once IPP_AUDIT_PLUGIN_DIR . 'includes/class-ipp-audit-loader.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'includes/class-ipp-audit-constants.php';
        
        // Utilities
        require_once IPP_AUDIT_PLUGIN_DIR . 'utilities/class-benchmark.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'utilities/class-memory-tracker.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'utilities/class-file-scanner.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'utilities/class-plugin-detector.php';
        
        // Storage
        require_once IPP_AUDIT_PLUGIN_DIR . 'storage/class-data-store.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'storage/class-data-aggregator.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'storage/class-data-cleanup.php';
        
        // Modules
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/profiler/class-plugin-profiler.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/profiler/class-hook-monitor.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/profiler/class-load-sequence.php';
        
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/assets/class-asset-scanner.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/assets/class-duplicate-detector.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/assets/class-critical-path.php';
        
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/database/class-query-monitor.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/database/class-slow-query-logger.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/database/class-table-analyzer.php';
        
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/ajax/class-ajax-tracker.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/ajax/class-rest-monitor.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/ajax/class-background-detector.php';
        
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/context/class-page-analyzer.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/context/class-conditional-loader.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/context/class-template-mapper.php';
        
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/cache/class-cache-compatibility.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/cache/class-cdn-analyzer.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/cache/class-dynamic-detector.php';
        
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/reporting/class-report-generator.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/reporting/class-trend-analyzer.php';
        require_once IPP_AUDIT_PLUGIN_DIR . 'modules/reporting/class-recommendations.php';
        
        // Admin
        require_once IPP_AUDIT_PLUGIN_DIR . 'admin/class-ipp-audit-admin.php';
        
        // Public
        require_once IPP_AUDIT_PLUGIN_DIR . 'public/class-ipp-audit-public.php';
        
        // API
        require_once IPP_AUDIT_PLUGIN_DIR . 'api/class-ipp-audit-api.php';
        
        $this->loader = new IPP_Audit_Loader();
    }
    
    /**
     * Set plugin locale for internationalization
     */
    private function set_locale() {
        $this->loader->add_action('plugins_loaded', $this, 'load_plugin_textdomain');
    }
    
    /**
     * Load the plugin text domain
     */
    public function load_plugin_textdomain() {
        load_plugin_textdomain(
            'ipp-audit',
            false,
            dirname(dirname(plugin_basename(__FILE__))) . '/languages/'
        );
    }
    
    /**
     * Initialize monitoring modules
     */
    private function init_modules() {
        $mode = get_option('ipp_audit_monitoring_mode', IPP_AUDIT_MODE_PASSIVE);
        
        // Always initialize core modules
        $this->modules['plugin_profiler'] = new IPP_Plugin_Profiler();
        $this->modules['hook_monitor'] = new IPP_Hook_Monitor();
        $this->modules['load_sequence'] = new IPP_Load_Sequence();
        $this->modules['page_analyzer'] = new IPP_Page_Analyzer();
        
        // Initialize modules based on monitoring mode
        if ($mode >= IPP_AUDIT_MODE_ACTIVE) {
            $this->modules['asset_scanner'] = new IPP_Asset_Scanner();
            $this->modules['duplicate_detector'] = new IPP_Duplicate_Detector();
            $this->modules['query_monitor'] = new IPP_Query_Monitor();
            $this->modules['ajax_tracker'] = new IPP_Ajax_Tracker();
            $this->modules['rest_monitor'] = new IPP_Rest_Monitor();
            $this->modules['cache_compatibility'] = new IPP_Cache_Compatibility();
            $this->modules['cdn_analyzer'] = new IPP_CDN_Analyzer();
        }
        
        if ($mode == IPP_AUDIT_MODE_DIAGNOSTIC) {
            $this->modules['critical_path'] = new IPP_Critical_Path();
            $this->modules['slow_query_logger'] = new IPP_Slow_Query_Logger();
            $this->modules['table_analyzer'] = new IPP_Table_Analyzer();
            $this->modules['background_detector'] = new IPP_Background_Detector();
            $this->modules['conditional_loader'] = new IPP_Conditional_Loader();
            $this->modules['template_mapper'] = new IPP_Template_Mapper();
            $this->modules['dynamic_detector'] = new IPP_Dynamic_Detector();
        }
        
        // Always initialize reporting modules
        $this->modules['report_generator'] = new IPP_Report_Generator();
        $this->modules['trend_analyzer'] = new IPP_Trend_Analyzer();
        $this->modules['recommendations'] = new IPP_Recommendations();
        
        // Register module hooks
        foreach ($this->modules as $module) {
            if (method_exists($module, 'register_hooks')) {
                $module->register_hooks($this->loader);
            }
        }
    }
    
    /**
     * Register admin hooks
     */
    private function define_admin_hooks() {
        $plugin_admin = new IPP_Audit_Admin($this->get_plugin_name(), $this->get_version());
        
        $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_styles');
        $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts');
        $this->loader->add_action('admin_menu', $plugin_admin, 'add_admin_menu');
        $this->loader->add_action('admin_init', $plugin_admin, 'register_settings');
        $this->loader->add_action('wp_dashboard_setup', $plugin_admin, 'add_dashboard_widgets');
        $this->loader->add_action('admin_bar_menu', $plugin_admin, 'add_admin_bar_menu', 999);
        
        // AJAX handlers
        $this->loader->add_action('wp_ajax_ipp_audit_get_metrics', $plugin_admin, 'ajax_get_metrics');
        $this->loader->add_action('wp_ajax_ipp_audit_start_diagnostic', $plugin_admin, 'ajax_start_diagnostic');
        $this->loader->add_action('wp_ajax_ipp_audit_export_report', $plugin_admin, 'ajax_export_report');
        $this->loader->add_action('wp_ajax_ipp_audit_clear_data', $plugin_admin, 'ajax_clear_data');
    }
    
    /**
     * Register public-facing hooks
     */
    private function define_public_hooks() {
        $plugin_public = new IPP_Audit_Public($this->get_plugin_name(), $this->get_version());
        
        // Only run monitoring based on sample rate
        if ($this->should_monitor()) {
            $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_scripts');
            $this->loader->add_action('wp_footer', $plugin_public, 'output_performance_metrics', 999);
            $this->loader->add_action('shutdown', $plugin_public, 'collect_final_metrics', 999);
        }
    }
    
    /**
     * Register API hooks
     */
    private function define_api_hooks() {
        $plugin_api = new IPP_Audit_API($this->get_plugin_name(), $this->get_version());
        
        $this->loader->add_action('rest_api_init', $plugin_api, 'register_routes');
    }
    
    /**
     * Check if monitoring should run for this request
     */
    private function should_monitor() {
        // Always monitor in diagnostic mode
        $mode = get_option('ipp_audit_monitoring_mode', IPP_AUDIT_MODE_PASSIVE);
        if ($mode == IPP_AUDIT_MODE_DIAGNOSTIC) {
            return true;
        }
        
        // Check sample rate for production
        $sample_rate = get_option('ipp_audit_sample_rate', IPP_AUDIT_SAMPLE_RATE);
        return (mt_rand(1, 100) / 100) <= $sample_rate;
    }
    
    /**
     * Run the loader to execute all hooks
     */
    public function run() {
        $this->loader->run();
    }
    
    /**
     * Get plugin name
     */
    public function get_plugin_name() {
        return $this->plugin_name;
    }
    
    /**
     * Get the loader
     */
    public function get_loader() {
        return $this->loader;
    }
    
    /**
     * Get version
     */
    public function get_version() {
        return $this->version;
    }
    
    /**
     * Get active modules
     */
    public function get_modules() {
        return $this->modules;
    }
    
    /**
     * Get specific module
     */
    public function get_module($name) {
        return isset($this->modules[$name]) ? $this->modules[$name] : null;
    }
}