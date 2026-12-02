<?php
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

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

namespace Gantry\Admin\Controller\Html;

use Gantry\Component\Admin\HtmlController;
use Gantry\Component\Filesystem\Folder;
use Gantry\Framework\Importer;
use RocketTheme\Toolbox\ResourceLocator\UniformResourceLocator;
use Symfony\Component\Yaml\Yaml;

/**
 * Class Import
 * @package Gantry\Admin\Controller\Html
 */
class Import extends HtmlController
{
    protected $httpVerbs = [
        'GET' => [
            '/'                 => 'index',
        ],
        'POST' => [
            '/'                 => 'import',
        ]
    ];

    /**
     * @return string
     */
    public function index()
    {
        if (!$this->authorize('filesystem.manage')) {
            throw new \RuntimeException('Forbidden', 403);
        }

        return $this->render('@gantry-admin/pages/import/import.html.twig', $this->params);
    }

    /**
     * @return string
     */
    public function import()
    {
        if (!$this->authorize('filesystem.manage')) {
            throw new \RuntimeException('Forbidden', 403);
        }

        if (function_exists('check_admin_referer')) {
            \check_admin_referer('gantry5-layout-manager');
        }

        if (!isset($_FILES['file']) || !is_array($_FILES['file']) || !isset($_FILES['file']['error']) || is_array($_FILES['file']['error'])) {
            throw new \RuntimeException('No file sent', 400);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The Gantry admin router already requires the matching nonce.
        $upload = $_FILES['file'];

        switch ($upload['error']) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_NO_FILE:
                throw new \RuntimeException('No file sent', 400);
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                throw new \RuntimeException('Exceeded filesize limit.', 400);
            default:
                throw new \RuntimeException('Unkown errors', 400);
        }

        if (empty($upload['tmp_name']) || !is_string($upload['tmp_name'])) {
            throw new \RuntimeException('No file sent', 400);
        }

        $filename = $upload['tmp_name'];

        if (!is_uploaded_file($filename)) {
            throw new \RuntimeException('No file sent', 400);
        }

        $zip = new \ZipArchive;
        if ($zip->open($filename) !== true || !($export = Yaml::parse($zip->getFromName('export.yaml'))) || !isset($export['gantry'])) {
            throw new \RuntimeException('Uploaded file is not Gantry 5 export file', 400);
        }

        // security hardening: reject unsafe zip entry names
        for ($i = 0, $n = $zip->numFiles; $i < $n; $i++) {
            $entry = $zip->getNameIndex($i);
            if ($entry === false) {
                $zip->close();
                throw new \RuntimeException('Invalid export file.', 400);
            }
            if (strpos($entry, "\0") !== false
                || isset($entry[0]) && ($entry[0] === '/' || $entry[0] === '\\')
                || preg_match('/^[a-z]:/i', $entry)
            ) {
                $zip->close();
                throw new \RuntimeException('Invalid export file.', 400);
            }
            $normalised = str_replace('\\', '/', $entry);
            $segments = explode('/', $normalised);
            foreach ($segments as $segment) {
                if ($segment === '..') {
                    $zip->close();
                    throw new \RuntimeException('Invalid export file.', 400);
                }
            }
        }

        /** @var UniformResourceLocator $locator */
        $locator = $this->container['locator'];

        $folder = $locator->findResource('gantry-cache://import', true, true);
        if (is_dir($folder)) Folder::delete($folder);
        $zip->extractTo($folder);
        $zip->close();

        $importer = new Importer($folder);
        $importer->all();

        if (is_dir($folder)) Folder::delete($folder);

        $this->params['success'] = true;

        return $this->render('@gantry-admin/pages/import/import.html.twig', $this->params);
    }
}
