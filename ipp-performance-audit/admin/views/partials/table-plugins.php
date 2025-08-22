<?php
// File: /admin/views/partials/

/**
 * Plugins Table Partial View
 * 
 * Displays detailed plugin performance metrics in a sortable table
 * Shows load time, memory usage, queries, and hooks for each plugin
 *
 * @package IPP_Performance_Audit
 * @subpackage Admin/Views/Partials
 */

// Exit if accessed directly
if (!defined('WPINC')) {
    die;
}

// Get plugin data
$plugins_data = isset($plugins_data) ? $plugins_data : [];
$sort_by = isset($_GET['orderby']) ? sanitize_text_field($_GET['orderby']) : 'load_time';
$order = isset($_GET['order']) ? sanitize_text_field($_GET['order']) : 'desc';
?>

<div class="ipp-plugins-table-container">
    <div class="table-header">
        <h3><?php esc_html_e('Plugin Performance Analysis', 'ipp-audit'); ?></h3>
        <div class="table-actions">
            <button type="button" class="button button-secondary" id="ipp-export-plugin-data">
                <span class="dashicons dashicons-download"></span>
                <?php esc_html_e('Export CSV', 'ipp-audit'); ?>
            </button>
            <button type="button" class="button button-secondary" id="ipp-refresh-plugin-data">
                <span class="dashicons dashicons-update"></span>
                <?php esc_html_e('Refresh Data', 'ipp-audit'); ?>
            </button>
        </div>
    </div>
    
    <div class="table-filters">
        <input type="text" id="ipp-plugin-search" class="regular-text" 
               placeholder="<?php esc_attr_e('Search plugins...', 'ipp-audit'); ?>">
        
        <select id="ipp-plugin-status-filter" class="plugin-filter">
            <option value=""><?php esc_html_e('All Plugins', 'ipp-audit'); ?></option>
            <option value="active"><?php esc_html_e('Active Only', 'ipp-audit'); ?></option>
            <option value="problematic"><?php esc_html_e('Problematic', 'ipp-audit'); ?></option>
            <option value="heavy"><?php esc_html_e('Heavy Load', 'ipp-audit'); ?></option>
        </select>
        
        <select id="ipp-plugin-type-filter" class="plugin-filter">
            <option value=""><?php esc_html_e('All Types', 'ipp-audit'); ?></option>
            <option value="custom"><?php esc_html_e('Custom Built', 'ipp-audit'); ?></option>
            <option value="third-party"><?php esc_html_e('Third Party', 'ipp-audit'); ?></option>
            <option value="woocommerce"><?php esc_html_e('WooCommerce', 'ipp-audit'); ?></option>
        </select>
    </div>
    
    <table class="wp-list-table widefat fixed striped ipp-plugins-table">
        <thead>
            <tr>
                <th scope="col" class="manage-column column-cb check-column">
                    <input type="checkbox" id="cb-select-all">
                </th>
                <th scope="col" class="manage-column column-plugin sortable <?php echo ($sort_by === 'name') ? 'sorted ' . $order : ''; ?>">
                    <a href="<?php echo esc_url(add_query_arg(['orderby' => 'name', 'order' => ($order === 'asc' ? 'desc' : 'asc')])); ?>">
                        <span><?php esc_html_e('Plugin', 'ipp-audit'); ?></span>
                        <span class="sorting-indicator"></span>
                    </a>
                </th>
                <th scope="col" class="manage-column column-load-time sortable <?php echo ($sort_by === 'load_time') ? 'sorted ' . $order : ''; ?>">
                    <a href="<?php echo esc_url(add_query_arg(['orderby' => 'load_time', 'order' => ($order === 'asc' ? 'desc' : 'asc')])); ?>">
                        <span><?php esc_html_e('Load Time', 'ipp-audit'); ?></span>
                        <span class="sorting-indicator"></span>
                    </a>
                </th>
                <th scope="col" class="manage-column column-memory sortable <?php echo ($sort_by === 'memory') ? 'sorted ' . $order : ''; ?>">
                    <a href="<?php echo esc_url(add_query_arg(['orderby' => 'memory', 'order' => ($order === 'asc' ? 'desc' : 'asc')])); ?>">
                        <span><?php esc_html_e('Memory', 'ipp-audit'); ?></span>
                        <span class="sorting-indicator"></span>
                    </a>
                </th>
                <th scope="col" class="manage-column column-queries sortable <?php echo ($sort_by === 'queries') ? 'sorted ' . $order : ''; ?>">
                    <a href="<?php echo esc_url(add_query_arg(['orderby' => 'queries', 'order' => ($order === 'asc' ? 'desc' : 'asc')])); ?>">
                        <span><?php esc_html_e('DB Queries', 'ipp-audit'); ?></span>
                        <span class="sorting-indicator"></span>
                    </a>
                </th>
                <th scope="col" class="manage-column column-hooks sortable <?php echo ($sort_by === 'hooks') ? 'sorted ' . $order : ''; ?>">
                    <a href="<?php echo esc_url(add_query_arg(['orderby' => 'hooks', 'order' => ($order === 'asc' ? 'desc' : 'asc')])); ?>">
                        <span><?php esc_html_e('Hooks', 'ipp-audit'); ?></span>
                        <span class="sorting-indicator"></span>
                    </a>
                </th>
                <th scope="col" class="manage-column column-impact">
                    <?php esc_html_e('Impact', 'ipp-audit'); ?>
                </th>
                <th scope="col" class="manage-column column-actions">
                    <?php esc_html_e('Actions', 'ipp-audit'); ?>
                </th>
            </tr>
        </thead>
        
        <tbody id="the-list">
            <?php if (!empty($plugins_data)): ?>
                <?php foreach ($plugins_data as $plugin): ?>
                    <?php
                    $impact_class = 'low';
                    if ($plugin['load_time'] > 500 || $plugin['memory'] > 10 || $plugin['queries'] > 50) {
                        $impact_class = 'high';
                    } elseif ($plugin['load_time'] > 200 || $plugin['memory'] > 5 || $plugin['queries'] > 20) {
                        $impact_class = 'medium';
                    }
                    
                    $is_custom = strpos($plugin['path'], 'ipp-') === 0 || in_array($plugin['name'], ['Custom Plugin 1', 'Custom Plugin 2']);
                    $is_woo = strpos(strtolower($plugin['name']), 'woocommerce') !== false || strpos($plugin['path'], 'woocommerce') !== false;
                    ?>
                    <tr data-plugin="<?php echo esc_attr($plugin['slug']); ?>" 
                        data-type="<?php echo $is_custom ? 'custom' : ($is_woo ? 'woocommerce' : 'third-party'); ?>"
                        data-impact="<?php echo esc_attr($impact_class); ?>">
                        <th scope="row" class="check-column">
                            <input type="checkbox" name="plugins[]" value="<?php echo esc_attr($plugin['slug']); ?>">
                        </th>
                        <td class="column-plugin">
                            <strong><?php echo esc_html($plugin['name']); ?></strong>
                            <div class="row-actions">
                                <span class="version"><?php echo esc_html($plugin['version']); ?></span> |
                                <span class="author"><?php echo esc_html($plugin['author']); ?></span>
                                <?php if ($is_custom): ?>
                                    <span class="badge badge-custom"><?php esc_html_e('Custom', 'ipp-audit'); ?></span>
                                <?php endif; ?>
                                <?php if ($is_woo): ?>
                                    <span class="badge badge-woo"><?php esc_html_e('WooCommerce', 'ipp-audit'); ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="column-load-time">
                            <span class="metric-value <?php echo ($plugin['load_time'] > 500) ? 'warning' : ''; ?>">
                                <?php echo number_format($plugin['load_time'], 2); ?>ms
                            </span>
                            <?php if ($plugin['load_time'] > 500): ?>
                                <span class="dashicons dashicons-warning" title="<?php esc_attr_e('High load time detected', 'ipp-audit'); ?>"></span>
                            <?php endif; ?>
                        </td>
                        <td class="column-memory">
                            <span class="metric-value <?php echo ($plugin['memory'] > 10) ? 'warning' : ''; ?>">
                                <?php echo number_format($plugin['memory'], 2); ?>MB
                            </span>
                            <?php if ($plugin['memory'] > 10): ?>
                                <span class="dashicons dashicons-warning" title="<?php esc_attr_e('High memory usage', 'ipp-audit'); ?>"></span>
                            <?php endif; ?>
                        </td>
                        <td class="column-queries">
                            <span class="metric-value <?php echo ($plugin['queries'] > 50) ? 'warning' : ''; ?>">
                                <?php echo intval($plugin['queries']); ?>
                            </span>
                            <?php if ($plugin['queries'] > 50): ?>
                                <span class="dashicons dashicons-warning" title="<?php esc_attr_e('Excessive queries', 'ipp-audit'); ?>"></span>
                            <?php endif; ?>
                        </td>
                        <td class="column-hooks">
                            <span class="hooks-count" title="<?php esc_attr_e('Actions / Filters', 'ipp-audit'); ?>">
                                <?php echo intval($plugin['actions']); ?> / <?php echo intval($plugin['filters']); ?>
                            </span>
                        </td>
                        <td class="column-impact">
                            <span class="impact-indicator impact-<?php echo esc_attr($impact_class); ?>">
                                <?php
                                switch ($impact_class) {
                                    case 'high':
                                        esc_html_e('High', 'ipp-audit');
                                        break;
                                    case 'medium':
                                        esc_html_e('Medium', 'ipp-audit');
                                        break;
                                    default:
                                        esc_html_e('Low', 'ipp-audit');
                                }
                                ?>
                            </span>
                        </td>
                        <td class="column-actions">
                            <button type="button" class="button button-small view-details" 
                                    data-plugin="<?php echo esc_attr($plugin['slug']); ?>">
                                <?php esc_html_e('Details', 'ipp-audit'); ?>
                            </button>
                            <button type="button" class="button button-small profile-plugin" 
                                    data-plugin="<?php echo esc_attr($plugin['slug']); ?>">
                                <?php esc_html_e('Profile', 'ipp-audit'); ?>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="no-items">
                        <?php esc_html_e('No plugin performance data available. Run a performance audit to collect data.', 'ipp-audit'); ?>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
        
        <tfoot>
            <tr>
                <th scope="col" class="manage-column column-cb check-column">
                    <input type="checkbox">
                </th>
                <th scope="col" class="manage-column column-plugin">
                    <?php esc_html_e('Plugin', 'ipp-audit'); ?>
                </th>
                <th scope="col" class="manage-column column-load-time">
                    <?php esc_html_e('Load Time', 'ipp-audit'); ?>
                </th>
                <th scope="col" class="manage-column column-memory">
                    <?php esc_html_e('Memory', 'ipp-audit'); ?>
                </th>
                <th scope="col" class="manage-column column-queries">
                    <?php esc_html_e('DB Queries', 'ipp-audit'); ?>
                </th>
                <th scope="col" class="manage-column column-hooks">
                    <?php esc_html_e('Hooks', 'ipp-audit'); ?>
                </th>
                <th scope="col" class="manage-column column-impact">
                    <?php esc_html_e('Impact', 'ipp-audit'); ?>
                </th>
                <th scope="col" class="manage-column column-actions">
                    <?php esc_html_e('Actions', 'ipp-audit'); ?>
                </th>
            </tr>
        </tfoot>
    </table>
    
    <div class="table-bulk-actions">
        <select id="ipp-bulk-action">
            <option value=""><?php esc_html_e('Bulk Actions', 'ipp-audit'); ?></option>
            <option value="profile"><?php esc_html_e('Profile Selected', 'ipp-audit'); ?></option>
            <option value="export"><?php esc_html_e('Export Selected', 'ipp-audit'); ?></option>
            <option value="analyze"><?php esc_html_e('Deep Analysis', 'ipp-audit'); ?></option>
        </select>
        <button type="button" class="button action" id="ipp-apply-bulk">
            <?php esc_html_e('Apply', 'ipp-audit'); ?>
        </button>
    </div>
    
    <div class="table-summary">
        <p>
            <?php 
            printf(
                esc_html__('Total Plugins: %d | Active: %d | Combined Load Time: %sms | Total Memory: %sMB', 'ipp-audit'),
                count($plugins_data),
                count(array_filter($plugins_data, function($p) { return $p['active']; })),
                number_format(array_sum(array_column($plugins_data, 'load_time')), 2),
                number_format(array_sum(array_column($plugins_data, 'memory')), 2)
            );
            ?>
        </p>
    </div>
</div>