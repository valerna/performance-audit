<?php
// File: ipp-performance-audit/modules/assets/class-asset-scanner.php

/**
 * Asset scanning and analysis module
 */
class IPP_Asset_Scanner {
    
    /**
     * Tracked assets
     */
    private $assets = array(
        'scripts' => array(),
        'styles' => array(),
        'images' => array(),
        'fonts' => array(),
        'other' => array()
    );
    
    /**
     * Asset load timing
     */
    private $asset_timing = array();
    
    /**
     * External assets
     */
    private $external_assets = array();
    
    /**
     * Inline assets
     */
    private $inline_assets = array();
    
    /**
     * Constructor
     */
    public function __construct() {
        // Initialize
    }
    
    /**
     * Register hooks
     */
    public function register_hooks($loader) {
        // Track enqueued scripts and styles
        $loader->add_action('wp_enqueue_scripts', $this, 'scan_frontend_assets', 999);
        $loader->add_action('admin_enqueue_scripts', $this, 'scan_admin_assets', 999);
        $loader->add_action('login_enqueue_scripts', $this, 'scan_login_assets', 999);
        
        // Track printed assets
        $loader->add_action('wp_print_scripts', $this, 'track_printed_scripts', 999);
        $loader->add_action('wp_print_styles', $this, 'track_printed_styles', 999);
        
        // Track inline scripts and styles
        $loader->add_action('wp_head', $this, 'scan_head_assets', 999);
        $loader->add_action('wp_footer', $this, 'scan_footer_assets', 999);
        
        // Analyze assets at shutdown
        $loader->add_action('shutdown', $this, 'analyze_assets', 998);
        
        // Filter script and style tags for performance metrics
        $loader->add_filter('script_loader_tag', $this, 'monitor_script_tag', 10, 3);
        $loader->add_filter('style_loader_tag', $this, 'monitor_style_tag', 10, 4);
    }
    
    /**
     * Scan frontend assets
     */
    public function scan_frontend_assets() {
        $this->scan_enqueued_assets('frontend');
    }
    
    /**
     * Scan admin assets
     */
    public function scan_admin_assets() {
        $this->scan_enqueued_assets('admin');
    }
    
    /**
     * Scan login assets
     */
    public function scan_login_assets() {
        $this->scan_enqueued_assets('login');
    }
    
    /**
     * Scan enqueued assets
     */
    private function scan_enqueued_assets($context) {
        global $wp_scripts, $wp_styles;
        
        // Scan scripts
        if (isset($wp_scripts->registered)) {
            foreach ($wp_scripts->registered as $handle => $script) {
                $this->process_script($handle, $script, $context);
            }
        }
        
        // Scan styles
        if (isset($wp_styles->registered)) {
            foreach ($wp_styles->registered as $handle => $style) {
                $this->process_style($handle, $style, $context);
            }
        }
    }
    
    /**
     * Process script
     */
    private function process_script($handle, $script, $context) {
        global $wp_scripts;
        
        // Check if script is actually enqueued
        if (!in_array($handle, $wp_scripts->queue)) {
            return;
        }
        
        $asset_data = array(
            'handle' => $handle,
            'src' => $script->src,
            'deps' => $script->deps,
            'ver' => $script->ver,
            'in_footer' => isset($script->extra['group']) && $script->extra['group'] === 1,
            'context' => $context,
            'localized_data' => isset($script->extra['data']) ? strlen($script->extra['data']) : 0,
            'conditional' => isset($script->extra['conditional']) ? $script->extra['conditional'] : false
        );
        
        // Determine if external
        $asset_data['is_external'] = $this->is_external_url($script->src);
        
        // Get file size if local
        if (!$asset_data['is_external'] && $script->src) {
            $file_path = $this->get_local_path($script->src);
            if ($file_path && file_exists($file_path)) {
                $asset_data['size'] = filesize($file_path);
                $asset_data['modified'] = filemtime($file_path);
            }
        }
        
        // Detect plugin
        $asset_data['plugin'] = $this->detect_asset_plugin($script->src);
        
        // Check for common libraries
        $asset_data['is_library'] = $this->is_common_library($handle, $script->src);
        
        // Check if minified
        $asset_data['is_minified'] = strpos($script->src, '.min.js') !== false;
        
        // Check for async/defer
        $asset_data['loading_strategy'] = $this->get_script_loading_strategy($handle);
        
        $this->assets['scripts'][$handle] = $asset_data;
        
        // Store for database
        $this->store_asset($asset_data, 'js');
    }
    
