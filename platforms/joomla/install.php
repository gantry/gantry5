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

use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Table\Extension as ExtensionTable;
use Joomla\CMS\Table\Table;
use Joomla\Filesystem\Folder;
use Joomla\Registry\Registry;

/**
 * Gantry 5 package installer script.
 */
class Pkg_Gantry5InstallerScript
{
    /**
     * List of supported versions. Newest version first!
     * @var array
     */
    protected $versions = array(
        'PHP' => array (
            '8.1' => '8.1.0',
            '0' => '8.2.0' // Preferred version
        ),
        'Joomla!' => array (
            // Require Joomla 5+ (minimum 5.0.0)
            '5.0' => '5.0.0',
            '0' => '5.0.0' // Preferred version
        )
    );
    /**
     * List of required PHP extensions.
     * @var array
     */
    protected $extensions = array('pcre');

    /**
     * @param InstallerAdapter $parent
     * @return bool
     */
    public function install($parent)
    {
        return true;
    }

    /**
     * @param InstallerAdapter $parent
     * @return bool
     */
    public function discover_install($parent)
    {
        return self::install($parent);
    }

    /**
     * @param InstallerAdapter $parent
     * @return bool
     */
    public function update($parent)
    {
        return self::install($parent);
    }

    /**
     * @param InstallerAdapter $parent
     * @return bool
     */
    public function uninstall($parent)
    {
        // Hack.. Joomla really doesn't give any information from the extension that's being uninstalled..
        $manifestFile = JPATH_MANIFESTS . '/packages/pkg_gantry5.xml';
        if (is_file($manifestFile)) {
            $manifest = simplexml_load_file($manifestFile);
            $this->prepareExtensions($manifest, 0);
        }

        // Clear cached files.
        if (is_dir(JPATH_CACHE . '/gantry5')) {
            Folder::delete(JPATH_CACHE . '/gantry5');
        }
        if (is_dir(JPATH_SITE . '/cache/gantry5')) {
            Folder::delete(JPATH_SITE . '/cache/gantry5');
        }

        // Joomla runs this script before it removes the package files and child extensions,
        // so the empty-folder cleanup runs at the end of the request, after they are gone.
        // A folder that still holds anything, such as another plugin in the gantry5 group, is kept.
        register_shutdown_function(static function () {
            self::removeIfEmpty(JPATH_ROOT . '/media/gantry5/engines');
            self::removeIfEmpty(JPATH_ROOT . '/media/gantry5');
            self::removeIfEmpty(JPATH_ROOT . '/plugins/gantry5');

            // The nucleus file extension can leave its install script folder and language files behind.
            // Remove them only when the nucleus extension itself is gone.
            if (!self::nucleusInstalled()) {
                self::removeFile(JPATH_MANIFESTS . '/files/gantry5_nucleus/install.php');
                self::removeIfEmpty(JPATH_MANIFESTS . '/files/gantry5_nucleus');
                self::removeFile(JPATH_SITE . '/language/en-GB/en-GB.files_gantry5_nucleus.ini');
                self::removeFile(JPATH_SITE . '/language/en-GB/en-GB.files_gantry5_nucleus.sys.ini');
            }
        });

        return true;
    }

    /**
     * Whether the nucleus file extension is still installed.
     *
     * @return bool
     */
    protected static function nucleusInstalled()
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('file'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('gantry5_nucleus'));

