<?php

/**
 * @package   Gantry5
 * @author    Tiger12 http://tiger12.com
 * @originalCreator  RocketTheme (Gantry Framework) 
 * @currentDeveloper  Tiger12, LLC 
 * @copyright Copyright (C) 2007 - 2021 Tiger12, LLC
 * @license   MIT
 *
 * http://opensource.org/licenses/MIT
 */

namespace Gantry\Grav\Assignments;

use Gantry\Component\Assignments\AssignmentsInterface;
use Grav\Common\Grav;
use Grav\Common\Page\Interfaces\PageInterface;
use Grav\Common\Page\Pages;
use Grav\Plugin\AdminPlugin;

/**
 * Class AssignmentsType
 * @package Gantry\Grav\Assignments
 */
class AssignmentsType implements AssignmentsInterface
{
    public $type = 'type';
    public $priority = 2;

    /**
     * Returns list of rules which apply to the current page.
     *
     * @return array
     */
    public function getRules()
    {
        $grav = Grav::instance();

        /** @var PageInterface $page */
        $page = $grav['page'];

        $rules[$page->template()] = $this->priority;

        return [$rules];
    }

    /**
     * List all the rules available.
     *
     * @param string $configuration
     * @return array
     */
    public function listRules($configuration)
    {
        // Get label and items for each menu
        $list = [
                'label' => 'Page Types',
                'items' => $this->getItems()
        ];

        return [$list];
    }

    /**
     * @return array
     */
    protected function getItems()
    {
        $pageTypes = $this->getPageTypes();

        $items = [];
        foreach ($pageTypes as $name => $title) {
            $items[] = [
                'name' => $name,
                'label' => ucfirst($title),
            ];
        }

        return $items;
    }

    /**
     * Returns the page types shown in the Assignments tab.
     *
     * Uses the classic admin plugin when it is available, so its
     * plugins.admin.hide_page_types setting and onAdminPageTypes event still apply.
     * Grav 2 sites that only use Admin2 may not have the classic admin plugin
     * (Grav\Plugin\AdminPlugin), so fall back to Grav core page types and apply
     * the same plugins.admin.hide_page_types filter, so both lists match.
     *
     * @return array
     */
    protected function getPageTypes()
    {
        if (class_exists(AdminPlugin::class)) {
            return AdminPlugin::pagesTypes();
        }

        $types = Pages::types();

        // Same filter as AdminPlugin::pagesTypes().
        $hideTypes = (array)Grav::instance()['config']->get('plugins.admin.hide_page_types');
        foreach ($hideTypes as $hide) {
            if (isset($types[$hide])) {
                unset($types[$hide]);
            } else {
                foreach ($types as $key => $type) {
                    $match = preg_match('#' . $hide . '#i', $key);
                    if ($match) {
                        unset($types[$key]);
                    }
                }
            }
        }

        return $types;
    }
}