    /**
     * Process style
     */
    private function process_style($handle, $style, $context) {
        global $wp_styles;
        
        // Check if style is actually enqueued
        if (!in_array($handle, $wp_styles->queue)) {
            return;
        }
        
        $asset_data = array(
            'handle' => $handle,
            'src' => $style->src,
            'deps' => $style->deps,
            'ver' => $style->ver,
            'media' => $style->args,
            'context' => $context,
            'conditional' => isset($style->extra['conditional']) ? $style->extra['conditional'] : false
        );
        
        // Determine if external
        $asset_data['is_external'] = $this->is_external_url($style->src);
        
        // Get file size if local
        if (!$asset_data['is_external'] && $style->src) {
            $file_path = $this->get_local_path($style->src);
            if ($file_path && file_exists($file_path)) {
                $asset_data['size'] = filesize($file_path);
                $asset_data['modified'] = filemtime($file_path);
                
                // Check for @import statements
                $content = file_get_contents($file_path);
                $asset_data['has_imports'] = preg_match('/@import\s+["\']/', $content) > 0;
                $asset_data['has_fonts'] = preg_match('/@font-face/', $content) > 0;
            }
        }
        
        // Detect plugin
        $asset_data['plugin'] = $this->detect_asset_plugin($style->src);
        
        // Check if minified
        $asset_data['is_minified'] = strpos($style->src, '.min.css') !== false;
        
        // Check if render-blocking
        $asset_data['is_render_blocking'] = $this->is_render_blocking_css($handle, $style);
        
        $this->assets['styles'][$handle] = $asset_data;
        
        // Store for database
        $this->store_asset($asset_data, 'css');
    }
    
    /**
     * Track printed scripts
     */
    public function track_printed_scripts() {
        global $wp_scripts;
        
        foreach ($wp_scripts->done as $handle) {
            if (isset($this->assets['scripts'][$handle])) {
                $this->assets['scripts'][$handle]['printed'] = true;
                $this->assets['scripts'][$handle]['print_time'] = microtime(true);
            }
        }
    }
    
    /**
     * Track printed styles
     */
    public function track_printed_styles() {
        global $wp_styles;
        
        foreach ($wp_styles->done as $handle) {
            if (isset($this->assets['styles'][$handle])) {
                $this->assets['styles'][$handle]['printed'] = true;
                $this->assets['styles'][$handle]['print_time'] = microtime(true);
            }
        }
    }
    
    /**
     * Scan head assets
     */
    public function scan_head_assets() {
        ob_start();
    }
    
    /**
     * Scan footer assets
     */
    public function scan_footer_assets() {
        $head_content = ob_get_clean();
        
        // Find inline scripts
        preg_match_all('/<script(?![^>]*src=)[^>]*>(.*?)<\/script>/si', $head_content, $inline_scripts);
        foreach ($inline_scripts[1] as $script) {
            $this->inline_assets['scripts'][] = array(
                'size' => strlen($script),
                'location' => 'head',
                'has_jquery' => strpos($script, 'jQuery') !== false || strpos($script, '$') !== false
            );
        }
        
        // Find inline styles
        preg_match_all('/<style[^>]*>(.*?)<\/style>/si', $head_content, $inline_styles);
        foreach ($inline_styles[1] as $style) {
            $this->inline_assets['styles'][] = array(
                'size' => strlen($style),
                'location' => 'head'
            );
        }
        
        echo $head_content;
    }
    
    /**
     * Monitor script tag
     */
    public function monitor_script_tag($tag, $handle, $src) {
        // Add performance marks
        $mark_id = 'script_' . $handle;
        
        $modified_tag = str_replace(
            '<script',
            '<script data-handle="' . esc_attr($handle) . '"',
            $tag
        );
        
        // Add timing if in diagnostic mode
        $mode = get_option('ipp_audit_monitoring_mode', IPP_AUDIT_MODE_PASSIVE);
        if ($mode == IPP_AUDIT_MODE_DIAGNOSTIC) {
            $modified_tag = "<script>performance.mark('ipp_" . $mark_id . "_start');</script>" . 
                          $modified_tag . 
                          "<script>performance.mark('ipp_" . $mark_id . "_end');</script>";
        }
        
        return $modified_tag;
    }
    
