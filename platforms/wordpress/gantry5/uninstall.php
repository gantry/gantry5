<?php
// If uninstall is not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit();
}

global $wp_filesystem;

// Command-line uninstalls (for example WP-CLI) do not set up the filesystem, so do it here.
if (!$wp_filesystem) {
    if (!function_exists('WP_Filesystem')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    WP_Filesystem();
}

// Remove cache (also parent directory but only if it's empty).
if ($wp_filesystem) {
    $wp_filesystem->rmdir(WP_CONTENT_DIR . '/cache/gantry5', true);
    $wp_filesystem->rmdir(WP_CONTENT_DIR . '/cache', false);
}

// Remove options.
delete_option('gantry5_plugin');
delete_option('gantry5_theme_updates_refresh_signature');

// Remove the saved theme settings of Gantry themes that have already been deleted.
// Settings of a Gantry theme that is still installed are kept, so reinstalling the plugin keeps them.
$gantry5_theme_root = get_theme_root();
foreach (array('g5_helium', 'g5_hydrogen') as $gantry5_theme) {
    if (!is_dir($gantry5_theme_root . '/' . $gantry5_theme)) {
        delete_option('theme_mods_' . $gantry5_theme);
    }
}
