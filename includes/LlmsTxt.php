<?php

declare(strict_types=1);

namespace SiteToAgents;

if (!defined('ABSPATH')) {
    exit;
}

final class LlmsTxt
{
    public function register(): void
    {
        add_action('parse_request', [$this, 'handleLlmsRequest'], 0);
        add_action('created_term', [Options::class, 'invalidateLlmsCache']);
        add_action('edited_term', [Options::class, 'invalidateLlmsCache']);
        add_action('delete_term', [Options::class, 'invalidateLlmsCache']);
    }

    public function handleLlmsRequest(\WP $wp): void
    {
        $options = Options::get();
        if (empty($options['enabled'])) {
            return;
        }

        $requestUri = Options::serverString('REQUEST_URI', '/');
        $path = Options::normalizeRequestPath($requestUri, home_url('/'));

        $isIndex = $path === '/llms.txt' && !empty($options['llms_txt_enabled']);
        $isFull = $path === '/llms-full.txt' && !empty($options['llms_full_enabled']);

        if (!$isIndex && !$isFull) {
            return;
        }

        $ttl = (int) ($options['cache_ttl'] ?? 3600);
        $cacheKey = Options::llmsCacheKey($isFull);

        if ($ttl > 0) {
            $cached = get_transient($cacheKey);
            if (is_string($cached) && $cached !== '') {
                $this->outputMarkdown($cached, $options);
            }
        }

        $siteMeta = [
            'name'        => (string) get_bloginfo('name'),
            'description' => (string) get_bloginfo('description'),
            'home_url'    => home_url('/'),
        ];

        $posts = $this->queryEligiblePosts($options);
        if ($isFull) {
            $output = self::buildFull($options, $posts, $siteMeta);
        } else {
            $grouped = $this->groupPostsByType($posts);
            $taxonomyGroups = $this->queryEligibleTaxonomies($options);
            $output = self::buildIndex($options, $grouped, $siteMeta, $taxonomyGroups);
        }

        if ($ttl > 0) {
            set_transient($cacheKey, $output, $ttl);
        }

        $this->outputMarkdown($output, $options);
    }

    /**
     * Build the /llms.txt Markdown index document.
     *
     * @param array<string, mixed> $options
     * @param array<string, array{label: string, posts: array<int, \WP_Post>}> $groupedPosts
     * @param array{name?: string, description?: string, home_url?: string} $siteMeta
     * @param array<int, array{label: string, terms: array<int, array{name: string, url: string, description: string}>}> $taxonomyGroups
     */
    public static function buildIndex(
        array $options,
        array $groupedPosts,
        array $siteMeta,
        array $taxonomyGroups = []
    ): string
    {
        $siteName = trim((string) ($siteMeta['name'] ?? '')) ?: 'WordPress Site';
        $homeUrl = rtrim((string) ($siteMeta['home_url'] ?? '/'), '/');
        $customIntro = trim((string) ($options['llms_intro'] ?? ''));
        $siteDesc = trim((string) ($siteMeta['description'] ?? ''));
        $intro = $customIntro !== '' ? $customIntro : $siteDesc;

        $lines = ['# ' . $siteName, ''];
        if ($intro !== '') {
            $lines[] = '> ' . preg_replace('/\R+/', ' ', $intro);
            $lines[] = '';
        }

        $lines[] = '## Discovery';
        $lines[] = '';
        $lines[] = '- [Site Homepage](' . $homeUrl . '/)';
        $lines[] = '- [XML Sitemap](' . $homeUrl . '/wp-sitemap.xml)';
        if (!empty($options['llms_full_enabled'])) {
            $lines[] = '- [Full Content Archive](' . $homeUrl . '/llms-full.txt)';
        }
        $lines[] = '';

        foreach ($groupedPosts as $group) {
            $groupPosts = $group['posts'] ?? [];
            if ($groupPosts === []) {
                continue;
            }
            $label = trim((string) ($group['label'] ?? 'Content'));
            $lines[] = '## ' . $label;
            $lines[] = '';

            foreach ($groupPosts as $post) {
                if (!$post instanceof \WP_Post) {
                    continue;
                }
                $permalink = get_permalink($post);
                if (!is_string($permalink) || $permalink === '') {
                    continue;
                }
                $target = !empty($options['markdown_enabled']) && !empty($options['suffix_enabled'])
                    ? MarkdownEndpoint::markdownUrlFor($permalink)
                    : $permalink;
                $title = html_entity_decode(wp_strip_all_tags((string) get_the_title($post)), ENT_QUOTES, 'UTF-8');
                $summary = self::summaryFor($post);

                $entry = sprintf('- [%s](%s)', $title !== '' ? $title : $permalink, $target);
                if ($summary !== '') {
                    $entry .= ': ' . $summary;
                }
                $lines[] = $entry;
            }

            $lines[] = '';
        }

        foreach ($taxonomyGroups as $taxGroup) {
            $terms = $taxGroup['terms'] ?? [];
            if ($terms === []) {
                continue;
            }
            $label = trim((string) ($taxGroup['label'] ?? 'Topics'));
            $lines[] = '## ' . $label;
            $lines[] = '';

            foreach ($terms as $term) {
                $name = trim((string) ($term['name'] ?? ''));
                $url = trim((string) ($term['url'] ?? ''));
                if ($url === '') {
                    continue;
                }
                $desc = trim((string) ($term['description'] ?? ''));
                $entry = sprintf('- [%s](%s)', $name !== '' ? $name : $url, $url);
                if ($desc !== '') {
                    $entry .= ': ' . $desc;
                }
                $lines[] = $entry;
            }

            $lines[] = '';
        }

        $extraMarkdown = trim((string) ($options['llms_extra_markdown'] ?? ''));
        if ($extraMarkdown !== '') {
            $lines[] = $extraMarkdown;
            $lines[] = '';
        }

        $output = trim(implode("\n", $lines)) . "\n";
        $filtered = apply_filters('site_to_agents_llms_txt', $output, $options);

        return is_string($filtered) ? $filtered : $output;
    }

