<?php

declare(strict_types=1);

namespace SiteToAgents;

if (!defined('ABSPATH')) {
    exit;
}

final class Options
{
    public const SIGNAL_VALUES = ['yes', 'no'];

    /**
     * Return default plugin options.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        $base = [
            'enabled'                => true,
            'markdown_enabled'       => true,
            'negotiation_enabled'    => true,
            'suffix_enabled'         => true,
            'include_frontmatter'    => true,
            'strip_hidden'           => true,
            'include_comments'       => false,
            'post_types'             => ['post', 'page'],
            'respect_noindex'        => true,
            'cache_ttl'              => 3600,
            'llms_txt_enabled'       => true,
            'llms_full_enabled'      => false,
            'llms_intro'             => '',
            'llms_max_items'         => 50,
            'content_signal_enabled' => true,
            'signal_ai_train'        => 'no',
            'signal_search'          => 'yes',
            'signal_ai_input'        => 'yes',
            'discovery_headers'      => true,
        ];

        $filtered = apply_filters('site_to_agents_defaults', $base);

        return is_array($filtered) ? array_merge($base, $filtered) : $base;
    }

    /**
     * Retrieve sanitized plugin options merged with defaults.
     *
     * @return array<string, mixed>
     */
    public static function get(): array
    {
        $saved = get_option(SITE_TO_AGENTS_OPTION, null);
        $options = (is_array($saved) && $saved !== []) ? self::sanitize($saved) : self::defaults();
        $filtered = apply_filters('site_to_agents_options', $options);

        if (is_array($filtered) && $filtered !== $options) {
            return self::sanitize($filtered);
        }

        return $options;
    }

    /**
     * Sanitize and normalize plugin options.
     *
     * @return array<string, mixed>
     */
    public static function sanitize(mixed $input): array
    {
        $defaults = self::defaults();

        if (!is_array($input)) {
            return $defaults;
        }

        $postTypes = self::sanitizePostTypes($input['post_types'] ?? null, (array) $defaults['post_types']);

        return [
            'enabled'                => self::sanitizeBool($input, 'enabled', (bool) $defaults['enabled']),
            'markdown_enabled'       => self::sanitizeBool($input, 'markdown_enabled', (bool) $defaults['markdown_enabled']),
            'negotiation_enabled'    => self::sanitizeBool($input, 'negotiation_enabled', (bool) $defaults['negotiation_enabled']),
            'suffix_enabled'         => self::sanitizeBool($input, 'suffix_enabled', (bool) $defaults['suffix_enabled']),
            'include_frontmatter'    => self::sanitizeBool($input, 'include_frontmatter', (bool) $defaults['include_frontmatter']),
            'strip_hidden'           => self::sanitizeBool($input, 'strip_hidden', (bool) $defaults['strip_hidden']),
            'include_comments'       => self::sanitizeBool($input, 'include_comments', (bool) $defaults['include_comments']),
            'post_types'             => $postTypes,
            'respect_noindex'        => self::sanitizeBool($input, 'respect_noindex', (bool) $defaults['respect_noindex']),
            'cache_ttl'              => self::clampInt($input['cache_ttl'] ?? null, 0, 86400, (int) $defaults['cache_ttl']),
            'llms_txt_enabled'       => self::sanitizeBool($input, 'llms_txt_enabled', (bool) $defaults['llms_txt_enabled']),
            'llms_full_enabled'      => self::sanitizeBool($input, 'llms_full_enabled', (bool) $defaults['llms_full_enabled']),
            'llms_intro'             => self::sanitizeTextarea($input['llms_intro'] ?? null, 500),
            'llms_max_items'         => self::clampInt($input['llms_max_items'] ?? null, 5, 200, (int) $defaults['llms_max_items']),
            'content_signal_enabled' => self::sanitizeBool($input, 'content_signal_enabled', (bool) $defaults['content_signal_enabled']),
            'signal_ai_train'        => self::sanitizeEnum($input['signal_ai_train'] ?? null, self::SIGNAL_VALUES, (string) $defaults['signal_ai_train']),
            'signal_search'          => self::sanitizeEnum($input['signal_search'] ?? null, self::SIGNAL_VALUES, (string) $defaults['signal_search']),
            'signal_ai_input'        => self::sanitizeEnum($input['signal_ai_input'] ?? null, self::SIGNAL_VALUES, (string) $defaults['signal_ai_input']),
            'discovery_headers'      => self::sanitizeBool($input, 'discovery_headers', (bool) $defaults['discovery_headers']),
        ];
    }

