<?php

/**
 * @package   Gantry 5 Theme
 * @author    Tiger12 http://tiger12.com
 * @originalCreator  RocketTheme (Gantry Framework) 
 * @currentDeveloper  Tiger12, LLC 
 * @copyright Copyright (C) 2007 - 2022 RocketTheme, LLC; modifications Copyright (C) 2025 - 2026 Tiger12, LLC
 * @copyright Copyright (C) 2005 - 2015 Open Source Matters, Inc. All rights reserved.
 * @license   GNU/GPLv2 and later
 *
 * http://www.gnu.org/licenses/gpl-2.0.html
 */

defined('_JEXEC') or die;

// gantry:site-override custom/html
// A site keeps its own copy of this file in custom/html/modules.php (same path under the template's custom/ folder).
// Helium updates never touch custom/, so the site's file keeps working after an update; this one hands over to it.
if (is_file(dirname(__DIR__) . '/custom/html/modules.php')) {
	include_once dirname(__DIR__) . '/custom/html/modules.php';
	return;
}

// Declared conditionally, so PHP does not bind it at compile time and it cannot clash with a site's own
// modChrome_gantry.
if (!function_exists('modChrome_gantry'))
{
	/**
	 * Gantry Specific Module Chrome for Joomla 3
	 *
	 * @param object $module
	 * @param object $params
	 * @param array $attribs
	 */
	function modChrome_gantry($module, &$params, &$attribs)
	{
		$moduleTag      = $params->get('module_tag', 'div');
		$headerTag      = htmlspecialchars($params->get('header_tag', 'h3'), ENT_COMPAT|ENT_SUBSTITUTE, 'UTF-8');
		$bootstrapSize  = (int) $params->get('bootstrap_size', 0);
		$moduleClass    = $bootstrapSize != 0 ? ' span' . $bootstrapSize : '';

		// Temporarily store header class in variable
		$headerClass    = $params->get('header_class', 'g-title');
		$headerClass    = ($headerClass) ? ' class="' . htmlspecialchars($headerClass, ENT_COMPAT|ENT_SUBSTITUTE, 'UTF-8') . '"' : '';

		if (!empty ($module->content)) : ?>
			<<?php echo $moduleTag; ?> class="moduletable <?php echo htmlspecialchars($params->get('moduleclass_sfx', ''), ENT_COMPAT|ENT_SUBSTITUTE, 'UTF-8') . $moduleClass; ?>">
				<?php if ((bool) $module->showtitle) : ?>
					<<?php echo $headerTag . $headerClass . '>' . $module->title; ?></<?php echo $headerTag; ?>>
				<?php endif; ?>
				<?php echo $module->content; ?>
			</<?php echo $moduleTag; ?>>
		<?php endif;
	}
}
