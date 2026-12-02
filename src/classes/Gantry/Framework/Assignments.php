<?php
/**
 * @package   Gantry5
 * @author    Tiger12 http://tiger12.com
 * @originalCreator  RocketTheme (Gantry Framework)
 * @currentDeveloper  Tiger12, LLC
 * @copyright Copyright (C) 2007 - 2021 RocketTheme, LLC; modifications Copyright (C) 2025 - 2026 Tiger12, LLC
 * @license   Dual License: MIT or GNU/GPLv2 and later
 *
 * http://opensource.org/licenses/MIT
 * http://www.gnu.org/licenses/gpl-2.0.html
 *
 * Gantry Framework code that extends GPL code is considered GNU/GPLv2 and later
 */

namespace Gantry\Framework;

use Gantry\Component\Assignments\AbstractAssignments;

/**
 * Class Assignments
 * @package Gantry\Framework
 */
class Assignments extends AbstractAssignments
{
    /**
     * @return array
     */
    public function types()
    {
        // Fixed: Added WordPress prefix 'gantry5_' to the hook
        return apply_filters('gantry5_assignments_types', []);
    }

    /**
     * Get assignments page
     *
     * @return array
     */
    public function page()
    {
        // Fixed: Added WordPress prefix 'gantry5_' to the hook
        return apply_filters('gantry5_assignments_page', []);
    }
}
