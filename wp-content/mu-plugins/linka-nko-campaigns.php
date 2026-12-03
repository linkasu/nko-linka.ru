<?php
/**
 * Plugin Name: LINKa campaigns
 * Description: Targeted voluntary donation campaigns and protected administration.
 */
if (!defined('ABSPATH')) {
    exit;
}

foreach (['state', 'store', 'admin'] as $module) {
    require_once __DIR__ . '/linka-nko-campaigns/' . $module . '.php';
}
if (is_file(__DIR__ . '/linka-nko-campaigns/public.php')) {
    require_once __DIR__ . '/linka-nko-campaigns/public.php';
}