    /**
     * Monitor style tag
     */
    public function monitor_style_tag($tag, $handle, $href, $media) {
        // Add performance marks
        $modified_tag = str_replace(
            '<link',
            '<link data-handle="' . esc_attr($handle) . '"',
            $tag
        );
        
        return $modified_tag;
    }
    
    /**
     * Analyze assets
     */
    public function analyze_assets() {
        $analysis = array(
            'total_scripts' => count($this->assets['scripts']),
            'total_styles' => count($this->assets['styles']),
            'total_size' => $this->calculate_total_size(),
            'external_requests' => $this->count_external_requests(),
            'render_blocking' => $this->find_render_blocking_resources(),
            'duplicates' => $this->find_duplicate_assets(),
            'unminified' => $this->find_unminified_assets(),
            'unused' => $this->find_potentially_unused_assets(),
            'optimization_opportunities' => $this->identify_optimization_opportunities()
        );
        
        // Generate recommendations
        $this->generate_asset_recommendations($analysis);
        
        // Store analysis
        set_transient('ipp_audit_asset_analysis', $analysis, 300);
    }
    
    /**
     * Check if URL is external
     */
    private function is_external_url($url) {
        if (empty($url)) {
            return false;
        }
        
        $site_url = site_url();
        $parsed_site = parse_url($site_url);
        $parsed_url = parse_url($url);
        
        if (!isset($parsed_url['host'])) {
            return false; // Relative URL
        }
        
        return $parsed_url['host'] !== $parsed_site['host'];
    }
    
    /**
     * Get local path from URL
     */
    private function get_local_path($url) {
        if (empty($url)) {
            return false;
        }
        
        // Remove query string
        $url = strtok($url, '?');
        
        // Convert URL to path
        $upload_dir = wp_upload_dir();
        $paths = array(
            str_replace(site_url(), ABSPATH, $url),
            str_replace(home_url(), ABSPATH, $url),
            str_replace($upload_dir['baseurl'], $upload_dir['basedir'], $url)
        );
        
        foreach ($paths as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }
        
        return false;
    }
    
    /**
     * Detect asset plugin
     */
    private function detect_asset_plugin($url) {
        if (empty($url)) {
            return 'WordPress Core';
        }
        
        // Check if it's a plugin URL
        if (strpos($url, plugins_url()) !== false) {
            $relative = str_replace(plugins_url() . '/', '', $url);
            $parts = explode('/', $relative);
            
            if (count($parts) > 0) {
                $plugin_slug = $parts[0];
                $plugins = get_plugins();
                
                foreach ($plugins as $plugin_file => $plugin_data) {
                    if (strpos($plugin_file, $plugin_slug) === 0) {
                        return $plugin_data['Name'];
                    }
                }
            }
        }
        
        // Check if it's a theme URL
        if (strpos($url, get_template_directory_uri()) !== false || 
            strpos($url, get_stylesheet_directory_uri()) !== false) {
            return wp_get_theme()->get('Name');
        }
        
        // Check if it's WordPress core
        if (strpos($url, includes_url()) !== false || 
            strpos($url, admin_url()) !== false) {
            return 'WordPress Core';
        }
        
        return 'Unknown';
    }
    
