<?php

/**
 * @package   Gantry5
 * @author    Tiger12 http://tiger12.com
 * @copyright Copyright (C) 2007 - 2026 Tiger12, LLC
 * @license   GNU/GPLv2 and later
 *
 * http://www.gnu.org/licenses/gpl-2.0.html
 */

namespace Gantry\Admin;

use Gantry\Framework\Gantry;

/**
 * Dismissible, per-user admin notice promoting the Gantry 6 beta.
 *
 * Static content only: no tracking and no external requests. Dismissal is stored
 * server-side per user as a list of notice IDs.
 */
class BetaNotice
{
    public const NOTICE_ID = 'g6-beta1';
    public const STORAGE_KEY = 'gantry5_dismissed_notices';

    public const URL_GET = 'https://github.com/gantry/gantry6/releases';
    public const URL_ANNOUNCEMENT = 'https://github.com/gantry/gantry6/discussions/1';
    public const URL_FEEDBACK = 'https://github.com/gantry/gantry6/issues/new/choose';

    /**
     * Current notice ID. A later beta ships with a new ID so dismissed users see it again.
     */
    public static function noticeId(): string
    {
        if (\defined('GANTRY5_BETA_NOTICE_ID') && \is_string(\constant('GANTRY5_BETA_NOTICE_ID')) && \constant('GANTRY5_BETA_NOTICE_ID') !== '') {
            return (string) \constant('GANTRY5_BETA_NOTICE_ID');
        }

        return self::NOTICE_ID;
    }

    /**
     * Whether the notice is turned off for the whole site (optional later-release switch).
     */
    public static function disabled(): bool
    {
        return \defined('GANTRY5_BETA_NOTICE_DISABLED') && (bool) \constant('GANTRY5_BETA_NOTICE_DISABLED');
    }

    /**
     * Only site administrators may see or dismiss the notice.
     */
    public static function isAdmin(): bool
    {
        try {
            switch (\defined('GANTRY5_PLATFORM') ? GANTRY5_PLATFORM : '') {
                case 'wordpress':
                    if (!\function_exists('current_user_can') || !\current_user_can('manage_options')) {
                        return false;
                    }
                    // Multisite network admin screens are out of scope.
                    return !(\function_exists('is_network_admin') && \is_network_admin());

                case 'joomla':
                    $app = \Joomla\CMS\Factory::getApplication();
                    if (!$app->isClient('administrator')) {
                        return false;
                    }
                    $user = $app->getIdentity();

                    return $user && !$user->guest && (bool) $user->authorise('core.admin');

                case 'grav':
                    $user = self::gravUser();

                    // Grav 1.7 super admins have admin.super; Grav 2.2 Admin2 super admins have api.super.
                    return $user && ((bool) $user->authorize('admin.super') || (bool) $user->authorize('api.super'));
            }
        } catch (\Throwable $e) {
            return false;
        }

        return false;
    }

