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

/** The name of a shipping module: the plugin's as in Plugin Manager, otherwise the module's own title. */
function globalpost_module_name(string $code): string
{
    global $installedPlugins, $languageLoader;
    foreach ($installedPlugins as $plugin) {
        if (is_file(DIR_FS_CATALOG . 'zc_plugins/' . $plugin['unique_key'] . '/' . $plugin['version'] . '/catalog/includes/modules/shipping/' . $code . '.php')) {
            return (string)$plugin['name'];
        }
    }
    $title = 'MODULE_SHIPPING_' . strtoupper($code) . '_TEXT_TITLE';
    if (!defined($title)) {
        $languageLoader->loadModuleLanguageFile($code . '.php', 'shipping');
    }
    return defined($title) ? trim(strip_tags((string)constant($title))) : $code;
}

/** @return string[] the other shipping modules that are installed, by their codes */
function globalpost_other_modules(): array
{
    $installed = array_map(static fn(string $file): string => basename($file, '.php'), explode(';', defined('MODULE_SHIPPING_INSTALLED') ? MODULE_SHIPPING_INSTALLED : ''));
    return array_diff(preg_grep('/^\w+$/', $installed), ['globalpost']);
}

/**
 * The setting "Show instead of": a tick box for each other shipping module that is installed now. One that is not
 * keeps its tick for when it is. Without a key, the names of the ticked ones.
 */
function zen_cfg_globalpost_modules(string $value, string $key = ''): string
{
    $modules = globalpost_other_modules();
    $ticked = preg_grep('/^\w+$/', array_map('trim', explode(',', $value)));
    if ($key === '') {
        return zen_output_string_protected(implode(', ', array_map('globalpost_module_name', array_intersect($modules, $ticked)))) ?: '--none--';
    }
    $name = 'configuration[' . $key . '][]';
    $boxes = '';
    foreach ($modules as $code) {
        $boxes .= '<div class="checkbox"><label>' . zen_draw_checkbox_field($name, $code, in_array($code, $ticked, true))
            . zen_output_string_protected(globalpost_module_name($code)) . ' <small class="text-muted">' . $code . '</small></label></div>';
    }
    foreach (array_diff($ticked, $modules) as $code) {
        $boxes .= zen_draw_hidden_field($name, $code);
    }
    return $boxes . zen_draw_hidden_field($name, '--none--');
}

/** The setting "Other HS codes": the way to the page that holds them. */
function zen_cfg_globalpost_codes($value = '', string $key = ''): string
{
    global $db;
    $codes = (int)$db->Execute("SELECT COUNT(*) AS total FROM " . TABLE_GLOBALPOST_CODES)->fields['total'];
    return globalpost_settings_link(FILENAME_GLOBALPOST_CODES, $codes > 0 ? sprintf(GLOBALPOST_CODES_SOME, number_format($codes)) : GLOBALPOST_CODES_NONE, $key);
}

/** The setting "Countries": the way to the page where each can be disabled. */
function zen_cfg_globalpost_countries($value = '', string $key = ''): string
{
    global $db;
    $disabled = (int)$db->Execute("SELECT COUNT(*) AS total FROM " . TABLE_GLOBALPOST_DISABLED)->fields['total'];
    return globalpost_settings_link(FILENAME_GLOBALPOST_COUNTRIES, $disabled > 0 ? sprintf(GLOBALPOST_COUNTRIES_SOME, number_format($disabled)) : GLOBALPOST_COUNTRIES_ALL, $key);
}

/** With a key, it stands in the form of the settings. That one stays open. */
function globalpost_settings_link(string $page, string $text, string $key): string
{
    return '<a class="btn btn-default btn-sm" href="' . zen_href_link($page) . '"' . ($key !== '' ? ' target="_blank"' : '') . '>' . $text . '</a>';
}
