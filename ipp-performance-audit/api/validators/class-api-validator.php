<?php

/**
 * API Request Validator
 *
 * Handles validation and sanitization of API requests for the IPP Performance Audit plugin
 *
 * @package IPP_Performance_Audit
 * @subpackage API/Validators
 * @since 1.0.0
 */

namespace IPP_Performance_Audit\API\Validators;

if (!defined('ABSPATH')) {
    exit;
}

class API_Validator {
    
    /**
     * Validation rules for different endpoints
     *
     * @var array
     */
    private $rules = [
        'metrics' => [
            'plugin_slug' => ['type' => 'string', 'required' => false, 'sanitize' => 'sanitize_text_field'],
            'date_from' => ['type' => 'date', 'required' => false, 'sanitize' => 'sanitize_text_field'],
            'date_to' => ['type' => 'date', 'required' => false, 'sanitize' => 'sanitize_text_field'],
            'metric_type' => ['type' => 'enum', 'values' => ['memory', 'time', 'queries', 'all'], 'default' => 'all'],
            'page_type' => ['type' => 'string', 'required' => false, 'sanitize' => 'sanitize_text_field'],
            'limit' => ['type' => 'integer', 'min' => 1, 'max' => 500, 'default' => 100]
        ],
        'export' => [
            'format' => ['type' => 'enum', 'values' => ['json', 'csv', 'html'], 'default' => 'json'],
            'period' => ['type' => 'enum', 'values' => ['day', 'week', 'month', 'custom'], 'default' => 'week'],
            'include_recommendations' => ['type' => 'boolean', 'default' => true],
            'include_raw_data' => ['type' => 'boolean', 'default' => false]
        ],
        'control' => [
            'action' => ['type' => 'enum', 'values' => ['start', 'stop', 'pause', 'resume', 'reset'], 'required' => true],
            'module' => ['type' => 'string', 'required' => false, 'sanitize' => 'sanitize_text_field'],
            'duration' => ['type' => 'integer', 'min' => 60, 'max' => 86400, 'default' => 3600]
        ]
    ];
    
    /**
     * Validate request data against rules
     *
     * @param array $data Request data
     * @param string $endpoint Endpoint name
     * @return array|WP_Error Validated data or error
     */
    public function validate($data, $endpoint) {
        if (!isset($this->rules[$endpoint])) {
            return new \WP_Error('invalid_endpoint', __('Invalid endpoint specified', 'ipp-performance-audit'));
        }
        
        $rules = $this->rules[$endpoint];
        $validated = [];
        $errors = [];
        
        foreach ($rules as $field => $rule) {
            $value = isset($data[$field]) ? $data[$field] : null;
            
            // Check required fields
            if (!empty($rule['required']) && $value === null) {
                $errors[] = sprintf(__('Field "%s" is required', 'ipp-performance-audit'), $field);
                continue;
            }
            
            // Apply default if not set
            if ($value === null && isset($rule['default'])) {
                $validated[$field] = $rule['default'];
                continue;
            }
            
            // Skip optional fields with no value
            if ($value === null) {
                continue;
            }
            
            // Validate type
            $validation_result = $this->validate_type($value, $rule);
            if (is_wp_error($validation_result)) {
                $errors[] = sprintf(__('Field "%s": %s', 'ipp-performance-audit'), $field, $validation_result->get_error_message());
                continue;
            }
            
            // Sanitize if specified
            if (isset($rule['sanitize'])) {
                $value = call_user_func($rule['sanitize'], $value);
            }
            
            $validated[$field] = $value;
        }
        
        if (!empty($errors)) {
            return new \WP_Error('validation_failed', implode(', ', $errors));
        }
        
        return $validated;
    }
    
