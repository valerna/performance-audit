<?php
// File: ipp-performance-audit/utilities/class-plugin-detector.php

/**
 * Plugin detection and analysis utility
 */
class IPP_Plugin_Detector {
    
    /**
     * Cache for plugin data
     */
    private static $plugin_cache = null;
    
    /**
     * Get all plugin information
     */
    public static function get_all_plugins_info() {
        if (self::$plugin_cache !== null) {
            return self::$plugin_cache;
        }
        
        $all_plugins = get_plugins();
        $active_plugins = get_option('active_plugins', array());
        $network_active_plugins = is_multisite() ? get_site_option('active_sitewide_plugins', array()) : array();
        
        $plugins_info = array();
        
        foreach ($all_plugins as $plugin_file => $plugin_data) {
            $is_active = in_array($plugin_file, $active_plugins) || isset($network_active_plugins[$plugin_file]);
            
            $plugin_slug = dirname($plugin_file);
            if ($plugin_slug === '.') {
                $plugin_slug = basename($plugin_file, '.php');
            }
            
            $plugins_info[$plugin_file] = array(
                'name' => $plugin_data['Name'],
                'version' => $plugin_data['Version'],
                'author' => $plugin_data['Author'],
                'description' => $plugin_data['Description'],
                'plugin_uri' => $plugin_data['PluginURI'],
                'text_domain' => $plugin_data['TextDomain'],
                'domain_path' => $plugin_data['DomainPath'],
                'network' => $plugin_data['Network'],
                'requires_wp' => isset($plugin_data['RequiresWP']) ? $plugin_data['RequiresWP'] : '',
                'requires_php' => isset($plugin_data['RequiresPHP']) ? $plugin_data['RequiresPHP'] : '',
                'slug' => $plugin_slug,
                'file' => $plugin_file,
                'path' => WP_PLUGIN_DIR . '/' . $plugin_file,
                'dir' => WP_PLUGIN_DIR . '/' . dirname($plugin_file),
                'is_active' => $is_active,
                'is_network_active' => isset($network_active_plugins[$plugin_file]),
                'load_order' => $is_active ? array_search($plugin_file, $active_plugins) : null,
                'type' => self::detect_plugin_type($plugin_file, $plugin_data)
            );
        }
        
        self::$plugin_cache = $plugins_info;
        
        return $plugins_info;
    }
    
    /**
     * Detect plugin type based on patterns
     */
    private static function detect_plugin_type($plugin_file, $plugin_data) {
        $name_lower = strtolower($plugin_data['Name']);
        $file_lower = strtolower($plugin_file);
        
        // E-commerce
        if (strpos($file_lower, 'woocommerce') !== false || strpos($name_lower, 'commerce') !== false) {
            return 'ecommerce';
        }
        
        // SEO
        if (strpos($name_lower, 'seo') !== false || strpos($file_lower, 'yoast') !== false) {
            return 'seo';
        }
        
        // Security
        if (strpos($name_lower, 'security') !== false || strpos($file_lower, 'wordfence') !== false || 
            strpos($file_lower, 'sucuri') !== false || strpos($file_lower, 'ithemes-security') !== false) {
            return 'security';
        }
        
        // Performance/Cache
        if (IPP_Audit_Constants::is_cache_plugin($plugin_file) || 
            IPP_Audit_Constants::is_optimization_plugin($plugin_file)) {
            return 'performance';
        }
        
        // Media
        if (strpos($name_lower, 'media') !== false || strpos($name_lower, 'image') !== false ||
            strpos($name_lower, 'gallery') !== false || strpos($file_lower, 'zoom') !== false) {
            return 'media';
        }
        
        // Forms
        if (strpos($name_lower, 'form') !== false || strpos($file_lower, 'contact-form') !== false ||
            strpos($file_lower, 'gravity') !== false || strpos($file_lower, 'wpforms') !== false) {
            return 'forms';
        }
        
        // Analytics
        if (strpos($name_lower, 'analytics') !== false || strpos($name_lower, 'statistics') !== false ||
            strpos($file_lower, 'google-analytics') !== false || strpos($file_lower, 'monster') !== false) {
            return 'analytics';
        }
        
        // Backup
        if (strpos($name_lower, 'backup') !== false || strpos($file_lower, 'updraft') !== false ||
            strpos($file_lower, 'backwpup') !== false) {
            return 'backup';
        }
        
        // Social
        if (strpos($name_lower, 'social') !== false || strpos($name_lower, 'share') !== false ||
            strpos($name_lower, 'facebook') !== false || strpos($name_lower, 'twitter') !== false) {
            return 'social';
        }
        
        // Builder/Editor
        if (strpos($name_lower, 'builder') !== false || strpos($name_lower, 'elementor') !== false ||
            strpos($file_lower, 'beaver') !== false || strpos($file_lower, 'divi') !== false) {
            return 'builder';
        }
        
        return 'other';
    }
    
