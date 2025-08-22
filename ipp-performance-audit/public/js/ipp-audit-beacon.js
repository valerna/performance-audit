/**
 * IPP Audit Performance Beacon
 * Real User Monitoring (RUM) for WordPress performance tracking
 * 
 * @package IPP_Performance_Audit
 * @subpackage Public
 * @since 1.0.0
 */

(function() {
    'use strict';

    const IPPBeacon = {
        version: '1.0.0',
        apiEndpoint: ippAuditBeacon.apiUrl,
        nonce: ippAuditBeacon.nonce,
        pageId: ippAuditBeacon.pageId,
        siteUrl: ippAuditBeacon.siteUrl,
        metrics: {},
        resources: [],
        
        /**
         * Initialize the beacon
         */
        init: function() {
            if (!this.shouldTrack()) return;
            
            // Core Web Vitals
            this.observeWebVitals();
            
            // Resource timing
            this.trackResources();
            
            // Plugin-specific tracking
            this.trackPluginAssets();
            
            // AJAX monitoring
            this.monitorAjax();
            
            // Send beacon on page unload
            this.setupBeacon();
        },
        
        /**
         * Check if we should track this page
         */
        shouldTrack: function() {
            // Skip admin pages unless specifically enabled
            if (window.location.href.includes('/wp-admin/') && !ippAuditBeacon.trackAdmin) {
                return false;
            }
            
            // Sampling rate (default 100%)
            const sampleRate = ippAuditBeacon.sampleRate || 100;
            return Math.random() * 100 <= sampleRate;
        },
        
        /**
         * Observe Core Web Vitals
         */
        observeWebVitals: function() {
            const self = this;
            
            // Largest Contentful Paint
            if ('PerformanceObserver' in window) {
                try {
                    const lcpObserver = new PerformanceObserver((list) => {
                        const entries = list.getEntries();
                        const lastEntry = entries[entries.length - 1];
                        self.metrics.lcp = Math.round(lastEntry.renderTime || lastEntry.loadTime);
                    });
                    lcpObserver.observe({ type: 'largest-contentful-paint', buffered: true });
                } catch (e) {
                    console.warn('LCP Observer failed:', e);
                }
                
                // First Input Delay
                try {
                    const fidObserver = new PerformanceObserver((list) => {
                        const entries = list.getEntries();
                        if (entries.length > 0) {
                            self.metrics.fid = Math.round(entries[0].processingStart - entries[0].startTime);
                        }
                    });
                    fidObserver.observe({ type: 'first-input', buffered: true });
                } catch (e) {
                    console.warn('FID Observer failed:', e);
                }
                
                // Cumulative Layout Shift
                let clsValue = 0;
                let clsEntries = [];
                let sessionValue = 0;
                let sessionEntries = [];
                
                try {
                    const clsObserver = new PerformanceObserver((list) => {
                        for (const entry of list.getEntries()) {
                            if (!entry.hadRecentInput) {
                                const firstSessionEntry = sessionEntries[0];
                                const lastSessionEntry = sessionEntries[sessionEntries.length - 1];
                                
                                if (sessionValue && entry.startTime - lastSessionEntry.startTime < 1000 && 
                                    entry.startTime - firstSessionEntry.startTime < 5000) {
                                    sessionValue += entry.value;
                                    sessionEntries.push(entry);
                                } else {
                                    sessionValue = entry.value;
                                    sessionEntries = [entry];
                                }
                                
                                if (sessionValue > clsValue) {
                                    clsValue = sessionValue;
                                    clsEntries = sessionEntries;
                                    self.metrics.cls = Math.round(clsValue * 1000) / 1000;
                                }
                            }
                        }
                    });
                    clsObserver.observe({ type: 'layout-shift', buffered: true });
                } catch (e) {
                    console.warn('CLS Observer failed:', e);
                }
            }
            
            // Time to First Byte
            if (window.performance && window.performance.timing) {
                const timing = window.performance.timing;
                const ttfb = timing.responseStart - timing.navigationStart;
                if (ttfb > 0) {
                    this.metrics.ttfb = ttfb;
                }
            }
            
            // First Contentful Paint
            if (window.performance && window.performance.getEntriesByType) {
                const paintEntries = window.performance.getEntriesByType('paint');
                paintEntries.forEach((entry) => {
                    if (entry.name === 'first-contentful-paint') {
                        this.metrics.fcp = Math.round(entry.startTime);
                    }
                });
            }
        },
        
        /**
         * Track resource loading
         */
        trackResources: function() {
            if (!window.performance || !window.performance.getEntriesByType) return;
            
            const resources = window.performance.getEntriesByType('resource');
            const pluginPattern = /\/wp-content\/plugins\//;
            const themePattern = /\/wp-content\/themes\//;
            
            const summary = {
                totalResources: resources.length,
                totalSize: 0,
                totalDuration: 0,
                byType: {},
                byPlugin: {},
                slowest: [],
                largest: [],
                renderBlocking: []
            };
            
            resources.forEach((resource) => {
                const duration = resource.responseEnd - resource.startTime;
                const size = resource.transferSize || 0;
                
                // Track by type
                const type = this.getResourceType(resource.name);
                if (!summary.byType[type]) {
                    summary.byType[type] = { count: 0, size: 0, duration: 0 };
                }
                summary.byType[type].count++;
                summary.byType[type].size += size;
                summary.byType[type].duration += duration;
                
                // Track plugin resources
                if (pluginPattern.test(resource.name)) {
                    const pluginName = this.extractPluginName(resource.name);
                    if (!summary.byPlugin[pluginName]) {
                        summary.byPlugin[pluginName] = { 
                            count: 0, 
                            size: 0, 
                            duration: 0,
                            files: []
                        };
                    }
                    summary.byPlugin[pluginName].count++;
                    summary.byPlugin[pluginName].size += size;
                    summary.byPlugin[pluginName].duration += duration;
                    summary.byPlugin[pluginName].files.push({
                        url: resource.name,
                        type: type,
                        duration: Math.round(duration),
                        size: size
                    });
                }
                
                // Track slowest resources
                if (duration > 500) {
                    summary.slowest.push({
                        url: resource.name,
                        duration: Math.round(duration),
                        size: size,
                        type: type
                    });
                }
                
                // Track largest resources
                if (size > 100000) { // 100KB
                    summary.largest.push({
                        url: resource.name,
                        size: size,
                        duration: Math.round(duration),
                        type: type
                    });
                }
                
                // Check for render-blocking
                if (this.isRenderBlocking(resource)) {
                    summary.renderBlocking.push({
                        url: resource.name,
                        type: type,
                        duration: Math.round(duration)
                    });
                }
                
                summary.totalSize += size;
                summary.totalDuration += duration;
            });
            
            // Sort and limit arrays
            summary.slowest = summary.slowest
                .sort((a, b) => b.duration - a.duration)
                .slice(0, 10);
            
            summary.largest = summary.largest
                .sort((a, b) => b.size - a.size)
                .slice(0, 10);
            
            this.resources = summary;
        },
        
        /**
         * Track plugin-specific assets
         */
        trackPluginAssets: function() {
            const scripts = document.querySelectorAll('script[src*="/wp-content/plugins/"]');
            const styles = document.querySelectorAll('link[href*="/wp-content/plugins/"]');
            
            const pluginAssets = {};
            
            // Process scripts
            scripts.forEach((script) => {
                const pluginName = this.extractPluginName(script.src);
                if (!pluginAssets[pluginName]) {
                    pluginAssets[pluginName] = { scripts: [], styles: [], total: 0 };
                }
                pluginAssets[pluginName].scripts.push({
                    url: script.src,
                    async: script.async,
                    defer: script.defer,
                    blocking: !script.async && !script.defer
                });
                pluginAssets[pluginName].total++;
            });
            
            // Process styles
            styles.forEach((style) => {
                const pluginName = this.extractPluginName(style.href);
                if (!pluginAssets[pluginName]) {
                    pluginAssets[pluginName] = { scripts: [], styles: [], total: 0 };
                }
                pluginAssets[pluginName].styles.push({
                    url: style.href,
                    media: style.media || 'all',
                    blocking: style.media === 'all' || style.media === 'screen'
                });
                pluginAssets[pluginName].total++;
            });
            
            this.metrics.pluginAssets = pluginAssets;
        },
        
        /**
         * Monitor AJAX requests
         */
        monitorAjax: function() {
            const self = this;
            let ajaxCount = 0;
            let ajaxDuration = 0;
            const ajaxRequests = [];
            
            // Monitor XHR
            const originalXHR = window.XMLHttpRequest.prototype.open;
            window.XMLHttpRequest.prototype.open = function(method, url) {
                const startTime = performance.now();
                const xhr = this;
                
                xhr.addEventListener('load', function() {
                    const duration = performance.now() - startTime;
                    ajaxCount++;
                    ajaxDuration += duration;
                    
                    if (url.includes('admin-ajax.php') || url.includes('/wp-json/')) {
                        ajaxRequests.push({
                            url: url,
                            method: method,
                            duration: Math.round(duration),
                            status: xhr.status,
                            timestamp: Date.now()
                        });
                    }
                });
                
                return originalXHR.apply(this, arguments);
            };
            
            // Monitor Fetch API
            if (window.fetch) {
                const originalFetch = window.fetch;
                window.fetch = function(url, options = {}) {
                    const startTime = performance.now();
                    
                    return originalFetch.apply(this, arguments).then((response) => {
                        const duration = performance.now() - startTime;
                        ajaxCount++;
                        ajaxDuration += duration;
                        
                        const urlString = typeof url === 'string' ? url : url.url;
                        if (urlString.includes('admin-ajax.php') || urlString.includes('/wp-json/')) {
                            ajaxRequests.push({
                                url: urlString,
                                method: options.method || 'GET',
                                duration: Math.round(duration),
                                status: response.status,
                                timestamp: Date.now()
                            });
                        }
                        
                        return response;
                    });
                };
            }
            
            // Store AJAX metrics
            window.addEventListener('beforeunload', () => {
                self.metrics.ajax = {
                    count: ajaxCount,
                    totalDuration: Math.round(ajaxDuration),
                    avgDuration: ajaxCount > 0 ? Math.round(ajaxDuration / ajaxCount) : 0,
                    requests: ajaxRequests.slice(-20) // Keep last 20 requests
                };
            });
        },
        
        /**
         * Setup beacon to send data
         */
        setupBeacon: function() {
            const self = this;
            
            // Send data on page unload
            window.addEventListener('beforeunload', () => {
                this.sendMetrics();
            });
            
            // Also send after 10 seconds for long-running pages
            setTimeout(() => {
                this.sendMetrics();
            }, 10000);
            
            // Send on visibility change (mobile)
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden') {
                    this.sendMetrics();
                }
            });
        },
        
        /**
         * Send collected metrics
         */
        sendMetrics: function() {
            if (!this.metrics || Object.keys(this.metrics).length === 0) return;
            
            const data = {
                metrics: this.metrics,
                resources: this.resources,
                page: {
                    url: window.location.href,
                    title: document.title,
                    referrer: document.referrer,
                    pageId: this.pageId,
                    timestamp: Date.now()
                },
                device: {
                    viewport: {
                        width: window.innerWidth,
                        height: window.innerHeight
                    },
                    screen: {
                        width: window.screen.width,
                        height: window.screen.height
                    },
                    devicePixelRatio: window.devicePixelRatio || 1,
                    connection: this.getConnectionInfo()
                }
            };
            
            // Use Beacon API if available
            if (navigator.sendBeacon) {
                const blob = new Blob([JSON.stringify(data)], { type: 'application/json' });
                navigator.sendBeacon(this.apiEndpoint + '/metrics', blob);
            } else {
                // Fallback to XHR
                const xhr = new XMLHttpRequest();
                xhr.open('POST', this.apiEndpoint + '/metrics', false); // Synchronous for unload
                xhr.setRequestHeader('Content-Type', 'application/json');
                xhr.setRequestHeader('X-WP-Nonce', this.nonce);
                xhr.send(JSON.stringify(data));
            }
        },
        
        /**
         * Helper: Extract plugin name from URL
         */
        extractPluginName: function(url) {
            const match = url.match(/\/wp-content\/plugins\/([^\/]+)/);
            return match ? match[1] : 'unknown';
        },
        
        /**
         * Helper: Get resource type
         */
        getResourceType: function(url) {
            if (url.match(/\.(js|mjs)(\?|$)/i)) return 'script';
            if (url.match(/\.(css)(\?|$)/i)) return 'stylesheet';
            if (url.match(/\.(jpg|jpeg|png|gif|svg|webp|avif)(\?|$)/i)) return 'image';
            if (url.match(/\.(woff|woff2|ttf|eot|otf)(\?|$)/i)) return 'font';
            if (url.match(/\.(mp4|webm|ogg|mp3|wav)(\?|$)/i)) return 'media';
            if (url.includes('admin-ajax.php') || url.includes('/wp-json/')) return 'ajax';
            return 'other';
        },
        
        /**
         * Helper: Check if resource is render-blocking
         */
        isRenderBlocking: function(resource) {
            const url = resource.name;
            
            // CSS in head without media query is render-blocking
            if (url.match(/\.css(\?|$)/i)) {
                const link = document.querySelector(`link[href*="${url.split('?')[0]}"]`);
                if (link && (!link.media || link.media === 'all' || link.media === 'screen')) {
                    return resource.startTime < 1000; // Loaded in first second
                }
            }
            
            // JS in head without async/defer is render-blocking
            if (url.match(/\.js(\?|$)/i)) {
                const script = document.querySelector(`script[src*="${url.split('?')[0]}"]`);
                if (script && !script.async && !script.defer) {
                    return resource.startTime < 1000;
                }
            }
            
            return false;
        },
        
        /**
         * Helper: Get connection information
         */
        getConnectionInfo: function() {
            const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
            
            if (connection) {
                return {
                    effectiveType: connection.effectiveType,
                    downlink: connection.downlink,
                    rtt: connection.rtt,
                    saveData: connection.saveData
                };
            }
            
            return null;
        }
    };
    
    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => IPPBeacon.init());
    } else {
        IPPBeacon.init();
    }
    
    // Expose to global scope for debugging
    window.IPPBeacon = IPPBeacon;
})();