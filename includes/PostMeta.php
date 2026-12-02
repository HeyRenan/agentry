<?php

declare(strict_types=1);

namespace SiteToAgents;

if (!defined('ABSPATH')) {
    exit;
}

final class PostMeta
{
    private const NONCE_ACTION = 'sta_post_meta_save';
    private const NONCE_NAME = 'sta_post_meta_nonce';

    public function register(): void
    {
        add_action('add_meta_boxes', [$this, 'addMetaBox']);
        add_action('save_post', [$this, 'saveMetaBox']);
        add_filter('post_row_actions', [$this, 'addRowAction'], 10, 2);
        add_filter('page_row_actions', [$this, 'addRowAction'], 10, 2);
    }

    /**
     * @param array<string, string> $actions
     * @return array<string, string>
     */
    public function addRowAction(array $actions, \WP_Post $post): array
    {
        if ($post->post_status !== 'publish' || $post->post_password !== '') {
            return $actions;
        }

        $options = Options::get();
        if (empty($options['enabled']) || empty($options['markdown_enabled'])) {
            return $actions;
        }

        $allowedTypes = is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'];
        if (!in_array($post->post_type, $allowedTypes, true)) {
            return $actions;
        }

        if (!empty($options['respect_noindex']) && Options::isPostNoindex((int) $post->ID)) {
            return $actions;
        }

        $permalink = get_permalink($post);
        if (!is_string($permalink) || $permalink === '') {
            return $actions;
        }

        $mdUrl = !empty($options['suffix_enabled'])
            ? MarkdownEndpoint::markdownUrlFor($permalink)
            : add_query_arg('format', 'md', $permalink);

        $actions['site_to_agents_md'] = sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            esc_url($mdUrl),
            esc_html__('Markdown', 'site-to-agents')
        );

        return $actions;
    }

    public function addMetaBox(): void
    {
        $options = Options::get();
        if (empty($options['enabled'])) {
            return;
        }

        $postTypes = is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'];
        foreach ($postTypes as $postType) {
            add_meta_box(
                'site-to-agents-meta',
                __('Site to Agents', 'site-to-agents'),
                [$this, 'renderMetaBox'],
                $postType,
                'side',
                'default'
            );
        }
    }

    public function renderMetaBox(\WP_Post $post): void
    {
        wp_nonce_field(self::NONCE_ACTION, self::NONCE_NAME);
        $excluded = get_post_meta((int) $post->ID, '_sta_exclude', true) === '1';
        $options = Options::get();
        ?>
        <p>
            <label>
                <input type="checkbox" name="sta_exclude" value="1" <?php checked($excluded, true); ?>>
                <?php esc_html_e('Exclude from Markdown & llms.txt', 'site-to-agents'); ?>
            </label>
        </p>
        <?php
        if ($post->post_status === 'publish' && !$excluded && !empty($options['markdown_enabled'])) {
            $permalink = get_permalink($post);
            if (is_string($permalink) && $permalink !== '') {
                $mdUrl = !empty($options['suffix_enabled'])
                    ? MarkdownEndpoint::markdownUrlFor($permalink)
                    : add_query_arg('format', 'md', $permalink);
                ?>
                <p>
                    <a href="<?php echo esc_url($mdUrl); ?>" target="_blank" rel="noopener noreferrer">
                        <?php esc_html_e('View Markdown version', 'site-to-agents'); ?> &#8599;
                    </a>
                </p>
                <?php
            }
        }
    }

    public function saveMetaBox(int $postId): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (wp_is_post_revision($postId)) {
            return;
        }

        if (!isset($_POST[self::NONCE_NAME]) || !is_string($_POST[self::NONCE_NAME])) {
            return;
        }

        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[self::NONCE_NAME])), self::NONCE_ACTION)) {
            return;
        }

        if (!current_user_can('edit_post', $postId)) {
            return;
        }

        $newExcluded = isset($_POST['sta_exclude']) && $_POST['sta_exclude'] === '1';
        $prevExcluded = get_post_meta($postId, '_sta_exclude', true) === '1';

        if ($newExcluded) {
            update_post_meta($postId, '_sta_exclude', '1');
        } else {
            delete_post_meta($postId, '_sta_exclude');
        }

        if ($newExcluded !== $prevExcluded) {
            Options::invalidatePostCache($postId);
        }
    }
}
