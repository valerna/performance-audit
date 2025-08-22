<?php
// File: ipp-performance-audit/includes/class-ipp-audit-loader.php

/**
 * Register all actions and filters for the plugin
 */
class IPP_Audit_Loader {
    
    /**
     * The array of actions registered with WordPress
     */
    protected $actions;
    
    /**
     * The array of filters registered with WordPress
     */
    protected $filters;
    
    /**
     * Initialize the collections used to maintain the actions and filters
     */
    public function __construct() {
        $this->actions = array();
        $this->filters = array();
    }
    
    /**
     * Add a new action to the collection
     */
    public function add_action($hook, $component, $callback, $priority = 10, $accepted_args = 1) {
        $this->actions = $this->add($this->actions, $hook, $component, $callback, $priority, $accepted_args);
    }
    
    /**
     * Add a new filter to the collection
     */
    public function add_filter($hook, $component, $callback, $priority = 10, $accepted_args = 1) {
        $this->filters = $this->add($this->filters, $hook, $component, $callback, $priority, $accepted_args);
    }
    
    /**
     * Add a new shortcode to the collection
     */
    public function add_shortcode($tag, $component, $callback) {
        $this->actions = $this->add($this->actions, 'init', $component, function() use ($tag, $component, $callback) {
            add_shortcode($tag, array($component, $callback));
        }, 10, 0);
    }
    
    /**
     * Utility function to register hooks
     */
    private function add($hooks, $hook, $component, $callback, $priority, $accepted_args) {
        $hooks[] = array(
            'hook'          => $hook,
            'component'     => $component,
            'callback'      => $callback,
            'priority'      => $priority,
            'accepted_args' => $accepted_args
        );
        
        return $hooks;
    }
    
    /**
     * Register the filters and actions with WordPress
     */
    public function run() {
        foreach ($this->filters as $hook) {
            add_filter(
                $hook['hook'],
                array($hook['component'], $hook['callback']),
                $hook['priority'],
                $hook['accepted_args']
            );
        }
        
        foreach ($this->actions as $hook) {
            add_action(
                $hook['hook'],
                array($hook['component'], $hook['callback']),
                $hook['priority'],
                $hook['accepted_args']
            );
        }
    }
    
    /**
     * Get all registered actions
     */
    public function get_actions() {
        return $this->actions;
    }
    
    /**
     * Get all registered filters
     */
    public function get_filters() {
        return $this->filters;
    }
    
    /**
     * Remove a specific action
     */
    public function remove_action($hook, $component = null, $callback = null) {
        $this->actions = $this->remove($this->actions, $hook, $component, $callback);
    }
    
    /**
     * Remove a specific filter
     */
    public function remove_filter($hook, $component = null, $callback = null) {
        $this->filters = $this->remove($this->filters, $hook, $component, $callback);
    }
    
    /**
     * Remove a hook from the collection
     */
    private function remove($hooks, $hook, $component, $callback) {
        $new_hooks = array();
        
        foreach ($hooks as $registered_hook) {
            if ($registered_hook['hook'] !== $hook) {
                $new_hooks[] = $registered_hook;
                continue;
            }
            
            if ($component && $registered_hook['component'] !== $component) {
                $new_hooks[] = $registered_hook;
                continue;
            }
            
            if ($callback && $registered_hook['callback'] !== $callback) {
                $new_hooks[] = $registered_hook;
                continue;
            }
        }
        
        return $new_hooks;
    }
    
    /**
     * Check if a specific action exists
     */
    public function action_exists($hook, $component = null, $callback = null) {
        return $this->hook_exists($this->actions, $hook, $component, $callback);
    }
    
    /**
     * Check if a specific filter exists
     */
    public function filter