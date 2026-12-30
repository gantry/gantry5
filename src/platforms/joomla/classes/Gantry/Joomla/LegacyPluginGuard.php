<?php

/**
 * @package   Gantry5
 * @author    Tiger12 http://tiger12.com
 * @originalCreator  RocketTheme (Gantry Framework)
 * @currentDeveloper  Tiger12, LLC
 * @copyright Copyright (C) 2007 - 2026 Tiger12, LLC
 * @license   GNU/GPLv2 and later
 *
 * http://www.gnu.org/licenses/gpl-2.0.html
 */

namespace Gantry\Joomla;

/**
 * Finds Gantry plugins left over from Gantry 5.4.x (or older) that still use Joomla 3 class names
 * (JPlugin, JPluginHelper, JFactory...). Joomla 6 no longer defines those names unless the
 * "Behaviour - Backward Compatibility 6" plugin loads them, so such a plugin stops every page with
 * 'Class "JPlugin" not found'.
 *
 * Gantry 5.5 and newer never use these names, so any use marks a leftover. It is flagged even while the
 * names still work (Joomla 5, or the compatibility plugin on), because the next Joomla 6 upgrade or
 * turning that plugin off would take the site down.
 *
 * Only Gantry plugins are checked: every plugin in the "gantry5" group, and "system" / "quickicon"
 * plugins whose name starts with "gantry5". Detection only; the package installer disables what it finds.
 */
class LegacyPluginGuard
{
    /** Joomla 3 class names that Joomla 6 only provides through the backward compatibility plugin. */
    const LEGACY_CLASSES = [
        'JPlugin', 'JPluginHelper', 'JFactory', 'JText', 'JHtml', 'JHTML', 'JUri', 'JURI', 'JRoute',
        'JVersion', 'JRegistry', 'JTable', 'JLog', 'JLanguage', 'JDocument', 'JForm', 'JFormHelper',
        'JFormField', 'JSession', 'JInput', 'JApplication', 'JApplicationCms', 'JPath', 'JFile', 'JFolder',
        'JModuleHelper', 'JObject', 'JEvent', 'JDispatcher', 'JEventDispatcher', 'JResponse', 'JRequest',
        'JDate', 'JFilterInput', 'JFilterOutput', 'JModelLegacy', 'JControllerLegacy', 'JViewLegacy',
        'JLayoutHelper', 'JLayoutFile', 'JComponentHelper', 'JUser', 'JAccess', 'JBrowser', 'JCache',
        'JArrayHelper', 'JString', 'JInstaller', 'JMenu', 'JPagination', 'JToolbarHelper', 'JError',
        'JException', 'JDatabase', 'JDatabaseDriver', 'JDatabaseQuery', 'JEditor', 'JCategories',
    ];

    /** Plugin groups (folders) in scope, and the element prefix required in each ('' = any). */
    const SCOPE = ['gantry5' => '', 'system' => 'gantry5', 'quickicon' => 'gantry5'];

    /** @var string */
    protected $pluginsDir;

    /** @var array */
    protected $warnings = [];

    /** @var array|null Lower-case legacy name => name as listed. */
    protected $legacyMap;

    /**
     * @param string $pluginsDir JPATH_PLUGINS.
     */
    public function __construct($pluginsDir)
    {
        $this->pluginsDir = rtrim($pluginsDir, '/\\');
    }

    /**
     * @return array Paths that could not be scanned during the last find() (each skipped, the rest still scanned).
     */
    public function getWarnings()
    {
        return $this->warnings;
    }

    /**
     * @param string $folder
     * @param string $element
     * @return bool
     */
    public function inScope($folder, $element)
    {
        if (!isset(self::SCOPE[$folder]) || !\is_string($element) || !preg_match('/^[a-z0-9_]+$/i', $element)) {
            return false;
        }

        $prefix = self::SCOPE[$folder];

        return $prefix === '' || strpos($element, $prefix) === 0;
    }

    /**
     * @param array $plugins Rows from #__extensions (type = plugin): extension_id, folder, element, enabled, name.
     * @return array Enabled in-scope plugins that use legacy classes, each with 'path' and 'classes' added.
     */
    public function find(array $plugins)
    {
        $this->warnings = [];
        $found = [];

        foreach ($plugins as $plugin) {
            $plugin = (array) $plugin;
            $folder = isset($plugin['folder']) ? (string) $plugin['folder'] : '';
            $element = isset($plugin['element']) ? (string) $plugin['element'] : '';

            if (empty($plugin['enabled']) || !$this->inScope($folder, $element)) {
                continue;
            }

            $path = 'plugins/' . $folder . '/' . $element;
            try {
                $classes = $this->scanDir($this->pluginsDir . '/' . $folder . '/' . $element, $path);
            } catch (\Throwable $e) {
                $this->warnings[] = $path;
                continue;
            }

            if (!$classes) {
                continue;
            }

            $plugin['path'] = $path;
            $plugin['classes'] = $classes;
            $found[] = $plugin;
        }

        return $found;
    }

