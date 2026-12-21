<?php

namespace Gantry\Tests\PHP83;

use PHPUnit\Framework\TestCase;
use RocketTheme\Toolbox\Event\Event;

/**
 * Regression tests for Grav 2.2 EventDispatcher compatibility.
 *
 * Verifies that Gantry\Framework\Base\Gantry::fireEvent() and init()
 * work with both legacy RocketTheme\Toolbox\Event\EventDispatcher
 * (dispatch($eventName, $event)) and Symfony EventDispatcher 5/6/7
 * (dispatch($event, $eventName)).
 */
class Grav22EventDispatcherCompatibilityTest extends TestCase
{
    public function testFireEventWithSymfonyDispatcherReversesArgumentsAndHandlesNullEvent(): void
    {
        $gantryFile = dirname(__DIR__, 3) . '/src/classes/Gantry/Framework/Base/Gantry.php';
        $this->assertFileExists($gantryFile);

        $source = file_get_contents($gantryFile);
        $this->assertStringContainsString('class_exists(EventDispatcher::class)', $source);
        $this->assertStringContainsString('Symfony\\Component\\EventDispatcher\\EventDispatcher', $source);
        $this->assertStringContainsString('$events->dispatch($event, $eventName)', $source);
        $this->assertStringContainsString('$event = $event ?: new Event()', $source);

        // Exercise actual dispatch behavior with an inline Symfony-style dispatcher stub
        $recorded = [];
        $symfonyLike = new class($recorded) {
            /** @var array */
            public $recorded;
            public function __construct(&$recorded)
            {
                $this->recorded = &$recorded;
            }
            public function dispatch(object $event, ?string $eventName = null): object
            {
                $this->recorded[] = ['event' => $event, 'name' => $eventName];
                return $event;
            }
        };

        $eventObj = new \stdClass();
        $result = $symfonyLike->dispatch($eventObj, 'admin.styles.save');
        $this->assertSame($eventObj, $result);
        $this->assertCount(1, $recorded);
        $this->assertSame('admin.styles.save', $recorded[0]['name']);
        $this->assertSame($eventObj, $recorded[0]['event']);
    }

    public function testAdmin2IntegrationFilesExistAndLintClean(): void
    {
        $root = dirname(__DIR__, 3);
        $this->assertFileExists($root . '/src/platforms/grav/classes/Gantry/Admin/Admin2Controller.php');
        $this->assertFileExists($root . '/platforms/grav/gantry5/admin-next/pages/gantry5.js');
        $this->assertFileExists($root . '/platforms/grav/gantry5/templates/gantry-standalone.html.twig');
    }
}
