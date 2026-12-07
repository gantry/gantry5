<?php

/**
 * @package   Gantry5
 * @author    Tiger12 http://tiger12.com
 * @originalCreator  RocketTheme (Gantry Framework)
 * @currentDeveloper  Tiger12, LLC
 * @copyright Copyright (C) 2007 - 2022 RocketTheme, LLC; modifications Copyright (C) 2025 - 2026 Tiger12, LLC
 * @license   Dual License: MIT or GNU/GPLv2 and later
 *
 * http://opensource.org/licenses/MIT
 * http://www.gnu.org/licenses/gpl-2.0.html
 *
 * Gantry Framework code that extends GPL code is considered GNU/GPLv2 and later
 */

namespace Gantry\Admin\Events;

use Gantry\Component\Controller\RestfulControllerInterface;
use Gantry\Framework\Gantry;

/**
 * Class AssigmentsEvent
 * @package Gantry\Admin\Events
 */
class Event extends \RocketTheme\Toolbox\Event\Event
{
 /**
     * Permanent fix for PHP 8.2 dynamic property warning:
     * Creation of dynamic property Event::$types is deprecated.
     */
    public array $types = [];

    /** @var Gantry */
    public $gantry;
    /** @var RestfulControllerInterface */
    public $controller;
    /** @var array */
    public $data;
}