    /**
     * Quick one-click presets for common AI reading & Content-Signal policies.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function presets(): array
    {
        return [
            'search-rag' => [
                'label'                  => __('Search & Answers', 'site-to-agents'),
                'description'            => __('Serve Markdown & /llms.txt for AI search and citations, while signaling no AI training.', 'site-to-agents'),
                'badge'                  => __('Recommended', 'site-to-agents'),
                'icon'                   => 'dashicons-shield-alt',
                'enabled'                => true,
                'markdown_enabled'       => true,
                'negotiation_enabled'    => true,
                'suffix_enabled'         => true,
                'llms_txt_enabled'       => true,
                'llms_full_enabled'      => false,
                'content_signal_enabled' => true,
                'signal_ai_train'        => 'no',
                'signal_search'          => 'yes',
                'signal_ai_input'        => 'yes',
                'discovery_headers'      => true,
            ],
            'open' => [
                'label'                  => __('Fully Open', 'site-to-agents'),
                'description'            => __('Expose Markdown, /llms.txt, and /llms-full.txt with open search, citation, and training signals.', 'site-to-agents'),
                'badge'                  => '',
                'icon'                   => 'dashicons-yes-alt',
                'enabled'                => true,
                'markdown_enabled'       => true,
                'negotiation_enabled'    => true,
                'suffix_enabled'         => true,
                'llms_txt_enabled'       => true,
                'llms_full_enabled'      => true,
                'content_signal_enabled' => true,
                'signal_ai_train'        => 'yes',
                'signal_search'          => 'yes',
                'signal_ai_input'        => 'yes',
                'discovery_headers'      => true,
            ],
            'markdown-only' => [
                'label'                  => __('Markdown Only', 'site-to-agents'),
                'description'            => __('Serve clean Markdown on your URLs without publishing /llms.txt or Content-Signal headers.', 'site-to-agents'),
                'badge'                  => '',
                'icon'                   => 'dashicons-media-text',
                'enabled'                => true,
                'markdown_enabled'       => true,
                'negotiation_enabled'    => true,
                'suffix_enabled'         => true,
                'llms_txt_enabled'       => false,
                'llms_full_enabled'      => false,
                'content_signal_enabled' => false,
                'discovery_headers'      => true,
            ],
        ];
    }

    /**
     * Return O(1) cache-busting version token.
     */
    public static function cacheVersion(): string
    {
        $version = get_option(SITE_TO_AGENTS_CACHE_VERSION_OPTION, '1');

        return is_scalar($version) && (string) $version !== '' ? (string) $version : '1';
    }

    /**
     * Bump cache version token to invalidate transient caches without scanning wp_options.
     */
    public static function bumpCacheVersion(): void
    {
        update_option(SITE_TO_AGENTS_CACHE_VERSION_OPTION, (string) time() . '-' . wp_rand(100, 999), true);
    }

