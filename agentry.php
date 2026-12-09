<?php
/**
 * Plugin Name:       Agentry
 * Plugin URI:        https://github.com/HeyRenan/agentry
 * Description:       Serve clean Markdown (Accept: text/markdown, .md), /llms.txt, and Content-Signal headers to AI agents — zero dependencies, cache-tested.
 * Version:           1.2.0
 * Requires at least: 6.7
 * Requires PHP:      8.1
 * Author:            Renan Cordeiro
 * Author URI:        https://github.com/HeyRenan
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       agentry
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('AGENTRY_VERSION', '1.2.0');
define('AGENTRY_FILE', __FILE__);
define('AGENTRY_DIR', plugin_dir_path(__FILE__));
define('AGENTRY_URL', plugin_dir_url(__FILE__));
define('AGENTRY_OPTION', 'agentry_settings');
define('AGENTRY_CACHE_VERSION_OPTION', 'agentry_cache_version');

require_once AGENTRY_DIR . 'includes/Options.php';
require_once AGENTRY_DIR . 'includes/HtmlToMarkdown.php';
require_once AGENTRY_DIR . 'includes/DiscoveryHeaders.php';
require_once AGENTRY_DIR . 'includes/MarkdownEndpoint.php';
require_once AGENTRY_DIR . 'includes/LlmsTxt.php';
require_once AGENTRY_DIR . 'includes/PostMeta.php';
require_once AGENTRY_DIR . 'includes/SelfTest.php';
require_once AGENTRY_DIR . 'includes/AdminPage.php';

register_activation_hook(__FILE__, static function (): void {
    if (get_option(AGENTRY_OPTION, null) === null) {
        add_option(AGENTRY_OPTION, Agentry\Options::defaults(), '', true);
    }
    Agentry\Options::bumpCacheVersion();
});

(new Agentry\DiscoveryHeaders())->register();
(new Agentry\MarkdownEndpoint())->register();
(new Agentry\LlmsTxt())->register();
(new Agentry\PostMeta())->register();
(new Agentry\SelfTest())->register();
(new Agentry\AdminPage())->register();