    /**
     * Build the /llms-full.txt concatenated Markdown corpus.
     *
     * @param array<string, mixed> $options
     * @param array<int, \WP_Post> $posts
     * @param array{name?: string, description?: string, home_url?: string} $siteMeta
     */
    public static function buildFull(array $options, array $posts, array $siteMeta): string
    {
        $siteName = trim((string) ($siteMeta['name'] ?? '')) ?: 'WordPress Site';
        $chunks = ['# ' . $siteName . ' — Full Content'];

        foreach ($posts as $post) {
            if (!$post instanceof \WP_Post) {
                continue;
            }
            $md = MarkdownEndpoint::renderPostMarkdown($post, $options);
            if ($md !== '') {
                $chunks[] = trim($md);
            }
        }

        $output = implode("\n\n---\n\n", $chunks) . "\n";
        $filtered = apply_filters('site_to_agents_llms_full_txt', $output, $options);

        return is_string($filtered) ? $filtered : $output;
    }

    /**
     * @param array<string, mixed> $options
     * @return array<int, \WP_Post>
     */
    private function queryEligiblePosts(array $options): array
    {
        if (!function_exists('get_posts')) {
            return [];
        }

        $postTypes = is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'];
        $maxItems = max(5, min(200, (int) ($options['llms_max_items'] ?? 50)));

        $raw = get_posts([
            'post_type'      => $postTypes,
            'post_status'    => 'publish',
            'posts_per_page' => min(250, $maxItems + 20),
            'orderby'        => 'modified',
            'order'          => 'DESC',
            'has_password'   => false,
            'no_found_rows'  => true,
        ]);

        if (!is_array($raw)) {
            return [];
        }

        $eligible = [];
        foreach ($raw as $post) {
            if (!$post instanceof \WP_Post || $post->post_password !== '') {
                continue;
            }
            if (!empty($options['respect_noindex']) && Options::isPostNoindex((int) $post->ID)) {
                continue;
            }
            $eligible[] = $post;
            if (count($eligible) >= $maxItems) {
                break;
            }
        }

        return $eligible;
    }

