<?php

/**
 * @package   Gantry5
 * @author    Tiger12 http://tiger12.com
 * @copyright Copyright (C) 2007 - 2026 Tiger12, LLC
 * @license   GNU/GPLv2 and later
 *
 * http://www.gnu.org/licenses/gpl-2.0.html
 */

namespace Gantry\Tests\PHP83\Platform\Joomla;

use Gantry\Joomla\LegacyPluginGuard;
use PHPUnit\Framework\TestCase;

/**
 * find Gantry 5.4.x plugins left behind on Joomla 6.
 */
class LegacyPluginGuardTest extends TestCase
{
    /** @var string */
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/g5-legacy-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->dir);
    }

    public function testLeftoverGantry54PluginIsFound()
    {
        $this->plugin('system', 'gantry5_debugbar', $this->legacyCode());

        $found = $this->guard()->find([$this->row(41, 'system', 'gantry5_debugbar')]);

        $this->assertCount(1, $found);
        $this->assertSame(41, $found[0]['extension_id']);
        $this->assertSame('plugins/system/gantry5_debugbar', $found[0]['path']);
        $this->assertSame(['JFactory', 'JPlugin', 'JPluginHelper'], $found[0]['classes']);
    }

    public function testCleanSiteFindsNothing()
    {
        // Current Gantry plugins, as shipped.
        foreach (['plg_system_gantry5' => ['system', 'gantry5'], 'plg_quickicon_gantry5' => ['quickicon', 'gantry5'], 'plg_gantry5_preset' => ['gantry5', 'preset']] as $src => [$folder, $element]) {
            $file = GANTRY5_ROOT . "/platforms/joomla/{$src}/{$element}.php";
            $this->assertFileExists($file);
            $this->plugin($folder, $element, file_get_contents($file));
        }

        $rows = [$this->row(1, 'system', 'gantry5'), $this->row(2, 'quickicon', 'gantry5'), $this->row(3, 'gantry5', 'preset')];

        $this->assertSame([], $this->guard()->find($rows));
    }

    public function testPluginFolderMissingFindsNothing()
    {
        $this->assertSame([], $this->guard()->find([$this->row(5, 'gantry5', 'gone')]));
    }

    public function testRerunAfterDisableFindsNothing()
    {
        $this->plugin('gantry5', 'oldpreset', $this->legacyCode());
        $row = $this->row(7, 'gantry5', 'oldpreset');
        $guard = $this->guard();

        $this->assertCount(1, $guard->find([$row]));

        // The installer disabled it; running again changes nothing.
        $row['enabled'] = 0;
        $this->assertSame([], $guard->find([$row]));
        $this->assertSame([], $guard->find([$row]));
    }

    public function testOtherPluginsAreNotTouched()
    {
        $this->plugin('system', 'someoneelse', $this->legacyCode());
        $this->plugin('content', 'gantry5', $this->legacyCode());

        $rows = [$this->row(8, 'system', 'someoneelse'), $this->row(9, 'content', 'gantry5'), $this->row(10, 'system', '../gantry5')];

        $this->assertSame([], $this->guard()->find($rows));
    }

    public function testCommentsStringsAndMemberNamesAreIgnored()
    {
        $this->plugin('gantry5', 'clean', <<<'PHP'
<?php
use Joomla\CMS\Plugin\CMSPlugin;
// Get the application if not done by JPlugin.
/** @see JFactory */
class plgGantry5Clean extends CMSPlugin
{
    public function JText() { return 'JPlugin'; }
    public function run() { return $this->JText() . self::JRoute; }
    const JRoute = 'x';
}
PHP
        );

        $this->assertSame([], $this->guard()->find([$this->row(11, 'gantry5', 'clean')]));
    }

    public function testRealGantry5437SystemPluginIsFound()
    {
        // Head of plugins/system/gantry5/gantry5.php from Gantry 5.4.37.
        $this->plugin('system', 'gantry5', <<<'PHP'
<?php
defined('_JEXEC') or die;

class plgSystemGantry5 extends JPlugin
{
    public function onAfterRoute()
    {
        JPluginHelper::importPlugin('extension');
    }
}
PHP
        );

        $found = $this->guard()->find([$this->row(12, 'system', 'gantry5')]);

        $this->assertSame(['JPlugin', 'JPluginHelper'], $found[0]['classes']);
    }

    /**
     * F1: a database error while disabling one plugin is reported and the others are still disabled.
     */
    public function testDisableFailureForOnePluginDoesNotStopTheOthers()
    {
        $this->plugin('system', 'gantry5_a', $this->legacyCode());
        $this->plugin('system', 'gantry5_b', $this->legacyCode());
        $guard = $this->guard();
        $found = $guard->find([$this->row(21, 'system', 'gantry5_a'), $this->row(22, 'system', 'gantry5_b')]);
        $this->assertCount(2, $found);

        $disabled = [];
        $result = $guard->disable($found, static function (array $plugin) use (&$disabled) {
            if ($plugin['extension_id'] === 21) {
                throw new \RuntimeException('Database is read only');
            }
            $disabled[] = $plugin['extension_id'];
        });

        $this->assertSame([22], $disabled);
        $this->assertCount(1, $result['disabled']);
        $this->assertCount(1, $result['failed']);
        $this->assertSame(21, $result['failed'][0]['plugin']['extension_id']);
        $this->assertSame('Database is read only', $result['failed'][0]['error']);
    }

    /**
     * F2: an unreadable subfolder is skipped with a warning; the rest of that plugin and other plugins are still scanned.
     */
    public function testUnreadableSubfolderIsSkippedWithWarning()
    {
        $this->plugin('system', 'gantry5_debugbar', $this->legacyCode());
        $this->plugin('gantry5', 'other', $this->legacyCode());
        $locked = "{$this->dir}/system/gantry5_debugbar/vendor";
        mkdir($locked);
        file_put_contents("{$locked}/x.php", '<?php class X extends JFactory {}');
        chmod($locked, 0000);
        if (is_readable($locked)) {
            chmod($locked, 0755);
            $this->markTestSkipped('Running as a user that can read any folder.');
        }

        try {
            $guard = $this->guard();
            $found = $guard->find([$this->row(41, 'system', 'gantry5_debugbar'), $this->row(42, 'gantry5', 'other')]);
        } finally {
            chmod($locked, 0755);
        }

        $this->assertSame([41, 42], array_column($found, 'extension_id'));
        $this->assertSame(['plugins/system/gantry5_debugbar/vendor'], $guard->getWarnings());
    }

    /**
     * F3: PHP class names are case-insensitive.
     */
    public function testClassNamesMatchCaseInsensitively()
    {
        $this->plugin('gantry5', 'mixedcase', "<?php\nclass plgGantry5Mixedcase extends jplugin\n{\n    public function run() { return JFACTORY::getApplication(); }\n}\n");

        $found = $this->guard()->find([$this->row(31, 'gantry5', 'mixedcase')]);

        $this->assertSame(['JFactory', 'JPlugin'], $found[0]['classes']);
    }

    /**
     * Option A (QA r3 F4): every legacy name is flagged, even when the file aliases, declares or imports it.
     * A false positive only disables the plugin; a miss stops the site on Joomla 6.
     */
    public function testAliasedOrDeclaredNamesAreFlagged()
    {
        $this->plugin('gantry5', 'aliased', <<<'PHP'
<?php
use Joomla\CMS\Plugin\CMSPlugin as JPlugin;
use Joomla\CMS\{Factory as JFactory, Language\Text};
class plgGantry5Aliased extends JPlugin
{
    public function run() { return JFactory::getApplication(); }
}
PHP
        );
        $this->plugin('gantry5', 'ownclass', <<<'PHP'
<?php
namespace Vendor\Plugin;
class JPlugin {}
class Child extends JPlugin {}
PHP
        );
        $this->plugin('gantry5', 'nsimport', <<<'PHP'
<?php
use Vendor\Compat\JPlugin;
use Vendor\{JFactory, Other as JText};
class plgGantry5Nsimport extends JPlugin
{
    public function run() { return JFactory::getApplication() . JText::_('X'); }
}
PHP
        );

        $found = $this->guard()->find([$this->row(51, 'gantry5', 'aliased'), $this->row(52, 'gantry5', 'ownclass'), $this->row(53, 'gantry5', 'nsimport')]);

        $this->assertSame([51, 52, 53], array_column($found, 'extension_id'));
        $this->assertSame(['JFactory', 'JPlugin'], $found[0]['classes']);
        $this->assertSame(['JPlugin'], $found[1]['classes']);
        $this->assertSame(['JFactory', 'JPlugin', 'JText'], $found[2]['classes']);
    }

    /**
     * QA r2: `use JPlugin;` / `use \JFactory;` import the global names themselves, so they still crash on Joomla 6.
     */
    public function testPlainUseOfGlobalLegacyNameIsStillFlagged()
    {
        $this->plugin('gantry5', 'plainuse', <<<'PHP'
<?php
use JPlugin;
class plgGantry5Plainuse extends JPlugin {}
PHP
        );
        $this->plugin('gantry5', 'fqcnuse', <<<'PHP'
<?php
use \JFactory;
class plgGantry5Fqcnuse
{
    public function run() { return JFactory::getApplication(); }
}
PHP
        );
        $this->plugin('gantry5', 'functionuse', <<<'PHP'
<?php
use function Vendor\JPlugin;
class plgGantry5Functionuse extends JPlugin {}
PHP
        );

        $found = $this->guard()->find([$this->row(61, 'gantry5', 'plainuse'), $this->row(62, 'gantry5', 'fqcnuse'), $this->row(63, 'gantry5', 'functionuse')]);

        $this->assertSame([61, 62, 63], array_column($found, 'extension_id'));
        $this->assertSame(['JPlugin'], $found[0]['classes']);
        $this->assertSame(['JFactory'], $found[1]['classes']);
        $this->assertSame(['JPlugin'], $found[2]['classes']);
    }

    /**
     * QA r3 F4: in a namespaced file `use JPlugin;` still imports the global name, so it must be flagged.
     */
    public function testNamespacedUseOfLegacyNameIsFlagged()
    {
        $cases = [
            71 => ["namespace X;\nuse JPlugin;\nclass A extends JPlugin {}", ['JPlugin']],
            72 => ["namespace X;\nuse JFactory;\nclass B { function run() { return JFactory::getApplication(); } }", ['JFactory']],
            73 => ["namespace X;\nuse jplugin;", ['JPlugin']],
            74 => ["namespace X;\nuse JPlugin;", ['JPlugin']],
            75 => ["namespace X;\nuse JPlugin as Base;\nclass C extends Base {}", ['JPlugin']],
        ];
        $rows = [];
        foreach ($cases as $id => $case) {
            $this->plugin('gantry5', "ns{$id}", "<?php\n" . $case[0] . "\n");
            $rows[] = $this->row($id, 'gantry5', "ns{$id}");
        }

        $found = $this->guard()->find($rows);

        $this->assertSame(array_keys($cases), array_column($found, 'extension_id'));
        foreach (array_values($cases) as $n => $case) {
            $this->assertSame($case[1], $found[$n]['classes'], 'case ' . array_keys($cases)[$n]);
        }
    }

    private function guard()
    {
        return new LegacyPluginGuard($this->dir);
    }

    private function row($id, $folder, $element)
    {
        return ['extension_id' => $id, 'folder' => $folder, 'element' => $element, 'enabled' => 1, 'name' => "plg_{$folder}_{$element}"];
    }

    private function plugin($folder, $element, $code)
    {
        @mkdir("{$this->dir}/{$folder}/{$element}", 0777, true);
        file_put_contents("{$this->dir}/{$folder}/{$element}/{$element}.php", $code);
    }

    private function legacyCode()
    {
        return <<<'PHP'
<?php
defined('_JEXEC') or die;

class plgSystemGantry5_Debugbar extends JPlugin
{
    public function onAfterInitialise()
    {
        $app = JFactory::getApplication();
        \JPluginHelper::importPlugin('gantry5');
    }
}
PHP;
    }
}
