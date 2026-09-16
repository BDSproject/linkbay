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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * LinkBay main module class.
 *
 * Connects PrestaShop to eBay: imports active listings and keeps stock
 * synchronized in both directions through a cron endpoint.
 */
class LinkBay extends Module
{
    public function __construct()
    {
        $this->name = 'linkbay';
        $this->tab = 'market_place';
        $this->version = '1.3.2';
        $this->author = 'Beassisted';
        $this->module_key = '10fdd795678ef47cb875831442286a9d';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = [
            'min' => '1.7.8.0',
            'max' => '9.99.99',
        ];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('LinkBay', [], 'Modules.Linkbay.Admin');
        $this->description = $this->trans(
            'Connects PrestaShop to eBay: import active listings and synchronize stock bidirectionally.',
            [],
            'Modules.Linkbay.Admin'
        );
        $this->confirmUninstall = $this->trans(
            'Are you sure you want to uninstall this module? All LinkBay tables and settings will be removed.',
            [],
            'Modules.Linkbay.Admin'
        );

        $this->registerAutoloader();
    }

    /**
     * Installs the module and its dependencies.
     */
    public function install(): bool
    {
        if (!parent::install()) {
            return false;
        }

        return (new LinkBay\Install\Installer($this))->install();
    }

    /**
     * Uninstalls the module and removes all its data.
     */
    public function uninstall(): bool
    {
        $removed = (new LinkBay\Install\Installer($this))->uninstall();

        return $removed && parent::uninstall();
    }

    /**
     * Upgrades the module from a previous version.
     *
     * 1.2.3 realigns every install on the current shared eBay keyset and
     * RuName (the pair registered in the eBay developer portal), disables
     * demo mode and drops the tokens issued to any previous keyset, so the
     * merchant only has to click "Connect to eBay" once to reconnect.
     *
     * @param string $version the previously installed version
     */
    public function upgrade($version)
    {
        if ($version && version_compare((string) $version, '1.2.3', '<')) {
            $defaults = LinkBay\Config\Config::DEFAULTS;

            Configuration::updateValue(LinkBay\Config\Config::DEMO_MODE, '0');
            Configuration::updateValue(LinkBay\Config\Config::CLIENT_ID, (string) $defaults[LinkBay\Config\Config::CLIENT_ID]);
            Configuration::updateValue(LinkBay\Config\Config::CLIENT_SECRET, (string) $defaults[LinkBay\Config\Config::CLIENT_SECRET]);
            Configuration::updateValue(LinkBay\Config\Config::REDIRECT_URI, (string) $defaults[LinkBay\Config\Config::REDIRECT_URI]);

            Configuration::deleteByName(LinkBay\Config\Config::ACCESS_TOKEN);
            Configuration::deleteByName(LinkBay\Config\Config::REFRESH_TOKEN);
            Configuration::deleteByName(LinkBay\Config\Config::TOKEN_EXPIRES_AT);
            Configuration::deleteByName(LinkBay\Config\Config::WEBHOOK_AUTH_REVOCATION_SUB);
            Configuration::deleteByName(LinkBay\Config\Config::WEBHOOK_ACCOUNT_DELETION_SUB);
            Configuration::deleteByName(LinkBay\Config\Config::WEBHOOK_ORDER_SUB);
        }

        return true;
    }

    /**
     * Redirects the legacy configuration entry point to the dedicated controller.
     */
    public function getContent(): void
    {
        Tools::redirectAdmin($this->context->link->getAdminLink('AdminLinkBay'));
    }

    /**
     * Injects the module assets into the back office header.
     *
     * @param array<string, mixed> $params
     *
     * @return string
     */
    public function hookDisplayBackOfficeHeader($params)
    {
        return (new LinkBay\Hook\HookHandler($this, $this->context))->displayBackOfficeHeader($params);
    }

    /**
     * Reacts to product updates (potential immediate stock push to eBay).
     *
     * @param array<string, mixed> $params
     */
    public function hookActionObjectProductUpdateAfter($params): void
    {
        (new LinkBay\Hook\HookHandler($this, $this->context))->onProductUpdate($params);
    }

    /**
     * Reacts to product deletion (clean up mapping rows).
     *
     * @param array<string, mixed> $params
     */
    public function hookActionObjectProductDeleteAfter($params): void
    {
        (new LinkBay\Hook\HookHandler($this, $this->context))->onProductDelete($params);
    }

    /**
     * Reacts to combination updates (stock changes on combinations).
     *
     * @param array<string, mixed> $params
     */
    public function hookActionObjectCombinationUpdateAfter($params): void
    {
        (new LinkBay\Hook\HookHandler($this, $this->context))->onCombinationUpdate($params);
    }

    /**
     * Lazy cron: triggers the automatic sync on page views, so the client has
     * no cron job to configure.
     *
     * @param array<string, mixed> $params
     */
    public function hookActionDispatcher($params): void
    {
        (new LinkBay\Hook\HookHandler($this, $this->context))->onActionDispatcher($params);
    }

    /**
     * Registers a PSR-4 autoloader for the "LinkBay" namespace.
     *
     * Prefers the Composer generated autoloader when present and falls back to a
     * lightweight file-based loader so the module works without running Composer.
     */
    private function registerAutoloader(): void
    {
        $composerAutoloader = __DIR__ . '/vendor/autoload.php';

        if (file_exists($composerAutoloader)) {
            require_once $composerAutoloader;

            return;
        }

        spl_autoload_register(static function (string $class): void {
            $prefix = 'LinkBay\\';

            if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
                return;
            }

            $relative = substr($class, strlen($prefix));
            $file = __DIR__ . '/src/' . str_replace('\\', '/', $relative) . '.php';

            if (is_file($file)) {
                require_once $file;
            }
        });
    }
}
