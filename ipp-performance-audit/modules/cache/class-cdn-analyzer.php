<?php

namespace IPP_Performance_Audit\Modules\Cache;

use IPP_Performance_Audit\Storage\Data_Store;

/**
 * CDN Analyzer Class
 * 
 * Analyzes CDN usage patterns, identifies assets not being served through CDN,
 * and provides optimization recommendations for CDN configuration.
 *
 * @package IPP_Performance_Audit
 * @subpackage Modules/Cache
 */
class CDN_Analyzer {

    /**
     * Data store instance
     *
     * @var Data_Store
     */
    private $data_store;

    /**
     * Known CDN providers
     *
     * @var array
     */
    private $cdn_providers = [
        'cloudflare' => ['cloudflare.com', 'cloudflare-dns.com'],
        'cloudfront' => ['cloudfront.net', 'amazonaws.com'],
        'fastly' => ['fastly.net', 'fastlylb.net'],
        'maxcdn' => ['maxcdn.com', 'netdna-cdn.com'],
        'stackpath' => ['stackpath.com', 'stackpathcdn.com'],
        'bunnycdn' => ['bunnycdn.com', 'b-cdn.net'],
        'keycdn' => ['keycdn.com', 'kxcdn.com'],
        'wpengine' => ['wpengine.com', 'wp-engine.com'],
        'akamai' => ['akamai.net', 'akamaihd.net']
    ];

    /**
     * Detected CDN configuration
     *
     * @var array
     */
    private $cdn_config = [];

    /**
     * Asset analysis results
     *
     * @var array
     */
    private $asset_analysis = [];

    /**
     * Constructor
     */
    public function __construct() {
        $this->data_store = new Data_Store();
    }

    /**
     * Initialize CDN analyzer
     */
    public function init() {
        // Hook into asset loading to analyze CDN usage
        add_action('wp_enqueue_scripts', [$this, 'analyze_enqueued_assets'], 999999);
        add_action('admin_enqueue_scripts', [$this, 'analyze_admin_assets'], 999999);
        
        // Filter to analyze URLs
        add_filter('wp_get_attachment_url', [$this, 'track_attachment_url'], 10, 2);
        add_filter('style_loader_src', [$this, 'track_style_url'], 10, 2);
        add_filter('script_loader_src', [$this, 'track_script_url'], 10, 2);
        
        // Detect CDN configuration
        $this->detect_cdn_configuration();
    }

    /**
     * Detect CDN configuration
     */
    private function detect_cdn_configuration() {
        // Check for WP Engine CDN
        if (defined('WPE_CDN_DOMAIN') && WPE_CDN_DOMAIN) {
            $this->cdn_config['wpengine'] = [
                'enabled' => true,
                'domain' => WPE_CDN_DOMAIN,
                'type' => 'wpengine'
            ];
        }
        
        // Check for Cloudflare
        if ($this->is_cloudflare_active()) {
            $this->cdn_config['cloudflare'] = [
                'enabled' => true,
                'type' => 'cloudflare',
                'features' => $this->get_cloudflare_features()
            ];
        }
        
        // Check for W3 Total Cache CDN
        if (defined('W3TC') && function_exists('w3_instance')) {
            $w3_config = w3_instance('W3_Config');
            if ($w3_config && $w3_config->get_boolean('cdn.enabled')) {
                $this->cdn_config['w3tc'] = [
                    'enabled' => true,
                    'type' => $w3_config->get_string('cdn.engine'),
                    'domain' => $w3_config->get_string('cdn.domain')
                ];
            }
        }
        
        // Check for WP Rocket CDN
        if (function_exists('get_rocket_option')) {
            $cdn_url = get_rocket_option('cdn_cnames', []);
            if (!empty($cdn_url)) {
                $this->cdn_config['wp_rocket'] = [
                    'enabled' => true,
                    'domains' => $cdn_url
                ];
            }
        }
        
        // Check for Jetpack CDN (Photon)
        if (class_exists('Jetpack') && \Jetpack::is_module_active('photon')) {
            $this->cdn_config['jetpack'] = [
                'enabled' => true,
                'type' => 'photon',
                'domain' => 'i0.wp.com'
            ];
        }
    }