    /**
     * Check if common library
     */
    private function is_common_library($handle, $src) {
        $libraries = array(
            'jquery', 'jquery-ui', 'backbone', 'underscore', 'lodash',
            'react', 'vue', 'angular', 'bootstrap', 'foundation',
            'font-awesome', 'select2', 'datatables', 'moment',
            'chart', 'd3', 'three', 'gsap', 'swiper'
        );
        
        foreach ($libraries as $library) {
            if (strpos($handle, $library) !== false || strpos($src, $library) !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Get script loading strategy
     */
    private function get_script_loading_strategy($handle) {
        global $wp_scripts;
        
        if (isset($wp_scripts->registered[$handle])) {
            $script = $wp_scripts->registered[$handle];
            
            if (isset($script->extra['strategy'])) {
                return $script->extra['strategy'];
            }
        }
        
        return 'blocking';
    }
    
    /**
     * Check if render-blocking CSS
     */
    private function is_render_blocking_css($handle, $style) {
        // CSS is render-blocking unless it has media query that doesn't match
        if ($style->args === 'all' || $style->args === 'screen' || empty($style->args)) {
            return true;
        }
        
        // Check for print or other non-screen media
        if (strpos($style->args, 'print') !== false) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Store asset in database
     */
    private function store_asset($asset_data, $type) {
        IPP_Data_Store::save_asset(array(
            'asset_type' => $type,
            'handle' => $asset_data['handle'],
            'src' => $asset_data['src'],
            'plugin_name' => $asset_data['plugin'],
            'size' => isset($asset_data['size']) ? $asset_data['size'] : null,
            'is_external' => $asset_data['is_external'],
            'is_render_blocking' => isset($asset_data['is_render_blocking']) ? $asset_data['is_render_blocking'] : false,
            'in_footer' => isset($asset_data['in_footer']) ? $asset_data['in_footer'] : false,
            'dependencies' => isset($asset_data['deps']) ? $asset_data['deps'] : array(),
            'version' => isset($asset_data['ver']) ? $asset_data['ver'] : null
        ));
    }
    
    /**
     * Calculate total size
     */
    private function calculate_total_size() {
        $total = 0;
        
        foreach ($this->assets['scripts'] as $script) {
            if (isset($script['size'])) {
                $total += $script['size'];
            }
        }
        
        foreach ($this->assets['styles'] as $style) {
            if (isset($style['size'])) {
                $total += $style['size'];
            }
        }
        
        return $total;
    }
    
    /**
     * Count external requests
     */
    private function count_external_requests() {
        $count = 0;
        
        foreach ($this->assets['scripts'] as $script) {
            if ($script['is_external']) {
                $count++;
            }
        }
        
        foreach ($this->assets['styles'] as $style) {
            if ($style['is_external']) {
                $count++;
            }
        }
        
        return $count;
    }
    
    /**
     * Find render-blocking resources
     */
    private function find_render_blocking_resources() {
        $blocking = array();
        
        foreach ($this->assets['scripts'] as $handle => $script) {
            if (!isset($script['in_footer']) || !$script['in_footer']) {
                if (!isset($script['loading_strategy']) || $script['loading_strategy'] === 'blocking') {
                    $blocking[] = array(
                        'type' => 'script',
                        'handle' => $handle,
                        'src' => $script['src']
                    );
                }
            }
        }
        
        foreach ($this->assets['styles'] as $handle => $style) {
            if (isset($style['is_render_blocking']) && $style['is_render_blocking']) {
                $blocking[] = array(
                    'type' => 'style',
                    'handle' => $handle,
                    'src' => $style['src']
                );
            }
        }
        
        return $blocking;
    }
    
    /**
     * Find duplicate assets
     */
    private function find_duplicate_assets() {
        $duplicates = array();
        $seen = array();
        
        // Check scripts
        foreach ($this->assets['scripts'] as $handle => $script) {
            if ($script['is_library']) {
                $lib_name = $this->extract_library_name($script['src']);
                if (!isset($seen['scripts'][$lib_name])) {
                    $seen['scripts'][$lib_name] = array();
                }
                $seen['scripts'][$lib_name][] = $handle;
            }
        }
        
        // Find duplicates
        foreach ($seen['scripts'] as $lib => $handles) {
            if (count($handles) > 1) {
                $duplicates[] = array(
                    'type' => 'script',
                    'library' => $lib,
                    'handles' => $handles
                );
            }
        }
        
        return $duplicates;
    }
    
    /**
     * Extract library name from URL
     */
    private function extract_library_name($url) {
        $filename = basename($url);
        $filename = str_replace('.min.js', '', $filename);
        $filename = str_replace('.js', '', $filename);
        return $filename;
    }
    
    /**
     * Find unminified assets
     */
    private function find_unminified_assets() {
        $unminified = array();
        
        foreach ($this->assets['scripts'] as $handle => $script) {
            if (!$script['is_minified'] && !$script['is_external']) {
                $unminified[] = array(
                    'type' => 'script',
                    'handle' => $handle,
                    'src' => $script['src'],
                    'size' => isset($script['size']) ? $script['size'] : 0
                );
            }
        }
        
        foreach ($this->assets['styles'] as $handle => $style) {
            if (!$style['is_minified'] && !$style['is_external']) {
                $unminified[] = array(
                    'type' => 'style',
                    'handle' => $handle,
                    'src' => $style['src'],
                    'size' => isset($style['size']) ? $style['size'] : 0
                );
            }
        }
        
        return $unminified;
    }
    
    /**
     * Find potentially unused assets
     */
    private function find_potentially_unused_assets() {
        $unused = array();
        
        // This is a simplified check - in reality, you'd need to analyze DOM usage
        foreach ($this->assets['scripts'] as $handle => $script) {
            if (isset($script['printed']) && !$script['printed']) {
                $unused[] = array(
                    'type' => 'script',
                    'handle' => $handle,
                    'reason' => 'Enqueued but not printed'
                );
            }
        }
        
        return $unused;
    }
    
    /**
     * Identify optimization opportunities
     */
    private function identify_optimization_opportunities() {
        $opportunities = array();
        
        // Check for too many scripts
        if (count($this->assets['scripts']) > 20) {
            $opportunities[] = array(
                'type' => 'consolidation',
                'message' => sprintf('%d scripts loaded. Consider combining scripts.', count($this->assets['scripts'])),
                'impact' => 'high'
            );
        }
        
        // Check for too many styles
        if (count($this->assets['styles']) > 15) {
            $opportunities[] = array(
                'type' => 'consolidation',
                'message' => sprintf('%d stylesheets loaded. Consider combining styles.', count($this->assets['styles'])),
                'impact' => 'high'
            );
        }
        
        // Check for external requests
        $external_count = $this->count_external_requests();
        if ($external_count > 5) {
            $opportunities[] = array(
                'type' => 'external',
                'message' => sprintf('%d external requests. Consider hosting assets locally.', $external_count),
                'impact' => 'medium'
            );
        }
        
        return $opportunities;
    }
    
    /**
     * Generate asset recommendations
     */
    private function generate_asset_recommendations($analysis) {
        // Render-blocking resources
        if (count($analysis['render_blocking']) > 0) {
            IPP_Data_Store::save_recommendation(array(
                'type' => 'render_blocking',
                'severity' => 'high',
                'title' => 'Render-Blocking Resources Detected',
                'description' => sprintf(
                    '%d render-blocking resources found. These delay page rendering. Consider adding async/defer attributes or moving scripts to footer.',
                    count($analysis['render_blocking'])
                ),
                'impact_score' => min(100, count($analysis['render_blocking']) * 10),
                'fix_difficulty' => 'easy',
                'data' => $analysis['render_blocking']
            ));
        }
        
        // Duplicate assets
        if (count($analysis['duplicates']) > 0) {
            IPP_Data_Store::save_recommendation(array(
                'type' => 'duplicate_assets',
                'severity' => 'medium',
                'title' => 'Duplicate Libraries Detected',
                'description' => 'Multiple versions of the same libraries are loaded. This increases page size unnecessarily.',
                'impact_score' => count($analysis['duplicates']) * 20,
                'fix_difficulty' => 'medium',
                'data' => $analysis['duplicates']
            ));
        }
        
        // Unminified assets
        if (count($analysis['unminified']) > 0) {
            $total_size = array_sum(array_column($analysis['unminified'], 'size'));
            IPP_Data_Store::save_recommendation(array(
                'type' => 'unminified_assets',
                'severity' => 'low',
                'title' => 'Unminified Assets Found',
                'description' => sprintf(
                    '%d unminified assets detected (total size: %s). Minifying these files could reduce their size by up to 30%%.',
                    count($analysis['unminified']),
                    size_format($total_size)
                ),
                'impact_score' => min(100, $total_size / 10000),
                'fix_difficulty' => 'easy',
                'data' => $analysis['unminified']
            ));
        }
    }
    
    /**
     * Get results
     */
    public function get_results() {
        return array(
            'assets' => $this->assets,
            'inline_assets' => $this->inline_assets,
            'external_assets' => $this->external_assets,
            'summary' => array(
                'total_scripts' => count($this->assets['scripts']),
                'total_styles' => count($this->assets['styles']),
                'total_size' => $this->calculate_total_size(),
                'external_requests' => $this->count_external_requests()
            )
        );
    }
}