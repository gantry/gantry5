<?php
// phpcs:disable PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent,WordPress.WP.EnqueuedResourceParameters.NotInFooter,WordPress.WP.EnqueuedResourceParameters.MissingVersion

/**
 * @package   Gantry5
 * @author    Tiger12 http://tiger12.com
 * @originalCreator  RocketTheme (Gantry Framework) 
 * @currentDeveloper  Tiger12, LLC 
 * @copyright Copyright (C) 2007 - 2022 RocketTheme, LLC; modifications Copyright (C) 2025 - 2026 Tiger12, LLC
 * @license   GNU/GPLv2 and later
 *
 * http://www.gnu.org/licenses/gpl-2.0.html
 */

namespace Gantry\Framework;

use Gantry\Component\Content\Document\HtmlDocument;

/**
 * Class Document
 * @package Gantry\Framework
 */
class Document extends HtmlDocument
{
    /** @var array */
    public static $wp_styles = [];
    /** @var array */
    public static $wp_scripts = ['head' => [], 'footer' => []];
    /** @var array */
    public static $wp_html_blocks = [];

    /** @var array */
    protected static $script_info = [];
    /** @var array */
    protected static $availableFrameworks = [
        'jquery' => 'registerJquery',
        'jquery.framework' => 'registerJquery',
        'jquery.ui.core' => 'registerJqueryUiCore',
        'jquery.ui.sortable' => 'registerJqueryUiSortable',
        'bootstrap.2' => 'registerBootstrap2',
        'bootstrap.3' => 'registerBootstrap3',
        'bootstrap.4' => 'registerBootstrap4',
        'bootstrap.5' => 'registerBootstrap5',
        'mootools' => 'registerMootools',
        'mootools.framework' => 'registerMootools',
        'mootools.core' => 'registerMootools',
        'mootools.more' => 'registerMootoolsMore',
        'lightcase' => 'registerLightcase',
        'lightcase.init' => 'registerLightcaseInit',
    ];

    public static function registerAssets()
    {
        static::registerFrameworks();
        static::registerStyles();
        static::registerScripts('head');
        static::registerScripts('footer');
        static::registerHtmlBlocks('head_top');
        static::registerHtmlBlocks('head_meta');
    }

    public static function registerStyles()
    {
        $styles = static::$stack[0]->getStyles();

        foreach ($styles as $style) {
            switch ($style[':type']) {
                case 'file':
                    $array = explode('?', $style['href']);
                    $href = array_shift($array);
                    $version = array_shift($array) ?: false;
                    $name = isset($style['id']) ? $style['id'] : Gantry::basename($href, '.css');
                    if (strpos($version, '=')) {
                        $href .= '?' . $version;
                        $version = null;
                    }
                    \wp_enqueue_style($name, $href, [], $version, $style['media']);
                    break;
                case 'inline':
                    $type = !empty($style['type']) ? $style['type'] : 'text/css';
                    self::$wp_styles[] = "<style type=\"{$type}\">{$style['content']}</style>";
                    break;
            }
        }

        static::$stack[0]->clearStyles();
    }

    /**
     * @param string $pos
     */
    public static function registerScripts($pos)
    {
        $scripts = static::$stack[0]->getScripts($pos);
        $in_footer = ($pos !== 'head');

        foreach ($scripts as $script) {
            switch ($script[':type']) {
                case 'file':
                    $array = explode('?', $script['src']);
                    $src = array_shift($array);
                    $version = array_shift($array) ?: false;
                    $name = Gantry::basename($src, '.js');
                    if (!empty($script['handle'])) {
                        $name = $script['handle'];
                    }
                    self::$script_info[$name] = $script;
                    if (strpos($version, '=')) {
                        $src .= '?' . $version;
                        $version = null;
                    }
                    \wp_enqueue_script($name, $src, [], $version, $in_footer);
                    break;
                case 'inline':
                    $type = !empty($script['type']) ? $script['type'] : 'text/javascript';
                    self::$wp_scripts[$pos][] = "<script type=\"{$type}\">{$script['content']}</script>";
                    break;
            }
        }

        static::$stack[0]->clearScripts($pos);
    }
    
    /**
     * @param string $location
     */
    public static function registerHtmlBlocks($location)
    {
        $htmls = static::$stack[0]->getHtml($location);
        
        if (!empty($htmls)) {
            if (!isset(self::$wp_html_blocks[$location])) {
                self::$wp_html_blocks[$location] = [];
            }
            
            foreach ($htmls as $html) {
                self::$wp_html_blocks[$location][] = $html['html'];
            }
        }
    }

