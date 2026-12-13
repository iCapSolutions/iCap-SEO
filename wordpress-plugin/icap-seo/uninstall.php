<?php
/**
 * Uninstall handler. WordPress only loads this file on a real "Delete" from
 * the Plugins screen (never on mere deactivation), and only after confirming
 * WP_UNINSTALL_PLUGIN itself - the guard below is a defense-in-depth check
 * against direct access, not the primary safeguard.
 *
 * Scope: this clears connection/operational state (the registration token,
 * site token, and site ID that let this install talk to the iCap SEO
 * service, plus the scan-results caches derived from them), the IndexNow
 * key and setting, redirects, the 404 log, Local SEO details, dismissed
 * notifications, and the review request's start date and per-user answers -
 * state that is useless without the plugin and would otherwise sit in wp_options forever.
 *
 * It intentionally does NOT delete per-post SEO postmeta (meta descriptions,
 * canonical URLs, JSON-LD schema, content/readability drafts, remediation
 * history) - that's user-approved content applied to their pages, not
 * plugin-internal state, and deleting it site-wide on uninstall would be a
 * bigger, less reversible action than removing a settings row. Saved scores
 * from the on-site checks are removed: they're derived, and can be re-run.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$icap_seo_settings = get_option('icap_seo_settings', []);
$icap_seo_site_id = is_array($icap_seo_settings) ? (string) ($icap_seo_settings['site_id'] ?? '') : '';

if ($icap_seo_site_id !== '') {
    delete_transient(sprintf('icap_seo_scores_%s', md5($icap_seo_site_id)));
    delete_transient(sprintf('icap_seo_performance_%s', md5($icap_seo_site_id)));
}

delete_transient('icap_seo_local_robots_txt');
delete_transient('icap_seo_inbound_link_index');
delete_option('icap_seo_bulk_alt_drafts');
delete_transient('icap_seo_bulk_alt_counts');
delete_option('icap_seo_settings');
delete_option('icap_seo_indexnow_key');
delete_option('icap_seo_indexnow_enabled');
delete_option('icap_seo_redirects');
delete_option('icap_seo_404_log');
delete_option('icap_seo_404_log_rate');
delete_option('icap_seo_local_business');
delete_option('icap_seo_dismissed_notifications');
delete_option('icap_seo_local_last_check');
delete_option('icap_seo_first_used');
delete_option('icap_seo_scan_continuation');
wp_clear_scheduled_hook('icap_seo_continue_scan');
delete_option('icap_seo_scan_retry');
wp_clear_scheduled_hook('icap_seo_retry_full_scan');
delete_metadata('user', 0, '_icap_seo_review_prompt', '', true);
delete_post_meta_by_key('_icap_seo_local_score');
