<?php

declare(strict_types=1);

namespace SiteToAgents;

if (!defined('ABSPATH')) {
    exit;
}

final class AdminPage
{
    private const PAGE_SLUG = 'site-to-agents';
    private const OPTION_GROUP = 'site_to_agents_settings_group';
    private const RESET_ACTION = 'site_to_agents_reset';
    private const PURGE_ACTION = 'site_to_agents_purge';

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addSettingsPage']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_action('admin_post_' . self::RESET_ACTION, [$this, 'handleReset']);
        add_action('admin_post_' . self::PURGE_ACTION, [$this, 'handlePurge']);
        add_filter('plugin_action_links_' . plugin_basename(SITE_TO_AGENTS_FILE), [$this, 'addActionLink']);
    }

    /**
     * @param array<int, string> $links
     * @return array<int, string>
     */
    public function addActionLink(array $links): array
    {
        $url = admin_url('options-general.php?page=' . self::PAGE_SLUG);
        $settingsLink = sprintf(
            '<a href="%s">%s</a>',
            esc_url($url),
            esc_html__('Settings', 'site-to-agents')
        );

        array_unshift($links, $settingsLink);

        return $links;
    }

    public function addSettingsPage(): void
    {
        add_options_page(
            __('Site to Agents', 'site-to-agents'),
            __('Site to Agents', 'site-to-agents'),
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'renderPage']
        );
    }

    public function registerSettings(): void
    {
        register_setting(
            self::OPTION_GROUP,
            SITE_TO_AGENTS_OPTION,
            [
                'type'              => 'array',
                'sanitize_callback' => [Options::class, 'sanitize'],
                'default'           => Options::defaults(),
            ]
        );
    }

    public function handleReset(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'site-to-agents'), '', ['response' => 403]);
        }

        check_admin_referer(self::RESET_ACTION);

        update_option(SITE_TO_AGENTS_OPTION, Options::defaults(), true);
        Options::bumpCacheVersion();

        wp_safe_redirect(add_query_arg('sta_notice', 'reset', admin_url('options-general.php?page=' . self::PAGE_SLUG)));
        exit;
    }

    public function handlePurge(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'site-to-agents'), '', ['response' => 403]);
        }

        check_admin_referer(self::PURGE_ACTION);

        Options::bumpCacheVersion();

        wp_safe_redirect(add_query_arg('sta_notice', 'purged', admin_url('options-general.php?page=' . self::PAGE_SLUG)));
        exit;
    }

    public function enqueueAssets(string $hook): void
    {
        if ($hook !== 'settings_page_' . self::PAGE_SLUG) {
            return;
        }

        wp_enqueue_style('site-to-agents-admin', SITE_TO_AGENTS_URL . 'assets/admin.css', [], SITE_TO_AGENTS_VERSION);
        wp_enqueue_script(
            'site-to-agents-admin',
            SITE_TO_AGENTS_URL . 'assets/admin.js',
            [],
            SITE_TO_AGENTS_VERSION,
            [
                'in_footer' => true,
                'strategy'  => 'defer',
            ]
        );
    }

    public function renderPage(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $options = Options::get();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after nonce-verified redirect.
        $notice = isset($_GET['sta_notice']) && is_string($_GET['sta_notice']) ? sanitize_key(wp_unslash($_GET['sta_notice'])) : '';
        $sample = $this->samplePreviewData($options);
        $homeUrl = home_url('/');
        $isActive = !empty($options['enabled']);
        ?>
        <div class="wrap sta-admin">
            <header class="sta-topbar">
                <div class="sta-topbar__brand">
                    <span class="sta-brand-icon" aria-hidden="true">
                        <svg viewBox="0 0 256 256" width="36" height="36" focusable="false">
                            <defs>
                                <clipPath id="staIconClip">
                                    <rect width="256" height="256" rx="54"/>
                                </clipPath>
                                <linearGradient id="staIconBg" x1="0" y1="0" x2="1" y2="1">
                                    <stop offset="0%" stop-color="#0b1220"/>
                                    <stop offset="100%" stop-color="#152238"/>
                                </linearGradient>
                                <linearGradient id="staIconAccent" x1="0" y1="0" x2="1" y2="1">
                                    <stop offset="0%" stop-color="#10b981"/>
                                    <stop offset="100%" stop-color="#6366f1"/>
                                </linearGradient>
                            </defs>
                            <g clip-path="url(#staIconClip)">
                                <rect width="256" height="256" fill="url(#staIconBg)"/>
                                <circle cx="194" cy="64" r="76" fill="#10b981" fill-opacity="0.14"/>
                            </g>
                            <rect x="46" y="42" width="124" height="162" rx="18" fill="#0f172a" stroke="#334155" stroke-width="6"/>
                            <g transform="translate(12, 0)">
                                <rect x="68" y="68" width="10" height="44" rx="5" fill="#10b981" transform="skewX(-10)"/>
                                <rect x="90" y="68" width="10" height="44" rx="5" fill="#10b981" transform="skewX(-10)"/>
                                <rect x="52" y="79" width="44" height="9" rx="4.5" fill="#34d399"/>
                                <rect x="50" y="95" width="44" height="9" rx="4.5" fill="#34d399"/>
                            </g>
                            <rect x="66" y="132" width="84" height="10" rx="5" fill="#94a3b8"/>
                            <rect x="66" y="152" width="66" height="10" rx="5" fill="#64748b"/>
                            <rect x="66" y="172" width="76" height="10" rx="5" fill="#475569"/>
                            <circle cx="186" cy="148" r="36" fill="#0b1220" stroke="url(#staIconAccent)" stroke-width="8"/>
                            <path d="M186 125l5.2 15.8L207 146l-15.8 5.2L186 167l-5.2-15.8L165 146l15.8-5.2L186 125z" fill="#34d399"/>
                        </svg>
                    </span>
                    <div>
                        <div class="sta-title-row">
                            <h1><?php esc_html_e('Site to Agents', 'site-to-agents'); ?></h1>
                            <span
                                id="sta_status_pill"
                                class="sta-status-pill <?php echo $isActive ? 'is-active' : 'is-paused'; ?>"
                                data-label-active="<?php esc_attr_e('Active', 'site-to-agents'); ?>"
                                data-label-paused="<?php esc_attr_e('Paused', 'site-to-agents'); ?>"
                            >
                                <?php echo $isActive ? esc_html__('Active', 'site-to-agents') : esc_html__('Paused', 'site-to-agents'); ?>
                            </span>
                        </div>
                        <p class="sta-subtitle"><?php esc_html_e('Serve clean Markdown and /llms.txt so ChatGPT, Claude, and Perplexity read your site accurately.', 'site-to-agents'); ?></p>
                    </div>
                </div>
                <div class="sta-topbar-links">
                    <button type="button" id="sta_topbar_check" class="sta-btn-secondary">
                        <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                        <?php esc_html_e('Check my site', 'site-to-agents'); ?>
                    </button>
                    <a class="sta-btn-secondary" href="<?php echo esc_url(rtrim($homeUrl, '/') . '/llms.txt'); ?>" target="_blank" rel="noopener noreferrer">
                        <?php esc_html_e('View AI Site Guide', 'site-to-agents'); ?> &#8599;
                    </a>
                </div>
            </header>
            <hr class="wp-header-end">

            <?php if ($notice === 'reset') : ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e('Settings restored to defaults.', 'site-to-agents'); ?></p>
                </div>
            <?php elseif ($notice === 'purged') : ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e('AI reading cache cleared.', 'site-to-agents'); ?></p>
                </div>
            <?php endif; ?>

            <div class="sta-grid">
                <div class="sta-controls">
                    <form id="site-to-agents-form" action="<?php echo esc_url(admin_url('options.php')); ?>" method="post">
                        <?php
                        settings_fields(self::OPTION_GROUP);
                        $this->renderReadingSection($options);
                        $this->renderAdvancedSection($options);
                        ?>

                        <div class="sta-actions">
                            <?php submit_button(__('Save changes', 'site-to-agents'), 'primary large', 'submit', false); ?>
                        </div>
                    </form>

                    <form id="site-to-agents-purge-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                        <input type="hidden" name="action" value="<?php echo esc_attr(self::PURGE_ACTION); ?>">
                        <?php wp_nonce_field(self::PURGE_ACTION); ?>
                    </form>

                    <form id="site-to-agents-reset-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                        <input type="hidden" name="action" value="<?php echo esc_attr(self::RESET_ACTION); ?>">
                        <?php wp_nonce_field(self::RESET_ACTION); ?>
                    </form>
                </div>

                <?php $this->renderPreviewColumn($sample, $homeUrl); ?>
            </div>
        </div>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     */
    private function renderReadingSection(array $options): void
    {
        $publicTypes = function_exists('get_post_types')
            ? get_post_types(['public' => true], 'objects')
            : [];
        $selectedTypes = is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'];
        ?>
        <section class="sta-card">
            <div class="sta-card__head">
                <h2><?php esc_html_e('Markdown & /llms.txt', 'site-to-agents'); ?></h2>
                <p class="sta-card__desc"><?php esc_html_e('Control which parts of your site are shared with AI assistants in a clean, distraction-free format.', 'site-to-agents'); ?></p>
            </div>

            <div class="sta-rows sta-field">
                <?php
                $this->renderFeatureRow(
                    'enabled',
                    __('Enable Site to Agents', 'site-to-agents'),
                    __('Turn on AI-ready Markdown pages, site guide, and Content-Signal headers.', 'site-to-agents'),
                    !empty($options['enabled']),
                    'sta_enabled'
                );
                $this->renderFeatureRow(
                    'markdown_enabled',
                    __('Clean reading mode for AI', 'site-to-agents'),
                    __('Serves a fast, text-first Markdown version without menus, ads, or layout clutter.', 'site-to-agents'),
                    !empty($options['markdown_enabled']),
                    'sta_markdown_enabled'
                );
                $this->renderFeatureRow(
                    'llms_txt_enabled',
                    __('Publish an AI Site Guide (/llms.txt)', 'site-to-agents'),
                    __('Creates a simple table of contents showing AI tools your most important pages.', 'site-to-agents'),
                    !empty($options['llms_txt_enabled']),
                    'sta_llms_txt_enabled'
                );
                $this->renderFeatureRow(
                    'respect_noindex',
                    __('Automatically hide private and noindex pages', 'site-to-agents'),
                    __('Respects drafts, password-protected content, and SEO noindex settings.', 'site-to-agents'),
                    !empty($options['respect_noindex']),
                    'sta_respect_noindex'
                );
                ?>
            </div>

            <div class="sta-field">
                <label class="sta-label" for="sta_llms_intro"><?php esc_html_e('Short description of your site', 'site-to-agents'); ?></label>
                <textarea
                    id="sta_llms_intro"
                    class="sta-textarea"
                    name="<?php echo esc_attr(SITE_TO_AGENTS_OPTION . '[llms_intro]'); ?>"
                    rows="2"
                    maxlength="500"
                    placeholder="<?php echo esc_attr((string) get_bloginfo('description') ?: __('Explain in 1-2 sentences what your site or business does...', 'site-to-agents')); ?>"
                ><?php echo esc_textarea((string) ($options['llms_intro'] ?? '')); ?></textarea>
                <p class="sta-hint"><?php esc_html_e('Shown at the top of your AI Site Guide. Leave blank to use your WordPress tagline.', 'site-to-agents'); ?></p>
            </div>

            <fieldset class="sta-field sta-fieldset">
                <legend class="sta-label"><?php esc_html_e('Content types to share', 'site-to-agents'); ?></legend>
                <div class="sta-pills">
                    <?php
                    if ($publicTypes === []) {
                        $publicTypes = [
                            'post' => (object) ['label' => __('Posts', 'site-to-agents')],
                            'page' => (object) ['label' => __('Pages', 'site-to-agents')],
                        ];
                    }
                    foreach ($publicTypes as $slug => $typeObj) :
                        if ($slug === 'attachment') {
                            continue;
                        }
                        $label = is_object($typeObj) && isset($typeObj->label) ? (string) $typeObj->label : ucfirst((string) $slug);
                        ?>
                        <label class="sta-pill">
                            <input
                                type="checkbox"
                                name="<?php echo esc_attr(SITE_TO_AGENTS_OPTION . '[post_types][]'); ?>"
                                value="<?php echo esc_attr((string) $slug); ?>"
                                <?php checked(in_array((string) $slug, $selectedTypes, true)); ?>
                            >
                            <span><?php echo esc_html($label); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        </section>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     */
    private function renderAdvancedSection(array $options): void
    {
        ?>
        <details class="sta-card sta-advanced-card">
            <summary class="sta-advanced-card__summary">
                <span class="sta-advanced-card__title">
                    <span class="dashicons dashicons-admin-tools" aria-hidden="true"></span>
                    <span><?php esc_html_e('Advanced & developer settings', 'site-to-agents'); ?></span>
                </span>
                <span class="sta-advanced-card__hint"><?php esc_html_e('Content-Signal permissions, headers, caching, and JSON backup', 'site-to-agents'); ?></span>
            </summary>

            <div class="sta-advanced-card__body">
                <div class="sta-advanced-group">
                    <h3 class="sta-advanced-group__title"><?php esc_html_e('AI permissions (Content-Signal)', 'site-to-agents'); ?></h3>
                    <div class="sta-toggles sta-field">
                        <?php
                        $this->renderToggle('content_signal_enabled', __('Emit Content-Signal HTTP header', 'site-to-agents'), !empty($options['content_signal_enabled']), 'sta_content_signal_enabled');
                        ?>
                    </div>
                    <div class="sta-rows">
                        <?php
                        $this->renderSignalSwitch(
                            'signal_search',
                            __('Appear in AI search results', 'site-to-agents'),
                            __('Let AI search engines index your pages and send visitors back to your site.', 'site-to-agents'),
                            (string) ($options['signal_search'] ?? 'yes') === 'yes'
                        );
                        $this->renderSignalSwitch(
                            'signal_ai_input',
                            __('Quote in real-time AI answers', 'site-to-agents'),
                            __('Allow assistants like ChatGPT, Claude, and Perplexity to cite your pages when answering users.', 'site-to-agents'),
                            (string) ($options['signal_ai_input'] ?? 'yes') === 'yes'
                        );
                        $this->renderSignalSwitch(
                            'signal_ai_train',
                            __('Train future AI models', 'site-to-agents'),
                            __('Allow AI companies to use your text when training new models.', 'site-to-agents'),
                            (string) ($options['signal_ai_train'] ?? 'no') === 'yes'
                        );
                        ?>
                    </div>
                </div>

                <div class="sta-advanced-group">
                    <h3 class="sta-advanced-group__title"><?php esc_html_e('Markdown & headers', 'site-to-agents'); ?></h3>
                    <div class="sta-toggles">
                        <?php
                        $this->renderToggle('negotiation_enabled', __('Respond to Accept: text/markdown on canonical URLs (Cloudflare-style)', 'site-to-agents'), !empty($options['negotiation_enabled']), 'sta_negotiation_enabled');
                        $this->renderToggle('suffix_enabled', __('Enable .md and ?format=md URL fallbacks', 'site-to-agents'), !empty($options['suffix_enabled']), 'sta_suffix_enabled');
                        $this->renderToggle('include_frontmatter', __('Include YAML frontmatter metadata block', 'site-to-agents'), !empty($options['include_frontmatter']), 'sta_include_frontmatter');
                        $this->renderToggle('strip_hidden', __('Strip CSS-hidden and aria-hidden elements (anti-injection)', 'site-to-agents'), !empty($options['strip_hidden']), 'sta_strip_hidden');
                        $this->renderToggle('include_comments', __('Include approved comments (marked as untrusted UGC)', 'site-to-agents'), !empty($options['include_comments']), 'sta_include_comments');
                        $this->renderToggle('llms_full_enabled', __('Serve full corpus at /llms-full.txt', 'site-to-agents'), !empty($options['llms_full_enabled']), 'sta_llms_full_enabled');
                        $this->renderToggle('discovery_headers', __('Emit RFC 8288 Link headers and <link rel="alternate" type="text/markdown">', 'site-to-agents'), !empty($options['discovery_headers']), 'sta_discovery_headers');
                        ?>
                    </div>
                </div>

                <div class="sta-advanced-group">
                    <h3 class="sta-advanced-group__title"><?php esc_html_e('Cache & backup', 'site-to-agents'); ?></h3>
                    <div class="sta-two-col sta-field">
                        <div>
                            <label class="sta-label" for="sta_llms_max_items"><?php esc_html_e('Max entries in /llms.txt', 'site-to-agents'); ?></label>
                            <input
                                type="number"
                                id="sta_llms_max_items"
                                class="sta-input sta-input--short"
                                name="<?php echo esc_attr(SITE_TO_AGENTS_OPTION . '[llms_max_items]'); ?>"
                                value="<?php echo esc_attr((string) ($options['llms_max_items'] ?? 50)); ?>"
                                min="5"
                                max="200"
                                step="1"
                            >
                        </div>
                        <div>
                            <label class="sta-label" for="sta_cache_ttl"><?php esc_html_e('Cache TTL (seconds)', 'site-to-agents'); ?></label>
                            <input
                                type="number"
                                id="sta_cache_ttl"
                                class="sta-input sta-input--short"
                                name="<?php echo esc_attr(SITE_TO_AGENTS_OPTION . '[cache_ttl]'); ?>"
                                value="<?php echo esc_attr((string) ($options['cache_ttl'] ?? 3600)); ?>"
                                min="0"
                                max="86400"
                                step="60"
                            >
                            <p class="sta-hint"><?php esc_html_e('0 disables transient caching. Auto-purges on save.', 'site-to-agents'); ?></p>
                        </div>
                    </div>

                    <div
                        class="sta-transfer"
                        data-transfer
                        data-version="<?php echo esc_attr(SITE_TO_AGENTS_VERSION); ?>"
                        data-msg-exported="<?php esc_attr_e('Settings exported to JSON.', 'site-to-agents'); ?>"
                        data-msg-imported="<?php esc_attr_e('Settings loaded into preview. Click "Save changes" to apply.', 'site-to-agents'); ?>"
                        data-msg-invalid="<?php esc_attr_e('Invalid Site to Agents JSON file.', 'site-to-agents'); ?>"
                    >
                        <div class="sta-transfer__buttons">
                            <button type="button" class="sta-btn-secondary" data-export-json>
                                <?php esc_html_e('Export JSON', 'site-to-agents'); ?>
                            </button>
                            <button type="button" class="sta-btn-secondary" data-import-json>
                                <?php esc_html_e('Import JSON', 'site-to-agents'); ?>
                            </button>
                            <button type="submit" form="site-to-agents-purge-form" class="sta-btn-secondary">
                                <?php esc_html_e('Clear AI cache', 'site-to-agents'); ?>
                            </button>
                            <button
                                type="submit"
                                form="site-to-agents-reset-form"
                                class="sta-btn-danger"
                                data-confirm-reset="<?php esc_attr_e('Restore all Site to Agents settings to defaults?', 'site-to-agents'); ?>"
                            >
                                <?php esc_html_e('Reset to defaults', 'site-to-agents'); ?>
                            </button>
                            <input type="file" accept="application/json,.json" data-import-file hidden>
                        </div>
                        <p class="sta-transfer__status" data-transfer-status hidden></p>
                    </div>
                </div>
            </div>
        </details>
        <?php
    }

    /**
     * @param array{full: string, no_frontmatter: string, outline: string, outline_no_fm: string, url: string, llms_sample: string} $sample
     */
    private function renderPreviewColumn(array $sample, string $homeUrl): void
    {
        ?>
        <aside class="sta-preview-col">
            <div class="sta-card sta-preview-card">
                <div class="sta-preview-head">
                    <strong><?php esc_html_e('Site Health & Previews', 'site-to-agents'); ?></strong>
                    <a class="sta-sample-link" href="<?php echo esc_url($sample['url']); ?>" target="_blank" rel="noopener noreferrer">
                        <?php esc_html_e('Sample .md', 'site-to-agents'); ?> &#8599;
                    </a>
                </div>

                <div class="sta-tabs sta-tabs--3" role="tablist" aria-label="<?php esc_attr_e('Preview views', 'site-to-agents'); ?>">
                    <button type="button" id="sta-tab-selftest" class="sta-tab" role="tab" data-tab="selftest" aria-controls="sta-panel-selftest" aria-selected="true">
                        <?php esc_html_e('Health Check', 'site-to-agents'); ?>
                    </button>
                    <button type="button" id="sta-tab-markdown" class="sta-tab" role="tab" data-tab="markdown" aria-controls="sta-panel-markdown" aria-selected="false">
                        <?php esc_html_e('AI View', 'site-to-agents'); ?>
                    </button>
                    <button type="button" id="sta-tab-llms" class="sta-tab" role="tab" data-tab="llms" aria-controls="sta-panel-llms" aria-selected="false">
                        <?php esc_html_e('Site Guide', 'site-to-agents'); ?>
                    </button>
                </div>

                <div
                    id="sta_preview_root"
                    class="sta-preview-body"
                    data-home-url="<?php echo esc_url($homeUrl); ?>"
                    data-site-name="<?php echo esc_attr((string) get_bloginfo('name') ?: 'WordPress Site'); ?>"
                    data-site-desc="<?php echo esc_attr((string) get_bloginfo('description')); ?>"
                    data-md-full="<?php echo esc_attr($sample['full']); ?>"
                    data-md-nofm="<?php echo esc_attr($sample['no_frontmatter']); ?>"
                    data-md-outline="<?php echo esc_attr($sample['outline']); ?>"
                    data-md-outline-nofm="<?php echo esc_attr($sample['outline_no_fm']); ?>"
                    data-llms-entries="<?php echo esc_attr($sample['llms_sample']); ?>"
                    data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                    data-ajax-action="<?php echo esc_attr(SelfTest::AJAX_ACTION); ?>"
                    data-ajax-nonce="<?php echo esc_attr(wp_create_nonce(SelfTest::NONCE_ACTION)); ?>"
                    data-msg-running="<?php esc_attr_e('Checking your live site as an AI assistant...', 'site-to-agents'); ?>"
                    data-msg-ready="<?php esc_attr_e('Ready for AI agents', 'site-to-agents'); ?>"
                    data-msg-needs-attention="<?php esc_attr_e('Needs attention', 'site-to-agents'); ?>"
                    data-label-on="<?php esc_attr_e('Allowed', 'site-to-agents'); ?>"
                    data-label-off="<?php esc_attr_e('Blocked', 'site-to-agents'); ?>"
                    data-label-enabled="<?php esc_attr_e('Enabled', 'site-to-agents'); ?>"
                    data-label-disabled="<?php esc_attr_e('Off', 'site-to-agents'); ?>"
                    data-label-copy="<?php esc_attr_e('Copy', 'site-to-agents'); ?>"
                    data-label-copied="<?php esc_attr_e('Copied!', 'site-to-agents'); ?>"
                >
                    <div id="sta-panel-selftest" class="sta-tab-panel" role="tabpanel" aria-labelledby="sta-tab-selftest" data-panel="selftest">
                        <div class="sta-summary-box" id="sta_policy_summary">
                            <div class="sta-summary-box__title"><?php esc_html_e('Current AI summary', 'site-to-agents'); ?></div>
                            <ul class="sta-summary-list">
                                <li data-summary-item="reading">
                                    <span class="sta-dot" aria-hidden="true"></span>
                                    <span><?php esc_html_e('Clean reading mode:', 'site-to-agents'); ?></span>
                                    <strong data-summary-value></strong>
                                </li>
                                <li data-summary-item="guide">
                                    <span class="sta-dot" aria-hidden="true"></span>
                                    <span><?php esc_html_e('AI Site Guide (/llms.txt):', 'site-to-agents'); ?></span>
                                    <strong data-summary-value></strong>
                                </li>
                                <li data-summary-item="search">
                                    <span class="sta-dot" aria-hidden="true"></span>
                                    <span><?php esc_html_e('AI search & live answers:', 'site-to-agents'); ?></span>
                                    <strong data-summary-value></strong>
                                </li>
                                <li data-summary-item="training">
                                    <span class="sta-dot" aria-hidden="true"></span>
                                    <span><?php esc_html_e('AI model training:', 'site-to-agents'); ?></span>
                                    <strong data-summary-value></strong>
                                </li>
                            </ul>
                        </div>

                        <div class="sta-selftest-head">
                            <p class="sta-hint"><?php esc_html_e('Tests your real site the way an AI assistant sees it and warns if a cache plugin is blocking it.', 'site-to-agents'); ?></p>
                            <button type="button" id="sta_run_selftest" class="button button-primary">
                                <?php esc_html_e('Check my site now', 'site-to-agents'); ?>
                            </button>
                        </div>
                        <div id="sta_selftest_results" class="sta-selftest-results">
                            <p class="sta-selftest-empty"><?php esc_html_e('Click "Check my site now" to run a live check on your pages, guide, and cache.', 'site-to-agents'); ?></p>
                        </div>
                    </div>

                    <div id="sta-panel-markdown" class="sta-tab-panel" role="tabpanel" aria-labelledby="sta-tab-markdown" data-panel="markdown" hidden>
                        <div class="sta-preview-toolbar">
                            <span id="sta_md_tokens" class="sta-meta-pill"></span>
                            <div class="sta-toolbar-actions">
                                <label class="sta-inline-check">
                                    <input type="checkbox" id="sta_preview_outline_toggle">
                                    <span><?php esc_html_e('Show quick outline only', 'site-to-agents'); ?></span>
                                </label>
                                <button type="button" class="sta-copy-btn" data-copy-target="sta_preview_md_code"><?php esc_html_e('Copy', 'site-to-agents'); ?></button>
                            </div>
                        </div>
                        <pre id="sta_preview_md_code" class="sta-code-view"></pre>
                    </div>

                    <div id="sta-panel-llms" class="sta-tab-panel" role="tabpanel" aria-labelledby="sta-tab-llms" data-panel="llms" hidden>
                        <div class="sta-preview-toolbar">
                            <span id="sta_llms_status" class="sta-meta-pill"></span>
                            <button type="button" class="sta-copy-btn" data-copy-target="sta_preview_llms_code"><?php esc_html_e('Copy', 'site-to-agents'); ?></button>
                        </div>
                        <pre id="sta_preview_llms_code" class="sta-code-view"></pre>
                    </div>
                </div>
            </div>
        </aside>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     * @return array{full: string, no_frontmatter: string, outline: string, outline_no_fm: string, url: string, llms_sample: string}
     */
    private function samplePreviewData(array $options): array
    {
        $homeUrl = home_url('/');
        $sampleUrl = rtrim($homeUrl, '/') . '/index.md';
        $full = '';
        $noFm = '';
        $llmsSample = '';

        if (function_exists('get_posts')) {
            $posts = get_posts([
                'post_type'      => is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'],
                'post_status'    => 'publish',
                'posts_per_page' => 5,
                'has_password'   => false,
                'no_found_rows'  => true,
            ]);

            if (is_array($posts) && $posts !== []) {
                $first = $posts[0];
                if ($first instanceof \WP_Post) {
                    $permalink = get_permalink($first);
                    if (is_string($permalink) && $permalink !== '') {
                        $sampleUrl = MarkdownEndpoint::markdownUrlFor($permalink);
                    }
                    $optsFm = array_merge($options, ['include_frontmatter' => true]);
                    $optsNoFm = array_merge($options, ['include_frontmatter' => false]);
                    $full = MarkdownEndpoint::renderPostMarkdown($first, $optsFm);
                    $noFm = MarkdownEndpoint::renderPostMarkdown($first, $optsNoFm);
                }

                $entryLines = [];
                foreach ($posts as $post) {
                    if (!$post instanceof \WP_Post) {
                        continue;
                    }
                    $pUrl = get_permalink($post);
                    if (!is_string($pUrl) || $pUrl === '') {
                        continue;
                    }
                    $pTitle = html_entity_decode(wp_strip_all_tags((string) get_the_title($post)), ENT_QUOTES, 'UTF-8');
                    $entryLines[] = sprintf('- [%s](%s)', $pTitle !== '' ? $pTitle : $pUrl, MarkdownEndpoint::markdownUrlFor($pUrl));
                }
                $llmsSample = implode("\n", $entryLines);
            }
        }

        if ($full === '') {
            $sampleHtml = '<h2>Overview</h2><p>This site serves clean Markdown to AI agents with <strong>low token overhead</strong>.</p><h2>Endpoints</h2><ul><li>Accept: text/markdown</li><li>/llms.txt index</li></ul>';
            $meta = [
                'title'       => 'Sample Page',
                'url'         => rtrim($homeUrl, '/') . '/sample-page/',
                'type'        => 'page',
                'description' => 'Sample Markdown representation.',
            ];
            $body = "# Sample Page\n\n" . HtmlToMarkdown::convert($sampleHtml, ['base_url' => $homeUrl]) . "\n";
            $full = HtmlToMarkdown::buildFrontmatter($meta) . $body;
            $noFm = $body;
        }

        if ($llmsSample === '') {
            $llmsSample = '- [Sample Page](' . rtrim($homeUrl, '/') . '/sample-page.md): Sample Markdown representation.';
        }

        return [
            'full'           => $full,
            'no_frontmatter' => $noFm,
            'outline'        => HtmlToMarkdown::extractOutline($full),
            'outline_no_fm'  => HtmlToMarkdown::extractOutline($noFm),
            'url'            => $sampleUrl,
            'llms_sample'    => $llmsSample,
        ];
    }

    private function renderFeatureRow(
        string $key,
        string $title,
        string $description,
        bool $checked,
        string $id
    ): void {
        $name = SITE_TO_AGENTS_OPTION . '[' . $key . ']';
        ?>
        <label class="sta-feature-row" for="<?php echo esc_attr($id); ?>">
            <span class="sta-feature-row__text">
                <strong><?php echo esc_html($title); ?></strong>
                <span><?php echo esc_html($description); ?></span>
            </span>
            <span class="sta-switch-control">
                <input type="hidden" name="<?php echo esc_attr($name); ?>" value="0">
                <input
                    type="checkbox"
                    id="<?php echo esc_attr($id); ?>"
                    name="<?php echo esc_attr($name); ?>"
                    value="1"
                    <?php checked($checked); ?>
                >
                <span class="sta-switch__track" aria-hidden="true"></span>
            </span>
        </label>
        <?php
    }

    private function renderSignalSwitch(
        string $key,
        string $title,
        string $description,
        bool $checked
    ): void {
        $name = SITE_TO_AGENTS_OPTION . '[' . $key . ']';
        $id = 'sta_' . $key;
        ?>
        <label class="sta-feature-row" for="<?php echo esc_attr($id); ?>">
            <span class="sta-feature-row__text">
                <strong><?php echo esc_html($title); ?></strong>
                <span><?php echo esc_html($description); ?></span>
            </span>
            <span class="sta-switch-control">
                <input type="hidden" name="<?php echo esc_attr($name); ?>" value="no">
                <input
                    type="checkbox"
                    id="<?php echo esc_attr($id); ?>"
                    name="<?php echo esc_attr($name); ?>"
                    value="yes"
                    data-signal-switch="<?php echo esc_attr($key); ?>"
                    <?php checked($checked); ?>
                >
                <span class="sta-switch__track" aria-hidden="true"></span>
            </span>
        </label>
        <?php
    }

    private function renderToggle(string $key, string $label, bool $checked, ?string $id = null): void
    {
        $name = SITE_TO_AGENTS_OPTION . '[' . $key . ']';
        ?>
        <label class="sta-switch">
            <input type="hidden" name="<?php echo esc_attr($name); ?>" value="0">
            <input
                type="checkbox"
                <?php if ($id !== null) : ?>
                    id="<?php echo esc_attr($id); ?>"
                <?php endif; ?>
                name="<?php echo esc_attr($name); ?>"
                value="1"
                <?php checked($checked); ?>
            >
            <span class="sta-switch__track" aria-hidden="true"></span>
            <span><?php echo esc_html($label); ?></span>
        </label>
        <?php
    }
}