    /**
     * Validate value against type rules
     *
     * @param mixed $value Value to validate
     * @param array $rule Validation rule
     * @return bool|WP_Error True on success, error on failure
     */
    private function validate_type($value, $rule) {
        switch ($rule['type']) {
            case 'string':
                if (!is_string($value)) {
                    return new \WP_Error('invalid_type', __('Must be a string', 'ipp-performance-audit'));
                }
                break;
                
            case 'integer':
                if (!is_numeric($value)) {
                    return new \WP_Error('invalid_type', __('Must be a number', 'ipp-performance-audit'));
                }
                $value = intval($value);
                if (isset($rule['min']) && $value < $rule['min']) {
                    return new \WP_Error('out_of_range', sprintf(__('Must be at least %d', 'ipp-performance-audit'), $rule['min']));
                }
                if (isset($rule['max']) && $value > $rule['max']) {
                    return new \WP_Error('out_of_range', sprintf(__('Must be at most %d', 'ipp-performance-audit'), $rule['max']));
                }
                break;
                
            case 'boolean':
                if (!in_array($value, [true, false, 'true', 'false', '1', '0', 1, 0], true)) {
                    return new \WP_Error('invalid_type', __('Must be a boolean', 'ipp-performance-audit'));
                }
                break;
                
            case 'date':
                if (strtotime($value) === false) {
                    return new \WP_Error('invalid_type', __('Must be a valid date', 'ipp-performance-audit'));
                }
                break;
                
            case 'enum':
                if (!in_array($value, $rule['values'], true)) {
                    return new \WP_Error('invalid_value', sprintf(__('Must be one of: %s', 'ipp-performance-audit'), implode(', ', $rule['values'])));
                }
                break;
        }
        
        return true;
    }
    
    /**
     * Validate permissions for API request
     *
     * @param WP_REST_Request $request Request object
     * @return bool|WP_Error
     */
    public function check_permissions($request) {
        // Check nonce for security
        $nonce = $request->get_header('X-WP-Nonce');
        if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
            return new \WP_Error('invalid_nonce', __('Invalid security token', 'ipp-performance-audit'), ['status' => 403]);
        }
        
        // Check user capabilities
        if (!current_user_can('manage_options')) {
            return new \WP_Error('insufficient_permissions', __('You do not have permission to access this resource', 'ipp-performance-audit'), ['status' => 403]);
        }
        
        // Check rate limiting
        if ($this->is_rate_limited()) {
            return new \WP_Error('rate_limited', __('Too many requests. Please wait before trying again.', 'ipp-performance-audit'), ['status' => 429]);
        }
        
        return true;
    }
    
    /**
     * Check if current user is rate limited
     *
     * @return bool
     */
    private function is_rate_limited() {
        $user_id = get_current_user_id();
        $transient_key = 'ipp_api_rate_limit_' . $user_id;
        $requests = get_transient($transient_key);
        
        if ($requests === false) {
            set_transient($transient_key, 1, MINUTE_IN_SECONDS);
            return false;
        }
        
        if ($requests >= 60) { // 60 requests per minute
            return true;
        }
        
        set_transient($transient_key, $requests + 1, MINUTE_IN_SECONDS);
        return false;
    }
    
    /**
     * Sanitize and validate plugin slug
     *
     * @param string $slug Plugin slug
     * @return string|WP_Error
     */
    public function validate_plugin_slug($slug) {
        $slug = sanitize_text_field($slug);
        
        if (empty($slug)) {
            return new \WP_Error('invalid_slug', __('Plugin slug cannot be empty', 'ipp-performance-audit'));
        }
        
        // Check if plugin exists
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        
        $all_plugins = get_plugins();
        $plugin_found = false;
        
        foreach ($all_plugins as $plugin_file => $plugin_data) {
            if (strpos($plugin_file, $slug) !== false || $slug === dirname($plugin_file)) {
                $plugin_found = true;
                break;
            }
        }
        
        if (!$plugin_found) {
            return new \WP_Error('plugin_not_found', sprintf(__('Plugin "%s" not found', 'ipp-performance-audit'), $slug));
        }
        
        return $slug;
    }
    
    /**
     * Validate date range
     *
     * @param string $from Start date
     * @param string $to End date
     * @return bool|WP_Error
     */
    public function validate_date_range($from, $to) {
        $from_timestamp = strtotime($from);
        $to_timestamp = strtotime($to);
        
        if ($from_timestamp === false || $to_timestamp === false) {
            return new \WP_Error('invalid_date', __('Invalid date format', 'ipp-performance-audit'));
        }
        
        if ($from_timestamp > $to_timestamp) {
            return new \WP_Error('invalid_range', __('Start date must be before end date', 'ipp-performance-audit'));
        }
        
        // Limit to 90 days
        $diff_days = ($to_timestamp - $from_timestamp) / DAY_IN_SECONDS;
        if ($diff_days > 90) {
            return new \WP_Error('range_too_large', __('Date range cannot exceed 90 days', 'ipp-performance-audit'));
        }
        
        return true;
    }
}