    /**
     * Check if Cloudflare is active
     *
     * @return bool
     */
    private function is_cloudflare_active() {
        // Check for Cloudflare plugin
        if (defined('CLOUDFLARE_VERSION')) {
            return true;
        }
        
        // Check server headers
        if (isset($_SERVER['HTTP_CF_RAY']) || isset($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            return true;
        }
        
        // Check for Cloudflare IPs
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if ($this->is_cloudflare_ip($ip)) {
            return true;
        }
        
        return false;
    }

    /**
     * Check if IP is from Cloudflare
     *
     * @param string $ip IP address
     * @return bool
     */
    private function is_cloudflare_ip($ip) {
        // Cloudflare IP ranges (simplified - should be updated regularly)
        $cf_ips = [
            '173.245.48.0/20',
            '103.21.244.0/22',
            '103.22.200.0/22',
            '103.31.4.0/22',
            '141.101.64.0/18',
            '108.162.192.0/18',
            '190.93.240.0/20',
            '188.114.96.0/20',
            '197.234.240.0/22',
            '198.41.128.0/17',
            '162.158.0.0/15',
            '104.16.0.0/12',
            '172.64.0.0/13',
            '131.0.72.0/22'
        ];
        
        foreach ($cf_ips as $range) {
            if ($this->ip_in_range($ip, $range)) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * Check if IP is in range
     *
     * @param string $ip IP address
     * @param string $range CIDR range
     * @return bool
     */
    private function ip_in_range($ip, $range) {
        list($subnet, $bits) = explode('/', $range);
        $ip_long = ip2long($ip);
        $subnet_long = ip2long($subnet);
        $mask = -1 << (32 - $bits);
        $subnet_long &= $mask;
        
        return ($ip_long & $mask) == $subnet_long;
    }

    /**
     * Get Cloudflare features
     *
     * @return array
     */
    private function get_cloudflare_features() {
        $features = [];
        
        // Check for various Cloudflare headers
        $headers = [
            'HTTP_CF_RAY' => 'ray_id',
            'HTTP_CF_VISITOR' => 'visitor_info',
            'HTTP_CF_CONNECTING_IP' => 'real_ip',
            'HTTP_CF_IPCOUNTRY' => 'geo_location',
            'HTTP_CF_CACHE_STATUS' => 'cache_status'
        ];
        
        foreach ($headers as $header => $feature) {
            if (isset($_SERVER[$header])) {
                $features[$feature] = $_SERVER[$header];
            }
        }
        
        return $features;
    }

    /**
     * Analyze enqueued assets
     */
    public function analyze_enqueued_assets() {
        global $wp_styles, $wp_scripts;
        
        $assets = [
            'styles' => [],
            'scripts' => [],
            'cdn_served' => 0,
            'local_served' => 0,
            'external_served' => 0
        ];
        
        // Analyze styles
        if (!empty($wp_styles->queue)) {
            foreach ($wp_styles->queue as $handle) {
                if (isset($wp_styles->registered[$handle])) {
                    $asset = $wp_styles->registered[$handle];
                    $analysis = $this->analyze_asset_url($asset->src, 'style', $handle);
                    $assets['styles'][] = $analysis;
                    
                    // Update counters
                    if ($analysis['cdn_served']) {
                        $assets['cdn_served']++;
                    } elseif ($analysis['location'] === 'local') {
                        $assets['local_served']++;
                    } else {
                        $assets['external_served']++;
                    }
                }
            }
        }
        
        // Analyze scripts
        if (!empty($wp_scripts->queue)) {
            foreach ($wp_scripts->queue as $handle) {
                if (isset($wp_scripts->registered[$handle])) {
                    $asset = $wp_scripts->registered[$handle];
                    $analysis = $this->analyze_asset_url($asset->src, 'script', $handle);
                    $assets['scripts'][] = $analysis;
                    
                    // Update counters
                    if ($analysis['cdn_served']) {
                        $assets['cdn_served']++;
                    } elseif ($analysis['location'] === 'local') {
                        $assets['local_served']++;
                    } else {
                        $assets['external_served']++;
                    }
                }
            }
        }
        
        $this->asset_analysis = $assets;
        $this->store_asset_analysis();
    }

    /**
     * Analyze admin assets
     */
    public function analyze_admin_assets() {
        // Similar to analyze_enqueued_assets but for admin area
        $this->analyze_enqueued_assets();
    }

    /**
     * Analyze asset URL
     *
     * @param string $url Asset URL
     * @param string $type Asset type
     * @param string $handle Asset handle
     * @return array Analysis results
     */
    private function analyze_asset_url($url, $type, $handle) {
        $analysis = [
            'handle' => $handle,
            'type' => $type,
            'url' => $url,
            'cdn_served' => false,
            'cdn_provider' => null,
            'location' => 'unknown',
            'size' => 0,
            'cacheable' => true,
            'issues' => []
        ];
        
        if (empty($url)) {
            $analysis['issues'][] = 'Empty URL';
            return $analysis;
        }
        
        // Parse URL
        $parsed = parse_url($url);
        if (!$parsed) {
            $analysis['issues'][] = 'Invalid URL';
            return $analysis;
        }
        
        // Determine location
        $site_host = parse_url(site_url(), PHP_URL_HOST);
        $asset_host = $parsed['host'] ?? $site_host;
        
        if ($asset_host === $site_host) {
            $analysis['location'] = 'local';
        } else {
            $analysis['location'] = 'external';
            
            // Check if it's a CDN
            foreach ($this->cdn_providers as $provider => $domains) {
                foreach ($domains as $domain) {
                    if (strpos($asset_host, $domain) !== false) {
                        $analysis['cdn_served'] = true;
                        $analysis['cdn_provider'] = $provider;
                        break 2;
                    }
                }
            }
        }
        
        // Check file size if local
        if ($analysis['location'] === 'local' && file_exists(ABSPATH . $parsed['path'])) {
            $analysis['size'] = filesize(ABSPATH . $parsed['path']);
            
            // Check if file is too large
            if ($analysis['size'] > 100000) { // 100KB
                $analysis['issues'][] = sprintf('Large file: %.2f KB', $analysis['size'] / 1024);
            }
        }
        
        // Check for query strings
        if (!empty($parsed['query'])) {
            $analysis['has_query_string'] = true;
            parse_str($parsed['query'], $query_params);
            
            // Check if version parameter
            if (!isset($query_params['ver']) && !isset($query_params['v'])) {
                $analysis['cacheable'] = false;
                $analysis['issues'][] = 'Non-version query string may prevent caching';
            }
        }
        
        // Check protocol
        if (isset($parsed['scheme']) && $parsed['scheme'] === 'http') {
            $analysis['issues'][] = 'Using HTTP instead of HTTPS';
        }
        
        return $analysis;
    }

    /**
     * Track attachment URL
     *
     * @param string $url Attachment URL
     * @param int $attachment_id Attachment ID
     * @return string
     */
    public function track_attachment_url($url, $attachment_id) {
        $this->analyze_asset_url($url, 'attachment', 'attachment-' . $attachment_id);
        return $url;
    }

    /**
     * Track style URL
     *
     * @param string $src Style source
     * @param string $handle Style handle
     * @return string
     */
    public function track_style_url($src, $handle) {
        $this->analyze_asset_url($src, 'style', $handle);
        return $src;
    }

    /**
     * Track script URL
     *
     * @param string $src Script source
     * @param string $handle Script handle
     * @return string
     */
    public function track_script_url($src, $handle) {
        $this->analyze_asset_url($src, 'script', $handle);
        return $src;
    }

    /**
     * Store asset analysis
     */
    private function store_asset_analysis() {
        if (empty($this->asset_analysis)) {
            return;
        }
        
        $this->data_store->insert('cdn_analysis', [
            'page_url' => $this->get_current_page_url(),
            'cdn_config' => json_encode($this->cdn_config),
            'asset_analysis' => json_encode($this->asset_analysis),
            'cdn_served' => $this->asset_analysis['cdn_served'],
            'local_served' => $this->asset_analysis['local_served'],
            'external_served' => $this->asset_analysis['external_served'],
            'created_at' => current_time('mysql')
        ]);
        
        // Store issues
        $this->identify_and_store_issues();
    }

    /**
     * Identify and store CDN issues
     */
    private function identify_and_store_issues() {
        $issues = [];
        
        // Check if CDN is configured but not being used
        if (!empty($this->cdn_config) && $this->asset_analysis['cdn_served'] === 0) {
            $issues[] = [
                'type' => 'cdn_not_utilized',
                'severity' => 'high',
                'message' => 'CDN is configured but assets are not being served through it'
            ];
        }
        
        // Check for high percentage of local assets
        $total_assets = $this->asset_analysis['cdn_served'] + 
                       $this->asset_analysis['local_served'] + 
                       $this->asset_analysis['external_served'];
        
        if ($total_assets > 0) {
            $local_percentage = ($this->asset_analysis['local_served'] / $total_assets) * 100;
            
            if ($local_percentage > 80) {
                $issues[] = [
                    'type' => 'high_local_assets',
                    'severity' => 'medium',
                    'message' => sprintf('%.1f%% of assets served locally', $local_percentage)
                ];
            }
        }
        
        // Check for mixed CDN providers
        $providers = [];
        foreach ($this->asset_analysis['styles'] as $asset) {
            if ($asset['cdn_provider']) {
                $providers[$asset['cdn_provider']] = true;
            }
        }
        foreach ($this->asset_analysis['scripts'] as $asset) {
            if ($asset['cdn_provider']) {
                $providers[$asset['cdn_provider']] = true;
            }
        }
        
        if (count($providers) > 2) {
            $issues[] = [
                'type' => 'multiple_cdn_providers',
                'severity' => 'low',
                'message' => 'Assets served from multiple CDN providers'
            ];
        }
        
        // Store issues
        foreach ($issues as $issue) {
            $this->data_store->insert('performance_issues', [
                'issue_type' => $issue['type'],
                'severity' => $issue['severity'],
                'component' => 'cdn',
                'details' => json_encode($issue),
                'created_at' => current_time('mysql')
            ]);
        }
    }

    /**
     * Get CDN optimization recommendations
     *
     * @return array
     */
    public function get_recommendations() {
        $recommendations = [];
        
        // Analyze recent data
        $recent_analysis = $this->data_store->get_results(
            "SELECT * FROM {$this->data_store->get_table_name('cdn_analysis')}
             ORDER BY created_at DESC
             LIMIT 100"
        );
        
        if (empty($recent_analysis)) {
            return $recommendations;
        }
        
        // Calculate averages
        $total_cdn = 0;
        $total_local = 0;
        $total_external = 0;
        
        foreach ($recent_analysis as $analysis) {
            $total_cdn += $analysis->cdn_served;
            $total_local += $analysis->local_served;
            $total_external += $analysis->external_served;
        }
        
        $total_assets = $total_cdn + $total_local + $total_external;
        
        if ($total_assets > 0) {
            $cdn_percentage = ($total_cdn / $total_assets) * 100;
            $local_percentage = ($total_local / $total_assets) * 100;
            
            // Recommendation based on CDN usage
            if ($cdn_percentage < 50) {
                $recommendations[] = [
                    'priority' => 'high',
                    'category' => 'cdn_usage',
                    'issue' => sprintf('Only %.1f%% of assets served through CDN', $cdn_percentage),
                    'solution' => 'Configure CDN to serve more static assets',
                    'impact' => 'Can reduce server load and improve global performance by 30-50%'
                ];
            }
            
            // Recommendation for local assets
            if ($local_percentage > 60) {
                $recommendations[] = [
                    'priority' => 'medium',
                    'category' => 'local_assets',
                    'issue' => sprintf('%.1f%% of assets served from origin server', $local_percentage),
                    'solution' => 'Move static assets to CDN',
                    'impact' => 'Can reduce bandwidth usage and improve page load times'
                ];
            }
        }
        
        // Check for missing CDN configuration
        if (empty($this->cdn_config)) {
            $recommendations[] = [
                'priority' => 'high',
                'category' => 'no_cdn',
                'issue' => 'No CDN configuration detected',
                'solution' => 'Implement a CDN solution like Cloudflare or WP Engine CDN',
                'impact' => 'Can improve global performance by 40-60%'
            ];
        }
        
        // Check for WP Engine specific optimizations
        if (isset($this->cdn_config['wpengine'])) {
            $recommendations[] = [
                'priority' => 'low',
                'category' => 'wpengine_cdn',
                'issue' => 'WP Engine CDN detected',
                'solution' => 'Ensure all static assets use WPE CDN domain',
                'impact' => 'Maximizes benefits of WP Engine infrastructure'
            ];
        }
        
        return $recommendations;
    }

    /**
     * Get current page URL
     *
     * @return string
     */
    private function get_current_page_url() {
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        
        return $protocol . '://' . $host . $uri;
    }

    /**
     * Get CDN statistics
     *
     * @return array
     */
    public function get_statistics() {
        return [
            'configuration' => $this->cdn_config,
            'providers_detected' => array_keys($this->cdn_config),
            'recent_analysis' => $this->asset_analysis,
            'recommendations' => $this->get_recommendations()
        ];
    }
}