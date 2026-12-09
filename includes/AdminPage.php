<?php

declare(strict_types=1);

namespace Agentry;

if (!defined('ABSPATH')) {
    exit;
}

final class AdminPage
{
    private const PAGE_SLUG = 'agentry';
    private const OPTION_GROUP = 'agentry_settings_group';
    private const RESET_ACTION = 'agentry_reset';
    private const PURGE_ACTION = 'agentry_purge';
    private const PREVIEW_AJAX_ACTION = 'agentry_preview_post';
    private const PREVIEW_NONCE_ACTION = 'agentry_preview_post';

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addSettingsPage']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_action('admin_post_' . self::RESET_ACTION, [$this, 'handleReset']);
        add_action('admin_post_' . self::PURGE_ACTION, [$this, 'handlePurge']);
        add_action('wp_ajax_' . self::PREVIEW_AJAX_ACTION, [$this, 'handlePreviewPostAjax']);
        add_filter('plugin_action_links_' . plugin_basename(AGENTRY_FILE), [$this, 'addActionLink']);
    }

    public function handlePreviewPostAjax(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'agentry')], 403);
        }

        check_ajax_referer(self::PREVIEW_NONCE_ACTION, 'nonce');

        $postId = isset($_POST['post_id']) ? absint(wp_unslash($_POST['post_id'])) : 0;
        $post = $postId > 0 && function_exists('get_post') ? get_post($postId) : null;
        if (!$post instanceof \WP_Post || $post->post_status !== 'publish' || $post->post_password !== '') {
            wp_send_json_error(['message' => __('Invalid post selected.', 'agentry')], 400);
        }

        $options = Options::get();
        $payload = self::buildPostPreviewPayload($post, $options);
        if ($payload['full'] === '') {
            wp_send_json_error(['message' => __('Invalid post selected.', 'agentry')], 400);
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
            esc_html__('Settings', 'agentry')
        );

        array_unshift($links, $settingsLink);

        return $links;
    }

    public function addSettingsPage(): void
    {
        add_options_page(
            __('Agentry', 'agentry'),
            __('Agentry', 'agentry'),
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'renderPage']
        );
    }

    public function registerSettings(): void
    {
        register_setting(
            self::OPTION_GROUP,
            AGENTRY_OPTION,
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
            wp_die(esc_html__('Permission denied.', 'agentry'), '', ['response' => 403]);
        }

        check_admin_referer(self::RESET_ACTION);

        update_option(AGENTRY_OPTION, Options::defaults(), true);
        Options::bumpCacheVersion();

        wp_safe_redirect(add_query_arg('agentry_notice', 'reset', admin_url('options-general.php?page=' . self::PAGE_SLUG)));
        exit;
    }

    public function handlePurge(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'agentry'), '', ['response' => 403]);
        }

        check_admin_referer(self::PURGE_ACTION);

        Options::bumpCacheVersion();

        wp_safe_redirect(add_query_arg('agentry_notice', 'purged', admin_url('options-general.php?page=' . self::PAGE_SLUG)));
        exit;
    }

    public function enqueueAssets(string $hook): void
    {
        if ($hook !== 'settings_page_' . self::PAGE_SLUG) {
            return;
        }

        $cssPath = AGENTRY_DIR . 'assets/admin.css';
        $jsPath = AGENTRY_DIR . 'assets/admin.js';
        $cssVer = AGENTRY_VERSION . '.' . (file_exists($cssPath) ? (string) filemtime($cssPath) : '0');
        $jsVer = AGENTRY_VERSION . '.' . (file_exists($jsPath) ? (string) filemtime($jsPath) : '0');

        wp_enqueue_style('agentry-admin', AGENTRY_URL . 'assets/admin.css', [], $cssVer);
        wp_enqueue_script(
            'agentry-admin',
            AGENTRY_URL . 'assets/admin.js',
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
        $notice = isset($_GET['agentry_notice']) && is_string($_GET['agentry_notice']) ? sanitize_key(wp_unslash($_GET['agentry_notice'])) : '';
        $sample = $this->samplePreviewData($options);
        $homeUrl = home_url('/');
        $isEnabled = !empty($options['enabled']);
        ?>
        <div class="wrap agentry-admin">
            <form id="agentry-form" action="<?php echo esc_url(admin_url('options.php')); ?>" method="post">
                <?php settings_fields(self::OPTION_GROUP); ?>

                <header class="agentry-header">
                    <div class="agentry-header__top">
                        <div class="agentry-brand">
                            <?php $this->renderBrandMark(); ?>
                            <div class="agentry-brand__text">
                                <div class="agentry-brand__row">
                                    <h1 class="agentry-brand__title"><?php esc_html_e('Agentry', 'agentry'); ?></h1>
                                    <span class="agentry-version">v<?php echo esc_html(AGENTRY_VERSION); ?></span>
                                </div>
                                <p class="agentry-brand__subtitle"><?php esc_html_e('Serve clean Markdown and /llms.txt for AI crawlers and agents.', 'agentry'); ?></p>
                            </div>
                        </div>
                        <div class="agentry-header__actions">
                            <span class="agentry-dirty" data-dirty-indicator hidden><?php esc_html_e('Unsaved changes', 'agentry'); ?></span>
                            <label
                                class="agentry-master-toggle<?php echo $isEnabled ? '' : ' is-paused'; ?>"
                                for="agentry_enabled"
                                data-label-active="<?php esc_attr_e('Active', 'agentry'); ?>"
                                data-label-paused="<?php esc_attr_e('Paused', 'agentry'); ?>"
                            >
                                <input type="hidden" name="<?php echo esc_attr(AGENTRY_OPTION . '[enabled]'); ?>" value="0">
                                <input
                                    type="checkbox"
                                    id="agentry_enabled"
                                    name="<?php echo esc_attr(AGENTRY_OPTION . '[enabled]'); ?>"
                                    value="1"
                                    <?php checked($isEnabled); ?>
                                >
                                <span class="agentry-switch__track" aria-hidden="true"></span>
                                <span id="agentry_status_label" class="agentry-master-toggle__label">
                                    <?php echo $isEnabled ? esc_html__('Active', 'agentry') : esc_html__('Paused', 'agentry'); ?>
                                </span>
                            </label>
                            <button type="submit" class="agentry-btn-primary"><?php esc_html_e('Save changes', 'agentry'); ?></button>
                        </div>
                    </div>

                    <nav class="agentry-nav" role="tablist" aria-label="<?php esc_attr_e('Plugin sections', 'agentry'); ?>">
                        <button type="button" id="agentry-nav-markdown" class="agentry-nav__tab" role="tab" data-nav="markdown" aria-controls="agentry-panel-markdown" aria-selected="true">
                            <?php esc_html_e('Markdown', 'agentry'); ?>
                        </button>
                        <button type="button" id="agentry-nav-llms" class="agentry-nav__tab" role="tab" data-nav="llms" aria-controls="agentry-panel-llms" aria-selected="false">
                            <?php esc_html_e('llms.txt', 'agentry'); ?>
                        </button>
                        <button type="button" id="agentry-nav-permissions" class="agentry-nav__tab" role="tab" data-nav="permissions" aria-controls="agentry-panel-permissions" aria-selected="false">
                            <?php esc_html_e('Permissions & Cache', 'agentry'); ?>
                        </button>
                        <button type="button" id="agentry-nav-health" class="agentry-nav__tab" role="tab" data-nav="health" aria-controls="agentry-panel-health" aria-selected="false">
                            <span><?php esc_html_e('Health Check', 'agentry'); ?></span>
                            <span id="agentry_nav_health_badge" class="agentry-nav__count" hidden></span>
                        </button>
                    </nav>
                </header>
                <hr class="wp-header-end">

                <?php if ($notice === 'reset') : ?>
                    <div class="notice notice-success is-dismissible">
                        <p><?php esc_html_e('Settings restored to defaults.', 'agentry'); ?></p>
                    </div>
                <?php elseif ($notice === 'purged') : ?>
                    <div class="notice notice-success is-dismissible">
                        <p><?php esc_html_e('AI reading cache cleared.', 'agentry'); ?></p>
                    </div>
                <?php endif; ?>

                <div
                    id="agentry_preview_root"
                    class="agentry-workspace agentry-dependent<?php echo $isEnabled ? '' : ' is-disabled'; ?>"
                    data-dependent-group="enabled"
                    data-home-url="<?php echo esc_url($homeUrl); ?>"
                    data-sitemap-url="<?php echo esc_url(LlmsTxt::resolveSitemapUrl($homeUrl)); ?>"
                    data-site-name="<?php echo esc_attr((string) get_bloginfo('name') ?: 'WordPress Site'); ?>"
                    data-site-desc="<?php echo esc_attr((string) get_bloginfo('description')); ?>"
                    data-md-full="<?php echo esc_attr($sample['full']); ?>"
                    data-md-nofm="<?php echo esc_attr($sample['no_frontmatter']); ?>"
                    data-md-savings="<?php echo esc_attr((string) $sample['savings']); ?>"
                    data-llms-entries="<?php echo esc_attr($sample['llms_sample']); ?>"
                    data-llms-full="<?php echo esc_attr($sample['llms_full_sample']); ?>"
                    data-llms-taxonomies="<?php echo esc_attr((string) wp_json_encode($sample['llms_taxonomies'])); ?>"
                    data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                    data-ajax-action="<?php echo esc_attr(SelfTest::AJAX_ACTION); ?>"
                    data-ajax-nonce="<?php echo esc_attr(wp_create_nonce(SelfTest::NONCE_ACTION)); ?>"
                    data-preview-action="<?php echo esc_attr(self::PREVIEW_AJAX_ACTION); ?>"
                    data-preview-nonce="<?php echo esc_attr(wp_create_nonce(self::PREVIEW_NONCE_ACTION)); ?>"
                    data-msg-running="<?php esc_attr_e('Running loopback checks...', 'agentry'); ?>"
                    data-msg-ready="<?php esc_attr_e('Ready for AI agents', 'agentry'); ?>"
                    data-msg-needs-attention="<?php esc_attr_e('Needs attention', 'agentry'); ?>"
                    data-label-ok="<?php esc_attr_e('200 OK', 'agentry'); ?>"
                    data-label-off="<?php esc_attr_e('Off', 'agentry'); ?>"
                    data-label-copy="<?php esc_attr_e('Copy', 'agentry'); ?>"
                    data-label-copied="<?php esc_attr_e('Copied', 'agentry'); ?>"
                    data-status-pass="<?php esc_attr_e('OK', 'agentry'); ?>"
                    data-status-warn="<?php esc_attr_e('Warn', 'agentry'); ?>"
                    data-status-fail="<?php esc_attr_e('Fail', 'agentry'); ?>"
                >
                    <div id="agentry-panel-markdown" class="agentry-nav-panel" role="tabpanel" aria-labelledby="agentry-nav-markdown" data-nav-panel="markdown">
                        <div class="agentry-grid agentry-grid--split">
                            <?php $this->renderMarkdownTabLeft($options); ?>
                            <?php $this->renderMarkdownPreviewCard($sample); ?>
                        </div>
                    </div>

                    <div id="agentry-panel-llms" class="agentry-nav-panel" role="tabpanel" aria-labelledby="agentry-nav-llms" data-nav-panel="llms" hidden>
                        <div class="agentry-grid agentry-grid--split">
                            <?php $this->renderLlmsTabLeft($options); ?>
                            <?php $this->renderLlmsPreviewCard($homeUrl, $isEnabled && !empty($options['llms_txt_enabled'])); ?>
                        </div>
                    </div>

                    <div id="agentry-panel-permissions" class="agentry-nav-panel" role="tabpanel" aria-labelledby="agentry-nav-permissions" data-nav-panel="permissions" hidden>
                        <div class="agentry-grid agentry-grid--balanced">
                            <?php $this->renderPermissionsLeft($options); ?>
                            <?php $this->renderMaintenanceCard($options); ?>
                        </div>
                    </div>
                </div>
            </form>

            <div id="agentry-panel-health" class="agentry-nav-panel" role="tabpanel" aria-labelledby="agentry-nav-health" data-nav-panel="health" hidden>
                <?php $this->renderHealthPanel(); ?>
            </div>

            <form id="agentry-purge-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::PURGE_ACTION); ?>">
                <?php wp_nonce_field(self::PURGE_ACTION); ?>
            </form>

            <form id="agentry-reset-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::RESET_ACTION); ?>">
                <?php wp_nonce_field(self::RESET_ACTION); ?>
            </form>
        </div>
        <?php
    }

    private function renderBrandMark(): void
    {
        ?>
        <svg class="agentry-brand__mark" viewBox="0 0 256 256" width="34" height="34" aria-hidden="true" focusable="false">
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
        <div class="agentry-stack">
            <section class="agentry-card">
                <div class="agentry-card__head">
                    <div class="agentry-card__head-text">
                        <h2 class="agentry-card__title"><?php esc_html_e('Markdown pages', 'agentry'); ?></h2>
                        <p class="agentry-card__desc"><?php esc_html_e('Serve clean Markdown instead of theme HTML for AI agents and .md URLs.', 'agentry'); ?></p>
                    </div>
                    <?php
                    $this->renderHeaderSwitch(
                        'markdown_enabled',
                        $mdEnabled,
                        'agentry_markdown_enabled',
                        __('Serve pages as Markdown', 'agentry')
                    );
                    ?>
                </div>

                <div class="agentry-card__body agentry-dependent<?php echo $mdEnabled ? '' : ' is-disabled'; ?>" data-dependent-group="markdown">
                    <fieldset class="agentry-fieldset">
                        <legend class="agentry-label"><?php esc_html_e('Included post types', 'agentry'); ?></legend>
                        <div class="agentry-chips">
                            <?php
                            if ($publicTypes === []) {
                                $publicTypes = [
                                    'post' => (object) ['label' => __('Posts', 'agentry')],
                                    'page' => (object) ['label' => __('Pages', 'agentry')],
                                ];
                            }
                            foreach ($publicTypes as $slug => $typeObj) :
                                if ($slug === 'attachment') {
                                    continue;
                                }
                                $label = is_object($typeObj) && isset($typeObj->label) ? (string) $typeObj->label : ucfirst((string) $slug);
                                ?>
                                <label class="agentry-chip">
                                    <input
                                        type="checkbox"
                                        name="<?php echo esc_attr(AGENTRY_OPTION . '[post_types][]'); ?>"
                                        value="<?php echo esc_attr((string) $slug); ?>"
                                        <?php checked(in_array((string) $slug, $selectedTypes, true)); ?>
                                    >
                                    <span class="agentry-chip__check" aria-hidden="true"></span>
                                    <span><?php echo esc_html($label); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="agentry-hint"><?php esc_html_e('Used for Markdown endpoints, /llms.txt, and /llms-full.txt.', 'agentry'); ?></p>
                    </fieldset>

                    <div class="agentry-body-divider agentry-rows">
                        <?php
                        $this->renderToggleRow(
                            'respect_noindex',
                            __('Skip private and noindex pages', 'agentry'),
                            __('Respect password protection, per-post exclusions, and SEO noindex rules.', 'agentry'),
                            !empty($options['respect_noindex']),
                            'agentry_respect_noindex'
                        );
                        ?>
                    </div>
                </div>
            </section>

            <details class="agentry-advanced">
                <summary class="agentry-advanced__summary">
                    <span class="agentry-advanced__title-group">
                        <span class="agentry-advanced__title"><?php esc_html_e('Advanced Markdown options', 'agentry'); ?></span>
                        <span class="agentry-advanced__meta"><?php esc_html_e('Negotiation, frontmatter, comments, and headers', 'agentry'); ?></span>
                    </span>
                </summary>
                <div class="agentry-advanced__body">
                    <p class="agentry-group-label"><?php esc_html_e('Delivery & discovery', 'agentry'); ?></p>
                    <div class="agentry-rows">
                        <?php
                        $this->renderToggleRow(
                            'negotiation_enabled',
                            __('Accept: text/markdown negotiation', 'agentry'),
                            __('Return Markdown directly on canonical URLs when requested by the Accept header.', 'agentry'),
                            !empty($options['negotiation_enabled']),
                            'agentry_negotiation_enabled'
                        );
                        $this->renderToggleRow(
                            'suffix_enabled',
                            __('URL fallbacks (.md and ?format=md)', 'agentry'),
                            __('Allow agents that do not customize headers to append .md or ?format=md.', 'agentry'),
                            !empty($options['suffix_enabled']),
                            'agentry_suffix_enabled'
                        );
                        $this->renderToggleRow(
                            'discovery_headers',
                            __('Discovery Link headers and alternate tag', 'agentry'),
                            __('Advertise /llms.txt and .md URLs via RFC 8288 Link headers and HTML head tags.', 'agentry'),
                            !empty($options['discovery_headers']),
                            'agentry_discovery_headers'
                        );
                        ?>
                    </div>

                    <p class="agentry-group-label agentry-group-label--spaced"><?php esc_html_e('Content & safety', 'agentry'); ?></p>
                    <div class="agentry-rows">
                        <?php
                        $this->renderToggleRow(
                            'include_frontmatter',
                            __('Include YAML frontmatter', 'agentry'),
                            __('Prepend title, canonical URL, dates, author, and taxonomy metadata.', 'agentry'),
                            !empty($options['include_frontmatter']),
                            'agentry_include_frontmatter'
                        );
                        $this->renderToggleRow(
                            'strip_hidden',
                            __('Strip hidden elements', 'agentry'),
                            __('Remove display:none, aria-hidden, and HTML comments to block hidden prompts.', 'agentry'),
                            !empty($options['strip_hidden']),
                            'agentry_strip_hidden'
                        );
                        $this->renderToggleRow(
                            'include_comments',
                            __('Include approved comments', 'agentry'),
                            __('Append reader comments inside a fenced untrusted-UGC section.', 'agentry'),
                            !empty($options['include_comments']),
                            'agentry_include_comments'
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
        <div class="agentry-stack">
            <section class="agentry-card">
                <div class="agentry-card__head">
                    <div class="agentry-card__head-text">
                        <h2 class="agentry-card__title"><?php esc_html_e('Site index (/llms.txt)', 'agentry'); ?></h2>
                        <p class="agentry-card__desc"><?php esc_html_e('Curated Markdown roadmap of your site for AI crawlers.', 'agentry'); ?></p>
                    </div>
                    <?php
                    $this->renderHeaderSwitch(
                        'llms_txt_enabled',
                        $llmsEnabled,
                        'agentry_llms_txt_enabled',
                        __('Publish /llms.txt index', 'agentry')
                    );
                    ?>
                </div>

                <div class="agentry-card__body agentry-dependent<?php echo $llmsEnabled ? '' : ' is-disabled'; ?>" data-dependent-group="llms">
                    <div class="agentry-field">
                        <label class="agentry-label" for="agentry_llms_intro"><?php esc_html_e('Site summary', 'agentry'); ?></label>
                        <textarea
                            id="agentry_llms_intro"
                            class="agentry-textarea"
                            name="<?php echo esc_attr(AGENTRY_OPTION . '[llms_intro]'); ?>"
                            rows="2"
                            maxlength="500"
                            placeholder="<?php echo esc_attr((string) get_bloginfo('description') ?: __('Explain in 1-2 sentences what your site or business does...', 'agentry')); ?>"
                        ><?php echo esc_textarea((string) ($options['llms_intro'] ?? '')); ?></textarea>
                        <p class="agentry-hint"><?php esc_html_e('Shown at the top of /llms.txt. Leave empty to use the site tagline.', 'agentry'); ?></p>
                    </div>

                    <fieldset class="agentry-field agentry-field--divider agentry-fieldset">
                        <legend class="agentry-label"><?php esc_html_e('Included taxonomies', 'agentry'); ?></legend>
                        <input type="hidden" name="<?php echo esc_attr(AGENTRY_OPTION . '[llms_taxonomies][]'); ?>" value="">
                        <div class="agentry-chips">
                            <?php
                            if ($publicTaxonomies === []) {
                                $publicTaxonomies = [
                                    'category' => (object) ['label' => __('Categories', 'agentry')],
                                    'post_tag' => (object) ['label' => __('Tags', 'agentry')],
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
                                <label class="agentry-chip">
                                    <input
                                        type="checkbox"
                                        name="<?php echo esc_attr(AGENTRY_OPTION . '[llms_taxonomies][]'); ?>"
                                        value="<?php echo esc_attr((string) $slug); ?>"
                                        <?php checked(in_array((string) $slug, $selectedTaxonomies, true)); ?>
                                    >
                                    <span class="agentry-chip__check" aria-hidden="true"></span>
                                    <span><?php echo esc_html($label); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="agentry-hint"><?php esc_html_e('Optional. Lists public taxonomy archive links (e.g., Categories, Tags) inside /llms.txt.', 'agentry'); ?></p>
                    </fieldset>

                    <div class="agentry-field agentry-field--divider">
                        <label class="agentry-label" for="agentry_llms_max_items"><?php esc_html_e('Max entries', 'agentry'); ?></label>
                        <input
                            type="number"
                            id="agentry_llms_max_items"
                            class="agentry-input agentry-input--compact"
                            name="<?php echo esc_attr(AGENTRY_OPTION . '[llms_max_items]'); ?>"
                            value="<?php echo esc_attr((string) ($options['llms_max_items'] ?? 50)); ?>"
                            min="5"
                            max="200"
                            step="1"
                        >
                        <p class="agentry-hint"><?php esc_html_e('5–200 entries (default: 50). Pages come first (by Page Order), then recently updated posts, split evenly across post types.', 'agentry'); ?></p>
                    </div>
                </div>
            </section>

            <section class="agentry-card">
                <div class="agentry-card__head">
                    <div class="agentry-card__head-text">
                        <label class="agentry-card__title" for="agentry_llms_extra_markdown"><?php esc_html_e('Additional Markdown', 'agentry'); ?></label>
                        <p class="agentry-card__desc"><?php esc_html_e('Optional custom Markdown added before the ## Optional section of /llms.txt.', 'agentry'); ?></p>
                    </div>
                </div>

                <div class="agentry-card__body agentry-dependent<?php echo $llmsEnabled ? '' : ' is-disabled'; ?>" data-dependent-group="llms">
                    <textarea
                        id="agentry_llms_extra_markdown"
                        class="agentry-textarea agentry-textarea--code"
                        name="<?php echo esc_attr(AGENTRY_OPTION . '[llms_extra_markdown]'); ?>"
                        rows="4"
                        maxlength="4000"
                        placeholder="<?php echo esc_attr("## Resources\n- [Pricing](https://example.com/pricing): Plans and billing"); ?>"
                    ><?php echo esc_textarea((string) ($options['llms_extra_markdown'] ?? '')); ?></textarea>
                </div>
            </section>

            <section class="agentry-card">
                <div class="agentry-card__head agentry-card__head--solo">
                    <div class="agentry-card__head-text">
                        <h2 class="agentry-card__title"><?php esc_html_e('Full content archive (/llms-full.txt)', 'agentry'); ?></h2>
                        <p class="agentry-card__desc"><?php esc_html_e('Serve all eligible posts in a single Markdown document. Best for small or medium sites.', 'agentry'); ?></p>
                    </div>
                    <?php
                    $this->renderHeaderSwitch(
                        'llms_full_enabled',
                        !empty($options['llms_full_enabled']),
                        'agentry_llms_full_enabled',
                        __('Publish /llms-full.txt', 'agentry')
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
        <div class="agentry-stack">
            <section class="agentry-card">
                <div class="agentry-card__head">
                    <div class="agentry-card__head-text">
                        <h2 class="agentry-card__title"><?php esc_html_e('AI usage signals', 'agentry'); ?></h2>
                        <p class="agentry-card__desc"><?php esc_html_e('Declare AI usage preferences via Content-Signal HTTP headers without touching robots.txt.', 'agentry'); ?></p>
                    </div>
                    <?php
                    $this->renderHeaderSwitch(
                        'content_signal_enabled',
                        $signalsEnabled,
                        'agentry_content_signal_enabled',
                        __('Send Content-Signal HTTP header', 'agentry')
                    );
                    ?>
                </div>

                <div class="agentry-card__body agentry-card__body--rows agentry-dependent<?php echo $signalsEnabled ? '' : ' is-disabled'; ?>" data-dependent-group="signals">
                    <div class="agentry-rows">
                        <?php
                        $this->renderSignalRow(
                            'signal_search',
                            __('AI search indexing', 'agentry'),
                            __('Allow AI search engines to index and link to your content.', 'agentry'),
                            'search',
                            (string) ($options['signal_search'] ?? 'yes') === 'yes'
                        );
                        $this->renderSignalRow(
                            'signal_ai_input',
                            __('Live answers and citations', 'agentry'),
                            __('Allow AI assistants to quote your pages in live answers.', 'agentry'),
                            'ai-input',
                            (string) ($options['signal_ai_input'] ?? 'yes') === 'yes'
                        );
                        $this->renderSignalRow(
                            'signal_ai_train',
                            __('Model training', 'agentry'),
                            __('Allow your content to be used for training AI models.', 'agentry'),
                            'ai-train',
                            (string) ($options['signal_ai_train'] ?? 'no') === 'yes'
                        );
                        ?>
                    </div>
                </div>

                <div class="agentry-card__foot agentry-signal-foot">
                    <span class="agentry-group-label agentry-signal-foot__label"><?php esc_html_e('HTTP header', 'agentry'); ?></span>
                    <code
                        id="agentry_signal_preview"
                        data-disabled-label="<?php esc_attr_e('Content-Signal header disabled', 'agentry'); ?>"
                    ><?php
                        echo $signalHeader !== ''
                            ? esc_html('Content-Signal: ' . $signalHeader)
                            : esc_html__('Content-Signal header disabled', 'agentry');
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
        <div class="agentry-stack">
            <section class="agentry-card">
                <div class="agentry-card__head">
                    <div class="agentry-card__head-text">
                        <h2 class="agentry-card__title"><?php esc_html_e('Cache', 'agentry'); ?></h2>
                        <p class="agentry-card__desc"><?php esc_html_e('Markdown and /llms.txt transients refresh automatically on post updates.', 'agentry'); ?></p>
                    </div>
                </div>

                <div class="agentry-card__body">
                    <div class="agentry-field">
                        <label class="agentry-label" for="agentry_cache_ttl"><?php esc_html_e('Cache TTL (seconds)', 'agentry'); ?></label>
                        <input
                            type="number"
                            id="agentry_cache_ttl"
                            class="agentry-input agentry-input--compact"
                            name="<?php echo esc_attr(AGENTRY_OPTION . '[cache_ttl]'); ?>"
                            value="<?php echo esc_attr((string) ($options['cache_ttl'] ?? 3600)); ?>"
                            min="0"
                            max="86400"
                            step="60"
                        >
                        <p class="agentry-hint"><?php esc_html_e('Default: 3600 (1 hour). 0 disables caching.', 'agentry'); ?></p>
                    </div>
                </div>

                <div class="agentry-card__foot agentry-card__foot--actions">
                    <button type="submit" form="agentry-purge-form" class="agentry-btn-secondary">
                        <?php esc_html_e('Clear cache', 'agentry'); ?>
                    </button>
                </div>
            </section>

            <section
                class="agentry-card"
                data-transfer
                data-version="<?php echo esc_attr(AGENTRY_VERSION); ?>"
                data-msg-exported="<?php esc_attr_e('Settings exported to JSON.', 'agentry'); ?>"
                data-msg-imported="<?php esc_attr_e('Settings loaded into preview. Click "Save changes" to apply.', 'agentry'); ?>"
                data-msg-invalid="<?php esc_attr_e('Invalid Agentry JSON file.', 'agentry'); ?>"
            >
                <div class="agentry-card__head">
                    <div class="agentry-card__head-text">
                        <h2 class="agentry-card__title"><?php esc_html_e('Settings backup', 'agentry'); ?></h2>
                        <p class="agentry-card__desc"><?php esc_html_e('Export or import your plugin configuration as JSON.', 'agentry'); ?></p>
                    </div>
                </div>

                <div class="agentry-card__body">
                    <div class="agentry-maintenance__actions">
                        <button type="button" class="agentry-btn-secondary" data-export-json>
                            <?php esc_html_e('Export JSON', 'agentry'); ?>
                        </button>
                        <button type="button" class="agentry-btn-secondary" data-import-json>
                            <?php esc_html_e('Import JSON', 'agentry'); ?>
                        </button>
                        <input type="file" accept="application/json,.json" data-import-file hidden>
                    </div>
                    <p class="agentry-transfer__status" data-transfer-status hidden></p>
                </div>
            </section>

            <section class="agentry-card agentry-card--danger">
                <div class="agentry-card__head agentry-card__head--solo">
                    <div class="agentry-card__head-text">
                        <h2 class="agentry-card__title"><?php esc_html_e('Reset settings', 'agentry'); ?></h2>
                        <p class="agentry-card__desc"><?php esc_html_e('Restore every option to its factory default.', 'agentry'); ?></p>
                    </div>
                    <button
                        type="submit"
                        form="agentry-reset-form"
                        class="agentry-btn-danger-outline"
                        data-confirm-reset="<?php esc_attr_e('Restore all Agentry settings to defaults?', 'agentry'); ?>"
                    >
                        <?php esc_html_e('Reset to defaults', 'agentry'); ?>
                    </button>
                </div>
            </section>
        </div>
        <?php
    }

    private function renderHealthPanel(): void
    {
        ?>
        <section class="agentry-card">
            <div class="agentry-card__head">
                <div class="agentry-card__head-text">
                    <h2 class="agentry-card__title"><?php esc_html_e('Live endpoint diagnostics', 'agentry'); ?></h2>
                    <p class="agentry-card__desc"><?php esc_html_e('Send real loopback HTTP requests to check content negotiation, fallbacks, and page-cache isolation.', 'agentry'); ?></p>
                </div>
                <button type="button" id="agentry_run_selftest" class="agentry-btn-primary">
                    <?php esc_html_e('Run check', 'agentry'); ?>
                </button>
            </div>

            <div id="agentry_selftest_results" class="agentry-card__body">
                <div class="agentry-health-empty">
                    <p><?php esc_html_e('Test live responses for HTML, Markdown, and /llms.txt.', 'agentry'); ?></p>
                    <ul class="agentry-health-list">
                        <li class="agentry-health-row">
                            <span class="agentry-health-row__title"><?php esc_html_e('Human visitors receive HTML', 'agentry'); ?></span>
                            <p class="agentry-health-row__detail"><?php esc_html_e('Verify your homepage resolves cleanly with HTTP 200.', 'agentry'); ?></p>
                        </li>
                        <li class="agentry-health-row">
                            <span class="agentry-health-row__title"><?php esc_html_e('Agents receive Markdown (Accept: text/markdown)', 'agentry'); ?></span>
                            <p class="agentry-health-row__detail"><?php esc_html_e('Ensure your CDN or web server preserves Vary: Accept and Content-Signal headers.', 'agentry'); ?></p>
                        </li>
                        <li class="agentry-health-row">
                            <span class="agentry-health-row__title"><?php esc_html_e('Fallback endpoint (?format=md / .md)', 'agentry'); ?></span>
                            <p class="agentry-health-row__detail"><?php esc_html_e('Check rewrite rules or exclude ?format=md from static page caching.', 'agentry'); ?></p>
                        </li>
                        <li class="agentry-health-row">
                            <span class="agentry-health-row__title"><?php esc_html_e('/llms.txt index availability', 'agentry'); ?></span>
                            <p class="agentry-health-row__detail"><?php esc_html_e('Enable /llms.txt to provide agents with a curated index of your site.', 'agentry'); ?></p>
                        </li>
                    </ul>
                    <button type="button" class="agentry-btn-secondary" data-run-selftest>
                        <?php esc_html_e('Run check', 'agentry'); ?>
                    </button>
                </div>
            </div>
        </section>
        <?php
    }

    /**
     * @param array{full: string, no_frontmatter: string, url: string, path: string, savings: int, items: array<int, array{id: int, title: string, path: string}>, llms_sample: string, llms_taxonomies: array<string, array{label: string, lines: array<int, string>}>} $sample
     */
    private function renderMarkdownPreviewCard(array $sample): void
    {
        $samplePath = $sample['path'];
        $items = $sample['items'];
        ?>
        <aside class="agentry-preview-col">
            <div class="agentry-preview-sheet">
                <div class="agentry-preview-sheet__head">
                    <span class="agentry-preview-sheet__title"><?php esc_html_e('Markdown preview', 'agentry'); ?></span>
                    <div class="agentry-preview-metrics">
                        <span id="agentry_inspector_tokens" class="agentry-token-count"></span>
                        <span id="agentry_inspector_savings" class="agentry-savings-pill" hidden></span>
                    </div>
                </div>

                <div class="agentry-endpoint-bar">
                    <?php if (count($items) > 1) : ?>
                        <select id="agentry_preview_post_select" class="agentry-endpoint-select" aria-label="<?php esc_attr_e('Preview page', 'agentry'); ?>">
                            <?php foreach ($items as $item) : ?>
                                <option value="<?php echo esc_attr((string) $item['id']); ?>">
                                    GET <?php echo esc_html($item['path']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php else : ?>
                        <code class="agentry-endpoint-path">GET <?php echo esc_html($samplePath); ?></code>
                    <?php endif; ?>
                    <div class="agentry-endpoint-actions">
                        <button type="button" class="agentry-tool-btn" data-copy-target="agentry_preview_md_code"><?php esc_html_e('Copy', 'agentry'); ?></button>
                        <a id="agentry_preview_md_open" class="agentry-tool-link" href="<?php echo esc_url($sample['url']); ?>" target="_blank" rel="noopener noreferrer">
                            <?php esc_html_e('Open', 'agentry'); ?>
                        </a>
                    </div>
                </div>
                <pre id="agentry_preview_md_code" class="agentry-doc-view"></pre>
            </div>
        </aside>
        <?php
    }

    private function renderLlmsPreviewCard(string $homeUrl, bool $isActive): void
    {
        ?>
        <aside class="agentry-preview-col">
            <div class="agentry-preview-sheet">
                <div class="agentry-preview-sheet__head">
                    <span class="agentry-preview-sheet__title"><?php esc_html_e('/llms.txt preview', 'agentry'); ?></span>
                    <span id="agentry_llms_status_badge" class="agentry-token-count">
                        <?php echo $isActive ? esc_html__('200 OK', 'agentry') : esc_html__('Off', 'agentry'); ?>
                    </span>
                </div>

                <div class="agentry-endpoint-bar">
                    <select id="agentry_preview_llms_select" class="agentry-endpoint-select" aria-label="<?php esc_attr_e('Preview file', 'agentry'); ?>">
                        <option value="index">GET /llms.txt</option>
                        <option value="full">GET /llms-full.txt</option>
                    </select>
                    <div class="agentry-endpoint-actions">
                        <button type="button" class="agentry-tool-btn" data-copy-target="agentry_preview_llms_code"><?php esc_html_e('Copy', 'agentry'); ?></button>
                        <a id="agentry_preview_llms_open" class="agentry-tool-link" href="<?php echo esc_url(rtrim($homeUrl, '/') . '/llms.txt'); ?>" target="_blank" rel="noopener noreferrer">
                            <?php esc_html_e('Open', 'agentry'); ?>
                        </a>
                    </div>
                </div>
                <pre id="agentry_preview_llms_code" class="agentry-doc-view"></pre>
            </div>
        </aside>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     * @return array{full: string, no_frontmatter: string, url: string, path: string, savings: int}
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
     * @return array{full: string, no_frontmatter: string, url: string, path: string, savings: int, items: array<int, array{id: int, title: string, path: string}>, llms_sample: string, llms_full_sample: string, llms_taxonomies: array<string, array{label: string, lines: array<int, string>}>}
     */
    private function samplePreviewData(array $options): array
    {
        $homeUrl = home_url('/');
        $sampleUrl = rtrim($homeUrl, '/') . '/index.md';
        $samplePath = '/index.md';
        $full = '';
        $noFm = '';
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
                'category' => (object) ['label' => __('Categories', 'agentry')],
                'post_tag' => (object) ['label' => __('Tags', 'agentry')],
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
        $name = AGENTRY_OPTION . '[' . $key . ']';
        ?>
        <label class="agentry-switch" for="<?php echo esc_attr($id); ?>" aria-label="<?php echo esc_attr($ariaLabel); ?>">
            <input type="hidden" name="<?php echo esc_attr($name); ?>" value="0">
            <input
                type="checkbox"
                id="<?php echo esc_attr($id); ?>"
                name="<?php echo esc_attr($name); ?>"
                value="1"
                <?php checked($checked); ?>
            >
            <span class="agentry-switch__track" aria-hidden="true"></span>
        </label>
        <?php
    }

    private function renderSignalRow(string $key, string $title, string $description, string $directive, bool $checked): void
    {
        $name = AGENTRY_OPTION . '[' . $key . ']';
        $id = 'agentry_' . $key;
        ?>
        <div class="agentry-row">
            <label class="agentry-row__info" for="<?php echo esc_attr($id); ?>">
                <span class="agentry-row__title">
                    <?php echo esc_html($title); ?>
                    <code class="agentry-row__tag"><?php echo esc_html($directive); ?></code>
                </span>
                <span class="agentry-row__desc"><?php echo esc_html($description); ?></span>
            </label>
            <label class="agentry-switch" for="<?php echo esc_attr($id); ?>">
                <input type="hidden" name="<?php echo esc_attr($name); ?>" value="no">
                <input
                    type="checkbox"
                    id="<?php echo esc_attr($id); ?>"
                    name="<?php echo esc_attr($name); ?>"
                    value="yes"
                    data-signal-switch="<?php echo esc_attr($key); ?>"
                    <?php checked($checked); ?>
                >
                <span class="agentry-switch__track" aria-hidden="true"></span>
            </label>
        </div>
        <?php
    }

    private function renderToggleRow(string $key, string $title, string $description, bool $checked, string $id): void
    {
        $name = AGENTRY_OPTION . '[' . $key . ']';
        ?>
        <div class="agentry-row">
            <label class="agentry-row__info" for="<?php echo esc_attr($id); ?>">
                <span class="agentry-row__title"><?php echo esc_html($title); ?></span>
                <span class="agentry-row__desc"><?php echo esc_html($description); ?></span>
            </label>
            <label class="agentry-switch" for="<?php echo esc_attr($id); ?>">
                <input type="hidden" name="<?php echo esc_attr($name); ?>" value="0">
                <input
                    type="checkbox"
                    id="<?php echo esc_attr($id); ?>"
                    name="<?php echo esc_attr($name); ?>"
                    value="1"
                    <?php checked($checked); ?>
                >
                <span class="agentry-switch__track" aria-hidden="true"></span>
            </label>
        </div>
        <?php
    }
}
