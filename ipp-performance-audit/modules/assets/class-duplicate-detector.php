<?php
// File: ipp-performance-audit/modules/assets/class-duplicate-detector.php

/**
 * Duplicate asset detection module
 */
class IPP_Duplicate_Detector {
    
    /**
     * Detected duplicates
     */
    private $duplicates = array();
    
    /**
     * Library versions
     */
    private $library_versions = array();
    
    /**
     * Similar files
     */
    private $similar_files = array();
    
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
        $loader->add_action('wp_enqueue_scripts', $this, 'detect_duplicates', 9999);
        $loader->add_action('admin_enqueue_scripts', $this, 'detect_duplicates', 9999);
        $loader->add_action('shutdown', $this, 'analyze_duplicates', 995);
    }
    
    /**
     * Detect duplicate assets
     */
    public function detect_duplicates() {
        global $wp_scripts, $wp_styles;
        
        // Detect duplicate scripts
        if (isset($wp_scripts->registered)) {
            $this->detect_duplicate_scripts($wp_scripts->registered);
        }
        
        // Detect duplicate styles
        if (isset($wp_styles->registered)) {
            $this->detect_duplicate_styles($wp_styles->registered);
        }
        
        // Check for duplicate libraries
        $this->detect_library_duplicates();
        
        // Check for similar files
        $this->detect_similar_files();
    }
    
    /**
     * Detect duplicate scripts
     */
    private function detect_duplicate_scripts($scripts) {
        $script_sources = array();
        $script_contents = array();
        
        foreach ($scripts as $handle => $script) {
            if (empty($script->src)) {
                continue;
            }
            
            // Normalize URL
            $src = $this->normalize_url($script->src);
            
            // Group by source
            if (!isset($script_sources[$src])) {
                $script_sources[$src] = array();
            }
            $script_sources[$src][] = $handle;
            
            // Detect library and version
            $library_info = $this->detect_library($script->src, $handle);
            if ($library_info) {
                if (!isset($this->library_versions[$library_info['name']])) {
                    $this->library_versions[$library_info['name']] = array();
                }
                
                $this->library_versions[$library_info['name']][] = array(
                    'handle' => $handle,
                    'version' => $library_info['version'],
                    'src' => $script->src,
                    'plugin' => $this->get_asset_plugin($script->src)
                );
            }
            
            // Check file content hash for exact duplicates
            $file_path = $this->get_local_path($script->src);
            if ($file_path && file_exists($file_path)) {
                $hash = md5_file($file_path);
                
                if (!isset($script_contents[$hash])) {
                    $script_contents[$hash] = array();
                }
                
                $script_contents[$hash][] = array(
                    'handle' => $handle,
                    'src' => $script->src,
                    'size' => filesize($file_path)
                );
            }
        }
        
        // Find duplicates
        foreach ($script_sources as $src => $handles) {
            if (count($handles) > 1) {
                $this->duplicates['exact_url'][] = array(
                    'type' => 'script',
                    'src' => $src,
                    'handles' => $handles
                );
            }
        }
        
        foreach ($script_contents as $hash => $files) {
            if (count($files) > 1) {
                $this->duplicates['exact_content'][] = array(
                    'type' => 'script',
                    'hash' => $hash,
                    'files' => $files,
                    'wasted_space' => ($files[0]['size'] * (count($files) - 1))
                );
            }
        }
    }
    
    /**
     * Detect duplicate styles
     */
    private function detect_duplicate_styles($styles) {
        $style_sources = array();
        $style_contents = array();
        
        foreach ($styles as $handle => $style) {
            if (empty($style->src)) {
                continue;
            }
            
            // Normalize URL
            $src = $this->normalize_url($style->src);
            
            // Group by source
            if (!isset($style_sources[$src])) {
                $style_sources[$src] = array();
            }
            $style_sources[$src][] = $handle;
            
            // Check file content hash
            $file_path = $this->get_local_path($style->src);
            if ($file_path && file_exists($file_path)) {
                $hash = md5_file($file_path);
                
                if (!isset($style_contents[$hash])) {
                    $style_contents[$hash] = array();
                }
                
                $style_contents[$hash][] = array(
                    'handle' => $handle,
                    'src' => $style->src,
                    'size' => filesize($file_path)
                );
            }
        }
        
        // Find duplicates
        foreach ($style_sources as $src => $handles) {
            if (count($handles) > 1) {
                $this->duplicates['exact_url'][] = array(
                    'type' => 'style',
                    'src' => $src,
                    'handles' => $handles
                );
            }
        }
        
        foreach ($style_contents as $hash => $files) {
            if (count($files) > 1) {
                $this->duplicates['exact_content'][] = array(
                    'type' => 'style',
                    'hash' => $hash,
                    'files' => $files,
                    'wasted_space' => ($files[0]['size'] * (count($files) - 1))
                );
            }
        }
    }
    
    /**
     * Detect library duplicates
     */
    private function detect_library_duplicates() {
        foreach ($this->library_versions as $library => $versions) {
            if (count($versions) > 1) {
                // Sort by version
                usort($versions, function($a, $b) {
                    return version_compare($b['version'], $a['version']);
                });
                
                $this->duplicates['libraries'][] = array(
                    'library' => $library,
                    'versions' => $versions,
                    'count' => count($versions),
                    'latest_version' => $versions[0]['version'],
                    'outdated' => array_slice($versions, 1)
                );
            }
        }
    }
    
    /**
     * Detect similar files
     */
    private function detect_similar_files() {
        global $wp_scripts, $wp_styles;
        
        // Common patterns for similar files
        $patterns = array(
            'jquery' => '/jquery[.-]?([\d.]+)?/',
            'bootstrap' => '/bootstrap[.-]?([\d.]+)?/',
            'fontawesome' => '/font-?awesome[.-]?([\d.]+)?/',
            'select2' => '/select2[.-]?([\d.]+)?/',
            'datatables' => '/datatables?[.-]?([\d.]+)?/',
            'slick' => '/slick[.-]?([\d.]+)?/',
            'swiper' => '/swiper[.-]?([\d.]+)?/',
            'lodash' => '/lodash[.-]?([\d.]+)?/',
            'moment' => '/moment[.-]?([\d.]+)?/',
            'chart' => '/chart\.?js[.-]?([\d.]+)?/'
        );
        
        foreach ($patterns as $library => $pattern) {
            $matches = array();
            
            // Check scripts
            if (isset($wp_scripts->registered)) {
                foreach ($wp_scripts->registered as $handle => $script) {
                    if (preg_match($pattern, $script->src) || preg_match($pattern, $handle)) {
                        $matches[] = array(
                            'type' => 'script',
                            'handle' => $handle,
                            'src' => $script->src
                        );
                    }
                }
            }
            
            // Check styles
            if (isset($wp_styles->registered)) {
                foreach ($wp_styles->registered as $handle => $style) {
                    if (preg_match($pattern, $style->src) || preg_match($pattern, $handle)) {
                        $matches[] = array(
                            'type' => 'style',
                            'handle' => $handle,
                            'src' => $style->src
                        );
                    }
                }
            }
            
            if (count($matches) > 1) {
                $this->similar_files[$library] = $matches;
            }
        }
    }
    
    /**
     * Detect library name and version
     */
    private function detect_library($src, $handle) {
        $libraries = array(
            'jquery' => array(
                'pattern' => '/jquery[.-]?([\d.]+)?/',
                'version_pattern' => '/([\d.]+)/'
            ),
            'jquery-ui' => array(
                'pattern' => '/jquery[.-]?ui[.-]?([\d.]+)?/',
                'version_pattern' => '/([\d.]+)/'
            ),
            'bootstrap' => array(
                'pattern' => '/bootstrap[.-]?([\d.]+)?/',
                'version_pattern' => '/([\d.]+)/'
            ),
            'react' => array(
                'pattern' => '/react[.-]?([\d.]+)?/',
                'version_pattern' => '/([\d.]+)/'
            ),
            'vue' => array(
                'pattern' => '/vue[.-]?([\d.]+)?/',
                'version_pattern' => '/([\d.]+)/'
            ),
            'lodash' => array(
                'pattern' => '/lodash[.-]?([\d.]+)?/',
                'version_pattern' => '/([\d.]+)/'
            ),
            'moment' => array(
                'pattern' => '/moment[.-]?([\d.]+)?/',
                'version_pattern' => '/([\d.]+)/'
            )
        );
        
        foreach ($libraries as $name => $config) {
            if (preg_match($config['pattern'], $src . $handle)) {
                $version = 'unknown';
                
                // Try to extract version from URL
                if (preg_match($config['version_pattern'], $src, $matches)) {
                    $version = $matches[1];
                }
                
                // Try to get version from file content
                if ($version === 'unknown') {
                    $file_path = $this->get_local_path($src);
                    if ($file_path && file_exists($file_path)) {
                        $content = file_get_contents($file_path, false, null, 0, 2000);
                        if (preg_match('/[vV]ersion[:\s]*([\d.]+)/', $content, $matches)) {
                            $version = $matches[1];
                        }
                    }
                }
                
                return array(
                    'name' => $name,
                    'version' => $version
                );
            }
        }
        
        return null;
    }
    
    /**
     * Normalize URL
     */
    private function normalize_url($url) {
        // Remove query strings
        $url = strtok($url, '?');
        
        // Remove protocol
        $url = str_replace(array('http://', 'https://'), '//', $url);
        
        // Remove trailing slashes
        $url = rtrim($url, '/');
        
        return $url;
    }
    
    /**
     * Get local path from URL
     */
    private function get_local_path($url) {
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
     * Get asset plugin
     */
    private function get_asset_plugin($url) {
        if (strpos($url, plugins_url()) !== false) {
            $relative = str_replace(plugins_url() . '/', '', $url);
            $parts = explode('/', $relative);
            
            if (count($parts) > 0) {
                return $parts[0];
            }
        }
        
        return 'unknown';
    }
    
    /**
     * Analyze duplicates
     */
    public function analyze_duplicates() {
        $analysis = array(
            'duplicates' => $this->duplicates,
            'similar_files' => $this->similar_files,
            'library_versions' => $this->library_versions,
            'recommendations' => $this->generate_recommendations(),
            'potential_savings' => $this->calculate_savings()
        );
        
        // Store analysis
        set_transient('ipp_audit_duplicate_analysis', $analysis, 300);
        
        // Save recommendations
        $this->save_recommendations($analysis);
    }
    
    /**
     * Generate recommendations
     */
    private function generate_recommendations() {
        $recommendations = array();
        
        // Exact duplicates
        if (isset($this->duplicates['exact_content'])) {
            foreach ($this->duplicates['exact_content'] as $duplicate) {
                $recommendations[] = array(
                    'type' => 'exact_duplicate',
                    'severity' => 'high',
                    'message' => sprintf(
                        '%d identical %s files detected. Remove duplicates to save %s.',
                        count($duplicate['files']),
                        $duplicate['type'],
                        size_format($duplicate['wasted_space'])
                    ),
                    'files' => $duplicate['files']
                );
            }
        }
        
        // Library version conflicts
        if (isset($this->duplicates['libraries'])) {
            foreach ($this->duplicates['libraries'] as $library) {
                $recommendations[] = array(
                    'type' => 'version_conflict',
                    'severity' => 'medium',
                    'message' => sprintf(
                        'Multiple versions of %s detected (%d versions). Latest: %s',
                        $library['library'],
                        $library['count'],
                        $library['latest_version']
                    ),
                    'versions' => $library['versions']
                );
            }
        }
        
        // Similar files
        foreach ($this->similar_files as $library => $files) {
            $recommendations[] = array(
                'type' => 'similar_files',
                'severity' => 'low',
                'message' => sprintf(
                    '%d potentially duplicate %s files detected',
                    count($files),
                    $library
                ),
                'files' => $files
            );
        }
        
        return $recommendations;
    }
    
    /**
     * Calculate potential savings
     */
    private function calculate_savings() {
        $total_wasted_bytes = 0;
        $duplicate_count = 0;
        
        if (isset($this->duplicates['exact_content'])) {
            foreach ($this->duplicates['exact_content'] as $duplicate) {
                $total_wasted_bytes += $duplicate['wasted_space'];
                $duplicate_count += count($duplicate['files']) - 1;
            }
        }
        
        return array(
            'wasted_space' => $total_wasted_bytes,
            'wasted_space_formatted' => size_format($total_wasted_bytes),
            'duplicate_files' => $duplicate_count,
            'potential_requests_saved' => $duplicate_count
        );
    }
    
    /**
     * Save recommendations
     */
    private function save_recommendations($analysis) {
        if (!empty($analysis['duplicates']['exact_content'])) {
            $total_wasted = $analysis['potential_savings']['wasted_space'];
            
            IPP_Data_Store::save_recommendation(array(
                'type' => 'duplicate_assets',
                'severity' => $total_wasted > 500000 ? 'high' : 'medium',
                'title' => 'Duplicate Assets Detected',
                'description' => sprintf(
                    'Found %d duplicate files wasting %s. Consolidating these files would reduce page weight and load time.',
                    $analysis['potential_savings']['duplicate_files'],
                    $analysis['potential_savings']['wasted_space_formatted']
                ),
                'impact_score' => min(100, $total_wasted / 10000),
                'fix_difficulty' => 'medium',
                'data' => $analysis['duplicates']
            ));
        }
        
        if (!empty($analysis['duplicates']['libraries'])) {
            foreach ($analysis['duplicates']['libraries'] as $library) {
                IPP_Data_Store::save_recommendation(array(
                    'type' => 'library_conflict',
                    'severity' => 'medium',
                    'title' => sprintf('Multiple %s Versions', ucfirst($library['library'])),
                    'description' => sprintf(
                        '%d different versions of %s are loaded. Standardize to version %s to avoid conflicts.',
                        $library['count'],
                        $library['library'],
                        $library['latest_version']
                    ),
                    'impact_score' => $library['count'] * 20,
                    'fix_difficulty' => 'hard',
                    'data' => $library
                ));
            }
        }
    }
    
    /**
     * Get results
     */
    public function get_results() {
        return array(
            'duplicates' => $this->duplicates,
            'similar_files' => $this->similar_files,
            'library_versions' => $this->library_versions,
            'potential_savings' => $this->calculate_savings()
        );
    }
}