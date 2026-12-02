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

        $cssPath = SITE_TO_AGENTS_DIR . 'assets/admin.css';
        $jsPath = SITE_TO_AGENTS_DIR . 'assets/admin.js';
        $cssVer = SITE_TO_AGENTS_VERSION . '.' . (file_exists($cssPath) ? (string) filemtime($cssPath) : '0');
        $jsVer = SITE_TO_AGENTS_VERSION . '.' . (file_exists($jsPath) ? (string) filemtime($jsPath) : '0');

        wp_enqueue_style('site-to-agents-admin', SITE_TO_AGENTS_URL . 'assets/admin.css', [], $cssVer);
        wp_enqueue_script(
            'site-to-agents-admin',
            SITE_TO_AGENTS_URL . 'assets/admin.js',
            [],
            $jsVer,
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
        $isEnabled = !empty($options['enabled']);
        ?>
        <div class="wrap sta-admin">
            <form id="site-to-agents-form" action="<?php echo esc_url(admin_url('options.php')); ?>" method="post">
                <?php settings_fields(self::OPTION_GROUP); ?>

                <header class="sta-header">
                    <div class="sta-header__top">
                        <div class="sta-brand">
                            <?php $this->renderBrandMark(); ?>
                            <div class="sta-brand__text">
                                <div class="sta-brand__row">
                                    <h1 class="sta-brand__title"><?php esc_html_e('Site to Agents', 'site-to-agents'); ?></h1>
                                    <span class="sta-version">v<?php echo esc_html(SITE_TO_AGENTS_VERSION); ?></span>
                                </div>
                                <p class="sta-brand__subtitle"><?php esc_html_e('Serve clean Markdown and /llms.txt for AI crawlers and agents.', 'site-to-agents'); ?></p>
                            </div>
                        </div>
                        <div class="sta-header__actions">
                            <span class="sta-dirty" data-dirty-indicator hidden><?php esc_html_e('Unsaved changes', 'site-to-agents'); ?></span>
                            <label
                                class="sta-master-toggle<?php echo $isEnabled ? '' : ' is-paused'; ?>"
                                for="sta_enabled"
                                data-label-active="<?php esc_attr_e('Active', 'site-to-agents'); ?>"
                                data-label-paused="<?php esc_attr_e('Paused', 'site-to-agents'); ?>"
                            >
                                <input type="hidden" name="<?php echo esc_attr(SITE_TO_AGENTS_OPTION . '[enabled]'); ?>" value="0">
                                <input
                                    type="checkbox"
                                    id="sta_enabled"
                                    name="<?php echo esc_attr(SITE_TO_AGENTS_OPTION . '[enabled]'); ?>"
                                    value="1"
                                    <?php checked($isEnabled); ?>
                                >
                                <span class="sta-switch__track" aria-hidden="true"></span>
                                <span id="sta_status_label" class="sta-master-toggle__label">
                                    <?php echo $isEnabled ? esc_html__('Active', 'site-to-agents') : esc_html__('Paused', 'site-to-agents'); ?>
                                </span>
                            </label>
                            <button type="submit" class="sta-btn-primary"><?php esc_html_e('Save changes', 'site-to-agents'); ?></button>
                        </div>
                    </div>

                    <nav class="sta-nav" role="tablist" aria-label="<?php esc_attr_e('Plugin sections', 'site-to-agents'); ?>">
                        <button type="button" id="sta-nav-markdown" class="sta-nav__tab" role="tab" data-nav="markdown" aria-controls="sta-panel-markdown" aria-selected="true">
                            <?php esc_html_e('Markdown', 'site-to-agents'); ?>
                        </button>
                        <button type="button" id="sta-nav-llms" class="sta-nav__tab" role="tab" data-nav="llms" aria-controls="sta-panel-llms" aria-selected="false">
                            <?php esc_html_e('llms.txt', 'site-to-agents'); ?>
                        </button>
                        <button type="button" id="sta-nav-permissions" class="sta-nav__tab" role="tab" data-nav="permissions" aria-controls="sta-panel-permissions" aria-selected="false">
                            <?php esc_html_e('Permissions & Cache', 'site-to-agents'); ?>
                        </button>
                        <button type="button" id="sta-nav-health" class="sta-nav__tab" role="tab" data-nav="health" aria-controls="sta-panel-health" aria-selected="false">
                            <span><?php esc_html_e('Health Check', 'site-to-agents'); ?></span>
                            <span id="sta_nav_health_badge" class="sta-nav__count" hidden></span>
                        </button>
                    </nav>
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

                <div
                    id="sta_preview_root"
                    class="sta-workspace sta-dependent<?php echo $isEnabled ? '' : ' is-disabled'; ?>"
                    data-dependent-group="enabled"
                    data-home-url="<?php echo esc_url($homeUrl); ?>"
                    data-sitemap-url="<?php echo esc_url(LlmsTxt::resolveSitemapUrl($homeUrl)); ?>"
                    data-site-name="<?php echo esc_attr((string) get_bloginfo('name') ?: 'WordPress Site'); ?>"
                    data-site-desc="<?php echo esc_attr((string) get_bloginfo('description')); ?>"
                    data-md-full="<?php echo esc_attr($sample['full']); ?>"
                    data-md-nofm="<?php echo esc_attr($sample['no_frontmatter']); ?>"
                    data-md-outline="<?php echo esc_attr($sample['outline']); ?>"
                    data-md-outline-nofm="<?php echo esc_attr($sample['outline_no_fm']); ?>"
                    data-md-savings="<?php echo esc_attr((string) $sample['savings']); ?>"
                    data-llms-entries="<?php echo esc_attr($sample['llms_sample']); ?>"
                    data-llms-full="<?php echo esc_attr($sample['llms_full_sample']); ?>"
                    data-llms-taxonomies="<?php echo esc_attr((string) wp_json_encode($sample['llms_taxonomies'])); ?>"
                    data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                    data-ajax-action="<?php echo esc_attr(SelfTest::AJAX_ACTION); ?>"
                    data-ajax-nonce="<?php echo esc_attr(wp_create_nonce(SelfTest::NONCE_ACTION)); ?>"
                    data-preview-action="<?php echo esc_attr(self::PREVIEW_AJAX_ACTION); ?>"
                    data-preview-nonce="<?php echo esc_attr(wp_create_nonce(self::PREVIEW_NONCE_ACTION)); ?>"
                    data-msg-running="<?php esc_attr_e('Running loopback checks...', 'site-to-agents'); ?>"
                    data-msg-ready="<?php esc_attr_e('Ready for AI agents', 'site-to-agents'); ?>"
                    data-msg-needs-attention="<?php esc_attr_e('Needs attention', 'site-to-agents'); ?>"
                    data-label-ok="<?php esc_attr_e('200 OK', 'site-to-agents'); ?>"
                    data-label-off="<?php esc_attr_e('Off', 'site-to-agents'); ?>"
                    data-label-copy="<?php esc_attr_e('Copy', 'site-to-agents'); ?>"
                    data-label-copied="<?php esc_attr_e('Copied', 'site-to-agents'); ?>"
                    data-status-pass="<?php esc_attr_e('OK', 'site-to-agents'); ?>"
                    data-status-warn="<?php esc_attr_e('Warn', 'site-to-agents'); ?>"
                    data-status-fail="<?php esc_attr_e('Fail', 'site-to-agents'); ?>"
                >
                    <div id="sta-panel-markdown" class="sta-nav-panel" role="tabpanel" aria-labelledby="sta-nav-markdown" data-nav-panel="markdown">
                        <div class="sta-grid sta-grid--split">
                            <?php $this->renderMarkdownTabLeft($options); ?>
                            <?php $this->renderMarkdownPreviewCard($sample); ?>
                        </div>
                    </div>

                    <div id="sta-panel-llms" class="sta-nav-panel" role="tabpanel" aria-labelledby="sta-nav-llms" data-nav-panel="llms" hidden>
                        <div class="sta-grid sta-grid--split">
                            <?php $this->renderLlmsTabLeft($options); ?>
                            <?php $this->renderLlmsPreviewCard($homeUrl, $isEnabled && !empty($options['llms_txt_enabled'])); ?>
                        </div>
                    </div>

                    <div id="sta-panel-permissions" class="sta-nav-panel" role="tabpanel" aria-labelledby="sta-nav-permissions" data-nav-panel="permissions" hidden>
                        <div class="sta-grid sta-grid--balanced">
                            <?php $this->renderPermissionsLeft($options); ?>
                            <?php $this->renderMaintenanceCard($options); ?>
                        </div>
                    </div>
                </div>
            </form>

            <div id="sta-panel-health" class="sta-nav-panel" role="tabpanel" aria-labelledby="sta-nav-health" data-nav-panel="health" hidden>
                <?php $this->renderHealthPanel(); ?>
            </div>

            <form id="site-to-agents-purge-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::PURGE_ACTION); ?>">
                <?php wp_nonce_field(self::PURGE_ACTION); ?>
            </form>

            <form id="site-to-agents-reset-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::RESET_ACTION); ?>">
                <?php wp_nonce_field(self::RESET_ACTION); ?>
            </form>
        </div>
        <?php
    }

    private function renderBrandMark(): void
    {
        ?>
        <svg class="sta-brand__mark" viewBox="0 0 256 256" width="34" height="34" aria-hidden="true" focusable="false">
            <rect x="2" y="2" width="252" height="252" rx="54" fill="#09090B" stroke="#27272A" stroke-width="4"/>
            <path d="M44 180V76h26l30 52 30-52h26v104h-24v-62l-26 44h-12l-26-44v62H44z" fill="#FAFAFA"/>
            <path d="M170 84h24l18 44-18 44h-24l18-44-18-44z" fill="#3B82F6"/>
        </svg>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     */
    private function renderMarkdownTabLeft(array $options): void
    {
        $publicTypes = function_exists('get_post_types')
            ? get_post_types(['public' => true], 'objects')
            : [];
        $selectedTypes = is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'];
        $mdEnabled = !empty($options['markdown_enabled']);
        ?>
        <div class="sta-stack">
            <section class="sta-card">
                <div class="sta-card__head">
                    <div class="sta-card__head-text">
                        <h2 class="sta-card__title"><?php esc_html_e('Markdown pages', 'site-to-agents'); ?></h2>
                        <p class="sta-card__desc"><?php esc_html_e('Serve clean Markdown instead of theme HTML for AI agents and .md URLs.', 'site-to-agents'); ?></p>
                    </div>
                    <?php
                    $this->renderHeaderSwitch(
                        'markdown_enabled',
                        $mdEnabled,
                        'sta_markdown_enabled',
                        __('Serve pages as Markdown', 'site-to-agents')
                    );
                    ?>
                </div>

                <div class="sta-card__body sta-dependent<?php echo $mdEnabled ? '' : ' is-disabled'; ?>" data-dependent-group="markdown">
                    <fieldset class="sta-fieldset">
                        <legend class="sta-label"><?php esc_html_e('Included post types', 'site-to-agents'); ?></legend>
                        <div class="sta-chips">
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
                                <label class="sta-chip">
                                    <input
                                        type="checkbox"
                                        name="<?php echo esc_attr(SITE_TO_AGENTS_OPTION . '[post_types][]'); ?>"
                                        value="<?php echo esc_attr((string) $slug); ?>"
                                        <?php checked(in_array((string) $slug, $selectedTypes, true)); ?>
                                    >
                                    <span class="sta-chip__check" aria-hidden="true"></span>
                                    <span><?php echo esc_html($label); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="sta-hint"><?php esc_html_e('Used for Markdown endpoints, /llms.txt, and /llms-full.txt.', 'site-to-agents'); ?></p>
                    </fieldset>

                    <div class="sta-body-divider sta-rows">
                        <?php
                        $this->renderToggleRow(
                            'respect_noindex',
                            __('Skip private and noindex pages', 'site-to-agents'),
                            __('Respect password protection, per-post exclusions, and SEO noindex rules.', 'site-to-agents'),
                            !empty($options['respect_noindex']),
                            'sta_respect_noindex'
                        );
                        ?>
                    </div>
                </div>
            </section>

            <details class="sta-advanced">
                <summary class="sta-advanced__summary">
                    <span class="sta-advanced__title-group">
                        <span class="sta-advanced__title"><?php esc_html_e('Advanced Markdown options', 'site-to-agents'); ?></span>
                        <span class="sta-advanced__meta"><?php esc_html_e('Negotiation, frontmatter, comments, and headers', 'site-to-agents'); ?></span>
                    </span>
                </summary>
                <div class="sta-advanced__body">
                    <p class="sta-group-label"><?php esc_html_e('Delivery & discovery', 'site-to-agents'); ?></p>
                    <div class="sta-rows">
                        <?php
                        $this->renderToggleRow(
                            'negotiation_enabled',
                            __('Accept: text/markdown negotiation', 'site-to-agents'),
                            __('Return Markdown directly on canonical URLs when requested by the Accept header.', 'site-to-agents'),
                            !empty($options['negotiation_enabled']),
                            'sta_negotiation_enabled'
                        );
                        $this->renderToggleRow(
                            'suffix_enabled',
                            __('URL fallbacks (.md and ?format=md)', 'site-to-agents'),
                            __('Allow agents that do not customize headers to append .md or ?format=md.', 'site-to-agents'),
                            !empty($options['suffix_enabled']),
                            'sta_suffix_enabled'
                        );
                        $this->renderToggleRow(
                            'discovery_headers',
                            __('Discovery Link headers and alternate tag', 'site-to-agents'),
                            __('Advertise /llms.txt and .md URLs via RFC 8288 Link headers and HTML head tags.', 'site-to-agents'),
                            !empty($options['discovery_headers']),
                            'sta_discovery_headers'
                        );
                        ?>
                    </div>

                    <p class="sta-group-label sta-group-label--spaced"><?php esc_html_e('Content & safety', 'site-to-agents'); ?></p>
                    <div class="sta-rows">
                        <?php
                        $this->renderToggleRow(
                            'include_frontmatter',
                            __('Include YAML frontmatter', 'site-to-agents'),
                            __('Prepend title, canonical URL, dates, author, and taxonomy metadata.', 'site-to-agents'),
                            !empty($options['include_frontmatter']),
                            'sta_include_frontmatter'
                        );
                        $this->renderToggleRow(
                            'strip_hidden',
                            __('Strip hidden elements', 'site-to-agents'),
                            __('Remove display:none, aria-hidden, and HTML comments to block hidden prompts.', 'site-to-agents'),
                            !empty($options['strip_hidden']),
                            'sta_strip_hidden'
                        );
                        $this->renderToggleRow(
                            'include_comments',
                            __('Include approved comments', 'site-to-agents'),
                            __('Append reader comments inside a fenced untrusted-UGC section.', 'site-to-agents'),
                            !empty($options['include_comments']),
                            'sta_include_comments'
                        );
                        ?>
                    </div>
                </div>
            </details>
        </div>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     */
    private function renderLlmsTabLeft(array $options): void
    {
        $publicTaxonomies = function_exists('get_taxonomies')
            ? get_taxonomies(['public' => true], 'objects')
            : [];
        $selectedTaxonomies = is_array($options['llms_taxonomies'] ?? null) ? $options['llms_taxonomies'] : [];
        $llmsEnabled = !empty($options['llms_txt_enabled']);
        ?>
        <div class="sta-stack">
            <section class="sta-card">
                <div class="sta-card__head">
                    <div class="sta-card__head-text">
                        <h2 class="sta-card__title"><?php esc_html_e('Site index (/llms.txt)', 'site-to-agents'); ?></h2>
                        <p class="sta-card__desc"><?php esc_html_e('Curated Markdown roadmap of your site for AI crawlers.', 'site-to-agents'); ?></p>
                    </div>
                    <?php
                    $this->renderHeaderSwitch(
                        'llms_txt_enabled',
                        $llmsEnabled,
                        'sta_llms_txt_enabled',
                        __('Publish /llms.txt index', 'site-to-agents')
                    );
                    ?>
                </div>

                <div class="sta-card__body sta-dependent<?php echo $llmsEnabled ? '' : ' is-disabled'; ?>" data-dependent-group="llms">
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

                    <fieldset class="sta-field sta-field--divider sta-fieldset">
                        <legend class="sta-label"><?php esc_html_e('Included taxonomies', 'site-to-agents'); ?></legend>
                        <input type="hidden" name="<?php echo esc_attr(SITE_TO_AGENTS_OPTION . '[llms_taxonomies][]'); ?>" value="">
                        <div class="sta-chips">
                            <?php
                            if ($publicTaxonomies === []) {
                                $publicTaxonomies = [
                                    'category' => (object) ['label' => __('Categories', 'site-to-agents')],
                                    'post_tag' => (object) ['label' => __('Tags', 'site-to-agents')],
                                ];
                            }
                            foreach ($publicTaxonomies as $slug => $taxObj) :
                                if ($slug === 'post_format') {
                                    continue;
                                }
                                $label = is_object($taxObj) && isset($taxObj->label)
                                    ? (string) $taxObj->label
                                    : (is_object($taxObj) && isset($taxObj->labels->name) ? (string) $taxObj->labels->name : ucfirst((string) $slug));
                                ?>
                                <label class="sta-chip">
                                    <input
                                        type="checkbox"
                                        name="<?php echo esc_attr(SITE_TO_AGENTS_OPTION . '[llms_taxonomies][]'); ?>"
                                        value="<?php echo esc_attr((string) $slug); ?>"
                                        <?php checked(in_array((string) $slug, $selectedTaxonomies, true)); ?>
                                    >
                                    <span class="sta-chip__check" aria-hidden="true"></span>
                                    <span><?php echo esc_html($label); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="sta-hint"><?php esc_html_e('Optional. Lists public taxonomy archive links (e.g., Categories, Tags) inside /llms.txt.', 'site-to-agents'); ?></p>
                    </fieldset>

                    <div class="sta-field sta-field--divider">
                        <label class="sta-label" for="sta_llms_max_items"><?php esc_html_e('Max entries', 'site-to-agents'); ?></label>
                        <input
                            type="number"
                            id="sta_llms_max_items"
                            class="sta-input sta-input--compact"
                            name="<?php echo esc_attr(SITE_TO_AGENTS_OPTION . '[llms_max_items]'); ?>"
                            value="<?php echo esc_attr((string) ($options['llms_max_items'] ?? 50)); ?>"
                            min="5"
                            max="200"
                            step="1"
                        >
                        <p class="sta-hint"><?php esc_html_e('5–200 entries (default: 50). Core pages are always prioritized.', 'site-to-agents'); ?></p>
                    </div>
                </div>
            </section>

            <section class="sta-card">
                <div class="sta-card__head">
                    <div class="sta-card__head-text">
                        <label class="sta-card__title" for="sta_llms_extra_markdown"><?php esc_html_e('Additional Markdown', 'site-to-agents'); ?></label>
                        <p class="sta-card__desc"><?php esc_html_e('Optional custom Markdown added before the ## Optional section of /llms.txt.', 'site-to-agents'); ?></p>
                    </div>
                </div>

                <div class="sta-card__body sta-dependent<?php echo $llmsEnabled ? '' : ' is-disabled'; ?>" data-dependent-group="llms">
                    <textarea
                        id="sta_llms_extra_markdown"
                        class="sta-textarea sta-textarea--code"
                        name="<?php echo esc_attr(SITE_TO_AGENTS_OPTION . '[llms_extra_markdown]'); ?>"
                        rows="4"
                        maxlength="4000"
                        placeholder="<?php echo esc_attr("## Resources\n- [Pricing](https://example.com/pricing): Plans and billing"); ?>"
                    ><?php echo esc_textarea((string) ($options['llms_extra_markdown'] ?? '')); ?></textarea>
                </div>
            </section>

            <section class="sta-card">
                <div class="sta-card__head sta-card__head--solo">
                    <div class="sta-card__head-text">
                        <h2 class="sta-card__title"><?php esc_html_e('Full content archive (/llms-full.txt)', 'site-to-agents'); ?></h2>
                        <p class="sta-card__desc"><?php esc_html_e('Serve all eligible posts in a single Markdown document. Best for small or medium sites.', 'site-to-agents'); ?></p>
                    </div>
                    <?php
                    $this->renderHeaderSwitch(
                        'llms_full_enabled',
                        !empty($options['llms_full_enabled']),
                        'sta_llms_full_enabled',
                        __('Publish /llms-full.txt', 'site-to-agents')
                    );
                    ?>
                </div>
            </section>
        </div>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     */
    private function renderPermissionsLeft(array $options): void
    {
        $signalsEnabled = !empty($options['content_signal_enabled']);
        $signalHeader = DiscoveryHeaders::buildContentSignalHeader($options);
        ?>
        <div class="sta-stack">
            <section class="sta-card">
                <div class="sta-card__head">
                    <div class="sta-card__head-text">
                        <h2 class="sta-card__title"><?php esc_html_e('AI usage signals', 'site-to-agents'); ?></h2>
                        <p class="sta-card__desc"><?php esc_html_e('Declare AI usage preferences via Content-Signal HTTP headers without touching robots.txt.', 'site-to-agents'); ?></p>
                    </div>
                    <?php
                    $this->renderHeaderSwitch(
                        'content_signal_enabled',
                        $signalsEnabled,
                        'sta_content_signal_enabled',
                        __('Send Content-Signal HTTP header', 'site-to-agents')
                    );
                    ?>
                </div>

                <div class="sta-card__body sta-card__body--rows sta-dependent<?php echo $signalsEnabled ? '' : ' is-disabled'; ?>" data-dependent-group="signals">
                    <div class="sta-rows">
                        <?php
                        $this->renderSignalRow(
                            'signal_search',
                            __('AI search indexing', 'site-to-agents'),
                            __('Allow AI search engines to index and link to your content.', 'site-to-agents'),
                            'search',
                            (string) ($options['signal_search'] ?? 'yes') === 'yes'
                        );
                        $this->renderSignalRow(
                            'signal_ai_input',
                            __('Live answers and citations', 'site-to-agents'),
                            __('Allow AI assistants to quote your pages in live answers.', 'site-to-agents'),
                            'ai-input',
                            (string) ($options['signal_ai_input'] ?? 'yes') === 'yes'
                        );
                        $this->renderSignalRow(
                            'signal_ai_train',
                            __('Model training', 'site-to-agents'),
                            __('Allow your content to be used for training AI models.', 'site-to-agents'),
                            'ai-train',
                            (string) ($options['signal_ai_train'] ?? 'no') === 'yes'
                        );
                        ?>
                    </div>
                </div>

                <div class="sta-card__foot sta-signal-foot">
                    <span class="sta-group-label sta-signal-foot__label"><?php esc_html_e('HTTP header', 'site-to-agents'); ?></span>
                    <code
                        id="sta_signal_preview"
                        data-disabled-label="<?php esc_attr_e('Content-Signal header disabled', 'site-to-agents'); ?>"
                    ><?php
                        echo $signalHeader !== ''
                            ? esc_html('Content-Signal: ' . $signalHeader)
                            : esc_html__('Content-Signal header disabled', 'site-to-agents');
                    ?></code>
                </div>
            </section>
        </div>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     */
    private function renderMaintenanceCard(array $options): void
    {
        ?>
        <div class="sta-stack">
            <section class="sta-card">
                <div class="sta-card__head">
                    <div class="sta-card__head-text">
                        <h2 class="sta-card__title"><?php esc_html_e('Cache', 'site-to-agents'); ?></h2>
                        <p class="sta-card__desc"><?php esc_html_e('Markdown and /llms.txt transients refresh automatically on post updates.', 'site-to-agents'); ?></p>
                    </div>
                </div>

                <div class="sta-card__body">
                    <div class="sta-field">
                        <label class="sta-label" for="sta_cache_ttl"><?php esc_html_e('Cache TTL (seconds)', 'site-to-agents'); ?></label>
                        <input
                            type="number"
                            id="sta_cache_ttl"
                            class="sta-input sta-input--compact"
                            name="<?php echo esc_attr(SITE_TO_AGENTS_OPTION . '[cache_ttl]'); ?>"
                            value="<?php echo esc_attr((string) ($options['cache_ttl'] ?? 3600)); ?>"
                            min="0"
                            max="86400"
                            step="60"
                        >
                        <p class="sta-hint"><?php esc_html_e('Default: 3600 (1 hour). 0 disables caching.', 'site-to-agents'); ?></p>
                    </div>
                </div>

                <div class="sta-card__foot sta-card__foot--actions">
                    <button type="submit" form="site-to-agents-purge-form" class="sta-btn-secondary">
                        <?php esc_html_e('Clear cache', 'site-to-agents'); ?>
                    </button>
                </div>
            </section>

            <section
                class="sta-card"
                data-transfer
                data-version="<?php echo esc_attr(SITE_TO_AGENTS_VERSION); ?>"
                data-msg-exported="<?php esc_attr_e('Settings exported to JSON.', 'site-to-agents'); ?>"
                data-msg-imported="<?php esc_attr_e('Settings loaded into preview. Click "Save changes" to apply.', 'site-to-agents'); ?>"
                data-msg-invalid="<?php esc_attr_e('Invalid Site to Agents JSON file.', 'site-to-agents'); ?>"
            >
                <div class="sta-card__head">
                    <div class="sta-card__head-text">
                        <h2 class="sta-card__title"><?php esc_html_e('Settings backup', 'site-to-agents'); ?></h2>
                        <p class="sta-card__desc"><?php esc_html_e('Export or import your plugin configuration as JSON.', 'site-to-agents'); ?></p>
                    </div>
                </div>

                <div class="sta-card__body">
                    <div class="sta-maintenance__actions">
                        <button type="button" class="sta-btn-secondary" data-export-json>
                            <?php esc_html_e('Export JSON', 'site-to-agents'); ?>
                        </button>
                        <button type="button" class="sta-btn-secondary" data-import-json>
                            <?php esc_html_e('Import JSON', 'site-to-agents'); ?>
                        </button>
                        <input type="file" accept="application/json,.json" data-import-file hidden>
                    </div>
                    <p class="sta-transfer__status" data-transfer-status hidden></p>
                </div>
            </section>

            <section class="sta-card sta-card--danger">
                <div class="sta-card__head sta-card__head--solo">
                    <div class="sta-card__head-text">
                        <h2 class="sta-card__title"><?php esc_html_e('Reset settings', 'site-to-agents'); ?></h2>
                        <p class="sta-card__desc"><?php esc_html_e('Restore every option to its factory default.', 'site-to-agents'); ?></p>
                    </div>
                    <button
                        type="submit"
                        form="site-to-agents-reset-form"
                        class="sta-btn-danger-outline"
                        data-confirm-reset="<?php esc_attr_e('Restore all Site to Agents settings to defaults?', 'site-to-agents'); ?>"
                    >
                        <?php esc_html_e('Reset to defaults', 'site-to-agents'); ?>
                    </button>
                </div>
            </section>
        </div>
        <?php
    }

    private function renderHealthPanel(): void
    {
        ?>
        <section class="sta-card">
            <div class="sta-card__head">
                <div class="sta-card__head-text">
                    <h2 class="sta-card__title"><?php esc_html_e('Live endpoint diagnostics', 'site-to-agents'); ?></h2>
                    <p class="sta-card__desc"><?php esc_html_e('Send real loopback HTTP requests to check content negotiation, fallbacks, and page-cache isolation.', 'site-to-agents'); ?></p>
                </div>
                <button type="button" id="sta_run_selftest" class="sta-btn-primary">
                    <?php esc_html_e('Run check', 'site-to-agents'); ?>
                </button>
            </div>

            <div id="sta_selftest_results" class="sta-card__body">
                <div class="sta-health-empty">
                    <p><?php esc_html_e('Test live responses for HTML, Markdown, and /llms.txt.', 'site-to-agents'); ?></p>
                    <ul class="sta-health-list">
                        <li class="sta-health-row">
                            <span class="sta-health-row__title"><?php esc_html_e('Human visitors receive HTML', 'site-to-agents'); ?></span>
                            <p class="sta-health-row__detail"><?php esc_html_e('Verify your homepage resolves cleanly with HTTP 200.', 'site-to-agents'); ?></p>
                        </li>
                        <li class="sta-health-row">
                            <span class="sta-health-row__title"><?php esc_html_e('Agents receive Markdown (Accept: text/markdown)', 'site-to-agents'); ?></span>
                            <p class="sta-health-row__detail"><?php esc_html_e('Ensure your CDN or web server preserves Vary: Accept and Content-Signal headers.', 'site-to-agents'); ?></p>
                        </li>
                        <li class="sta-health-row">
                            <span class="sta-health-row__title"><?php esc_html_e('Fallback endpoint (?format=md / .md)', 'site-to-agents'); ?></span>
                            <p class="sta-health-row__detail"><?php esc_html_e('Check rewrite rules or exclude ?format=md from static page caching.', 'site-to-agents'); ?></p>
                        </li>
                        <li class="sta-health-row">
                            <span class="sta-health-row__title"><?php esc_html_e('/llms.txt index availability', 'site-to-agents'); ?></span>
                            <p class="sta-health-row__detail"><?php esc_html_e('Enable /llms.txt to provide agents with a curated index of your site.', 'site-to-agents'); ?></p>
                        </li>
                    </ul>
                    <button type="button" class="sta-btn-secondary" data-run-selftest>
                        <?php esc_html_e('Run check', 'site-to-agents'); ?>
                    </button>
                </div>
            </div>
        </section>
        <?php
    }

    /**
     * @param array{full: string, no_frontmatter: string, outline: string, outline_no_fm: string, url: string, path: string, savings: int, items: array<int, array{id: int, title: string, path: string}>, llms_sample: string, llms_taxonomies: array<string, array{label: string, lines: array<int, string>}>} $sample
     */
    private function renderMarkdownPreviewCard(array $sample): void
    {
        $samplePath = $sample['path'];
        $items = $sample['items'];
        ?>
        <aside class="sta-preview-col">
            <div class="sta-preview-sheet">
                <div class="sta-preview-sheet__head">
                    <span class="sta-preview-sheet__title"><?php esc_html_e('Markdown preview', 'site-to-agents'); ?></span>
                    <div class="sta-preview-metrics">
                        <span id="sta_inspector_tokens" class="sta-token-count"></span>
                        <span id="sta_inspector_savings" class="sta-savings-pill" hidden></span>
                    </div>
                </div>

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
                            <?php esc_html_e('Open', 'site-to-agents'); ?>
                        </a>
                    </div>
                </div>
                <pre id="sta_preview_md_code" class="sta-doc-view"></pre>
            </div>
        </aside>
        <?php
    }

    private function renderLlmsPreviewCard(string $homeUrl, bool $isActive): void
    {
        ?>
        <aside class="sta-preview-col">
            <div class="sta-preview-sheet">
                <div class="sta-preview-sheet__head">
                    <span class="sta-preview-sheet__title"><?php esc_html_e('/llms.txt preview', 'site-to-agents'); ?></span>
                    <span id="sta_llms_status_badge" class="sta-token-count">
                        <?php echo $isActive ? esc_html__('200 OK', 'site-to-agents') : esc_html__('Off', 'site-to-agents'); ?>
                    </span>
                </div>

                <div class="sta-endpoint-bar">
                    <select id="sta_preview_llms_select" class="sta-endpoint-select" aria-label="<?php esc_attr_e('Preview file', 'site-to-agents'); ?>">
                        <option value="index">GET /llms.txt</option>
                        <option value="full">GET /llms-full.txt</option>
                    </select>
                    <div class="sta-endpoint-actions">
                        <button type="button" class="sta-tool-btn" data-copy-target="sta_preview_llms_code"><?php esc_html_e('Copy', 'site-to-agents'); ?></button>
                        <a id="sta_preview_llms_open" class="sta-tool-link" href="<?php echo esc_url(rtrim($homeUrl, '/') . '/llms.txt'); ?>" target="_blank" rel="noopener noreferrer">
                            <?php esc_html_e('Open', 'site-to-agents'); ?>
                        </a>
                    </div>
                </div>
                <pre id="sta_preview_llms_code" class="sta-doc-view"></pre>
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
     * @return array{full: string, no_frontmatter: string, outline: string, outline_no_fm: string, url: string, path: string, savings: int, items: array<int, array{id: int, title: string, path: string}>, llms_sample: string, llms_full_sample: string, llms_taxonomies: array<string, array{label: string, lines: array<int, string>}>}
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
        $fullSamplePosts = [];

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

                    if (count($fullSamplePosts) < 3) {
                        $fullSamplePosts[] = $post;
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

        $siteName = trim((string) get_bloginfo('name')) ?: 'WordPress Site';
        $llmsFullSample = $fullSamplePosts !== []
            ? LlmsTxt::buildFull($options, $fullSamplePosts, ['name' => $siteName, 'home_url' => $homeUrl])
            : '# ' . $siteName . " — Full Content\n\n---\n\n" . trim($full) . "\n";

        $llmsTaxonomies = [];
        $publicTaxonomies = function_exists('get_taxonomies')
            ? get_taxonomies(['public' => true], 'objects')
            : [];
        if ($publicTaxonomies === []) {
            $publicTaxonomies = [
                'category' => (object) ['label' => __('Categories', 'site-to-agents')],
                'post_tag' => (object) ['label' => __('Tags', 'site-to-agents')],
            ];
        }
        foreach ($publicTaxonomies as $taxSlug => $taxObj) {
            if ($taxSlug === 'post_format') {
                continue;
            }
            $slug = (string) $taxSlug;
            $label = is_object($taxObj) && isset($taxObj->label)
                ? (string) $taxObj->label
                : (is_object($taxObj) && isset($taxObj->labels->name) ? (string) $taxObj->labels->name : ucfirst($slug));
            $lines = [];
            if (function_exists('get_terms') && function_exists('get_term_link')) {
                $terms = get_terms([
                    'taxonomy'   => $slug,
                    'hide_empty' => true,
                    'number'     => 5,
                    'orderby'    => 'count',
                    'order'      => 'DESC',
                ]);
                if (!is_wp_error($terms) && is_array($terms)) {
                    foreach ($terms as $term) {
                        if (!is_object($term)) {
                            continue;
                        }
                        $termUrl = get_term_link($term, $slug);
                        if (is_wp_error($termUrl) || !is_string($termUrl) || $termUrl === '') {
                            continue;
                        }
                        $termName = html_entity_decode(wp_strip_all_tags((string) ($term->name ?? '')), ENT_QUOTES, 'UTF-8');
                        $lines[] = sprintf('- [%s](%s)', $termName !== '' ? $termName : $termUrl, $termUrl);
                    }
                }
            }
            if ($lines === []) {
                $lines[] = sprintf('- [%s](%s/%s/)', $label, rtrim($homeUrl, '/'), $slug);
            }
            $llmsTaxonomies[$slug] = [
                'label' => $label,
                'lines' => $lines,
            ];
        }

        return [
            'full'            => $full,
            'no_frontmatter'  => $noFm,
            'outline'         => $outline,
            'outline_no_fm'   => $outlineNoFm,
            'url'             => $sampleUrl,
            'path'            => $samplePath,
            'savings'         => $savings,
            'items'            => $items,
            'llms_sample'      => $llmsSample,
            'llms_full_sample' => $llmsFullSample,
            'llms_taxonomies'  => $llmsTaxonomies,
        ];
    }

    private function renderHeaderSwitch(string $key, bool $checked, string $id, string $ariaLabel): void
    {
        $name = SITE_TO_AGENTS_OPTION . '[' . $key . ']';
        ?>
        <label class="sta-switch" for="<?php echo esc_attr($id); ?>" aria-label="<?php echo esc_attr($ariaLabel); ?>">
            <input type="hidden" name="<?php echo esc_attr($name); ?>" value="0">
            <input
                type="checkbox"
                id="<?php echo esc_attr($id); ?>"
                name="<?php echo esc_attr($name); ?>"
                value="1"
                <?php checked($checked); ?>
            >
            <span class="sta-switch__track" aria-hidden="true"></span>
        </label>
        <?php
    }

    private function renderSignalRow(string $key, string $title, string $description, string $directive, bool $checked): void
    {
        $name = SITE_TO_AGENTS_OPTION . '[' . $key . ']';
        $id = 'sta_' . $key;
        ?>
        <div class="sta-row">
            <label class="sta-row__info" for="<?php echo esc_attr($id); ?>">
                <span class="sta-row__title">
                    <?php echo esc_html($title); ?>
                    <code class="sta-row__tag"><?php echo esc_html($directive); ?></code>
                </span>
                <span class="sta-row__desc"><?php echo esc_html($description); ?></span>
            </label>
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
            </label>
        </div>
        <?php
    }

    private function renderToggleRow(string $key, string $title, string $description, bool $checked, string $id): void
    {
        $name = SITE_TO_AGENTS_OPTION . '[' . $key . ']';
        ?>
        <div class="sta-row">
            <label class="sta-row__info" for="<?php echo esc_attr($id); ?>">
                <span class="sta-row__title"><?php echo esc_html($title); ?></span>
                <span class="sta-row__desc"><?php echo esc_html($description); ?></span>
            </label>
            <label class="sta-switch" for="<?php echo esc_attr($id); ?>">
                <input type="hidden" name="<?php echo esc_attr($name); ?>" value="0">
                <input
                    type="checkbox"
                    id="<?php echo esc_attr($id); ?>"
                    name="<?php echo esc_attr($name); ?>"
                    value="1"
                    <?php checked($checked); ?>
                >
                <span class="sta-switch__track" aria-hidden="true"></span>
            </label>
        </div>
        <?php
    }
}