    /**
     * @return object|null
     */
    protected static function gravUser()
    {
        $grav = \Grav\Common\Grav::instance();
        $candidates = [];
        if (isset($grav['admin']) && isset($grav['admin']->user)) {
            $candidates[] = $grav['admin']->user;
        }
        // Grav 2.2 Admin2 bridge: the signed-in user is on grav['user'], not on the classic admin plugin.
        if (isset($grav['user'])) {
            $candidates[] = $grav['user'];
        }
        foreach ($candidates as $candidate) {
            if ($candidate && !empty($candidate->authenticated) && !empty($candidate->username)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Notice IDs dismissed by the current user.
     *
     * @return string[]
     */
    public static function dismissed(): array
    {
        $list = [];

        try {
            switch (GANTRY5_PLATFORM) {
                case 'wordpress':
                    $list = \get_user_meta(\get_current_user_id(), self::STORAGE_KEY, true);
                    break;

                case 'joomla':
                    $user = \Joomla\CMS\Factory::getApplication()->getIdentity();
                    $list = $user ? $user->getParam('gantry5.dismissed_notices', []) : [];
                    break;

                case 'grav':
                    $user = self::gravUser();
                    $list = $user ? $user->get('gantry5.dismissed_notices', []) : [];
                    break;
            }
        } catch (\Throwable $e) {
            $list = [];
        }

        if (\is_string($list)) {
            $decoded = json_decode($list, true);
            $list = \is_array($decoded) ? $decoded : [];
        }

        return \is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    public static function isDismissed(): bool
    {
        return \in_array(self::noticeId(), self::dismissed(), true);
    }

    public static function shouldShow(): bool
    {
        return !self::disabled() && self::isAdmin() && !self::isDismissed();
    }

    /**
     * Store the current notice ID in the current user's dismissed list.
     */
    public static function dismiss(): bool
    {
        if (!self::isAdmin()) {
            return false;
        }

        $list = self::dismissed();
        $id = self::noticeId();
        if (!\in_array($id, $list, true)) {
            $list[] = $id;
        }

        try {
            switch (GANTRY5_PLATFORM) {
                case 'wordpress':
                    $userId = \get_current_user_id();
                    if (!$userId) {
                        return false;
                    }
                    \update_user_meta($userId, self::STORAGE_KEY, $list);

                    return \in_array($id, (array) \get_user_meta($userId, self::STORAGE_KEY, true), true);

                case 'joomla':
                    $identity = \Joomla\CMS\Factory::getApplication()->getIdentity();
                    if (!$identity || !$identity->id) {
                        return false;
                    }
                    // Load a fresh copy so the stored params are not overwritten with stale session data.
                    $user = new \Joomla\CMS\User\User((int) $identity->id);
                    $user->setParam('gantry5.dismissed_notices', $list);

                    return (bool) $user->save();

                case 'grav':
                    $user = self::gravUser();
                    if (!$user) {
                        return false;
                    }
                    $user->set('gantry5.dismissed_notices', $list);
                    $user->save();

                    return true;
            }
        } catch (\Throwable $e) {
            return false;
        }

        return false;
    }

    /**
     * Active Gantry theme name, read locally.
     */
    public static function themeName(): string
    {
        try {
            $gantry = Gantry::instance();
            if (isset($gantry['theme.name']) && \is_string($gantry['theme.name'])) {
                return strtolower($gantry['theme.name']);
            }
            if (GANTRY5_PLATFORM === 'grav') {
                return strtolower((string) \Grav\Common\Grav::instance()['config']->get('system.pages.theme'));
            }
        } catch (\Throwable $e) {
            return '';
        }

        return '';
    }

    /**
     * Translation key for the theme hint line.
     */
    public static function hintKey(): string
    {
        $name = self::themeName();
        // Child themes such as g5_helium or helium_child still count as their parent theme.
        if (strpos($name, 'helium') !== false) {
            return 'GANTRY5_NOTICE_G6_BETA1_HINT_HELIUM';
        }
        if (strpos($name, 'hydrogen') !== false) {
            return 'GANTRY5_NOTICE_G6_BETA1_HINT_HYDROGEN';
        }

        return 'GANTRY5_NOTICE_G6_BETA1_HINT_OTHER';
    }

    /**
     * Data for the template, or null when the notice must not render.
     *
     * @return array|null
     */
    public static function templateData()
    {
        if (!self::shouldShow()) {
            return null;
        }

        return [
            'id' => self::noticeId(),
            'hint' => self::hintKey(),
            'url_get' => self::URL_GET,
            'url_announcement' => self::URL_ANNOUNCEMENT,
            'url_feedback' => self::URL_FEEDBACK,
            'dismiss_url' => self::dismissUrl(),
        ];
    }

    /**
     * Same-site admin AJAX URL for the dismiss request, including the platform CSRF token.
     */
    public static function dismissUrl(): string
    {
        try {
            $gantry = Gantry::instance();
            $url = (string) $gantry->route('notices');
            $suffix = (string) ($gantry['ajax_suffix'] ?? '');

            if (GANTRY5_PLATFORM === 'grav') {
                // Grav: foo/notices?nonce=x + .json -> foo/notices.json?nonce=x
                $query = '';
                $pos = strpos($url, '?');
                if ($pos !== false) {
                    $query = substr($url, $pos);
                    $url = substr($url, 0, $pos);
                }

                return $url . $suffix . $query;
            }

            if (GANTRY5_PLATFORM === 'wordpress') {
                $url = preg_replace('/themes\.php/i', 'admin-ajax.php', $url);
            }

            return $url . $suffix;
        } catch (\Throwable $e) {
            return '';
        }
    }
}