        return (int) $db->setQuery($query)->loadResult() > 0;
    }

    /**
     * Delete a file if it exists. Symbolic links are removed, never followed.
     *
     * @param string $file
     * @return void
     */
    protected static function removeFile($file)
    {
        if (is_link($file) || is_file($file)) {
            @unlink($file);
        }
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

    /**
     * @param string $type
     * @param InstallerAdapter $parent
     * @return bool
     */
    public function preflight($type, $parent)
    {
        $manifest = $parent->getManifest();

        if ($type !== 'uninstall') {
            // Prevent installation if requirements are not met.
            $errors = $this->checkRequirements($manifest->version);
            if ($errors) {
                /** @var CMSApplication $app */
                $app = Factory::getApplication();

                foreach ($errors as $error) {
                    $app->enqueueMessage($error, 'error');
                }
                return false;
            }
        }

        // Disable and unlock existing extensions to prevent fatal errors (in the site).
        $this->prepareExtensions($manifest, 0);

        return true;
    }

    /**
     * @param string $type
     * @param InstallerAdapter $parent
     * @return bool
     */
    public function postflight($type, $parent)
    {
        // Clear Joomla system cache.
        $cache = Factory::getContainer()->get(\Joomla\CMS\Cache\CacheControllerFactoryInterface::class)
            ->createCacheController('callback');
        $cache->clean('_system');

        // Clear Gantry5 cache.
        $path = Factory::getApplication()->getConfig()->get('cache_path', JPATH_SITE . '/cache') . '/gantry5';
        if (is_dir($path)) {
            Folder::delete($path);
        }

        // Make sure that PHP has the latest data of the files.
        clearstatcache();

        // Remove all compiled files from opcode cache.
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        } elseif (function_exists('apc_clear_cache')) {
            @apc_clear_cache();
        }

        if ($type === 'uninstall') {
            return true;
        }

        $manifest = $parent->getManifest();

        // Enable and lock extensions to prevent uninstalling them individually.
        $this->prepareExtensions($manifest, 1);

        // Disable (never delete) Gantry 5.4.x plugins left behind that would break Joomla 6.
        $this->disableLegacyPlugins();

        // Repair missing update-site registrations for installed Gantry templates.
        $this->registerTemplateUpdateSites();

        // Make sure that all file formats used by Gantry 5 are editable from template manager.
        $this->adjustTemplateSettings();

        // Install sample data on first install.
        if (in_array($type, array('install', 'discover_install'))) {
            $this->renderSplash('install', $manifest);
        } else {
            $this->renderSplash('update', $manifest);
        }

        return true;
    }

    // Internal functions

        /**
     * @param string $template
     * @param \SimpleXMLElement $manifest
     */
    public function renderSplash($template, $manifest)
    {
        // Define variables for the template file.
        $name = Text::sprintf($manifest->name);
        $version = $manifest->version;
        $date = $manifest->creationDate;
        $edit_url = Route::_('index.php?option=com_gantry5', false);

        include JPATH_ADMINISTRATOR . "/components/com_gantry5/install/templates/{$template}.php";
    }

    /**
     * Disable Gantry plugins left over from Gantry 5.4.x that still use Joomla 3 class names (JPlugin...).
     * On Joomla 6 they stop every page with 'Class "JPlugin" not found'. They are only disabled, never
     * deleted, and the administrator is told which ones and how to remove them. Does nothing on a clean site.
     *
     * @return void
     */
    protected function disableLegacyPlugins()
    {
        // Only Joomla 6 removed the Joomla 3 class names. On Joomla 5 these plugins still work,
        // so they are left enabled there.
        if (!defined('JVERSION') || version_compare(JVERSION, '6.0', '<')) {
            return;
        }

        $file = JPATH_LIBRARIES . '/gantry5/src/classes/Gantry/Joomla/LegacyPluginGuard.php';
        if (!is_file($file)) {
            return;
        }

        try {
            require_once $file;

            /** @var DatabaseInterface $db */
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select($db->quoteName(['extension_id', 'folder', 'element', 'enabled', 'name']))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('enabled') . ' = 1')
                ->where('(' . $db->quoteName('folder') . ' = ' . $db->quote('gantry5')
                    . ' OR (' . $db->quoteName('folder') . ' IN (' . $db->quote('system') . ', ' . $db->quote('quickicon') . ')'
                    . ' AND ' . $db->quoteName('element') . ' LIKE ' . $db->quote('gantry5%') . '))');
            $db->setQuery($query);
            $plugins = (array) $db->loadAssocList();

            $guard = new \Gantry\Joomla\LegacyPluginGuard(JPATH_PLUGINS);
            $found = $guard->find($plugins);

            /** @var CMSApplication $app */
            $app = Factory::getApplication();

            foreach ($guard->getWarnings() as $path) {
                $this->legacyPluginWarning($app, sprintf(
                    'Gantry 5 could not read %s while checking for plugins left over from Gantry 5.4, so that folder was skipped. Please check its file permissions.',
                    htmlspecialchars($path, ENT_QUOTES, 'UTF-8')
                ));
            }

            if (!$found) {
                return;
            }

            // Each plugin is disabled on its own: a database error is reported and never fails the package install.
            $result = $guard->disable($found, static function (array $plugin) use ($db) {
                $query = $db->getQuery(true)
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName('enabled') . ' = 0')
                    ->where($db->quoteName('extension_id') . ' = ' . (int) $plugin['extension_id']);
                $db->setQuery($query);
                $db->execute();
            });
        } catch (\Throwable $e) {
            // Never fail the package install because of this check.
            try {
                $this->legacyPluginWarning(Factory::getApplication(), sprintf(
                    'Gantry 5 could not finish checking for plugins left over from Gantry 5.4: %s',
                    htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
                ));
            } catch (\Throwable $ignore) {
            }

            return;
        }

        foreach ($result['disabled'] as $plugin) {
            $this->legacyPluginWarning($app, sprintf(
                'Gantry 5 disabled the plugin "%s" (%s). It is left over from Gantry 5.4 or older and uses Joomla 3 classes that Joomla 6 no longer has (%s), so it would stop your site with a "Class not found" error. Nothing was deleted. To remove it, go to System > Manage > Extensions, search for "%s" and uninstall it (or delete the folder %s).',
                htmlspecialchars(Text::_((string) $plugin['name']), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($plugin['path'], ENT_QUOTES, 'UTF-8'),
                htmlspecialchars(implode(', ', $plugin['classes']), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) $plugin['element'], ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($plugin['path'], ENT_QUOTES, 'UTF-8')
            ));
        }

        foreach ($result['failed'] as $failure) {
            $plugin = $failure['plugin'];
            $this->legacyPluginWarning($app, sprintf(
                'Gantry 5 found the plugin "%s" (%s), left over from Gantry 5.4 or older (it uses %s), but could not disable it: %s. Please disable or uninstall it in System > Manage > Extensions before upgrading to Joomla 6.',
                htmlspecialchars(Text::_((string) $plugin['name']), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($plugin['path'], ENT_QUOTES, 'UTF-8'),
                htmlspecialchars(implode(', ', $plugin['classes']), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($failure['error'], ENT_QUOTES, 'UTF-8')
            ));
        }
    }

    /**
     * Show a warning to the administrator and write it to the Joomla log.
     *
     * @param CMSApplication $app
     * @param string $message
     * @return void
     */
    protected function legacyPluginWarning($app, $message)
    {
        $app->enqueueMessage($message, 'warning');

        if (class_exists(Log::class)) {
            try {
                Log::add(strip_tags(html_entity_decode($message, ENT_QUOTES, 'UTF-8')), Log::WARNING, 'gantry5');
            } catch (\Throwable $e) {
                // Logging is best effort.
            }
        }
    }

    /**
     * @param $manifest
     * @param int $state
     */
    protected function prepareExtensions($manifest, $state = 1)
    {
        foreach ($manifest->files->children() as $file) {
            $attributes = $file->attributes();

            $search = array('type' => (string) $attributes->type, 'element' => (string) $attributes->id);

            $clientName = (string) $attributes->client;
            if (!empty($clientName)) {
                $client = ApplicationHelper::getClientInfo($clientName, true);
                $search +=  array('client_id' => $client->id);
            }

            $group = (string) $attributes->group;
            if (!empty($group)) {
                $search +=  array('folder' => $group);
            }

            $extension = new ExtensionTable(Factory::getContainer()->get(DatabaseInterface::class));

            if (!$extension->load($search)) {
                continue;
            }

            $extension->protected = 0;

            if (isset($attributes->enabled)) {
                $extension->enabled = $state ? (int) $attributes->enabled : 0;
            }

            $extension->store();
        }
    }

    protected function adjustTemplateSettings()
    {
        $extension = new ExtensionTable(Factory::getContainer()->get(DatabaseInterface::class));
        if (!$extension->load(array('type' => 'component', 'element' => 'com_templates'))) {
            return;
        }

        $params = new Registry($extension->params);
        $params->set('source_formats', $this->addParam($params->get('source_formats'), array('scss', 'yaml', 'twig')));
        $params->set('font_formats', $this->addParam($params->get('font_formats'), array('eot', 'svg')));

        $extension->params = $params->toString();
        $extension->store();
    }

    /**
     * @param string $string
     * @param array $options
     * @return string
     */
    protected function addParam($string, array $options)
    {
        $items = array_flip(explode(',', $string)) + array_flip($options);

        return implode(',', array_keys($items));
    }

    protected function registerTemplateUpdateSites()
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $query = $db->getQuery(true)
            ->select('extension_id, element')
            ->from('#__extensions')
            ->where('type=' . $db->quote('template'))
            ->where('client_id=0')
            ->where('element IN (' . $db->quote('g5_hydrogen') . ',' . $db->quote('g5_helium') . ')');
        $db->setQuery($query);

        $templates = (array) $db->loadObjectList();

        foreach ($templates as $template) {
            $this->registerTemplateUpdateSite((int) $template->extension_id, (string) $template->element);
        }
    }

    /**
     * @param int $extensionId
     * @param string $template
     */
    protected function registerTemplateUpdateSite($extensionId, $template)
    {
        if (!$extensionId || !$template) {
            return;
        }

        $manifestFile = JPATH_SITE . "/templates/{$template}/templateDetails.xml";
        if (!is_file($manifestFile)) {
            return;
        }

        $manifest = simplexml_load_file($manifestFile);
        if (!$manifest || empty($manifest->updateservers->server)) {
            return;
        }

        $server = $manifest->updateservers->server[0];
        $location = trim((string) $server);
        if ($location === '') {
            return;
        }

        $name = trim((string) $server['name']) ?: $template;
        $type = trim((string) $server['type']) ?: 'extension';
        $enabled = isset($server['enabled']) ? (int) $server['enabled'] : 1;

        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $query = $db->getQuery(true)
            ->select('us.update_site_id')
            ->from($db->quoteName('#__update_sites', 'us'))
            ->innerJoin(
                $db->quoteName('#__update_sites_extensions', 'usex') .
                ' ON ' . $db->quoteName('usex.update_site_id') . ' = ' . $db->quoteName('us.update_site_id')
            )
            ->where($db->quoteName('usex.extension_id') . ' = ' . (int) $extensionId)
            ->where($db->quoteName('us.location') . ' = ' . $db->quote($location));
        $db->setQuery($query);
        $updateSiteId = (int) $db->loadResult();

        if ($updateSiteId) {
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__update_sites'))
                ->set($db->quoteName('name') . ' = ' . $db->quote($name))
                ->set($db->quoteName('type') . ' = ' . $db->quote($type))
                ->set($db->quoteName('location') . ' = ' . $db->quote($location))
                ->set($db->quoteName('enabled') . ' = ' . (int) $enabled)
                ->where($db->quoteName('update_site_id') . ' = ' . $updateSiteId);
            $db->setQuery($query);
            $db->execute();

            return;
        }

        $query = $db->getQuery(true)
            ->select('update_site_id')
            ->from($db->quoteName('#__update_sites'))
            ->where($db->quoteName('location') . ' = ' . $db->quote($location));
        $db->setQuery($query);
        $updateSiteId = (int) $db->loadResult();

        if ($updateSiteId) {
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__update_sites'))
                ->set($db->quoteName('name') . ' = ' . $db->quote($name))
                ->set($db->quoteName('type') . ' = ' . $db->quote($type))
                ->set($db->quoteName('enabled') . ' = ' . (int) $enabled)
                ->where($db->quoteName('update_site_id') . ' = ' . $updateSiteId);
            $db->setQuery($query);
            $db->execute();
        } else {
            $updateSite = (object) array(
                'name' => $name,
                'type' => $type,
                'location' => $location,
                'enabled' => $enabled,
                'extra_query' => ''
            );
            $db->insertObject('#__update_sites', $updateSite, 'update_site_id');
            $updateSiteId = (int) $updateSite->update_site_id;
        }

        if (!$updateSiteId) {
            return;
        }

        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__update_sites_extensions'))
            ->where($db->quoteName('update_site_id') . ' = ' . $updateSiteId)
            ->where($db->quoteName('extension_id') . ' = ' . (int) $extensionId);
        $db->setQuery($query);
        $exists = (int) $db->loadResult();

        if (!$exists) {
            $link = (object) array(
                'update_site_id' => $updateSiteId,
                'extension_id' => (int) $extensionId
            );
            $db->insertObject('#__update_sites_extensions', $link);
        }
    }

    /**
     * @param string $gantryVersion
     * @return array
     */
    protected function checkRequirements($gantryVersion)
    {
        $results = array();
        $this->checkVersion($results, 'PHP', PHP_VERSION);
        $this->checkVersion($results, 'Joomla!', JVERSION);
        $this->checkExtensions($results, $this->extensions);

        return $results;
    }

    /**
     * @param array $results
     * @param string $name
     * @param string $version
     */
    protected function checkVersion(array &$results, $name, $version)
    {
        $major = $minor = 0;
        foreach ($this->versions[$name] as $major => $minor) {
            if (!$major || version_compare($version, $major, '<')) {
                continue;
            }

            if (version_compare($version, $minor, '>=')) {
                return;
            }
            break;
        }

        if (!$major) {
            $minor = reset($this->versions[$name]);
        }

        $recommended = end($this->versions[$name]);

        if (version_compare($recommended, $minor, '>')) {
            $results[] = sprintf(
                '%s %s is not supported. Minimum required version is %s %s, but it is highly recommended to use %s %s or later version.',
                $name,
                $version,
                $name,
                $minor,
                $name,
                $recommended
            );
        } else {
            $results[] = sprintf(
                '%s %s is not supported. Please update to %s %s or later version.',
                $name,
                $version,
                $name,
                $minor
            );
        }
    }

    /**
     * @param array $results
     * @param array $extensions
     */
    protected function checkExtensions(array &$results, $extensions)
    {
        foreach ($extensions as $name) {
            if (!extension_loaded($name)) {
                $results[] = sprintf("Required PHP extension '%s' is missing. Please install it into your system.", $name);
            }
        }
    }
}
