<?php
/**
 * Module: GlobalPostShipping
 *
 * @requires    Zen Cart 2.1.0 or later, PHP 8.0+ with cURL and OpenSSL
 * @author      Marcopolo
 * @copyright   2026
 * @license     GNU General Public License (GPL) - https://www.zen-cart.com/license/2_0.txt
 * @version     1.0.0
 * @updated     12-29-2026
 * @github      https://github.com/CcMarc/GlobalPostShipping
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    /** The admin pages: name, file and whether the Tools menu shows them. */
    private const PAGES = [
        'globalpostConsole' => ['BOX_GLOBALPOST_CONSOLE', 'FILENAME_GLOBALPOST_CONSOLE', 'Y'],
        'globalpostCodes' => ['BOX_GLOBALPOST_CODES', 'FILENAME_GLOBALPOST_CODES', 'N'],
        'globalpostCountries' => ['BOX_GLOBALPOST_COUNTRIES', 'FILENAME_GLOBALPOST_COUNTRIES', 'N'],
        'globalpostLabels' => ['BOX_GLOBALPOST_LABELS', 'FILENAME_GLOBALPOST_LABELS', 'N'],
        'globalpostForms' => ['BOX_GLOBALPOST_FORMS', 'FILENAME_GLOBALPOST_FORMS', 'N'],
    ];
    private const TABLES = ['accounts', 'codes', 'countries', 'disabled', 'forms', 'labels', 'log', 'orders'];

    protected function executeInstall()
    {
        return $this->installOrUpgrade();
    }

    // Optional, because Zen Cart 2.0.x calls this without it.
    protected function executeUpgrade($oldVersion = null)
    {
        return $this->installOrUpgrade();
    }

    protected function installOrUpgrade(): bool
    {
        if (!$this->isStoreReady() || !$this->createTables()) {
            return false;
        }
        $this->addMissingSettings();
        foreach (self::PAGES as $key => [$name, $file, $shown]) {
            // A page that is there stays where the store owner has put it.
            if (!zen_page_key_exists($key)) {
                zen_register_admin_page($key, $name, $file, '', 'tools', $shown);
            }
        }
        return true;
    }

    protected function isStoreReady(): bool
    {
        $version = PROJECT_VERSION_MAJOR . '.' . preg_replace('/[^0-9.].*$/', '', (string)PROJECT_VERSION_MINOR);
        $missing = [];
        if (version_compare($version, '2.1.0', '<')) {
            $missing[] = GLOBALPOST_INSTALL_ZEN_CART;
        }
        foreach (['curl' => 'cURL', 'openssl' => 'OpenSSL'] as $extension => $name) {
            if (!extension_loaded($extension)) {
                $missing[] = sprintf(GLOBALPOST_INSTALL_EXTENSION, $name);
            }
        }
        if ($missing === []) {
            return true;
        }
        $this->errorContainer->addError(0, sprintf(GLOBALPOST_INSTALL_NEEDS, implode(', ', $missing)), true);
        return false;
    }

    protected function executeUninstall()
    {
        zen_deregister_admin_pages(array_keys(self::PAGES));
        // Zen Cart keeps the access that admin profiles have to a removed page.
        $this->executeInstallerSql("DELETE FROM " . TABLE_ADMIN_PAGES_TO_PROFILES . " WHERE page_key IN ('" . implode("', '", array_keys(self::PAGES)) . "')");
        $this->executeInstallerSql("DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_key LIKE 'MODULE\_SHIPPING\_GLOBALPOST\_%'");

        $installed = $this->dbConn->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'MODULE_SHIPPING_INSTALLED' LIMIT 1");
        if (!$installed->EOF) {
            $modules = array_diff(explode(';', $installed->fields['configuration_value']), ['globalpost.php']);
            $this->executeInstallerSql("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '" . zen_db_input(implode(';', $modules)) . "' WHERE configuration_key = 'MODULE_SHIPPING_INSTALLED'");
        }

        // The HS codes stay for another install, because they can be a lot of work. So does the list of labels that were paid for.
        foreach (array_diff(self::TABLES, ['codes', 'labels']) as $table) {
            $this->executeInstallerSql("DROP TABLE IF EXISTS " . DB_PREFIX . "globalpost_" . $table);
        }
        return true;
    }

    /** False when the database refuses one. Zen Cart then shows why, and the plugin stays uninstalled. */
    protected function createTables(): bool
    {
        $columns = [
            'accounts' => "account VARCHAR(8) NOT NULL,
                client_id VARCHAR(190) NOT NULL DEFAULT '',
                client_secret TEXT,
                return_address VARCHAR(255) NOT NULL DEFAULT '',
                access_token TEXT,
                access_until INT UNSIGNED NOT NULL DEFAULT 0,
                refresh_token TEXT,
                connected_at DATETIME NOT NULL DEFAULT '0001-01-01 00:00:00',
                connected_by VARCHAR(64) NOT NULL DEFAULT '',
                store_host VARCHAR(190) NOT NULL DEFAULT '',
                account_name VARCHAR(190) NOT NULL DEFAULT '',
                account_details TEXT,
                sender TEXT,
                signin_state VARCHAR(64) NOT NULL DEFAULT '',
                signin_until INT UNSIGNED NOT NULL DEFAULT 0,
                signin_address VARCHAR(255) NOT NULL DEFAULT '',
                signin_back VARCHAR(255) NOT NULL DEFAULT '',
                signin_by VARCHAR(64) NOT NULL DEFAULT '',
                ended_reason VARCHAR(255) NOT NULL DEFAULT '',
                pause_until INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (account)",
            'codes' => "code_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                products_id INT UNSIGNED NOT NULL DEFAULT 0,
                categories_id INT UNSIGNED NOT NULL DEFAULT 0,
                options_id INT UNSIGNED NOT NULL DEFAULT 0,
                options_values_id INT UNSIGNED NOT NULL DEFAULT 0,
                hs_code VARCHAR(20) NOT NULL DEFAULT '',
                origin CHAR(2) NOT NULL DEFAULT '',
                description VARCHAR(50) NOT NULL DEFAULT '',
                PRIMARY KEY (code_id),
                UNIQUE KEY idx_globalpost_for (products_id, categories_id, options_id, options_values_id)",
            // What Stamps.com answered for a country.
            'countries' => "account VARCHAR(8) NOT NULL,
                country CHAR(2) NOT NULL,
                duties TINYINT UNSIGNED NOT NULL DEFAULT 0,
                refused TINYINT UNSIGNED NOT NULL DEFAULT 0,
                seen TINYINT UNSIGNED NOT NULL DEFAULT 0,
                date_asked DATETIME NOT NULL,
                date_added DATETIME NOT NULL,
                PRIMARY KEY (account, country)",
            // The countries that the store owner switched off.
            'disabled' => "country CHAR(2) NOT NULL,
                PRIMARY KEY (country)",
            // The SCAN forms of the last 30 days. 'sender' only when it is another one than on the labels.
            'forms' => "form_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                account VARCHAR(8) NOT NULL DEFAULT '',
                state VARCHAR(8) NOT NULL DEFAULT '',
                date_added DATETIME NOT NULL,
                made_by VARCHAR(64) NOT NULL DEFAULT '',
                ship_date DATE NOT NULL DEFAULT '0001-01-01',
                sender TEXT,
                packages INT UNSIGNED NOT NULL DEFAULT 0,
                stamps_id VARCHAR(64) NOT NULL DEFAULT '',
                request_key CHAR(36) NOT NULL DEFAULT '',
                request TEXT,
                documents MEDIUMTEXT,
                PRIMARY KEY (form_id),
                UNIQUE KEY idx_globalpost_request (request_key)",
            // 'state' is asked, made or void. 'request' is kept only until Stamps.com has answered.
            'labels' => "label_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                orders_id INT UNSIGNED NOT NULL DEFAULT 0,
                box SMALLINT UNSIGNED NOT NULL DEFAULT 1,
                account VARCHAR(8) NOT NULL DEFAULT '',
                state VARCHAR(8) NOT NULL DEFAULT '',
                date_added DATETIME NOT NULL,
                made_by VARCHAR(64) NOT NULL DEFAULT '',
                ship_date DATE NOT NULL DEFAULT '0001-01-01',
                country CHAR(2) NOT NULL DEFAULT '',
                service VARCHAR(12) NOT NULL DEFAULT '',
                stamps_id VARCHAR(64) NOT NULL DEFAULT '',
                tracking VARCHAR(64) NOT NULL DEFAULT '',
                weight DECIMAL(10,2) NOT NULL DEFAULT 0,
                size VARCHAR(40) NOT NULL DEFAULT '',
                goods_value DECIMAL(12,2) NOT NULL DEFAULT 0,
                cost DECIMAL(12,2) NOT NULL DEFAULT 0,
                duties DECIMAL(12,2) NOT NULL DEFAULT 0,
                request_key CHAR(36) NOT NULL DEFAULT '',
                request MEDIUMTEXT,
                voided_at DATETIME NOT NULL DEFAULT '0001-01-01 00:00:00',
                voided_by VARCHAR(64) NOT NULL DEFAULT '',
                PRIMARY KEY (label_id),
                UNIQUE KEY idx_globalpost_request (request_key),
                KEY idx_globalpost_order (orders_id),
                KEY idx_globalpost_made (date_added)",
            'log' => "log_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                date_added DATETIME NOT NULL,
                account VARCHAR(8) NOT NULL DEFAULT '',
                country CHAR(2) NOT NULL DEFAULT '',
                boxes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                weight DECIMAL(10,2) NOT NULL DEFAULT 0,
                goods_value DECIMAL(12,2) NOT NULL DEFAULT 0,
                service VARCHAR(12) NOT NULL DEFAULT '',
                cost DECIMAL(12,2) NOT NULL DEFAULT 0,
                duties DECIMAL(12,2) NOT NULL DEFAULT 0,
                message VARCHAR(255) NOT NULL DEFAULT '',
                ms INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (log_id),
                KEY idx_globalpost_added (date_added)",
            // The service and the boxes that an order's price at checkout was for. The weight of the goods tells whether the order was changed since.
            'orders' => "orders_id INT UNSIGNED NOT NULL,
                service VARCHAR(12) NOT NULL DEFAULT '',
                goods_weight DECIMAL(12,4) NOT NULL DEFAULT 0,
                boxes TEXT,
                PRIMARY KEY (orders_id)",
        ];
        foreach (self::TABLES as $table) {
            if (!$this->executeInstallerSql("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "globalpost_" . $table . " (" . $columns[$table] . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci")) {
                return false;
            }
        }
        return true;
    }

    /** Settings that a new version brings, when the shipping module is in use. */
    protected function addMissingSettings(): void
    {
        $inUse = $this->dbConn->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'MODULE_SHIPPING_GLOBALPOST_STATUS' LIMIT 1");
        if ($inUse->EOF || class_exists('globalpost', false)) {
            return;
        }
        require_once dirname(__DIR__) . '/catalog/includes/modules/shipping/globalpost.php';
        globalpost::addMissingSettings();
    }
}
