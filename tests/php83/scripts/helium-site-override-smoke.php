<?php
/**
 * Standalone smoke test for Helium's site overrides in custom/html (no CMS needed).
 *
 * Helium ships html/modules.php, html/layouts/chromes/gantry.php and html/layouts/joomla/system/message.php.
 * A Helium update replaces those, so a site keeps its own versions in custom/html/<same path>, which updates never
 * touch, and Helium's files hand over to them. Each case runs in its own PHP process (functions persist).
 *
 * Usage: php tests/php83/scripts/helium-site-override-smoke.php
 */
$repo = dirname(__DIR__, 3);

if (($argv[1] ?? '') === 'case') {
    [, , $tpl, $case] = $argv;
    define('_JEXEC', 1);
    define('JPATH_ROOT', dirname($tpl, 2) . '/joomla-root');
    $out = [];
    // Joomla 4/5 ModuleHelper: include_once html/modules.php, then call modChrome_<style>.
    include_once "$tpl/html/modules.php";
    $params = new class { public function get($k, $d = null) { return $d; } };
    $module = (object) ['content' => 'BODY', 'showtitle' => 1, 'title' => 'T', 'id' => 1];
    $attribs = [];
    ob_start(); modChrome_gantry($module, $params, $attribs); $out['modules'] = trim(ob_get_clean());
    // LayoutHelper: include the layout file with $displayData in scope.
    $render = function ($file, $displayData) { ob_start(); include $file; return trim(ob_get_clean()); };
    $out['message'] = $render("$tpl/html/layouts/joomla/system/message.php", ['msgList' => []]);
    $out['chrome_empty'] = $render("$tpl/html/layouts/chromes/gantry.php",
        ['module' => (object) ['content' => ''], 'params' => $params, 'attribs' => []]);
    echo json_encode($out);
    exit(0);
}

$fail = 0;
$check = function ($ok, $what) use (&$fail) { echo ($ok ? '[ok] ' : '[FAIL] ') . $what . "\n"; $fail += $ok ? 0 : 1; };
$base = sys_get_temp_dir() . '/g5helium-override-' . getmypid();
$tpl = "$base/templates/g5_helium";
$copy = function ($src, $dst) use (&$copy) {
    if (is_dir($src)) { @mkdir($dst, 0777, true); foreach (scandir($src) as $n) { if ($n[0] !== '.') { $copy("$src/$n", "$dst/$n"); } } }
    else { copy($src, $dst); }
};
$copy("$repo/themes/helium/joomla/html", "$tpl/html");
@mkdir("$base/joomla-root/layouts/joomla/system", 0777, true);
file_put_contents("$base/joomla-root/layouts/joomla/system/message.php", "<?php echo 'CORE-MESSAGE';");
$run = function () use ($tpl) {
    $json = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' case ' . escapeshellarg($tpl) . ' x 2>&1');
    $out = json_decode((string) $json, true);
    return is_array($out) ? $out : ['error' => $json];
};

// 1. No site overrides: Helium's own behaviour.
$out = $run();
$check(isset($out['modules']) && strpos($out['modules'], 'moduletable') !== false && strpos($out['modules'], 'BODY') !== false,
    "Helium chrome without site overrides: " . json_encode($out['modules'] ?? $out));
$check(($out['message'] ?? '') === 'CORE-MESSAGE', "Helium message layout uses Joomla's core layout");
$check(($out['chrome_empty'] ?? null) === '', "Helium layout chrome skips empty modules");

// 2. Site overrides in custom/html (one defines modChrome_gantry itself: must not clash with Helium's).
@mkdir("$tpl/custom/html/layouts/chromes", 0777, true);
@mkdir("$tpl/custom/html/layouts/joomla/system", 0777, true);
file_put_contents("$tpl/custom/html/modules.php",
    "<?php defined('_JEXEC') or die; function modChrome_gantry(\$m, &\$p, &\$a) { echo 'SITE-CHROME:' . \$m->content; }");
file_put_contents("$tpl/custom/html/layouts/chromes/gantry.php",
    "<?php defined('_JEXEC') or die; echo 'SITE-LAYOUT-CHROME:' . (\$displayData['module']->content === '' ? 'empty' : 'x');");
file_put_contents("$tpl/custom/html/layouts/joomla/system/message.php",
    "<?php defined('_JEXEC') or die; echo 'SITE-MESSAGE:' . count(\$displayData['msgList']);");
$out = $run();
$check(($out['modules'] ?? '') === 'SITE-CHROME:BODY', "site modules.php used, no redeclare fatal: " . json_encode($out));
$check(($out['message'] ?? '') === 'SITE-MESSAGE:0', "site message layout used with \$displayData");
$check(($out['chrome_empty'] ?? '') === 'SITE-LAYOUT-CHROME:empty', "site layout chrome used with \$displayData");

// 3. The marker the Tiger12 kit and other tools look for is in every shipped file.
foreach (['modules.php', 'layouts/chromes/gantry.php', 'layouts/joomla/system/message.php'] as $rel) {
    $check(strpos(file_get_contents("$repo/themes/helium/joomla/html/$rel"), 'gantry:site-override custom/html') !== false,
        "marker in html/$rel");
}

$rm = function ($p) use (&$rm) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $n) { if ($n !== '.' && $n !== '..') { $rm("$p/$n"); } } rmdir($p); } else { @unlink($p); } };
$rm($base);
echo $fail ? "FAILED: $fail\n" : "all Helium site-override checks passed\n";
exit($fail ? 1 : 0);