    /**
     * Get plugin by file path during runtime
     */
    public static function detect_plugin_from_file($file_path) {
        $plugins = self::get_all_plugins_info();
        
        // Normalize the file path
        $file_path = wp_normalize_path($file_path);
        
        foreach ($plugins as $plugin_file => $plugin_info) {
            $plugin_dir = wp_normalize_path($plugin_info['dir']);
            
            if (strpos($file_path, $plugin_dir) === 0) {
                return $plugin_info;
            }
        }
        
        // Check if it's a mu-plugin
        if (strpos($file_path, wp_normalize_path(WPMU_PLUGIN_DIR)) === 0) {
            return array(
                'name' => 'Must-Use Plugin',
                'slug' => 'mu-plugin',
                'type' => 'mu-plugin'
            );
        }
        
        // Check if it's a theme file
        if (strpos($file_path, wp_normalize_path(get_theme_root())) === 0) {
            return array(
                'name' => 'Theme',
                'slug' => get_template(),
                'type' => 'theme'
            );
        }
        
        // Check if it's WordPress core
        if (strpos($file_path, wp_normalize_path(ABSPATH . 'wp-includes')) === 0 ||
            strpos($file_path, wp_normalize_path(ABSPATH . 'wp-admin')) === 0) {
            return array(
                'name' => 'WordPress Core',
                'slug' => 'wordpress-core',
                'type' => 'core'
            );
        }
        
        return false;
    }
    
    /**
     * Get plugin dependencies
     */
    public static function get_plugin_dependencies($plugin_file) {
        $dependencies = array(
            'required_plugins' => array(),
            'php_extensions' => array(),
            'wp_functions' => array(),
            'classes' => array()
        );
        
        $plugin_path = WP_PLUGIN_DIR . '/' . $plugin_file;
        
        if (!file_exists($plugin_path)) {
            return $dependencies;
        }
        
        $content = file_get_contents($plugin_path);
        
        // Check for common PHP extensions
        $extensions = array('curl', 'json', 'mysqli', 'gd', 'mbstring', 'xml', 'zip', 'openssl');
        foreach ($extensions as $ext) {
            if (preg_match('/extension_loaded\s*\(\s*[\'"]' . $ext . '[\'"]\s*\)/', $content) ||
                preg_match('/function_exists\s*\(\s*[\'"]' . $ext . '_/', $content)) {
                $dependencies['php_extensions'][] = $ext;
            }
        }
        
        // Check for plugin dependencies
        if (preg_match_all('/is_plugin_active\s*\(\s*[\'"]([^\'"]*)[\'"]\s*\)/', $content, $matches)) {
            $dependencies['required_plugins'] = array_unique($matches[1]);
        }
        
        // Check for class dependencies
        if (preg_match_all('/class_exists\s*\(\s*[\'"]([^\'"]*)[\'"]\s*\)/', $content, $matches)) {
            $dependencies['classes'] = array_unique($matches[1]);
        }
        
        // Check for function dependencies
        if (preg_match_all('/function_exists\s*\(\s*[\'"]([^\'"]*)[\'"]\s*\)/', $content, $matches)) {
            $dependencies['wp_functions'] = array_unique($matches[1]);
        }
        
        return $dependencies;
    }
    
    /**
     * Analyze plugin hooks
     */
    public static function analyze_plugin_hooks($plugin_file) {
        $hooks = array(
            'actions' => array(),
            'filters' => array(),
            'shortcodes' => array(),
            'ajax_actions' => array(),
            'rest_routes' => array()
        );
        
        $plugin_dir = WP_PLUGIN_DIR . '/' . dirname($plugin_file);
        
        if (!is_dir($plugin_dir)) {
            return $hooks;
        }
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($plugin_dir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $content = file_get_contents($file->getPathname());
                
                // Find add_action calls
                if (preg_match_all('/add_action\s*\(\s*[\'"]([^\'"]*)[\'"]/i', $content, $matches)) {
                    foreach ($matches[1] as $hook) {
                        if (!isset($hooks['actions'][$hook])) {
                            $hooks['actions'][$hook] = 0;
                        }
                        $hooks['actions'][$hook]++;
                        
                        // Check for AJAX actions
                        if (strpos($hook, 'wp_ajax_') === 0) {
                            $ajax_action = str_replace(array('wp_ajax_', 'wp_ajax_nopriv_'), '', $hook);
                            if (!in_array($ajax_action, $hooks['ajax_actions'])) {
                                $hooks['ajax_actions'][] = $ajax_action;
                            }
                        }
                    }
                }
                
                // Find add_filter calls
                if (preg_match_all('/add_filter\s*\(\s*[\'"]([^\'"]*)[\'"]/i', $content, $matches)) {
                    foreach ($matches[1] as $hook) {
                        if (!isset($hooks['filters'][$hook])) {
                            $hooks['filters'][$hook] = 0;
                        }
                        $hooks['filters'][$hook]++;
                    }
                }
                
                // Find add_shortcode calls
                if (preg_match_all('/add_shortcode\s*\(\s*[\'"]([^\'"]*)[\'"]/i', $content, $matches)) {
                    $hooks['shortcodes'] = array_merge($hooks['shortcodes'], $matches[1]);
                }
                
                // Find REST route registrations
                if (preg_match_all('/register_rest_route\s*\(\s*[\'"]([^\'"]*)[\'"]\s*,\s*[\'"]([^\'"]*)[\'"]/i', $content, $matches)) {
                    for ($i = 0; $i < count($matches[0]); $i++) {
                        $hooks['rest_routes'][] = $matches[1][$i] . $matches[2][$i];
                    }
                }
            }
        }
        
