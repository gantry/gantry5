<?php

/**
 * @package   Gantry 5
 * @author    Tiger12 http://tiger12.com
 * @originalCreator  RocketTheme (Gantry Framework) 
 * @currentDeveloper  Tiger12, LLC 
 * @copyright Copyright (C) 2007 - 2021 Tiger12, LLC
 * @license   GNU/GPLv2 and later
 *
 * http://www.gnu.org/licenses/gpl-2.0.html
 */
defined('_JEXEC') or die;

use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;

/**
 * Gantry 5 Nucleus installer script.
 */
class Gantry5_NucleusInstallerScript
{
    /**
     * @param InstallerAdapter $parent
     * @return bool
     */
    public function uninstall($parent)
    {
        // Remove all Nucleus files manually as file installer only uninstalls files.
        $manifest = $parent->getManifest();

        // Loop through all elements and get list of files and folders
        foreach ($manifest->fileset->files as $eFiles) {
            $target = (string) $eFiles->attributes()->target;
            $targetFolder = empty($target) ? JPATH_ROOT : JPATH_ROOT . '/' . $target;

            // Check if all children exists
            if (count($eFiles->children()) > 0) {
                // Loop through all filenames elements
                foreach ($eFiles->children() as $eFileName) {
                    if ($eFileName->getName() === 'folder')
                    {
                        $folder = $targetFolder . '/' . $eFileName;

                        $files = Folder::files($folder, '.', false, true);
                        foreach ($files as $name) {
                            File::delete($name);
                        }
                        $subFolders = Folder::folders($folder, '.', false, true);
                        foreach ($subFolders as $name) {
                            Folder::delete($name);
                        }

                        // Remove the emptied target folder (media/gantry5/engines) and media/gantry5
                        // when nothing else is left in them. Folders that still hold files are kept.
                        self::removeIfEmpty($folder);
                        self::removeIfEmpty($targetFolder);
                    }
                }
            }
        }

        return true;
    }

    /**
     * Delete a folder only when it exists and is empty. Symbolic links are left alone.
     *
     * @param string $folder
     * @return void
     */
    protected static function removeIfEmpty($folder)
    {
        $folder = rtrim($folder, '/');
        if ($folder === '' || $folder === rtrim(JPATH_ROOT, '/') || is_link($folder) || !is_dir($folder)) {
            return;
        }

        $entries = array_diff(scandir($folder) ?: array(), array('.', '..'));
        if (empty($entries)) {
            @rmdir($folder);
        }
    }
}
