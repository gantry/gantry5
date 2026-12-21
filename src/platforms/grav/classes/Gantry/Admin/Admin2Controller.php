<?php

/**
 * @package   Gantry5
 * @author    Tiger12 http://tiger12.com
 * @originalCreator  RocketTheme (Gantry Framework)
 * @currentDeveloper  Tiger12, LLC
 * @copyright Copyright (C) 2007 - 2026 Tiger12, LLC
 * @license   MIT
 *
 * http://opensource.org/licenses/MIT
 */

namespace Gantry\Admin;

use Grav\Framework\Psr7\Response;
use Grav\Plugin\Api\Controllers\AbstractApiController;
use Grav\Plugin\Api\Exceptions\ForbiddenException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Grav 2.2+ Admin2 API bridge controller.
 *
 * Authenticates the Admin2 API user via grav-plugin-api and issues a
 * short-lived, single-use handoff token so the Admin2 Web Component page
 * can establish an authenticated same-origin Gantry 5 admin session even
 * when /api and /admin use separate session cookie names.
 */
class Admin2Controller extends AbstractApiController
{
    /** @var string[] */
    private const PERMISSIONS = [
        'admin.gantry',
        'admin.themes',
        'admin.super',
        'api.super',
        'api.gpm.write',
    ];

    /**
     * GET <api prefix>/gantry5/admin-boot
     *
     * @param ServerRequestInterface $request
     * @return ResponseInterface
     */
    public function boot(ServerRequestInterface $request): ResponseInterface
    {
        $this->requirePermission($request, 'api.access');
        $user = $this->getUser($request);

        if (!$this->userPassesAuthorize($user, self::PERMISSIONS, $request)) {
            throw new ForbiddenException('Insufficient permissions to access Gantry 5 administration.');
        }

        $bootToken = $this->issueBootToken((string) $user->username);

        $query = $request->getQueryParams();
        $rawPath = isset($query['path']) && is_string($query['path']) ? trim($query['path'], '/') : '';
        if ($rawPath !== '' && (!preg_match('#^[A-Za-z0-9/_.-]+$#', $rawPath) || strpos($rawPath, '..') !== false)) {
            $rawPath = '';
        }

        $theme = (string) $this->grav['config']->get('system.pages.theme', '');
        $defaultPath = ($theme && is_file("themes://{$theme}/gantry/theme.yaml"))
            ? 'configurations/default/layout'
            : 'themes';
        $subPath = $rawPath !== '' ? $rawPath : $defaultPath;

        $rootPath = rtrim((string) $this->grav['uri']->rootUrl(false), '/');
        $admin2Route = '/' . trim((string) $this->grav['config']->get('plugins.admin2.route', '/admin'), '/');
        $baseUrl = "{$rootPath}{$admin2Route}/gantry";

        $payload = [
            'baseUrl' => $baseUrl,
            'iframeUrl' => "{$baseUrl}/{$subPath}?gantry_boot={$bootToken}&gantry_embed=1",
        ];

        return new Response(
            200,
            [
                'Content-Type' => 'application/json; charset=utf-8',
                'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
            ],
            (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * Store a 60-second single-use boot token under cache://gantry5/admin2-boot.
     *
     * @param string $username
     * @return string
     */
    private function issueBootToken(string $username): string
    {
        $dir = $this->grav['locator']->findResource('cache://gantry5/admin2-boot', true, true);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        // Prune expired tokens.
        $now = time();
        foreach (glob($dir . '/*.json') ?: [] as $oldFile) {
            if (@filemtime($oldFile) < ($now - 120)) {
                @unlink($oldFile);
            }
        }

        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $file = $dir . '/' . $hash . '.json';
        $data = json_encode([
            'username' => $username,
            'expires' => $now + 60,
        ]);
        @file_put_contents($file, $data, LOCK_EX);
        @chmod($file, 0600);

        return $token;
    }
}
