# IPP Performance Audit Plugin

A comprehensive WordPress performance monitoring and optimization tool designed specifically for ippmusic.com and similar high-complexity WordPress installations.

## 🎯 Overview

The IPP Performance Audit plugin provides deep insights into WordPress performance bottlenecks, with special focus on plugin impact, database optimization, and asset loading. Built for sites running on WPEngine with extensive plugin ecosystems including WooCommerce, custom plugins, and performance optimization tools.

## ✨ Features

### Core Capabilities

- **Real-time Performance Monitoring**: Track load times, memory usage, and database queries in real-time
- **Plugin Profiling**: Detailed analysis of each plugin's performance impact
- **Database Analysis**: Query monitoring, slow query detection, and table optimization insights
- **Asset Management**: CSS/JS file tracking, duplicate detection, and critical path analysis
- **Hook & Filter Analysis**: Identify slow hooks and excessive filter usage
- **Cache Compatibility**: Works seamlessly with WPEngine's caching and Nitropack
- **Advanced Reporting**: Generate comprehensive performance reports with actionable recommendations

### Key Metrics Tracked

- Page load times (Time to First Byte, DOM Ready, Full Load)
- Memory usage (per plugin, peak usage, average consumption)
- Database queries (count, execution time, slow queries)
- Asset loading (render-blocking resources, file sizes, load order)
- Hook execution times
- AJAX and REST API performance
- Cache hit rates

## 📋 Requirements

- WordPress 5.8 or higher
- PHP 7.4 or higher (PHP 8.0+ recommended)
- MySQL 5.7+ or MariaDB 10.2+
- WPEngine hosting environment (optimized for)
- Administrator access for full functionality

## 🚀 Installation

### Via WordPress Admin

1. Download the plugin ZIP file
2. Navigate to **Plugins → Add New** in WordPress admin
3. Click **Upload Plugin** and select the ZIP file
4. Click **Install Now** and then **Activate**

### Via FTP/SFTP

1. Extract the plugin ZIP file
2. Upload the `ipp-performance-audit` folder to `/wp-content/plugins/`
3. Navigate to **Plugins** in WordPress admin
4. Find **IPP Performance Audit** and click **Activate**

### Via WP-CLI

```bash
wp plugin install ipp-performance-audit.zip --activate
```

## ⚙️ Configuration

### Initial Setup

1. After activation, navigate to **Tools → IPP Performance Audit**
2. Run the initial system scan by clicking **Start Initial Audit**
3. Configure monitoring preferences in **Settings**:
   - Set profiling intensity (Light, Normal, Deep)
   - Configure data retention period
   - Set up email notifications for critical issues
   - Enable/disable specific monitoring modules

### Recommended Settings for ippmusic.com

```php
// Optimal configuration for WooCommerce + Heavy Plugin Load
define('IPP_AUDIT_MODE', 'production');
define('IPP_PROFILING_LEVEL', 'normal');
define('IPP_DATA_RETENTION', 30); // days
define('IPP_SLOW_QUERY_THRESHOLD', 0.05); // 50ms
define('IPP_MEMORY_LIMIT_WARNING', 256); // MB
define('IPP_ENABLE_AJAX_TRACKING', true);
define('IPP_TRACK_ADMIN_PAGES', false); // Reduce overhead
```

## 📊 Usage

### Dashboard Overview

The main dashboard provides:
- **Performance Score**: Overall site health score (0-100)
- **Real-time Metrics**: Live load time and memory usage
- **Plugin Rankings**: Plugins sorted by performance impact
- **Recent Issues**: Critical performance problems requiring attention
- **Quick Actions**: One-click optimizations

### Plugin Analysis

1. Navigate to **IPP Audit → Plugins**
2. View detailed metrics for each plugin:
   - Load time contribution
   - Memory usage
   - Database queries
   - Hooked actions/filters
   - Asset files loaded
3. Click **Details** for in-depth analysis
4. Use **Bulk Actions** to disable/optimize multiple plugins

### Generating Reports

1. Go to **IPP Audit → Reports**
2. Select report type:
   - **Quick Audit**: 5-minute overview
   - **Full Analysis**: Comprehensive 30-minute deep dive
   - **Comparison**: Before/after optimization comparison
3. Choose output format (PDF, CSV, JSON)
4. Click **Generate Report**

### Optimization Workflow

1. **Identify Issues**
   ```
   Dashboard → Issues → Sort by Impact
   ```

2. **Analyze Plugins**
   ```
   Plugins → Sort by Load Time → View Details
   ```

3. **Apply Fixes**
   ```
   Quick Fixes → Apply → Verify Impact
   ```

4. **Monitor Results**
   ```
   Real-time Monitor → Track Improvements
   ```

## 🛠️ Advanced Features

### WooCommerce Optimization

Special handling for WooCommerce and extensions:
- Cart/checkout page specific monitoring
- AJAX add-to-cart tracking
- Product page query analysis
- Extension impact assessment (TM Extra Product Options, etc.)

### Custom Plugin Detection

Automatically identifies and profiles:
- Custom-built plugins
- Modified third-party plugins
- Must-use plugins
- Drop-in replacements

### API Endpoints

Access performance data programmatically:

