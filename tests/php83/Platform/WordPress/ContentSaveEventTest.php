<?php

/**
 * @package   Gantry5
 * @copyright Copyright (C) 2007 - 2026 Tiger12, LLC
 * @license   MIT
 */

namespace Gantry\Tests\PHP83\Platform\WordPress;

use PHPUnit\Framework\TestCase;

/**
 * Regression test for gantry/gantry5#3428 (PHP 8.2+ dynamic properties on content save).
 */
class ContentSaveEventTest extends TestCase
{
    public function testWordPressContentControllerUsesContentEventForSave(): void
    {
        $path = GANTRY5_ROOT . '/src/platforms/wordpress/classes/Gantry/Admin/Controller/Html/Configurations/Content.php';
        $this->assertFileExists($path);

        $source = file_get_contents($path);
        $this->assertStringContainsString(
            'use Gantry\\Admin\\Events\\ContentEvent;',
            $source,
            'WordPress Content::save() must use Gantry\\Admin\\Events\\ContentEvent (declared properties), not RocketTheme\\Toolbox\\Event\\Event.'
        );
        $this->assertStringNotContainsString(
            'use RocketTheme\\Toolbox\\Event\\Event;',
            $source
        );
        $this->assertStringContainsString('$event = new ContentEvent()', $source);
    }

    public function testContentEventDeclaresSavePayloadProperties(): void
    {
        $path = GANTRY5_CLASSES . '/Gantry/Admin/Events/ContentEvent.php';
        $this->assertFileExists($path);

        $source = file_get_contents($path);
        foreach (['gantry', 'theme', 'controller', 'data'] as $property) {
            $this->assertMatchesRegularExpression(
                '/public\s+\$' . preg_quote($property, '/') . '\b/',
                $source,
                "ContentEvent must declare public \${$property} for PHP 8.2+ compatibility."
            );
        }
    }
}