<?php
/**
 * File: /api/endpoints/class-endpoint-export.php
 * Data Export Endpoint
 */

namespace IPPAudit\API\Endpoints;

use WP_REST_Controller;
use WP_REST_Response;
use WP_REST_Request;
use WP_Error;

class Endpoint_Export extends WP_REST_Controller {
    
    protected $namespace = 'ipp-audit/v1';
    protected $rest_base = 'export';
    
    public function register_routes() {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'           => [$this, 'create_export'],
                'permission_callback' => [$this, 'export_permissions_check'],
                'args'               => $this->get_export_args(),
            ],
        ]);
        
        register_rest_route($this->namespace, '/' . $this->rest_base . '/download/(?P<export_id>[\w-]+)', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'           => [$this, 'download_export'],
                'permission_callback' => [$this, 'export_permissions_check'],
            ],
        ]);
        
        register_rest_route($this->namespace, '/' . $this->rest_base . '/formats', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'           => [$this, 'get_export_formats'],
                'permission_callback' => [$this, 'export_permissions_check'],
            ],
        ]);
    }
    
    public function create_export($request) {
        $format = $request->get_param('format');
        $data_types = $request->get_param('data_types');
        $timeframe = $request->get_param('timeframe');
        $email = $request->get_param('email');
        
        // Generate unique export ID
        $export_id = wp_generate_uuid4();
        
        // Store export request
        $export_data = [
            'id'         => $export_id,
            'format'     => $format,
            'data_types' => $data_types,
            'timeframe'  => $timeframe,
            'status'     => 'processing',
            'created_at' => current_time('mysql'),
            'user_id'    => get_current_user_id(),
        ];
        
        // Save to transient for processing
        set_transient('ipp_export_' . $export_id, $export_data, HOUR_IN_SECONDS);
        
        // Schedule background processing
        wp_schedule_single_event(time(), 'ipp_audit_process_export', [$export_id, $email]);
        
        return new WP_REST_Response([
            'export_id' => $export_id,
            'status'    => 'processing',
            'message'   => $email ? 'Export will be emailed when ready' : 'Export is being prepared',
        ], 202);
    }
    
    public function download_export($request) {
        $export_id = $request->get_param('export_id');
        
        // Get export data
        $export_data = get_transient('ipp_export_' . $export_id);
        
        if (!$export_data) {
            return new WP_Error('export_not_found', 'Export not found or expired', ['status' => 404]);
        }
        
        if ($export_data['status'] !== 'complete') {
            return new WP_REST_Response([
                'status' => $export_data['status'],
                'message' => 'Export is still processing',
            ], 202);
        }
        
        // Generate export file based on format
        $file_path = $this->generate_export_file($export_data);
        
        if (is_wp_error($file_path)) {
            return $file_path;
        }
        
        // Return file download response
        return new WP_REST_Response([
            'download_url' => $this->get_download_url($file_path),
            'filename'     => basename($file_path),
            'size'         => filesize($file_path),
            'expires'      => date('Y-m-d H:i:s', time() + HOUR_IN_SECONDS),
        ], 200);
    }
    
    public function get_export_formats($request) {
        return new WP_REST_Response([
            'formats' => [
                'csv' => [
                    'label'       => 'CSV',
                    'description' => 'Comma-separated values for spreadsheet analysis',
                    'mime_type'   => 'text/csv',
                ],
                'json' => [
                    'label'       => 'JSON',
                    'description' => 'JavaScript Object Notation for programmatic use',
                    'mime_type'   => 'application/json',
                ],
                'html' => [
                    'label'       => 'HTML Report',
                    'description' => 'Formatted HTML report with charts and tables',
                    'mime_type'   => 'text/html',
                ],
                'pdf' => [
                    'label'       => 'PDF Report',
                    'description' => 'Printable PDF report with visualizations',
                    'mime_type'   => 'application/pdf',
                ],
            ],
            'data_types' => [
                'plugins'  => 'Plugin performance metrics',
                'database' => 'Database query analysis',
                'assets'   => 'Asset loading statistics',
                'ajax'     => 'AJAX call patterns',
                'cache'    => 'Cache effectiveness',
                'memory'   => 'Memory usage trends',
            ],
        ], 200);
    }
    
    protected function generate_export_file($export_data) {
        global $wpdb;
        
        $upload_dir = wp_upload_dir();
        $export_dir = $upload_dir['basedir'] . '/ipp-audit-exports';
        
        if (!file_exists($export_dir)) {
            wp_mkdir_p($export_dir);
        }
        
        $filename = 'ipp-audit-' . date('Y-m-d-His') . '.' . $export_data['format'];
        $file_path = $export_dir . '/' . $filename;
        
        switch ($export_data['format']) {
            case 'csv':
                return $this->generate_csv_export($file_path, $export_data);
            case 'json':
                return $this->generate_json_export($file_path, $export_data);
            case 'html':
                return $this->generate_html_export($file_path, $export_data);
            case 'pdf':
                return $this->generate_pdf_export($file_path, $export_data);
            default:
                return new WP_Error('invalid_format', 'Invalid export format');
        }
    }
    
    protected function generate_csv_export($file_path, $export_data) {
        $handle = fopen($file_path, 'w');
        
        if (!$handle) {
            return new WP_Error('file_error', 'Could not create export file');
        }
        
        foreach ($export_data['data_types'] as $type) {
            $data = $this->get_export_data($type, $export_data['timeframe']);
            
            // Write section header
            fputcsv($handle, ['Section: ' . ucfirst($type)]);
            
            if (!empty($data)) {
                // Write column headers
                fputcsv($handle, array_keys($data[0]));
                
                // Write data rows
                foreach ($data as $row) {
                    fputcsv($handle, $row);
                }
            }
            
            // Empty row between sections
            fputcsv($handle, []);
        }
        
        fclose($handle);
        
        return $file_path;
    }
    
    protected function generate_json_export($file_path, $export_data) {
        $export_content = [
            'meta' => [
                'generated_at' => current_time('mysql'),
                'timeframe'    => $export_data['timeframe'],
                'site_url'     => get_site_url(),
                'wp_version'   => get_bloginfo('version'),
            ],
            'data' => [],
        ];
        
        foreach ($export_data['data_types'] as $type) {
            $export_content['data'][$type] = $this->get_export_data($type, $export_data['timeframe']);
        }
        
        $json = wp_json_encode($export_content, JSON_PRETTY_PRINT);
        
        if (file_put_contents($file_path, $json) === false) {
            return new WP_Error('file_error', 'Could not write export file');
        }
        
        return $file_path;
    }
    
    protected function generate_html_export($file_path, $export_data) {
        ob_start();
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <title>IPP Performance Audit Report</title>
            <style>
                body { font-family: Arial, sans-serif; max-width: 1200px; margin: 0 auto; padding: 20px; }
                h1 { color: #333; border-bottom: 2px solid #667eea; padding-bottom: 10px; }
                h2 { color: #555; margin-top: 30px; }
                table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                th, td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
                th { background-color: #667eea; color: white; }
                tr:hover { background-color: #f5f5f5; }
                .meta { background: #f0f0f0; padding: 15px; border-radius: 5px; margin-bottom: 30px; }
                .chart-container { margin: 20px 0; padding: 20px; border: 1px solid #ddd; border-radius: 5px; }
            </style>
        </head>
        <body>
            <h1>IPP Performance Audit Report</h1>
            <div class="meta">
                <p><strong>Generated:</strong> <?php echo current_time('Y-m-d H:i:s'); ?></p>
                <p><strong>Site:</strong> <?php echo get_site_url(); ?></p>
                <p><strong>Timeframe:</strong> <?php echo esc_html($export_data['timeframe']); ?></p>
            </div>
            
            <?php foreach ($export_data['data_types'] as $type): ?>
                <h2><?php echo ucfirst($type); ?> Analysis</h2>
                <?php 
                $data = $this->get_export_data($type, $export_data['timeframe']);
                if (!empty($data)):
                ?>
                    <table>
                        <thead>
                            <tr>
                                <?php foreach (array_keys($data[0]) as $header): ?>
                                    <th><?php echo esc_html($header); ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data as $row): ?>
                                <tr>
                                    <?php foreach ($row as $value): ?>
                                        <td><?php echo esc_html($value); ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p>No data available for this period.</p>
                <?php endif; ?>
            <?php endforeach; ?>
        </body>
        </html>
        <?php
        
        $html = ob_get_clean();
        
        if (file_put_contents($file_path, $html) === false) {
            return new WP_Error('file_error', 'Could not write export file');
        }
        
        return $file_path;
    }
    
    protected function generate_pdf_export($file_path, $export_data) {
        // For PDF generation, you would typically use a library like TCPDF or DomPDF
        // For now, we'll create a simple text file as placeholder
        $content = "IPP Performance Audit Report\n";
        $content .= "Generated: " . current_time('Y-m-d H:i:s') . "\n";
        $content .= "Site: " . get_site_url() . "\n\n";
        
        foreach ($export_data['data_types'] as $type) {
            $content .= strtoupper($type) . " ANALYSIS\n";
            $content .= str_repeat('-', 50) . "\n";
            
            $data = $this->get_export_data($type, $export_data['timeframe']);
            if (!empty($data)) {
                foreach ($data as $row) {
                    foreach ($row as $key => $value) {
                        $content .= "$key: $value\n";
                    }
                    $content .= "\n";
                }
            }
            $content .= "\n\n";
        }
        
        if (file_put_contents($file_path, $content) === false) {
            return new WP_Error('file_error', 'Could not write export file');
        }
        
        return $file_path;
    }
    
    protected function get_export_data($type, $timeframe) {
        global $wpdb;
        
        $where_clause = $this->build_timeframe_clause($timeframe);
        
        switch ($type) {
            case 'plugins':
                $table = $wpdb->prefix . 'ipp_audit_plugin_metrics';
                return $wpdb->get_results(
                    "SELECT plugin_name, AVG(load_time) as avg_load_time, 
                            AVG(memory_usage) as avg_memory, COUNT(*) as executions
                     FROM {$table}
                     WHERE {$where_clause}
                     GROUP BY plugin_name
                     ORDER BY avg_load_time DESC",
                    ARRAY_A
                );
                
            case 'database':
                $table = $wpdb->prefix . 'ipp_audit_query_log';
                return $wpdb->get_results(
                    "SELECT query_type, calling_plugin, COUNT(*) as count, 
                            AVG(query_time) as avg_time
                     FROM {$table}
                     WHERE {$where_clause}
                     GROUP BY query_type, calling_plugin
                     ORDER BY avg_time DESC",
                    ARRAY_A
                );
                
            case 'assets':
                $table = $wpdb->prefix . 'ipp_audit_assets';
                return $wpdb->get_results(
                    "SELECT asset_url, asset_type, file_size, load_time, 
                            is_render_blocking
                     FROM {$table}
                     WHERE {$where_clause}
                     ORDER BY load_time DESC",
                    ARRAY_A
                );
                
            default:
                return [];
        }
    }
    
    protected function build_timeframe_clause($timeframe) {
        $intervals = [
            '1h'  => '1 HOUR',
            '24h' => '24 HOUR',
            '7d'  => '7 DAY',
            '30d' => '30 DAY',
        ];
        
        $interval = isset($intervals[$timeframe]) ? $intervals[$timeframe] : '24 HOUR';
        
        return "created_at > DATE_SUB(NOW(), INTERVAL {$interval})";
    }
    
    protected function get_download_url($file_path) {
        $upload_dir = wp_upload_dir();
        $file_url = str_replace(
            $upload_dir['basedir'],
            $upload_dir['baseurl'],
            $file_path
        );
        
        // Add authentication nonce
        return add_query_arg([
            'ipp_download' => basename($file_path),
            'nonce' => wp_create_nonce('ipp_download_' . basename($file_path)),
        ], $file_url);
    }
    
    public function get_export_args() {
        return [
            'format' => [
                'required'    => true,
                'type'        => 'string',
                'enum'        => ['csv', 'json', 'html', 'pdf'],
                'description' => 'Export file format',
            ],
            'data_types' => [
                'required'    => true,
                'type'        => 'array',
                'items'       => [
                    'type' => 'string',
                    'enum' => ['plugins', 'database', 'assets', 'ajax', 'cache', 'memory'],
                ],
                'description' => 'Types of data to include in export',
            ],
            'timeframe' => [
                'type'        => 'string',
                'default'     => '24h',
                'enum'        => ['1h', '24h', '7d', '30d'],
                'description' => 'Time period for data export',
            ],
            'email' => [
                'type'        => 'string',
                'format'      => 'email',
                'description' => 'Email address to send export when ready',
            ],
        ];
    }
    
    public function export_permissions_check($request) {
        return current_user_can('export');
    }
}