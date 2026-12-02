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
    private const PREVIEW_AJAX_ACTION = 'site_to_agents_preview_post';
    private const PREVIEW_NONCE_ACTION = 'sta_preview_post';

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addSettingsPage']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_action('admin_post_' . self::RESET_ACTION, [$this, 'handleReset']);
        add_action('admin_post_' . self::PURGE_ACTION, [$this, 'handlePurge']);
        add_action('wp_ajax_' . self::PREVIEW_AJAX_ACTION, [$this, 'handlePreviewPostAjax']);
        add_filter('plugin_action_links_' . plugin_basename(SITE_TO_AGENTS_FILE), [$this, 'addActionLink']);
    }

    public function handlePreviewPostAjax(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'site-to-agents')], 403);
        }

        check_ajax_referer(self::PREVIEW_NONCE_ACTION, 'nonce');

        $postId = isset($_POST['post_id']) ? absint(wp_unslash($_POST['post_id'])) : 0;
        $post = $postId > 0 && function_exists('get_post') ? get_post($postId) : null;
        if (!$post instanceof \WP_Post || $post->post_status !== 'publish' || $post->post_password !== '') {
            wp_send_json_error(['message' => __('Invalid post selected.', 'site-to-agents')], 400);
        }

        $options = Options::get();
        $payload = self::buildPostPreviewPayload($post, $options);
        if ($payload['full'] === '') {
            wp_send_json_error(['message' => __('Invalid post selected.', 'site-to-agents')], 400);
        }

        wp_send_json_success($payload);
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
        ?>
        <div class="wrap sta-admin">
            <div class="sta-topbar">
                <div>
                    <h1><?php esc_html_e('Site to Agents', 'site-to-agents'); ?></h1>
                    <p class="sta-subtitle"><?php esc_html_e('Serve clean Markdown and /llms.txt for AI crawlers and agents.', 'site-to-agents'); ?></p>
                </div>
                <a class="sta-btn-secondary" href="<?php echo esc_url(rtrim($homeUrl, '/') . '/llms.txt'); ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e('Open /llms.txt', 'site-to-agents'); ?> &#8599;
                </a>
            </div>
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
                            <?php submit_button(__('Save changes', 'site-to-agents'), 'primary', 'submit', false); ?>
                            <button
                                type="submit"
                                form="site-to-agents-reset-form"
                                class="sta-btn-danger"
                                data-confirm-reset="<?php esc_attr_e('Restore all Site to Agents settings to defaults?', 'site-to-agents'); ?>"
                            >
                                <?php esc_html_e('Reset to defaults', 'site-to-agents'); ?>
                            </button>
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
            <h2><?php esc_html_e('Markdown & /llms.txt', 'site-to-agents'); ?></h2>

            <div class="sta-toggles sta-field">
                <?php
                $this->renderToggle('enabled', __('Enable Site to Agents', 'site-to-agents'), !empty($options['enabled']), 'sta_enabled');
                $this->renderToggle('markdown_enabled', __('Serve pages as Markdown', 'site-to-agents'), !empty($options['markdown_enabled']), 'sta_markdown_enabled');
                $this->renderToggle('llms_txt_enabled', __('Publish /llms.txt index', 'site-to-agents'), !empty($options['llms_txt_enabled']), 'sta_llms_txt_enabled');
                $this->renderToggle('respect_noindex', __('Skip private and noindex pages', 'site-to-agents'), !empty($options['respect_noindex']), 'sta_respect_noindex');
                ?>
            </div>

            <div class="sta-field">
                <label class="sta-label" for="sta_llms_intro"><?php esc_html_e('Site summary', 'site-to-agents'); ?></label>
                <textarea
                    id="sta_llms_intro"
                    class="sta-textarea"
                    name="<?php echo esc_attr(SITE_TO_AGENTS_OPTION . '[llms_intro]'); ?>"
                    rows="2"
                    maxlength="500"
                    placeholder="<?php echo esc_attr((string) get_bloginfo('description') ?: __('Explain in 1-2 sentences what your site or business does...', 'site-to-agents')); ?>"
                ><?php echo esc_textarea((string) ($options['llms_intro'] ?? '')); ?></textarea>
                <p class="sta-hint"><?php esc_html_e('Shown at the top of /llms.txt. Leave empty to use the site tagline.', 'site-to-agents'); ?></p>
            </div>

            <fieldset class="sta-field sta-fieldset">
                <legend class="sta-label"><?php esc_html_e('Post types', 'site-to-agents'); ?></legend>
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
        <details class="sta-card sta-details">
            <summary class="sta-details__summary">
                <span><?php esc_html_e('Advanced settings', 'site-to-agents'); ?></span>
                <span class="sta-details__chevron" aria-hidden="true"></span>
            </summary>

            <div class="sta-details__body">
                <div class="sta-details__group">
                    <h3><?php esc_html_e('Content-Signal', 'site-to-agents'); ?></h3>
                    <div class="sta-toggles">
                        <?php
                        $this->renderToggle('content_signal_enabled', __('Send Content-Signal HTTP header', 'site-to-agents'), !empty($options['content_signal_enabled']), 'sta_content_signal_enabled');
                        $this->renderSignalSwitch('signal_search', __('Allow AI search (search=yes)', 'site-to-agents'), (string) ($options['signal_search'] ?? 'yes') === 'yes');
                        $this->renderSignalSwitch('signal_ai_input', __('Allow live AI citations (ai-input=yes)', 'site-to-agents'), (string) ($options['signal_ai_input'] ?? 'yes') === 'yes');
                        $this->renderSignalSwitch('signal_ai_train', __('Allow model training (ai-train=yes)', 'site-to-agents'), (string) ($options['signal_ai_train'] ?? 'no') === 'yes');
                        ?>
                    </div>
                </div>

                <div class="sta-details__group">
                    <h3><?php esc_html_e('Endpoints & output', 'site-to-agents'); ?></h3>
                    <div class="sta-toggles">
                        <?php
                        $this->renderToggle('negotiation_enabled', __('Accept: text/markdown negotiation', 'site-to-agents'), !empty($options['negotiation_enabled']), 'sta_negotiation_enabled');
                        $this->renderToggle('suffix_enabled', __('URL fallbacks (.md and ?format=md)', 'site-to-agents'), !empty($options['suffix_enabled']), 'sta_suffix_enabled');
                        $this->renderToggle('include_frontmatter', __('Include YAML frontmatter', 'site-to-agents'), !empty($options['include_frontmatter']), 'sta_include_frontmatter');
                        $this->renderToggle('strip_hidden', __('Strip hidden elements (display:none, aria-hidden)', 'site-to-agents'), !empty($options['strip_hidden']), 'sta_strip_hidden');
                        $this->renderToggle('include_comments', __('Include approved comments (fenced UGC)', 'site-to-agents'), !empty($options['include_comments']), 'sta_include_comments');
                        $this->renderToggle('llms_full_enabled', __('Publish /llms-full.txt', 'site-to-agents'), !empty($options['llms_full_enabled']), 'sta_llms_full_enabled');
                        $this->renderToggle('discovery_headers', __('Discovery Link headers and alternate tag', 'site-to-agents'), !empty($options['discovery_headers']), 'sta_discovery_headers');
                        ?>
                    </div>
                </div>

                <div class="sta-details__group">
                    <h3><?php esc_html_e('Cache & backup', 'site-to-agents'); ?></h3>
                    <div class="sta-two-col sta-field">
                        <div>
                            <label class="sta-label" for="sta_llms_max_items"><?php esc_html_e('Max /llms.txt entries', 'site-to-agents'); ?></label>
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
                            <p class="sta-hint"><?php esc_html_e('0 disables caching.', 'site-to-agents'); ?></p>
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
                                <?php esc_html_e('Clear cache', 'site-to-agents'); ?>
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
     * @param array{full: string, no_frontmatter: string, outline: string, outline_no_fm: string, url: string, path: string, savings: int, items: array<int, array{id: int, title: string, path: string}>, llms_sample: string} $sample
     */
    private function renderPreviewColumn(array $sample, string $homeUrl): void
    {
        $samplePath = $sample['path'];
        $items = $sample['items'];
        ?>
        <aside class="sta-preview-col">
            <div class="sta-inspector">
                <div class="sta-inspector__head">
                    <div class="sta-inspector__meta">
                        <strong><?php esc_html_e('Preview', 'site-to-agents'); ?></strong>
                        <span id="sta_inspector_badge" class="sta-badge"></span>
                    </div>
                    <div class="sta-seg" role="tablist" aria-label="<?php esc_attr_e('Preview views', 'site-to-agents'); ?>">
                        <button type="button" id="sta-tab-markdown" class="sta-seg__btn" role="tab" data-tab="markdown" aria-controls="sta-panel-markdown" aria-selected="true">
                            <?php esc_html_e('Markdown', 'site-to-agents'); ?>
                        </button>
                        <button type="button" id="sta-tab-llms" class="sta-seg__btn" role="tab" data-tab="llms" aria-controls="sta-panel-llms" aria-selected="false">
                            <?php esc_html_e('llms.txt', 'site-to-agents'); ?>
                        </button>
                        <button type="button" id="sta-tab-selftest" class="sta-seg__btn" role="tab" data-tab="selftest" aria-controls="sta-panel-selftest" aria-selected="false">
                            <?php esc_html_e('Health', 'site-to-agents'); ?>
                        </button>
                    </div>
                </div>

                <div
                    id="sta_preview_root"
                    class="sta-inspector__body"
                    data-home-url="<?php echo esc_url($homeUrl); ?>"
                    data-site-name="<?php echo esc_attr((string) get_bloginfo('name') ?: 'WordPress Site'); ?>"
                    data-site-desc="<?php echo esc_attr((string) get_bloginfo('description')); ?>"
                    data-md-full="<?php echo esc_attr($sample['full']); ?>"
                    data-md-nofm="<?php echo esc_attr($sample['no_frontmatter']); ?>"
                    data-md-outline="<?php echo esc_attr($sample['outline']); ?>"
                    data-md-outline-nofm="<?php echo esc_attr($sample['outline_no_fm']); ?>"
                    data-md-savings="<?php echo esc_attr((string) $sample['savings']); ?>"
                    data-llms-entries="<?php echo esc_attr($sample['llms_sample']); ?>"
                    data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                    data-ajax-action="<?php echo esc_attr(SelfTest::AJAX_ACTION); ?>"
                    data-ajax-nonce="<?php echo esc_attr(wp_create_nonce(SelfTest::NONCE_ACTION)); ?>"
                    data-preview-action="<?php echo esc_attr(self::PREVIEW_AJAX_ACTION); ?>"
                    data-preview-nonce="<?php echo esc_attr(wp_create_nonce(self::PREVIEW_NONCE_ACTION)); ?>"
                    data-msg-running="<?php esc_attr_e('Running loopback checks...', 'site-to-agents'); ?>"
                    data-msg-ready="<?php esc_attr_e('Ready for AI agents', 'site-to-agents'); ?>"
                    data-msg-needs-attention="<?php esc_attr_e('Needs attention', 'site-to-agents'); ?>"
                    data-label-checks="<?php esc_attr_e('4 checks', 'site-to-agents'); ?>"
                    data-label-ok="<?php esc_attr_e('200 OK', 'site-to-agents'); ?>"
                    data-label-off="<?php esc_attr_e('Off', 'site-to-agents'); ?>"
                    data-label-copy="<?php esc_attr_e('Copy', 'site-to-agents'); ?>"
                    data-label-copied="<?php esc_attr_e('Copied', 'site-to-agents'); ?>"
                    data-status-pass="<?php esc_attr_e('OK', 'site-to-agents'); ?>"
                    data-status-warn="<?php esc_attr_e('Warn', 'site-to-agents'); ?>"
                    data-status-fail="<?php esc_attr_e('Fail', 'site-to-agents'); ?>"
                >
                    <div id="sta-panel-markdown" class="sta-tab-panel" role="tabpanel" aria-labelledby="sta-tab-markdown" data-panel="markdown">
                        <div class="sta-endpoint-bar">
                            <?php if (count($items) > 1) : ?>
                                <select id="sta_preview_post_select" class="sta-endpoint-select" aria-label="<?php esc_attr_e('Preview page', 'site-to-agents'); ?>">
                                    <?php foreach ($items as $item) : ?>
                                        <option value="<?php echo esc_attr((string) $item['id']); ?>">
                                            GET <?php echo esc_html($item['path']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else : ?>
                                <code class="sta-endpoint-path">GET <?php echo esc_html($samplePath); ?></code>
                            <?php endif; ?>
                            <div class="sta-endpoint-actions">
                                <label class="sta-inline-check">
                                    <input type="checkbox" id="sta_preview_outline_toggle">
                                    <span><?php esc_html_e('Outline', 'site-to-agents'); ?></span>
                                </label>
                                <button type="button" class="sta-tool-btn" data-copy-target="sta_preview_md_code"><?php esc_html_e('Copy', 'site-to-agents'); ?></button>
                                <a id="sta_preview_md_open" class="sta-tool-link" href="<?php echo esc_url($sample['url']); ?>" target="_blank" rel="noopener noreferrer">
                                    <?php esc_html_e('Open', 'site-to-agents'); ?> &#8599;
                                </a>
                            </div>
                        </div>
                        <pre id="sta_preview_md_code" class="sta-doc-view"></pre>
                    </div>

                    <div id="sta-panel-llms" class="sta-tab-panel" role="tabpanel" aria-labelledby="sta-tab-llms" data-panel="llms" hidden>
                        <div class="sta-endpoint-bar">
                            <code class="sta-endpoint-path">GET /llms.txt</code>
                            <div class="sta-endpoint-actions">
                                <button type="button" class="sta-tool-btn" data-copy-target="sta_preview_llms_code"><?php esc_html_e('Copy', 'site-to-agents'); ?></button>
                                <a class="sta-tool-link" href="<?php echo esc_url(rtrim($homeUrl, '/') . '/llms.txt'); ?>" target="_blank" rel="noopener noreferrer">
                                    <?php esc_html_e('Open', 'site-to-agents'); ?> &#8599;
                                </a>
                            </div>
                        </div>
                        <pre id="sta_preview_llms_code" class="sta-doc-view"></pre>
                    </div>

                    <div id="sta-panel-selftest" class="sta-tab-panel" role="tabpanel" aria-labelledby="sta-tab-selftest" data-panel="selftest" hidden>
                        <div class="sta-endpoint-bar">
                            <code class="sta-endpoint-path">Loopback HTTP</code>
                            <div class="sta-endpoint-actions">
                                <button type="button" id="sta_run_selftest" class="sta-tool-btn">
                                    <?php esc_html_e('Run check', 'site-to-agents'); ?>
                                </button>
                            </div>
                        </div>
                        <div id="sta_selftest_results" class="sta-health-body">
                            <div class="sta-health-empty">
                                <p><?php esc_html_e('Test live responses for HTML, Markdown, and /llms.txt.', 'site-to-agents'); ?></p>
                                <button type="button" class="sta-btn-secondary" data-run-selftest>
                                    <?php esc_html_e('Run check', 'site-to-agents'); ?>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </aside>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     * @return array{full: string, no_frontmatter: string, outline: string, outline_no_fm: string, url: string, path: string, savings: int}
     */
    private static function buildPostPreviewPayload(\WP_Post $post, array $options): array
    {
        $permalink = get_permalink($post);
        $permalink = is_string($permalink) && $permalink !== '' ? $permalink : home_url('/?p=' . (int) $post->ID);
        $url = MarkdownEndpoint::markdownUrlFor($permalink);

        $full = MarkdownEndpoint::renderPostMarkdown($post, array_merge($options, ['include_frontmatter' => true]));
        $noFm = MarkdownEndpoint::renderPostMarkdown($post, array_merge($options, ['include_frontmatter' => false]));
        $rawHtml = '<h1>' . (string) get_the_title($post) . '</h1>' . MarkdownEndpoint::postRenderedHtml($post, $options);

        return [
            'full'           => $full,
            'no_frontmatter' => $noFm,
            'outline'        => HtmlToMarkdown::extractOutline($full),
            'outline_no_fm'  => HtmlToMarkdown::extractOutline($noFm),
            'url'            => $url,
            'path'           => self::requestPathForUrl($url),
            'savings'        => MarkdownEndpoint::tokenReductionPercent($rawHtml, $noFm),
        ];
    }

    private static function requestPathForUrl(string $url): string
    {
        $parsedPath = wp_parse_url($url, PHP_URL_PATH);
        $parsedQuery = wp_parse_url($url, PHP_URL_QUERY);
        $path = is_string($parsedPath) && $parsedPath !== '' ? $parsedPath : '/index.md';
        if (is_string($parsedQuery) && $parsedQuery !== '') {
            $path .= '?' . $parsedQuery;
        }

        return $path;
    }

    /**
     * @param array<string, mixed> $options
     * @return array{full: string, no_frontmatter: string, outline: string, outline_no_fm: string, url: string, path: string, savings: int, items: array<int, array{id: int, title: string, path: string}>, llms_sample: string}
     */
    private function samplePreviewData(array $options): array
    {
        $homeUrl = home_url('/');
        $sampleUrl = rtrim($homeUrl, '/') . '/index.md';
        $samplePath = '/index.md';
        $full = '';
        $noFm = '';
        $outline = '';
        $outlineNoFm = '';
        $savings = 0;
        $items = [];
        $llmsSample = '';

        if (function_exists('get_posts')) {
            $posts = get_posts([
                'post_type'      => is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'],
                'post_status'    => 'publish',
                'posts_per_page' => 15,
                'orderby'        => 'modified',
                'order'          => 'DESC',
                'has_password'   => false,
                'no_found_rows'  => true,
            ]);

            if (is_array($posts) && $posts !== []) {
                $respectNoindex = !empty($options['respect_noindex']);
                $entryLines = [];

                foreach ($posts as $post) {
                    if (!$post instanceof \WP_Post || $post->post_password !== '') {
                        continue;
                    }
                    if ($respectNoindex && Options::isPostNoindex((int) $post->ID)) {
                        continue;
                    }
                    $pUrl = get_permalink($post);
                    if (!is_string($pUrl) || $pUrl === '') {
                        continue;
                    }

                    $mdUrl = MarkdownEndpoint::markdownUrlFor($pUrl);
                    $pTitle = html_entity_decode(wp_strip_all_tags((string) get_the_title($post)), ENT_QUOTES, 'UTF-8');

                    $items[] = [
                        'id'    => (int) $post->ID,
                        'title' => $pTitle !== '' ? $pTitle : $pUrl,
                        'path'  => self::requestPathForUrl($mdUrl),
                    ];

                    if ($full === '') {
                        $payload = self::buildPostPreviewPayload($post, $options);
                        $full = $payload['full'];
                        $noFm = $payload['no_frontmatter'];
                        $outline = $payload['outline'];
                        $outlineNoFm = $payload['outline_no_fm'];
                        $sampleUrl = $payload['url'];
                        $samplePath = $payload['path'];
                        $savings = $payload['savings'];
                    }

                    if (count($entryLines) < 5) {
                        $entryLines[] = sprintf('- [%s](%s)', $pTitle !== '' ? $pTitle : $pUrl, $mdUrl);
                    }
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
            $outline = HtmlToMarkdown::extractOutline($full);
            $outlineNoFm = HtmlToMarkdown::extractOutline($noFm);
            $savings = MarkdownEndpoint::tokenReductionPercent($sampleHtml, $noFm);
        }

        if ($llmsSample === '') {
            $llmsSample = '- [Sample Page](' . rtrim($homeUrl, '/') . '/sample-page.md): Sample Markdown representation.';
        }

        return [
            'full'           => $full,
            'no_frontmatter' => $noFm,
            'outline'        => $outline,
            'outline_no_fm'  => $outlineNoFm,
            'url'            => $sampleUrl,
            'path'           => $samplePath,
            'savings'        => $savings,
            'items'          => $items,
            'llms_sample'    => $llmsSample,
        ];
    }

    private function renderSignalSwitch(string $key, string $label, bool $checked): void
    {
        $name = SITE_TO_AGENTS_OPTION . '[' . $key . ']';
        $id = 'sta_' . $key;
        ?>
        <label class="sta-switch" for="<?php echo esc_attr($id); ?>">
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
            <span><?php echo esc_html($label); ?></span>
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