    /**
     * @param array<string, mixed> $options
     * @return array<int, array{label: string, terms: array<int, array{name: string, url: string, description: string}>}>
     */
    private function queryEligibleTaxonomies(array $options): array
    {
        $taxonomies = is_array($options['llms_taxonomies'] ?? null) ? $options['llms_taxonomies'] : [];
        if ($taxonomies === [] || !function_exists('get_terms') || !function_exists('get_term_link')) {
            return [];
        }

        $maxItems = max(5, min(200, (int) ($options['llms_max_items'] ?? 50)));
        $groups = [];

        foreach ($taxonomies as $taxonomy) {
            if (!is_string($taxonomy) || $taxonomy === '' || $taxonomy === 'post_format') {
                continue;
            }

            $terms = get_terms([
                'taxonomy'   => $taxonomy,
                'hide_empty' => true,
                'number'     => $maxItems,
                'orderby'    => 'count',
                'order'      => 'DESC',
            ]);
            if (is_wp_error($terms) || !is_array($terms) || $terms === []) {
                continue;
            }

            $taxObj = function_exists('get_taxonomy') ? get_taxonomy($taxonomy) : null;
            $label = ($taxObj && isset($taxObj->labels->name))
                ? (string) $taxObj->labels->name
                : ucfirst($taxonomy);

            $termItems = [];
            foreach ($terms as $term) {
                if (!is_object($term)) {
                    continue;
                }
                $termUrl = get_term_link($term, $taxonomy);
                if (is_wp_error($termUrl) || !is_string($termUrl) || $termUrl === '') {
                    continue;
                }
                $name = html_entity_decode(wp_strip_all_tags((string) ($term->name ?? '')), ENT_QUOTES, 'UTF-8');
                $cleanDesc = wp_strip_all_tags(strip_shortcodes((string) ($term->description ?? '')), true);
                if (mb_strlen($cleanDesc) > 140) {
                    $cleanDesc = rtrim(mb_substr($cleanDesc, 0, 137)) . '...';
                }

                $termItems[] = [
                    'name'        => $name,
                    'url'         => $termUrl,
                    'description' => $cleanDesc,
                ];
            }

            if ($termItems !== []) {
                $groups[] = [
                    'label' => $label,
                    'terms' => $termItems,
                ];
            }
        }

        return $groups;
    }

    /**
     * @param array<int, \WP_Post> $posts
     * @return array<string, array{label: string, posts: array<int, \WP_Post>}>
     */
    private function groupPostsByType(array $posts): array
    {
        $grouped = [];

        foreach ($posts as $post) {
            $type = $post->post_type;
            if (!isset($grouped[$type])) {
                $typeObj = function_exists('get_post_type_object') ? get_post_type_object($type) : null;
                $label = ($typeObj && isset($typeObj->labels->name))
                    ? (string) $typeObj->labels->name
                    : ucfirst($type);

                $grouped[$type] = [
                    'label' => $label,
                    'posts' => [],
                ];
            }
            $grouped[$type]['posts'][] = $post;
        }

        return $grouped;
    }

    private static function summaryFor(\WP_Post $post): string
    {
        $raw = $post->post_excerpt !== '' ? $post->post_excerpt : $post->post_content;
        $clean = wp_strip_all_tags(strip_shortcodes((string) $raw), true);
        if (mb_strlen($clean) > 140) {
            return rtrim(mb_substr($clean, 0, 137)) . '...';
        }

        return $clean;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function outputMarkdown(string $content, array $options): never
    {
        $etag = '"' . md5($content) . '"';
        $ttl = (int) ($options['cache_ttl'] ?? 3600);
        $isLoggedIn = function_exists('is_user_logged_in') && is_user_logged_in();
        $cacheControl = DiscoveryHeaders::buildCacheControlHeader($ttl, !$isLoggedIn);

        if (Options::etagMatches($etag, Options::serverString('HTTP_IF_NONE_MATCH', ''))) {
            status_header(304);
            header('ETag: ' . $etag);
            header('X-Site-To-Agents: 1');
            header('X-Robots-Tag: noindex', true);
            header('Cache-Control: ' . $cacheControl, true);
            exit;
        }

        $tokens = HtmlToMarkdown::estimateTokens($content);
        status_header(200);
        header('Content-Type: text/markdown; charset=utf-8');
        header('X-Markdown-Tokens: ' . $tokens);
        header('X-Site-To-Agents: 1');
        header('ETag: ' . $etag);
        header('X-Robots-Tag: noindex', true);
        header('Cache-Control: ' . $cacheControl, true);

        $signal = DiscoveryHeaders::buildContentSignalHeader($options);
        if ($signal !== '') {
            header('Content-Signal: ' . $signal);
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw text/markdown response; HTML escaping corrupts Markdown syntax.
        echo $content;
        exit;
    }
}
