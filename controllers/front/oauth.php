<?php
/**
 * Copyright since 2024 Beassisted
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/afl-3.0.php
 *
 * @author    Beassisted
 * @copyright Copyright (c) 2024-present Beassisted
 * @license   https://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */

declare(strict_types=1);

use LinkBay\Entity\LinkBayLog;
use LinkBay\Repository\LinkBayLogRepository;
use LinkBay\Service\EbayApiClient;
use LinkBay\Service\TokenStorage;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * eBay OAuth callback (token-less on purpose).
 *
 * The activation service sends the merchant's browser back here after eBay
 * authorizes the app. This URL carries no PrestaShop admin token, so the shared
 * redirect target registered in the eBay developer portal never expires: the
 * admin token changes on module reinstall, employee re-login or _COOKIE_KEY_
 * rotation. The shop then fetches the tokens from the activation service.
 *
 * URL: /index.php?fc=module&module=linkbay&controller=oauth
 */
class LinkBayOauthModuleFrontController extends ModuleFrontController
{
    public $display_header = false;
    public $display_footer = false;
    public $ssl = true;

    /**
     * Disables the canonical URL redirect for this endpoint.
     *
     * This callback is transient and token-less: eBay (through the activation
     * service) reaches it with one-time "handoff" and "state" query parameters.
     * When the requested URL differs from its canonical form (www vs non-www,
     * http vs https, language prefix), PrestaShop's canonical redirect sends
     * the browser to the canonical URL WITHOUT those parameters, which breaks
     * the connection with "Missing OAuth parameters".
     *
     * @param string $canonical_url
     */
    protected function canonicalRedirection($canonical_url = '')
    {
    }

    public function postProcess(): void
    {
        try {
            $this->processOauthCallback();
        } catch (Throwable $e) {
            // Never leave the merchant on a blank 500: the connection tokens
            // may already be stored, so surface the exact problem instead.
            $this->logError('oauth', 'Unhandled error: ' . $e->getMessage());
            $this->output(false, 'LinkBay: ' . $e->getMessage());
        }
    }

    /**
     * Handles the OAuth callback returned by the activation service.
     */
    private function processOauthCallback(): void
    {
        $handoff = Tools::getValue('handoff');
        $state = Tools::getValue('state');

        if (!is_string($handoff) || $handoff === '' || !is_string($state) || $state === '') {
            $this->logError('oauth', 'Missing OAuth parameters. Request URI: ' . (string) ($_SERVER['REQUEST_URI'] ?? '-'));
            $this->output(false, $this->trans('Missing OAuth parameters.', [], 'Modules.Linkbay.Admin'));

            return;
        }

        if (!EbayApiClient::validateOauthState($state)) {
            $this->output(false, $this->trans('Invalid OAuth state. Please try connecting again.', [], 'Modules.Linkbay.Admin'));

            return;
        }

        $client = new EbayApiClient(new TokenStorage());

        try {
            // The authorization code was already exchanged by the activation
            // service; the shop only collects the tokens here, server-to-server.
            $tokens = $client->fetchTokensFromActivationService($handoff);
            $client->storeTokens($tokens);
            $this->redirectToAdmin();
        } catch (Throwable $e) {
            // A handoff code is single-use. When the callback is hit twice
            // (page reload, duplicate request), the first fetch succeeds and
            // the second one fails, even though the shop is already
            // connected. In that case, redirect instead of showing an error.
            if ($client->isAuthenticated()) {
                $this->redirectToAdmin();
            }

            $this->logError('oauth', $e->getMessage());
            $this->output(false, $e->getMessage());
        }
    }

    /**
     * Persists an OAuth failure into the module log table.
     *
     * Logging must never break the callback itself, so every failure is
     * swallowed after being reported to the PHP error log.
     */
    private function logError(string $action, string $message): void
    {
        @error_log('LinkBay oauth error: ' . $action . ' - ' . $message);

        try {
            $log = new LinkBayLog();
            $log->setAction($action)
                ->setStatus(LinkBayLog::STATUS_ERROR)
                ->setMessage($message)
                ->setEbayItemId('')
                ->setIdProduct(0);

            (new LinkBayLogRepository())->add($log);
        } catch (Throwable $e) {
        }
    }

    /**
     * Renders a minimal result page and stops execution (no Smarty template,
     * same approach as the cron front controller).
     */
    private function output(bool $success, string $message): void
    {
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="robots" content="noindex,nofollow"><title>LinkBay - eBay</title></head><body>';

        $style = $success ? 'font-family:sans-serif' : 'font-family:sans-serif;color:#c00';
        echo '<p style="' . $style . '">' . htmlspecialchars($message, ENT_QUOTES) . '</p>';
        echo '</body></html>';
        exit;
    }

    /**
     * Returns to the LinkBay back office page with a valid admin token.
     *
     * The admin session cookie ("psAdmin") holds the employee id; it is shared
     * with the front office because both cookies live on the same domain/path.
     *
     * The whole step is defensive: the connection is already stored at this
     * point, so any failure here (missing cookie, routing problem, PS version
     * quirk) falls back to the plain success page instead of a 500.
     */
    private function redirectToAdmin(): void
    {
        try {
            $adminCookie = new Cookie('psAdmin');
            $idEmployee = (int) ($adminCookie->id_employee ?? 0);
            $employee = new Employee($idEmployee);

            if ($idEmployee > 0 && Validate::isLoadedObject($employee)) {
                $this->context->employee = $employee;
                Tools::redirectAdmin($this->context->link->getAdminLink('AdminLinkBay'));
            }
        } catch (Throwable $e) {
            $this->logError('oauth', 'Admin redirect failed: ' . $e->getMessage());
        }

        $this->output(true, $this->trans('eBay account connected successfully.', [], 'Modules.Linkbay.Admin'));
    }
}