    /**
     * Check whether a post is excluded via plugin meta or major SEO plugins' noindex flags.
     */
    public static function isPostNoindex(int $postId): bool
    {
        if ($postId <= 0 || !function_exists('get_post_meta')) {
            return false;
        }

        if (get_post_meta($postId, '_sta_exclude', true) === '1') {
            return true;
        }

        if ((string) get_post_meta($postId, '_yoast_wpseo_meta-robots-noindex', true) === '1') {
            return true;
        }

        $rankMath = get_post_meta($postId, 'rank_math_robots', true);
        if (is_array($rankMath) && in_array('noindex', $rankMath, true)) {
            return true;
        }
        if (is_string($rankMath) && str_contains($rankMath, 'noindex')) {
            return true;
        }

        if (strtolower((string) get_post_meta($postId, '_seopress_robots_index', true)) === 'yes') {
            return true;
        }

        $aioseo = get_post_meta($postId, '_aioseo_robots_noindex', true);
        if ($aioseo === '1' || $aioseo === 1 || $aioseo === true) {
            return true;
        }

        return false;
    }

    /**
     * Strip query string and WordPress subdirectory prefix to yield a clean leading-slash path.
     */
    public static function normalizeRequestPath(string $requestUri, string $homeUrl): string
    {
        $rawPath = (string) (wp_parse_url($requestUri, PHP_URL_PATH) ?: '/');
        $basePath = (string) (wp_parse_url($homeUrl, PHP_URL_PATH) ?: '');
        $basePath = rtrim($basePath, '/');

        if ($basePath !== '' && str_starts_with($rawPath, $basePath)) {
            $rest = substr($rawPath, strlen($basePath));
            if ($rest === '' || str_starts_with($rest, '/')) {
                $rawPath = $rest === '' ? '/' : $rest;
            }
        }

        return '/' . ltrim($rawPath, '/');
    }

    /**
     * Read and sanitize a scalar HTTP server header or request URI value.
     */
    public static function serverString(string $key, string $fallback = ''): string
    {
        if (!isset($_SERVER[$key]) || !is_string($_SERVER[$key])) {
            return $fallback;
        }

        return sanitize_text_field(wp_unslash($_SERVER[$key]));
    }

    /**
     * @param array<int, string> $fallback
     * @return array<int, string>
     */
    private static function sanitizePostTypes(mixed $value, array $fallback): array
    {
        if (!is_array($value)) {
            return $fallback;
        }

        $allowed = function_exists('get_post_types')
            ? array_keys(get_post_types(['public' => true], 'names'))
            : ['post', 'page'];

        $clean = [];
        foreach ($value as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $key = sanitize_key((string) $item);
            if ($key === '' || $key === 'attachment') {
                continue;
            }
            if ($allowed === [] || in_array($key, $allowed, true)) {
                $clean[$key] = $key;
            }
        }

        return $clean !== [] ? array_values($clean) : ['post', 'page'];
    }

    private static function scalarString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function sanitizeTextarea(mixed $value, int $maxLen): string
    {
        $clean = sanitize_textarea_field(self::scalarString($value));

        return mb_substr($clean, 0, $maxLen);
    }

    /**
     * @param array<int, string> $allowed
     */
    private static function sanitizeEnum(mixed $value, array $allowed, string $fallback): string
    {
        $clean = sanitize_key(self::scalarString($value));

        return in_array($clean, $allowed, true) ? $clean : $fallback;
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function sanitizeBool(array $input, string $key, bool $fallback): bool
    {
        if (!array_key_exists($key, $input)) {
            return $fallback;
        }

        $value = $input[$key];
        if (is_bool($value)) {
            return $value;
        }
        if (is_scalar($value)) {
            $normalized = strtolower(trim((string) $value));
            if (in_array($normalized, ['0', 'false', 'off', 'no', ''], true)) {
                return false;
            }
            if (in_array($normalized, ['1', 'true', 'on', 'yes'], true)) {
                return true;
            }
        }

        return !empty($value);
    }

    private static function clampInt(mixed $value, int $min, int $max, int $fallback): int
    {
        if (!is_scalar($value) || !is_numeric((string) $value)) {
            return $fallback;
        }

        return max($min, min($max, (int) $value));
    }
}
