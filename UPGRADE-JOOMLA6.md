# Gantry 5 on Joomla 6: leftover Gantry 5.4 plugins

## What the error looks like

After upgrading a site to Joomla 6, every page (often the administrator too) shows a 500 error, and the PHP error log or the debug page says:

```
Class "JPlugin" not found
```

The same can happen with other old Joomla 3 class names, such as `JPluginHelper` or `JFactory`.

## Why it happens

The Gantry 5.4 and older packages shipped Joomla plugins (`plugins/system/gantry5`, `plugins/quickicon/gantry5` and `plugins/gantry5/preset`) written with Joomla 3 class names such as `JPlugin`. Other Gantry-related plugins from that time, installed separately, may use the same names. Gantry 5.5 and newer use `CMSPlugin` instead, and the Hydrogen and Helium templates do not use these names at all.

Joomla 6 only provides the old names when the **Behaviour - Backward Compatibility 6** plugin is enabled with its class aliases option, which is off by default. A Gantry 5.4 plugin that is still installed and enabled therefore stops the site.

## What the Gantry 5 installer does

When the Gantry 5 package is installed or updated on Joomla, it checks the enabled Gantry plugins: every plugin in the `gantry5` group, and `system` and `quickicon` plugins whose name starts with `gantry5`. If one of them uses an old Joomla 3 class name, the installer:

- **disables** that plugin (it never deletes files or uninstalls anything),
- shows a warning naming the plugin, its folder and the class names it uses, and how to remove it.

Plugins that the update replaces with current versions are checked after they are replaced, so they are not affected. Leftovers are disabled even on Joomla 5, or while the backward compatibility plugin still provides the old names, because the next Joomla 6 upgrade or turning that plugin off would stop the site. Current Gantry plugins never use these names. On a site without leftovers, nothing changes. Running the update again does nothing more, because the plugin is already disabled.

## How to remove a leftover plugin

1. Go to **System > Manage > Extensions** and search for the plugin name from the warning.
2. Uninstall it. If Joomla cannot uninstall it, delete the folder named in the warning (for example `plugins/system/gantry5_example`).

If the site is already down and you cannot reach the administrator, you need to find the plugin folder first. With debug off (the Joomla default), the error page and the PHP error log do not name the file. Either:

- turn on error details: in `configuration.php` set `public $debug = true;` and `public $error_reporting = 'maximum';`, reload the page and note the plugin path in the error (for example `plugins/system/gantry5/gantry5.php`), then set both back; or
- check the folders the Gantry installer looks at: every folder in `plugins/gantry5/`, and the folders in `plugins/system/` and `plugins/quickicon/` whose names start with `gantry5`. Open the main PHP file in each and look for `extends JPlugin` or other `J...` class names such as `JFactory::`.

Rename that folder (for example `plugins/system/gantry5` to `plugins/system/gantry5.off`) using FTP or your host's file manager, then install the current Gantry 5 package. Once the site works again, uninstall the old plugin in **System > Manage > Extensions** if it is still listed, and delete the renamed `.off` folder.
