<?php
// File: ipp-performance-audit/modules/assets/class-critical-path.php

/**
 * Critical rendering path analysis module
 */
class IPP_Critical_Path {
    
    /**
     * Render-blocking resources
     */
    private $render_blocking = array();
    
    /**
     * Critical CSS candidates
     */
    private $critical_css = array();
    
    /**
     * Above-the-fold content
     */
    private $atf_content = array();
    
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
        $loader->add_action('wp_head', $this, 'analyze_head_resources', 1);
        $loader->add_action('wp_head', $this, 'mark_critical_end', 9999);
        $loader->add_filter('style_loader_tag', $this, 'analyze_style_tag', 10, 4);
        $loader->add_filter('script_loader_tag', $this, 'analyze_script_tag', 10, 3);
        $loader->add_action('wp_footer', $this, 'analyze_critical_path', 1);
        $loader->add_action('shutdown', $this, 'generate_recommendations', 994);
    }
    
    /**
     * Analyze head resources
     */
    public function analyze_head_resources() {
        global $wp_styles, $wp_scripts;
        
        // Mark start of critical rendering path
        echo "<!-- IPP Audit: Critical Path Start -->\n";
        
        // Analyze enqueued styles in head
        if (isset($wp_styles->queue)) {
            foreach ($wp_styles->queue as $handle) {
                if (isset($wp_styles->registered[$handle])) {
                    $style = $wp_styles->registered[$handle];
                    
                    // Check if it's render-blocking
                    if ($this->is_render_blocking_style($style)) {
                        $this->render_blocking['styles'][] = array(
                            'handle' => $handle,
                            'src' => $style->src,
                            'size' => $this->get_resource_size($style->src),
                            'media' => $style->args,
                            'critical' => $this->is_critical_style($style)
                        );
                    }
                }
            }
        }
        
        // Analyze scripts in head
        if (isset($wp_scripts->queue)) {
            foreach ($wp_scripts->queue as $handle) {
                if (isset($wp_scripts->registered[$handle])) {
                    $script = $wp_scripts->registered[$handle];
                    
                    // Scripts in head without async/defer are render-blocking
                    if (!isset($script->extra['group']) || $script->extra['group'] !== 1) {
                        if (!$this->has_async_or_defer($script)) {
                            $this->render_blocking['scripts'][] = array(
                                'handle' => $handle,
                                'src' => $script->src,
                                'size' => $this->get_resource_size($script->src),
                                'critical' => $this->is_critical_script($script)
                            );
                        }
                    }
                }
            }
        }
    }
    
    /**
     * Mark end of critical rendering path
     */
    public function mark_critical_end() {
        echo "<!-- IPP Audit: Critical Path End -->\n";
    }
    
    /**
     * Analyze style tag
     */
    public function analyze_style_tag($tag, $handle, $href, $media) {
        // Check for critical CSS opportunity
        if ($this->should_inline_critical_css($handle, $href)) {
            $this->critical_css[] = array(
                'handle' => $handle,
                'href' => $href,
                'media' => $media,
                'tag' => $tag
            );
        }
        
        return $tag;
    }
    
    /**
     * Analyze script tag
     */
    public function analyze_script_tag($tag, $handle, $src) {
        // Check if script can be deferred
        if ($this->can_defer_script($handle, $src)) {
            // Mark for recommendation
            $this->render_blocking['deferrable'][] = array(
                'handle' => $handle,
                'src' => $src
            );
        }
        
        return $tag;
    }
    
    /**
     * Check if style is render-blocking
     */
    private function is_render_blocking_style($style) {
        // External stylesheets are render-blocking unless they have non-matching media
        if (!$style->src) {
            return false; // Inline styles
        }
        
        $media = $style->args;
        
        // Check media attribute
        if ($media === 'all' || $media === 'screen' || empty($media)) {
            return true;
        }
        
        // Print stylesheets are not render-blocking
        if ($media === 'print') {
            return false;
        }
        
        // Media queries might be render-blocking depending on viewport
        if (strpos($media, 'min-width') !== false || strpos($media, 'max-width') !== false) {
            return true; // Conservative: assume it's blocking
        }
        
        return false;
    }
    
    /**
     * Check if script has async or defer
     */
    private function has_async_or_defer($script) {
        if (isset($script->extra['strategy'])) {
            return in_array($script->extra['strategy'], array('async', 'defer'));
        }
        
        return false;
    }
    
    /**
     * Check if style is critical
     */
    private function is_critical_style($style) {
        $critical_patterns = array(
            'normalize',
            'reset',
            'typography',
            'grid',
            'layout',
            'header',
            'navigation',
            'above-the-fold'
        );
        
        $handle_lower = strtolower($style->handle);
        $src_lower = strtolower($style->src);
        
        foreach ($critical_patterns as $pattern) {
            if (strpos($handle_lower, $pattern) !== false || strpos($src_lower, $pattern) !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Check if script is critical
     */
    private function is_critical_script($script) {
        $critical_scripts = array(
            'jquery-core',
            'jquery',
            'wp-polyfill',
            'modernizr'
        );
        
        return in_array($script->handle, $critical_scripts);
    }
    
    /**
     * Should inline critical CSS
     */
    private function should_inline_critical_css($handle, $href) {
        // Don't inline external resources
        if ($this->is_external_url($href)) {
            return false;
        }
        
        // Check file size
        $size = $this->get_resource_size($href);
        
        // Only consider inlining small CSS files (< 50KB)
        if ($size > 51200) {
            return false;
        }
        
        // Check if it's a critical style
        $critical_handles = array('wp-block-library', 'theme-style', 'main', 'style');
        
        return in_array($handle, $critical_handles);
    }
    
    /**
     * Can defer script
     */
    private function can_defer_script($handle, $src) {
        // Scripts that typically can't be deferred
        $no_defer = array(
            'jquery-core',
            'jquery-migrate',
            'wp-polyfill',
            'modernizr'
        );
        
        if (in_array($handle, $no_defer)) {
            return false;
        }
        
        // Scripts with inline dependencies can't be deferred
        global $wp_scripts;
        if (isset($wp_scripts->registered[$handle])) {
            $script = $wp_scripts->registered[$handle];
            if (!empty($script->extra['data'])) {
                return false; // Has inline script
            }
        }
        
        return true;
    }
    
    /**
     * Get resource size
     */
    private function get_resource_size($url) {
        if (empty($url)) {
            return 0;
        }
        
        $file_path = $this->get_local_path($url);
        
        if ($file_path && file_exists($file_path)) {
            return filesize($file_path);
        }
        
        // For external resources, estimate based on common sizes
        return 50000; // 50KB estimate
    }
    
    /**
     * Check if URL is external
     */
    private function is_external_url($url) {
        if (empty($url)) {
            return false;
        }
        
        $site_host = parse_url(site_url(), PHP_URL_HOST);
        $url_host = parse_url($url, PHP_URL_HOST);
        
        if (!$url_host) {
            return false; // Relative URL
        }
        
        return $url_host !== $site_host;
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
        $paths = array(
            str_replace(site_url(), ABSPATH, $url),
            str_replace(home_url(), ABSPATH, $url)
        );
        
        foreach ($paths as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }
        
        return false;
    }
    
    /**
     * Analyze critical path
     */
    public function analyze_critical_path() {
        // Calculate metrics
        $metrics = array(
            'render_blocking_styles' => isset($this->render_blocking['styles']) ? count($this->render_blocking['styles']) : 0,
            'render_blocking_scripts' => isset($this->render_blocking['scripts']) ? count($this->render_blocking['scripts']) : 0,
            'total_blocking_size' => $this->calculate_blocking_size(),
            'critical_css_candidates' => count($this->critical_css),
            'deferrable_scripts' => isset($this->render_blocking['deferrable']) ? count($this->render_blocking['deferrable']) : 0
        );
        
        // Estimate impact
        $metrics['estimated_fcp_impact'] = $this->estimate_fcp_impact();
        $metrics['optimization_potential'] = $this->calculate_optimization_potential();
        
        // Store analysis
        set_transient('ipp_audit_critical_path', array(
            'render_blocking' => $this->render_blocking,
            'critical_css' => $this->critical_css,
            'metrics' => $metrics
        ), 300);
    }
    
    /**
     * Calculate total blocking size
     */
    private function calculate_blocking_size() {
        $total = 0;
        
        if (isset($this->render_blocking['styles'])) {
            foreach ($this->render_blocking['styles'] as $style) {
                $total += $style['size'];
            }
        }
        
        if (isset($this->render_blocking['scripts'])) {
            foreach ($this->render_blocking['scripts'] as $script) {
                $total += $script['size'];
            }
        }
        
        return $total;
    }
    
    /**
     * Estimate FCP impact
     */
    private function estimate_fcp_impact() {
        // Rough estimate: each render-blocking resource adds ~100-200ms
        $blocking_count = 0;
        
        if (isset($this->render_blocking['styles'])) {
            $blocking_count += count($this->render_blocking['styles']);
        }
        
        if (isset($this->render_blocking['scripts'])) {
            $blocking_count += count($this->render_blocking['scripts']);
        }
        
        // Estimate based on resource count and size
        $size_impact = $this->calculate_blocking_size() / 1024; // KB
        $count_impact = $blocking_count * 150; // 150ms per resource
        
        return $count_impact + ($size_impact * 10); // 10ms per KB
    }
    
    /**
     * Calculate optimization potential
     */
    private function calculate_optimization_potential() {
        $potential = 0;
        
        // Deferrable scripts
        if (isset($this->render_blocking['deferrable'])) {
            $potential += count($this->render_blocking['deferrable']) * 20;
        }
        
        // Critical CSS opportunities
        $potential += count($this->critical_css) * 15;
        
        // Non-critical render-blocking resources
        if (isset($this->render_blocking['styles'])) {
            foreach ($this->render_blocking['styles'] as $style) {
                if (!$style['critical']) {
                    $potential += 10;
                }
            }
        }
        
        return min(100, $potential);
    }
    
    /**
     * Generate recommendations
     */
    public function generate_recommendations() {
        // Render-blocking resources
        $blocking_count = 0;
        if (isset($this->render_blocking['styles'])) {
            $blocking_count += count($this->render_blocking['styles']);
        }
        if (isset($this->render_blocking['scripts'])) {
            $blocking_count += count($this->render_blocking['scripts']);
        }
        
        if ($blocking_count > 5) {
            IPP_Data_Store::save_recommendation(array(
                'type' => 'render_blocking',
                'severity' => $blocking_count > 10 ? 'high' : 'medium',
                'title' => 'Excessive Render-Blocking Resources',
                'description' => sprintf(
                    '%d render-blocking resources detected (estimated FCP impact: %dms). Consider inlining critical CSS and deferring non-critical resources.',
                    $blocking_count,
                    $this->estimate_fcp_impact()
                ),
                'impact_score' => min(100, $blocking_count * 8),
                'fix_difficulty' => 'medium',
                'data' => array(
                    'styles' => isset($this->render_blocking['styles']) ? $this->render_blocking['styles'] : array(),
                    'scripts' => isset($this->render_blocking['scripts']) ? $this->render_blocking['scripts'] : array()
                )
            ));
        }
        
        // Deferrable scripts
        if (isset($this->render_blocking['deferrable']) && count($this->render_blocking['deferrable']) > 0) {
            IPP_Data_Store::save_recommendation(array(
                'type' => 'deferrable_scripts',
                'severity' => 'medium',
                'title' => 'Scripts Can Be Deferred',
                'description' => sprintf(
                    '%d scripts can be deferred to improve initial page load. Add defer or async attributes to non-critical scripts.',
                    count($this->render_blocking['deferrable'])
                ),
                'impact_score' => count($this->render_blocking['deferrable']) * 15,
                'fix_difficulty' => 'easy',
                'data' => $this->render_blocking['deferrable']
            ));
        }
        
        // Critical CSS
        if (count($this->critical_css) > 0) {
            $total_size = 0;
            foreach ($this->critical_css as $css) {
                $total_size += $this->get_resource_size($css['href']);
            }
            
            if ($total_size < 51200) { // Less than 50KB
                IPP_Data_Store::save_recommendation(array(
                    'type' => 'critical_css',
                    'severity' => 'low',
                    'title' => 'Inline Critical CSS Opportunity',
                    'description' => sprintf(
                        '%d small CSS files could be inlined as critical CSS to eliminate render-blocking requests.',
                        count($this->critical_css)
                    ),
                    'impact_score' => count($this->critical_css) * 10,
                    'fix_difficulty' => 'medium',
                    'data' => $this->critical_css
                ));
            }
        }
    }
    
    /**
     * Get results
     */
    public function get_results() {
        return array(
            'render_blocking' => $this->render_blocking,
            'critical_css_candidates' => $this->critical_css,
            'metrics' => array(
                'total_blocking_resources' => isset($this->render_blocking['styles']) ? 
                    count($this->render_blocking['styles']) + 
                    (isset($this->render_blocking['scripts']) ? count($this->render_blocking['scripts']) : 0) : 0,
                'blocking_size' => $this->calculate_blocking_size(),
                'estimated_impact' => $this->estimate_fcp_impact(),
                'optimization_potential' => $this->calculate_optimization_potential()
            )
        );
    }
}