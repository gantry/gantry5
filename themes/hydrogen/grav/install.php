<?php
// Run by Grav's package manager when the g5_hydrogen theme is removed.
// Deletes only that theme's generated compiled CSS under user/data/gantry5/themes/g5_hydrogen/css-compiled.
// The theme's outline configuration and other saved settings are user content and are kept.
// Symbolic links are removed, never followed.
defined('GRAV_ROOT') || exit;

class G5_hydrogenInstall
{
    public static function preUninstall(): bool
    {
        return true;
    }

    public static function postUninstall(): string
    {
        $root = rtrim((string) GRAV_ROOT, '/');
        self::remove($root . '/user/data/gantry5/themes/g5_hydrogen/css-compiled');

        return '';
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
