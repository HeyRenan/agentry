<?php

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

(static function (): void {
    $cleanupSite = static function (): void {
        global $wpdb;

        delete_option('agentry_settings');
        delete_option('agentry_cache_version');

        if (function_exists('delete_post_meta_by_key')) {
            delete_post_meta_by_key('_agentry_exclude');
        }

        if (isset($wpdb) && is_object($wpdb) && isset($wpdb->options)) {
            $mdLike = $wpdb->esc_like('_transient_agentry_md_') . '%';
            $mdTimeoutLike = $wpdb->esc_like('_transient_timeout_agentry_md_') . '%';
            $llmsLike = $wpdb->esc_like('_transient_agentry_llms_') . '%';
            $llmsTimeoutLike = $wpdb->esc_like('_transient_timeout_agentry_llms_') . '%';

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of plugin transients.
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
                    $mdLike,
                    $mdTimeoutLike,
                    $llmsLike,
                    $llmsTimeoutLike
                )
            );
        }
    };

    if (is_multisite() && function_exists('get_sites')) {
        $siteIds = get_sites(['fields' => 'ids', 'number' => 0]);
        foreach ($siteIds as $siteId) {
            switch_to_blog((int) $siteId);
            $cleanupSite();
            restore_current_blog();
        }
        return;
    }

    $cleanupSite();
})();