        // Sort by usage count
        arsort($hooks['actions']);
        arsort($hooks['filters']);
        $hooks['shortcodes'] = array_unique($hooks['shortcodes']);
        $hooks['ajax_actions'] = array_unique($hooks['ajax_actions']);
        $hooks['rest_routes'] = array_unique($hooks['rest_routes']);
        
        return $hooks;
    }
    
    /**
     * Check plugin compatibility
     */
    public static function check_compatibility($plugin_file) {
        $plugin_data = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin_file);
        $issues = array();
        
        // Check PHP version
        if (!empty($plugin_data['RequiresPHP'])) {
            if (version_compare(PHP_VERSION, $plugin_data['RequiresPHP'], '<')) {
                $issues[] = array(
                    'type' => 'php_version',
                    'severity' => 'critical',
                    'message' => sprintf('Requires PHP %s or higher, current version is %s', 
                        $plugin_data['RequiresPHP'], PHP_VERSION)
                );
            }
        }
        
        // Check WordPress version
        if (!empty($plugin_data['RequiresWP'])) {
            global $wp_version;
            if (version_compare($wp_version, $plugin_data['RequiresWP'], '<')) {
                $issues[] = array(
                    'type' => 'wp_version',
                    'severity' => 'critical',
                    'message' => sprintf('Requires WordPress %s or higher, current version is %s', 
                        $plugin_data['RequiresWP'], $wp_version)
                );
            }
        }
        
        // Check for known conflicts
        $conflicts = self::check_known_conflicts($plugin_file);
        if (!empty($conflicts)) {
            foreach ($conflicts as $conflict) {
                $issues[] = array(
                    'type' => 'plugin_conflict',
                    'severity' => 'high',
                    'message' => $conflict
                );
            }
        }
        
        return $issues;
    }
    
    /**
     * Check for known plugin conflicts
     */
    private static function check_known_conflicts($plugin_file) {
        $conflicts = array();
        $active_plugins = get_option('active_plugins', array());
        
        // Define known conflict pairs
        $known_conflicts = array(
            'w3-total-cache/w3-total-cache.php' => array('wp-super-cache/wp-cache.php', 'wp-rocket/wp-rocket.php'),
            'wordfence/wordfence.php' => array('better-wp-security/better-wp-security.php'),
            'jetpack/jetpack.php' => array('wp-statistics/wp-statistics.php'),
        );
        
        if (isset($known_conflicts[$plugin_file])) {
            foreach ($known_conflicts[$plugin_file] as $conflicting_plugin) {
                if (in_array($conflicting_plugin, $active_plugins)) {
                    $conflicting_data = get_plugin_data(WP_PLUGIN_DIR . '/' . $conflicting_plugin);
                    $conflicts[] = sprintf('Potential conflict with %s', $conflicting_data['Name']);
                }
            }
        }
        
        return $conflicts;
    }
    
    /**
     * Get plugin statistics
     */
    public static function get_plugin_statistics() {
        $plugins = self::get_all_plugins_info();
        
        $stats = array(
            'total' => count($plugins),
            'active' => 0,
            'inactive' => 0,
            'network_active' => 0,
            'by_type' => array(),
            'update_available' => 0,
            'auto_update_enabled' => 0
        );
        
        $update_plugins = get_site_transient('update_plugins');
        $auto_updates = get_option('auto_update_plugins', array());
        
        foreach ($plugins as $plugin_file => $plugin_info) {
            if ($plugin_info['is_active']) {
                $stats['active']++;
            } else {
                $stats['inactive']++;
            }
            
            if ($plugin_info['is_network_active']) {
                $stats['network_active']++;
            }
            
            // Count by type
            $type = $plugin_info['type'];
            if (!isset($stats['by_type'][$type])) {
                $stats['by_type'][$type] = 0;
            }
            $stats['by_type'][$type]++;
            
            // Check for updates
            if (isset($update_plugins->response[$plugin_file])) {
                $stats['update_available']++;
            }
            
            // Check auto-updates
            if (in_array($plugin_file, $auto_updates)) {
                $stats['auto_update_enabled']++;
            }
        }
        
        return $stats;
    }
    
    /**
     * Clear plugin cache
     */
    public static function clear_cache() {
        self::$plugin_cache = null;
    }
}