    /**
     * @param bool|null $addDomain
     * @return string
     */
    public static function domain($addDomain = null)
    {
        static $domain;

        if (!isset($domain)) {
            $url = \get_site_url();
            $components = \wp_parse_url($url);

            $scheme = isset($components['scheme']) ? $components['scheme'] . '://' : '';
            $host = isset($components['host']) ? $components['host'] : '';
            $port = isset($components['port']) ? ':' . $components['port'] : '';
            $user = isset($components['user']) ? $components['user'] : '';
            $pass = isset($components['pass']) ? ':' . $components['pass']  : '';
            $pass = ($user || $pass) ? "$pass@" : '';
            $domain = $scheme . $user . $pass . $host . $port;
        }

        // Always append domain in WP (unless told otherwise).
        return $addDomain !== false ? $domain : '';
    }

    /**
     * @return string
     */
    public static function siteUrl()
    {
        return \get_site_url();
    }

    /**
     * @return string
     */
    public static function rootUri()
    {
        static $path;

        if (!isset($path)) {
            // Support for WordPress core files stored in a non-root directory.
            $url = defined('WP_HOME') && WP_HOME ? WP_HOME : \get_site_url();
            $components = \wp_parse_url($url);

            $path = !empty($components['path']) ? $components['path'] : '/';
        }

        return $path;
    }

    /**
     * @param string $tag
     * @param string $handle
     * @return string
     */
    public static function script_add_attributes($tag, $handle)
    {
        if (!isset(self::$script_info[$handle])) {
            return $tag;
        }

        $script = self::$script_info[$handle];

        $append = [];
        if ($script['defer']) {
            $append[] = 'defer="defer"';
        }
        if ($script['async']) {
            $append[] = 'async="async"';
        }

        if (!$append) {
            return $tag;
        }

        $append = implode(' ', $append);

        return str_replace(' src=', " {$append} src=", $tag);
    }

    protected static function registerJquery()
    {
        \wp_enqueue_script('jquery');
    }

    protected static function registerJqueryUiCore()
    {
        \wp_enqueue_script('jquery-ui-core');
    }

    protected static function registerJqueryUiSortable()
    {
        \wp_enqueue_script('jquery-ui-sortable');
    }

    /**
     * URL of a script bundled in the plugin (assets/js/vendor), instead of a third-party CDN.
     *
     * @param string $file
     * @return string
     */
    protected static function vendorScript($file)
    {
        return \plugins_url('assets/js/vendor/' . $file, GANTRY5_PATH . '/gantry5.php');
    }

    protected static function registerBootstrap2()
    {
        \wp_enqueue_script('bootstrap', static::vendorScript('bootstrap-2.3.2.min.js'), ['jquery'], '2.3.2', true);
    }

    protected static function registerBootstrap3()
    {
        \wp_enqueue_script('bootstrap', static::vendorScript('bootstrap-3.4.1.min.js'), ['jquery'], '3.4.1', true);
    }

    protected static function registerBootstrap4()
    {
        \wp_enqueue_script('bootstrap', static::vendorScript('bootstrap-4.6.0.bundle.min.js'), ['jquery'], '4.6.0', true);
    }

    protected static function registerBootstrap5()
    {
        \wp_enqueue_script('bootstrap', static::vendorScript('bootstrap-5.0.2.bundle.min.js'), [], '5.0.2', true);
    }

    protected static function registerMootools()
    {
        \wp_enqueue_script('mootools', static::vendorScript('mootools-core-1.5.2-compat.min.js'), [], '1.5.2', true);
    }

    protected static function registerMootoolsMore()
    {
        static::registerMootools();

        \wp_enqueue_script('mootools-more', static::vendorScript('mootools-more-1.5.2-compat.min.js'), ['mootools'], '1.5.2', true);
    }
    
    /**
     * Override getHtml method to include WordPress-specific block handling
     * 
     * @param string $location
     * @return array
     */
    public static function getHtml($location = 'bottom')
    {
        $htmls = parent::getHtml($location);
        
        // Include any additional HTML blocks that were added via WordPress-specific methods
        if (isset(self::$wp_html_blocks[$location])) {
            $htmls = array_merge($htmls, self::$wp_html_blocks[$location]);
        }
        
        return $htmls;
    }
}
