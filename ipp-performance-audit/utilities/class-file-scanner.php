<?php
// File: ipp-performance-audit/utilities/class-file-scanner.php

/**
 * File system scanning utility
 */
class IPP_File_Scanner {
    
    /**
     * Scan cache for performance
     */
    private static $scan_cache = array();
    
    /**
     * Scan a plugin directory
     */
    public static function scan_plugin_directory($plugin_slug) {
        $cache_key = 'plugin_' . $plugin_slug;
        
        if (isset(self::$scan_cache[$cache_key])) {
            return self::$scan_cache[$cache_key];
        }
        
        $plugin_dir = WP_PLUGIN_DIR . '/' . $plugin_slug;
        
        if (!is_dir($plugin_dir)) {
            return false;
        }
        
        $result = array(
            'path' => $plugin_dir,
            'total_size' => 0,
            'file_count' => 0,
            'php_files' => array(),
            'js_files' => array(),
            'css_files' => array(),
            'image_files' => array(),
            'other_files' => array(),
            'largest_files' => array(),
            'directory_structure' => array()
        );
        
        // Scan directory recursively
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($plugin_dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $filepath = $file->getPathname();
                $filesize = $file->getSize();
                $extension = strtolower($file->getExtension());
                $relative_path = str_replace($plugin_dir . '/', '', $filepath);
                
                $result['total_size'] += $filesize;
                $result['file_count']++;
                
                $file_info = array(
                    'path' => $relative_path,
                    'size' => $filesize,
                    'size_formatted' => self::format_bytes($filesize),
                    'modified' => $file->getMTime(),
                    'permissions' => substr(sprintf('%o', $file->getPerms()), -4)
                );
                
                // Categorize files
                switch ($extension) {
                    case 'php':
                        $result['php_files'][] = $file_info;
                        break;
                    case 'js':
                        $result['js_files'][] = $file_info;
                        break;
                    case 'css':
                        $result['css_files'][] = $file_info;
                        break;
                    case 'jpg':
                    case 'jpeg':
                    case 'png':
                    case 'gif':
                    case 'svg':
                    case 'webp':
                        $result['image_files'][] = $file_info;
                        break;
                    default:
                        $result['other_files'][] = $file_info;
                }
                
                // Track largest files
                $result['largest_files'][] = $file_info;
            } elseif ($file->isDir()) {
                $dir_path = str_replace($plugin_dir . '/', '', $file->getPathname());
                $result['directory_structure'][] = $dir_path;
            }
        }
        
        // Sort largest files
        usort($result['largest_files'], function($a, $b) {
            return $b['size'] - $a['size'];
        });
        
        // Keep only top 10 largest files
        $result['largest_files'] = array_slice($result['largest_files'], 0, 10);
        
        // Add summary
        $result['summary'] = array(
            'total_size_formatted' => self::format_bytes($result['total_size']),
            'php_count' => count($result['php_files']),
            'js_count' => count($result['js_files']),
            'css_count' => count($result['css_files']),
            'image_count' => count($result['image_files']),
            'other_count' => count($result['other_files'])
        );
        
        self::$scan_cache[$cache_key] = $result;
        
