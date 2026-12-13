<?php

if (!defined('ABSPATH')) {
    exit;
}

class ICap_SEO_Service_Client
{
    private const SETTINGS_OPTION_KEY = 'icap_seo_settings';
    private const CONTENT_SCORES_CACHE_TTL_SECONDS = 120;
    // Daily GSC/GA4 data changes slowly and both sources already carry their own 1-3 day
    // reporting lag - a longer TTL than content scores avoids hitting the API on every
    // dashboard page load without making the tab noticeably stale.
    private const SEO_PERFORMANCE_CACHE_TTL_SECONDS = 1800;
    // The service caches page positions for 6 hours too; Search Console data moves daily.
    private const PAGE_POSITIONS_CACHE_TTL_SECONDS = 6 * HOUR_IN_SECONDS;
    // How long a cached billing state is trusted on dashboard loads before it's re-read, so an
    // upgrade or a lapse shows up without anyone clicking Check Billing Status.
    private const BILLING_STATE_MAX_AGE_SECONDS = 900;
    // Billing states that include Premium: an active subscription, or one whose renewal payment
    // is still being retried.
    private const PREMIUM_BILLING_STATES = ['active', 'past_due'];
    // Pages a full scan didn't reach in one request, scanned afterwards in the background.
    public const SCAN_CONTINUATION_OPTION = 'icap_seo_scan_continuation';
    public const SCAN_CONTINUATION_HOOK = 'icap_seo_continue_scan';
    // Small enough that one batch finishes well inside the service's request time limit.
    private const SCAN_CONTINUATION_BATCH_SIZE = 5;
    // Each run stops starting new batches after this long, then schedules the next run. Kept
    // short because many hosts stop PHP requests at 30 seconds; the queue is saved after every
    // batch, so a run cut off mid-batch only repeats that batch.
    public const SCAN_CONTINUATION_SECONDS_PER_RUN = 20;
    // A full scan covers up to 1,000 pages (200 batches of 5); stops a runaway loop.
    private const SCAN_CONTINUATION_MAX_ROUNDS = 260;
    private const SCAN_CONTINUATION_MAX_FAILURES = 3;
    // Stops WP-Cron and the open Overview page from scanning the same batch at once.
    private const SCAN_CONTINUATION_LOCK = 'icap_seo_scan_continuation_lock';
    // A full scan the service couldn't start because the site was busy (maintenance mode,
    // rate limiting, an overloaded host), retried in the background after 5, 10, 20 and
    // 40 minutes.
    public const SCAN_RETRY_OPTION = 'icap_seo_scan_retry';
    public const SCAN_RETRY_HOOK = 'icap_seo_retry_full_scan';
    private const SCAN_RETRY_MAX_ATTEMPTS = 4;
    private const SCAN_RETRY_FIRST_DELAY = 5 * MINUTE_IN_SECONDS;

    private ?array $content_scores_index_cache = null;
    // Error code from the most recent service response, so the admin page can
    // show one clear message for codes that any route can return.
    private string $last_error_code = '';
    private array $latest_content_scores_meta = [
        'scan_id' => '',
        'scan_tier' => '',
        'scan_layers' => [
            'executed' => [],
            'premium_locked' => [],
        ],
        'item_count' => 0,
        'source' => 'unknown',
    ];

    public function get_connection_settings(): array
    {
        $saved = get_option(self::SETTINGS_OPTION_KEY, []);
        if (!is_array($saved)) {
            $saved = [];
        }
        $default_api_base_url = '';
        if (defined('ICAP_SEO_DEFAULT_API_BASE_URL')) {
            $default_api_base_url = esc_url_raw((string) ICAP_SEO_DEFAULT_API_BASE_URL);
        }
        if ($default_api_base_url === '') {
            $default_api_base_url = 'https://api.icapsolutions.com';
        }

        $settings = array_merge(
            [
                'api_base_url' => $default_api_base_url,
                'site_id' => '',
                'site_token' => '',
                'registration_token' => '',
                'last_scan_id' => '',
                'last_sync_at' => '',
                'last_billing_state' => '',
                'last_billing_checked_at' => '',
                'ai_credits_remaining' => 0,
                'ai_credits_checked_at' => '',
                'ai_credit_pricing' => self::default_ai_credit_pricing(),
            ],
            $saved
        );
        // The service address is fixed (overridable only with the ICAP_SEO_DEFAULT_API_BASE_URL
        // constant), not a stored setting, so requests always go to the documented service.
        $settings['api_base_url'] = $default_api_base_url;

        return $settings;
    }

    /**
     * How AI actions are priced, as last reported by the service: fixed whole credits per
     * action, or metered from real AI cost (fractional credits). Until the service reports
     * it, assume the fixed prices.
     */
    public static function default_ai_credit_pricing(): array
    {
        return [
            'metered' => false,
            'minimum_credits' => 1.0,
            'estimates' => [],
        ];
    }

    /**
     * Credit balances and charges can be fractional (to 4 places) once pricing is metered.
     */
    public static function normalize_credit_amount($value): float
    {
        return is_numeric($value) ? round(max(0.0, (float) $value), 4) : 0.0;
    }

    private static function normalize_ai_credit_pricing($raw): array
    {
        $pricing = self::default_ai_credit_pricing();
        if (!is_array($raw)) {
            return $pricing;
        }
        $pricing['metered'] = !empty($raw['metered']);
        if (isset($raw['minimum_credits']) && is_numeric($raw['minimum_credits'])) {
            $pricing['minimum_credits'] = self::normalize_credit_amount($raw['minimum_credits']);
        }
        if (isset($raw['estimates']) && is_array($raw['estimates'])) {
            foreach ($raw['estimates'] as $generator => $credits) {
                $generator = sanitize_key((string) $generator);
                if ($generator !== '' && is_numeric($credits)) {
                    $pricing['estimates'][$generator] = self::normalize_credit_amount($credits);
                }
            }
        }

        return $pricing;
    }

    public function update_connection_settings(array $partial_settings): void
    {
        $current = $this->get_connection_settings();
        $updated = array_merge($current, $partial_settings);
        update_option(self::SETTINGS_OPTION_KEY, $updated);
    }
    public function get_site_score_snapshot(bool $allow_live_fetch = true): array
    {
        $scores = self::rows_for_site_score($this->get_content_scores_overview($allow_live_fetch));

        $sum = 0;
        $count = 0;
        foreach ($scores as $row) {
            // Posts the scan service hasn't scored have no numeric score.
            if (isset($row['icap_score_numeric']) && is_numeric($row['icap_score_numeric'])) {
                $sum += (int) $row['icap_score_numeric'];
                $count++;
            }
        }

        if ($count > 0) {
            return [
                'score' => $count > 0 ? sprintf('%d/100', (int) round($sum / $count)) : null,
                'last_scan' => $this->get_connection_settings()['last_sync_at'] ?: (ICap_SEO_Local_Checks::last_check_time() ?: 'Unknown'),
                'status' => 'Connected',
            ];
        }

        $status_message = $this->is_api_connection_configured() ? 'Connected (awaiting scan data)' : 'Not connected';
        return [
            'score' => null,
            'last_scan' => null,
            'status' => $status_message,
        ];
    }

    public function get_recommendation_preview(): array
    {
        return [
            'items' => [],
            'source' => 'placeholder',
        ];
    }

    public function is_api_connection_configured_public(): bool
    {
        return $this->is_api_connection_configured();
    }