    /**
     * Disable each found plugin. A failure for one plugin is reported and the others are still handled.
     *
     * @param array $found Result of find().
     * @param callable $disable function (array $plugin): void, throws on failure.
     * @return array ['disabled' => [plugin, ...], 'failed' => [['plugin' => plugin, 'error' => message], ...]]
     */
    public function disable(array $found, callable $disable)
    {
        $result = ['disabled' => [], 'failed' => []];

        foreach ($found as $plugin) {
            try {
                $disable($plugin);
                $result['disabled'][] = $plugin;
            } catch (\Throwable $e) {
                $result['failed'][] = ['plugin' => $plugin, 'error' => $e->getMessage()];
            }
        }

        return $result;
    }

    /**
     * @param string $dir
     * @param string|null $label Path shown in warnings (defaults to $dir).
     * @return array Legacy class names used by PHP files in the folder (up to 3 levels deep). A folder that
     *               cannot be read is skipped and added to getWarnings(); the rest is still scanned.
     */
    public function scanDir($dir, $label = null)
    {
        if (!is_dir($dir) || is_link($dir)) {
            return [];
        }

        $classes = $this->scanTree($dir, $label !== null ? $label : $dir, 0);
        $classes = array_values(array_unique($classes));
        sort($classes);

        return $classes;
    }

    /**
     * @param string $dir
     * @param string $label
     * @param int $depth
     * @return array
     */
    protected function scanTree($dir, $label, $depth)
    {
        $entries = is_readable($dir) ? @scandir($dir) : false;
        if ($entries === false) {
            $this->warnings[] = $label;

            return [];
        }

        $classes = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir . '/' . $entry;
            if (is_link($path)) {
                continue;
            }

            if (is_dir($path)) {
                if ($depth < 2) {
                    $classes = array_merge($classes, $this->scanTree($path, $label . '/' . $entry, $depth + 1));
                }
            } elseif (strtolower(pathinfo($entry, PATHINFO_EXTENSION)) === 'php') {
                if (!is_readable($path)) {
                    $this->warnings[] = $label . '/' . $entry;
                    continue;
                }
                $classes = array_merge($classes, $this->scanFile($path));
            }
        }

        return $classes;
    }

    /**
     * @param string $file
     * @return array Legacy class names used in code. Comments, strings and member names are ignored, names
     *               are matched case-insensitively. Every other use of a legacy name is flagged, including
     *               imports, aliases and names in namespaced files: a false positive only disables a plugin
     *               (reversible), while a missed one crashes the site on Joomla 6.
     */
    public function scanFile($file)
    {
        if (!is_file($file) || filesize($file) > 1048576) {
            return [];
        }

        $code = (string) @file_get_contents($file);
        if (stripos($code, 'J') === false) {
            return [];
        }

        $legacy = $this->legacyMap();
        $tokens = @token_get_all($code);

        $classes = [];
        $count = \count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (!\is_array($token)) {
                continue;
            }

            $qualified = \defined('T_NAME_FULLY_QUALIFIED') && $token[0] === T_NAME_FULLY_QUALIFIED;
            if ($token[0] !== T_STRING && !$qualified) {
                continue;
            }

            if (!$qualified && $i > 0 && \is_array($tokens[$i - 1]) && $tokens[$i - 1][0] === T_NS_SEPARATOR) {
                // PHP 7 tokenizes \JPlugin as T_NS_SEPARATOR + T_STRING (Foo\JPlugin has a T_STRING before it).
                $qualified = !($i > 1 && \is_array($tokens[$i - 2]) && \in_array($tokens[$i - 2][0], [T_STRING, T_NAMESPACE], true));
                if (!$qualified) {
                    continue;
                }
            }

            $lower = strtolower(ltrim($token[1], '\\'));
            if (!isset($legacy[$lower]) || $this->isMemberName($tokens, $i)) {
                continue;
            }

            $classes[$legacy[$lower]] = true;
        }

        return array_keys($classes);
    }

    /**
     * @return array
     */
    protected function legacyMap()
    {
        if ($this->legacyMap === null) {
            $this->legacyMap = [];
            foreach (self::LEGACY_CLASSES as $name) {
                $lower = strtolower($name);
                if (!isset($this->legacyMap[$lower])) {
                    $this->legacyMap[$lower] = $name;
                }
            }
        }

        return $this->legacyMap;
    }

    /**
     * @param array $tokens
     * @param int $i
     * @return int|null
     */
    protected function prevToken(array $tokens, $i)
    {
        for ($j = $i - 1; $j >= 0; $j--) {
            if (!\is_array($tokens[$j]) || !\in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $j;
            }
        }

        return null;
    }

    /**
     * True when the name is a method, property or constant name (->JText, ::JText, function JText).
     *
     * @param array $tokens
     * @param int $i
     * @return bool
     */
    protected function isMemberName(array $tokens, $i)
    {
        $prev = $this->prevToken($tokens, $i);
        if ($prev === null || !\is_array($tokens[$prev])) {
            return false;
        }

        $type = $tokens[$prev][0];

        return \in_array($type, [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_CONST, T_AS], true)
            || (\defined('T_NULLSAFE_OBJECT_OPERATOR') && $type === T_NULLSAFE_OBJECT_OPERATOR);
    }
}