        return $result;
    }
    
    /**
     * Find duplicate files across plugins
     */
    public static function find_duplicate_files($plugins = array()) {
        $file_hashes = array();
        $duplicates = array();
        
        if (empty($plugins)) {
            $plugins = get_plugins();
        }
        
        foreach ($plugins as $plugin_file => $plugin_data) {
            $plugin_slug = dirname($plugin_file);
            if ($plugin_slug === '.') {
                $plugin_slug = basename($plugin_file, '.php');
            }
            
            $plugin_dir = WP_PLUGIN_DIR . '/' . $plugin_slug;
            
            if (!is_dir($plugin_dir)) {
                continue;
            }
            
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($plugin_dir, RecursiveDirectoryIterator::SKIP_DOTS)
            );
            
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $filepath = $file->getPathname();
                    $filename = $file->getFilename();
                    
                    // Skip non-library files
                    if (!self::is_library_file($filename)) {
                        continue;
                    }
                    
                    $hash = md5_file($filepath);
                    $relative_path = str_replace(WP_PLUGIN_DIR . '/', '', $filepath);
                    
                    if (!isset($file_hashes[$hash])) {
                        $file_hashes[$hash] = array();
                    }
                    
                    $file_hashes[$hash][] = array(
                        'plugin' => $plugin_slug,
                        'file' => $relative_path,
                        'size' => $file->getSize(),
                        'name' => $filename
                    );
                }
            }
        }
        
        // Identify duplicates
        foreach ($file_hashes as $hash => $files) {
            if (count($files) > 1) {
                $duplicates[] = array(
                    'hash' => $hash,
                    'occurrences' => count($files),
                    'files' => $files,
                    'wasted_space' => ($files[0]['size'] * (count($files) - 1))
                );
            }
        }
        
        // Sort by wasted space
        usort($duplicates, function($a, $b) {
            return $b['wasted_space'] - $a['wasted_space'];
        });
        
        return $duplicates;
    }
    
    /**
     * Check if file is likely a library file
     */
    private static function is_library_file($filename) {
        $library_patterns = array(
            'jquery',
            'bootstrap',
            'fontawesome',
            'select2',
            'datatables',
            'moment',
            'lodash',
            'underscore',
            'backbone',
            'angular',
            'react',
            'vue',
            '.min.js',
            '.min.css',
            'vendor/',
            'lib/',
            'libraries/',
            'node_modules/'
        );
        
        $filename_lower = strtolower($filename);
        
        foreach ($library_patterns as $pattern) {
            if (strpos($filename_lower, $pattern) !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Analyze file permissions
     */
    public static function check_file_permissions($directory) {
        $issues = array();
        
        if (!is_dir($directory)) {
            return $issues;
        }
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        foreach ($iterator as $file) {
            $filepath = $file->getPathname();
            $perms = fileperms($filepath);
            $octal = substr(sprintf('%o', $perms), -4);
            
            // Check for insecure permissions
            if ($file->isFile()) {
                if ($octal > '0644') {
                    $issues[] = array(
                        'file' => str_replace(ABSPATH, '', $filepath),
                        'current' => $octal,
                        'recommended' => '0644',
                        'type' => 'file',
                        'severity' => $octal >= '0666' ? 'high' : 'medium'
                    );
                }
            } elseif ($file->isDir()) {
                if ($octal > '0755') {
                    $issues[] = array(
                        'file' => str_replace(ABSPATH, '', $filepath),
                        'current' => $octal,
                        'recommended' => '0755',
                        'type' => 'directory',
                        'severity' => $octal >= '0777' ? 'high' : 'medium'
                    );
                }
            }
        }
        
        return $issues;
    }
    
    /**
     * Find unused files (files not loaded during execution)
     */
    public static function find_unused_files($plugin_slug) {
        $plugin_dir = WP_PLUGIN_DIR . '/' . $plugin_slug;
        $loaded_files = get_included_files();
        $unused_files = array();
        
        if (!is_dir($plugin_dir)) {
            return $unused_files;
        }
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($plugin_dir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $filepath = $file->getPathname();
                
                if (!in_array($filepath, $loaded_files)) {
                    $unused_files[] = array(
                        'path' => str_replace($plugin_dir . '/', '', $filepath),
                        'size' => $file->getSize(),
                        'size_formatted' => self::format_bytes($file->getSize()),
                        'modified' => date('Y-m-d H:i:s', $file->getMTime())
                    );
                }
            }
        }
        
        return $unused_files;
    }
    
    /**
     * Analyze autoload usage
     */
    public static function analyze_autoload($plugin_slug) {
        $plugin_dir = WP_PLUGIN_DIR . '/' . $plugin_slug;
        $autoload_files = array();
        
        // Common autoload file patterns
        $autoload_patterns = array(
            'vendor/autoload.php',
            'autoload.php',
            'includes/autoload.php',
            'lib/autoload.php',
            'composer.json'
        );
        
        foreach ($autoload_patterns as $pattern) {
            $file_path = $plugin_dir . '/' . $pattern;
            
            if (file_exists($file_path)) {
                $autoload_files[] = array(
                    'file' => $pattern,
                    'exists' => true,
                    'size' => filesize($file_path),
                    'type' => strpos($pattern, 'composer') !== false ? 'composer' : 'custom'
                );
            }
        }
        
        // Check for composer vendor directory
        $vendor_dir = $plugin_dir . '/vendor';
        if (is_dir($vendor_dir)) {
            $vendor_size = self::get_directory_size($vendor_dir);
            $autoload_files[] = array(
                'file' => 'vendor/',
                'exists' => true,
                'size' => $vendor_size,
                'type' => 'composer_vendor',
                'package_count' => self::count_composer_packages($vendor_dir)
            );
        }
        
        return $autoload_files;
    }
    
    /**
     * Get directory size recursively
     */
    private static function get_directory_size($directory) {
        $size = 0;
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += $file->getSize();
            }
        }
        
        return $size;
    }
    
    /**
     * Count composer packages
     */
    private static function count_composer_packages($vendor_dir) {
        $count = 0;
        
        if (!is_dir($vendor_dir)) {
            return $count;
        }
        
        $namespaces = scandir($vendor_dir);
        
        foreach ($namespaces as $namespace) {
            if ($namespace === '.' || $namespace === '..' || $namespace === 'composer') {
                continue;
            }
            
            $namespace_dir = $vendor_dir . '/' . $namespace;
            
            if (is_dir($namespace_dir)) {
                $packages = scandir($namespace_dir);
                $count += count(array_diff($packages, array('.', '..')));
            }
        }
        
        return $count;
    }
    
    /**
     * Format bytes to human readable
     */
    private static function format_bytes($bytes, $precision = 2) {
        $units = array('B', 'KB', 'MB', 'GB');
        
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        
        $bytes /= pow(1024, $pow);
        
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
    
    /**
     * Clear scan cache
     */
    public static function clear_cache() {
        self::$scan_cache = array();
    }
}