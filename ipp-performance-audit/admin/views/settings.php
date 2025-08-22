<?php

/**
 * Configuration Settings View
 *
 * @package IPP_Performance_Audit
 * @subpackage Admin/Views
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Handle form submission
if (isset($_POST['save_settings']) && wp_verify_nonce($_POST['ipp_settings_nonce'], 'save_ipp_settings')) {
    $settings = [
        'monitoring_enabled' => isset($_POST['monitoring_enabled']),
        'auto_monitoring' => isset($_POST['auto_monitoring']),
        'sample_rate' => intval($_POST['sample_rate']),
        'data_retention' => intval($_POST['data_retention']),
        'slow_query_threshold' => intval($_POST['slow_query_threshold']),
        'memory_threshold' => intval($_POST['memory_threshold']),
        'excluded_plugins' => array_map('sanitize_text_field', $_POST['excluded_plugins'] ?? []),
        'notification_email' => sanitize_email($_POST['notification_email']),
        'alert_thresholds' => [
            'load_time' => intval($_POST['alert_load_time']),
            'memory' => intval($_POST['alert_memory']),
            'queries' => intval($_POST['alert_queries'])
        ],
        'wpengine_integration' => isset($_POST['wpengine_integration']),
        'nitropack_detection' => isset($_POST['nitropack_detection']),
        'cdn_optimization' => isset($_POST['cdn_optimization'])
    ];
    
    update_option('ipp_performance_settings', $settings);
    echo '<div class="notice notice-success"><p>' . __('Settings saved successfully!', 'ipp-performance-audit') . '</p></div>';
}

// Get current settings
$settings = get_option('ipp_performance_settings', [
    'monitoring_enabled' => true,
    'auto_monitoring' => false,
    'sample_rate' => 100,
    'data_retention' => 30,
    'slow_query_threshold' => 100,
    'memory_threshold' => 64,
    'excluded_plugins' => [],
    'notification_email' => get_option('admin_email'),
    'alert_thresholds' => [
        'load_time' => 3000,
        'memory' => 128,
        'queries' => 100
    ],
    'wpengine_integration' => true,
    'nitropack_detection' => true,
    'cdn_optimization' => true
]);

// Get all plugins for exclusion list
$all_plugins = get_plugins();
?>

<div class="wrap ipp-audit-settings">
    <h1><?php _e('IPP Performance Audit Settings', 'ipp-performance-audit'); ?></h1>
    
    <form method="post" action="">
        <?php wp_nonce_field('save_ipp_settings', 'ipp_settings_nonce'); ?>
        
        <div class="ipp-settings-tabs">
            <nav class="nav-tab-wrapper">
                <a href="#general" class="nav-tab nav-tab-active"><?php _e('General', 'ipp-performance-audit'); ?></a>
                <a href="#monitoring" class="nav-tab"><?php _e('Monitoring', 'ipp-performance-audit'); ?></a>
                <a href="#thresholds" class="nav-tab"><?php _e('Thresholds', 'ipp-performance-audit'); ?></a>
                <a href="#exclusions" class="nav-tab"><?php _e('Exclusions', 'ipp-performance-audit'); ?></a>
                <a href="#integrations" class="nav-tab"><?php _e('Integrations', 'ipp-performance-audit'); ?></a>
                <a href="#notifications" class="nav-tab"><?php _e('Notifications', 'ipp-performance-audit'); ?></a>
                <a href="#advanced" class="nav-tab"><?php _e('Advanced', 'ipp-performance-audit'); ?></a>
            </nav>
            
            <!-- General Settings -->
            <div id="general" class="tab-content active">
                <h2><?php _e('General Settings', 'ipp-performance-audit'); ?></h2>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Performance Monitoring', 'ipp-performance-audit'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="monitoring_enabled" value="1" <?php checked($settings['monitoring_enabled']); ?>>
                                <?php _e('Enable performance monitoring', 'ipp-performance-audit'); ?>
                            </label>
                            <p class="description"><?php _e('Track plugin performance, database queries, and asset loading in real-time.', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Automatic Monitoring', 'ipp-performance-audit'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="auto_monitoring" value="1" <?php checked($settings['auto_monitoring']); ?>>
                                <?php _e('Start monitoring automatically on page load', 'ipp-performance-audit'); ?>
                            </label>
                            <p class="description"><?php _e('Automatically begin tracking when WordPress loads. Disable for manual control.', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Data Retention', 'ipp-performance-audit'); ?></th>
                        <td>
                            <input type="number" name="data_retention" value="<?php echo esc_attr($settings['data_retention']); ?>" min="1" max="365" class="small-text">
                            <?php _e('days', 'ipp-performance-audit'); ?>
                            <p class="description"><?php _e('How long to keep performance data before automatic cleanup.', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>
            
            <!-- Monitoring Settings -->
            <div id="monitoring" class="tab-content">
                <h2><?php _e('Monitoring Configuration', 'ipp-performance-audit'); ?></h2>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Sample Rate', 'ipp-performance-audit'); ?></th>
                        <td>
                            <input type="number" name="sample_rate" value="<?php echo esc_attr($settings['sample_rate']); ?>" min="1" max="100" class="small-text">%
                            <p class="description"><?php _e('Percentage of requests to monitor. Lower values reduce overhead.', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Monitor Admin Pages', 'ipp-performance-audit'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="monitor_admin" value="1" <?php checked($settings['monitor_admin'] ?? false); ?>>
                                <?php _e('Track performance in WordPress admin', 'ipp-performance-audit'); ?>
                            </label>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Monitor AJAX Requests', 'ipp-performance-audit'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="monitor_ajax" value="1" <?php checked($settings['monitor_ajax'] ?? true); ?>>
                                <?php _e('Track AJAX and REST API calls', 'ipp-performance-audit'); ?>
                            </label>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Monitor Cron Jobs', 'ipp-performance-audit'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="monitor_cron" value="1" <?php checked($settings['monitor_cron'] ?? false); ?>>
                                <?php _e('Track background cron job performance', 'ipp-performance-audit'); ?>
                            </label>
                        </td>
                    </tr>
                </table>
            </div>
            
            <!-- Threshold Settings -->
            <div id="thresholds" class="tab-content">
                <h2><?php _e('Performance Thresholds', 'ipp-performance-audit'); ?></h2>
                <p><?php _e('Define thresholds for identifying performance issues.', 'ipp-performance-audit'); ?></p>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Slow Query Threshold', 'ipp-performance-audit'); ?></th>
                        <td>
                            <input type="number" name="slow_query_threshold" value="<?php echo esc_attr($settings['slow_query_threshold']); ?>" min="10" max="1000" class="small-text">ms
                            <p class="description"><?php _e('Queries taking longer than this are flagged as slow.', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Memory Warning Level', 'ipp-performance-audit'); ?></th>
                        <td>
                            <input type="number" name="memory_threshold" value="<?php echo esc_attr($settings['memory_threshold']); ?>" min="16" max="512" class="small-text">MB
                            <p class="description"><?php _e('Warn when memory usage exceeds this limit.', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Alert Thresholds', 'ipp-performance-audit'); ?></th>
                        <td>
                            <div class="threshold-group">
                                <label><?php _e('Page Load Time:', 'ipp-performance-audit'); ?>
                                    <input type="number" name="alert_load_time" value="<?php echo esc_attr($settings['alert_thresholds']['load_time']); ?>" min="100" max="10000" class="small-text">ms
                                </label>
                            </div>
                            <div class="threshold-group">
                                <label><?php _e('Memory Usage:', 'ipp-performance-audit'); ?>
                                    <input type="number" name="alert_memory" value="<?php echo esc_attr($settings['alert_thresholds']['memory']); ?>" min="32" max="1024" class="small-text">MB
                                </label>
                            </div>
                            <div class="threshold-group">
                                <label><?php _e('Database Queries:', 'ipp-performance-audit'); ?>
                                    <input type="number" name="alert_queries" value="<?php echo esc_attr($settings['alert_thresholds']['queries']); ?>" min="10" max="500" class="small-text">
                                </label>
                            </div>
                        </td>
                    </tr>
                </table>
            </div>
            
            <!-- Exclusion Settings -->
            <div id="exclusions" class="tab-content">
                <h2><?php _e('Exclusions', 'ipp-performance-audit'); ?></h2>
                <p><?php _e('Exclude specific plugins or pages from monitoring.', 'ipp-performance-audit'); ?></p>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Excluded Plugins', 'ipp-performance-audit'); ?></th>
                        <td>
                            <div class="excluded-plugins-list">
                                <?php foreach ($all_plugins as $plugin_file => $plugin_data): ?>
                                <label class="plugin-checkbox">
                                    <input type="checkbox" name="excluded_plugins[]" value="<?php echo esc_attr($plugin_file); ?>" 
                                           <?php checked(in_array($plugin_file, $settings['excluded_plugins'])); ?>>
                                    <?php echo esc_html($plugin_data['Name']); ?>
                                </label>
                                <?php endforeach; ?>
                            </div>
                            <p class="description"><?php _e('Selected plugins will not be monitored for performance.', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Excluded URLs', 'ipp-performance-audit'); ?></th>
                        <td>
                            <textarea name="excluded_urls" rows="5" cols="50" class="large-text"><?php echo esc_textarea($settings['excluded_urls'] ?? ''); ?></textarea>
                            <p class="description"><?php _e('Enter one URL pattern per line. Use * as wildcard.', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>
            
            <!-- Integration Settings -->
            <div id="integrations" class="tab-content">
                <h2><?php _e('Third-Party Integrations', 'ipp-performance-audit'); ?></h2>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('WP Engine', 'ipp-performance-audit'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="wpengine_integration" value="1" <?php checked($settings['wpengine_integration']); ?>>
                                <?php _e('Enable WP Engine specific optimizations', 'ipp-performance-audit'); ?>
                            </label>
                            <p class="description"><?php _e('Optimize for WP Engine hosting environment and integrate with their caching system.', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('NitroPack Detection', 'ipp-performance-audit'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="nitropack_detection" value="1" <?php checked($settings['nitropack_detection']); ?>>
                                <?php _e('Detect and analyze NitroPack optimization', 'ipp-performance-audit'); ?>
                            </label>
                            <p class="description"><?php _e('Monitor NitroBoost premium caching service performance.', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('CDN Analysis', 'ipp-performance-audit'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="cdn_optimization" value="1" <?php checked($settings['cdn_optimization']); ?>>
                                <?php _e('Analyze CDN usage and effectiveness', 'ipp-performance-audit'); ?>
                            </label>
                            <p class="description"><?php _e('Track assets served from CDN and measure performance impact.', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('WooCommerce', 'ipp-performance-audit'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="woocommerce_tracking" value="1" <?php checked($settings['woocommerce_tracking'] ?? true); ?>>
                                <?php _e('Enhanced WooCommerce performance tracking', 'ipp-performance-audit'); ?>
                            </label>
                            <p class="description"><?php _e('Special monitoring for cart, checkout, and product pages.', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>
            
            <!-- Notification Settings -->
            <div id="notifications" class="tab-content">
                <h2><?php _e('Notifications & Alerts', 'ipp-performance-audit'); ?></h2>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Notification Email', 'ipp-performance-audit'); ?></th>
                        <td>
                            <input type="email" name="notification_email" value="<?php echo esc_attr($settings['notification_email']); ?>" class="regular-text">
                            <p class="description"><?php _e('Email address for performance alerts and reports.', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Alert Types', 'ipp-performance-audit'); ?></th>
                        <td>
                            <label><input type="checkbox" name="alert_critical" value="1" <?php checked($settings['alert_critical'] ?? true); ?>> <?php _e('Critical Performance Issues', 'ipp-performance-audit'); ?></label><br>
                            <label><input type="checkbox" name="alert_degradation" value="1" <?php checked($settings['alert_degradation'] ?? true); ?>> <?php _e('Performance Degradation', 'ipp-performance-audit'); ?></label><br>
                            <label><input type="checkbox" name="alert_weekly" value="1" <?php checked($settings['alert_weekly'] ?? false); ?>> <?php _e('Weekly Summary Reports', 'ipp-performance-audit'); ?></label><br>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Dashboard Widget', 'ipp-performance-audit'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="dashboard_widget" value="1" <?php checked($settings['dashboard_widget'] ?? true); ?>>
                                <?php _e('Show performance widget on WordPress dashboard', 'ipp-performance-audit'); ?>
                            </label>
                        </td>
                    </tr>
                </table>
            </div>
            
            <!-- Advanced Settings -->
            <div id="advanced" class="tab-content">
                <h2><?php _e('Advanced Settings', 'ipp-performance-audit'); ?></h2>
                <p class="warning"><?php _e('⚠️ These settings can affect performance monitoring accuracy. Change with caution.', 'ipp-performance-audit'); ?></p>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Debug Mode', 'ipp-performance-audit'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="debug_mode" value="1" <?php checked($settings['debug_mode'] ?? false); ?>>
                                <?php _e('Enable debug logging', 'ipp-performance-audit'); ?>
                            </label>
                            <p class="description"><?php _e('Log detailed debugging information to wp-content/debug.log', 'ipp-performance-audit'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Database Tables', 'ipp-performance-audit'); ?></th>
                        <td>
                            <button type="button" class="button" id="optimize-tables">
                                <?php _e('Optimize Audit Tables', 'ipp-performance-audit'); ?>
                            </button>
                            <button type="button" class="button" id="reset-data">
                                <?php _e('Reset All Data', 'ipp-performance-audit'); ?>
                            </button>
                            <p class="description"><?php _e('Current database usage:', 'ipp-performance-audit'); ?> 
                                <?php 
                                $data_store = new IPP_Data_Store();
                                echo size_format($data_store->get_database_size());
                                ?>
                            </p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Export/Import', 'ipp-performance-audit'); ?></th>
                        <td>
                            <button type="button" class="button" id="export-settings">
                                <?php _e('Export Settings', 'ipp-performance-audit'); ?>
                            </button>
                            <button type="button" class="button" id="import-settings">
                                <?php _e('Import Settings', 'ipp-performance-audit'); ?>
                            </button>
                            <input type="file" id="import-file" style="display: none;" accept=".json">
                        </td>
                    </tr>
                </table>
            </div>
        </div>
        
        <p class="submit">
            <input type="submit" name="save_settings" class="button-primary" value="<?php _e('Save Settings', 'ipp-performance-audit'); ?>">
        </p>
    </form>
</div>