    /**
     * Whether this site has Premium: full-site scans and scores, the outside-in checks, and
     * AI credits. (Google Search Console and Analytics reports are free for registered sites.)
     * Read from the cached billing state; the service enforces the same rule on its side.
     */
    public function is_premium(): bool
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return false;
        }

        return in_array((string) $settings['last_billing_state'], self::PREMIUM_BILLING_STATES, true);
    }

    private function premium_required_result(): array
    {
        return [
            'success' => false,
            'error' => [
                'code' => 'premium_required',
                'message' => 'This feature needs an active Premium subscription.',
            ],
        ];
    }

    public function refresh_billing_state_if_stale(): void
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return;
        }

        $now = strtotime(current_time('mysql'));
        $checked_at = $settings['last_billing_checked_at'] !== '' ? strtotime((string) $settings['last_billing_checked_at']) : false;
        if ($checked_at !== false && ($now - $checked_at) < self::BILLING_STATE_MAX_AGE_SECONDS) {
            return;
        }

        $result = $this->get_subscription_status(true);
        if (!$result['success']) {
            // Keep the last known state, but don't retry on every page load while the service
            // is unreachable.
            $this->update_connection_settings([
                'last_billing_checked_at' => current_time('mysql'),
            ]);
        }
    }

    public function get_content_score_for_post(int $post_id): array
    {
        if (!$this->is_premium()) {
            return $this->build_local_score_data($post_id);
        }

        $scores_index = $this->get_content_scores_index();
        if (isset($scores_index[$post_id])) {
            return $scores_index[$post_id];
        }
        return $this->build_local_score_data($post_id);
    }

    /**
     * The score Content Scores shows for a post, without contacting the service:
     * the last full scan's score when that scan covered the post, else the saved
     * on-site check score.
     *
     * @return array{score: ?int, source: string, partial: bool, content_key: string} source is scan, local or none.
     */
    public function get_saved_content_score(int $post_id): array
    {
        if ($this->is_premium()) {
            foreach ($this->get_content_scores_overview(false) as $row) {
                if ((int) ($row['id'] ?? 0) === $post_id && ($row['source'] ?? '') === 'api' && isset($row['icap_score_numeric']) && is_numeric($row['icap_score_numeric'])) {
                    return [
                        'score' => (int) $row['icap_score_numeric'],
                        'source' => 'scan',
                        'partial' => false,
                        'content_key' => isset($row['content_key']) ? (string) $row['content_key'] : sprintf('post_%d', $post_id),
                    ];
                }
            }
        }

        $local = ICap_SEO_Local_Checks::stored_score($post_id);

        return [
            'score' => $local,
            'source' => $local !== null ? 'local' : 'none',
            'partial' => ICap_SEO_Local_Checks::stored_score_is_partial($post_id),
            'content_key' => sprintf('post_%d', $post_id),
        ];
    }

    /**
     * Rows for the Content Scores table. Pages a service scan didn't reach are added with
     * their on-site result, so Check all pages covers them on Premium sites too.
     */
    public function get_content_scores_overview(bool $allow_live_fetch = true): array
    {
        $rows = $this->load_content_scores($allow_live_fetch);
        $has_service_rows = in_array('api', array_column($rows, 'source'), true);
        if (!$has_service_rows) {
            return $rows;
        }

        $service_post_ids = array_map('intval', array_column($rows, 'id'));
        foreach ($this->build_local_rows() as $local_row) {
            if (!in_array($local_row['id'], $service_post_ids, true)) {
                $rows[] = $local_row;
            }
        }

        return $rows;
    }

    /**
     * Rows behind a site-wide score. Service and on-site scores use different formulas, so
     * a site with service scans is scored from those alone.
     */
    public static function rows_for_site_score(array $rows): array
    {
        $service_rows = array_filter($rows, static fn(array $row): bool => ($row['source'] ?? '') === 'api');

        return !empty($service_rows) ? array_values($service_rows) : $rows;
    }

    private function load_content_scores(bool $allow_live_fetch): array
    {
        $settings = $this->get_connection_settings();
        $site_id = $settings['site_id'];
        $cache_key = $site_id !== '' ? sprintf('icap_seo_scores_%s', md5($site_id)) : '';

        if ($cache_key !== '' && !$allow_live_fetch) {
            $cached = get_transient($cache_key);
            if (is_array($cached)) {
                if (array_key_exists('rows', $cached) && is_array($cached['rows'])) {
                    if (isset($cached['meta']) && is_array($cached['meta'])) {
                        $this->latest_content_scores_meta = $this->normalize_content_scores_meta($cached['meta']);
                    } else {
                        $this->latest_content_scores_meta = $this->build_content_scores_meta(
                            '',
                            '',
                            [],
                            count($cached['rows']),
                            'cache'
                        );
                    }
                    return $cached['rows'];
                }

                $this->latest_content_scores_meta = $this->build_content_scores_meta(
                    '',
                    '',
                    [],
                    count($cached),
                    'cache_legacy'
                );
                return $cached;
            }
        }

        if ($allow_live_fetch) {
            $api_rows = $this->fetch_content_scores_from_api();
            if (($this->latest_content_scores_meta['source'] ?? '') === 'api') {
                $this->update_connection_settings([
                    'last_sync_at' => current_time('mysql'),
                ]);

                if ($cache_key !== '') {
                    set_transient(
                        $cache_key,
                        [
                            'rows' => $api_rows,
                            'meta' => $this->latest_content_scores_meta,
                        ],
                        self::CONTENT_SCORES_CACHE_TTL_SECONDS
                    );
                }

                return $api_rows;
            }
            if (($this->latest_content_scores_meta['source'] ?? '') === 'premium_required' && $cache_key !== '') {
                // Scan results are a Premium feature, so don't keep showing old ones.
                delete_transient($cache_key);
            }
        }
        if ($cache_key !== '' && $allow_live_fetch) {
            $cached = get_transient($cache_key);
            if (is_array($cached)) {
                if (array_key_exists('rows', $cached) && is_array($cached['rows'])) {
                    if (isset($cached['meta']) && is_array($cached['meta'])) {
                        $this->latest_content_scores_meta = $this->normalize_content_scores_meta($cached['meta']);
                    } else {
                        $this->latest_content_scores_meta = $this->build_content_scores_meta(
                            '',
                            '',
                            [],
                            count($cached['rows']),
                            'cache_fallback'
                        );
                    }
                    return $cached['rows'];
                }

                $this->latest_content_scores_meta = $this->build_content_scores_meta(
                    '',
                    '',
                    [],
                    count($cached),
                    'cache_legacy'
                );
                return $cached;
            }
        }
        $rows = $this->build_local_rows();
        $this->latest_content_scores_meta = $this->build_content_scores_meta(
            '',
            '',
            [],
            count($rows),
            'placeholder'
        );

        return $rows;
    }

    private function build_local_rows(): array
    {
        $posts = get_posts([
            'post_type' => ['post', 'page'],
            'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
            'posts_per_page' => ICap_SEO_Local_Checks::MAX_PAGES,
            'orderby' => 'modified',
            'order' => 'DESC',
            'update_post_term_cache' => false,
        ]);

        $rows = [];

        foreach ($posts as $post) {
            $score_data = $this->build_local_score_data((int) $post->ID);
            $rows[] = [
                'id' => (int) $post->ID,
                'content_key' => sprintf('post_%d', (int) $post->ID),
                'title' => get_the_title($post),
                'type' => (string) $post->post_type,
                'status' => (string) $post->post_status,
                'edit_link' => get_edit_post_link((int) $post->ID, ''),
                'icap_score' => $score_data['icap_score'],
                'icap_score_numeric' => $score_data['icap_score_numeric'],
                'google_coverage_state' => '',
                'google_clicks' => null,
                'google_position' => null,
                'google_sessions' => null,
                'google_engagement_rate' => null,
                'source' => $score_data['icap_score_numeric'] !== null ? 'local' : 'placeholder',
                'local_partial' => $score_data['local_partial'],
            ];
        }

        return $rows;
    }

    public function get_content_score_detail(string $content_key, bool $allow_live_fetch = true): array
    {
        if (!$allow_live_fetch) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'live_fetch_disabled',
                    'message' => 'Live content detail fetch is disabled for this request.',
                ],
            ];
        }

        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        if (!$this->is_premium()) {
            return $this->premium_required_result();
        }

        $resolved_content_key = sanitize_text_field(trim($content_key));
        if ($resolved_content_key === '') {
            return [
                'success' => false,
                'error' => [
                    'code' => 'validation_error',
                    'message' => 'Content key is required.',
                ],
            ];
        }

        $result = $this->api_request(
            'GET',
            sprintf(
                '/v1/sites/%s/content-scores/%s',
                rawurlencode((string) $settings['site_id']),
                rawurlencode($resolved_content_key)
            )
        );
        if (!$result['success']) {
            return $result;
        }

        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        $category_scores = [];
        if (isset($data['category_scores']) && is_array($data['category_scores'])) {
            foreach ($data['category_scores'] as $category => $value) {
                $category_key = sanitize_key((string) $category);
                if ($category_key === '') {
                    continue;
                }
                $category_scores[$category_key] = (int) $value;
            }
        }

        $issues = [];
        if (isset($data['issues']) && is_array($data['issues'])) {
            foreach ($data['issues'] as $issue) {
                if (!is_array($issue)) {
                    continue;
                }
                $issues[] = [
                    'issue_code' => isset($issue['issue_code']) ? sanitize_key((string) $issue['issue_code']) : '',
                    'severity' => isset($issue['severity']) ? sanitize_key((string) $issue['severity']) : 'medium',
                    'description' => isset($issue['description']) ? sanitize_text_field((string) $issue['description']) : '',
                    'recommended_fix' => isset($issue['recommended_fix']) ? sanitize_text_field((string) $issue['recommended_fix']) : '',
                    'estimated_effort' => isset($issue['estimated_effort']) ? sanitize_key((string) $issue['estimated_effort']) : '',
                ];
            }
        }

        $history = [];
        if (isset($data['history']) && is_array($data['history'])) {
            foreach ($data['history'] as $history_row) {
                if (!is_array($history_row)) {
                    continue;
                }
                $history[] = [
                    'scan_id' => isset($history_row['scan_id']) ? sanitize_text_field((string) $history_row['scan_id']) : '',
                    'scored_at' => isset($history_row['scored_at']) ? sanitize_text_field((string) $history_row['scored_at']) : '',
                    'overall_score' => isset($history_row['overall_score']) ? (int) $history_row['overall_score'] : 0,
                ];
            }
        }

        // Nullable and only ever passed through when the API actually included it - a
        // tenant with no Google connection (or a run that skipped this URL) must never
        // see a fabricated verification value.
        $google_verification = null;
        if (isset($data['google_verification']) && is_array($data['google_verification'])) {
            $google_verification = [
                'coverage_state' => isset($data['google_verification']['coverage_state'])
                    ? sanitize_text_field((string) $data['google_verification']['coverage_state']) : '',
                'verdict' => isset($data['google_verification']['verdict'])
                    ? sanitize_text_field((string) $data['google_verification']['verdict']) : '',
                'last_crawl_time' => isset($data['google_verification']['last_crawl_time'])
                    ? sanitize_text_field((string) $data['google_verification']['last_crawl_time']) : '',
                'checked_at' => isset($data['google_verification']['checked_at'])
                    ? sanitize_text_field((string) $data['google_verification']['checked_at']) : '',
                // Google's own link to this page in Search Console's URL Inspection.
                'inspection_link' => isset($data['google_verification']['inspection_link'])
                    && strpos((string) $data['google_verification']['inspection_link'], 'https://search.google.com/search-console/inspect?') === 0
                    ? esc_url_raw((string) $data['google_verification']['inspection_link']) : '',
            ];
        }

        // Same nullable, only-when-present handling as google_verification above.
        // clicks/impressions are whole counts; ctr/position are genuine fractional
        // values (a (float) cast, not (int), or a ~3% CTR would silently become 0).
        $google_performance = null;
        if (isset($data['google_performance']) && is_array($data['google_performance'])) {
            $google_performance = [
                'clicks' => isset($data['google_performance']['clicks']) ? (int) $data['google_performance']['clicks'] : 0,
                'impressions' => isset($data['google_performance']['impressions']) ? (int) $data['google_performance']['impressions'] : 0,
                'ctr' => isset($data['google_performance']['ctr']) ? (float) $data['google_performance']['ctr'] : 0.0,
                'position' => isset($data['google_performance']['position']) ? (float) $data['google_performance']['position'] : 0.0,
            ];
        }

        // Same nullable, only-when-present handling as google_verification/google_performance
        // above. sessions/page_views are whole counts; engagement_rate/avg_session_duration
        // are genuine fractional values.
        $google_analytics = null;
        if (isset($data['google_analytics']) && is_array($data['google_analytics'])) {
            $google_analytics = [
                'sessions' => isset($data['google_analytics']['sessions']) ? (int) $data['google_analytics']['sessions'] : 0,
                'page_views' => isset($data['google_analytics']['page_views']) ? (int) $data['google_analytics']['page_views'] : 0,
                'engagement_rate' => isset($data['google_analytics']['engagement_rate']) ? (float) $data['google_analytics']['engagement_rate'] : 0.0,
                'avg_session_duration' => isset($data['google_analytics']['avg_session_duration']) ? (float) $data['google_analytics']['avg_session_duration'] : 0.0,
            ];
        }

        $result['data'] = [
            'content_key' => isset($data['content_key']) ? sanitize_text_field((string) $data['content_key']) : $resolved_content_key,
            'wp_post_id' => isset($data['wp_post_id']) ? (int) $data['wp_post_id'] : 0,
            'title' => isset($data['title']) ? sanitize_text_field((string) $data['title']) : '',
            'post_type' => isset($data['post_type']) ? sanitize_key((string) $data['post_type']) : '',
            'status' => isset($data['status']) ? sanitize_key((string) $data['status']) : '',
            'permalink' => isset($data['permalink']) ? esc_url_raw((string) $data['permalink']) : '',
            'overall_score' => isset($data['overall_score']) ? (int) $data['overall_score'] : 0,
            'last_scored_at' => isset($data['last_scored_at']) ? sanitize_text_field((string) $data['last_scored_at']) : '',
            'category_scores' => $category_scores,
            'issues' => $issues,
            'history' => $history,
            'google_verification' => $google_verification,
            'google_performance' => $google_performance,
            'google_analytics' => $google_analytics,
        ];

        return $result;
    }

    public function get_content_remediation_preview(string $content_key, array $approved_issue_codes = [], bool $allow_live_fetch = true): array
    {
        if (!$allow_live_fetch) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'live_fetch_disabled',
                    'message' => 'Live remediation preview fetch is disabled for this request.',
                ],
            ];
        }

        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        $resolved_content_key = sanitize_text_field(trim($content_key));
        if ($resolved_content_key === '') {
            return [
                'success' => false,
                'error' => [
                    'code' => 'validation_error',
                    'message' => 'Content key is required.',
                ],
            ];
        }

        $payload = [];
        $normalized_issue_codes = $this->normalize_approved_issue_codes($approved_issue_codes);
        if (!empty($normalized_issue_codes)) {
            $payload['approved_issue_codes'] = $normalized_issue_codes;
        }

        $result = $this->api_request(
            'POST',
            sprintf(
                '/v1/sites/%s/content-scores/%s/remediation-preview',
                rawurlencode((string) $settings['site_id']),
                rawurlencode($resolved_content_key)
            ),
            $payload
        );
        if (!$result['success']) {
            return $result;
        }

        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        $proposed_changes = [];
        if (isset($data['proposed_changes']) && is_array($data['proposed_changes'])) {
            foreach ($data['proposed_changes'] as $change_row) {
                if (!is_array($change_row)) {
                    continue;
                }
                $target = isset($change_row['target']) && is_array($change_row['target']) ? $change_row['target'] : [];
                $proposed_changes[] = [
                    'change_id' => isset($change_row['change_id']) ? sanitize_text_field((string) $change_row['change_id']) : '',
                    'issue_code' => isset($change_row['issue_code']) ? sanitize_key((string) $change_row['issue_code']) : '',
                    'severity' => isset($change_row['severity']) ? sanitize_key((string) $change_row['severity']) : 'medium',
                    'summary' => isset($change_row['summary']) ? sanitize_text_field((string) $change_row['summary']) : '',
                    'estimated_effort' => isset($change_row['estimated_effort']) ? sanitize_key((string) $change_row['estimated_effort']) : '',
                    'requires_editor_review' => !empty($change_row['requires_editor_review']),
                    'target' => [
                        'content_key' => isset($target['content_key']) ? sanitize_text_field((string) $target['content_key']) : '',
                        'wp_post_id' => isset($target['wp_post_id']) ? (int) $target['wp_post_id'] : 0,
                    ],
                ];
            }
        }

        $result['data'] = [
            'site_id' => isset($data['site_id']) ? sanitize_text_field((string) $data['site_id']) : '',
            'content_key' => isset($data['content_key']) ? sanitize_text_field((string) $data['content_key']) : $resolved_content_key,
            'scan_id' => isset($data['scan_id']) ? sanitize_text_field((string) $data['scan_id']) : '',
            'overall_score' => isset($data['overall_score']) ? (int) $data['overall_score'] : 0,
            'proposed_changes' => $proposed_changes,
            'summary' => isset($data['summary']) && is_array($data['summary']) ? $data['summary'] : [],
        ];

        return $result;
    }

    public function request_ai_content_draft(string $content_key, string $generator, array $context): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        $resolved_content_key = sanitize_text_field(trim($content_key));
        if ($resolved_content_key === '') {
            return [
                'success' => false,
                'error' => [
                    'code' => 'validation_error',
                    'message' => 'Content key is required.',
                ],
            ];
        }

        $payload = [
            'generator' => sanitize_key($generator),
            'context' => [
                'title' => isset($context['title']) ? (string) $context['title'] : '',
                'existing_content_text' => isset($context['existing_content_text']) ? (string) $context['existing_content_text'] : '',
                'site_name' => isset($context['site_name']) ? (string) $context['site_name'] : '',
                'post_type' => isset($context['post_type']) ? (string) $context['post_type'] : '',
                'target_word_count' => isset($context['target_word_count']) ? (int) $context['target_word_count'] : 0,
                'heading_count' => isset($context['heading_count']) ? (int) $context['heading_count'] : 0,
                'link_candidates' => isset($context['link_candidates']) && is_array($context['link_candidates'])
                    ? array_values(array_map(static fn($title): string => sanitize_text_field((string) $title), $context['link_candidates']))
                    : [],
                'image_urls' => isset($context['image_urls']) && is_array($context['image_urls'])
                    ? array_values(array_filter(array_map(static fn($url): string => esc_url_raw((string) $url), $context['image_urls'])))
                    : [],
                'paragraphs' => isset($context['paragraphs']) && is_array($context['paragraphs'])
                    ? array_values(array_map(static fn($text): string => sanitize_text_field((string) $text), $context['paragraphs']))
                    : [],
                // Searches the rewrite should aim at (Near page one). Ignored by
                // generators that don't use them.
                'target_queries' => isset($context['target_queries']) && is_array($context['target_queries'])
                    ? array_values(array_slice(array_filter(array_map(static fn($query): string => sanitize_text_field((string) $query), $context['target_queries'])), 0, 5))
                    : [],
            ],
        ];

        // 28s: above the Lambda's 25s function timeout so a slow-but-completing AI call
        // returns the Lambda's own response/error rather than a client-side abort racing it.
        $result = $this->api_request(
            'POST',
            sprintf(
                '/v1/sites/%s/content-scores/%s/ai-draft',
                rawurlencode((string) $settings['site_id']),
                rawurlencode($resolved_content_key)
            ),
            $payload,
            [],
            true,
            [],
            28
        );
        if (!$result['success']) {
            return $result;
        }

        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];

        // Every successful AI draft debits credits server-side and returns the new
        // balance in the same response - use it to keep the cached Overview-tile
        // balance (icap_seo_settings option, otherwise only refreshed by an explicit
        // "Check Billing Status" click or a completed credit purchase) from silently
        // going stale every time a generator is actually used.
        if (isset($data['credits_remaining']) && is_numeric($data['credits_remaining'])) {
            $this->update_connection_settings([
                'ai_credits_remaining' => self::normalize_credit_amount($data['credits_remaining']),
                'ai_credits_checked_at' => current_time('mysql'),
            ]);
        }

        $result['data'] = [
            'generator' => isset($data['generator']) ? sanitize_key((string) $data['generator']) : '',
            'draft_text' => isset($data['draft_text']) ? (string) $data['draft_text'] : '',
            'draft_word_count' => isset($data['draft_word_count']) ? (int) $data['draft_word_count'] : 0,
            'model' => isset($data['model']) ? sanitize_text_field((string) $data['model']) : '',
            'credits_charged' => self::normalize_credit_amount($data['credits_charged'] ?? 0),
            'credits_remaining' => self::normalize_credit_amount($data['credits_remaining'] ?? 0),
        ];

        return $result;
    }

    /**
     * Editor panel Phase 3 (schema-only v1, live-editor-panel-scoping-2026-09.md /
     * infra-batch-scoping-2026-09.md item 4): validates a schema summary the
     * plugin already computed for the current draft against the same
     * required-property rules the full scan's seo-schema sub-skill uses.
     * Stateless - no content_key, no persistence, distinct from the scan/
     * remediation/ai-draft endpoints above.
     */
    private function normalize_layer_rows($raw_layers): array
    {
        if (!is_array($raw_layers)) {
            return [];
        }
        $normalized = [];
        foreach ($raw_layers as $layer) {
            if (is_array($layer)) {
                $row = [];
                if (isset($layer['layer_id']) && is_string($layer['layer_id'])) {
                    $row['layer_id'] = sanitize_key($layer['layer_id']);
                }
                if (isset($layer['name']) && is_string($layer['name'])) {
                    $row['name'] = sanitize_text_field($layer['name']);
                }
                if (isset($layer['sub_skill']) && is_string($layer['sub_skill'])) {
                    $row['sub_skill'] = sanitize_key($layer['sub_skill']);
                }
                if (isset($layer['premium_only'])) {
                    $row['premium_only'] = (bool) $layer['premium_only'];
                }
                if (!empty($row)) {
                    $normalized[] = $row;
                }
                continue;
            }

            if (is_string($layer)) {
                $normalized[] = [
                    'name' => sanitize_text_field($layer),
                ];
            }
        }
        return $normalized;
    }

    private function normalize_scan_layers_meta($raw_scan_layers): array
    {
        $scan_layers = is_array($raw_scan_layers) ? $raw_scan_layers : [];
        return [
            'executed' => $this->normalize_layer_rows($scan_layers['executed'] ?? []),
            'premium_locked' => $this->normalize_layer_rows($scan_layers['premium_locked'] ?? []),
        ];
    }

    private function build_content_scores_meta(string $scan_id, string $scan_tier, array $scan_layers, int $item_count, string $source): array
    {
        return [
            'scan_id' => sanitize_text_field($scan_id),
            'scan_tier' => sanitize_key($scan_tier),
            'scan_layers' => $this->normalize_scan_layers_meta($scan_layers),
            'item_count' => max(0, (int) $item_count),
            'source' => sanitize_key($source),
        ];
    }

    private function normalize_content_scores_meta(array $meta): array
    {
        return $this->build_content_scores_meta(
            isset($meta['scan_id']) && is_string($meta['scan_id']) ? $meta['scan_id'] : '',
            isset($meta['scan_tier']) && is_string($meta['scan_tier']) ? $meta['scan_tier'] : '',
            isset($meta['scan_layers']) && is_array($meta['scan_layers']) ? $meta['scan_layers'] : [],
            isset($meta['item_count']) ? (int) $meta['item_count'] : 0,
            isset($meta['source']) && is_string($meta['source']) ? $meta['source'] : 'cache'
        );
    }

    public function get_latest_content_scores_meta(): array
    {
        return $this->latest_content_scores_meta;
    }

    public function register_site(array $payload): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['api_base_url'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'api_base_url_missing',
                    'message' => 'The iCap SEO service address is not configured, so registration credentials cannot be requested.',
                ],
            ];
        }
        $registration_token = $this->resolve_registration_token();
        if ($registration_token === '') {
            return [
                'success' => false,
                'error' => [
                    'code' => 'registration_token_missing',
                    'message' => 'Registration token is required. Define ICAP_SEO_REGISTRATION_TOKEN in wp-config.php or save Registration Token in plugin settings.',
                ],
            ];
        }

        $result = $this->api_request(
            'POST',
            '/v1/sites/register',
            $payload,
            [],
            false,
            [
                'X-ICAP-Registration-Token' => $registration_token,
            ]
        );
        if (!$result['success']) {
            return $result;
        }

        $data = $result['data'];
        $updated = [];

        if (!empty($data['site_id']) && is_string($data['site_id'])) {
            $updated['site_id'] = sanitize_text_field($data['site_id']);
        }
        if (!empty($data['site_token']) && is_string($data['site_token'])) {
            $updated['site_token'] = sanitize_text_field($data['site_token']);
        }

        if (!empty($updated)) {
            $this->update_connection_settings($updated);
        }

        return $result;
    }

    public function request_registration(array $payload): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['api_base_url'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'api_base_url_missing',
                    'message' => 'The iCap SEO service address is not configured, so registration cannot be requested.',
                ],
            ];
        }

        return $this->api_request(
            'POST',
            '/v1/registration-requests',
            $payload,
            [],
            false
        );
    }

    public function get_registration_challenge(): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['api_base_url'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'api_base_url_missing',
                    'message' => 'The iCap SEO service address is not configured, so a captcha challenge cannot be requested.',
                ],
            ];
        }

        return $this->api_request(
            'GET',
            '/v1/registration-requests/challenge',
            [],
            [],
            false
        );
    }

    public function trigger_scan(string $scan_type = 'full_site', array $options = []): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        $scan_mode = sanitize_key((string) ($options['scan_mode'] ?? ''));
        if ($scan_mode === '') {
            $normalized_type = sanitize_key($scan_type);
            $scan_mode = in_array($normalized_type, ['content', 'single_content', 'page', 'single_page'], true)
                ? 'content'
                : 'full_site';
        }
        if (!in_array($scan_mode, ['full_site', 'content'], true)) {
            $scan_mode = 'full_site';
        }

        $payload = [
            'scan_type' => sanitize_key($scan_type) !== '' ? sanitize_key($scan_type) : ($scan_mode === 'content' ? 'content' : 'full_site'),
            'scan_mode' => $scan_mode,
            'requested_by' => isset($options['requested_by']) ? sanitize_key((string) $options['requested_by']) : 'manual',
        ];
        if ($payload['requested_by'] === '') {
            $payload['requested_by'] = 'manual';
        }

        $content_keys = [];
        if (isset($options['content_keys']) && is_array($options['content_keys'])) {
            foreach ($options['content_keys'] as $key) {
                $normalized = sanitize_text_field((string) $key);
                if ($normalized !== '') {
                    $content_keys[] = $normalized;
                }
            }
        }
        if (isset($options['content_key'])) {
            $single = sanitize_text_field((string) $options['content_key']);
            if ($single !== '') {
                $content_keys[] = $single;
            }
        }
        $content_keys = array_values(array_unique($content_keys));
        if (!empty($content_keys)) {
            $payload['content_keys'] = $content_keys;
        }

        $wp_post_ids = [];
        if (isset($options['wp_post_ids']) && is_array($options['wp_post_ids'])) {
            foreach ($options['wp_post_ids'] as $post_id) {
                $id = absint($post_id);
                if ($id > 0) {
                    $wp_post_ids[] = $id;
                }
            }
        }
        if (isset($options['wp_post_id'])) {
            $id = absint($options['wp_post_id']);
            if ($id > 0) {
                $wp_post_ids[] = $id;
            }
        }
        $wp_post_ids = array_values(array_unique($wp_post_ids));
        if (!empty($wp_post_ids)) {
            $payload['wp_post_ids'] = $wp_post_ids;
        }

        if ($scan_mode === 'content' && empty($content_keys) && empty($wp_post_ids)) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'validation_error',
                    'message' => 'content scan requires content_key/content_keys and/or wp_post_id(s).',
                ],
            ];
        }

        // Scan execution runs synchronously on the backend within a single request -
        // for a full-site scan that can legitimately take several seconds (page
        // fetches, plus phases like broken-link checking and Google Search Console
        // verification with their own budgets), right up against the backend
        // Lambda's own function timeout (25s). The default 3s client timeout used
        // for fast metadata calls is too short here and was causing this call to
        // time out client-side while the scan kept running and completed
        // successfully server-side - live-reproduced again on 2026-09-10 with the
        // previous 15s value once Google verification added real latency. Use a
        // timeout that comfortably exceeds the backend's own worst case instead of
        // trying to track its exact budget here.
        $result = $this->api_request(
            'POST',
            sprintf('/v1/sites/%s/scans', rawurlencode($settings['site_id'])),
            $payload,
            [],
            true,
            [],
            30
        );

        if ($result['success'] && !empty($result['data']['scan_id'])) {
            $this->update_connection_settings([
                'last_scan_id' => sanitize_text_field((string) $result['data']['scan_id']),
            ]);
            // Bust content score cache so detail/list reflect the fresh page scan.
            $this->clear_content_scores_cache();
        }

        if ($scan_mode === 'full_site') {
            if ($result['success']) {
                $this->clear_full_scan_retry();
                $this->queue_scan_continuation(is_array($result['data'] ?? null) ? $result['data'] : []);
            } elseif ($this->extract_error_code($result) === 'site_temporarily_unavailable') {
                $this->schedule_full_scan_retry();
            } else {
                $this->clear_full_scan_retry();
            }
        }

        return $result;
    }

    /**
     * The site was busy when a full scan started: try again later, waiting twice as long
     * each time, and give up after a few attempts.
     */
    private function schedule_full_scan_retry(): void
    {
        $state = get_option(self::SCAN_RETRY_OPTION, []);
        $attempts = is_array($state) ? absint($state['attempts'] ?? 0) : 0;
        wp_clear_scheduled_hook(self::SCAN_RETRY_HOOK);
        if ($attempts >= self::SCAN_RETRY_MAX_ATTEMPTS) {
            delete_option(self::SCAN_RETRY_OPTION);
            return;
        }
        $next = time() + self::SCAN_RETRY_FIRST_DELAY * (2 ** $attempts);
        update_option(self::SCAN_RETRY_OPTION, ['attempts' => $attempts + 1, 'next' => $next], false);
        wp_schedule_single_event($next, self::SCAN_RETRY_HOOK);
    }

    private function clear_full_scan_retry(): void
    {
        delete_option(self::SCAN_RETRY_OPTION);
        wp_clear_scheduled_hook(self::SCAN_RETRY_HOOK);
    }

    /**
     * WP-Cron: start the full scan that was postponed because the site was busy.
     */
    public function retry_full_scan(): void
    {
        if (!is_array(get_option(self::SCAN_RETRY_OPTION, null))) {
            return;
        }
        $this->trigger_scan('full_site');
    }

    /**
     * When the next automatic attempt at a postponed full scan runs, or null when none is
     * waiting.
     *
     * @return array{attempts:int,next:int}|null
     */
    public function get_full_scan_retry(): ?array
    {
        $state = get_option(self::SCAN_RETRY_OPTION, null);
        if (!is_array($state) || absint($state['next'] ?? 0) === 0) {
            return null;
        }
        return ['attempts' => absint($state['attempts'] ?? 0), 'next' => absint($state['next'])];
    }

    /**
     * The service scans as many pages as fit in one request and returns the rest. Save
     * those and scan them in the background, a few at a time, until none are left.
     */
    private function queue_scan_continuation(array $scan_data): void
    {
        $queue = [
            'wp_post_ids' => $this->sanitize_post_id_list($scan_data['remaining_wp_post_ids'] ?? []),
            'content_keys' => $this->sanitize_content_key_list($scan_data['remaining_content_keys'] ?? []),
            'rounds' => 0,
            'failures' => 0,
        ];
        $summary = is_array($scan_data['summary'] ?? null) ? $scan_data['summary'] : [];
        $queue['total'] = absint($summary['content_processed'] ?? 0) + absint($summary['content_failed'] ?? 0)
            + count($queue['wp_post_ids']) + count($queue['content_keys']);

        if (empty($queue['wp_post_ids']) && empty($queue['content_keys'])) {
            delete_option(self::SCAN_CONTINUATION_OPTION);
            wp_clear_scheduled_hook(self::SCAN_CONTINUATION_HOOK);
            return;
        }

        update_option(self::SCAN_CONTINUATION_OPTION, $queue, false);
        if (!wp_next_scheduled(self::SCAN_CONTINUATION_HOOK)) {
            wp_schedule_single_event(time(), self::SCAN_CONTINUATION_HOOK);
        }
    }

    /**
     * Progress of a full scan still running in the background, or null when none is.
     *
     * @return array{remaining:int,total:int,scanned:int}|null
     */
    public function get_scan_continuation_progress(): ?array
    {
        $queue = get_option(self::SCAN_CONTINUATION_OPTION, []);
        if (!is_array($queue)) {
            return null;
        }
        $remaining = count((array) ($queue['wp_post_ids'] ?? [])) + count((array) ($queue['content_keys'] ?? []));
        if ($remaining === 0) {
            return null;
        }
        $total = max($remaining, absint($queue['total'] ?? 0));
        return ['remaining' => $remaining, 'total' => $total, 'scanned' => $total - $remaining];
    }

    /**
     * Scan the pages a full scan didn't reach, in small batches so each request finishes well
     * inside the service's time limit. Runs from WP-Cron, and from the Overview page while it
     * is open so a quiet site doesn't wait for visitors to drive WP-Cron.
     */
    public function continue_scan(int $seconds_budget = self::SCAN_CONTINUATION_SECONDS_PER_RUN): void
    {
        if (get_transient(self::SCAN_CONTINUATION_LOCK)) {
            return;
        }
        set_transient(self::SCAN_CONTINUATION_LOCK, 1, 2 * MINUTE_IN_SECONDS);

        $queue = get_option(self::SCAN_CONTINUATION_OPTION, []);
        if (!is_array($queue)) {
            delete_option(self::SCAN_CONTINUATION_OPTION);
            delete_transient(self::SCAN_CONTINUATION_LOCK);
            return;
        }

        $wp_post_ids = $this->sanitize_post_id_list($queue['wp_post_ids'] ?? []);
        $content_keys = $this->sanitize_content_key_list($queue['content_keys'] ?? []);
        $rounds = (int) ($queue['rounds'] ?? 0);
        $failures = (int) ($queue['failures'] ?? 0);
        $total = absint($queue['total'] ?? 0);
        $started = time();
        $retry_later = false;
        $save = function () use (&$wp_post_ids, &$content_keys, &$rounds, &$failures, $total): void {
            update_option(self::SCAN_CONTINUATION_OPTION, [
                'wp_post_ids' => $wp_post_ids,
                'content_keys' => $content_keys,
                'rounds' => $rounds,
                'failures' => $failures,
                'total' => $total,
            ], false);
        };

        while ((!empty($wp_post_ids) || !empty($content_keys))
            && $rounds < self::SCAN_CONTINUATION_MAX_ROUNDS
            && time() - $started < $seconds_budget) {
            $batch_ids = array_slice($wp_post_ids, 0, self::SCAN_CONTINUATION_BATCH_SIZE);
            $batch_keys = array_slice($content_keys, 0, max(0, self::SCAN_CONTINUATION_BATCH_SIZE - count($batch_ids)));
            $rounds++;

            $result = $this->trigger_scan('content', [
                'scan_mode' => 'content',
                'wp_post_ids' => $batch_ids,
                'content_keys' => $batch_keys,
            ]);

            if ($result['success']) {
                // Only now take the batch off the queue, so a run cut off mid-request repeats it.
                $wp_post_ids = array_slice($wp_post_ids, count($batch_ids));
                $content_keys = array_slice($content_keys, count($batch_keys));
                $failures = 0;
                $data = is_array($result['data'] ?? null) ? $result['data'] : [];
                // Pages this batch didn't reach go back on the queue.
                $wp_post_ids = array_values(array_unique(array_merge(
                    $this->sanitize_post_id_list($data['remaining_wp_post_ids'] ?? []),
                    $wp_post_ids
                )));
                $content_keys = array_values(array_unique(array_merge(
                    $this->sanitize_content_key_list($data['remaining_content_keys'] ?? []),
                    $content_keys
                )));
                $save();
                continue;
            }

            $error_code = $this->extract_error_code($result);
            $failures++;
            if (in_array($error_code, ['premium_required', 'payment_required', 'subscription_required', 'account_suspended', 'invalid_token', 'site_not_configured'], true)
                || $failures >= self::SCAN_CONTINUATION_MAX_FAILURES) {
                // Retrying can't help; drop what's left. The next full scan starts over.
                $wp_post_ids = [];
                $content_keys = [];
                break;
            }
            if ($error_code === 'content_not_found') {
                // These pages are gone from the site; skip them.
                $wp_post_ids = array_slice($wp_post_ids, count($batch_ids));
                $content_keys = array_slice($content_keys, count($batch_keys));
                $save();
                continue;
            }
            $retry_later = true;
            break;
        }

        delete_transient(self::SCAN_CONTINUATION_LOCK);

        if ($rounds >= self::SCAN_CONTINUATION_MAX_ROUNDS || (empty($wp_post_ids) && empty($content_keys))) {
            delete_option(self::SCAN_CONTINUATION_OPTION);
            wp_clear_scheduled_hook(self::SCAN_CONTINUATION_HOOK);
            return;
        }

        $save();
        if (!wp_next_scheduled(self::SCAN_CONTINUATION_HOOK)) {
            wp_schedule_single_event(time() + ($retry_later ? MINUTE_IN_SECONDS : 0), self::SCAN_CONTINUATION_HOOK);
        }
    }

    private function sanitize_post_id_list($ids): array
    {
        $clean = [];
        foreach ((array) $ids as $id) {
            $id = absint($id);
            if ($id > 0) {
                $clean[] = $id;
            }
        }

        return array_values(array_unique($clean));
    }

    private function sanitize_content_key_list($keys): array
    {
        $clean = [];
        foreach ((array) $keys as $key) {
            $key = sanitize_text_field((string) $key);
            if ($key !== '') {
                $clean[] = $key;
            }
        }

        return array_values(array_unique($clean));
    }

    public function clear_content_scores_cache(): void
    {
        $settings = $this->get_connection_settings();
        $site_id = isset($settings['site_id']) ? sanitize_text_field((string) $settings['site_id']) : '';
        if ($site_id === '') {
            return;
        }
        delete_transient(sprintf('icap_seo_scores_%s', md5($site_id)));
        $this->content_scores_index_cache = null;
        $this->latest_content_scores_meta = $this->build_content_scores_meta('', '', [], 0, 'cache_cleared');
    }

    public function get_subscription_status(bool $allow_live_fetch = true): array
    {
        if (!$allow_live_fetch) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'live_fetch_disabled',
                    'message' => 'Live subscription status fetch is disabled for this request.',
                ],
            ];
        }

        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        $result = $this->api_request('GET', '/v1/billing/subscription-status');
        if (!$result['success']) {
            return $result;
        }

        $state = 'unknown';
        if (isset($result['data']['entitlement_state']) && is_string($result['data']['entitlement_state'])) {
            $normalized_state = sanitize_key($result['data']['entitlement_state']);
            if ($normalized_state !== '') {
                $state = $normalized_state;
            }
        }

        $result['data']['entitlement_state'] = $state;
        if (isset($result['data']['plan_code']) && is_string($result['data']['plan_code'])) {
            $result['data']['plan_code'] = sanitize_text_field($result['data']['plan_code']);
        }

        $ai_credits_remaining = self::normalize_credit_amount($result['data']['ai_credits_remaining'] ?? 0);
        $result['data']['ai_credits_remaining'] = $ai_credits_remaining;
        $ai_credit_pricing = self::normalize_ai_credit_pricing($result['data']['ai_credit_pricing'] ?? null);
        $result['data']['ai_credit_pricing'] = $ai_credit_pricing;

        $this->update_connection_settings([
            'last_billing_state' => $state,
            'last_billing_checked_at' => current_time('mysql'),
            'ai_credits_remaining' => $ai_credits_remaining,
            'ai_credits_checked_at' => current_time('mysql'),
            'ai_credit_pricing' => $ai_credit_pricing,
        ]);

        return $result;
    }

    public function create_billing_checkout_session(array $payload = []): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        return $this->api_request('POST', '/v1/billing/checkout-session', $payload);
    }

    public function create_ai_credit_checkout_session(array $payload = []): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        return $this->api_request('POST', '/v1/billing/ai-credit-checkout-session', $payload);
    }

    public function create_billing_portal_session(array $payload = []): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        return $this->api_request('POST', '/v1/billing/portal-session', $payload);
    }

    public function start_google_connection(array $payload = []): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        return $this->api_request(
            'POST',
            sprintf('/v1/sites/%s/google-connection/start', rawurlencode((string) $settings['site_id'])),
            $payload
        );
    }

    public function get_google_connection_status(): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        $result = $this->api_request(
            'GET',
            sprintf('/v1/sites/%s/google-connection', rawurlencode((string) $settings['site_id']))
        );
        if (!$result['success']) {
            return $result;
        }

        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        $result['data'] = [
            'status' => isset($data['status']) ? sanitize_key((string) $data['status']) : 'not_connected',
            'google_account_email' => isset($data['google_account_email']) ? sanitize_email((string) $data['google_account_email']) : '',
            'granted_scopes' => isset($data['granted_scopes']) && is_array($data['granted_scopes'])
                ? array_map('sanitize_text_field', $data['granted_scopes']) : [],
            'connected_at' => isset($data['connected_at']) ? sanitize_text_field((string) $data['connected_at']) : '',
            'last_verified_at' => isset($data['last_verified_at']) ? sanitize_text_field((string) $data['last_verified_at']) : '',
            'last_error' => isset($data['last_error']) ? sanitize_text_field((string) $data['last_error']) : '',
            'analytics_property_id' => isset($data['analytics_property_id']) ? sanitize_text_field((string) $data['analytics_property_id']) : '',
            'search_console_property_url' => isset($data['search_console_property_url']) ? sanitize_text_field((string) $data['search_console_property_url']) : '',
        ];

        return $result;
    }

    public function disconnect_google_connection(): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        return $this->api_request(
            'DELETE',
            sprintf('/v1/sites/%s/google-connection', rawurlencode((string) $settings['site_id']))
        );
    }

    public function get_analytics_property_candidates(): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        // Discovery makes one Admin API call plus one more per property found on the
        // backend, capped there at a 15s budget - live-reproduced 2026-09-11: a real
        // discovery call already took 3.6s server-side against a single-account test
        // account, well past the default 3s client timeout used for fast metadata
        // calls, causing this to fail client-side while the backend completed
        // successfully (the exact failure class trigger_scan() already documented and
        // fixed once for the scan endpoint, now hit here too). 20s gives comfortable
        // margin under the backend's 25s function ceiling.
        $result = $this->api_request(
            'GET',
            sprintf('/v1/sites/%s/google-connection/analytics-properties', rawurlencode((string) $settings['site_id'])),
            [],
            [],
            true,
            [],
            20
        );
        if (!$result['success']) {
            return $result;
        }

        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        $candidates = [];
        foreach (($data['candidates'] ?? []) as $candidate) {
            if (!is_array($candidate) || !isset($candidate['property_id'])) {
                continue;
            }
            $candidates[] = [
                'property_id' => sanitize_text_field((string) $candidate['property_id']),
                'display_name' => isset($candidate['display_name']) ? sanitize_text_field((string) $candidate['display_name']) : '',
                'matches_site_url' => !empty($candidate['matches_site_url']),
            ];
        }
        $result['data'] = ['candidates' => $candidates];

        return $result;
    }

    public function save_analytics_property_id(string $property_id): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        return $this->api_request(
            'POST',
            sprintf('/v1/sites/%s/google-connection/analytics-property', rawurlencode((string) $settings['site_id'])),
            ['analytics_property_id' => $property_id]
        );
    }

    public function get_search_console_property_candidates(): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        $result = $this->api_request(
            'GET',
            sprintf('/v1/sites/%s/google-connection/search-console-properties', rawurlencode((string) $settings['site_id'])),
            [],
            [],
            true,
            [],
            20
        );
        if (!$result['success']) {
            return $result;
        }

        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        $candidates = [];
        foreach (($data['candidates'] ?? []) as $candidate) {
            if (!is_array($candidate) || !isset($candidate['property_url'])) {
                continue;
            }
            $candidates[] = [
                'property_url' => sanitize_text_field((string) $candidate['property_url']),
                'is_domain_property' => !empty($candidate['is_domain_property']),
                'permission_level' => isset($candidate['permission_level']) ? sanitize_text_field((string) $candidate['permission_level']) : '',
                'matches_site_url' => !empty($candidate['matches_site_url']),
            ];
        }
        $result['data'] = ['candidates' => $candidates];

        return $result;
    }

    public function save_search_console_property_url(string $property_url): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'site_not_configured',
                    'message' => 'Site registration credentials are not configured.',
                ],
            ];
        }

        return $this->api_request(
            'POST',
            sprintf('/v1/sites/%s/google-connection/search-console-property', rawurlencode((string) $settings['site_id'])),
            ['search_console_property_url' => $property_url]
        );
    }

    /**
     * Drops the cached Google reports, so the next report tab shows a change to the Google
     * connection or chosen properties straight away instead of after the cache window.
     */
    public function clear_seo_performance_cache(): void
    {
        $site_id = $this->get_connection_settings()['site_id'];
        if ($site_id !== '') {
            delete_transient(sprintf('icap_seo_performance_%s', md5($site_id)));
        }
    }

    public function get_seo_performance(bool $allow_live_fetch = true): array
    {
        $settings = $this->get_connection_settings();
        $site_id = $settings['site_id'];
        $cache_key = $site_id !== '' ? sprintf('icap_seo_performance_%s', md5($site_id)) : '';
        $cached = $cache_key !== '' ? get_transient($cache_key) : false;

        if (!$allow_live_fetch || is_array($cached)) {
            return is_array($cached) ? $cached : $this->empty_seo_performance_payload();
        }

        if (empty($settings['site_id']) || empty($settings['site_token'])) {
            return $this->empty_seo_performance_payload();
        }

        $result = $this->api_request(
            'GET',
            sprintf('/v1/sites/%s/seo-performance', rawurlencode((string) $settings['site_id'])),
            [],
            [],
            true,
            [],
            10
        );

        if (!$result['success']) {
            if ($this->extract_error_code($result) === 'premium_required') {
                if ($cache_key !== '') {
                    delete_transient($cache_key);
                }
                return $this->empty_seo_performance_payload();
            }
            return is_array($cached) ? $cached : $this->empty_seo_performance_payload();
        }

        $payload = $this->normalize_seo_performance_payload(
            isset($result['data']) && is_array($result['data']) ? $result['data'] : []
        );

        if ($cache_key !== '') {
            set_transient($cache_key, $payload, self::SEO_PERFORMANCE_CACHE_TTL_SECONDS);
        }

        return $payload;
    }

    private function empty_seo_performance_payload(): array
    {
        return [
            'gsc' => [
                'connected' => false,
                'start_date' => '',
                'end_date' => '',
                'totals' => ['clicks' => 0, 'impressions' => 0, 'ctr' => 0.0, 'position' => 0.0],
                'daily' => [],
                'pages' => [],
                'keywords' => [],
                'total_keywords' => 0,
                'keyword_totals' => ['clicks' => 0, 'top3' => 0, 'top10' => 0, 'avg_position' => 0.0],
                'sitemaps' => null,
                'near_page_one' => self::empty_near_page_one(),
            ],
            'ga4' => [
                'connected' => false,
                'start_date' => '',
                'end_date' => '',
                'totals' => ['sessions' => 0, 'page_views' => 0, 'engagement_rate' => 0.0, 'avg_session_duration' => 0.0, 'users' => 0],
                'daily' => [],
                'pages' => [],
                'channels' => [],
            ],
        ];
    }

    /**
     * Where the given pages rank now in Search Console (last 28 days), overall and
     * for each of their searches. $pages: [['url' => ..., 'queries' => [...]], ...].
     * Returns [url => ['position' => ?float, 'impressions' => int, 'queries' => [query => ?float]]],
     * or null when the service or Search Console can't answer.
     */
    public function get_page_positions(array $pages, bool $allow_live_fetch = true): ?array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || empty($settings['site_token']) || empty($pages)) {
            return null;
        }
        $request = [];
        foreach (array_slice($pages, 0, 20) as $page) {
            $url = esc_url_raw((string) ($page['url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $request[] = [
                'url' => $url,
                'queries' => array_values(array_slice(array_filter(array_map(
                    static fn($query): string => sanitize_text_field((string) $query),
                    is_array($page['queries'] ?? null) ? $page['queries'] : []
                )), 0, 5)),
            ];
        }
        if (empty($request)) {
            return null;
        }

        $cache_key = sprintf('icap_seo_page_positions_%s', md5($settings['site_id'] . wp_json_encode($request)));
        $cached = get_transient($cache_key);
        if (is_array($cached) || !$allow_live_fetch) {
            return is_array($cached) ? $cached : null;
        }

        $result = $this->api_request(
            'POST',
            sprintf('/v1/sites/%s/search-console/page-positions', rawurlencode((string) $settings['site_id'])),
            ['pages' => $request],
            [],
            true,
            [],
            15
        );
        $data = $result['success'] && isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        if (empty($data['connected']) || empty($data['available'])) {
            return null;
        }

        $positions = [];
        foreach ((is_array($data['pages'] ?? null) ? $data['pages'] : []) as $row) {
            if (!is_array($row) || empty($row['url'])) {
                continue;
            }
            $queries = [];
            foreach ((is_array($row['queries'] ?? null) ? $row['queries'] : []) as $query_row) {
                if (is_array($query_row) && isset($query_row['query'])) {
                    $queries[sanitize_text_field((string) $query_row['query'])] = isset($query_row['position']) && is_numeric($query_row['position'])
                        ? (float) $query_row['position']
                        : null;
                }
            }
            $positions[esc_url_raw((string) $row['url'])] = [
                'position' => isset($row['position']) && is_numeric($row['position']) ? (float) $row['position'] : null,
                'impressions' => (int) ($row['impressions'] ?? 0),
                'queries' => $queries,
            ];
        }
        set_transient($cache_key, $positions, self::PAGE_POSITIONS_CACHE_TTL_SECONDS);
        return $positions;
    }

    public static function empty_near_page_one(): array
    {
        return [
            'available' => false,
            'pages' => [],
            'brand' => [],
            'next_up' => [],
            'min_impressions' => 0,
            'total_pages' => 0,
        ];
    }

    /**
     * Pages that rank just past Google's first page, from the service's Search
     * Console data. Each list holds pages with their top searches.
     */
    private function normalize_near_page_one(array $raw): array
    {
        if (empty($raw)) {
            return self::empty_near_page_one();
        }

        $normalize_pages = static function ($rows): array {
            $pages = [];
            if (!is_array($rows)) {
                return $pages;
            }
            foreach ($rows as $row) {
                if (!is_array($row) || empty($row['url'])) {
                    continue;
                }
                $queries = [];
                foreach ((isset($row['queries']) && is_array($row['queries']) ? $row['queries'] : []) as $query_row) {
                    if (!is_array($query_row) || !isset($query_row['query'])) {
                        continue;
                    }
                    $query = sanitize_text_field((string) $query_row['query']);
                    if ($query === '') {
                        continue;
                    }
                    $queries[] = [
                        'query' => $query,
                        'position' => isset($query_row['position']) ? (float) $query_row['position'] : 0.0,
                        'impressions' => isset($query_row['impressions']) ? (int) $query_row['impressions'] : 0,
                        'clicks' => isset($query_row['clicks']) ? (int) $query_row['clicks'] : 0,
                    ];
                }
                $pages[] = [
                    'url' => esc_url_raw((string) $row['url']),
                    'position' => isset($row['position']) ? (float) $row['position'] : 0.0,
                    'impressions' => isset($row['impressions']) ? (int) $row['impressions'] : 0,
                    'clicks' => isset($row['clicks']) ? (int) $row['clicks'] : 0,
                    'est_extra_clicks' => isset($row['est_extra_clicks']) ? max(0, (int) $row['est_extra_clicks']) : 0,
                    'queries' => $queries,
                ];
            }
            return $pages;
        };

        return [
            'available' => !empty($raw['available']),
            'pages' => $normalize_pages($raw['pages'] ?? []),
            'brand' => $normalize_pages($raw['brand'] ?? []),
            'next_up' => $normalize_pages($raw['next_up'] ?? []),
            'min_impressions' => isset($raw['min_impressions']) ? (int) $raw['min_impressions'] : 0,
            'total_pages' => isset($raw['total_pages']) ? (int) $raw['total_pages'] : 0,
        ];
    }

    private function normalize_seo_performance_payload(array $data): array
    {
        $gsc_raw = isset($data['gsc']) && is_array($data['gsc']) ? $data['gsc'] : [];
        $gsc_totals_raw = isset($gsc_raw['totals']) && is_array($gsc_raw['totals']) ? $gsc_raw['totals'] : [];
        $gsc_daily = [];
        if (isset($gsc_raw['daily']) && is_array($gsc_raw['daily'])) {
            foreach ($gsc_raw['daily'] as $row) {
                if (!is_array($row) || !isset($row['date'])) {
                    continue;
                }
                $gsc_daily[] = [
                    'date' => sanitize_text_field((string) $row['date']),
                    'clicks' => isset($row['clicks']) ? (int) $row['clicks'] : 0,
                    'impressions' => isset($row['impressions']) ? (int) $row['impressions'] : 0,
                    'ctr' => isset($row['ctr']) ? (float) $row['ctr'] : 0.0,
                    'position' => isset($row['position']) ? (float) $row['position'] : 0.0,
                ];
            }
        }

        $gsc_pages = [];
        if (isset($gsc_raw['pages']) && is_array($gsc_raw['pages'])) {
            foreach ($gsc_raw['pages'] as $row) {
                if (!is_array($row) || !isset($row['url'])) {
                    continue;
                }
                $gsc_pages[] = [
                    'url' => esc_url_raw((string) $row['url']),
                    'clicks' => isset($row['clicks']) ? (int) $row['clicks'] : 0,
                    'impressions' => isset($row['impressions']) ? (int) $row['impressions'] : 0,
                    'ctr' => isset($row['ctr']) ? (float) $row['ctr'] : 0.0,
                    'position' => isset($row['position']) ? (float) $row['position'] : 0.0,
                ];
            }
        }

        $gsc_keywords = [];
        if (isset($gsc_raw['keywords']) && is_array($gsc_raw['keywords'])) {
            foreach ($gsc_raw['keywords'] as $row) {
                if (!is_array($row) || !isset($row['query'])) {
                    continue;
                }
                $gsc_keywords[] = [
                    'query' => sanitize_text_field((string) $row['query']),
                    'clicks' => isset($row['clicks']) ? (int) $row['clicks'] : 0,
                    'impressions' => isset($row['impressions']) ? (int) $row['impressions'] : 0,
                    'ctr' => isset($row['ctr']) ? (float) $row['ctr'] : 0.0,
                    'position' => isset($row['position']) ? (float) $row['position'] : 0.0,
                ];
            }
        }

        $ga4_raw = isset($data['ga4']) && is_array($data['ga4']) ? $data['ga4'] : [];
        $ga4_totals_raw = isset($ga4_raw['totals']) && is_array($ga4_raw['totals']) ? $ga4_raw['totals'] : [];
        $ga4_daily = [];
        if (isset($ga4_raw['daily']) && is_array($ga4_raw['daily'])) {
            foreach ($ga4_raw['daily'] as $row) {
                if (!is_array($row) || !isset($row['date'])) {
                    continue;
                }
                $ga4_daily[] = [
                    'date' => sanitize_text_field((string) $row['date']),
                    'sessions' => isset($row['sessions']) ? (int) $row['sessions'] : 0,
                    'page_views' => isset($row['page_views']) ? (int) $row['page_views'] : 0,
                    'engagement_rate' => isset($row['engagement_rate']) ? (float) $row['engagement_rate'] : 0.0,
                    'avg_session_duration' => isset($row['avg_session_duration']) ? (float) $row['avg_session_duration'] : 0.0,
                    'users' => isset($row['users']) ? (int) $row['users'] : 0,
                ];
            }
        }

        $ga4_pages = [];
        if (isset($ga4_raw['pages']) && is_array($ga4_raw['pages'])) {
            foreach ($ga4_raw['pages'] as $row) {
                if (!is_array($row) || !isset($row['path'])) {
                    continue;
                }
                $ga4_pages[] = [
                    'path' => sanitize_text_field((string) $row['path']),
                    'sessions' => isset($row['sessions']) ? (int) $row['sessions'] : 0,
                    'page_views' => isset($row['page_views']) ? (int) $row['page_views'] : 0,
                    'engagement_rate' => isset($row['engagement_rate']) ? (float) $row['engagement_rate'] : 0.0,
                    'avg_session_duration' => isset($row['avg_session_duration']) ? (float) $row['avg_session_duration'] : 0.0,
                    'users' => isset($row['users']) ? (int) $row['users'] : 0,
                ];
            }
        }

        // null = Google couldn't be asked (unknown), [] = nothing submitted.
        $gsc_sitemaps = null;
        if (isset($gsc_raw['sitemaps']) && is_array($gsc_raw['sitemaps'])) {
            $gsc_sitemaps = [];
            foreach ($gsc_raw['sitemaps'] as $row) {
                if (!is_array($row) || empty($row['path'])) {
                    continue;
                }
                $gsc_sitemaps[] = [
                    'path' => esc_url_raw((string) $row['path']),
                    'errors' => isset($row['errors']) ? (int) $row['errors'] : 0,
                    'warnings' => isset($row['warnings']) ? (int) $row['warnings'] : 0,
                    'is_pending' => !empty($row['is_pending']),
                    'last_submitted' => isset($row['last_submitted']) ? sanitize_text_field((string) $row['last_submitted']) : '',
                    'last_downloaded' => isset($row['last_downloaded']) ? sanitize_text_field((string) $row['last_downloaded']) : '',
                ];
            }
        }

        $gsc_keyword_totals_raw = isset($gsc_raw['keyword_totals']) && is_array($gsc_raw['keyword_totals']) ? $gsc_raw['keyword_totals'] : [];

        $ga4_channels = [];
        if (isset($ga4_raw['channels']) && is_array($ga4_raw['channels'])) {
            foreach ($ga4_raw['channels'] as $row) {
                if (!is_array($row) || !isset($row['channel'])) {
                    continue;
                }
                $ga4_channels[] = [
                    'channel' => sanitize_text_field((string) $row['channel']),
                    'sessions' => isset($row['sessions']) ? (int) $row['sessions'] : 0,
                    'users' => isset($row['users']) ? (int) $row['users'] : 0,
                ];
            }
        }

        return [
            'gsc' => [
                'connected' => !empty($gsc_raw['connected']),
                'start_date' => isset($gsc_raw['start_date']) ? sanitize_text_field((string) $gsc_raw['start_date']) : '',
                'end_date' => isset($gsc_raw['end_date']) ? sanitize_text_field((string) $gsc_raw['end_date']) : '',
                'totals' => [
                    'clicks' => isset($gsc_totals_raw['clicks']) ? (int) $gsc_totals_raw['clicks'] : 0,
                    'impressions' => isset($gsc_totals_raw['impressions']) ? (int) $gsc_totals_raw['impressions'] : 0,
                    'ctr' => isset($gsc_totals_raw['ctr']) ? (float) $gsc_totals_raw['ctr'] : 0.0,
                    'position' => isset($gsc_totals_raw['position']) ? (float) $gsc_totals_raw['position'] : 0.0,
                ],
                'daily' => $gsc_daily,
                'pages' => $gsc_pages,
                'keywords' => $gsc_keywords,
                'total_keywords' => isset($gsc_raw['total_keywords']) ? (int) $gsc_raw['total_keywords'] : 0,
                'keyword_totals' => [
                    'clicks' => isset($gsc_keyword_totals_raw['clicks']) ? (int) $gsc_keyword_totals_raw['clicks'] : 0,
                    'top3' => isset($gsc_keyword_totals_raw['top3']) ? (int) $gsc_keyword_totals_raw['top3'] : 0,
                    'top10' => isset($gsc_keyword_totals_raw['top10']) ? (int) $gsc_keyword_totals_raw['top10'] : 0,
                    'avg_position' => isset($gsc_keyword_totals_raw['avg_position']) ? (float) $gsc_keyword_totals_raw['avg_position'] : 0.0,
                ],
                'sitemaps' => $gsc_sitemaps,
                'near_page_one' => $this->normalize_near_page_one(
                    isset($gsc_raw['near_page_one']) && is_array($gsc_raw['near_page_one']) ? $gsc_raw['near_page_one'] : []
                ),
            ],
            'ga4' => [
                'connected' => !empty($ga4_raw['connected']),
                'start_date' => isset($ga4_raw['start_date']) ? sanitize_text_field((string) $ga4_raw['start_date']) : '',
                'end_date' => isset($ga4_raw['end_date']) ? sanitize_text_field((string) $ga4_raw['end_date']) : '',
                'totals' => [
                    'sessions' => isset($ga4_totals_raw['sessions']) ? (int) $ga4_totals_raw['sessions'] : 0,
                    'page_views' => isset($ga4_totals_raw['page_views']) ? (int) $ga4_totals_raw['page_views'] : 0,
                    'engagement_rate' => isset($ga4_totals_raw['engagement_rate']) ? (float) $ga4_totals_raw['engagement_rate'] : 0.0,
                    'avg_session_duration' => isset($ga4_totals_raw['avg_session_duration']) ? (float) $ga4_totals_raw['avg_session_duration'] : 0.0,
                    'users' => isset($ga4_totals_raw['users']) ? (int) $ga4_totals_raw['users'] : 0,
                ],
                'daily' => $ga4_daily,
                'pages' => $ga4_pages,
                'channels' => $ga4_channels,
            ],
        ];
    }

    public function test_connection(): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['api_base_url'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'api_base_url_missing',
                    'message' => 'The iCap SEO service address is not configured, so the connection cannot be tested.',
                ],
            ];
        }

        if (!empty($settings['site_id']) && !empty($settings['site_token'])) {
            $status_result = $this->get_subscription_status(true);
            if ($status_result['success']) {
                return [
                    'success' => true,
                    'mode' => 'authenticated',
                    'data' => $status_result['data'] ?? [],
                ];
            }

            $error_code = $this->extract_error_code($status_result);
            if ($error_code === 'invalid_token' || $error_code === 'forbidden') {
                return [
                    'success' => false,
                    'error' => [
                        'code' => 'invalid_token',
                        'message' => 'API is reachable, but Site ID/Site Token were rejected.',
                    ],
                ];
            }
            if ($error_code === 'network_error' || $error_code === 'upstream_unavailable') {
                return [
                    'success' => false,
                    'error' => [
                        'code' => 'network_error',
                        'message' => 'Could not reach the API endpoint.',
                    ],
                ];
            }
            if ($this->is_endpoint_missing_error($status_result)) {
                return [
                    'success' => false,
                    'error' => [
                        'code' => 'endpoint_not_found',
                        'message' => 'API endpoint path was not found. The service may be temporarily unavailable.',
                    ],
                ];
            }

            return $status_result;
        }

        $probe_result = $this->api_request('GET', '/v1/billing/subscription-status', [], [], false);
        if ($probe_result['success']) {
            return [
                'success' => true,
                'mode' => 'reachable_unregistered',
                'data' => [],
            ];
        }

        $probe_error_code = $this->extract_error_code($probe_result);
        if ($probe_error_code === 'network_error' || $probe_error_code === 'upstream_unavailable') {
            return [
                'success' => false,
                'error' => [
                    'code' => 'network_error',
                    'message' => 'Could not reach the API endpoint.',
                ],
            ];
        }
        if ($this->is_endpoint_missing_error($probe_result)) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'endpoint_not_found',
                    'message' => 'API endpoint path was not found. The service may be temporarily unavailable.',
                ],
            ];
        }
        if ($this->is_server_error_response($probe_result)) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'upstream_unavailable',
                    'message' => 'API responded with a server-side error.',
                ],
            ];
        }

        return [
            'success' => true,
            'mode' => 'reachable_unregistered',
            'data' => [],
        ];
    }
    public function get_scan_status(?string $scan_id = null, bool $allow_live_fetch = true): array
    {
        $settings = $this->get_connection_settings();
        $resolved_scan_id = $scan_id ?: $settings['last_scan_id'];
        if (!$allow_live_fetch) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'live_fetch_disabled',
                    'message' => 'Live scan status fetch is disabled for this request.',
                ],
            ];
        }

        if (empty($settings['site_id'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'scan_not_configured',
                    'message' => 'Site ID is not configured.',
                ],
            ];
        }
        if (empty($resolved_scan_id) && $allow_live_fetch) {
            $this->fetch_content_scores_from_api();
            $latest_scan_id = '';
            if (isset($this->latest_content_scores_meta['scan_id']) && is_string($this->latest_content_scores_meta['scan_id'])) {
                $latest_scan_id = sanitize_text_field($this->latest_content_scores_meta['scan_id']);
            }
            if ($latest_scan_id !== '') {
                $resolved_scan_id = $latest_scan_id;
                $this->update_connection_settings([
                    'last_scan_id' => $latest_scan_id,
                ]);
            }
        }
        if (empty($resolved_scan_id)) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'scan_not_configured',
                    'message' => 'No scan ID available.',
                ],
            ];
        }

        return $this->api_request(
            'GET',
            sprintf(
                '/v1/sites/%s/scans/%s',
                rawurlencode($settings['site_id']),
                rawurlencode($resolved_scan_id)
            )
        );
    }

    private function fetch_content_scores_from_api(): array
    {
        $settings = $this->get_connection_settings();
        if (empty($settings['site_id']) || !$this->is_api_connection_configured()) {
            $this->latest_content_scores_meta = $this->build_content_scores_meta(
                '',
                '',
                [],
                0,
                'not_configured'
            );
            return [];
        }

        if (!$this->is_premium()) {
            $this->latest_content_scores_meta = $this->build_content_scores_meta(
                '',
                '',
                [],
                0,
                'premium_required'
            );
            return [];
        }

        $result = $this->api_request(
            'GET',
            sprintf('/v1/sites/%s/content-scores', rawurlencode($settings['site_id'])),
            [],
            [
                'post_type' => 'all',
                'limit' => 100,
            ]
        );

        if (!$result['success']) {
            $this->latest_content_scores_meta = $this->build_content_scores_meta(
                '',
                '',
                [],
                0,
                $this->extract_error_code($result) === 'premium_required' ? 'premium_required' : 'api_error'
            );
            return [];
        }

        $items = $result['data']['items'] ?? [];
        if (!is_array($items)) {
            $this->latest_content_scores_meta = $this->build_content_scores_meta(
                '',
                '',
                [],
                0,
                'api_invalid'
            );
            return [];
        }
        $scan_id = '';
        if (isset($result['data']['scan_id']) && is_string($result['data']['scan_id'])) {
            $scan_id = sanitize_text_field($result['data']['scan_id']);
        }
        $scan_tier = '';
        if (isset($result['data']['scan_tier']) && is_string($result['data']['scan_tier'])) {
            $scan_tier = sanitize_key($result['data']['scan_tier']);
        }
        $scan_layers = [];
        if (isset($result['data']['scan_layers']) && is_array($result['data']['scan_layers'])) {
            $scan_layers = $result['data']['scan_layers'];
        }

        $rows = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $post_id = isset($item['wp_post_id']) ? (int) $item['wp_post_id'] : 0;
            $overall_score = isset($item['overall_score']) ? (int) $item['overall_score'] : 0;
            $google_verification_item = isset($item['google_verification']) && is_array($item['google_verification'])
                ? $item['google_verification']
                : null;
            $google_coverage_state = ($google_verification_item !== null && isset($google_verification_item['coverage_state']))
                ? sanitize_text_field((string) $google_verification_item['coverage_state'])
                : '';
            // null (not 0) means "no data for this window" - could be zero traffic, a
            // brand-new page GSC hasn't reported on yet, or no Google connection at all.
            // A real zero-click page is a genuine value and must render as "0", not "—".
            $google_performance_item = isset($item['google_performance']) && is_array($item['google_performance'])
                ? $item['google_performance']
                : null;
            $google_clicks = ($google_performance_item !== null && isset($google_performance_item['clicks']))
                ? (int) $google_performance_item['clicks']
                : null;
            $google_position = ($google_performance_item !== null && isset($google_performance_item['position']))
                ? (float) $google_performance_item['position']
                : null;
            // Same null-vs-real-zero discipline as clicks/position above, for GA4 traffic
            // data instead of Search Console performance.
            $google_analytics_item = isset($item['google_analytics']) && is_array($item['google_analytics'])
                ? $item['google_analytics']
                : null;
            $google_sessions = ($google_analytics_item !== null && isset($google_analytics_item['sessions']))
                ? (int) $google_analytics_item['sessions']
                : null;
            $google_engagement_rate = ($google_analytics_item !== null && isset($google_analytics_item['engagement_rate']))
                ? (float) $google_analytics_item['engagement_rate']
                : null;

            $rows[] = [
                'id' => $post_id,
                'content_key' => isset($item['content_key']) && is_string($item['content_key']) && $item['content_key'] !== ''
                    ? sanitize_text_field((string) $item['content_key'])
                    : sprintf('post_%d', $post_id),
                'title' => isset($item['title']) ? sanitize_text_field((string) $item['title']) : sprintf('Post %d', $post_id),
                'type' => isset($item['post_type']) ? sanitize_key((string) $item['post_type']) : '',
                'status' => isset($item['status']) ? sanitize_key((string) $item['status']) : '',
                'edit_link' => $post_id > 0 ? get_edit_post_link($post_id, '') : '',
                'icap_score' => sprintf('%d/100', $overall_score),
                'icap_score_numeric' => $overall_score,
                // '' means "no signal yet" (not connected, or not yet checked) - never
                // fabricated, mirrors the detail view's google_verification handling.
                'google_coverage_state' => $google_coverage_state,
                'google_clicks' => $google_clicks,
                'google_position' => $google_position,
                'google_sessions' => $google_sessions,
                'google_engagement_rate' => $google_engagement_rate,
                'source' => 'api',
            ];
        }
        $this->latest_content_scores_meta = $this->build_content_scores_meta(
            $scan_id,
            $scan_tier,
            $scan_layers,
            count($rows),
            'api'
        );

        return $rows;
    }

    private function get_content_scores_index(): array
    {
        if ($this->content_scores_index_cache !== null) {
            return $this->content_scores_index_cache;
        }

        $index = [];
        foreach ($this->get_content_scores_overview() as $row) {
            if (!isset($row['id'])) {
                continue;
            }
            $index[(int) $row['id']] = [
                'icap_score' => (string) $row['icap_score'],
            ];
        }

        $this->content_scores_index_cache = $index;

        return $index;
    }

    /**
     * The score from the on-site checks, for a post the scan service hasn't scored.
     */
    private function build_local_score_data(int $post_id): array
    {
        $score = ICap_SEO_Local_Checks::stored_score($post_id);

        return [
            'icap_score' => $score !== null ? sprintf('%d/100', $score) : __('Not checked', 'icap-seo'),
            'icap_score_numeric' => $score,
            'local_partial' => ICap_SEO_Local_Checks::stored_score_is_partial($post_id),
        ];
    }

    private function normalize_approved_issue_codes(array $approved_issue_codes): array
    {
        $normalized = [];
        foreach ($approved_issue_codes as $issue_code) {
            $candidate = sanitize_key((string) $issue_code);
            if ($candidate !== '') {
                $normalized[] = $candidate;
            }
        }

        return array_values(array_unique($normalized));
    }

    private function is_api_connection_configured(): bool
    {
        $settings = $this->get_connection_settings();
        return !empty($settings['api_base_url']) && !empty($settings['site_token']) && !empty($settings['site_id']);
    }
    private function resolve_registration_token(): string
    {
        if (defined('ICAP_SEO_REGISTRATION_TOKEN')) {
            $constant_value = sanitize_text_field((string) ICAP_SEO_REGISTRATION_TOKEN);
            if ($constant_value !== '') {
                return $constant_value;
            }
        }

        $settings = $this->get_connection_settings();
        if (!empty($settings['registration_token']) && is_string($settings['registration_token'])) {
            return sanitize_text_field($settings['registration_token']);
        }

        return '';
    }

    private function extract_error_code(array $result): string
    {
        if (isset($result['error']['code']) && is_string($result['error']['code'])) {
            return sanitize_key($result['error']['code']);
        }

        return '';
    }

    private function extract_http_status(array $result): int
    {
        if (isset($result['error']['http_status']) && is_numeric($result['error']['http_status'])) {
            return (int) $result['error']['http_status'];
        }

        if (isset($result['http_status']) && is_numeric($result['http_status'])) {
            return (int) $result['http_status'];
        }

        return 0;
    }

    private function is_endpoint_missing_error(array $result): bool
    {
        return $this->extract_http_status($result) === 404;
    }

    private function is_server_error_response(array $result): bool
    {
        $status_code = $this->extract_http_status($result);

        return $status_code >= 500;
    }

    public function last_error_code(): string
    {
        return $this->last_error_code;
    }

    private function api_request(string $method, string $path, array $body = [], array $query = [], bool $requires_auth = true, array $extra_headers = [], int $timeout_seconds = 3): array
    {
        $this->last_error_code = '';
        $settings = $this->get_connection_settings();

        if (empty($settings['api_base_url'])) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'api_base_url_missing',
                    'message' => 'The iCap SEO service address is not configured.',
                ],
            ];
        }
        if ($requires_auth && (empty($settings['site_token']) || empty($settings['site_id']))) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'not_configured',
                    'message' => 'Site ID and Site Token are required.',
                ],
            ];
        }

        $url = rtrim($settings['api_base_url'], '/') . '/' . ltrim($path, '/');
        if (!empty($query)) {
            $url = add_query_arg($query, $url);
        }

        $headers = [
            'X-ICAP-Plugin-Version' => ICAP_SEO_VERSION,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
        if ($requires_auth) {
            $headers['Authorization'] = 'Bearer ' . $settings['site_token'];
            $headers['X-ICAP-Site-Id'] = $settings['site_id'];
        }
        if (!empty($extra_headers)) {
            $headers = array_merge($headers, $extra_headers);
        }

        $args = [
            'method' => strtoupper($method),
            'timeout' => $timeout_seconds,
            'headers' => $headers,
        ];

        if ($args['method'] !== 'GET' && !empty($body)) {
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return [
                'success' => false,
                'error' => [
                    'code' => 'network_error',
                    'message' => $response->get_error_message(),
                ],
            ];
        }

        $status_code = (int) wp_remote_retrieve_response_code($response);
        $raw_body = wp_remote_retrieve_body($response);
        $decoded_body = json_decode((string) $raw_body, true);

        if ($status_code >= 400) {
            $error_payload = is_array($decoded_body) ? ($decoded_body['error'] ?? []) : [];
            if (($error_payload['code'] ?? '') === 'premium_required' && $this->is_premium()) {
                // The service says this site isn't Premium but the cached billing state says it
                // is, so the cache is out of date. Re-read it on the next dashboard load.
                $this->update_connection_settings([
                    'last_billing_checked_at' => '',
                ]);
            }
            $this->last_error_code = isset($error_payload['code']) ? sanitize_key((string) $error_payload['code']) : 'api_error';
            return [
                'success' => false,
                'error' => [
                    'code' => isset($error_payload['code']) ? (string) $error_payload['code'] : 'api_error',
                    'message' => isset($error_payload['message']) ? (string) $error_payload['message'] : sprintf('API request failed with status %d.', $status_code),
                    'http_status' => $status_code,
                ],
            ];
        }

        if (is_array($decoded_body) && array_key_exists('success', $decoded_body)) {
            if (empty($decoded_body['success']) && isset($decoded_body['error']['code']) && is_string($decoded_body['error']['code'])) {
                $this->last_error_code = sanitize_key($decoded_body['error']['code']);
            }
            return [
                'success' => (bool) $decoded_body['success'],
                'data' => isset($decoded_body['data']) && is_array($decoded_body['data']) ? $decoded_body['data'] : [],
                'error' => isset($decoded_body['error']) && is_array($decoded_body['error']) ? $decoded_body['error'] : [],
                'http_status' => $status_code,
            ];
        }

        return [
            'success' => true,
            'data' => is_array($decoded_body) ? $decoded_body : [],
            'http_status' => $status_code,
        ];
    }
}
