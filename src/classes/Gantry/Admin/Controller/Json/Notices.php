<?php

/**
 * @package   Gantry5
 * @author    Tiger12 http://tiger12.com
 * @copyright Copyright (C) 2007 - 2026 Tiger12, LLC
 * @license   GNU/GPLv2 and later
 *
 * http://www.gnu.org/licenses/gpl-2.0.html
 */

namespace Gantry\Admin\Controller\Json;

use Gantry\Admin\BetaNotice;
use Gantry\Component\Admin\JsonController;
use Gantry\Component\Response\JsonResponse;

/**
 * Stores per-user dismissal of the Gantry 6 beta notice.
 *
 * The router checks the platform CSRF token/nonce before this runs.
 */
class Notices extends JsonController
{
    /**
     * POST notices
     *
     * @return JsonResponse
     */
    public function store()
    {
        if (!BetaNotice::isAdmin()) {
            return new JsonResponse(['success' => false, 'message' => 'Forbidden'], 403);
        }

        $saved = false;
        try {
            $saved = BetaNotice::dismiss();
        } catch (\Throwable $e) {
            $saved = false;
        }

        return new JsonResponse(['success' => $saved, 'id' => BetaNotice::noticeId()], $saved ? 200 : 500);
    }
}
