<?php
/**
 * Plugin Name:       Site to Agents
 * Plugin URI:        https://github.com/HeyRenan/site-to-agents
 * Description:       Serve clean Markdown (Accept: text/markdown, .md), /llms.txt, and Content-Signal headers to AI agents — zero dependencies, cache-tested.
 * Version:           1.1.0
 * Requires at least: 6.7
 * Requires PHP:      8.1
 * Author:            Renan Cordeiro
 * Author URI:        https://github.com/HeyRenan
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       site-to-agents
 * Domain Path:       /languages
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('SITE_TO_AGENTS_VERSION', '1.1.0');
define('SITE_TO_AGENTS_FILE', __FILE__);
define('SITE_TO_AGENTS_DIR', plugin_dir_path(__FILE__));
define('SITE_TO_AGENTS_URL', plugin_dir_url(__FILE__));
define('SITE_TO_AGENTS_OPTION', 'site_to_agents_settings');
define('SITE_TO_AGENTS_CACHE_VERSION_OPTION', 'site_to_agents_cache_version');

require_once SITE_TO_AGENTS_DIR . 'includes/Options.php';
require_once SITE_TO_AGENTS_DIR . 'includes/HtmlToMarkdown.php';
require_once SITE_TO_AGENTS_DIR . 'includes/DiscoveryHeaders.php';
require_once SITE_TO_AGENTS_DIR . 'includes/MarkdownEndpoint.php';
require_once SITE_TO_AGENTS_DIR . 'includes/LlmsTxt.php';
require_once SITE_TO_AGENTS_DIR . 'includes/PostMeta.php';
require_once SITE_TO_AGENTS_DIR . 'includes/SelfTest.php';
require_once SITE_TO_AGENTS_DIR . 'includes/AdminPage.php';

register_activation_hook(__FILE__, static function (): void {
    if (get_option(SITE_TO_AGENTS_OPTION, null) === null) {
        add_option(SITE_TO_AGENTS_OPTION, SiteToAgents\Options::defaults(), '', true);
    }
    SiteToAgents\Options::bumpCacheVersion();
});

add_action('init', static function (): void {
    if (is_textdomain_loaded('site-to-agents')) {
        return;
    }

    $locale = sanitize_file_name(determine_locale());
    if (defined('WP_LANG_DIR')) {
        $langDir = WP_LANG_DIR . '/plugins/site-to-agents-' . $locale;
        if (is_readable($langDir . '.l10n.php') || is_readable($langDir . '.mo')) {
            return;
        }
    }

    $l10nFile = SITE_TO_AGENTS_DIR . 'languages/site-to-agents-' . $locale . '.l10n.php';
    if (is_readable($l10nFile)) {
        load_textdomain('site-to-agents', $l10nFile, $locale);
    }
});

(new SiteToAgents\DiscoveryHeaders())->register();
(new SiteToAgents\MarkdownEndpoint())->register();
(new SiteToAgents\LlmsTxt())->register();
(new SiteToAgents\PostMeta())->register();
(new SiteToAgents\SelfTest())->register();
(new SiteToAgents\AdminPage())->register();