```php
// Get current metrics
GET /wp-json/ipp-audit/v1/metrics

// Get plugin performance data
GET /wp-json/ipp-audit/v1/plugins

// Trigger audit
POST /wp-json/ipp-audit/v1/audit
```

### WP-CLI Commands

```bash
# Run performance audit
wp ipp-audit run --type=full

# Get plugin metrics
wp ipp-audit plugins --format=table

# Export performance data
wp ipp-audit export --format=csv --output=audit.csv

# Clear audit data
wp ipp-audit clear --older-than=30
```

## 📈 Performance Impact

The plugin itself is optimized to minimize overhead:
- Lazy loading of analysis modules
- Efficient data storage with automatic cleanup
- Conditional loading (admin-only by default)
- Batched database operations
- Client-side caching of dashboard data

Expected overhead:
- **Memory**: ~2-5MB during profiling
- **Load Time**: <50ms when active
- **Database**: 5-10 additional queries

## 🔧 Troubleshooting

### Common Issues

**High Memory Usage Detected**
```php
// Increase memory limit temporarily
define('WP_MEMORY_LIMIT', '512M');
```

**Profiling Not Starting**
- Check WPEngine security settings
- Ensure proper file permissions (755 for directories, 644 for files)
- Verify database table creation

**Missing Data/Charts**
- Clear browser cache
- Check JavaScript console for errors
- Verify AJAX endpoints are accessible

**Conflicts with Caching Plugins**
- Add `/ipp-audit/` to cache exclusion rules
- Disable object caching for audit tables

### Debug Mode

Enable detailed logging:
```php
define('IPP_AUDIT_DEBUG', true);
define('IPP_AUDIT_LOG_FILE', WP_CONTENT_DIR . '/ipp-audit-debug.log');
```

## 🤝 Integration

### Works With

- **Caching**: WPEngine Cache, Nitropack, W3 Total Cache, WP Rocket
- **Security**: Wordfence, Sucuri, iThemes Security
- **SEO**: Yoast SEO, RankMath, All in One SEO
- **Performance**: Perfmatters, Asset CleanUp, Autoptimize
- **E-commerce**: WooCommerce, Easy Digital Downloads

### Hooks & Filters

Extend functionality with custom code:

```php
// Modify slow query threshold
add_filter('ipp_audit_slow_query_threshold', function($threshold) {
    return 0.1; // 100ms
});

// Add custom metric
add_action('ipp_audit_custom_metrics', function($metrics) {
    $metrics['custom_metric'] = get_custom_value();
    return $metrics;
});

// Exclude plugin from analysis
add_filter('ipp_audit_excluded_plugins', function($excluded) {
    $excluded[] = 'plugin-folder/plugin-file.php';
    return $excluded;
});
```

## 📝 Changelog

### Version 1.0.0 (2024-01-01)
- Initial release
- Core profiling functionality
- Dashboard and reporting
- WooCommerce compatibility
- WPEngine optimization

## 🎯 Roadmap

### Version 1.1.0 (Planned)
- [ ] Machine learning-based anomaly detection
- [ ] Automated optimization suggestions
- [ ] Historical trend analysis
- [ ] Multi-site support
- [ ] REST API v2

### Version 1.2.0 (Future)
- [ ] Cloud-based monitoring dashboard
- [ ] Competitive performance benchmarking
- [ ] Advanced A/B testing integration
- [ ] Core Web Vitals tracking
- [ ] PWA performance metrics

## 💡 Best Practices

1. **Regular Audits**: Run weekly full audits during low-traffic periods
2. **Baseline Metrics**: Establish performance baselines before major changes
3. **Incremental Optimization**: Focus on highest-impact issues first
4. **Monitor After Updates**: Always audit after plugin/theme updates
5. **Production vs Staging**: Test optimizations on staging first

## 🆘 Support

### Documentation
- [Full Documentation](https://github.com/your-repo/wiki)
- [API Reference](https://github.com/your-repo/wiki/api)
- [Video Tutorials](https://youtube.com/your-channel)

### Getting Help
- **GitHub Issues**: [Report bugs](https://github.com/your-repo/issues)
- **Email Support**: support@ippmusic.com
- **Community Forum**: [Join discussions](https://forum.ippmusic.com)

### Professional Services
- Performance optimization consultation
- Custom module development
- Priority support packages

## 👥 Contributing

We welcome contributions! Please see [CONTRIBUTING.md](CONTRIBUTING.md) for guidelines.

### Development Setup

```bash
# Clone repository
git clone https://github.com/your-repo/ipp-performance-audit.git

# Install dependencies
composer install
npm install

# Run tests
composer test
npm test

# Build assets
npm run build
```

## 📄 License

This plugin is licensed under the GPL v2 or later.

```
This program is free software; you can redistribute it and/or
modify it under the terms of the GNU General Public License
as published by the Free Software Foundation; either version 2
of the License, or (at your option) any later version.
```

## 🙏 Credits

### Development Team
- Lead Developer: [Your Name]
- Contributors: [List of contributors]

### Third-Party Libraries
- Chart.js - Data visualization
- DataTables - Table management

### Special Thanks
- WPEngine team for hosting optimization insights
- WordPress Performance Team
- Beta testers and early adopters

---

**Built with ❤️ for the WordPress community**

*Making WordPress faster, one plugin at a time.*