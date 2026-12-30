<?php
// Run by Grav's package manager when the Gantry 5 plugin is removed.
// Deletes only Gantry 5's generated compiled CSS (user/data/gantry5/themes/*/css-compiled) and its cache (cache/gantry5).
// Outline configuration, positions, images and other saved settings under user/data/gantry5 are user content and are kept,
// so reinstalling Gantry 5 restores the site as it was. Symbolic links are removed, never followed.
defined('GRAV_ROOT') || exit;

class Gantry5Install
{
    public static function preUninstall(): bool
    {
        return true;
    }

    public static function postUninstall(): string
    {
        $root = rtrim((string) GRAV_ROOT, '/');
        $n = 0;
        $themes = $root . '/user/data/gantry5/themes';
        if (is_dir($themes) && !is_link($themes)) {
            foreach (scandir($themes) ?: [] as $theme) {
                if ($theme === '.' || $theme === '..') {
                    continue;
                }
                $dir = $themes . '/' . $theme;
                if (is_dir($dir) && !is_link($dir)) {
                    $n += self::remove($dir . '/css-compiled');
                }
            }
        }
        $n += self::remove($root . '/cache/gantry5');

        return $n > 0 ? 'Gantry 5 compiled CSS and cache were removed. Saved Gantry 5 outline settings were kept.' : '';
    }

    /** @return int number of files, links and folders removed */
    private static function remove(string $path): int
    {
        if (is_link($path)) {
            return @unlink($path) ? 1 : 0;
        }
        if (is_file($path)) {
            return @unlink($path) ? 1 : 0;
        }
        if (!is_dir($path)) {
            return 0;
        }
        $n = 0;
        foreach (scandir($path) ?: [] as $name) {
            if ($name !== '.' && $name !== '..') {
                $n += self::remove($path . '/' . $name);
            }
        }

        return $n + (@rmdir($path) ? 1 : 0);
    }
}
