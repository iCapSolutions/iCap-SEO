<?php


if (!defined('ABSPATH')) {
    exit;
}

class ICap_SEO_Admin
{
    private ICap_SEO_Service_Client $service_client;
    private const SCORE_COLUMN_KEY = 'icap_seo_score';
    private const NOTICE_QUERY_KEY = 'icap_seo_notice';
    // Markers that earlier versions placed around edited content. Nothing adds them
    // now; they are only stripped when content is read.
    private const SEO_CHANGE_COMMENT_START = '<!-- SEO by iCap - https://icapsolutions.com -->';
    private const SEO_CHANGE_COMMENT_END = '<!-- /SEO by iCap - https://icapsolutions.com -->';
    private const REMEDIATION_HISTORY_META_KEY = '_icap_seo_remediation_history';
    private const REMEDIATION_SUMMARY_META_KEY = 'icap_seo_last_remediation_summary';
    private const META_DESCRIPTION_META_KEY = '_icap_seo_meta_description';
    // Read by ICap_SEO_Output, which uses the literal key.
    private const SEARCH_TITLE_META_KEY = '_icap_seo_search_title';
    // Near page one: suggestions waiting for review, and what was applied with the
    // page's position that day, for the before/after on the SEO Performance tab.
    private const NEAR_PAGE_ONE_DRAFT_META_KEY = '_icap_seo_near_page_one_draft';
    private const NEAR_PAGE_ONE_APPLIED_META_KEY = '_icap_seo_near_page_one_applied';
    private const NEAR_PAGE_ONE_TITLE_MAX_LENGTH = 70;
    // Bulk alt text: suggestions waiting for review (site-wide, not per user), the
    // images written per click (two AI requests of five), and how many pages are read.
    private const BULK_ALT_DRAFTS_OPTION = 'icap_seo_bulk_alt_drafts';
    private const BULK_ALT_COUNTS_TRANSIENT = 'icap_seo_bulk_alt_counts';
    private const BULK_ALT_IMAGES_PER_RUN = 10;
    private const BULK_ALT_IMAGES_PER_REQUEST = 5;
    private const BULK_ALT_MAX_PAGES = 500;
    private const BULK_ALT_MAX_LENGTH = 125;
    private const NEAR_PAGE_ONE_DESCRIPTION_MAX_LENGTH = 160;
    private const CANONICAL_URL_META_KEY = '_icap_seo_canonical_url';
    private const JSONLD_SCHEMA_TYPE_META_KEY = '_icap_seo_jsonld_schema_type';
    private const JSONLD_SCHEMA_JSON_META_KEY = '_icap_seo_jsonld_schema_json';
    private const APPLIED_ISSUE_CODES_META_KEY = '_icap_seo_applied_issue_codes';
    /** Related pages that get a link when a page nothing links to is fixed. */
    private const INBOUND_LINK_SOURCES = 2;
    private const CONTENT_DEPTH_DRAFT_META_KEY = '_icap_seo_content_depth_draft';
    private const CONTENT_DEPTH_DRAFT_WORD_COUNT_META_KEY = '_icap_seo_content_depth_draft_word_count';
    private const CONTENT_DEPTH_TARGET_WORD_COUNT = 600;
    private const CONTENT_DEPTH_ISSUE_CODES = ['thin_content', 'no_visible_content', 'insufficient_content_depth', 'content_depth_improvement'];
    private const REMEDIATION_HISTORY_MAX_ENTRIES = 15;
    // Review request: shown on this plugin's own page only, per admin user,
    // after two weeks of use and at least one on-site check run.
    private const REVIEW_PROMPT_META_KEY = '_icap_seo_review_prompt';
    private const FIRST_USED_OPTION = 'icap_seo_first_used';
    private const REVIEW_PROMPT_MIN_DAYS = 14;
    private const REVIEW_PROMPT_SNOOZE_DAYS = 30;
    private const REVIEW_URL = 'https://wordpress.org/support/plugin/icap-seo/reviews/#new-post';
    private const READABILITY_DRAFT_META_KEY = '_icap_seo_readability_draft';
    private const READABILITY_ISSUE_CODES = [
        'readability_score_low',
        'readability_long_sentences_high',
        'readability_low_transition_word_usage',
        'readability_passive_voice_high',
    ];
    private const READABILITY_MAX_PARAGRAPHS = 6;
    // Spelling/grammar (infra-batch-scoping-2026-09.md item 5): an on-demand,
    // AI-credit-consuming action, not tied to any scan issue_code (there is no
    // scan-time detection for this by design - see the scoping doc). Same
    // preview/publish/discard draft shape as readability rewrite above, reusing
    // 100% of that plumbing's pattern rather than inventing a second one.
    private const SPELLING_GRAMMAR_DRAFT_META_KEY = '_icap_seo_spelling_grammar_draft';
    // What the current admin last published with an AI action, so the page they land
    // back on can show the change. Per user, short-lived: it only has to survive the redirect.
    private const LAST_AI_CHANGE_TRANSIENT_PREFIX = 'icap_seo_last_ai_change_';
    private const LAST_AI_CHANGE_TTL = 15 * MINUTE_IN_SECONDS;
    private const SPELLING_GRAMMAR_MAX_PARAGRAPHS = 6;
    private const LOCAL_BUSINESS_DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
    private const LOCAL_BUSINESS_TYPES = [
        'LocalBusiness', 'Store', 'Restaurant', 'ProfessionalService', 'MedicalBusiness',
        'Dentist', 'Attorney', 'RealEstateAgent', 'AutomotiveBusiness', 'BeautySalon',
        'HomeAndConstructionBusiness', 'FinancialService',
    ];

    public function __construct(ICap_SEO_Service_Client $service_client)
    {
        $this->service_client = $service_client;
    }


    public function register_menu(): void
    {
        // add_menu_page() renders this as a bare <img> with no width/height
        // constraint of its own - it trusts the file to already be exactly
        // 20x20px. A larger source (e.g. the 158x158 file used in the
        // dashboard header, which our own CSS constrains) renders at full
        // natural size and overflows into the menu items below it.
        $hook_suffix = add_menu_page(
            __('iCap SEO', 'icap-seo'),
            __('iCap SEO', 'icap-seo'),
            'manage_options',
            'icap-seo',
            [$this, 'render_dashboard'],
            ICAP_SEO_PLUGIN_URL . 'assets/images/icap-brand-mark-20.png',
            58
        );

        // Scoped to this plugin's own admin page only (load-{$hook_suffix}), not a
        // site-wide override - every other wp-admin screen keeps WordPress's default
        // "Thank you for creating with WordPress." footer.
        add_action('load-' . $hook_suffix, static function (): void {
            add_filter('admin_footer_text', static function (): string {
                return wp_kses(
                    sprintf(
                        /* translators: %s: "iCap SEO" link to icapsolutions.com */
                        __('Thank you for using %s.', 'icap-seo'),
                        '<a href="https://www.icapsolutions.com">' . esc_html__('iCap SEO', 'icap-seo') . '</a>'
                    ),
                    ['a' => ['href' => []]]
                );
            });
        });
    }

    // Surfaces setup/scan status on WordPress's own Dashboard Home
    // (wp-admin/index.php), not just the plugin's own admin page - every
    // competitor plugin with a free tier ships one, and it's real signal
    // admins already look at daily, not just a logo. Same manage_options
    // gate as the plugin's own menu, since dashboard widgets are otherwise
    // visible to any user role that can see wp-admin/index.php.
    public function register_dashboard_widget(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        wp_add_dashboard_widget(
            'icap_seo_dashboard_widget',
            __('iCap SEO', 'icap-seo'),
            [$this, 'render_dashboard_widget']
        );
    }

    // Canonical light green/yellow/red palette for score bands (Good 80-100,
    // Needs attention 50-79, Poor below 50), shared by every surface that
    // colors a page score: the Overview and Content Scores tabs (dashboard.php),
    // this Dashboard Home widget, and the block/classic editor quick-score
    // panels. Lives here (always loaded) rather than in dashboard.php, which
    // is only included when rendering the plugin's own admin page.
    //
    // Split into two variants because a light color legible as a fill
    // (a ring, bar, or swatch) is too low-contrast to read as text on a white
    // background - light yellow in particular becomes illegible, and darkening
    // it enough to read starts looking brown/orange instead of yellow. Fills
    // use the true light color; text uses a readable, same-hue-family variant.
    public static function score_band_colors(): array
    {
        return [
            'good' => '#7bc47f',
            'warn' => '#f5c518',
            'poor' => '#f28b82',
        ];
    }

    public static function score_band_text_colors(): array
    {
        return [
            'good' => '#2e8f52',
            'warn' => '#b7950b',
            'poor' => '#d1443b',
        ];
    }

    public static function score_band(int $percent): string
    {
        $percent = max(0, min(100, $percent));
        if ($percent >= 80) {
            return 'good';
        }
        if ($percent >= 50) {
            return 'warn';
        }
        return 'poor';
    }

    public static function score_color(int $percent): string
    {
        return self::score_band_colors()[self::score_band($percent)];
    }

    public static function score_text_color(int $percent): string
    {
        return self::score_band_text_colors()[self::score_band($percent)];
    }

    public function render_dashboard_widget(): void
    {
        $band_text_colors = self::score_band_text_colors();

        // Without Premium scans, the widget shows the on-site checks' score, if they've run.
        if (!$this->service_client->is_premium()) {
            $content_scores_url = esc_url(add_query_arg(['page' => 'icap-seo', 'tab' => 'content-scores'], admin_url('admin.php')));
            $local_score = $this->service_client->get_site_score_snapshot(false)['score'];
            echo '<div class="icap-seo-dashboard-widget">';
            if ($local_score !== null) {
                printf(
                    '<p>%s <strong>%s</strong></p>',
                    esc_html__('Overall SEO score:', 'icap-seo'),
                    esc_html((string) $local_score)
                );
            } else {
                echo '<p>' . esc_html__('Run Check all pages in Content Scores to see your site-wide SEO score.', 'icap-seo') . '</p>';
            }
            echo '<p><a href="' . esc_url($content_scores_url) . '" class="button button-primary">'
                . esc_html__('Open Content Scores', 'icap-seo') . '</a></p>';
            echo '</div>';
            return;
        }

        try {
            $configured = $this->service_client->is_api_connection_configured_public();
            $score_snapshot = $this->service_client->get_site_score_snapshot($configured);
            $content_scores = $configured ? $this->service_client->get_content_scores_overview($configured) : [];
            $rollup = $this->build_content_scores_rollup($content_scores);
        } catch (Throwable $e) {
            $configured = false;
            $score_snapshot = ['score' => null, 'status' => 'Degraded mode'];
            $rollup = ['total_pages' => 0, 'total_scored' => 0, 'average' => null, 'bands' => ['good' => 0, 'warn' => 0, 'poor' => 0]];
        }

        $settings_url = esc_url(add_query_arg(['page' => 'icap-seo'], admin_url('admin.php')));
        $content_scores_url = esc_url(add_query_arg(['page' => 'icap-seo', 'tab' => 'content-scores'], admin_url('admin.php')));

        echo '<div class="icap-seo-dashboard-widget">';

        if (!$configured) {
            echo '<p>' . esc_html__('iCap SEO isn\'t connected yet.', 'icap-seo') . '</p>';
            echo '<p><a href="' . esc_url($settings_url) . '" class="button button-primary">'
                . esc_html__('Finish setup', 'icap-seo') . '</a></p>';
            echo '</div>';
            return;
        }

        $poor_count = (int) ($rollup['bands']['poor'] ?? 0);

        echo '<p style="font-size:13px;">';
        if ($score_snapshot['score'] !== null) {
            printf(
                /* translators: %s: overall SEO score, e.g. "79/100" */
                esc_html__('Overall SEO score: %s', 'icap-seo') . '</p>',
                '<strong>' . esc_html((string) $score_snapshot['score']) . '</strong>'
            );
        } else {
            esc_html_e('Connected — awaiting first scan.', 'icap-seo');
            echo '</p>';
        }

        if (($rollup['total_scored'] ?? 0) > 0) {
            printf(
                '<p style="font-size:13px;">%s</p>',
                sprintf(
                    /* translators: %d: number of scanned pages/posts */
                    esc_html(_n('%d page scanned.', '%d pages scanned.', (int) $rollup['total_scored'], 'icap-seo')),
                    (int) $rollup['total_scored']
                )
            );
        }

        if ($poor_count > 0) {
            printf(
                '<p style="font-size:13px;color:%s;font-weight:600;">%s</p>',
                esc_attr($band_text_colors['poor']),
                esc_html(sprintf(
                    /* translators: %d: number of pages scoring below 50 */
                    _n('%d page needs attention (score below 50).', '%d pages need attention (score below 50).', $poor_count, 'icap-seo'),
                    $poor_count
                ))
            );
        }

        echo '<p style="margin-bottom:0;"><a href="' . esc_url($content_scores_url) . '">'
            . esc_html__('View Content Scores', 'icap-seo') . '</a></p>';
        echo '</div>';
    }

    public function register_admin_actions(): void
    {
        add_action('admin_post_icap_seo_save_settings', [$this, 'handle_save_settings']);
        add_action('admin_post_icap_seo_register_site', [$this, 'handle_register_site']);
        add_action('admin_post_icap_seo_request_registration', [$this, 'handle_request_registration']);
        add_action('admin_post_icap_seo_test_connection', [$this, 'handle_test_connection']);
        add_action('admin_post_icap_seo_trigger_scan', [$this, 'handle_trigger_scan']);
        add_action('admin_post_icap_seo_rescan_content', [$this, 'handle_rescan_content']);
        add_action('admin_post_icap_seo_check_billing_status', [$this, 'handle_check_billing_status']);
        add_action('admin_post_icap_seo_start_billing_checkout', [$this, 'handle_start_billing_checkout']);
        add_action('admin_post_icap_seo_open_billing_portal', [$this, 'handle_open_billing_portal']);
        add_action('admin_post_icap_seo_google_connect_start', [$this, 'handle_google_connect_start']);
        add_action('admin_post_icap_seo_google_disconnect', [$this, 'handle_google_disconnect']);
        add_action('admin_post_icap_seo_save_analytics_property', [$this, 'handle_save_analytics_property']);
        add_action('admin_post_icap_seo_save_search_console_property', [$this, 'handle_save_search_console_property']);
        add_action('admin_post_icap_seo_start_ai_credit_checkout', [$this, 'handle_start_ai_credit_checkout']);
        add_action('admin_post_icap_seo_preview_remediation', [$this, 'handle_preview_remediation']);
        add_action('admin_post_icap_seo_apply_remediation', [$this, 'handle_apply_remediation']);
        add_action('admin_post_icap_seo_near_page_one_suggest', [$this, 'handle_near_page_one_suggest']);
        add_action('admin_post_icap_seo_near_page_one_apply', [$this, 'handle_near_page_one_apply']);
        add_action('admin_post_icap_seo_near_page_one_discard', [$this, 'handle_near_page_one_discard']);
        add_action('admin_post_icap_seo_near_page_one_undo', [$this, 'handle_near_page_one_undo']);
        add_action('admin_post_icap_seo_near_page_one_section', [$this, 'handle_near_page_one_section']);
        add_action('admin_post_icap_seo_bulk_alt_generate', [$this, 'handle_bulk_alt_generate']);
        add_action('admin_post_icap_seo_bulk_alt_apply', [$this, 'handle_bulk_alt_apply']);
        add_action('admin_post_icap_seo_bulk_alt_discard', [$this, 'handle_bulk_alt_discard']);
        add_action('admin_post_icap_seo_preview_content_depth', [$this, 'handle_preview_content_depth']);
        add_action('admin_post_icap_seo_publish_content_depth', [$this, 'handle_publish_content_depth']);
        add_action('admin_post_icap_seo_discard_content_depth', [$this, 'handle_discard_content_depth']);
        add_action('admin_post_icap_seo_preview_readability_rewrite', [$this, 'handle_preview_readability_rewrite']);
        add_action('admin_post_icap_seo_publish_readability_rewrite', [$this, 'handle_publish_readability_rewrite']);
        add_action('admin_post_icap_seo_discard_readability_rewrite', [$this, 'handle_discard_readability_rewrite']);
        add_action('admin_post_icap_seo_preview_spelling_grammar', [$this, 'handle_preview_spelling_grammar']);
        add_action('admin_post_icap_seo_publish_spelling_grammar', [$this, 'handle_publish_spelling_grammar']);
        add_action('admin_post_icap_seo_discard_spelling_grammar', [$this, 'handle_discard_spelling_grammar']);
        add_action('admin_post_icap_seo_add_redirect', [$this, 'handle_add_redirect']);
        add_action('admin_post_icap_seo_delete_redirect', [$this, 'handle_delete_redirect']);
        add_action('admin_post_icap_seo_dismiss_404', [$this, 'handle_dismiss_404']);
        add_action('admin_post_icap_seo_dismiss_notification', [$this, 'handle_dismiss_notification']);
        add_action('admin_post_icap_seo_review_prompt', [$this, 'handle_review_prompt']);
        add_action('admin_post_icap_seo_save_local_business', [$this, 'handle_save_local_business']);
        add_action('add_meta_boxes', [$this, 'register_remediation_meta_boxes']);
        add_filter('allowed_redirect_hosts', [$this, 'add_allowed_redirect_hosts']);
    }

    /**
     * wp_safe_redirect() only allows same-host redirects unless the target
     * host is explicitly allowlisted here. The four redirects this plugin
     * issues (Stripe Checkout, Stripe Billing Portal, Google OAuth) all go
     * to one of these hosts - never to anything user- or
     * attacker-controlled, since each URL comes from our own backend API's
     * response, not directly from request input. wordpress.org is the review
     * request's fixed REVIEW_URL.
     */
    public function add_allowed_redirect_hosts(array $hosts): array
    {
        return array_merge($hosts, [
            'checkout.stripe.com',
            'billing.stripe.com',
            'accounts.google.com',
            'wordpress.org',
        ]);
    }
    public function register_list_table_columns(): void
    {
        add_filter('manage_posts_columns', [$this, 'add_score_columns']);
        add_filter('manage_pages_columns', [$this, 'add_score_columns']);
        add_action('manage_posts_custom_column', [$this, 'render_score_columns'], 10, 2);
        add_action('manage_pages_custom_column', [$this, 'render_score_columns'], 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_list_column_styles']);
    }

    public function add_score_columns(array $columns): array
    {
        $inserted = [];

        foreach ($columns as $key => $value) {
            $inserted[$key] = $value;

            if ($key === 'title') {
                $inserted[self::SCORE_COLUMN_KEY] = __('iCap Score', 'icap-seo');
            }
        }

        return $inserted;
    }

    public function render_score_columns(string $column_name, int $post_id): void
    {
        if ($column_name !== self::SCORE_COLUMN_KEY) {
            return;
        }

        $score_data = $this->service_client->get_content_score_for_post($post_id);

        echo esc_html($score_data['icap_score']);
    }

    public function enqueue_list_column_styles(string $hook): void
    {
        if ($hook !== 'edit.php') {
            return;
        }

        wp_register_style('icap-seo-list-columns', false, [], ICAP_SEO_VERSION);
        wp_enqueue_style('icap-seo-list-columns');
        wp_add_inline_style('icap-seo-list-columns', '.column-icap_seo_score { width: 9%; }');
    }

    public function render_dashboard(): void
    {
        $active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        // Setup Wizard and Settings became the Account tab; older links still land there.
        if (in_array($active_tab, ['setup-wizard', 'settings'], true)) {
            $active_tab = 'account';
        }
        $notice_code = isset($_GET[self::NOTICE_QUERY_KEY]) ? sanitize_key(wp_unslash($_GET[self::NOTICE_QUERY_KEY])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        $billing_state = isset($_GET['billing']) ? sanitize_key(wp_unslash($_GET['billing'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        $google_connected = isset($_GET['google_connected']) ? sanitize_key(wp_unslash($_GET['google_connected'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        $google_connect_error = isset($_GET['google_connect_error']) ? sanitize_key(wp_unslash($_GET['google_connect_error'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        if ($google_connected === '1') {
            // Back from Google: the cached reports predate the connection.
            $this->service_client->clear_seo_performance_cache();
        }
        if ($notice_code === '') {
            if ($billing_state === 'success') {
                $notice_code = 'billing_checkout_returned';
            } elseif ($billing_state === 'cancel') {
                $notice_code = 'billing_checkout_cancelled';
            } elseif ($billing_state === 'portal') {
                $notice_code = 'billing_portal_returned';
            } elseif ($billing_state === 'ai_credit_success') {
                $notice_code = 'ai_credit_checkout_returned';
            } elseif ($billing_state === 'ai_credit_cancel') {
                $notice_code = 'ai_credit_checkout_cancelled';
            } elseif ($google_connected === '1') {
                $notice_code = 'google_connected';
            } elseif ($google_connect_error === 'invalid_state') {
                $notice_code = 'google_connect_invalid_state';
            } elseif ($google_connect_error === 'consent_denied') {
                $notice_code = 'google_connect_consent_denied';
            } elseif ($google_connect_error !== '') {
                $notice_code = 'google_connect_failed';
            }
        }
        if (in_array($billing_state, ['success', 'ai_credit_success', 'portal'], true) && $this->service_client->is_api_connection_configured_public()) {
            // Refresh the cached billing state and AI credit balance immediately on return
            // from a completed purchase or the billing portal, so a new Premium subscription,
            // plan switch, cancellation, or credit total shows right away instead of waiting
            // for the next billing-status check.
            $this->service_client->get_subscription_status(true);
        } else {
            $this->service_client->refresh_billing_state_if_stale();
        }
        $service_is_premium = $this->service_client->is_premium();
        $service_is_registered = $this->service_client->is_api_connection_configured_public();
        $connection_settings = $this->service_client->get_connection_settings();
        $google_connection_status = ['status' => 'not_connected'];
        if ($this->service_client->is_api_connection_configured_public()) {
            // Live check (cheap read on the backend, no Google API call) rather than
            // cached in icap_seo_settings like billing status - this tab should always
            // reflect the real connection state, and unlike billing there's no Stripe
            // API cost on the other end to avoid.
            $google_status_result = $this->service_client->get_google_connection_status();
            if ($google_status_result['success'] && isset($google_status_result['data']) && is_array($google_status_result['data'])) {
                $google_connection_status = $google_status_result['data'];
            }
        }
        // Discovery is a handful of live Google Admin API calls, not a cheap status read -
        // only run it on the Account tab, and only when it's actually needed (Analytics
        // granted but no property picked yet), not on every tab load like the status check
        // above.
        $analytics_property_candidates = [];
        // Distinct from "discovery ran and genuinely found zero" - a failed discovery
        // call (e.g. a misconfigured Google Cloud project) must never render as "no
        // properties found," which would be a real, false statement about the tenant's
        // Google account rather than a report of our own error.
        $analytics_discovery_failed = false;
        $analytics_scope_granted = in_array(
            'https://www.googleapis.com/auth/analytics.readonly',
            $google_connection_status['granted_scopes'] ?? [],
            true
        );
        // A GET-only re-run flag, not a state change itself (no nonce needed) - lets the
        // "Change property" link on the Account tab re-trigger discovery even when a
        // property_id is already saved, which the empty() check below otherwise blocks
        // forever once ANY property (including a wrong auto-discovered one) is saved.
        $refresh_analytics_property = isset($_GET['refresh_analytics_property']) && sanitize_key(wp_unslash($_GET['refresh_analytics_property'])) === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        if (
            $active_tab === 'account'
            && $service_is_registered
            && $analytics_scope_granted
            && (empty($google_connection_status['analytics_property_id']) || $refresh_analytics_property)
        ) {
            $candidates_result = $this->service_client->get_analytics_property_candidates();
            if ($candidates_result['success'] && isset($candidates_result['data']['candidates'])) {
                $analytics_property_candidates = $candidates_result['data']['candidates'];
            } else {
                $analytics_discovery_failed = true;
            }
        }
        // Search Console has no scope gate (webmasters.readonly is always granted on
        // connect, unlike analytics.readonly) - discovery only needs "connected" and "no
        // property picked yet." Same failed-discovery-vs-genuinely-zero distinction as
        // the Analytics block above.
        $search_console_property_candidates = [];
        $search_console_discovery_failed = false;
        $refresh_search_console_property = isset($_GET['refresh_search_console_property']) && sanitize_key(wp_unslash($_GET['refresh_search_console_property'])) === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        if (
            $active_tab === 'account'
            && $service_is_registered
            && ($google_connection_status['status'] ?? '') === 'connected'
            && (empty($google_connection_status['search_console_property_url']) || $refresh_search_console_property)
        ) {
            $sc_candidates_result = $this->service_client->get_search_console_property_candidates();
            if ($sc_candidates_result['success'] && isset($sc_candidates_result['data']['candidates'])) {
                $search_console_property_candidates = $sc_candidates_result['data']['candidates'];
            } else {
                $search_console_discovery_failed = true;
            }
        }
        $score_snapshot = [
            'score' => null,
            'last_scan' => $connection_settings['last_sync_at'] ?: null,
            'status' => $this->service_client->is_api_connection_configured_public() ? 'Connected (awaiting scan data)' : 'Not connected',
        ];
        $recommendation_preview = [
            'items' => [],
            'source' => 'placeholder',
        ];
        $content_scores = [];
        $content_scores_rollup = [];
        $content_scores_orderby = 'title';
        $content_scores_order = 'asc';
        $scan_status_data = [];
        $latest_content_scores_meta = [];
        $seo_performance = [];
        $detail_seo_performance = [];
        $keywords_orderby = 'clicks';
        $keywords_order = 'desc';
        $seo_performance_pages_orderby = 'clicks';
        $seo_performance_pages_order = 'desc';
        $site_analytics_pages_orderby = 'sessions';
        $site_analytics_pages_order = 'desc';
        $selected_content_key = '';
        $content_score_detail = [];
        $content_score_detail_error = '';
        $remediation_preview = [];
        $remediation_preview_error = '';
        $remediation_audit_entries = [];
        $locally_applied_issue_codes = [];
        $current_meta_description_value = '';
        $content_depth_draft = ['html' => '', 'word_count' => 0];
        $readability_draft_paragraphs = [];
        $spelling_grammar_draft_paragraphs = [];
        $content_detail_is_posts_page = false;
        $content_detail_is_local = false;
        $seo_recommendation_catalog = $this->get_seo_recommendation_catalog();
        $allow_live_fetch = $this->service_client->is_api_connection_configured_public();
        $registration_challenge = [];
        $registration_started = $active_tab === 'account' && $this->is_registration_start_confirmed();
        $redirects = $active_tab === 'redirects' ? $this->get_redirects() : [];
        $log_404 = in_array($active_tab, ['redirects', 'notifications'], true) ? $this->get_404_log() : [];
        $redirects_orderby = 'source';
        $redirects_order = 'asc';
        $log_404_orderby = 'hits';
        $log_404_order = 'desc';
        if ($active_tab === 'redirects') {
            // Redirects and the 404 log are two separate tables on this one tab, so each
            // needs its own orderby/order param pair (redirects_*/log_404_* instead of the
            // generic orderby/order every other tab's single table uses) - otherwise
            // sorting one table would silently also re-sort the other.
            $redirects_sorted = $this->sort_rows_by_request(
                $redirects,
                [
                    'source' => static fn(array $row) => strtolower((string) ($row['source'] ?? '')),
                    'target' => static fn(array $row) => strtolower((string) ($row['target'] ?? '')),
                    'type' => static fn(array $row) => (string) ($row['type'] ?? ''),
                ],
                'source',
                'asc',
                'redirects_orderby',
                'redirects_order'
            );
            $redirects = $redirects_sorted['rows'];
            $redirects_orderby = $redirects_sorted['orderby'];
            $redirects_order = $redirects_sorted['order'];

            $log_404_sorted = $this->sort_rows_by_request(
                $log_404,
                [
                    'path' => static fn(array $row) => strtolower((string) ($row['path'] ?? '')),
                    'hits' => static fn(array $row) => (int) ($row['hits'] ?? 0),
                    'last_seen' => static fn(array $row) => (string) ($row['last_seen'] ?? ''),
                    'referrer' => static fn(array $row) => strtolower((string) ($row['referrer'] ?? '')),
                ],
                'hits',
                'desc',
                'log_404_orderby',
                'log_404_order'
            );
            $log_404 = $log_404_sorted['rows'];
            $log_404_orderby = $log_404_sorted['orderby'];
            $log_404_order = $log_404_sorted['order'];
        }
        $local_business = $active_tab === 'local-seo' ? $this->get_local_business() : [];
        $local_business_days = self::LOCAL_BUSINESS_DAYS;
        $local_business_types = self::LOCAL_BUSINESS_TYPES;
        $notifications = $active_tab === 'notifications'
            ? $this->get_notifications($connection_settings, $google_connection_status, $log_404)
            : [];

        try {
            if ($active_tab === 'overview') {
                $score_snapshot = $this->service_client->get_site_score_snapshot($allow_live_fetch);
            }

            // Google reports are free for registered sites; unregistered sites see a
            // registration panel instead.
            if ($service_is_registered && in_array($active_tab, ['seo-performance', 'site-analytics', 'keywords'], true)) {
                $seo_performance = $this->service_client->get_seo_performance($allow_live_fetch);

                // Each block below re-sorts the already-fetched (server-capped top-20) rows
                // in place - a pure front-end reorder, no extra API call, same shape as the
                // Content Scores table's orderby/order handling above.
                if ($active_tab === 'keywords' && isset($seo_performance['gsc']['keywords']) && is_array($seo_performance['gsc']['keywords'])) {
                    $keywords_sorted = $this->sort_rows_by_request(
                        $seo_performance['gsc']['keywords'],
                        [
                            'query' => static fn(array $row) => strtolower((string) ($row['query'] ?? '')),
                            'clicks' => static fn(array $row) => (int) ($row['clicks'] ?? 0),
                            'impressions' => static fn(array $row) => (int) ($row['impressions'] ?? 0),
                            'ctr' => static fn(array $row) => (float) ($row['ctr'] ?? 0),
                            // Lower position is better (position 1 = top result).
                            'position' => static fn(array $row) => (float) ($row['position'] ?? 0),
                        ],
                        'clicks',
                        'desc'
                    );
                    $seo_performance['gsc']['keywords'] = $keywords_sorted['rows'];
                    $keywords_orderby = $keywords_sorted['orderby'];
                    $keywords_order = $keywords_sorted['order'];
                }

                if ($active_tab === 'seo-performance' && isset($seo_performance['gsc']['pages']) && is_array($seo_performance['gsc']['pages'])) {
                    $seo_performance_pages_sorted = $this->sort_rows_by_request(
                        $seo_performance['gsc']['pages'],
                        [
                            'url' => static fn(array $row) => strtolower((string) ($row['url'] ?? '')),
                            'clicks' => static fn(array $row) => (int) ($row['clicks'] ?? 0),
                            'impressions' => static fn(array $row) => (int) ($row['impressions'] ?? 0),
                            'ctr' => static fn(array $row) => (float) ($row['ctr'] ?? 0),
                            'position' => static fn(array $row) => (float) ($row['position'] ?? 0),
                        ],
                        'clicks',
                        'desc'
                    );
                    $seo_performance['gsc']['pages'] = $seo_performance_pages_sorted['rows'];
                    $seo_performance_pages_orderby = $seo_performance_pages_sorted['orderby'];
                    $seo_performance_pages_order = $seo_performance_pages_sorted['order'];
                }

                if ($active_tab === 'site-analytics' && isset($seo_performance['ga4']['pages']) && is_array($seo_performance['ga4']['pages'])) {
                    $site_analytics_pages_sorted = $this->sort_rows_by_request(
                        $seo_performance['ga4']['pages'],
                        [
                            'path' => static fn(array $row) => strtolower((string) ($row['path'] ?? '')),
                            'sessions' => static fn(array $row) => (int) ($row['sessions'] ?? 0),
                            'page_views' => static fn(array $row) => (int) ($row['page_views'] ?? 0),
                            'users' => static fn(array $row) => (int) ($row['users'] ?? 0),
                            'engagement_rate' => static fn(array $row) => (float) ($row['engagement_rate'] ?? 0),
                        ],
                        'sessions',
                        'desc'
                    );
                    $seo_performance['ga4']['pages'] = $site_analytics_pages_sorted['rows'];
                    $site_analytics_pages_orderby = $site_analytics_pages_sorted['orderby'];
                    $site_analytics_pages_order = $site_analytics_pages_sorted['order'];
                }
            }

            if ($active_tab === 'content-scores' || $active_tab === 'overview') {
                $content_scores = $this->service_client->get_content_scores_overview($allow_live_fetch);
                $latest_content_scores_meta = $this->service_client->get_latest_content_scores_meta();

                if ($active_tab === 'content-scores') {
                    // Front-end-only aggregation over the same rows the table below
                    // already renders - no separate API call.
                    $content_scores_rollup = $this->build_content_scores_rollup($content_scores);

                    $content_scores_sorted = $this->sort_rows_by_request(
                        $content_scores,
                        [
                            // No-data (null) rows sort as if they had zero clicks/sessions/
                            // engagement - there's no meaningful "worse than zero" for a
                            // count - but as the WORST possible position, not zero/best,
                            // since position 1 is the best result.
                            'title' => static fn(array $row) => (isset($row['title']) && is_string($row['title'])) ? strtolower($row['title']) : '',
                            'score' => static fn(array $row) => isset($row['icap_score_numeric']) ? (int) $row['icap_score_numeric'] : 0,
                            'clicks' => static fn(array $row) => isset($row['google_clicks']) ? (int) $row['google_clicks'] : 0,
                            'position' => static fn(array $row) => isset($row['google_position']) ? (float) $row['google_position'] : PHP_FLOAT_MAX,
                            'sessions' => static fn(array $row) => isset($row['google_sessions']) ? (int) $row['google_sessions'] : 0,
                            'engagement' => static fn(array $row) => isset($row['google_engagement_rate']) ? (float) $row['google_engagement_rate'] : 0.0,
                        ],
                        'title',
                        'asc'
                    );
                    $content_scores = $content_scores_sorted['rows'];
                    $content_scores_orderby = $content_scores_sorted['orderby'];
                    $content_scores_order = $content_scores_sorted['order'];

                    $selected_content_key = isset($_GET['content_key']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
                        ? sanitize_text_field((string) wp_unslash($_GET['content_key'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
                        : '';
                    if ($selected_content_key !== '') {
                        $detail_result = $this->service_client->get_content_score_detail($selected_content_key, $allow_live_fetch);
                        if (!empty($detail_result['success'])) {
                            $content_score_detail = isset($detail_result['data']) && is_array($detail_result['data']) ? $detail_result['data'] : [];
                            // A page Google hasn't indexed gets a sitemap check in its indexing
                            // panel, from the Search Console report (cached on both ends).
                            $detail_coverage = (string) ($content_score_detail['google_verification']['coverage_state'] ?? '');
                            if ($detail_coverage !== '' && stripos($detail_coverage, 'indexed') !== 0 && stripos($detail_coverage, 'submitted and indexed') !== 0) {
                                $detail_seo_performance = $this->service_client->get_seo_performance($allow_live_fetch);
                            }
                            $selected_post_id = $this->extract_post_id_from_content_key($selected_content_key);
                            if ($selected_post_id > 0) {
                                $post_detail_state = $this->load_post_detail_state($selected_post_id);
                                $remediation_audit_entries = $post_detail_state['remediation_audit_entries'];
                                $locally_applied_issue_codes = $post_detail_state['locally_applied_issue_codes'];
                                $current_meta_description_value = $post_detail_state['current_meta_description_value'];
                                $content_depth_draft = $post_detail_state['content_depth_draft'];
                                $readability_draft_paragraphs = $post_detail_state['readability_draft_paragraphs'];
                                $spelling_grammar_draft_paragraphs = $post_detail_state['spelling_grammar_draft_paragraphs'];
                                $content_detail_is_posts_page = $post_detail_state['content_detail_is_posts_page'];
                            }

                            $open_issue_codes = $this->filter_open_issue_codes(
                                $this->extract_issue_codes_from_detail($content_score_detail),
                                $locally_applied_issue_codes
                            );
                            $preview_result = $this->service_client->get_content_remediation_preview(
                                $selected_content_key,
                                $open_issue_codes,
                                $allow_live_fetch
                            );
                            if (!empty($preview_result['success'])) {
                                $remediation_preview = isset($preview_result['data']) && is_array($preview_result['data']) ? $preview_result['data'] : [];
                                if (isset($remediation_preview['proposed_changes']) && is_array($remediation_preview['proposed_changes'])) {
                                    $remediation_preview['proposed_changes'] = array_values(array_filter(
                                        $remediation_preview['proposed_changes'],
                                        static function ($change_row) use ($locally_applied_issue_codes): bool {
                                            if (!is_array($change_row)) {
                                                return false;
                                            }
                                            $code = isset($change_row['issue_code']) ? sanitize_key((string) $change_row['issue_code']) : '';
                                            return $code === '' || !in_array($code, $locally_applied_issue_codes, true);
                                        }
                                    ));
                                    if (!isset($remediation_preview['summary']) || !is_array($remediation_preview['summary'])) {
                                        $remediation_preview['summary'] = [];
                                    }
                                    $remediation_preview['summary']['proposed_change_count'] = count($remediation_preview['proposed_changes']);
                                }
                            } else {
                                $remediation_preview_error = isset($preview_result['error']['message']) && is_string($preview_result['error']['message'])
                                    ? sanitize_text_field($preview_result['error']['message'])
                                    : __('Unable to load remediation preview right now.', 'icap-seo');
                            }
                        } else {
                            // Unregistered sites can't reach the backend. The free checks still run here
                            // on the post itself, so show them instead of an error.
                            $detail_error_code = isset($detail_result['error']['code']) && is_string($detail_result['error']['code'])
                                ? sanitize_key($detail_result['error']['code'])
                                : '';
                            $local_post_id = $this->extract_post_id_from_content_key($selected_content_key);
                            $local_only_detail = null;
                            if (in_array($detail_error_code, ['live_fetch_disabled', 'site_not_configured', 'premium_required', 'content_not_found'], true) && $local_post_id > 0) {
                                $local_only_detail = ICap_SEO_Local_Checks::detail_for_post($local_post_id);
                            }
                            if (!empty($local_only_detail)) {
                                // Same detail view as a scanned page, built from the on-site checks, so
                                // every free check and its fix works without registering.
                                $content_score_detail = $this->build_local_content_detail($local_post_id, $local_only_detail);
                                $content_detail_is_local = true;
                                $post_detail_state = $this->load_post_detail_state($local_post_id);
                                $remediation_audit_entries = $post_detail_state['remediation_audit_entries'];
                                // The on-site checks re-run on every load, so an applied fix shows as
                                // passing right away instead of waiting for a rescan.
                                $locally_applied_issue_codes = [];
                                $current_meta_description_value = $post_detail_state['current_meta_description_value'];
                                $content_depth_draft = $post_detail_state['content_depth_draft'];
                                $readability_draft_paragraphs = $post_detail_state['readability_draft_paragraphs'];
                                $spelling_grammar_draft_paragraphs = $post_detail_state['spelling_grammar_draft_paragraphs'];
                                $content_detail_is_posts_page = $post_detail_state['content_detail_is_posts_page'];
                            } else {
                                $content_score_detail_error = isset($detail_result['error']['message']) && is_string($detail_result['error']['message'])
                                    ? sanitize_text_field($detail_result['error']['message'])
                                    : __('Unable to load content score details right now.', 'icap-seo');
                            }
                        }
                    }
                }
            }

            if ($active_tab === 'overview') {
                $scan_status_result = $this->service_client->get_scan_status(null, $allow_live_fetch);
                $scan_status_data = $scan_status_result['success'] ? $scan_status_result['data'] : [];
                if (empty($latest_content_scores_meta)) {
                    $this->service_client->get_content_scores_overview($allow_live_fetch);
                    $latest_content_scores_meta = $this->service_client->get_latest_content_scores_meta();
                }
                if (empty($scan_status_data) && !empty($latest_content_scores_meta['scan_id'])) {
                    $scan_status_data = [
                        'scan_id' => $latest_content_scores_meta['scan_id'],
                        'scan_tier' => $latest_content_scores_meta['scan_tier'] ?? '',
                        'scan_layers' => $latest_content_scores_meta['scan_layers'] ?? [],
                        'status' => 'completed',
                    ];
                }
            }

            // The challenge comes from the iCap SEO service, so it's only requested once the
            // admin has chosen to continue. Applies to a connected site too: re-registering
            // needs a fresh token, since tokens are single-use.
            if ($registration_started) {
                $challenge_result = $this->service_client->get_registration_challenge();
                if (!empty($challenge_result['success'])) {
                    $registration_challenge = $challenge_result['data'];
                }
            }
        } catch (Throwable $e) {
            $notice_code = 'render_fallback';
            $score_snapshot = [
                'score' => null,
                'last_scan' => null,
                'status' => 'Degraded mode',
            ];
            $recommendation_preview = [
                'items' => [],
                'source' => 'fallback',
            ];
            $content_scores = [];
            $scan_status_data = [];
            $latest_content_scores_meta = [];
            $seo_performance = [];
            $remediation_preview = [];
            $remediation_preview_error = '';
            $remediation_audit_entries = [];
            $locally_applied_issue_codes = [];
            $current_meta_description_value = '';
            $content_depth_draft = ['html' => '', 'word_count' => 0];
            $readability_draft_paragraphs = [];
            $spelling_grammar_draft_paragraphs = [];
        }

        $show_review_prompt = $this->should_show_review_prompt();

        include ICAP_SEO_PLUGIN_DIR . 'admin/views/dashboard.php';
    }

    /**
     * WordPress.org review request. No activation hook records an install
     * date, so the first visit to this page starts the two-week clock (for
     * existing installs too). It also waits for the on-site checks to have
     * run at least once, so it never asks before the plugin has done anything.
     * "Maybe later" snoozes it for this user; a review or "Don't ask again"
     * hides it for this user for good. The icap_seo_show_review_prompt filter
     * lets a test site force it on to see it.
     */
    private function should_show_review_prompt(): bool
    {
        $first_used = (int) get_option(self::FIRST_USED_OPTION, 0);
        if ($first_used === 0) {
            $first_used = time();
            update_option(self::FIRST_USED_OPTION, $first_used, false);
        }

        $eligible = time() - $first_used >= self::REVIEW_PROMPT_MIN_DAYS * DAY_IN_SECONDS
            && ICap_SEO_Local_Checks::last_check_time() !== '';

        $state = get_user_meta(get_current_user_id(), self::REVIEW_PROMPT_META_KEY, true);
        if (is_array($state)) {
            if (($state['state'] ?? '') === 'done') {
                $eligible = false;
            } elseif (($state['state'] ?? '') === 'later' && (int) ($state['until'] ?? 0) > time()) {
                $eligible = false;
            }
        }

        return (bool) apply_filters('icap_seo_show_review_prompt', $eligible);
    }

    public function handle_review_prompt(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_review_prompt');

        $choice = isset($_POST['review_choice']) ? sanitize_key(wp_unslash($_POST['review_choice'])) : '';
        $user_id = get_current_user_id();
        if ($choice === 'later') {
            update_user_meta($user_id, self::REVIEW_PROMPT_META_KEY, [
                'state' => 'later',
                'until' => time() + self::REVIEW_PROMPT_SNOOZE_DAYS * DAY_IN_SECONDS,
            ]);
        } elseif (in_array($choice, ['review', 'never'], true)) {
            update_user_meta($user_id, self::REVIEW_PROMPT_META_KEY, ['state' => 'done', 'choice' => $choice]);
        }

        // The review button submits into a new tab, which goes on to WordPress.org;
        // the other two return to the page they were clicked on.
        if ($choice === 'review') {
            wp_safe_redirect(self::REVIEW_URL);
            exit;
        }
        wp_safe_redirect(wp_get_referer() ?: add_query_arg(['page' => 'icap-seo'], admin_url('admin.php')));
        exit;
    }

    /**
     * Per-post state the content detail view needs, for both scanned and on-site-only detail.
     */
    private function load_post_detail_state(int $post_id): array
    {
        $selected_post = get_post($post_id);

        return [
            'remediation_audit_entries' => $this->get_remediation_history_for_post($post_id),
            'locally_applied_issue_codes' => $this->get_applied_issue_codes_for_post($post_id),
            'current_meta_description_value' => $selected_post instanceof WP_Post ? $this->get_current_meta_description_for_post($selected_post) : '',
            'content_depth_draft' => $this->get_content_depth_draft_for_post($post_id),
            'readability_draft_paragraphs' => $this->get_readability_draft_for_post($post_id),
            'spelling_grammar_draft_paragraphs' => $this->get_spelling_grammar_draft_for_post($post_id),
            // A page assigned as the site's Posts page (Settings > Reading) never
            // renders its own post_content on the front end - WordPress shows the
            // blog loop there instead - so content-body recommendations (headings,
            // paragraphs, images, links, content depth) can never be verified fixed
            // there, no matter how many times they're applied and rescanned.
            'content_detail_is_posts_page' => get_option('show_on_front') === 'page'
                && (int) get_option('page_for_posts') === $post_id,
        ];
    }

    /**
     * Content detail in the scan service's shape, built from the on-site checks. The
     * score is the share of on-site checks that passed.
     */
    private function build_local_content_detail(int $post_id, array $local_detail): array
    {
        ICap_SEO_Local_Checks::store_result($post_id, $local_detail);

        return [
            'title' => (string) $local_detail['title'],
            'status' => (string) get_post_status($post_id),
            'post_type' => (string) get_post_type($post_id),
            'permalink' => (string) $local_detail['permalink'],
            'overall_score' => ICap_SEO_Local_Checks::score_for_detail($local_detail),
            'partial' => !empty($local_detail['partial']),
            'category_scores' => [],
            'issues' => $local_detail['issues'],
        ];
    }

    public function handle_save_settings(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_save_settings');

        // Unchecked boxes are absent from the POST, so presence alone means "on".
        $indexnow_enabled = isset($_POST['indexnow_enabled']) ? '1' : '0';

        update_option('icap_seo_indexnow_enabled', $indexnow_enabled, false);

        $this->redirect_with_notice('settings_saved', 'account');
    }

    /**
     * Re-sorts $rows by a GET-param-selected column, using $column_extractors to pull a
     * comparable value for each candidate column. Falls back to $default_orderby/
     * $default_order when the GET params are absent or name a column not in
     * $column_extractors (never trusts the raw param as a column name). Returns the
     * resorted rows plus the orderby/order actually applied, so the view can render the
     * active sort state (header classes, arrow direction) without re-deriving it. Distinct
     * $orderby_param/$order_param let two tables on the same tab (e.g. Redirects + the 404
     * log) carry independent sort state in the same URL.
     */
    private function sort_rows_by_request(
        array $rows,
        array $column_extractors,
        string $default_orderby,
        string $default_order,
        string $orderby_param = 'orderby',
        string $order_param = 'order'
    ): array {
        $orderby = isset($_GET[$orderby_param]) ? sanitize_key(wp_unslash($_GET[$orderby_param])) : $default_orderby; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        if (!array_key_exists($orderby, $column_extractors)) {
            $orderby = $default_orderby;
        }
        $order = isset($_GET[$order_param]) ? strtolower(sanitize_key(wp_unslash($_GET[$order_param]))) : $default_order; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        if (!in_array($order, ['asc', 'desc'], true)) {
            $order = $default_order;
        }

        $extractor = $column_extractors[$orderby];
        usort($rows, static function ($a, $b) use ($extractor, $order): int {
            $comparison = $extractor($a) <=> $extractor($b);
            return $order === 'desc' ? -$comparison : $comparison;
        });

        return ['rows' => $rows, 'orderby' => $orderby, 'order' => $order];
    }

    /**
     * Stored as a single option (array of rows) rather than a custom table -
     * consistent with this plugin's WordPress-native-fields approach, and
     * redirect counts on a typical site are small enough that this doesn't
     * need its own schema.
     */
    private function get_redirects(): array
    {
        $redirects = get_option('icap_seo_redirects', []);

        return is_array($redirects) ? $redirects : [];
    }

    private function normalize_redirect_source(string $source): string
    {
        // Accept a full pasted URL too, not just a path - strip scheme/host if present.
        $path = (string) wp_parse_url($source, PHP_URL_PATH);
        $path = '/' . ltrim($path, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path;
    }

    public function handle_add_redirect(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_add_redirect');

        $source = isset($_POST['redirect_source']) ? sanitize_text_field((string) wp_unslash($_POST['redirect_source'])) : '';
        $target = isset($_POST['redirect_target']) ? esc_url_raw((string) wp_unslash($_POST['redirect_target'])) : '';
        $type = isset($_POST['redirect_type']) ? sanitize_key((string) wp_unslash($_POST['redirect_type'])) : '301';
        if (!in_array($type, ['301', '302'], true)) {
            $type = '301';
        }

        $source = $this->normalize_redirect_source($source);
        if ($source === '' || $source === '/' || $target === '') {
            $this->redirect_with_notice('redirect_invalid', 'redirects');
            return;
        }

        $redirects = $this->get_redirects();
        foreach ($redirects as $existing) {
            if (is_array($existing) && ($existing['source'] ?? '') === $source) {
                $this->redirect_with_notice('redirect_duplicate', 'redirects');
                return;
            }
        }

        $redirects[] = [
            'id' => wp_generate_uuid4(),
            'source' => $source,
            'target' => $target,
            'type' => $type,
            'created_at' => gmdate('c'),
        ];
        update_option('icap_seo_redirects', $redirects, false);

        $this->redirect_with_notice('redirect_added', 'redirects');
    }

    public function handle_delete_redirect(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_delete_redirect');

        $redirect_id = isset($_POST['redirect_id']) ? sanitize_text_field((string) wp_unslash($_POST['redirect_id'])) : '';
        $redirects = array_values(array_filter(
            $this->get_redirects(),
            static fn($row): bool => !is_array($row) || ($row['id'] ?? '') !== $redirect_id
        ));
        update_option('icap_seo_redirects', $redirects, false);

        $this->redirect_with_notice('redirect_deleted', 'redirects');
    }

    private function get_404_log(): array
    {
        $log = get_option('icap_seo_404_log', []);
        $log = is_array($log) ? array_values(array_filter($log, 'is_array')) : [];

        usort($log, static fn($a, $b): int => (int) ($b['hits'] ?? 0) <=> (int) ($a['hits'] ?? 0));

        return array_slice($log, 0, 50);
    }

    public function handle_dismiss_404(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_dismiss_404');

        $path = isset($_POST['404_path']) ? sanitize_text_field((string) wp_unslash($_POST['404_path'])) : '';
        $log = get_option('icap_seo_404_log', []);
        $log = is_array($log) ? array_values(array_filter(
            $log,
            static fn($row): bool => !is_array($row) || ($row['path'] ?? '') !== $path
        )) : [];
        update_option('icap_seo_404_log', $log, false);

        $this->redirect_with_notice('404_dismissed', 'redirects');
    }

    /**
     * Notification center: a single consolidated, dismissible list built
     * entirely from data already loaded/cached elsewhere on every dashboard
     * request ($connection_settings, $google_connection_status) plus the
     * 404 log - deliberately no new live API calls here, this is a UI
     * container around existing signals, not a new data source.
     *
     * Each notification's dismiss state is keyed by id => fingerprint, not
     * just id, so a dismissed notification reappears if the underlying
     * condition changes (e.g. the 404 count grows again after being
     * dismissed at a lower count) instead of staying silently hidden.
     *
     * @return array<int, array{id: string, severity: string, message: string, action_url: string, action_label: string}>
     */
    // Site-wide score distribution for the Content Scores tab - a pure
    // aggregation over rows already fetched by get_content_scores_overview(),
    // no additional API call. Bands mirror the "Good"/"Needs attention"
    // vocabulary already used on the Overview tab's Site Health card, plus a
    // "Poor" band for scores below 50.
    private function build_content_scores_rollup(array $content_scores): array
    {
        $scored_values = [];
        foreach (ICap_SEO_Service_Client::rows_for_site_score($content_scores) as $row) {
            if (isset($row['icap_score_numeric']) && is_numeric($row['icap_score_numeric'])) {
                $scored_values[] = max(0, min(100, (int) $row['icap_score_numeric']));
            }
        }

        $total_scored = count($scored_values);
        $bands = ['good' => 0, 'warn' => 0, 'poor' => 0];
        foreach ($scored_values as $value) {
            if ($value >= 80) {
                $bands['good']++;
            } elseif ($value >= 50) {
                $bands['warn']++;
            } else {
                $bands['poor']++;
            }
        }

        $average = null;
        $median = null;
        if ($total_scored > 0) {
            $average = (int) round(array_sum($scored_values) / $total_scored);
            sort($scored_values);
            $mid = (int) floor($total_scored / 2);
            $median = ($total_scored % 2 === 0)
                ? (int) round(($scored_values[$mid - 1] + $scored_values[$mid]) / 2)
                : $scored_values[$mid];
        }

        return [
            'total_pages' => count($content_scores),
            'total_scored' => $total_scored,
            'average' => $average,
            'median' => $median,
            'bands' => $bands,
        ];
    }

    private function get_notifications(array $connection_settings, array $google_connection_status, array $log_404): array
    {
        $items = [];

        if (($google_connection_status['status'] ?? '') === 'revoked') {
            $items[] = [
                'id' => 'gsc_revoked',
                'fingerprint' => '1',
                'severity' => 'warning',
                'message' => __('Your Google Search Console connection was revoked. Reconnect it to keep real indexing status updating.', 'icap-seo'),
                'action_url' => add_query_arg(['page' => 'icap-seo', 'tab' => 'account'], admin_url('admin.php')),
                'action_label' => __('Reconnect in Account', 'icap-seo'),
            ];
        }

        $billing_state = is_string($connection_settings['last_billing_state'] ?? '') ? $connection_settings['last_billing_state'] : '';
        if (in_array($billing_state, ['past_due', 'grace_period'], true)) {
            $items[] = [
                'id' => 'billing_attention',
                'fingerprint' => '1',
                'severity' => 'warning',
                'message' => __('This site\'s billing needs attention (past due or in a grace period). Resolve it to keep Premium.', 'icap-seo'),
                'action_url' => add_query_arg(['page' => 'icap-seo', 'tab' => 'account'], admin_url('admin.php')),
                'action_label' => __('Review billing', 'icap-seo'),
            ];
        } elseif ($billing_state === 'suspended') {
            $items[] = [
                'id' => 'billing_blocked',
                'fingerprint' => '1',
                'severity' => 'error',
                'message' => __('This site\'s account is suspended. Premium features are paused until it\'s resolved.', 'icap-seo'),
                'action_url' => add_query_arg(['page' => 'icap-seo', 'tab' => 'account'], admin_url('admin.php')),
                'action_label' => __('Review billing', 'icap-seo'),
            ];
        }

        $unresolved_404_count = count($log_404);
        if ($unresolved_404_count > 0) {
            $items[] = [
                'id' => 'unresolved_404s',
                'fingerprint' => (string) $unresolved_404_count,
                'severity' => 'warning',
                /* translators: %d: number of unresolved 404s */
                'message' => sprintf(_n('%d unresolved 404 is being logged on this site.', '%d unresolved 404s are being logged on this site.', $unresolved_404_count, 'icap-seo'), $unresolved_404_count),
                'action_url' => add_query_arg(['page' => 'icap-seo', 'tab' => 'redirects'], admin_url('admin.php')),
                'action_label' => __('View 404 log', 'icap-seo'),
            ];
        }

        $dismissed = get_option('icap_seo_dismissed_notifications', []);
        $dismissed = is_array($dismissed) ? $dismissed : [];

        return array_values(array_filter(
            $items,
            static fn(array $item): bool => ($dismissed[$item['id']] ?? null) !== $item['fingerprint']
        ));
    }

    public function handle_dismiss_notification(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_dismiss_notification');

        $notification_id = isset($_POST['notification_id']) ? sanitize_key(wp_unslash($_POST['notification_id'])) : '';
        $fingerprint = isset($_POST['notification_fingerprint']) ? sanitize_text_field((string) wp_unslash($_POST['notification_fingerprint'])) : '1';
        if ($notification_id !== '') {
            $dismissed = get_option('icap_seo_dismissed_notifications', []);
            $dismissed = is_array($dismissed) ? $dismissed : [];
            $dismissed[$notification_id] = $fingerprint;
            update_option('icap_seo_dismissed_notifications', $dismissed, false);
        }

        $this->redirect_with_notice('notification_dismissed', 'notifications');
    }

    /**
     * Site-wide business profile (name/address/hours/etc) - deliberately
     * separate from the per-post JSON-LD schema already stored in
     * _icap_seo_jsonld_schema_json, since a LocalBusiness listing describes
     * the site's owner, not any one page's content.
     */
    private function get_local_business(): array
    {
        $defaults = [
            'business_name' => '',
            'business_type' => 'LocalBusiness',
            'street_address' => '',
            'city' => '',
            'region' => '',
            'postal_code' => '',
            'country' => '',
            'phone' => '',
            'price_range' => '',
            'hours' => [],
        ];
        $stored = get_option('icap_seo_local_business', []);

        return is_array($stored) ? array_merge($defaults, $stored) : $defaults;
    }

    public function handle_save_local_business(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_save_local_business');

        $business_type = isset($_POST['business_type']) ? sanitize_text_field((string) wp_unslash($_POST['business_type'])) : 'LocalBusiness';
        if (!in_array($business_type, self::LOCAL_BUSINESS_TYPES, true)) {
            $business_type = 'LocalBusiness';
        }

        $hours = [];
        foreach (self::LOCAL_BUSINESS_DAYS as $day) {
            $closed = isset($_POST['hours'][$day]['closed']);
            $opens = isset($_POST['hours'][$day]['opens']) ? sanitize_text_field((string) wp_unslash($_POST['hours'][$day]['opens'])) : '';
            $closes = isset($_POST['hours'][$day]['closes']) ? sanitize_text_field((string) wp_unslash($_POST['hours'][$day]['closes'])) : '';
            $hours[$day] = [
                'closed' => $closed,
                'opens' => preg_match('/^\d{2}:\d{2}$/', $opens) ? $opens : '',
                'closes' => preg_match('/^\d{2}:\d{2}$/', $closes) ? $closes : '',
            ];
        }

        $local_business = [
            'business_name' => isset($_POST['business_name']) ? sanitize_text_field((string) wp_unslash($_POST['business_name'])) : '',
            'business_type' => $business_type,
            'street_address' => isset($_POST['street_address']) ? sanitize_text_field((string) wp_unslash($_POST['street_address'])) : '',
            'city' => isset($_POST['city']) ? sanitize_text_field((string) wp_unslash($_POST['city'])) : '',
            'region' => isset($_POST['region']) ? sanitize_text_field((string) wp_unslash($_POST['region'])) : '',
            'postal_code' => isset($_POST['postal_code']) ? sanitize_text_field((string) wp_unslash($_POST['postal_code'])) : '',
            'country' => isset($_POST['country']) ? sanitize_text_field((string) wp_unslash($_POST['country'])) : '',
            'phone' => isset($_POST['phone']) ? sanitize_text_field((string) wp_unslash($_POST['phone'])) : '',
            'price_range' => isset($_POST['price_range']) ? sanitize_text_field((string) wp_unslash($_POST['price_range'])) : '',
            'hours' => $hours,
        ];
        update_option('icap_seo_local_business', $local_business, false);

        $this->redirect_with_notice('local_business_saved', 'local-seo');
    }

    /**
     * Whether this request is the admin's "Continue to registration" click on the Setup
     * Wizard, which is what allows the tab to contact the iCap SEO service.
     */
    private function is_registration_start_confirmed(): bool
    {
        if (!isset($_GET['icap_seo_start_registration'], $_GET['_wpnonce']) || !current_user_can('manage_options')) {
            return false;
        }

        return wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'icap_seo_start_registration') !== false;
    }

    public function handle_register_site(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_register_site');

        $posted_token = isset($_POST['registration_token']) ? sanitize_text_field(wp_unslash($_POST['registration_token'])) : '';
        if ($posted_token !== '') {
            $this->service_client->update_connection_settings(['registration_token' => $posted_token]);
        }

        $pre_register_settings = $this->service_client->get_connection_settings();
        $was_already_connected = $pre_register_settings['site_id'] !== '' && $pre_register_settings['site_token'] !== '';

        $result = $this->service_client->register_site([
            'site_url' => home_url('/'),
            'wp_version' => get_bloginfo('version'),
            'plugin_version' => ICAP_SEO_VERSION,
            'site_name' => get_bloginfo('name'),
            'admin_email' => get_bloginfo('admin_email'),
            'timezone' => wp_timezone_string(),
        ]);

        if ($result['success']) {
            // Tokens work once, so a used one shouldn't linger in settings.
            $this->service_client->update_connection_settings(['registration_token' => '']);
            $this->redirect_with_notice('register_success', 'account');
            return;
        }
        $error_code = $this->extract_error_code($result);

        if ($error_code === 'registration_unavailable') {
            $this->redirect_with_notice('registration_request_unavailable', 'account', ['account_step' => 'token']);
            return;
        }
        if ($error_code === 'registration_token_missing') {
            $this->redirect_with_notice('registration_token_missing', 'account', ['account_step' => 'token']);
            return;
        }
        if ($error_code === 'api_base_url_missing') {
            $this->redirect_with_notice('api_base_url_missing', 'account');
            return;
        }

        // A site that already has Site ID/Token saved almost always means
        // "Re-register" was clicked with the same registration token used the
        // first time - those tokens are single-use, so the backend rejects the
        // replay. Steer toward the actual fix (a new token) instead of the
        // generic message, which reads as if the saved values are just wrong.
        if ($was_already_connected) {
            $this->redirect_with_notice('register_failed_already_connected', 'account', ['account_step' => 'token']);
            return;
        }

        $this->redirect_with_notice('register_failed', 'account', ['account_step' => 'token']);
    }

    public function handle_request_registration(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_request_registration');

        $email = isset($_POST['registration_request_email'])
            ? sanitize_email((string) wp_unslash($_POST['registration_request_email']))
            : '';

        if ($email === '' || !is_email($email)) {
            $this->redirect_with_notice('registration_request_invalid_email', 'account');
            return;
        }

        // Honeypot: a hidden field real users never fill in; naive bots often do.
        $honeypot_value = isset($_POST['website'])
            ? sanitize_text_field((string) wp_unslash($_POST['website']))
            : '';
        $altcha_payload = isset($_POST['altcha_payload'])
            ? sanitize_text_field((string) wp_unslash($_POST['altcha_payload']))
            : '';

        $result = $this->service_client->request_registration([
            'email' => $email,
            // Everyone registers the same way. Premium is bought afterwards, under Billing.
            'requested_tier' => 'baseline',
            'site_url' => home_url('/'),
            'wp_version' => get_bloginfo('version'),
            'plugin_version' => ICAP_SEO_VERSION,
            'site_name' => get_bloginfo('name'),
            'admin_email' => get_bloginfo('admin_email'),
            'timezone' => wp_timezone_string(),
            'website' => $honeypot_value,
            'altcha_payload' => $altcha_payload,
        ]);

        if ($result['success']) {
            $this->redirect_with_notice('registration_request_submitted', 'account', ['account_step' => 'token']);
            return;
        }
        $error_code = $this->extract_error_code($result);

        if ($error_code === 'api_base_url_missing') {
            $this->redirect_with_notice('api_base_url_missing', 'account');
            return;
        }
        if ($error_code === 'captcha_failed') {
            $this->redirect_with_notice('registration_request_captcha_failed', 'account');
            return;
        }
        if ($error_code === 'request_already_pending') {
            $this->redirect_with_notice('registration_request_already_pending', 'account');
            return;
        }
        if ($error_code === 'disposable_email_blocked') {
            $this->redirect_with_notice('registration_request_disposable_email', 'account');
            return;
        }
        if ($error_code === 'registration_unavailable') {
            $this->redirect_with_notice('registration_request_unavailable', 'account');
            return;
        }

        $this->redirect_with_notice('registration_request_failed', 'account');
    }

    public function handle_test_connection(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_test_connection');

        $result = $this->service_client->test_connection();
        if ($result['success']) {
            $mode = isset($result['mode']) && is_string($result['mode']) ? sanitize_key($result['mode']) : '';
            if ($mode === 'authenticated') {
                $this->redirect_with_notice('connection_ok_authenticated', 'account');
                return;
            }

            $this->redirect_with_notice('connection_ok_reachable', 'account');
            return;
        }

        $error_code = $this->extract_error_code($result);
        if ($error_code === 'api_base_url_missing') {
            $this->redirect_with_notice('connection_api_base_url_missing', 'account');
            return;
        }
        if ($error_code === 'invalid_token' || $error_code === 'forbidden') {
            $this->redirect_with_notice('connection_invalid_token', 'account');
            return;
        }
        if ($error_code === 'endpoint_not_found') {
            $this->redirect_with_notice('connection_endpoint_not_found', 'account');
            return;
        }
        if ($error_code === 'network_error' || $error_code === 'upstream_unavailable') {
            $this->redirect_with_notice('connection_unreachable', 'account');
            return;
        }

        $this->redirect_with_notice('connection_failed', 'account');
    }

    public function handle_trigger_scan(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_trigger_scan');

        $result = $this->service_client->trigger_scan('full_site');
        if ($result['success']) {
            $this->redirect_with_notice('scan_queued', 'overview');
            return;
        }

        $error_code = $this->extract_error_code($result);
        if ($error_code === 'premium_required') {
            $this->redirect_with_notice('scan_premium_required', 'overview');
            return;
        }
        if ($error_code === 'payment_required') {
            $this->redirect_with_notice('payment_required', 'overview');
            return;
        }
        if ($error_code === 'subscription_required') {
            $this->redirect_with_notice('subscription_required', 'overview');
            return;
        }
        if ($error_code === 'account_suspended') {
            $this->redirect_with_notice('account_suspended', 'overview');
            return;
        }
        if ($error_code === 'invalid_token') {
            $this->redirect_with_notice('invalid_token', 'overview');
            return;
        }
        if ($error_code === 'rate_limited') {
            $this->redirect_with_notice('rate_limited', 'overview');
            return;
        }
        if ($error_code === 'site_temporarily_unavailable') {
            $this->redirect_with_notice(
                $this->service_client->get_full_scan_retry() !== null ? 'scan_site_busy' : 'scan_site_busy_no_retry',
                'overview'
            );
            return;
        }

        $this->redirect_with_notice('scan_failed', 'overview');
    }

    public function handle_rescan_content(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_rescan_content');

        $content_key = isset($_POST['content_key']) ? sanitize_text_field((string) wp_unslash($_POST['content_key'])) : '';
        if ($content_key === '') {
            $this->redirect_with_notice('content_rescan_key_missing', 'content-scores');
            return;
        }

        $post_id = $this->extract_post_id_from_content_key($content_key);
        $options = [
            'scan_mode' => 'content',
            'content_key' => $content_key,
            'requested_by' => 'content_detail',
        ];
        if ($post_id > 0) {
            $options['wp_post_id'] = $post_id;
        }

        $result = $this->service_client->trigger_scan('content', $options);
        if ($result['success']) {
            if ($post_id > 0) {
                // Local applied markers are scan-relative; clear so refreshed issues reappear when still open.
                $this->clear_applied_issue_codes_for_post($post_id);
            }
            $this->redirect_with_notice(
                'content_rescan_complete',
                'content-scores',
                [
                    'content_key' => $content_key,
                    'scan_id' => isset($result['data']['scan_id']) ? (string) $result['data']['scan_id'] : '',
                ]
            );
            return;
        }

        $error_code = $this->extract_error_code($result);
        $notice = 'content_rescan_failed';
        if ($error_code === 'premium_required') {
            $notice = 'scan_premium_required';
        } elseif ($error_code === 'payment_required') {
            $notice = 'payment_required';
        } elseif ($error_code === 'subscription_required') {
            $notice = 'subscription_required';
        } elseif ($error_code === 'account_suspended') {
            $notice = 'account_suspended';
        } elseif ($error_code === 'invalid_token') {
            $notice = 'invalid_token';
        } elseif ($error_code === 'rate_limited') {
            $notice = 'rate_limited';
        } elseif ($error_code === 'content_not_found') {
            $notice = 'content_rescan_not_found';
        } elseif ($error_code === 'validation_error') {
            $notice = 'content_rescan_validation_error';
        }

        $this->redirect_with_notice($notice, 'content-scores', ['content_key' => $content_key]);
    }

    public function handle_check_billing_status(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_check_billing_status');

        $result = $this->service_client->get_subscription_status(true);
        if (!$result['success']) {
            $error_code = $this->extract_error_code($result);
            if ($error_code === 'api_base_url_missing') {
                $this->redirect_with_notice('api_base_url_missing', 'account');
                return;
            }
            if ($error_code === 'site_not_configured' || $error_code === 'not_configured') {
                $this->redirect_with_notice('billing_status_not_configured', 'account');
                return;
            }
            $this->redirect_with_notice('billing_status_unavailable', 'account');
            return;
        }

        $state = 'unknown';
        if (isset($result['data']['entitlement_state']) && is_string($result['data']['entitlement_state'])) {
            $normalized_state = sanitize_key($result['data']['entitlement_state']);
            if ($normalized_state !== '') {
                $state = $normalized_state;
            }
        }

        if ($state === 'active') {
            $this->redirect_with_notice('billing_status_active', 'account');
            return;
        }
        if ($state === 'trialing') {
            // "trialing" is the default state for a site that has never paid - there
            // is no free premium trial period in this product, so this is the free
            // tier, not an active/premium status.
            $this->redirect_with_notice('billing_status_free_tier', 'account');
            return;
        }
        if ($state === 'past_due' || $state === 'grace_period') {
            $this->redirect_with_notice('billing_status_attention', 'account');
            return;
        }
        if ($state === 'canceled' || $state === 'suspended') {
            $this->redirect_with_notice('billing_status_blocked', 'account');
            return;
        }

        $this->redirect_with_notice('billing_status_unknown', 'account');
    }

    public function handle_start_billing_checkout(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_start_billing_checkout');
        $plan = isset($_POST['plan']) ? sanitize_key((string) wp_unslash($_POST['plan'])) : '';
        if (!in_array($plan, ['annual', 'monthly'], true)) {
            $plan = 'annual';
        }
        $result = $this->service_client->create_billing_checkout_session([
            'plan' => $plan,
            'success_url' => $this->build_billing_settings_return_url('success'),
            'cancel_url' => $this->build_billing_settings_return_url('cancel'),
        ]);
        if (!$result['success']) {
            $error_code = $this->extract_error_code($result);
            if ($error_code === 'api_base_url_missing') {
                $this->redirect_with_notice('api_base_url_missing', 'account');
                return;
            }
            if ($error_code === 'site_not_configured' || $error_code === 'not_configured') {
                $this->redirect_with_notice('billing_checkout_not_configured', 'account');
                return;
            }
            if ($error_code === 'validation_error') {
                $this->redirect_with_notice('billing_checkout_misconfigured', 'account');
                return;
            }
            if ($error_code === 'upstream_unavailable' || $error_code === 'network_error') {
                $this->redirect_with_notice('billing_checkout_unavailable', 'account');
                return;
            }
            $this->redirect_with_notice('billing_checkout_failed', 'account');
            return;
        }

        $checkout_url = '';
        if (isset($result['data']['checkout_url']) && is_string($result['data']['checkout_url'])) {
            $checkout_url = esc_url_raw($result['data']['checkout_url']);
        }
        if ($checkout_url === '' || !wp_http_validate_url($checkout_url)) {
            $this->redirect_with_notice('billing_checkout_failed', 'account');
            return;
        }

        wp_safe_redirect($checkout_url);
        exit;
    }

    public function handle_open_billing_portal(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_open_billing_portal');
        $result = $this->service_client->create_billing_portal_session([
            'return_url' => $this->build_billing_settings_return_url('portal'),
        ]);
        if (!$result['success']) {
            $error_code = $this->extract_error_code($result);
            if ($error_code === 'api_base_url_missing') {
                $this->redirect_with_notice('api_base_url_missing', 'account');
                return;
            }
            if ($error_code === 'site_not_configured' || $error_code === 'not_configured') {
                $this->redirect_with_notice('billing_portal_not_configured', 'account');
                return;
            }
            if ($error_code === 'subscription_required') {
                $this->redirect_with_notice('billing_portal_subscription_required', 'account');
                return;
            }
            if ($error_code === 'validation_error') {
                $this->redirect_with_notice('billing_portal_misconfigured', 'account');
                return;
            }
            if ($error_code === 'upstream_unavailable' || $error_code === 'network_error') {
                $this->redirect_with_notice('billing_portal_unavailable', 'account');
                return;
            }
            $this->redirect_with_notice('billing_portal_failed', 'account');
            return;
        }

        $portal_url = '';
        if (isset($result['data']['portal_url']) && is_string($result['data']['portal_url'])) {
            $portal_url = esc_url_raw($result['data']['portal_url']);
        }
        if ($portal_url === '' || !wp_http_validate_url($portal_url)) {
            $this->redirect_with_notice('billing_portal_failed', 'account');
            return;
        }

        wp_safe_redirect($portal_url);
        exit;
    }

    public function handle_google_connect_start(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_google_connect_start');
        $result = $this->service_client->start_google_connection([
            'return_url' => $this->build_google_connect_return_url(),
        ]);
        if (!$result['success']) {
            $error_code = $this->extract_error_code($result);
            if ($error_code === 'api_base_url_missing') {
                $this->redirect_with_notice('api_base_url_missing', 'account');
                return;
            }
            if ($error_code === 'site_not_configured' || $error_code === 'not_configured') {
                $this->redirect_with_notice('google_connect_not_configured', 'account');
                return;
            }
            if ($error_code === 'premium_required') {
                $this->redirect_with_notice('google_connect_premium_required', 'account');
                return;
            }
            if ($error_code === 'upstream_unavailable' || $error_code === 'network_error') {
                $this->redirect_with_notice('google_connect_unavailable', 'account');
                return;
            }
            $this->redirect_with_notice('google_connect_failed', 'account');
            return;
        }

        $authorization_url = '';
        if (isset($result['data']['authorization_url']) && is_string($result['data']['authorization_url'])) {
            $authorization_url = esc_url_raw($result['data']['authorization_url']);
        }
        if ($authorization_url === '' || !wp_http_validate_url($authorization_url)) {
            $this->redirect_with_notice('google_connect_failed', 'account');
            return;
        }

        wp_safe_redirect($authorization_url);
        exit;
    }

    public function handle_google_disconnect(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_google_disconnect');
        $result = $this->service_client->disconnect_google_connection();
        if (!$result['success']) {
            $this->redirect_with_notice('google_disconnect_failed', 'account');
            return;
        }
        $this->service_client->clear_seo_performance_cache();
        $this->redirect_with_notice('google_disconnected', 'account');
    }

    public function handle_save_analytics_property(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_save_analytics_property');
        $property_id = isset($_POST['analytics_property_id']) ? sanitize_text_field((string) wp_unslash($_POST['analytics_property_id'])) : '';
        if ($property_id === '') {
            $this->redirect_with_notice('analytics_property_invalid', 'account');
            return;
        }
        $result = $this->service_client->save_analytics_property_id($property_id);
        if (!$result['success']) {
            $error_code = $this->extract_error_code($result);
            if ($error_code === 'validation_error') {
                $this->redirect_with_notice('analytics_property_invalid', 'account');
                return;
            }
            $this->redirect_with_notice('analytics_property_save_failed', 'account');
            return;
        }
        $this->service_client->clear_seo_performance_cache();
        $this->redirect_with_notice('analytics_property_saved', 'account');
    }

    public function handle_save_search_console_property(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_save_search_console_property');
        $property_url = isset($_POST['search_console_property_url']) ? sanitize_text_field((string) wp_unslash($_POST['search_console_property_url'])) : '';
        if ($property_url === '') {
            $this->redirect_with_notice('search_console_property_invalid', 'account');
            return;
        }
        $result = $this->service_client->save_search_console_property_url($property_url);
        if (!$result['success']) {
            $error_code = $this->extract_error_code($result);
            if ($error_code === 'validation_error') {
                $this->redirect_with_notice('search_console_property_invalid', 'account');
                return;
            }
            $this->redirect_with_notice('search_console_property_save_failed', 'account');
            return;
        }
        $this->service_client->clear_seo_performance_cache();
        $this->redirect_with_notice('search_console_property_saved', 'account');
    }

    public function handle_start_ai_credit_checkout(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_start_ai_credit_checkout');
        $requested_pack = isset($_POST['credit_pack']) ? sanitize_key((string) wp_unslash($_POST['credit_pack'])) : '';
        if (!in_array($requested_pack, ['starter', 'standard'], true)) {
            $requested_pack = 'standard';
        }
        $result = $this->service_client->create_ai_credit_checkout_session([
            'credit_pack' => $requested_pack,
            'success_url' => $this->build_ai_credit_checkout_return_url('ai_credit_success'),
            'cancel_url' => $this->build_ai_credit_checkout_return_url('ai_credit_cancel'),
        ]);
        if (!$result['success']) {
            $error_code = $this->extract_error_code($result);
            if ($error_code === 'api_base_url_missing') {
                $this->redirect_with_notice('api_base_url_missing', 'overview');
                return;
            }
            if ($error_code === 'site_not_configured' || $error_code === 'not_configured') {
                $this->redirect_with_notice('ai_credit_checkout_not_configured', 'overview');
                return;
            }
            if ($error_code === 'premium_required') {
                $this->redirect_with_notice('ai_credit_checkout_premium_required', 'overview');
                return;
            }
            if ($error_code === 'validation_error') {
                $this->redirect_with_notice('ai_credit_checkout_misconfigured', 'overview');
                return;
            }
            if ($error_code === 'upstream_unavailable' || $error_code === 'network_error') {
                $this->redirect_with_notice('ai_credit_checkout_unavailable', 'overview');
                return;
            }
            $this->redirect_with_notice('ai_credit_checkout_failed', 'overview');
            return;
        }

        $checkout_url = '';
        if (isset($result['data']['checkout_url']) && is_string($result['data']['checkout_url'])) {
            $checkout_url = esc_url_raw($result['data']['checkout_url']);
        }
        if ($checkout_url === '' || !wp_http_validate_url($checkout_url)) {
            $this->redirect_with_notice('ai_credit_checkout_failed', 'overview');
            return;
        }

        wp_safe_redirect($checkout_url);
        exit;
    }

    public function handle_preview_remediation(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_preview_remediation');

        $content_key = isset($_POST['content_key']) ? sanitize_text_field((string) wp_unslash($_POST['content_key'])) : '';
        if ($content_key === '') {
            $this->redirect_with_notice('remediation_content_key_missing', 'content-scores');
            return;
        }

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- non-string entries are dropped, then every code runs through sanitize_key().
        $approved_issue_codes = isset($_POST['approved_issue_codes']) && is_array($_POST['approved_issue_codes'])
            ? array_map('sanitize_key', array_filter(wp_unslash($_POST['approved_issue_codes']), 'is_string'))
            : [];
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        $result = $this->service_client->get_content_remediation_preview($content_key, $approved_issue_codes, true);
        if ($result['success']) {
            $this->redirect_with_notice('remediation_preview_ready', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $error_code = $this->extract_error_code($result);
        if ($error_code === 'validation_error') {
            $this->redirect_with_notice('remediation_validation_error', 'content-scores', ['content_key' => $content_key]);
            return;
        }
        if ($error_code === 'invalid_token' || $error_code === 'forbidden') {
            $this->redirect_with_notice('remediation_auth_error', 'content-scores', ['content_key' => $content_key]);
            return;
        }
        if ($error_code === 'upstream_unavailable' || $error_code === 'network_error') {
            $this->redirect_with_notice('remediation_preview_unavailable', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $this->redirect_with_notice('remediation_preview_failed', 'content-scores', ['content_key' => $content_key]);
    }

    public function handle_apply_remediation(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_apply_remediation');

        $content_key = isset($_POST['content_key']) ? sanitize_text_field((string) wp_unslash($_POST['content_key'])) : '';
        if ($content_key === '') {
            $this->redirect_with_notice('remediation_content_key_missing', 'content-scores');
            return;
        }

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- non-string entries are dropped, then every code runs through sanitize_key().
        $approved_issue_codes = isset($_POST['approved_issue_codes']) && is_array($_POST['approved_issue_codes'])
            ? array_map('sanitize_key', array_filter(wp_unslash($_POST['approved_issue_codes']), 'is_string'))
            : [];
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $force_regenerate = isset($_POST['force_regenerate'])
            && sanitize_key((string) wp_unslash($_POST['force_regenerate'])) === '1';

        // A page nothing links to is fixed on other pages, so it runs on its own, before this page's fixes.
        $inbound_apply_result = null;
        if (in_array('no_inbound_internal_links', $approved_issue_codes, true)) {
            $inbound_apply_result = $this->add_inbound_links_to_post($this->extract_post_id_from_content_key($content_key));
            $approved_issue_codes = array_values(array_diff($approved_issue_codes, ['no_inbound_internal_links']));
        }
        $inbound_linked_from = $inbound_apply_result !== null ? implode(',', $inbound_apply_result['linked_from']) : '';

        // Fixes are applied here on the site and don't depend on the iCap SEO service,
        // so they work the same whether or not the site is registered.
        $local_apply_result = empty($approved_issue_codes)
            ? ['status' => 'no_op', 'reason' => $inbound_apply_result['reason'] ?? '']
            : $this->apply_supported_local_remediation(
                $content_key,
                $approved_issue_codes,
                $force_regenerate
            );
        $status = isset($local_apply_result['status']) ? sanitize_key((string) $local_apply_result['status']) : '';
        if ($inbound_linked_from !== '' && $status !== 'applied') {
            ICap_SEO_Local_Checks::clear_cache_for_post($this->extract_post_id_from_content_key($content_key));
            $this->redirect_with_notice('remediation_apply_title_updated', 'content-scores', [
                'content_key' => $content_key,
                'inbound_linked_from' => $inbound_linked_from,
            ]);
            return;
        }
        if ($status === 'applied') {
            // Meta description and canonical are saved as post meta, which doesn't fire save_post.
            ICap_SEO_Local_Checks::clear_cache_for_post($this->extract_post_id_from_content_key($content_key));
            $this->redirect_with_notice(
                'remediation_apply_title_updated',
                'content-scores',
                [
                    'content_key' => $content_key,
                    'title_before' => isset($local_apply_result['title_before']) ? (string) $local_apply_result['title_before'] : '',
                    'title_after' => isset($local_apply_result['title_after']) ? (string) $local_apply_result['title_after'] : '',
                    'title_changed' => !empty($local_apply_result['title_changed']) ? '1' : '0',
                    'excerpt_before' => isset($local_apply_result['excerpt_before']) ? (string) $local_apply_result['excerpt_before'] : '',
                    'excerpt_after' => isset($local_apply_result['excerpt_after']) ? (string) $local_apply_result['excerpt_after'] : '',
                    'excerpt_changed' => !empty($local_apply_result['excerpt_changed']) ? '1' : '0',
                    'h1_before' => isset($local_apply_result['h1_before']) ? (string) $local_apply_result['h1_before'] : '',
                    'h1_after' => isset($local_apply_result['h1_after']) ? (string) $local_apply_result['h1_after'] : '',
                    'h1_changed' => !empty($local_apply_result['h1_changed']) ? '1' : '0',
                    'images_alt_before' => isset($local_apply_result['images_alt_before']) ? (string) $local_apply_result['images_alt_before'] : '',
                    'images_alt_after' => isset($local_apply_result['images_alt_after']) ? (string) $local_apply_result['images_alt_after'] : '',
                    'images_alt_changed' => !empty($local_apply_result['images_alt_changed']) ? '1' : '0',
                    'images_alt_updated_count' => isset($local_apply_result['images_alt_updated_count']) ? (string) $local_apply_result['images_alt_updated_count'] : '0',
                    'images_dimensions_before' => isset($local_apply_result['images_dimensions_before']) ? (string) $local_apply_result['images_dimensions_before'] : '',
                    'images_dimensions_after' => isset($local_apply_result['images_dimensions_after']) ? (string) $local_apply_result['images_dimensions_after'] : '',
                    'images_dimensions_changed' => !empty($local_apply_result['images_dimensions_changed']) ? '1' : '0',
                    'images_dimensions_updated_count' => isset($local_apply_result['images_dimensions_updated_count']) ? (string) $local_apply_result['images_dimensions_updated_count'] : '0',
                    'images_lazy_before' => isset($local_apply_result['images_lazy_before']) ? (string) $local_apply_result['images_lazy_before'] : '',
                    'images_lazy_after' => isset($local_apply_result['images_lazy_after']) ? (string) $local_apply_result['images_lazy_after'] : '',
                    'images_lazy_changed' => !empty($local_apply_result['images_lazy_changed']) ? '1' : '0',
                    'images_lazy_updated_count' => isset($local_apply_result['images_lazy_updated_count']) ? (string) $local_apply_result['images_lazy_updated_count'] : '0',
                    'canonical_before' => isset($local_apply_result['canonical_before']) ? (string) $local_apply_result['canonical_before'] : '',
                    'canonical_after' => isset($local_apply_result['canonical_after']) ? (string) $local_apply_result['canonical_after'] : '',
                    'canonical_changed' => !empty($local_apply_result['canonical_changed']) ? '1' : '0',
                    'jsonld_schema_before' => isset($local_apply_result['jsonld_schema_before']) ? (string) $local_apply_result['jsonld_schema_before'] : '',
                    'jsonld_schema_after' => isset($local_apply_result['jsonld_schema_after']) ? (string) $local_apply_result['jsonld_schema_after'] : '',
                    'jsonld_schema_changed' => !empty($local_apply_result['jsonld_schema_changed']) ? '1' : '0',
                    'heading_structure_before' => isset($local_apply_result['heading_structure_before']) ? (string) $local_apply_result['heading_structure_before'] : '',
                    'heading_structure_after' => isset($local_apply_result['heading_structure_after']) ? (string) $local_apply_result['heading_structure_after'] : '',
                    'heading_structure_changed' => !empty($local_apply_result['heading_structure_changed']) ? '1' : '0',
                    'headings_added_count' => isset($local_apply_result['headings_added_count']) ? (string) $local_apply_result['headings_added_count'] : '0',
                    'internal_links_before' => isset($local_apply_result['internal_links_before']) ? (string) $local_apply_result['internal_links_before'] : '',
                    'internal_links_after' => isset($local_apply_result['internal_links_after']) ? (string) $local_apply_result['internal_links_after'] : '',
                    'internal_linking_changed' => !empty($local_apply_result['internal_linking_changed']) ? '1' : '0',
                    'internal_links_added_count' => isset($local_apply_result['internal_links_added_count']) ? (string) $local_apply_result['internal_links_added_count'] : '0',
                    'paragraph_structure_before' => isset($local_apply_result['paragraph_structure_before']) ? (string) $local_apply_result['paragraph_structure_before'] : '',
                    'paragraph_structure_after' => isset($local_apply_result['paragraph_structure_after']) ? (string) $local_apply_result['paragraph_structure_after'] : '',
                    'paragraph_structure_changed' => !empty($local_apply_result['paragraph_structure_changed']) ? '1' : '0',
                    'paragraphs_added_count' => isset($local_apply_result['paragraphs_added_count']) ? (string) $local_apply_result['paragraphs_added_count'] : '0',
                    'inbound_linked_from' => $inbound_linked_from,
                    'regenerated' => $force_regenerate ? '1' : '0',
                ]
            );
            return;
        }
        if ($status === 'failed') {
            $this->redirect_with_notice('remediation_apply_title_update_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }
        if ($status === 'no_op') {
            $this->redirect_with_notice(
                'remediation_apply_noop',
                'content-scores',
                [
                    'content_key' => $content_key,
                    // With several fixes selected, one fix's reason would read as the whole answer.
                    'noop_reason' => count($approved_issue_codes) > 1
                        ? 'nothing_to_change_for_any'
                        : (isset($local_apply_result['reason']) ? (string) $local_apply_result['reason'] : ''),
                ]
            );
            return;
        }
        $this->redirect_with_notice('remediation_apply_noop', 'content-scores', ['content_key' => $content_key]);
    }

    /**
     * The post a Search Console page URL belongs to. The home page has no permalink
     * of its own, so a URL for the site root maps to the static front page.
     */
    public function near_page_one_post_id(string $url): int
    {
        $post_id = url_to_postid($url);
        if ($post_id > 0) {
            return $post_id;
        }
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $home_path = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);
        if (untrailingslashit($path) === untrailingslashit($home_path) && get_option('show_on_front') === 'page') {
            return (int) get_option('page_on_front');
        }
        return 0;
    }

    /**
     * This post's row in the Near page one list, from the cached Search Console
     * data only (no request to the service).
     */
    public function near_page_one_entry_for_post(int $post_id): ?array
    {
        if ($post_id <= 0) {
            return null;
        }
        $performance = $this->service_client->get_seo_performance(false);
        $near_page_one = $performance['gsc']['near_page_one'] ?? [];
        foreach ((is_array($near_page_one['pages'] ?? null) ? $near_page_one['pages'] : []) as $page) {
            if (is_array($page) && $this->near_page_one_post_id((string) ($page['url'] ?? '')) === $post_id) {
                return $page;
            }
        }
        return null;
    }

    /** Each search's position when the suggestions were written: the baseline to compare against later. */
    private function near_page_one_query_positions(array $entry): array
    {
        $positions = [];
        foreach ((isset($entry['queries']) && is_array($entry['queries']) ? $entry['queries'] : []) as $row) {
            if (is_array($row) && isset($row['query'], $row['position'])) {
                $positions[sanitize_text_field((string) $row['query'])] = round((float) $row['position'], 1);
            }
        }
        return $positions;
    }

    /**
     * Before and after for each page changed through Near page one: each search's
     * position then (when its suggestions were written) and now, from the service.
     *
     * @return array<int, array{post_id: int, applied: array, now: ?array}>
     */
    public function near_page_one_results(array $post_ids): array
    {
        $rows = [];
        $request = [];
        foreach ($post_ids as $post_id) {
            $post_id = (int) $post_id;
            $applied = $this->near_page_one_applied_for_post($post_id);
            $url = $applied !== null ? (string) get_permalink($post_id) : '';
            if ($applied === null || $url === '' || !current_user_can('edit_post', $post_id)) {
                continue;
            }
            $rows[] = ['post_id' => $post_id, 'url' => $url, 'applied' => $applied, 'now' => null];
            $request[] = ['url' => $url, 'queries' => isset($applied['queries']) && is_array($applied['queries']) ? $applied['queries'] : []];
        }
        $positions = $this->service_client->get_page_positions($request) ?? [];
        foreach ($rows as &$row) {
            $row['now'] = $positions[esc_url_raw($row['url'])] ?? null;
        }
        unset($row);
        return $rows;
    }

    private function near_page_one_queries(array $entry): array
    {
        return array_values(array_filter(array_map(
            static fn($row): string => is_array($row) ? sanitize_text_field((string) ($row['query'] ?? '')) : '',
            isset($entry['queries']) && is_array($entry['queries']) ? $entry['queries'] : []
        )));
    }

    /**
     * The title search results show for this post: its search title when one is
     * set, otherwise the post title.
     */
    public function effective_search_title(WP_Post $post): string
    {
        $search_title = get_post_meta($post->ID, self::SEARCH_TITLE_META_KEY, true);
        return is_string($search_title) && trim($search_title) !== '' ? trim($search_title) : trim((string) $post->post_title);
    }

    public function near_page_one_draft_for_post(int $post_id): ?array
    {
        $draft = get_post_meta($post_id, self::NEAR_PAGE_ONE_DRAFT_META_KEY, true);
        return is_array($draft) && (!empty($draft['title']) || !empty($draft['description'])) ? $draft : null;
    }

    public function near_page_one_applied_for_post(int $post_id): ?array
    {
        $applied = get_post_meta($post_id, self::NEAR_PAGE_ONE_APPLIED_META_KEY, true);
        return is_array($applied) && !empty($applied['applied_at']) ? $applied : null;
    }

    /** Checks shared by the Near page one actions: capability, nonce, a post the user can edit. */
    private function near_page_one_post_from_request(string $nonce_action): ?WP_Post
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer($nonce_action);

        $post_id = isset($_POST['post_id']) ? absint(wp_unslash($_POST['post_id'])) : 0;
        $post = $post_id > 0 ? get_post($post_id) : null;
        if (!$post instanceof WP_Post || !current_user_can('edit_post', $post_id)) {
            $this->redirect_with_notice('near_page_one_failed', 'seo-performance');
            return null;
        }
        return $post;
    }

    private function redirect_to_near_page_one(string $notice_code, int $post_id): void
    {
        $this->redirect_with_notice($notice_code, 'seo-performance', ['near_page_one_post' => (string) $post_id]);
    }

    public function handle_near_page_one_suggest(): void
    {
        $post = $this->near_page_one_post_from_request('icap_seo_near_page_one_suggest');
        if ($post === null) {
            return;
        }
        $entry = $this->near_page_one_entry_for_post($post->ID);
        $queries = $entry !== null ? $this->near_page_one_queries($entry) : [];
        if (empty($queries)) {
            $this->redirect_to_near_page_one('near_page_one_not_listed', $post->ID);
            return;
        }

        $content_key = $this->service_client->get_saved_content_score($post->ID)['content_key'] ?? sprintf('post_%d', $post->ID);
        $context = [
            'title' => $this->effective_search_title($post),
            'existing_content_text' => mb_substr(wp_strip_all_tags((string) $post->post_content), 0, 4000),
            'site_name' => sanitize_text_field((string) get_bloginfo('name')),
            'post_type' => (string) $post->post_type,
            'target_queries' => $queries,
        ];

        $suggestions = [];
        $error_code = '';
        foreach (['page_title' => 'title', 'meta_description' => 'description'] as $generator => $field) {
            $result = $this->service_client->request_ai_content_draft((string) $content_key, $generator, $context);
            if (!$result['success'] || empty($result['data']['draft_text'])) {
                $error_code = $error_code !== '' ? $error_code : $this->extract_error_code($result);
                continue;
            }
            $text = trim((string) $result['data']['draft_text'], " \t\n\r\0\x0B\"'");
            $suggestions[$field] = trim((string) preg_replace('/\s+/', ' ', $text));
        }

        if (empty($suggestions)) {
            $this->redirect_to_near_page_one(
                in_array($error_code, ['ai_credits_exhausted', 'ai_monthly_limit_reached', 'ai_draft_daily_limit_reached'], true)
                    ? 'near_page_one_no_credits'
                    : 'near_page_one_suggest_failed',
                $post->ID
            );
            return;
        }

        update_post_meta($post->ID, self::NEAR_PAGE_ONE_DRAFT_META_KEY, [
            'title' => $suggestions['title'] ?? '',
            'description' => $suggestions['description'] ?? '',
            'queries' => $queries,
            'query_positions' => $this->near_page_one_query_positions($entry),
            'position' => (float) ($entry['position'] ?? 0),
            'impressions' => (int) ($entry['impressions'] ?? 0),
            'created_at' => current_time('mysql'),
        ]);
        $this->redirect_to_near_page_one('near_page_one_suggestions_ready', $post->ID);
    }

    public function handle_near_page_one_apply(): void
    {
        $post = $this->near_page_one_post_from_request('icap_seo_near_page_one_apply');
        if ($post === null) {
            return;
        }
        $draft = $this->near_page_one_draft_for_post($post->ID);
        if ($draft === null) {
            $this->redirect_to_near_page_one('near_page_one_no_draft', $post->ID);
            return;
        }

        // The admin may have edited the suggestions before applying them.
        $new_title = isset($_POST['search_title']) ? sanitize_text_field((string) wp_unslash($_POST['search_title'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in near_page_one_post_from_request().
        $new_description = isset($_POST['meta_description']) ? sanitize_text_field((string) wp_unslash($_POST['meta_description'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in near_page_one_post_from_request().
        $apply_title = !empty($_POST['apply_title']) && $new_title !== ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in near_page_one_post_from_request().
        $apply_description = !empty($_POST['apply_description']) && $new_description !== ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in near_page_one_post_from_request().
        if (!$apply_title && !$apply_description) {
            $this->redirect_to_near_page_one('near_page_one_nothing_selected', $post->ID);
            return;
        }

        $title_before = $this->effective_search_title($post);
        $stored_description = get_post_meta($post->ID, self::META_DESCRIPTION_META_KEY, true);
        $description_before = is_string($stored_description) ? $stored_description : '';
        $search_title_before = get_post_meta($post->ID, self::SEARCH_TITLE_META_KEY, true);

        if ($apply_title) {
            update_post_meta($post->ID, self::SEARCH_TITLE_META_KEY, mb_substr($new_title, 0, self::NEAR_PAGE_ONE_TITLE_MAX_LENGTH));
        }
        if ($apply_description) {
            update_post_meta($post->ID, self::META_DESCRIPTION_META_KEY, mb_substr($new_description, 0, self::NEAR_PAGE_ONE_DESCRIPTION_MAX_LENGTH));
        }

        $previous = $this->near_page_one_applied_for_post($post->ID);
        update_post_meta($post->ID, self::NEAR_PAGE_ONE_APPLIED_META_KEY, [
            'applied_at' => current_time('Y-m-d'),
            // The position when the first change went in stays the baseline.
            'position' => $previous !== null ? (float) $previous['position'] : (float) ($draft['position'] ?? 0),
            'queries' => isset($draft['queries']) && is_array($draft['queries']) ? $draft['queries'] : [],
            'query_positions' => $previous !== null && !empty($previous['query_positions'])
                ? (array) $previous['query_positions']
                : (isset($draft['query_positions']) && is_array($draft['query_positions']) ? $draft['query_positions'] : []),
            'title_changed' => $apply_title || !empty($previous['title_changed']),
            'description_changed' => $apply_description || !empty($previous['description_changed']),
            // For Undo: what was there before.
            'search_title_before' => $previous !== null ? (string) ($previous['search_title_before'] ?? '') : (is_string($search_title_before) ? $search_title_before : ''),
            'description_before' => $previous !== null ? (string) ($previous['description_before'] ?? '') : $description_before,
        ]);
        delete_post_meta($post->ID, self::NEAR_PAGE_ONE_DRAFT_META_KEY);

        $this->store_remediation_history_entry($post->ID, ['near_page_one'], [
            'title_before' => $title_before,
            'title_after' => $apply_title ? $new_title : $title_before,
            'title_changed' => $apply_title,
            'excerpt_before' => $description_before,
            'excerpt_after' => $apply_description ? $new_description : $description_before,
            'excerpt_changed' => $apply_description,
        ]);
        ICap_SEO_Local_Checks::clear_cache_for_post($post->ID);
        $this->redirect_to_near_page_one('near_page_one_applied', $post->ID);
    }

    public function handle_near_page_one_discard(): void
    {
        $post = $this->near_page_one_post_from_request('icap_seo_near_page_one_discard');
        if ($post === null) {
            return;
        }
        delete_post_meta($post->ID, self::NEAR_PAGE_ONE_DRAFT_META_KEY);
        $this->redirect_to_near_page_one('near_page_one_discarded', $post->ID);
    }

    public function handle_near_page_one_undo(): void
    {
        $post = $this->near_page_one_post_from_request('icap_seo_near_page_one_undo');
        if ($post === null) {
            return;
        }
        $applied = $this->near_page_one_applied_for_post($post->ID);
        if ($applied === null) {
            $this->redirect_to_near_page_one('near_page_one_no_draft', $post->ID);
            return;
        }

        $title_before = $this->effective_search_title($post);
        $stored_description = get_post_meta($post->ID, self::META_DESCRIPTION_META_KEY, true);
        $description_now = is_string($stored_description) ? $stored_description : '';
        if (!empty($applied['title_changed'])) {
            $restore_title = (string) ($applied['search_title_before'] ?? '');
            if ($restore_title === '') {
                delete_post_meta($post->ID, self::SEARCH_TITLE_META_KEY);
            } else {
                update_post_meta($post->ID, self::SEARCH_TITLE_META_KEY, $restore_title);
            }
        }
        if (!empty($applied['description_changed'])) {
            $restore_description = (string) ($applied['description_before'] ?? '');
            if ($restore_description === '') {
                delete_post_meta($post->ID, self::META_DESCRIPTION_META_KEY);
            } else {
                update_post_meta($post->ID, self::META_DESCRIPTION_META_KEY, $restore_description);
            }
        }
        delete_post_meta($post->ID, self::NEAR_PAGE_ONE_APPLIED_META_KEY);

        $post = get_post($post->ID);
        $restored_description = get_post_meta($post->ID, self::META_DESCRIPTION_META_KEY, true);
        $this->store_remediation_history_entry($post->ID, ['near_page_one_undo'], [
            'title_before' => $title_before,
            'title_after' => $this->effective_search_title($post),
            'title_changed' => !empty($applied['title_changed']),
            'excerpt_before' => $description_now,
            'excerpt_after' => is_string($restored_description) ? $restored_description : '',
            'excerpt_changed' => !empty($applied['description_changed']),
        ]);
        ICap_SEO_Local_Checks::clear_cache_for_post($post->ID);
        $this->redirect_to_near_page_one('near_page_one_undone', $post->ID);
    }

    /**
     * A new section aimed at the page's searches, written by the content-depth
     * generator. It lands as a content-depth draft, so the page's AI Drafts tab
     * reviews and publishes it like any other.
     */
    public function handle_near_page_one_section(): void
    {
        $post = $this->near_page_one_post_from_request('icap_seo_near_page_one_section');
        if ($post === null) {
            return;
        }
        $entry = $this->near_page_one_entry_for_post($post->ID);
        $queries = $entry !== null ? $this->near_page_one_queries($entry) : [];
        if (empty($queries)) {
            $this->redirect_to_near_page_one('near_page_one_not_listed', $post->ID);
            return;
        }

        $content_key = (string) ($this->service_client->get_saved_content_score($post->ID)['content_key'] ?? sprintf('post_%d', $post->ID));
        $html = $this->build_content_depth_draft_via_ai($post, $content_key, trim((string) get_bloginfo('name')), $queries);
        if ($html === null || trim($html) === '') {
            $this->redirect_to_near_page_one('near_page_one_suggest_failed', $post->ID);
            return;
        }

        update_post_meta($post->ID, self::CONTENT_DEPTH_DRAFT_META_KEY, $html);
        update_post_meta($post->ID, self::CONTENT_DEPTH_DRAFT_WORD_COUNT_META_KEY, $this->count_words_in_html($html));
        $this->redirect_with_notice('content_depth_preview_ready', 'content-scores', [
            'content_key' => $content_key,
            'detail_tab' => 'ai-drafts',
        ]);
    }

    /**
     * Images on published pages that have no alt text, one entry per image: the same
     * attachment used on several pages, or in several sizes, is one entry. Featured
     * images count when their Media Library alt text is empty.
     *
     * @return array{images: array<string, array>, page_count: int}
     */
    private function bulk_alt_candidates(): array
    {
        $post_types = array_values(array_diff(get_post_types(['public' => true]), ['attachment']));
        $post_ids = get_posts([
            'post_type' => $post_types,
            'post_status' => 'publish',
            'has_password' => false,
            'posts_per_page' => self::BULK_ALT_MAX_PAGES,
            'orderby' => 'modified',
            'order' => 'DESC',
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);

        $images = [];
        $pages = [];
        $add = function (string $key, string $src, int $attachment_id, int $post_id, bool $in_content) use (&$images, &$pages): void {
            if (!isset($images[$key])) {
                $images[$key] = ['key' => $key, 'srcs' => [], 'attachment_id' => $attachment_id, 'post_ids' => []];
            }
            if ($in_content && !in_array($src, $images[$key]['srcs'], true)) {
                $images[$key]['srcs'][] = $src;
            }
            if (!in_array($post_id, $images[$key]['post_ids'], true)) {
                $images[$key]['post_ids'][] = $post_id;
            }
            $pages[$post_id] = true;
        };

        foreach ($post_ids as $post_id) {
            $post_id = (int) $post_id;
            foreach ($this->extract_image_tags((string) get_post_field('post_content', $post_id)) as $tag) {
                if ($this->image_tag_alt_value($tag) !== '') {
                    continue;
                }
                $src = $this->extract_image_src($tag);
                if (!$this->bulk_alt_readable_src($src)) {
                    continue;
                }
                $attachment_id = preg_match('/\bwp-image-(\d+)\b/', $tag, $matches) === 1 ? (int) $matches[1] : 0;
                $add($attachment_id > 0 ? 'a' . $attachment_id : 'u' . md5($src), $src, $attachment_id, $post_id, true);
            }

            $thumbnail_id = (int) get_post_thumbnail_id($post_id);
            if ($thumbnail_id > 0 && trim((string) get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true)) === '') {
                $src = (string) wp_get_attachment_image_url($thumbnail_id, 'large');
                if ($this->bulk_alt_readable_src($src)) {
                    $add('a' . $thumbnail_id, $src, $thumbnail_id, $post_id, false);
                }
            }
        }

        return ['images' => $images, 'page_count' => count($pages)];
    }

    /** An image the AI can look at: a web address, and not an SVG (it reads photos and drawings, not vector files). */
    private function bulk_alt_readable_src(string $src): bool
    {
        if (preg_match('#^https?://#i', $src) !== 1) {
            return false;
        }
        $path = strtolower((string) wp_parse_url($src, PHP_URL_PATH));
        return substr($path, -4) !== '.svg';
    }

    /** How many images lack alt text, for the Content Scores panel. Cached for 10 minutes. */
    public function bulk_alt_counts(): array
    {
        $counts = get_transient(self::BULK_ALT_COUNTS_TRANSIENT);
        if (is_array($counts)) {
            return $counts;
        }
        $candidates = $this->bulk_alt_candidates();
        $counts = ['images' => count($candidates['images']), 'pages' => $candidates['page_count']];
        set_transient(self::BULK_ALT_COUNTS_TRANSIENT, $counts, 10 * MINUTE_IN_SECONDS);
        return $counts;
    }

    public function bulk_alt_drafts(): array
    {
        $drafts = get_option(self::BULK_ALT_DRAFTS_OPTION, []);
        return is_array($drafts) ? $drafts : [];
    }

    public function handle_bulk_alt_generate(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_bulk_alt_generate');
        // Two AI requests that look at images can take a while.
        if (function_exists('set_time_limit')) {
            @set_time_limit(120); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- two image AI requests can outlast the default 30 s; some hosts disallow raising it, and then the default applies.
        }

        $drafts = $this->bulk_alt_drafts();
        $pending = array_filter(
            $this->bulk_alt_candidates()['images'],
            static fn(array $image): bool => !isset($drafts[$image['key']])
        );
        if (empty($pending)) {
            $this->redirect_with_notice('bulk_alt_nothing_left', 'content-scores');
            return;
        }

        // Each request looks at up to five images from one page, so the page title gives context.
        $batches = [];
        foreach (array_slice($pending, 0, self::BULK_ALT_IMAGES_PER_RUN, true) as $image) {
            $context_post = (int) $image['post_ids'][0];
            $batch_index = null;
            foreach ($batches as $index => $batch) {
                if ($batch['post_id'] === $context_post && count($batch['images']) < self::BULK_ALT_IMAGES_PER_REQUEST) {
                    $batch_index = $index;
                    break;
                }
            }
            if ($batch_index === null) {
                $batches[] = ['post_id' => $context_post, 'images' => []];
                $batch_index = count($batches) - 1;
            }
            $batches[$batch_index]['images'][] = $image;
        }

        $site_name = trim((string) get_bloginfo('name'));
        $written = 0;
        $error_code = '';
        foreach ($batches as $batch) {
            $post = get_post($batch['post_id']);
            if (!$post instanceof WP_Post) {
                continue;
            }
            $image_urls = array_map(function (array $image): string {
                // A mid-sized copy is plenty to describe, and quicker to send than the original.
                $sized = $image['attachment_id'] > 0 ? (string) wp_get_attachment_image_url($image['attachment_id'], 'large') : '';
                return $sized !== '' ? $sized : (string) $image['srcs'][0];
            }, $batch['images']);
            $content_key = (string) ($this->service_client->get_saved_content_score($post->ID)['content_key'] ?? sprintf('post_%d', $post->ID));
            $result = $this->service_client->request_ai_content_draft($content_key, 'image_alt_text', [
                'title' => (string) $post->post_title,
                'site_name' => $site_name,
                'post_type' => (string) $post->post_type,
                'image_urls' => $image_urls,
            ]);
            if (!$result['success'] || empty($result['data']['draft_text'])) {
                $error_code = $error_code !== '' ? $error_code : $this->extract_error_code($result);
                continue;
            }
            $lines = $this->ai_lines_for_items((string) $result['data']['draft_text'], count($batch['images']));
            foreach ($batch['images'] as $index => $image) {
                $alt = trim(wp_strip_all_tags((string) ($lines[$index] ?? '')));
                if ($alt === '') {
                    continue;
                }
                $drafts[$image['key']] = array_merge($image, [
                    'alt' => $this->trim_title_to_max_length($alt, self::BULK_ALT_MAX_LENGTH),
                    'preview' => $image_urls[$index],
                ]);
                $written++;
            }
        }

        update_option(self::BULK_ALT_DRAFTS_OPTION, $drafts, false);
        if ($written === 0) {
            $this->redirect_with_notice(
                in_array($error_code, ['ai_credits_exhausted', 'ai_monthly_limit_reached', 'ai_draft_daily_limit_reached'], true)
                    ? 'bulk_alt_no_credits'
                    : 'bulk_alt_failed',
                'content-scores'
            );
            return;
        }
        $this->redirect_with_notice('bulk_alt_ready', 'content-scores', ['bulk_alt_written' => (string) $written]);
    }

    /**
     * Sets alt text on the <img> tags in $content that show this image and have none:
     * matched by the image's addresses, or by WordPress's wp-image-ID class.
     *
     * @return array{content: string, count: int}
     */
    private function set_alt_for_image_in_content(string $content, array $srcs, int $attachment_id, string $alt): array
    {
        $count = 0;
        $updated = preg_replace_callback('/<img\b[^>]*>/i', function (array $matches) use (&$count, $srcs, $attachment_id, $alt): string {
            $tag = $matches[0];
            if ($this->image_tag_alt_value($tag) !== '') {
                return $tag;
            }
            $is_this_image = in_array($this->extract_image_src($tag), $srcs, true)
                || ($attachment_id > 0 && preg_match('/\bwp-image-' . $attachment_id . '\b/', $tag) === 1);
            if (!$is_this_image) {
                return $tag;
            }
            $count++;
            $escaped_alt = esc_attr($alt);
            if (preg_match('/\balt\s*=\s*(["\']).*?\1/is', $tag) === 1) {
                return (string) preg_replace('/\balt\s*=\s*(["\']).*?\1/is', 'alt="' . $escaped_alt . '"', $tag, 1);
            }
            return (string) preg_replace('/<img\b/i', '<img alt="' . $escaped_alt . '"', $tag, 1);
        }, $content);
        return ['content' => is_string($updated) ? $updated : $content, 'count' => $count];
    }

    public function handle_bulk_alt_apply(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_bulk_alt_apply');

        $drafts = $this->bulk_alt_drafts();
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- keys are checked against the stored drafts and values run through sanitize_text_field() below.
        $chosen = isset($_POST['apply']) && is_array($_POST['apply']) ? array_map('sanitize_key', array_keys(wp_unslash($_POST['apply']))) : [];
        $edited = isset($_POST['alt']) && is_array($_POST['alt']) ? wp_unslash($_POST['alt']) : [];
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        // Group the chosen images by page, so each page is saved once.
        $by_post = [];
        $images_done = 0;
        foreach ($chosen as $key) {
            if (!isset($drafts[$key])) {
                continue;
            }
            $image = $drafts[$key];
            $alt = sanitize_text_field((string) ($edited[$key] ?? $image['alt']));
            $alt = $this->trim_title_to_max_length($alt, self::BULK_ALT_MAX_LENGTH);
            if ($alt === '') {
                continue;
            }
            $attachment_id = (int) $image['attachment_id'];
            if ($attachment_id > 0 && trim((string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true)) === '') {
                update_post_meta($attachment_id, '_wp_attachment_image_alt', $alt);
            }
            if (!empty($image['srcs'])) {
                foreach ($image['post_ids'] as $post_id) {
                    $by_post[(int) $post_id][] = ['srcs' => $image['srcs'], 'attachment_id' => $attachment_id, 'alt' => $alt];
                }
            }
            unset($drafts[$key]);
            $images_done++;
        }

        $pages_changed = 0;
        foreach ($by_post as $post_id => $images) {
            $post = get_post($post_id);
            if (!$post instanceof WP_Post || !current_user_can('edit_post', $post_id)) {
                continue;
            }
            $content = (string) $post->post_content;
            $missing_before = $this->count_missing_alt_images($content);
            $updated_count = 0;
            foreach ($images as $image) {
                $result = $this->set_alt_for_image_in_content($content, $image['srcs'], $image['attachment_id'], $image['alt']);
                $content = $result['content'];
                $updated_count += $result['count'];
            }
            if ($updated_count === 0) {
                continue;
            }
            // Keeps the page as it was, so the change can be undone from its revisions.
            wp_save_post_revision($post_id);
            $saved = wp_update_post(['ID' => $post_id, 'post_content' => wp_slash($content)], true);
            if (is_wp_error($saved)) {
                continue;
            }
            $this->store_remediation_history_entry($post_id, ['images_alt_bulk'], [
                'images_alt_before' => $missing_before,
                'images_alt_after' => $this->count_missing_alt_images($content),
                'images_alt_changed' => true,
                'images_alt_updated_count' => $updated_count,
            ]);
            ICap_SEO_Local_Checks::clear_cache_for_post($post_id);
            $pages_changed++;
        }

        update_option(self::BULK_ALT_DRAFTS_OPTION, $drafts, false);
        delete_transient(self::BULK_ALT_COUNTS_TRANSIENT);
        if ($images_done === 0) {
            $this->redirect_with_notice('bulk_alt_nothing_selected', 'content-scores');
            return;
        }
        $this->redirect_with_notice('bulk_alt_applied', 'content-scores', [
            'bulk_alt_images' => (string) $images_done,
            'bulk_alt_pages' => (string) $pages_changed,
        ]);
    }

    public function handle_bulk_alt_discard(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_bulk_alt_discard');
        delete_option(self::BULK_ALT_DRAFTS_OPTION);
        $this->redirect_with_notice('bulk_alt_discarded', 'content-scores');
    }

    public function handle_preview_content_depth(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_preview_content_depth');

        $content_key = isset($_POST['content_key']) ? sanitize_text_field((string) wp_unslash($_POST['content_key'])) : '';
        if ($content_key === '') {
            $this->redirect_with_notice('content_depth_content_key_missing', 'content-scores');
            return;
        }

        $post_id = $this->extract_post_id_from_content_key($content_key);
        if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
            $this->redirect_with_notice('content_depth_preview_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $post = get_post($post_id);
        if (!$post instanceof WP_Post) {
            $this->redirect_with_notice('content_depth_preview_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $draft = $this->build_content_depth_draft($post, $content_key);
        if ($draft['html'] === '') {
            $this->redirect_with_notice('content_depth_already_sufficient', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        update_post_meta($post_id, self::CONTENT_DEPTH_DRAFT_META_KEY, $draft['html']);
        update_post_meta($post_id, self::CONTENT_DEPTH_DRAFT_WORD_COUNT_META_KEY, $draft['draft_word_count']);

        $this->redirect_with_notice('content_depth_preview_ready', 'content-scores', ['content_key' => $content_key]);
    }

    public function handle_publish_content_depth(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_publish_content_depth');

        $content_key = isset($_POST['content_key']) ? sanitize_text_field((string) wp_unslash($_POST['content_key'])) : '';
        if ($content_key === '') {
            $this->redirect_with_notice('content_depth_content_key_missing', 'content-scores');
            return;
        }

        $post_id = $this->extract_post_id_from_content_key($content_key);
        if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
            $this->redirect_with_notice('content_depth_publish_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $draft_html = get_post_meta($post_id, self::CONTENT_DEPTH_DRAFT_META_KEY, true);
        if (!is_string($draft_html) || trim($draft_html) === '') {
            $this->redirect_with_notice('content_depth_no_draft', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $post = get_post($post_id);
        if (!$post instanceof WP_Post) {
            $this->redirect_with_notice('content_depth_publish_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $updated_content = rtrim((string) $post->post_content) . "\n\n" . $draft_html;
        $update_result = wp_update_post(
            [
                'ID' => $post_id,
                'post_content' => $updated_content,
            ],
            true
        );

        if (is_wp_error($update_result)) {
            $this->redirect_with_notice('content_depth_publish_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $words_added = $this->count_words_in_html($draft_html);
        $this->remember_ai_change($post_id, 'content_depth', ['html' => $draft_html]);
        delete_post_meta($post_id, self::CONTENT_DEPTH_DRAFT_META_KEY);
        delete_post_meta($post_id, self::CONTENT_DEPTH_DRAFT_WORD_COUNT_META_KEY);

        $this->mark_issue_codes_applied($post_id, self::CONTENT_DEPTH_ISSUE_CODES);

        $this->store_remediation_history_entry(
            $post_id,
            self::CONTENT_DEPTH_ISSUE_CODES,
            [
                'content_depth_changed' => true,
                'content_depth_words_added' => $words_added,
            ]
        );

        $this->redirect_with_notice(
            'content_depth_published',
            'content-scores',
            ['content_key' => $content_key, 'content_depth_words_added' => (string) $words_added]
        );
    }

    public function handle_discard_content_depth(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_discard_content_depth');

        $content_key = isset($_POST['content_key']) ? sanitize_text_field((string) wp_unslash($_POST['content_key'])) : '';
        if ($content_key === '') {
            $this->redirect_with_notice('content_depth_content_key_missing', 'content-scores');
            return;
        }

        $post_id = $this->extract_post_id_from_content_key($content_key);
        if ($post_id > 0 && current_user_can('edit_post', $post_id)) {
            delete_post_meta($post_id, self::CONTENT_DEPTH_DRAFT_META_KEY);
            delete_post_meta($post_id, self::CONTENT_DEPTH_DRAFT_WORD_COUNT_META_KEY);
        }

        $this->redirect_with_notice('content_depth_discarded', 'content-scores', ['content_key' => $content_key]);
    }

    public function handle_preview_readability_rewrite(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_preview_readability_rewrite');

        $content_key = isset($_POST['content_key']) ? sanitize_text_field((string) wp_unslash($_POST['content_key'])) : '';
        if ($content_key === '') {
            $this->redirect_with_notice('readability_rewrite_content_key_missing', 'content-scores');
            return;
        }

        $post_id = $this->extract_post_id_from_content_key($content_key);
        if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
            $this->redirect_with_notice('readability_rewrite_preview_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $post = get_post($post_id);
        if (!$post instanceof WP_Post) {
            $this->redirect_with_notice('readability_rewrite_preview_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $draft = $this->build_readability_rewrite_draft($post, $content_key);
        if (empty($draft['paragraphs'])) {
            $this->redirect_with_notice('readability_rewrite_unavailable', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        // wp_slash() cancels out update_post_meta()'s internal wp_unslash(), which would
        // otherwise strip backslashes out of JSON escape sequences and corrupt this on
        // the way in (see the same fix on the JSON-LD schema apply path above).
        update_post_meta($post_id, self::READABILITY_DRAFT_META_KEY, wp_slash((string) wp_json_encode($draft['paragraphs'])));

        $this->redirect_with_notice('readability_rewrite_preview_ready', 'content-scores', ['content_key' => $content_key]);
    }

    public function handle_publish_readability_rewrite(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_publish_readability_rewrite');

        $content_key = isset($_POST['content_key']) ? sanitize_text_field((string) wp_unslash($_POST['content_key'])) : '';
        if ($content_key === '') {
            $this->redirect_with_notice('readability_rewrite_content_key_missing', 'content-scores');
            return;
        }

        $post_id = $this->extract_post_id_from_content_key($content_key);
        if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
            $this->redirect_with_notice('readability_rewrite_publish_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $draft_paragraphs = $this->get_readability_draft_for_post($post_id);
        if (empty($draft_paragraphs)) {
            $this->redirect_with_notice('readability_rewrite_no_draft', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $post = get_post($post_id);
        if (!$post instanceof WP_Post) {
            $this->redirect_with_notice('readability_rewrite_publish_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $blocks = $this->split_content_into_paragraph_blocks((string) $post->post_content);
        $paragraphs_updated = 0;
        $changed_paragraphs = [];
        foreach ($draft_paragraphs as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $block_index = isset($entry['block_index']) ? (int) $entry['block_index'] : -1;
            $original_text = isset($entry['original_text']) ? (string) $entry['original_text'] : '';
            $rewritten_text = isset($entry['rewritten_text']) ? (string) $entry['rewritten_text'] : '';
            if ($block_index < 0 || $rewritten_text === '' || !isset($blocks[$block_index])) {
                continue;
            }

            // Only replace if the page content at this block hasn't changed
            // underneath this draft since it was generated at preview time.
            $current_text = trim(wp_strip_all_tags($this->paragraph_block_inner_html($blocks[$block_index])));
            if ($current_text !== $original_text) {
                continue;
            }

            $updated_block = preg_replace_callback(
                '/^(\s*<p\b[^>]*>).*(<\/p>\s*)$/is',
                static fn(array $matches): string => $matches[1] . esc_html($rewritten_text) . $matches[2],
                $blocks[$block_index],
                1
            );
            if (!is_string($updated_block)) {
                continue;
            }
            $blocks[$block_index] = $updated_block;
            $paragraphs_updated++;
            $changed_paragraphs[] = ['before' => $original_text, 'after' => $rewritten_text];
        }

        if ($paragraphs_updated === 0) {
            delete_post_meta($post_id, self::READABILITY_DRAFT_META_KEY);
            $this->redirect_with_notice('readability_rewrite_stale_draft', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $update_result = wp_update_post(
            [
                'ID' => $post_id,
                'post_content' => implode('', $blocks),
            ],
            true
        );

        if (is_wp_error($update_result)) {
            $this->redirect_with_notice('readability_rewrite_publish_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        delete_post_meta($post_id, self::READABILITY_DRAFT_META_KEY);
        $this->remember_ai_change($post_id, 'readability_rewrite', ['paragraphs' => $changed_paragraphs]);

        $this->mark_issue_codes_applied($post_id, self::READABILITY_ISSUE_CODES);

        $this->store_remediation_history_entry(
            $post_id,
            self::READABILITY_ISSUE_CODES,
            [
                'readability_rewrite_changed' => true,
                'readability_paragraphs_updated' => $paragraphs_updated,
            ]
        );

        $this->redirect_with_notice(
            'readability_rewrite_published',
            'content-scores',
            ['content_key' => $content_key, 'readability_paragraphs_updated' => (string) $paragraphs_updated]
        );
    }

    public function handle_discard_readability_rewrite(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_discard_readability_rewrite');

        $content_key = isset($_POST['content_key']) ? sanitize_text_field((string) wp_unslash($_POST['content_key'])) : '';
        if ($content_key === '') {
            $this->redirect_with_notice('readability_rewrite_content_key_missing', 'content-scores');
            return;
        }

        $post_id = $this->extract_post_id_from_content_key($content_key);
        if ($post_id > 0 && current_user_can('edit_post', $post_id)) {
            delete_post_meta($post_id, self::READABILITY_DRAFT_META_KEY);
        }

        $this->redirect_with_notice('readability_rewrite_discarded', 'content-scores', ['content_key' => $content_key]);
    }

    public function handle_preview_spelling_grammar(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_preview_spelling_grammar');

        $content_key = isset($_POST['content_key']) ? sanitize_text_field((string) wp_unslash($_POST['content_key'])) : '';
        if ($content_key === '') {
            $this->redirect_with_notice('spelling_grammar_content_key_missing', 'content-scores');
            return;
        }

        $post_id = $this->extract_post_id_from_content_key($content_key);
        if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
            $this->redirect_with_notice('spelling_grammar_preview_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $post = get_post($post_id);
        if (!$post instanceof WP_Post) {
            $this->redirect_with_notice('spelling_grammar_preview_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $draft = $this->build_spelling_grammar_draft($post, $content_key);
        if (empty($draft['paragraphs'])) {
            $this->redirect_with_notice('spelling_grammar_unavailable', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        // wp_slash() cancels out update_post_meta()'s internal wp_unslash(), same
        // reasoning as the readability draft above.
        update_post_meta($post_id, self::SPELLING_GRAMMAR_DRAFT_META_KEY, wp_slash((string) wp_json_encode($draft['paragraphs'])));

        $this->redirect_with_notice('spelling_grammar_preview_ready', 'content-scores', ['content_key' => $content_key]);
    }

    public function handle_publish_spelling_grammar(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_publish_spelling_grammar');

        $content_key = isset($_POST['content_key']) ? sanitize_text_field((string) wp_unslash($_POST['content_key'])) : '';
        if ($content_key === '') {
            $this->redirect_with_notice('spelling_grammar_content_key_missing', 'content-scores');
            return;
        }

        $post_id = $this->extract_post_id_from_content_key($content_key);
        if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
            $this->redirect_with_notice('spelling_grammar_publish_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $draft_paragraphs = $this->get_spelling_grammar_draft_for_post($post_id);
        if (empty($draft_paragraphs)) {
            $this->redirect_with_notice('spelling_grammar_no_draft', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $post = get_post($post_id);
        if (!$post instanceof WP_Post) {
            $this->redirect_with_notice('spelling_grammar_publish_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $blocks = $this->split_content_into_paragraph_blocks((string) $post->post_content);
        $paragraphs_updated = 0;
        $changed_paragraphs = [];
        foreach ($draft_paragraphs as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $block_index = isset($entry['block_index']) ? (int) $entry['block_index'] : -1;
            $original_text = isset($entry['original_text']) ? (string) $entry['original_text'] : '';
            $corrected_text = isset($entry['corrected_text']) ? (string) $entry['corrected_text'] : '';
            if ($block_index < 0 || $corrected_text === '' || !isset($blocks[$block_index])) {
                continue;
            }

            // Only replace if the page content at this block hasn't changed
            // underneath this draft since it was generated at preview time.
            $current_text = trim(wp_strip_all_tags($this->paragraph_block_inner_html($blocks[$block_index])));
            if ($current_text !== $original_text) {
                continue;
            }

            $updated_block = preg_replace_callback(
                '/^(\s*<p\b[^>]*>).*(<\/p>\s*)$/is',
                static fn(array $matches): string => $matches[1] . esc_html($corrected_text) . $matches[2],
                $blocks[$block_index],
                1
            );
            if (!is_string($updated_block)) {
                continue;
            }
            $blocks[$block_index] = $updated_block;
            $paragraphs_updated++;
            $changed_paragraphs[] = ['before' => $original_text, 'after' => $corrected_text];
        }

        if ($paragraphs_updated === 0) {
            delete_post_meta($post_id, self::SPELLING_GRAMMAR_DRAFT_META_KEY);
            $this->redirect_with_notice('spelling_grammar_stale_draft', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        $update_result = wp_update_post(
            [
                'ID' => $post_id,
                'post_content' => implode('', $blocks),
            ],
            true
        );

        if (is_wp_error($update_result)) {
            $this->redirect_with_notice('spelling_grammar_publish_failed', 'content-scores', ['content_key' => $content_key]);
            return;
        }

        delete_post_meta($post_id, self::SPELLING_GRAMMAR_DRAFT_META_KEY);
        $this->remember_ai_change($post_id, 'spelling_grammar', ['paragraphs' => $changed_paragraphs]);

        $this->store_remediation_history_entry(
            $post_id,
            ['spelling_grammar'],
            [
                'spelling_grammar_changed' => true,
                'spelling_grammar_paragraphs_updated' => $paragraphs_updated,
            ]
        );

        $this->redirect_with_notice(
            'spelling_grammar_published',
            'content-scores',
            ['content_key' => $content_key, 'spelling_grammar_paragraphs_updated' => (string) $paragraphs_updated]
        );
    }

    public function handle_discard_spelling_grammar(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'icap-seo'));
        }
        check_admin_referer('icap_seo_discard_spelling_grammar');

        $content_key = isset($_POST['content_key']) ? sanitize_text_field((string) wp_unslash($_POST['content_key'])) : '';
        if ($content_key === '') {
            $this->redirect_with_notice('spelling_grammar_content_key_missing', 'content-scores');
            return;
        }

        $post_id = $this->extract_post_id_from_content_key($content_key);
        if ($post_id > 0 && current_user_can('edit_post', $post_id)) {
            delete_post_meta($post_id, self::SPELLING_GRAMMAR_DRAFT_META_KEY);
        }

        $this->redirect_with_notice('spelling_grammar_discarded', 'content-scores', ['content_key' => $content_key]);
    }

    private function apply_supported_local_remediation(
        string $content_key,
        array $approved_issue_codes,
        bool $force_regenerate = false
    ): array {
        $normalized_codes = array_map(
            static fn($value): string => sanitize_key((string) $value),
            $approved_issue_codes
        );
        $apply_title_recommendation =
            in_array('title_length_out_of_range', $normalized_codes, true)
            || in_array('missing_title_tag', $normalized_codes, true);
        $apply_meta_description_recommendation =
            in_array('missing_meta_description', $normalized_codes, true)
            || in_array('meta_description_length_out_of_range', $normalized_codes, true);
        $apply_h1_recommendation = in_array('missing_h1', $normalized_codes, true);
        $apply_images_alt_recommendation = in_array('images_missing_alt', $normalized_codes, true);
        $apply_images_dimensions_recommendation = in_array('images_missing_dimensions', $normalized_codes, true);
        $apply_images_lazy_loading_recommendation = in_array('images_not_lazy_loaded', $normalized_codes, true);
        $apply_canonical_recommendation = in_array('missing_canonical', $normalized_codes, true);
        // The generated block declares a known @type with its required properties, so it answers all three schema checks.
        $apply_jsonld_schema_recommendation =
            in_array('missing_jsonld_schema', $normalized_codes, true)
            || in_array('schema_type_missing', $normalized_codes, true)
            || in_array('schema_missing_required_properties', $normalized_codes, true);
        $apply_heading_structure_recommendation = in_array('limited_heading_structure', $normalized_codes, true);
        $apply_internal_linking_recommendation =
            in_array('low_internal_linking', $normalized_codes, true)
            || in_array('no_links_detected', $normalized_codes, true);
        $apply_paragraph_structure_recommendation = in_array('limited_paragraph_structure', $normalized_codes, true);

        if (
            !$apply_title_recommendation
            && !$apply_meta_description_recommendation
            && !$apply_h1_recommendation
            && !$apply_images_alt_recommendation
            && !$apply_images_dimensions_recommendation
            && !$apply_images_lazy_loading_recommendation
            && !$apply_canonical_recommendation
            && !$apply_jsonld_schema_recommendation
            && !$apply_heading_structure_recommendation
            && !$apply_internal_linking_recommendation
            && !$apply_paragraph_structure_recommendation
        ) {
            return ['status' => 'no_op', 'reason' => 'issue_not_supported_for_local_apply'];
        }

        $post_id = $this->extract_post_id_from_content_key($content_key);
        if ($post_id <= 0) {
            return ['status' => 'failed', 'reason' => 'invalid_post_id'];
        }
        if (!current_user_can('edit_post', $post_id)) {
            return ['status' => 'failed', 'reason' => 'missing_edit_capability'];
        }

        $post = get_post($post_id);
        if (!$post instanceof WP_Post) {
            return ['status' => 'failed', 'reason' => 'post_not_found'];
        }

        $current_title = sanitize_text_field((string) $post->post_title);
        $updated_title = $current_title;
        $title_was_updated = false;
        $title_no_op_reason = '';
        if ($apply_title_recommendation) {
            if ($current_title === '') {
                $updated_title = $this->build_title_for_empty_post($post, $content_key);
            } else {
                $updated_title = $this->build_seo_title_with_target_length($current_title);
            }
            $title_was_updated = $updated_title !== '' && $updated_title !== $current_title;
            if (!$title_was_updated && $force_regenerate && $updated_title !== '') {
                // Allow explicit re-apply even when length already matches target range.
                $title_was_updated = true;
            }
            if (!$title_was_updated && $updated_title === '') {
                $title_no_op_reason = 'title_generation_failed';
            }
        }
        $current_meta_description = $this->get_current_meta_description_for_post($post);
        $updated_meta_description = $current_meta_description;
        $meta_description_was_updated = false;

        if ($apply_meta_description_recommendation) {
            $generated_meta_description = $this->build_seo_meta_description($post, $content_key, $force_regenerate);
            $updated_meta_description = trim((string) preg_replace('/\s+/', ' ', $generated_meta_description));
            $meta_description_was_updated = $updated_meta_description !== '' && (
                $force_regenerate || $updated_meta_description !== $current_meta_description
            );
        }

        $current_content = (string) $post->post_content;
        $current_h1 = $this->extract_first_h1_text($current_content);
        $working_content = $current_content;
        $updated_h1 = $current_h1;
        $h1_was_updated = false;
        if ($apply_h1_recommendation) {
            $h1_apply = $this->build_content_with_seo_h1(
                $working_content,
                $current_title !== '' ? $current_title : (string) $post->post_title,
                $force_regenerate
            );
            $working_content = isset($h1_apply['content']) ? (string) $h1_apply['content'] : $working_content;
            $updated_h1 = isset($h1_apply['h1_text']) ? sanitize_text_field((string) $h1_apply['h1_text']) : $current_h1;
            $h1_was_updated = !empty($h1_apply['changed']);
            if (!$h1_was_updated && isset($h1_apply['reason']) && is_string($h1_apply['reason'])) {
                $h1_no_op_reason = sanitize_key($h1_apply['reason']);
            } else {
                $h1_no_op_reason = '';
            }
        } else {
            $h1_no_op_reason = '';
        }

        $images_alt_before_count = $this->count_missing_alt_images($current_content);
        $images_alt_after_count = $images_alt_before_count;
        $images_alt_updated_count = 0;
        $images_alt_was_updated = false;
        $images_alt_no_op_reason = '';
        if ($apply_images_alt_recommendation) {
            $images_alt_apply = $this->build_content_with_image_alt_text(
                $working_content,
                (string) $post->post_title,
                $post,
                $content_key,
                $force_regenerate
            );
            $working_content = isset($images_alt_apply['content']) ? (string) $images_alt_apply['content'] : $working_content;
            $images_alt_was_updated = !empty($images_alt_apply['changed']);
            $images_alt_updated_count = isset($images_alt_apply['updated_count']) ? (int) $images_alt_apply['updated_count'] : 0;
            $images_alt_after_count = isset($images_alt_apply['missing_after']) ? (int) $images_alt_apply['missing_after'] : $images_alt_before_count;
            if (!$images_alt_was_updated && isset($images_alt_apply['reason']) && is_string($images_alt_apply['reason'])) {
                $images_alt_no_op_reason = sanitize_key($images_alt_apply['reason']);
            }
        }

        $images_dimensions_before_count = $this->count_images_missing_dimensions($current_content);
        $images_dimensions_after_count = $images_dimensions_before_count;
        $images_dimensions_updated_count = 0;
        $images_dimensions_was_updated = false;
        $images_dimensions_no_op_reason = '';
        if ($apply_images_dimensions_recommendation) {
            $images_dimensions_apply = $this->build_content_with_image_dimensions(
                $working_content,
                $force_regenerate
            );
            $working_content = isset($images_dimensions_apply['content']) ? (string) $images_dimensions_apply['content'] : $working_content;
            $images_dimensions_was_updated = !empty($images_dimensions_apply['changed']);
            $images_dimensions_updated_count = isset($images_dimensions_apply['updated_count']) ? (int) $images_dimensions_apply['updated_count'] : 0;
            $images_dimensions_after_count = isset($images_dimensions_apply['missing_after']) ? (int) $images_dimensions_apply['missing_after'] : $images_dimensions_before_count;
            if (!$images_dimensions_was_updated && isset($images_dimensions_apply['reason']) && is_string($images_dimensions_apply['reason'])) {
                $images_dimensions_no_op_reason = sanitize_key($images_dimensions_apply['reason']);
            }
        }

        $images_lazy_before_count = $this->count_images_not_lazy_loaded($current_content);
        $images_lazy_after_count = $images_lazy_before_count;
        $images_lazy_updated_count = 0;
        $images_lazy_was_updated = false;
        $images_lazy_no_op_reason = '';
        if ($apply_images_lazy_loading_recommendation) {
            $images_lazy_apply = $this->build_content_with_lazy_loading(
                $working_content,
                $force_regenerate
            );
            $working_content = isset($images_lazy_apply['content']) ? (string) $images_lazy_apply['content'] : $working_content;
            $images_lazy_was_updated = !empty($images_lazy_apply['changed']);
            $images_lazy_updated_count = isset($images_lazy_apply['updated_count']) ? (int) $images_lazy_apply['updated_count'] : 0;
            $images_lazy_after_count = isset($images_lazy_apply['missing_after']) ? (int) $images_lazy_apply['missing_after'] : $images_lazy_before_count;
            if (!$images_lazy_was_updated && isset($images_lazy_apply['reason']) && is_string($images_lazy_apply['reason'])) {
                $images_lazy_no_op_reason = sanitize_key($images_lazy_apply['reason']);
            }
        }

        $heading_structure_before_count = $this->count_h2_h3_headings($current_content);
        $heading_structure_after_count = $heading_structure_before_count;
        $headings_added_count = 0;
        $heading_structure_was_updated = false;
        $heading_structure_no_op_reason = '';
        if ($apply_heading_structure_recommendation) {
            $heading_structure_apply = $this->build_content_with_heading_outline(
                $working_content,
                (string) $post->post_title,
                $post,
                $content_key,
                $force_regenerate
            );
            $working_content = isset($heading_structure_apply['content']) ? (string) $heading_structure_apply['content'] : $working_content;
            $heading_structure_was_updated = !empty($heading_structure_apply['changed']);
            $headings_added_count = isset($heading_structure_apply['headings_added']) ? (int) $heading_structure_apply['headings_added'] : 0;
            $heading_structure_after_count = $heading_structure_before_count + $headings_added_count;
            if (!$heading_structure_was_updated && isset($heading_structure_apply['reason']) && is_string($heading_structure_apply['reason'])) {
                $heading_structure_no_op_reason = sanitize_key($heading_structure_apply['reason']);
            }
        }

        $internal_links_before_count = $this->count_internal_links_in_content($current_content);
        $internal_links_after_count = $internal_links_before_count;
        $internal_links_added_count = 0;
        $internal_linking_was_updated = false;
        $internal_linking_no_op_reason = '';
        if ($apply_internal_linking_recommendation) {
            $internal_linking_apply = $this->build_content_with_internal_links(
                $working_content,
                $post,
                $content_key,
                $force_regenerate
            );
            $working_content = isset($internal_linking_apply['content']) ? (string) $internal_linking_apply['content'] : $working_content;
            $internal_linking_was_updated = !empty($internal_linking_apply['changed']);
            $internal_links_added_count = isset($internal_linking_apply['links_added']) ? (int) $internal_linking_apply['links_added'] : 0;
            $internal_links_after_count = $internal_links_before_count + $internal_links_added_count;
            if (!$internal_linking_was_updated && isset($internal_linking_apply['reason']) && is_string($internal_linking_apply['reason'])) {
                $internal_linking_no_op_reason = sanitize_key($internal_linking_apply['reason']);
            }
        }

        $paragraph_structure_before_count = $this->count_paragraph_tags($current_content);
        $paragraph_structure_after_count = $paragraph_structure_before_count;
        $paragraphs_added_count = 0;
        $paragraph_structure_was_updated = false;
        $paragraph_structure_no_op_reason = '';
        if ($apply_paragraph_structure_recommendation) {
            $paragraph_structure_apply = $this->build_content_with_expanded_paragraphs(
                $working_content,
                $force_regenerate
            );
            $working_content = isset($paragraph_structure_apply['content']) ? (string) $paragraph_structure_apply['content'] : $working_content;
            $paragraph_structure_was_updated = !empty($paragraph_structure_apply['changed']);
            $paragraphs_added_count = isset($paragraph_structure_apply['paragraphs_added']) ? (int) $paragraph_structure_apply['paragraphs_added'] : 0;
            $paragraph_structure_after_count = $this->count_paragraph_tags($working_content);
            if (!$paragraph_structure_was_updated && isset($paragraph_structure_apply['reason']) && is_string($paragraph_structure_apply['reason'])) {
                $paragraph_structure_no_op_reason = sanitize_key($paragraph_structure_apply['reason']);
            }
        }

        $updated_content = $working_content;
        $content_was_updated = $h1_was_updated || $images_alt_was_updated || $images_dimensions_was_updated || $images_lazy_was_updated || $heading_structure_was_updated || $internal_linking_was_updated || $paragraph_structure_was_updated;

        $current_canonical_url = $this->get_current_canonical_url_for_post($post);
        $updated_canonical_url = $current_canonical_url;
        $canonical_was_updated = false;
        $canonical_no_op_reason = '';
        if ($apply_canonical_recommendation) {
            $generated_canonical_url = $this->build_canonical_url_for_post($post);
            $canonical_was_updated = $generated_canonical_url !== '' && (
                $force_regenerate || $generated_canonical_url !== $current_canonical_url
            );
            if ($canonical_was_updated) {
                $updated_canonical_url = $generated_canonical_url;
            } elseif ($generated_canonical_url === '') {
                $canonical_no_op_reason = 'canonical_generation_failed';
            } else {
                $canonical_no_op_reason = 'canonical_already_set';
            }
        }

        $current_jsonld_schema = $this->get_current_jsonld_schema_for_post($post);
        $current_jsonld_schema_type = $current_jsonld_schema['type'];
        $updated_jsonld_schema_type = $current_jsonld_schema_type;
        $jsonld_schema_was_updated = false;
        $jsonld_schema_no_op_reason = '';
        $generated_jsonld_schema_json = '';
        if ($apply_jsonld_schema_recommendation) {
            $jsonld_schema_generated = $this->build_jsonld_schema_for_post(
                $post,
                $content_key,
                $meta_description_was_updated ? $updated_meta_description : ''
            );
            $generated_jsonld_schema_json = $jsonld_schema_generated['json'];
            $jsonld_schema_was_updated = $generated_jsonld_schema_json !== '' && (
                $force_regenerate || $generated_jsonld_schema_json !== $current_jsonld_schema['json']
            );
            if ($jsonld_schema_was_updated) {
                $updated_jsonld_schema_type = $jsonld_schema_generated['type'];
            } elseif ($generated_jsonld_schema_json === '') {
                $jsonld_schema_no_op_reason = 'jsonld_schema_generation_failed';
            } else {
                $jsonld_schema_no_op_reason = 'jsonld_schema_already_set';
            }
        }

        if (
            !$title_was_updated
            && !$meta_description_was_updated
            && !$h1_was_updated
            && !$images_alt_was_updated
            && !$images_dimensions_was_updated
            && !$images_lazy_was_updated
            && !$canonical_was_updated
            && !$jsonld_schema_was_updated
            && !$heading_structure_was_updated
            && !$internal_linking_was_updated
            && !$paragraph_structure_was_updated
        ) {
            $reason = 'no_effective_change_computed';
            if ($apply_h1_recommendation && $h1_no_op_reason !== '') {
                $reason = $h1_no_op_reason;
            } elseif ($apply_images_alt_recommendation && $images_alt_no_op_reason !== '') {
                $reason = $images_alt_no_op_reason;
            } elseif ($apply_images_dimensions_recommendation && $images_dimensions_no_op_reason !== '') {
                $reason = $images_dimensions_no_op_reason;
            } elseif ($apply_images_lazy_loading_recommendation && $images_lazy_no_op_reason !== '') {
                $reason = $images_lazy_no_op_reason;
            } elseif ($apply_canonical_recommendation && $canonical_no_op_reason !== '') {
                $reason = $canonical_no_op_reason;
            } elseif ($apply_jsonld_schema_recommendation && $jsonld_schema_no_op_reason !== '') {
                $reason = $jsonld_schema_no_op_reason;
            } elseif ($apply_heading_structure_recommendation && $heading_structure_no_op_reason !== '') {
                $reason = $heading_structure_no_op_reason;
            } elseif ($apply_internal_linking_recommendation && $internal_linking_no_op_reason !== '') {
                $reason = $internal_linking_no_op_reason;
            } elseif ($apply_paragraph_structure_recommendation && $paragraph_structure_no_op_reason !== '') {
                $reason = $paragraph_structure_no_op_reason;
            } elseif ($apply_meta_description_recommendation) {
                if ($updated_meta_description === '') {
                    $reason = 'meta_description_generation_failed';
                } elseif (
                    $current_meta_description !== ''
                    && $updated_meta_description === $current_meta_description
                    && $this->string_length($current_meta_description) >= 120
                    && $this->string_length($current_meta_description) <= 170
                ) {
                    $reason = 'meta_description_already_optimized';
                }
            } elseif ($apply_title_recommendation && $title_no_op_reason !== '') {
                $reason = $title_no_op_reason;
            } elseif ($apply_title_recommendation) {
                $title_length = $this->string_length($current_title);
                if ($title_length >= 20 && $title_length <= 65) {
                    $reason = 'title_already_within_range';
                }
            }

            return [
                'status' => 'no_op',
                'reason' => $reason,
                'title_before' => $current_title,
                'title_after' => $current_title,
                'title_changed' => false,
                'excerpt_before' => $current_meta_description,
                'excerpt_after' => $current_meta_description,
                'excerpt_changed' => false,
                'h1_before' => $current_h1,
                'h1_after' => $current_h1,
                'h1_changed' => false,
                'images_alt_before' => $images_alt_before_count,
                'images_alt_after' => $images_alt_before_count,
                'images_alt_changed' => false,
                'images_alt_updated_count' => 0,
                'images_dimensions_before' => $images_dimensions_before_count,
                'images_dimensions_after' => $images_dimensions_before_count,
                'images_dimensions_changed' => false,
                'images_dimensions_updated_count' => 0,
                'images_lazy_before' => $images_lazy_before_count,
                'images_lazy_after' => $images_lazy_before_count,
                'images_lazy_changed' => false,
                'images_lazy_updated_count' => 0,
                'canonical_before' => $current_canonical_url,
                'canonical_after' => $current_canonical_url,
                'canonical_changed' => false,
                'jsonld_schema_before' => $current_jsonld_schema_type,
                'jsonld_schema_after' => $current_jsonld_schema_type,
                'jsonld_schema_changed' => false,
                'heading_structure_before' => $heading_structure_before_count,
                'heading_structure_after' => $heading_structure_before_count,
                'heading_structure_changed' => false,
                'headings_added_count' => 0,
                'internal_links_before' => $internal_links_before_count,
                'internal_links_after' => $internal_links_before_count,
                'internal_linking_changed' => false,
                'internal_links_added_count' => 0,
                'paragraph_structure_before' => $paragraph_structure_before_count,
                'paragraph_structure_after' => $paragraph_structure_before_count,
                'paragraph_structure_changed' => false,
                'paragraphs_added_count' => 0,
            ];
        }

        $update_payload = [
            'ID' => $post_id,
        ];
        if ($title_was_updated) {
            $update_payload['post_title'] = $updated_title;
        }
        // Keep excerpt aligned for themes/admin UX, but front-end output prefers dedicated meta.
        if ($meta_description_was_updated) {
            $update_payload['post_excerpt'] = $updated_meta_description;
        }
        if ($content_was_updated) {
            $update_payload['post_content'] = $updated_content;
        }

        if (count($update_payload) > 1) {
            $update_result = wp_update_post(
                $update_payload,
                true
            );

            if (is_wp_error($update_result)) {
                return ['status' => 'failed', 'reason' => 'wp_update_post_failed'];
            }
        }

        if ($meta_description_was_updated) {
            update_post_meta($post_id, self::META_DESCRIPTION_META_KEY, $updated_meta_description);
        }
        if ($canonical_was_updated) {
            update_post_meta($post_id, self::CANONICAL_URL_META_KEY, $updated_canonical_url);
        }
        if ($jsonld_schema_was_updated) {
            update_post_meta($post_id, self::JSONLD_SCHEMA_TYPE_META_KEY, $updated_jsonld_schema_type);
            // update_post_meta() runs the value through wp_unslash() before storing (it
            // assumes input may already be slashed, as if from $_POST), which strips any
            // backslash out of JSON escape sequences (unicode escapes, escaped quotes),
            // corrupting the stored JSON. wp_slash() here cancels that out so the raw
            // JSON string round-trips intact.
            update_post_meta($post_id, self::JSONLD_SCHEMA_JSON_META_KEY, wp_slash($generated_jsonld_schema_json));
        }

        // Only the codes a fix actually changed count as applied. Codes with no local fix
        // (security headers, readability, images to add) stay open for the next check.
        $codes_fixed_by = [
            [$title_was_updated, ['title_length_out_of_range', 'missing_title_tag']],
            [$meta_description_was_updated, ['missing_meta_description', 'meta_description_length_out_of_range']],
            [$h1_was_updated, ['missing_h1']],
            [$images_alt_was_updated, ['images_missing_alt']],
            [$images_dimensions_was_updated, ['images_missing_dimensions']],
            [$images_lazy_was_updated, ['images_not_lazy_loaded']],
            [$canonical_was_updated, ['missing_canonical']],
            [$jsonld_schema_was_updated, ['missing_jsonld_schema', 'schema_type_missing', 'schema_missing_required_properties']],
            [$heading_structure_was_updated, ['limited_heading_structure']],
            [$internal_linking_was_updated, ['low_internal_linking', 'no_links_detected']],
            [$paragraph_structure_was_updated, ['limited_paragraph_structure']],
        ];
        $applied_codes = [];
        foreach ($codes_fixed_by as [$was_updated, $codes]) {
            if ($was_updated) {
                $applied_codes = array_merge($applied_codes, array_intersect($codes, $normalized_codes));
            }
        }
        $this->mark_issue_codes_applied($post_id, $applied_codes);

        $this->store_remediation_history_entry(
            $post_id,
            $normalized_codes,
            [
                'title_before' => $current_title,
                'title_after' => $title_was_updated ? $updated_title : $current_title,
                'title_changed' => $title_was_updated,
                'excerpt_before' => $current_meta_description,
                'excerpt_after' => $meta_description_was_updated ? $updated_meta_description : $current_meta_description,
                'excerpt_changed' => $meta_description_was_updated,
                'h1_before' => $current_h1,
                'h1_after' => $h1_was_updated ? $updated_h1 : $current_h1,
                'h1_changed' => $h1_was_updated,
                'images_alt_before' => $images_alt_before_count,
                'images_alt_after' => $images_alt_after_count,
                'images_alt_changed' => $images_alt_was_updated,
                'images_alt_updated_count' => $images_alt_updated_count,
                'images_dimensions_before' => $images_dimensions_before_count,
                'images_dimensions_after' => $images_dimensions_after_count,
                'images_dimensions_changed' => $images_dimensions_was_updated,
                'images_dimensions_updated_count' => $images_dimensions_updated_count,
                'images_lazy_before' => $images_lazy_before_count,
                'images_lazy_after' => $images_lazy_after_count,
                'images_lazy_changed' => $images_lazy_was_updated,
                'images_lazy_updated_count' => $images_lazy_updated_count,
                'canonical_before' => $current_canonical_url,
                'canonical_after' => $canonical_was_updated ? $updated_canonical_url : $current_canonical_url,
                'canonical_changed' => $canonical_was_updated,
                'jsonld_schema_before' => $current_jsonld_schema_type,
                'jsonld_schema_after' => $jsonld_schema_was_updated ? $updated_jsonld_schema_type : $current_jsonld_schema_type,
                'jsonld_schema_changed' => $jsonld_schema_was_updated,
                'heading_structure_before' => $heading_structure_before_count,
                'heading_structure_after' => $heading_structure_was_updated ? $heading_structure_after_count : $heading_structure_before_count,
                'heading_structure_changed' => $heading_structure_was_updated,
                'headings_added_count' => $headings_added_count,
                'internal_links_before' => $internal_links_before_count,
                'internal_links_after' => $internal_linking_was_updated ? $internal_links_after_count : $internal_links_before_count,
                'internal_linking_changed' => $internal_linking_was_updated,
                'internal_links_added_count' => $internal_links_added_count,
                'paragraph_structure_before' => $paragraph_structure_before_count,
                'paragraph_structure_after' => $paragraph_structure_was_updated ? $paragraph_structure_after_count : $paragraph_structure_before_count,
                'paragraph_structure_changed' => $paragraph_structure_was_updated,
                'paragraphs_added_count' => $paragraphs_added_count,
            ]
        );

        return [
            'status' => 'applied',
            'reason' => 'changes_applied',
            'title_before' => $current_title,
            'title_after' => $title_was_updated ? $updated_title : $current_title,
            'title_changed' => $title_was_updated,
            'excerpt_before' => $current_meta_description,
            'excerpt_after' => $meta_description_was_updated ? $updated_meta_description : $current_meta_description,
            'excerpt_changed' => $meta_description_was_updated,
            'h1_before' => $current_h1,
            'h1_after' => $h1_was_updated ? $updated_h1 : $current_h1,
            'h1_changed' => $h1_was_updated,
            'images_alt_before' => $images_alt_before_count,
            'images_alt_after' => $images_alt_after_count,
            'images_alt_changed' => $images_alt_was_updated,
            'images_alt_updated_count' => $images_alt_updated_count,
            'images_dimensions_before' => $images_dimensions_before_count,
            'images_dimensions_after' => $images_dimensions_after_count,
            'images_dimensions_changed' => $images_dimensions_was_updated,
            'images_dimensions_updated_count' => $images_dimensions_updated_count,
            'images_lazy_before' => $images_lazy_before_count,
            'images_lazy_after' => $images_lazy_after_count,
            'images_lazy_changed' => $images_lazy_was_updated,
            'images_lazy_updated_count' => $images_lazy_updated_count,
            'canonical_before' => $current_canonical_url,
            'canonical_after' => $canonical_was_updated ? $updated_canonical_url : $current_canonical_url,
            'canonical_changed' => $canonical_was_updated,
            'jsonld_schema_before' => $current_jsonld_schema_type,
            'jsonld_schema_after' => $jsonld_schema_was_updated ? $updated_jsonld_schema_type : $current_jsonld_schema_type,
            'jsonld_schema_changed' => $jsonld_schema_was_updated,
            'heading_structure_before' => $heading_structure_before_count,
            'heading_structure_after' => $heading_structure_was_updated ? $heading_structure_after_count : $heading_structure_before_count,
            'heading_structure_changed' => $heading_structure_was_updated,
            'headings_added_count' => $headings_added_count,
            'internal_links_before' => $internal_links_before_count,
            'internal_links_after' => $internal_linking_was_updated ? $internal_links_after_count : $internal_links_before_count,
            'internal_linking_changed' => $internal_linking_was_updated,
            'internal_links_added_count' => $internal_links_added_count,
            'paragraph_structure_before' => $paragraph_structure_before_count,
            'paragraph_structure_after' => $paragraph_structure_was_updated ? $paragraph_structure_after_count : $paragraph_structure_before_count,
            'paragraph_structure_changed' => $paragraph_structure_was_updated,
            'paragraphs_added_count' => $paragraphs_added_count,
        ];
    }

    private function extract_first_h1_text(string $html): string
    {
        if (preg_match('/<h1\b[^>]*>(.*?)<\/h1>/is', $html, $matches) !== 1) {
            return '';
        }
        $text = wp_strip_all_tags((string) $matches[1], true);
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
        return sanitize_text_field($text);
    }

    private function build_seo_h1_text(string $title): string
    {
        $phrase = $this->clean_title_phrase($title);
        if ($phrase === '') {
            $phrase = __('Page overview', 'icap-seo');
        }
        // Keep H1 concise and readable.
        if ($this->string_length($phrase) > 70) {
            $phrase = $this->trim_title_to_max_length($phrase, 70);
        }
        return trim($phrase);
    }

    private function build_content_with_seo_h1(string $content, string $title, bool $force_regenerate = false): array
    {
        $normalized_content = (string) $content;
        $existing_h1 = $this->extract_first_h1_text($normalized_content);
        $generated_h1 = $this->build_seo_h1_text($title);
        if ($generated_h1 === '') {
            return [
                'changed' => false,
                'reason' => 'h1_generation_failed',
                'content' => $normalized_content,
                'h1_text' => $existing_h1,
            ];
        }

        $h1_html = '<h1 class="icap-seo-h1">' . esc_html($generated_h1) . '</h1>';

        if ($existing_h1 !== '') {
            if (!$force_regenerate && strcasecmp($existing_h1, $generated_h1) === 0) {
                return [
                    'changed' => false,
                    'reason' => 'h1_already_present',
                    'content' => $normalized_content,
                    'h1_text' => $existing_h1,
                ];
            }
            if (!$force_regenerate) {
                return [
                    'changed' => false,
                    'reason' => 'h1_already_present',
                    'content' => $normalized_content,
                    'h1_text' => $existing_h1,
                ];
            }

            $updated = preg_replace(
                '/<h1\b[^>]*>.*?<\/h1>/is',
                $h1_html,
                $normalized_content,
                1
            );
            if (!is_string($updated) || $updated === $normalized_content) {
                return [
                    'changed' => false,
                    'reason' => 'h1_already_present',
                    'content' => $normalized_content,
                    'h1_text' => $existing_h1,
                ];
            }

            return [
                'changed' => true,
                'reason' => 'h1_regenerated',
                'content' => $updated,
                'h1_text' => $generated_h1,
            ];
        }

        $trimmed = ltrim($normalized_content);
        if ($trimmed === '') {
            $updated = $h1_html;
        } else {
            $updated = $h1_html . "

" . $normalized_content;
        }

        return [
            'changed' => true,
            'reason' => 'h1_inserted',
            'content' => $updated,
            'h1_text' => $generated_h1,
        ];
    }

    private function extract_image_tags(string $content): array
    {
        if (preg_match_all('/<img\b[^>]*>/i', $content, $matches) !== false && !empty($matches[0])) {
            return $matches[0];
        }
        return [];
    }

    private function image_tag_alt_value(string $tag): string
    {
        if (
            preg_match('/\balt\s*=\s*"([^"]*)"/i', $tag, $matches) === 1
            || preg_match("/\balt\s*=\s*'([^']*)'/i", $tag, $matches) === 1
        ) {
            return trim((string) preg_replace('/\s+/', ' ', html_entity_decode($matches[1], ENT_QUOTES)));
        }
        return '';
    }

    private function count_missing_alt_images(string $content): int
    {
        $missing = 0;
        foreach ($this->extract_image_tags($content) as $tag) {
            if ($this->image_tag_alt_value($tag) === '') {
                $missing++;
            }
        }
        return $missing;
    }

    private function count_images_missing_dimensions(string $content): int
    {
        $missing = 0;
        foreach ($this->extract_image_tags($content) as $tag) {
            if (!$this->image_tag_has_dimensions($tag)) {
                $missing++;
            }
        }
        return $missing;
    }

    private function count_images_not_lazy_loaded(string $content): int
    {
        $missing = 0;
        foreach (array_slice($this->extract_image_tags($content), 1) as $tag) {
            if (!$this->image_tag_has_lazy_loading($tag)) {
                $missing++;
            }
        }
        return $missing;
    }

    private function build_alt_text_for_image_tag(string $tag, string $fallback_phrase): string
    {
        if (
            preg_match('/\btitle\s*=\s*"([^"]*)"/i', $tag, $matches) === 1
            || preg_match("/\btitle\s*=\s*'([^']*)'/i", $tag, $matches) === 1
        ) {
            $title_attr = trim((string) preg_replace('/\s+/', ' ', html_entity_decode($matches[1], ENT_QUOTES)));
            if ($title_attr !== '') {
                return $this->trim_title_to_max_length($title_attr, 120);
            }
        }

        if (
            preg_match('/\bsrc\s*=\s*"([^"]*)"/i', $tag, $matches) === 1
            || preg_match("/\bsrc\s*=\s*'([^']*)'/i", $tag, $matches) === 1
        ) {
            $path = wp_parse_url((string) $matches[1], PHP_URL_PATH);
            if (is_string($path) && $path !== '') {
                $filename = urldecode(pathinfo($path, PATHINFO_FILENAME));
                // Strip WordPress-generated resize suffixes like "-300x200".
                $filename = (string) preg_replace('/-\d{2,5}x\d{2,5}$/', '', $filename);
                $filename = trim((string) preg_replace('/[-_]+/', ' ', $filename));
                $filename = trim((string) preg_replace('/\s+/', ' ', $filename));
                if ($filename !== '' && preg_match('/^[0-9a-f]{6,}$/i', $filename) !== 1) {
                    return $this->trim_title_to_max_length(ucwords(strtolower($filename)), 120);
                }
            }
        }

        return $this->trim_title_to_max_length($fallback_phrase, 120);
    }

    private function extract_image_src(string $tag): string
    {
        if (
            preg_match('/\bsrc\s*=\s*"([^"]*)"/i', $tag, $matches) === 1
            || preg_match("/\bsrc\s*=\s*'([^']*)'/i", $tag, $matches) === 1
        ) {
            return (string) $matches[1];
        }

        return '';
    }

    private function build_image_alt_texts_via_ai(WP_Post $post, string $content_key, string $site_name, array $image_urls): array
    {
        if ($content_key === '' || empty($image_urls)) {
            return [];
        }

        $result = $this->service_client->request_ai_content_draft(
            $content_key,
            'image_alt_text',
            [
                'title' => (string) $post->post_title,
                'site_name' => $site_name,
                'post_type' => (string) $post->post_type,
                'image_urls' => $image_urls,
            ]
        );

        if (!$result['success'] || empty($result['data']['draft_text'])) {
            return [];
        }

        $alt_texts = [];
        foreach ($this->ai_lines_for_items((string) $result['data']['draft_text'], count($image_urls)) as $line) {
            $line = trim(wp_strip_all_tags($line));
            $alt_texts[] = $line === '' ? '' : $this->trim_title_to_max_length($line, 125);
        }

        return $alt_texts;
    }

    private function build_content_with_image_alt_text(
        string $content,
        string $title,
        WP_Post $post,
        string $content_key,
        bool $force_regenerate = false
    ): array {
        $normalized_content = (string) $content;
        $image_tags = $this->extract_image_tags($normalized_content);
        if (empty($image_tags)) {
            return [
                'changed' => false,
                'reason' => 'no_images_in_content',
                'content' => $normalized_content,
                'updated_count' => 0,
                'missing_before' => 0,
                'missing_after' => 0,
            ];
        }

        $missing_before = 0;
        foreach ($image_tags as $tag) {
            if ($this->image_tag_alt_value($tag) === '') {
                $missing_before++;
            }
        }

        if ($missing_before === 0 && !$force_regenerate) {
            return [
                'changed' => false,
                'reason' => 'images_alt_already_present',
                'content' => $normalized_content,
                'updated_count' => 0,
                'missing_before' => 0,
                'missing_after' => 0,
            ];
        }

        $fallback_phrase = $this->clean_title_phrase($title);
        if ($fallback_phrase === '') {
            $fallback_phrase = __('Page image', 'icap-seo');
        }

        // Batch up to 5 eligible images into one AI call (positionally correlated to
        // $ai_alt_texts below) rather than one Lambda call per image.
        $site_name = trim((string) get_bloginfo('name'));
        $eligible_urls = [];
        foreach ($image_tags as $tag) {
            $existing_alt = $this->image_tag_alt_value($tag);
            if ($existing_alt !== '' && !$force_regenerate) {
                continue;
            }
            $src = $this->extract_image_src($tag);
            if ($src !== '' && preg_match('#^https?://#i', $src) === 1) {
                $eligible_urls[] = $src;
            }
            if (count($eligible_urls) >= 5) {
                break;
            }
        }
        $ai_alt_texts = $this->build_image_alt_texts_via_ai($post, $content_key, $site_name, $eligible_urls);

        $updated_count = 0;
        $ai_index = 0;
        $updated_content = preg_replace_callback(
            '/<img\b[^>]*>/i',
            function (array $matches) use (&$updated_count, &$ai_index, $ai_alt_texts, $fallback_phrase, $force_regenerate): string {
                $tag = $matches[0];
                $existing_alt = $this->image_tag_alt_value($tag);
                if ($existing_alt !== '' && !$force_regenerate) {
                    return $tag;
                }

                $ai_alt = $ai_index < count($ai_alt_texts) ? $ai_alt_texts[$ai_index] : '';
                $ai_index++;

                $generated_alt = $ai_alt !== '' ? $ai_alt : $this->build_alt_text_for_image_tag($tag, $fallback_phrase);
                if ($generated_alt === '' || ($existing_alt !== '' && strcasecmp($existing_alt, $generated_alt) === 0)) {
                    return $tag;
                }

                $updated_count++;
                $escaped_alt = esc_attr($generated_alt);
                if (preg_match('/\balt\s*=\s*(["\']).*?\1/is', $tag) === 1) {
                    return (string) preg_replace('/\balt\s*=\s*(["\']).*?\1/is', 'alt="' . $escaped_alt . '"', $tag, 1);
                }

                return (string) preg_replace('/<img\b/i', '<img alt="' . $escaped_alt . '"', $tag, 1);
            },
            $normalized_content
        );

        if (!is_string($updated_content) || $updated_count === 0) {
            return [
                'changed' => false,
                'reason' => 'images_alt_generation_failed',
                'content' => $normalized_content,
                'updated_count' => 0,
                'missing_before' => $missing_before,
                'missing_after' => $missing_before,
            ];
        }

        $missing_after = 0;
        foreach ($this->extract_image_tags($updated_content) as $tag) {
            if ($this->image_tag_alt_value($tag) === '') {
                $missing_after++;
            }
        }

        return [
            'changed' => true,
            'reason' => 'images_alt_updated',
            'content' => $updated_content,
            'updated_count' => $updated_count,
            'missing_before' => $missing_before,
            'missing_after' => $missing_after,
        ];
    }

    private function image_tag_has_dimensions(string $tag): bool
    {
        $has_width = preg_match('/\bwidth\s*=\s*["\']?\d/i', $tag) === 1;
        $has_height = preg_match('/\bheight\s*=\s*["\']?\d/i', $tag) === 1;
        return $has_width && $has_height;
    }

    private function resolve_image_dimensions_from_src(string $src): ?array
    {
        if ($src === '' || !function_exists('attachment_url_to_postid')) {
            return null;
        }
        $attachment_id = attachment_url_to_postid($src);
        if ($attachment_id <= 0) {
            return null;
        }
        $metadata = wp_get_attachment_metadata($attachment_id);
        if (
            is_array($metadata)
            && isset($metadata['width'], $metadata['height'])
            && (int) $metadata['width'] > 0
            && (int) $metadata['height'] > 0
        ) {
            return ['width' => (int) $metadata['width'], 'height' => (int) $metadata['height']];
        }
        return null;
    }

    private function build_content_with_image_dimensions(string $content, bool $force_regenerate = false): array
    {
        $image_tags = $this->extract_image_tags($content);
        if (empty($image_tags)) {
            return [
                'changed' => false,
                'reason' => 'no_images_in_content',
                'content' => $content,
                'updated_count' => 0,
                'missing_before' => 0,
                'missing_after' => 0,
            ];
        }

        $missing_before = 0;
        foreach ($image_tags as $tag) {
            if (!$this->image_tag_has_dimensions($tag)) {
                $missing_before++;
            }
        }

        if ($missing_before === 0 && !$force_regenerate) {
            return [
                'changed' => false,
                'reason' => 'images_dimensions_already_set',
                'content' => $content,
                'updated_count' => 0,
                'missing_before' => 0,
                'missing_after' => 0,
            ];
        }

        $updated_count = 0;
        $updated_content = preg_replace_callback(
            '/<img\b[^>]*>/i',
            function (array $matches) use (&$updated_count, $force_regenerate): string {
                $tag = $matches[0];
                if ($this->image_tag_has_dimensions($tag) && !$force_regenerate) {
                    return $tag;
                }

                if (
                    preg_match('/\bsrc\s*=\s*"([^"]*)"/i', $tag, $src_matches) !== 1
                    && preg_match("/\bsrc\s*=\s*'([^']*)'/i", $tag, $src_matches) !== 1
                ) {
                    return $tag;
                }

                $dimensions = $this->resolve_image_dimensions_from_src((string) $src_matches[1]);
                if ($dimensions === null) {
                    return $tag;
                }

                $new_tag = (string) preg_replace('/\bwidth\s*=\s*(["\']).*?\1/i', '', $tag);
                $new_tag = (string) preg_replace('/\bheight\s*=\s*(["\']).*?\1/i', '', $new_tag);
                $new_tag = (string) preg_replace(
                    '/<img\b/i',
                    '<img width="' . (int) $dimensions['width'] . '" height="' . (int) $dimensions['height'] . '"',
                    $new_tag,
                    1
                );

                $updated_count++;
                return $new_tag;
            },
            $content
        );

        if (!is_string($updated_content) || $updated_count === 0) {
            return [
                'changed' => false,
                'reason' => 'images_dimensions_generation_failed',
                'content' => $content,
                'updated_count' => 0,
                'missing_before' => $missing_before,
                'missing_after' => $missing_before,
            ];
        }

        $missing_after = 0;
        foreach ($this->extract_image_tags($updated_content) as $tag) {
            if (!$this->image_tag_has_dimensions($tag)) {
                $missing_after++;
            }
        }

        return [
            'changed' => true,
            'reason' => 'images_dimensions_added',
            'content' => $updated_content,
            'updated_count' => $updated_count,
            'missing_before' => $missing_before,
            'missing_after' => $missing_after,
        ];
    }

    private function image_tag_has_lazy_loading(string $tag): bool
    {
        return preg_match('/\bloading\s*=\s*(["\'])lazy\1/i', $tag) === 1;
    }

    private function build_content_with_lazy_loading(string $content, bool $force_regenerate = false): array
    {
        // The first image is assumed to be a potential largest-contentful-paint
        // (LCP) candidate - lazy-loading it can hurt page load performance, so
        // it's exempt, matching the backend's detection logic exactly.
        $image_tags = $this->extract_image_tags($content);
        $below_first_tags = array_slice($image_tags, 1);
        if (empty($below_first_tags)) {
            return [
                'changed' => false,
                'reason' => 'no_images_below_first_in_content',
                'content' => $content,
                'updated_count' => 0,
                'missing_before' => 0,
                'missing_after' => 0,
            ];
        }

        $missing_before = 0;
        foreach ($below_first_tags as $tag) {
            if (!$this->image_tag_has_lazy_loading($tag)) {
                $missing_before++;
            }
        }

        if ($missing_before === 0 && !$force_regenerate) {
            return [
                'changed' => false,
                'reason' => 'images_already_lazy_loaded',
                'content' => $content,
                'updated_count' => 0,
                'missing_before' => 0,
                'missing_after' => 0,
            ];
        }

        $image_index = -1;
        $updated_count = 0;
        $updated_content = preg_replace_callback(
            '/<img\b[^>]*>/i',
            function (array $matches) use (&$image_index, &$updated_count, $force_regenerate): string {
                $image_index++;
                $tag = $matches[0];
                if ($image_index === 0) {
                    return $tag;
                }
                if ($this->image_tag_has_lazy_loading($tag) && !$force_regenerate) {
                    return $tag;
                }

                $updated_count++;
                if (preg_match('/\bloading\s*=\s*(["\']).*?\1/i', $tag) === 1) {
                    return (string) preg_replace('/\bloading\s*=\s*(["\']).*?\1/i', 'loading="lazy"', $tag, 1);
                }
                return (string) preg_replace('/<img\b/i', '<img loading="lazy"', $tag, 1);
            },
            $content
        );

        if (!is_string($updated_content) || $updated_count === 0) {
            return [
                'changed' => false,
                'reason' => 'lazy_loading_generation_failed',
                'content' => $content,
                'updated_count' => 0,
                'missing_before' => $missing_before,
                'missing_after' => $missing_before,
            ];
        }

        $missing_after = 0;
        foreach (array_slice($this->extract_image_tags($updated_content), 1) as $tag) {
            if (!$this->image_tag_has_lazy_loading($tag)) {
                $missing_after++;
            }
        }

        return [
            'changed' => true,
            'reason' => 'lazy_loading_added',
            'content' => $updated_content,
            'updated_count' => $updated_count,
            'missing_before' => $missing_before,
            'missing_after' => $missing_after,
        ];
    }

    private function count_h2_h3_headings(string $content): int
    {
        return preg_match_all('/<h2\b/i', $content) + preg_match_all('/<h3\b/i', $content);
    }

    private function split_content_into_paragraph_blocks(string $content): array
    {
        $parts = preg_split('/(<\/p>)/i', $content, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (!is_array($parts)) {
            return $content === '' ? [] : [$content];
        }

        $blocks = [];
        $buffer = '';
        foreach ($parts as $part) {
            $buffer .= $part;
            if (strtolower($part) === '</p>') {
                $blocks[] = $buffer;
                $buffer = '';
            }
        }
        if (trim($buffer) !== '') {
            $blocks[] = $buffer;
        }

        return $blocks;
    }

    private function derive_heading_text_from_block(string $block_html, string $fallback_phrase): string
    {
        $text = wp_strip_all_tags($block_html, true);
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
        if ($text === '') {
            return $this->trim_title_to_max_length($fallback_phrase, 60);
        }

        $words = preg_split('/\s+/', $text);
        if (!is_array($words) || empty($words)) {
            return $this->trim_title_to_max_length($fallback_phrase, 60);
        }

        $seed = trim(implode(' ', array_slice($words, 0, 6)));
        $seed = rtrim($seed, " ,.;:!?\t\n\r\0\x0B");
        if ($seed === '') {
            return $this->trim_title_to_max_length($fallback_phrase, 60);
        }

        return $this->trim_title_to_max_length($seed, 60);
    }

    private function build_heading_texts_via_ai(WP_Post $post, string $content_key, string $site_name, int $needed): array
    {
        if ($content_key === '' || $needed <= 0) {
            return [];
        }

        $result = $this->service_client->request_ai_content_draft(
            $content_key,
            'heading_outline',
            [
                'title' => (string) $post->post_title,
                'existing_content_text' => mb_substr(wp_strip_all_tags((string) $post->post_content), 0, 4000),
                'site_name' => $site_name,
                'post_type' => (string) $post->post_type,
                'heading_count' => $needed,
            ]
        );

        if (!$result['success'] || empty($result['data']['draft_text'])) {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n/', trim((string) $result['data']['draft_text']));
        if (!is_array($lines)) {
            return [];
        }

        $headings = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            // Strip numbering/bullet artifacts the model might still include
            // despite the "no numbering" instruction (e.g. "1. ", "- ", "* ").
            $line = preg_replace('/^[\s\-\*\d\.\)]+/', '', $line);
            $line = trim((string) $line, " \t\n\r\0\x0B\"'");
            if (!$this->is_usable_ai_heading($line)) {
                continue;
            }
            $headings[] = $this->trim_title_to_max_length($line, 60);
            if (count($headings) >= $needed) {
                break;
            }
        }

        return $headings;
    }

    /**
     * Rejects lines that are the model talking rather than a heading (on very thin pages
     * it sometimes explains instead of answering), so they are never written into a page.
     */
    private function is_usable_ai_heading(string $line): bool
    {
        if ($line === '' || $this->string_length($line) > 70 || substr($line, -1) === ':') {
            return false;
        }
        if (preg_match('/["“”]/u', $line) === 1) {
            return false;
        }
        return preg_match(
            '/^(i\b|i[\'’]|here\b|sure\b|okay\b|ok\b|based on\b|let me\b|note\b|as an\b|unfortunately\b|the (current|existing|provided|given) (content|page|text)\b|this (content|page|text) (is|has|does)\b)/iu',
            $line
        ) !== 1;
    }

    private function build_content_with_heading_outline(
        string $content,
        string $title,
        WP_Post $post,
        string $content_key,
        bool $force_regenerate = false
    ): array {
        $normalized_content = (string) $content;
        $existing_heading_count = $this->count_h2_h3_headings($normalized_content);

        if ($existing_heading_count >= 2 && !$force_regenerate) {
            return [
                'changed' => false,
                'reason' => 'heading_structure_already_present',
                'content' => $normalized_content,
                'headings_added' => 0,
            ];
        }

        $needed = max(1, 2 - $existing_heading_count);
        $fallback_phrase = $this->clean_title_phrase($title);
        if ($fallback_phrase === '') {
            $fallback_phrase = __('Overview', 'icap-seo');
        }

        $blocks = $this->split_content_into_paragraph_blocks($normalized_content);
        $paragraph_indexes = [];
        foreach ($blocks as $index => $block) {
            if (preg_match('/^\s*<p\b/i', $block) === 1) {
                $paragraph_indexes[] = $index;
            }
        }

        // Never break before the opening paragraph; space remaining insertions
        // evenly across the rest so we don't wreck the page's existing flow.
        $insert_before = [];
        if (count($paragraph_indexes) >= 2) {
            $eligible = array_slice($paragraph_indexes, 1);
            $count_eligible = count($eligible);
            $slots = min($needed, $count_eligible);
            for ($i = 1; $i <= $slots; $i++) {
                $position = (int) floor(($i * $count_eligible) / ($slots + 1));
                $position = max(0, min($count_eligible - 1, $position));
                $insert_before[$eligible[$position]] = true;
            }
        }

        $site_name = trim((string) get_bloginfo('name'));

        if (empty($insert_before)) {
            // Too short to have sections: headings stacked above a paragraph or two read
            // as filler, not structure. Leave it until the page has more content.
            return [
                'changed' => false,
                'reason' => 'content_too_short_for_headings',
                'content' => $normalized_content,
                'headings_added' => 0,
            ];
        }

        $ai_headings = $this->build_heading_texts_via_ai($post, $content_key, $site_name, count($insert_before));

        $headings_added = 0;
        $updated_blocks = [];
        foreach ($blocks as $index => $block) {
            if (isset($insert_before[$index])) {
                $heading_text = !empty($ai_headings)
                    ? array_shift($ai_headings)
                    : $this->derive_heading_text_from_block($block, $fallback_phrase);
                $updated_blocks[] = '<h2>' . esc_html($heading_text) . "</h2>\n";
                $headings_added++;
            }
            $updated_blocks[] = $block;
        }

        return [
            'changed' => true,
            'reason' => 'heading_structure_improved',
            'content' => implode('', $updated_blocks),
            'headings_added' => $headings_added,
        ];
    }

    private function extract_anchor_hrefs(string $content): array
    {
        $hrefs = [];
        if (preg_match_all('/<a\b[^>]*\bhref\s*=\s*"([^"]*)"/i', $content, $matches_double) > 0) {
            $hrefs = array_merge($hrefs, $matches_double[1]);
        }
        if (preg_match_all("/<a\\b[^>]*\\bhref\\s*=\\s*'([^']*)'/i", $content, $matches_single) > 0) {
            $hrefs = array_merge($hrefs, $matches_single[1]);
        }

        $normalized = [];
        foreach ($hrefs as $href) {
            $href = trim((string) $href);
            if (
                $href === ''
                || strpos($href, '#') === 0
                || stripos($href, 'javascript:') === 0
                || stripos($href, 'mailto:') === 0
                || stripos($href, 'tel:') === 0
            ) {
                continue;
            }
            $normalized[] = $href;
        }

        return $normalized;
    }

    private function is_internal_href(string $href, string $site_host): bool
    {
        if ($href === '') {
            return false;
        }
        if ($href[0] === '/') {
            return true;
        }
        $href_host = wp_parse_url($href, PHP_URL_HOST);
        if (!is_string($href_host) || $href_host === '') {
            return true;
        }

        return $site_host !== '' && strcasecmp($href_host, $site_host) === 0;
    }

    private function count_internal_links_in_content(string $content): int
    {
        $site_host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
        $count = 0;
        foreach ($this->extract_anchor_hrefs($content) as $href) {
            if ($this->is_internal_href($href, $site_host)) {
                $count++;
            }
        }

        return $count;
    }

    private function get_internal_link_candidates(int $exclude_post_id, int $limit = 8): array
    {
        // One extra row so the excluded post can be dropped in PHP without an exclusion query parameter.
        $posts = get_posts([
            'post_type' => ['post', 'page'],
            'post_status' => 'publish',
            'posts_per_page' => $limit + 1,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);

        $candidates = [];
        foreach ($posts as $candidate_post) {
            if ($candidate_post->ID === $exclude_post_id) {
                continue;
            }
            if (count($candidates) >= $limit) {
                break;
            }
            $title = sanitize_text_field(get_the_title($candidate_post));
            $url = get_permalink($candidate_post);
            if ($title === '' || !is_string($url) || $url === '') {
                continue;
            }
            $candidates[] = ['title' => $title, 'url' => $url];
        }

        return $candidates;
    }

    /**
     * Fix for no_inbound_internal_links: add a "Related:" line linking to this page at the
     * end of the most related published pages. Each page's content from before the edit is
     * saved as a revision to restore from. Pages with nothing in common with this
     * one aren't used, so a link never lands somewhere unrelated.
     *
     * @return array{status: string, reason: string, linked_from: int[]}
     */
    private function add_inbound_links_to_post(int $target_id): array
    {
        $target = get_post($target_id);
        if (!$target instanceof WP_Post || $target->post_status !== 'publish' || !current_user_can('edit_post', $target_id)) {
            return ['status' => 'failed', 'reason' => 'post_not_found', 'linked_from' => []];
        }
        $target_url = get_permalink($target);
        if (!is_string($target_url) || $target_url === '') {
            return ['status' => 'failed', 'reason' => 'post_not_found', 'linked_from' => []];
        }

        $link = '<a href="' . esc_url($target_url) . '">' . esc_html(wp_strip_all_tags(get_the_title($target))) . '</a>';
        /* translators: %s: comma/and-joined list of linked page titles */
        $paragraph = '<p>' . sprintf(__('Related: %s.', 'icap-seo'), $link) . '</p>';

        $linked_from = [];
        foreach ($this->get_inbound_link_sources($target, self::INBOUND_LINK_SOURCES) as $source) {
            if (!current_user_can('edit_post', $source->ID)) {
                continue;
            }
            $source_content = rtrim((string) $source->post_content);
            $block = has_blocks($source_content) ? "<!-- wp:paragraph -->\n" . $paragraph . "\n<!-- /wp:paragraph -->" : $paragraph;
            // The update saves a revision of the new content only, so save the current one
            // first; that's the version to restore. Skipped when it's already the latest revision.
            wp_save_post_revision($source->ID);
            $updated = wp_update_post([
                'ID' => $source->ID,
                'post_content' => wp_slash($source_content === '' ? $block : $source_content . "\n\n" . $block),
            ], true);
            if (!is_wp_error($updated) && $updated > 0) {
                $linked_from[] = $source->ID;
            }
        }

        if (empty($linked_from)) {
            return ['status' => 'no_op', 'reason' => 'no_related_pages_found', 'linked_from' => []];
        }
        $this->mark_issue_codes_applied($target_id, ['no_inbound_internal_links']);

        return ['status' => 'applied', 'reason' => 'inbound_links_added', 'linked_from' => $linked_from];
    }

    /**
     * The published pages most related to $target, best first: shared categories and
     * tags, a parent or sibling page, and the target's title words appearing in their
     * title or text. The home page, the blog page, and password-protected pages are left
     * out, as are pages that already link to the target.
     *
     * @return WP_Post[]
     */
    private function get_inbound_link_sources(WP_Post $target, int $limit): array
    {
        $excluded_ids = [$target->ID, (int) get_option('page_on_front'), (int) get_option('page_for_posts')];
        $default_category = (int) get_option('default_category');
        $term_ids = static function (int $post_id) use ($default_category): array {
            $ids = [];
            foreach (['category', 'post_tag'] as $taxonomy) {
                $terms = get_the_terms($post_id, $taxonomy);
                foreach (is_array($terms) ? $terms : [] as $term) {
                    // Every post starts in the default category, so sharing it says nothing.
                    if ((int) $term->term_id !== $default_category) {
                        $ids[] = (int) $term->term_id;
                    }
                }
            }

            return $ids;
        };
        $target_terms = $term_ids($target->ID);
        $stop_words = ['about', 'after', 'also', 'and', 'best', 'from', 'have', 'here', 'home', 'into', 'more', 'only', 'page', 'that', 'their', 'them', 'they', 'this', 'what', 'when', 'where', 'which', 'with', 'your'];
        $target_words = array_values(array_diff(array_unique(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(wp_strip_all_tags(get_the_title($target)))) ?: [],
            static fn(string $word): bool => mb_strlen($word) >= 4
        )), $stop_words));
        $target_path = untrailingslashit((string) wp_parse_url((string) get_permalink($target), PHP_URL_PATH));

        $candidates = get_posts([
            'post_type' => ['post', 'page'],
            'post_status' => 'publish',
            'has_password' => false,
            'posts_per_page' => 200,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);

        $scored = [];
        foreach ($candidates as $order => $candidate) {
            if (in_array($candidate->ID, $excluded_ids, true)) {
                continue;
            }
            $content = (string) $candidate->post_content;
            if ($target_path !== '' && stripos($content, $target_path) !== false) {
                continue;
            }

            $score = 3 * count(array_intersect($target_terms, $term_ids($candidate->ID)));
            if ($target->post_type === 'page' && $candidate->post_type === 'page'
                && ($candidate->post_parent === $target->ID
                    || $target->post_parent === $candidate->ID
                    || ($target->post_parent > 0 && $candidate->post_parent === $target->post_parent))) {
                $score += 2;
            }
            $candidate_title = mb_strtolower(wp_strip_all_tags(get_the_title($candidate)));
            $candidate_text = mb_strtolower(mb_substr(wp_strip_all_tags($content), 0, 5000));
            foreach ($target_words as $word) {
                $pattern = '/\b' . preg_quote($word, '/') . '\b/u';
                if (preg_match($pattern, $candidate_title) === 1) {
                    $score += 2;
                } elseif (preg_match($pattern, $candidate_text) === 1) {
                    $score += 1;
                }
            }
            if ($score > 0) {
                $scored[] = ['score' => $score, 'order' => $order, 'post' => $candidate];
            }
        }

        // Highest score first; ties go to the most recently updated page.
        usort($scored, static fn(array $left, array $right): int => [$right['score'], $left['order']] <=> [$left['score'], $right['order']]);

        return array_column(array_slice($scored, 0, $limit), 'post');
    }

    private function join_link_list_with_and(array $parts): string
    {
        $count = count($parts);
        if ($count === 0) {
            return '';
        }
        if ($count === 1) {
            return $parts[0];
        }
        if ($count === 2) {
            return $parts[0] . ' ' . __('and', 'icap-seo') . ' ' . $parts[1];
        }
        $last = array_pop($parts);

        return implode(', ', $parts) . ', ' . __('and', 'icap-seo') . ' ' . $last;
    }

    private function build_internal_links_via_ai(WP_Post $post, string $content_key, string $site_name, array $candidates): ?array
    {
        if ($content_key === '' || empty($candidates)) {
            return null;
        }

        $candidate_titles = array_map(static function (array $candidate): string {
            return (string) $candidate['title'];
        }, $candidates);

        $result = $this->service_client->request_ai_content_draft(
            $content_key,
            'internal_links',
            [
                'title' => (string) $post->post_title,
                'existing_content_text' => mb_substr(wp_strip_all_tags((string) $post->post_content), 0, 4000),
                'site_name' => $site_name,
                'post_type' => (string) $post->post_type,
                'link_candidates' => $candidate_titles,
            ]
        );

        if (!$result['success'] || empty($result['data']['draft_text'])) {
            return null;
        }

        return $this->parse_internal_links_draft((string) $result['data']['draft_text'], count($candidates));
    }

    /**
     * Parses and validates the model's two-line response, rejecting anything that
     * doesn't cleanly resolve to a subset of the known candidate indexes. The model
     * is never given a real URL, so the only way a bad/hallucinated link could reach
     * the page is via a malformed or out-of-range index here - this is the one place
     * that has to catch that before `{{N}}` is ever substituted into real HTML.
     */
    private function parse_internal_links_draft(string $draft_text, int $candidate_count): ?array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($draft_text));
        if (!is_array($lines)) {
            return null;
        }

        $selected_indexes = null;
        $sentence = null;
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($selected_indexes === null && stripos($line, 'SELECTED:') === 0) {
                $raw = trim(substr($line, strlen('SELECTED:')));
                $parts = array_filter(array_map('trim', explode(',', $raw)), static fn(string $part): bool => $part !== '');
                $selected_indexes = array_values(array_unique(array_map('intval', $parts)));
            } elseif ($sentence === null && stripos($line, 'SENTENCE:') === 0) {
                $sentence = trim(substr($line, strlen('SENTENCE:')));
            }
        }

        if ($selected_indexes === null || $sentence === null || $sentence === '') {
            return null;
        }
        if (count($selected_indexes) < 1 || count($selected_indexes) > 3) {
            return null;
        }
        foreach ($selected_indexes as $index) {
            if ($index < 1 || $index > $candidate_count) {
                return null;
            }
        }

        // No HTML/markdown, and no literal URL/domain the model wasn't given.
        if ($sentence !== wp_strip_all_tags($sentence)) {
            return null;
        }
        if (preg_match('#https?://|www\.#i', $sentence) === 1) {
            return null;
        }
        if (mb_strlen($sentence) > 300) {
            return null;
        }

        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $sentence, $placeholder_matches);
        $placeholder_indexes = array_values(array_unique(array_map('intval', $placeholder_matches[1])));
        if (empty($placeholder_indexes)) {
            return null;
        }
        sort($placeholder_indexes);
        $sorted_selected = $selected_indexes;
        sort($sorted_selected);
        if ($placeholder_indexes !== $sorted_selected) {
            return null;
        }

        return [
            'sentence_template' => $sentence,
            'selected_indexes' => $selected_indexes,
        ];
    }

    private function build_content_with_internal_links(
        string $content,
        WP_Post $post,
        string $content_key,
        bool $force_regenerate = false
    ): array {
        $normalized_content = (string) $content;
        $existing_internal_count = $this->count_internal_links_in_content($normalized_content);

        if ($existing_internal_count >= 2 && !$force_regenerate) {
            return [
                'changed' => false,
                'reason' => 'internal_linking_already_sufficient',
                'content' => $normalized_content,
                'links_added' => 0,
            ];
        }

        $existing_urls = [];
        foreach ($this->extract_anchor_hrefs($normalized_content) as $href) {
            $existing_urls[trailingslashit($href)] = true;
        }

        $candidates = $this->get_internal_link_candidates($post->ID, 8);
        $selected = [];
        foreach ($candidates as $candidate) {
            if (isset($existing_urls[trailingslashit($candidate['url'])])) {
                continue;
            }
            $selected[] = $candidate;
        }

        if (empty($selected)) {
            return [
                'changed' => false,
                'reason' => 'no_link_candidates_available',
                'content' => $normalized_content,
                'links_added' => 0,
            ];
        }

        $site_name = trim((string) get_bloginfo('name'));
        // Pass the full filtered pool (not just top 3) so the model can choose the
        // most topically relevant candidates instead of the template's recency order.
        $ai_result = $this->build_internal_links_via_ai($post, $content_key, $site_name, $selected);

        if ($ai_result !== null) {
            $block_text = preg_replace_callback(
                '/\{\{\s*(\d+)\s*\}\}/',
                function (array $matches) use ($selected): string {
                    $candidate = $selected[((int) $matches[1]) - 1];

                    return '<a href="' . esc_url($candidate['url']) . '">' . esc_html($candidate['title']) . '</a>';
                },
                $ai_result['sentence_template']
            );

            $block = '<p>' . $block_text . '</p>';
            $trimmed = rtrim($normalized_content);
            $updated = $trimmed === '' ? $block : $trimmed . "\n\n" . $block;

            return [
                'changed' => true,
                'reason' => 'internal_links_added',
                'content' => $updated,
                'links_added' => count($ai_result['selected_indexes']),
            ];
        }

        $template_selected = array_slice($selected, 0, 3);
        $link_html_parts = [];
        foreach ($template_selected as $candidate) {
            $link_html_parts[] = '<a href="' . esc_url($candidate['url']) . '">' . esc_html($candidate['title']) . '</a>';
        }

        $block = '<p>' . sprintf(
            /* translators: %s: comma/and-joined list of linked page titles */
            __('Related: %s.', 'icap-seo'),
            $this->join_link_list_with_and($link_html_parts)
        ) . '</p>';

        $trimmed = rtrim($normalized_content);
        $updated = $trimmed === '' ? $block : $trimmed . "\n\n" . $block;

        return [
            'changed' => true,
            'reason' => 'internal_links_added',
            'content' => $updated,
            'links_added' => count($template_selected),
        ];
    }

    private function count_paragraph_tags(string $content): int
    {
        return preg_match_all('/<p\b/i', $content);
    }

    private function split_text_into_sentences(string $text): array
    {
        $sentences = preg_split('/(?<=[.!?])\s+/', trim($text));
        if (!is_array($sentences)) {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', $sentences),
            static fn($sentence): bool => $sentence !== ''
        ));
    }

    private function paragraph_block_inner_html(string $block): string
    {
        if (preg_match('/^\s*<p\b[^>]*>(.*)<\/p>\s*$/is', $block, $matches) === 1) {
            return $matches[1];
        }

        return $block;
    }

    private function is_plain_text_html(string $html): bool
    {
        return preg_match('/<[a-z][^>]*>/i', $html) !== 1;
    }

    /**
     * The AI's one-line-per-item answer, matched to the items it was sent.
     *
     * Models often put a blank line between items despite being told not to.
     * Treating those as empty slots shifted every later answer onto the wrong
     * item (a paragraph replaced by the rewrite of another), so blank lines are
     * dropped and the answer is only used when it has exactly one line per item.
     * Anything else returns [] rather than guess which line belongs where.
     *
     * @return string[]
     */
    private function ai_lines_for_items(string $draft_text, int $expected_count): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $draft_text);
        if (!is_array($lines) || $expected_count <= 0) {
            return [];
        }

        $items = [];
        foreach ($lines as $line) {
            // List markers the model may add despite "no numbering": "1. ", "2) ", "- ", "* ".
            // The trailing space is required, so text that starts with a number stays whole.
            $line = preg_replace('/^\s*(?:\d+[.)]|[-*\x{2022}])\s+/u', '', trim((string) $line));
            $line = trim((string) $line, " \t\n\r\0\x0B\"'");
            if ($line !== '') {
                $items[] = $line;
            }
        }

        return count($items) === $expected_count ? $items : [];
    }

    /**
     * Whether a rewrite is recognisably the same paragraph: the share of the
     * original's words (4+ letters) it still uses. A last check against a rewrite
     * landing on the wrong paragraph, since the length check can't see that.
     */
    private function rewrite_matches_original(string $original, string $rewrite, float $min_shared): bool
    {
        $words = static function (string $text): array {
            preg_match_all('/[a-z]{4,}/', strtolower($text), $matches);
            return array_unique($matches[0]);
        };
        $original_words = $words($original);
        if (count($original_words) < 4) {
            return true;
        }
        $shared = count(array_intersect($original_words, $words($rewrite)));
        return $shared / count($original_words) >= $min_shared;
    }

    private function build_readability_paragraphs_via_ai(string $content_key, array $paragraph_texts): array
    {
        if ($content_key === '' || empty($paragraph_texts)) {
            return [];
        }

        $result = $this->service_client->request_ai_content_draft(
            $content_key,
            'readability_rewrite',
            [
                'paragraphs' => $paragraph_texts,
            ]
        );

        if (!$result['success'] || empty($result['data']['draft_text'])) {
            return [];
        }

        return $this->ai_lines_for_items((string) $result['data']['draft_text'], count($paragraph_texts));
    }

    /**
     * Selects up to READABILITY_MAX_PARAGRAPHS eligible plain-text paragraphs
     * (never touching headings, images, lists, or any paragraph containing links/
     * emphasis - same is_plain_text_html() boundary the paragraph-expansion feature
     * already uses), prioritizing the longest ones since they weigh most heavily on
     * the page's whole-page Flesch reading-ease score. Each AI rewrite is validated
     * before being included in the draft: any HTML/markdown, empty result, or a
     * suspicious length ratio (the model truncating or wildly padding the original)
     * causes that specific paragraph to be silently left out of the draft rather
     * than risk losing real content.
     */
    private function build_readability_rewrite_draft(WP_Post $post, string $content_key): array
    {
        $blocks = $this->split_content_into_paragraph_blocks((string) $post->post_content);

        $eligible = [];
        foreach ($blocks as $block_index => $block) {
            if (preg_match('/^\s*<p\b/i', $block) !== 1) {
                continue;
            }
            $inner_html = $this->paragraph_block_inner_html($block);
            if (!$this->is_plain_text_html($inner_html)) {
                continue;
            }
            $text = trim(wp_strip_all_tags($inner_html));
            if ($text === '') {
                continue;
            }
            $eligible[$block_index] = $text;
        }

        if (empty($eligible)) {
            return ['paragraphs' => []];
        }

        $ranked = $eligible;
        uasort($ranked, fn(string $a, string $b): int => $this->count_words_in_html($b) <=> $this->count_words_in_html($a));
        $selected_indexes = array_slice(array_keys($ranked), 0, self::READABILITY_MAX_PARAGRAPHS);

        $selected_texts = [];
        foreach ($selected_indexes as $block_index) {
            $selected_texts[] = $eligible[$block_index];
        }

        $rewrites = $this->build_readability_paragraphs_via_ai($content_key, $selected_texts);
        if (empty($rewrites)) {
            return ['paragraphs' => []];
        }

        $draft_paragraphs = [];
        foreach ($selected_indexes as $position => $block_index) {
            $original_text = $selected_texts[$position];
            $rewritten_text = $rewrites[$position] ?? '';

            if ($rewritten_text === '' || $rewritten_text !== wp_strip_all_tags($rewritten_text)) {
                continue;
            }
            $original_word_count = $this->count_words_in_html($original_text);
            if ($original_word_count > 0) {
                $ratio = $this->count_words_in_html($rewritten_text) / $original_word_count;
                if ($ratio < 0.4 || $ratio > 2.5) {
                    continue;
                }
            }
            if (strcasecmp($original_text, $rewritten_text) === 0 || !$this->rewrite_matches_original($original_text, $rewritten_text, 0.3)) {
                continue;
            }

            $draft_paragraphs[] = [
                'block_index' => $block_index,
                'original_text' => $original_text,
                'rewritten_text' => $rewritten_text,
            ];
        }

        return ['paragraphs' => $draft_paragraphs];
    }

    private function get_readability_draft_for_post(int $post_id): array
    {
        $raw = get_post_meta($post_id, self::READABILITY_DRAFT_META_KEY, true);
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function build_spelling_grammar_paragraphs_via_ai(string $content_key, array $paragraph_texts): array
    {
        if ($content_key === '' || empty($paragraph_texts)) {
            return [];
        }

        $result = $this->service_client->request_ai_content_draft(
            $content_key,
            'spelling_grammar',
            [
                'paragraphs' => $paragraph_texts,
            ]
        );

        if (!$result['success'] || empty($result['data']['draft_text'])) {
            return [];
        }

        return $this->ai_lines_for_items((string) $result['data']['draft_text'], count($paragraph_texts));
    }

    /**
     * Unlike readability rewrite (longest-first, since long paragraphs weigh
     * most on the whole-page reading-ease score), spelling/grammar checks
     * paragraphs in natural document order - a typo is equally worth fixing
     * anywhere, and reading order is the more predictable/explainable
     * selection for a customer reviewing the diff. Same is_plain_text_html()
     * eligibility boundary as readability (never touching headings, images,
     * lists, or paragraphs with links/emphasis).
     */
    private function build_spelling_grammar_draft(WP_Post $post, string $content_key): array
    {
        $blocks = $this->split_content_into_paragraph_blocks((string) $post->post_content);

        $eligible = [];
        foreach ($blocks as $block_index => $block) {
            if (preg_match('/^\s*<p\b/i', $block) !== 1) {
                continue;
            }
            $inner_html = $this->paragraph_block_inner_html($block);
            if (!$this->is_plain_text_html($inner_html)) {
                continue;
            }
            $text = trim(wp_strip_all_tags($inner_html));
            if ($text === '') {
                continue;
            }
            $eligible[$block_index] = $text;
            if (count($eligible) >= self::SPELLING_GRAMMAR_MAX_PARAGRAPHS) {
                break;
            }
        }

        if (empty($eligible)) {
            return ['paragraphs' => []];
        }

        $selected_indexes = array_keys($eligible);
        $selected_texts = array_values($eligible);

        $corrections = $this->build_spelling_grammar_paragraphs_via_ai($content_key, $selected_texts);
        if (empty($corrections)) {
            return ['paragraphs' => []];
        }

        $draft_paragraphs = [];
        foreach ($selected_indexes as $position => $block_index) {
            $original_text = $selected_texts[$position];
            $corrected_text = $corrections[$position] ?? '';

            if ($corrected_text === '' || $corrected_text !== wp_strip_all_tags($corrected_text)) {
                continue;
            }
            $original_word_count = $this->count_words_in_html($original_text);
            if ($original_word_count > 0) {
                // Tighter bounds than readability's 0.4-2.5 - a genuine spelling/
                // grammar fix rarely changes word count meaningfully; a big swing
                // means the model rephrased instead of just correcting, which this
                // generator's prompt explicitly forbids.
                $ratio = $this->count_words_in_html($corrected_text) / $original_word_count;
                if ($ratio < 0.8 || $ratio > 1.2) {
                    continue;
                }
            }
            // Case-SENSITIVE identity check, unlike readability's case-insensitive
            // one - a capitalization fix is a real grammar correction here, not a
            // no-op to discard.
            if ($original_text === $corrected_text || !$this->rewrite_matches_original($original_text, $corrected_text, 0.7)) {
                continue;
            }

            $draft_paragraphs[] = [
                'block_index' => $block_index,
                'original_text' => $original_text,
                'corrected_text' => $corrected_text,
            ];
        }

        return ['paragraphs' => $draft_paragraphs];
    }

    private function get_spelling_grammar_draft_for_post(int $post_id): array
    {
        $raw = get_post_meta($post_id, self::SPELLING_GRAMMAR_DRAFT_META_KEY, true);
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function build_content_with_expanded_paragraphs(string $content, bool $force_regenerate = false): array
    {
        $normalized_content = (string) $content;
        $existing_count = $this->count_paragraph_tags($normalized_content);

        if ($existing_count >= 3 && !$force_regenerate) {
            return [
                'changed' => false,
                'reason' => 'paragraph_structure_already_sufficient',
                'content' => $normalized_content,
                'paragraphs_added' => 0,
            ];
        }

        $blocks = $this->split_content_into_paragraph_blocks($normalized_content);
        $has_paragraph_blocks = false;
        foreach ($blocks as $block) {
            if (preg_match('/^\s*<p\b/i', $block) === 1) {
                $has_paragraph_blocks = true;
                break;
            }
        }

        if (!$has_paragraph_blocks) {
            // No <p> tags at all. Only safe to restructure if the content has no other
            // HTML markup either — otherwise stripping tags to re-wrap risks destroying
            // existing formatting (links, emphasis, etc.).
            if (!$this->is_plain_text_html($normalized_content)) {
                return [
                    'changed' => false,
                    'reason' => 'insufficient_plain_content_for_paragraph_split',
                    'content' => $normalized_content,
                    'paragraphs_added' => 0,
                ];
            }

            $visible_text = trim((string) preg_replace('/\s+/', ' ', $normalized_content));
            $sentences = $this->split_text_into_sentences($visible_text);
            if (count($sentences) < 3) {
                return [
                    'changed' => false,
                    'reason' => 'insufficient_plain_content_for_paragraph_split',
                    'content' => $normalized_content,
                    'paragraphs_added' => 0,
                ];
            }

            $groups = [$sentences];
            $safety_counter = 0;
            while (count($groups) < 3 && $safety_counter < 10) {
                $safety_counter++;
                $longest_group_index = null;
                $longest_group_size = 0;
                foreach ($groups as $index => $group) {
                    if (count($group) > $longest_group_size && count($group) >= 2) {
                        $longest_group_size = count($group);
                        $longest_group_index = $index;
                    }
                }
                if ($longest_group_index === null) {
                    break;
                }
                $group = $groups[$longest_group_index];
                $midpoint = (int) ceil(count($group) / 2);
                $first_half = array_slice($group, 0, $midpoint);
                $second_half = array_slice($group, $midpoint);
                if (empty($first_half) || empty($second_half)) {
                    break;
                }
                array_splice($groups, $longest_group_index, 1, [$first_half, $second_half]);
            }

            if (count($groups) < 3) {
                return [
                    'changed' => false,
                    'reason' => 'insufficient_plain_content_for_paragraph_split',
                    'content' => $normalized_content,
                    'paragraphs_added' => 0,
                ];
            }

            $new_blocks = [];
            foreach ($groups as $group) {
                $new_blocks[] = '<p>' . esc_html(implode(' ', $group)) . '</p>';
            }

            return [
                'changed' => true,
                'reason' => 'paragraph_structure_wrapped',
                'content' => implode("\n", $new_blocks),
                'paragraphs_added' => max(0, count($new_blocks) - 1),
            ];
        }

        // Has some <p> blocks but too few. Split the longest plain-text (no nested
        // markup) paragraph at a sentence boundary; skip any paragraph containing
        // links/emphasis/etc. so we never lose existing formatting.
        $needed = 3 - $existing_count;
        $updated_blocks = $blocks;
        $paragraphs_added = 0;
        $safety_counter = 0;

        while ($paragraphs_added < $needed && $safety_counter < 10) {
            $safety_counter++;
            $longest_index = null;
            $longest_sentence_count = 0;

            foreach ($updated_blocks as $index => $block) {
                if (preg_match('/^\s*<p\b/i', $block) !== 1) {
                    continue;
                }
                $inner_html = $this->paragraph_block_inner_html($block);
                if (!$this->is_plain_text_html($inner_html)) {
                    continue;
                }
                $text = trim(wp_strip_all_tags($inner_html, true));
                $sentence_count = count($this->split_text_into_sentences($text));
                if ($sentence_count > $longest_sentence_count && $sentence_count >= 2) {
                    $longest_sentence_count = $sentence_count;
                    $longest_index = $index;
                }
            }

            if ($longest_index === null) {
                break;
            }

            $text = trim(wp_strip_all_tags($this->paragraph_block_inner_html($updated_blocks[$longest_index]), true));
            $sentences = $this->split_text_into_sentences($text);
            $midpoint = (int) ceil(count($sentences) / 2);
            $first_half = array_slice($sentences, 0, $midpoint);
            $second_half = array_slice($sentences, $midpoint);
            if (empty($first_half) || empty($second_half)) {
                break;
            }

            $split_blocks = [
                '<p>' . esc_html(implode(' ', $first_half)) . '</p>',
                '<p>' . esc_html(implode(' ', $second_half)) . '</p>',
            ];
            array_splice($updated_blocks, $longest_index, 1, $split_blocks);
            $paragraphs_added++;
        }

        if ($paragraphs_added === 0) {
            return [
                'changed' => false,
                'reason' => 'insufficient_plain_content_for_paragraph_split',
                'content' => $normalized_content,
                'paragraphs_added' => 0,
            ];
        }

        return [
            'changed' => true,
            'reason' => 'paragraph_structure_expanded',
            'content' => implode('', $updated_blocks),
            'paragraphs_added' => $paragraphs_added,
        ];
    }

    private function get_current_canonical_url_for_post(WP_Post $post): string
    {
        $stored = get_post_meta((int) $post->ID, self::CANONICAL_URL_META_KEY, true);
        if (is_string($stored) && trim($stored) !== '') {
            return esc_url_raw(trim($stored));
        }
        return '';
    }

    private function build_canonical_url_for_post(WP_Post $post): string
    {
        $permalink = get_permalink($post);
        if (!is_string($permalink) || trim($permalink) === '') {
            return '';
        }
        return esc_url_raw(trim($permalink));
    }

    private function count_words_in_html(string $html): int
    {
        $text = wp_strip_all_tags($html, true);
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
        if ($text === '') {
            return 0;
        }
        $words = preg_split('/\s+/', $text);
        return is_array($words) ? count($words) : 0;
    }

    private function get_content_depth_draft_for_post(int $post_id): array
    {
        $html = get_post_meta($post_id, self::CONTENT_DEPTH_DRAFT_META_KEY, true);
        $word_count = get_post_meta($post_id, self::CONTENT_DEPTH_DRAFT_WORD_COUNT_META_KEY, true);

        return [
            'html' => is_string($html) ? $html : '',
            'word_count' => is_numeric($word_count) ? (int) $word_count : 0,
        ];
    }

    private function build_content_depth_filler_templates(string $title_phrase, string $site_name, string $post_type): array
    {
        $brand = $site_name !== '' ? $site_name : __('this site', 'icap-seo');
        $kind = $post_type === 'post' ? __('article', 'icap-seo') : __('page', 'icap-seo');

        return [
            sprintf(
                /* translators: %1$s: "article" or "page", %2$s: the page/post title, %3$s: the site name */
                __('This %1$s covers %2$s in more depth, walking through the details visitors most often look for before deciding what to do next. %3$s puts an emphasis on clear, practical information rather than vague marketing language, so the goal here is to answer real questions plainly.', 'icap-seo'),
                $kind,
                $title_phrase,
                $brand
            ),
            sprintf(
                /* translators: %1$s: the page/post title, %2$s: "article" or "page" */
                __('A closer look at %1$s shows why it matters: the specifics, the context, and the reasons someone would care are all worth spelling out rather than assuming they are obvious. Filling in that context here helps both readers and search engines understand what this %2$s is actually about.', 'icap-seo'),
                $title_phrase,
                $kind
            ),
            sprintf(
                /* translators: %1$s: "article" or "page", %2$s: the site name, %3$s: the page/post title */
                __('Visitors coming to this %1$s from %2$s can expect grounded, relevant detail tailored to %3$s specifically, not generic filler that could apply to any page on the internet. That focus is what makes the difference between a thin page and one that genuinely helps people.', 'icap-seo'),
                $kind,
                $brand,
                $title_phrase
            ),
            sprintf(
                /* translators: %1$s: the page/post title */
                __('Common questions about %1$s tend to circle back to the same handful of practical concerns. Answering those directly, in plain language, does more for both readers and search visibility than any amount of generic marketing copy.', 'icap-seo'),
                $title_phrase
            ),
            sprintf(
                /* translators: %1$s: the page/post title, %2$s: the site name, %3$s: "article" or "page" */
                __('The background behind %1$s is worth spelling out too: how it fits into what %2$s offers overall, and why it earned its own %3$s rather than a passing mention elsewhere on the site.', 'icap-seo'),
                $title_phrase,
                $brand,
                $kind
            ),
            sprintf(
                /* translators: %1$s: the page/post title, %2$s: the site name, %3$s: "article" or "page" */
                __('Concrete detail beats broad claims here - specifics about %1$s that only someone close to %2$s would actually know are what turn a placeholder %3$s into one people find useful.', 'icap-seo'),
                $title_phrase,
                $brand,
                $kind
            ),
            sprintf(
                /* translators: %1$s: the page/post title, %2$s: the site name */
                __('Once %1$s has real detail in place, the natural next step is linking it to related content on %2$s so visitors - and search engines - can trace how it connects to the rest of the site.', 'icap-seo'),
                $title_phrase,
                $brand
            ),
        ];
    }

    private function build_content_depth_disclaimer_paragraph(string $title_phrase, string $site_name): string
    {
        $brand = $site_name !== '' ? $site_name : __('this site', 'icap-seo');

        return sprintf(
            /* translators: %1$s: the page/post title, %2$s: the site name */
            __('This draft paragraph is a starting point, not a finished version — replace it with real detail about %1$s, add specifics only %2$s would know, and remove anything that still reads as generic before publishing.', 'icap-seo'),
            $title_phrase,
            $brand
        );
    }

    private function build_content_depth_draft(WP_Post $post, string $content_key = ''): array
    {
        $current_word_count = $this->count_words_in_html((string) $post->post_content);
        if ($current_word_count >= self::CONTENT_DEPTH_TARGET_WORD_COUNT) {
            return ['html' => '', 'draft_word_count' => 0, 'current_word_count' => $current_word_count];
        }

        $site_name = trim((string) get_bloginfo('name'));

        // AI generation (Phase A, 2026-08-28) is tried first and falls back to the
        // template generator below on any failure - not configured, site isn't premium,
        // network error, empty model response. Keeps content-depth remediation working
        // even before/without the backend AI endpoint being live for a given environment.
        $ai_html = $this->build_content_depth_draft_via_ai($post, $content_key, $site_name);
        if ($ai_html !== null) {
            return [
                'html' => $ai_html,
                'draft_word_count' => $this->count_words_in_html($ai_html),
                'current_word_count' => $current_word_count,
            ];
        }

        $title_phrase = $this->clean_title_phrase((string) $post->post_title);
        if ($title_phrase === '') {
            $title_phrase = __('this page', 'icap-seo');
        }

        // Match the same target the AI path requests (enough new words to reach the
        // 600-word competitive threshold, floored at 150) instead of always emitting a
        // fixed ~150-word block regardless of how thin the starting content is - a page
        // starting from a single sentence would otherwise still land far short of even
        // the 300-word baseline check after "generating" content for it.
        $target_word_count = max(self::CONTENT_DEPTH_TARGET_WORD_COUNT - $current_word_count, 150);
        $filler_templates = $this->build_content_depth_filler_templates($title_phrase, $site_name, (string) $post->post_type);
        $filler_count = count($filler_templates);
        $selected_paragraphs = [];
        $running_word_count = 0;
        $max_iterations = $filler_count * 4;
        for ($i = 0; $i < $max_iterations && $running_word_count < $target_word_count; $i++) {
            $text = $filler_templates[$i % $filler_count];
            $selected_paragraphs[] = $text;
            $running_word_count += $this->count_words_in_html($text);
        }
        $selected_paragraphs[] = $this->build_content_depth_disclaimer_paragraph($title_phrase, $site_name);

        $html_paragraphs = array_map(
            static fn(string $text): string => '<p>' . esc_html($text) . '</p>',
            $selected_paragraphs
        );
        $html = implode("\n", $html_paragraphs);

        return [
            'html' => $html,
            'draft_word_count' => $this->count_words_in_html($html),
            'current_word_count' => $current_word_count,
        ];
    }

    private function build_content_depth_draft_via_ai(WP_Post $post, string $content_key, string $site_name, array $target_queries = []): ?string
    {
        if ($content_key === '') {
            return null;
        }

        $target_word_count = max(
            self::CONTENT_DEPTH_TARGET_WORD_COUNT - $this->count_words_in_html((string) $post->post_content),
            150
        );

        $result = $this->service_client->request_ai_content_draft(
            $content_key,
            'content_depth',
            [
                // The whole page, so the new paragraphs don't repeat what's further down.
                'title' => (string) $post->post_title,
                'existing_content_text' => mb_substr(wp_strip_all_tags((string) $post->post_content), 0, 12000),
                'site_name' => $site_name,
                'post_type' => (string) $post->post_type,
                'target_word_count' => $target_word_count,
                'target_queries' => $target_queries,
            ]
        );

        if (!$result['success'] || empty($result['data']['draft_text'])) {
            return null;
        }

        $paragraphs = preg_split('/\n{2,}/', trim((string) $result['data']['draft_text']));
        if (!is_array($paragraphs)) {
            return null;
        }
        // Drop markdown headings and one-line preambles the model sometimes adds despite
        // being told not to ("# Additional Content for ...", "Here are the new paragraphs:").
        $paragraphs = array_filter(
            $paragraphs,
            static fn(string $text): bool => trim($text) !== ''
                && preg_match('/^\s*#/', $text) !== 1
                && preg_match('/:\s*$/', $text) !== 1
                && preg_match('/^\s*(here (is|are)|sure\b|okay\b|i\b|i[\'’])/iu', $text) !== 1
        );
        if (empty($paragraphs)) {
            return null;
        }

        $html_paragraphs = array_map(
            static fn(string $text): string => '<p>' . esc_html(trim($text)) . '</p>',
            $paragraphs
        );

        return implode("\n", $html_paragraphs);
    }

    private function get_current_jsonld_schema_for_post(WP_Post $post): array
    {
        $type = get_post_meta((int) $post->ID, self::JSONLD_SCHEMA_TYPE_META_KEY, true);
        $json = get_post_meta((int) $post->ID, self::JSONLD_SCHEMA_JSON_META_KEY, true);
        return [
            'type' => is_string($type) ? $type : '',
            'json' => is_string($json) ? $json : '',
        ];
    }

    /**
     * Mechanically detects Q&A pairs already visible on the page: an h2-h4 heading
     * whose text ends in "?", followed by the paragraph text before the next
     * heading. No AI involved - this is unambiguous from the markup alone, and the
     * extracted question/answer text is used verbatim, so there's no fabrication
     * risk. Requires at least 2 pairs to qualify as genuinely FAQ-shaped content.
     */
    private function detect_faq_pairs_in_content(string $content): array
    {
        if (preg_match_all('/<(h[2-4])\b[^>]*>(.*?)<\/\1>|<p\b[^>]*>(.*?)<\/p>/is', $content, $matches, PREG_SET_ORDER) === false) {
            return [];
        }

        $pairs = [];
        $pending_question = '';
        $pending_answer_parts = [];
        foreach ($matches as $match) {
            $is_heading = $match[1] !== '';
            if ($is_heading) {
                if ($pending_question !== '' && !empty($pending_answer_parts)) {
                    $pairs[] = ['question' => $pending_question, 'answer' => trim(implode(' ', $pending_answer_parts))];
                }
                $pending_answer_parts = [];
                $heading_text = trim(wp_strip_all_tags($match[2]));
                $pending_question = (substr($heading_text, -1) === '?') ? $heading_text : '';
            } elseif ($pending_question !== '') {
                $paragraph_text = trim(wp_strip_all_tags($match[3]));
                if ($paragraph_text !== '') {
                    $pending_answer_parts[] = $paragraph_text;
                }
            }
        }
        if ($pending_question !== '' && !empty($pending_answer_parts)) {
            $pairs[] = ['question' => $pending_question, 'answer' => trim(implode(' ', $pending_answer_parts))];
        }

        return count($pairs) >= 2 ? $pairs : [];
    }

    /**
     * Mechanically extracts <li> text (verbatim) from the first <ol> with at least
     * 2 items. A numbered list isn't always sequential how-to steps (it could be a
     * ranked list, examples, etc.), so finding a candidate list here doesn't by
     * itself mean HowTo applies - see classify_howto_steps_via_ai().
     */
    private function detect_howto_candidate_steps_in_content(string $content): array
    {
        if (preg_match('/<ol\b[^>]*>(.*?)<\/ol>/is', $content, $list_match) !== 1) {
            return [];
        }
        if (preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', $list_match[1], $item_matches) === false) {
            return [];
        }

        $steps = [];
        foreach ($item_matches[1] as $item_html) {
            $text = trim(wp_strip_all_tags($item_html));
            if ($text !== '') {
                $steps[] = $text;
            }
        }

        return count($steps) >= 2 ? $steps : [];
    }

    /**
     * The only AI call in the schema-type decision, and its role is strictly
     * classification - it never generates or alters step text, only answers
     * whether the already-real, verbatim-extracted list items are genuinely
     * sequential steps. Defaults to false (no HowTo) on any failure or ambiguity,
     * since a false negative here just misses an opportunity while a false
     * positive would be inaccurate structured data.
     */
    private function classify_howto_steps_via_ai(string $content_key, string $title, array $steps): bool
    {
        if ($content_key === '' || empty($steps)) {
            return false;
        }

        $result = $this->service_client->request_ai_content_draft(
            $content_key,
            'howto_step_classification',
            [
                'title' => $title,
                'paragraphs' => $steps,
            ]
        );

        if (!$result['success'] || empty($result['data']['draft_text'])) {
            return false;
        }

        $answer = strtoupper(trim(wp_strip_all_tags((string) $result['data']['draft_text'])));

        return strpos($answer, 'YES') === 0;
    }

    private function build_jsonld_schema_for_post(WP_Post $post, string $content_key = '', string $description_override = ''): array
    {
        $title = sanitize_text_field((string) $post->post_title);
        if ($title === '') {
            return ['type' => '', 'json' => ''];
        }

        $permalink = get_permalink($post);
        $permalink = is_string($permalink) ? $permalink : '';
        $site_name = trim((string) get_bloginfo('name'));
        $content = (string) $post->post_content;

        $faq_pairs = $this->detect_faq_pairs_in_content($content);
        if (!empty($faq_pairs)) {
            $schema = [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'url' => $permalink,
                'mainEntity' => array_map(
                    static fn(array $pair): array => [
                        '@type' => 'Question',
                        'name' => $pair['question'],
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => $pair['answer'],
                        ],
                    ],
                    $faq_pairs
                ),
            ];

            $json = wp_json_encode($schema);

            return is_string($json) && $json !== '' ? ['type' => 'FAQPage', 'json' => $json] : ['type' => '', 'json' => ''];
        }

        $howto_steps = $this->detect_howto_candidate_steps_in_content($content);
        if (!empty($howto_steps) && $this->classify_howto_steps_via_ai($content_key, $title, $howto_steps)) {
            $schema = [
                '@context' => 'https://schema.org',
                '@type' => 'HowTo',
                'url' => $permalink,
                'name' => $title,
                'step' => array_map(
                    static fn(string $step_text): array => [
                        '@type' => 'HowToStep',
                        'text' => $step_text,
                    ],
                    $howto_steps
                ),
            ];

            $json = wp_json_encode($schema);

            return is_string($json) && $json !== '' ? ['type' => 'HowTo', 'json' => $json] : ['type' => '', 'json' => ''];
        }

        $schema_type = $post->post_type === 'post' ? 'Article' : 'WebPage';
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => $schema_type,
            'url' => $permalink,
        ];

        if ($schema_type === 'Article') {
            $schema['headline'] = $this->trim_title_to_max_length($title, 110);
            $schema['datePublished'] = get_the_date('c', $post);
            $schema['dateModified'] = get_the_modified_date('c', $post);
            $author_name = trim((string) get_the_author_meta('display_name', (int) $post->post_author));
            if ($author_name === '') {
                $author_name = $site_name;
            }
            if ($author_name !== '') {
                $schema['author'] = [
                    '@type' => 'Person',
                    'name' => $author_name,
                ];
            }
        } else {
            $schema['name'] = $title;
        }

        // WebPage requires a description, so a page without a meta description or excerpt
        // gets one summarized from its content; otherwise the check keeps flagging it and
        // this fix can never clear it.
        $description = $description_override !== '' ? $description_override : $this->get_current_meta_description_for_post($post);
        if ($description === '' && $schema_type === 'WebPage') {
            $description = $this->summarize_first_paragraph($content, 160);
            if ($description === '' || $this->is_low_quality_meta_description($description)) {
                $description = $this->build_on_brand_meta_summary($post, $site_name);
            }
        }
        if ($description !== '') {
            $schema['description'] = $description;
        }

        $thumbnail_id = get_post_thumbnail_id($post);
        if ($thumbnail_id) {
            $image_url = wp_get_attachment_image_url($thumbnail_id, 'full');
            if (is_string($image_url) && $image_url !== '') {
                $schema['image'] = $image_url;
            }
        }

        if ($site_name !== '') {
            $schema['publisher'] = [
                '@type' => 'Organization',
                'name' => $site_name,
            ];
        }

        $json = wp_json_encode($schema);
        if (!is_string($json) || $json === '') {
            return ['type' => '', 'json' => ''];
        }

        return ['type' => $schema_type, 'json' => $json];
    }

    private function get_current_meta_description_for_post(WP_Post $post): string
    {
        $stored = get_post_meta((int) $post->ID, self::META_DESCRIPTION_META_KEY, true);
        if (is_string($stored) && trim($stored) !== '') {
            return trim((string) preg_replace('/\s+/', ' ', sanitize_text_field($stored)));
        }

        $excerpt = trim((string) preg_replace('/\s+/', ' ', sanitize_text_field((string) $post->post_excerpt)));
        return $excerpt;
    }

    private function get_applied_issue_codes_for_post(int $post_id): array
    {
        $stored = get_post_meta($post_id, self::APPLIED_ISSUE_CODES_META_KEY, true);
        if (!is_array($stored)) {
            // Fallback: derive from successful history entries for installs that applied before this meta existed.
            $history = $this->get_remediation_history_for_post($post_id);
            $derived = [];
            foreach ($history as $entry) {
                if (
                    empty($entry['title_changed'])
                    && empty($entry['excerpt_changed'])
                    && empty($entry['h1_changed'])
                ) {
                    continue;
                }
                if (!isset($entry['issue_codes']) || !is_array($entry['issue_codes'])) {
                    continue;
                }
                foreach ($entry['issue_codes'] as $code) {
                    $normalized = sanitize_key((string) $code);
                    if ($normalized !== '') {
                        $derived[$normalized] = true;
                    }
                }
            }
            return array_keys($derived);
        }

        $normalized = [];
        foreach ($stored as $code) {
            $value = sanitize_key((string) $code);
            if ($value !== '') {
                $normalized[$value] = true;
            }
        }

        return array_keys($normalized);
    }

    private function mark_issue_codes_applied(int $post_id, array $issue_codes): void
    {
        $existing = $this->get_applied_issue_codes_for_post($post_id);
        $merged = [];
        foreach (array_merge($existing, $issue_codes) as $code) {
            $normalized = sanitize_key((string) $code);
            if ($normalized !== '') {
                $merged[$normalized] = true;
            }
        }
        update_post_meta($post_id, self::APPLIED_ISSUE_CODES_META_KEY, array_keys($merged));
    }

    private function clear_applied_issue_codes_for_post(int $post_id): void
    {
        if ($post_id <= 0) {
            return;
        }
        // Store an empty array rather than deleting the meta key. get_applied_issue_codes_for_post()
        // falls back to re-deriving "applied" codes from the permanent remediation history log when
        // the stored value isn't an array (a migration path for installs that applied fixes before
        // this meta key existed) - deleting the key here would trigger that same fallback on every
        // rescan and immediately resurrect codes from old history entries, defeating the clear.
        update_post_meta($post_id, self::APPLIED_ISSUE_CODES_META_KEY, []);
    }

    private function extract_issue_codes_from_detail(array $detail): array
    {
        $issues = isset($detail['issues']) && is_array($detail['issues']) ? $detail['issues'] : [];
        $codes = [];
        foreach ($issues as $issue) {
            if (!is_array($issue)) {
                continue;
            }
            $code = isset($issue['issue_code']) ? sanitize_key((string) $issue['issue_code']) : '';
            if ($code !== '') {
                $codes[] = $code;
            }
        }

        return array_values(array_unique($codes));
    }

    private function filter_open_issue_codes(array $issue_codes, array $applied_issue_codes): array
    {
        $applied_lookup = [];
        foreach ($applied_issue_codes as $code) {
            $normalized = sanitize_key((string) $code);
            if ($normalized !== '') {
                $applied_lookup[$normalized] = true;
            }
        }

        $open = [];
        foreach ($issue_codes as $code) {
            $normalized = sanitize_key((string) $code);
            if ($normalized === '' || isset($applied_lookup[$normalized])) {
                continue;
            }
            $open[] = $normalized;
        }

        return array_values(array_unique($open));
    }

    /**
     * Canonical catalog of every issue_code the backend can emit, kept in sync with
     * docs/seo-checks-catalog.md. `premium` marks the checks that only the scan service can run:
     * reachability and broken-link crawling from outside the site. Every other check runs on this site.
     */
    private function get_seo_recommendation_catalog(): array
    {
        return [
            // Baseline on-page audit (seo-page) — free tier
            ['issue_code' => 'missing_title_tag', 'label' => __('Page has a title tag', 'icap-seo'), 'layer' => __('Baseline on-page audit', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto'],
            ['issue_code' => 'title_length_out_of_range', 'label' => __('Title length is optimized (20–65 characters)', 'icap-seo'), 'layer' => __('Baseline on-page audit', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto', 'preempted_by' => ['missing_title_tag']],
            ['issue_code' => 'missing_meta_description', 'label' => __('Page has a meta description', 'icap-seo'), 'layer' => __('Baseline on-page audit', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto'],
            ['issue_code' => 'meta_description_length_out_of_range', 'label' => __('Meta description length is optimized (120–170 characters)', 'icap-seo'), 'layer' => __('Baseline on-page audit', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto', 'preempted_by' => ['missing_meta_description']],
            ['issue_code' => 'missing_h1', 'label' => __('Page has an H1 heading', 'icap-seo'), 'layer' => __('Baseline on-page audit', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto'],
            ['issue_code' => 'thin_content', 'label' => __('Page has enough visible content (250+ words)', 'icap-seo'), 'layer' => __('Baseline on-page audit', 'icap-seo'), 'premium' => false, 'apply_type' => 'preview'],
            // Technical (seo-technical) — free on-site, except service reachability
            ['issue_code' => 'non_https_url', 'label' => __('Page is served over HTTPS', 'icap-seo'), 'layer' => __('Robots and crawler policy / security headers', 'icap-seo'), 'premium' => false, 'apply_type' => 'guidance'],
            ['issue_code' => 'content_fetch_unavailable', 'label' => __('Page is reachable for scanning', 'icap-seo'), 'layer' => __('Robots and crawler policy / security headers', 'icap-seo'), 'premium' => true, 'apply_type' => 'guidance'],
            ['issue_code' => 'missing_canonical', 'label' => __('Page has a canonical URL', 'icap-seo'), 'layer' => __('Robots and crawler policy / security headers', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto', 'preempted_by' => ['content_fetch_unavailable']],
            ['issue_code' => 'noindex_detected', 'label' => __('Page is not accidentally excluded from search (noindex)', 'icap-seo'), 'layer' => __('Robots and crawler policy / security headers', 'icap-seo'), 'premium' => false, 'apply_type' => 'guidance', 'preempted_by' => ['content_fetch_unavailable']],
            ['issue_code' => 'missing_security_headers', 'label' => __('Server sends recommended security headers', 'icap-seo'), 'layer' => __('Robots and crawler policy / security headers', 'icap-seo'), 'premium' => false, 'apply_type' => 'guidance', 'preempted_by' => ['content_fetch_unavailable']],
            ['issue_code' => 'robots_txt_missing', 'label' => __('Site has a robots.txt file', 'icap-seo'), 'layer' => __('Robots and crawler policy / security headers', 'icap-seo'), 'premium' => false, 'apply_type' => 'guidance'],
            ['issue_code' => 'robots_txt_blocks_page', 'label' => __('robots.txt does not block this page', 'icap-seo'), 'layer' => __('Robots and crawler policy / security headers', 'icap-seo'), 'premium' => false, 'apply_type' => 'guidance', 'preempted_by' => ['robots_txt_missing']],
            ['issue_code' => 'page_level_nofollow_detected', 'label' => __('Page does not use a page-level nofollow directive', 'icap-seo'), 'layer' => __('Robots and crawler policy / security headers', 'icap-seo'), 'premium' => false, 'apply_type' => 'guidance', 'preempted_by' => ['content_fetch_unavailable']],
            ['issue_code' => 'noimageindex_detected', 'label' => __('Page images are not excluded from image search (noimageindex)', 'icap-seo'), 'layer' => __('Robots and crawler policy / security headers', 'icap-seo'), 'premium' => false, 'apply_type' => 'guidance', 'preempted_by' => ['content_fetch_unavailable']],
            ['issue_code' => 'nosnippet_detected', 'label' => __('Page allows a search snippet (nosnippet)', 'icap-seo'), 'layer' => __('Robots and crawler policy / security headers', 'icap-seo'), 'premium' => false, 'apply_type' => 'guidance', 'preempted_by' => ['content_fetch_unavailable']],
            // Content quality (seo-content) — free on-site
            ['issue_code' => 'no_visible_content', 'label' => __('Page has visible content', 'icap-seo'), 'layer' => __('Content quality and readability', 'icap-seo'), 'premium' => false, 'apply_type' => 'preview'],
            ['issue_code' => 'insufficient_content_depth', 'label' => __('Content depth meets baseline (300+ words)', 'icap-seo'), 'layer' => __('Content quality and readability', 'icap-seo'), 'premium' => false, 'apply_type' => 'preview', 'preempted_by' => ['no_visible_content']],
            ['issue_code' => 'content_depth_improvement', 'label' => __('Content depth is competitive (600+ words)', 'icap-seo'), 'layer' => __('Content quality and readability', 'icap-seo'), 'premium' => false, 'apply_type' => 'preview', 'preempted_by' => ['no_visible_content', 'insufficient_content_depth']],
            ['issue_code' => 'limited_heading_structure', 'label' => __('Page has enough secondary headings (H2/H3)', 'icap-seo'), 'layer' => __('Content quality and readability', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto'],
            ['issue_code' => 'limited_paragraph_structure', 'label' => __('Page has enough paragraph structure', 'icap-seo'), 'layer' => __('Content quality and readability', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto'],
            ['issue_code' => 'readability_score_low', 'label' => __('Content is written in plain, easy-to-read language', 'icap-seo'), 'layer' => __('Content quality and readability', 'icap-seo'), 'premium' => false, 'apply_type' => 'preview', 'preempted_by' => ['no_visible_content', 'insufficient_content_depth']],
            ['issue_code' => 'readability_long_sentences_high', 'label' => __('Sentences are not too long to read easily', 'icap-seo'), 'layer' => __('Content quality and readability', 'icap-seo'), 'premium' => false, 'apply_type' => 'preview', 'preempted_by' => ['no_visible_content', 'insufficient_content_depth']],
            ['issue_code' => 'readability_low_transition_word_usage', 'label' => __('Sentences use transition words to connect ideas', 'icap-seo'), 'layer' => __('Content quality and readability', 'icap-seo'), 'premium' => false, 'apply_type' => 'preview', 'preempted_by' => ['no_visible_content', 'insufficient_content_depth']],
            ['issue_code' => 'readability_passive_voice_high', 'label' => __('Sentences favor active voice over passive voice', 'icap-seo'), 'layer' => __('Content quality and readability', 'icap-seo'), 'premium' => false, 'apply_type' => 'preview', 'preempted_by' => ['no_visible_content', 'insufficient_content_depth']],
            // Structured data (seo-schema) — free on-site
            ['issue_code' => 'missing_jsonld_schema', 'label' => __('Page has JSON-LD structured data', 'icap-seo'), 'layer' => __('Structured data schema', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto'],
            ['issue_code' => 'schema_type_missing', 'label' => __('Structured data includes a valid @type', 'icap-seo'), 'layer' => __('Structured data schema', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto', 'preempted_by' => ['missing_jsonld_schema']],
            ['issue_code' => 'schema_missing_required_properties', 'label' => __('Structured data includes required properties for its type', 'icap-seo'), 'layer' => __('Structured data schema', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto', 'preempted_by' => ['missing_jsonld_schema', 'schema_type_missing']],
            // Images (seo-images) — free on-site
            ['issue_code' => 'no_images_detected', 'label' => __('Page includes relevant images', 'icap-seo'), 'layer' => __('Image optimization', 'icap-seo'), 'premium' => false, 'apply_type' => 'guidance'],
            ['issue_code' => 'images_missing_alt', 'label' => __('Images have descriptive alt text', 'icap-seo'), 'layer' => __('Image optimization', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto', 'preempted_by' => ['no_images_detected']],
            ['issue_code' => 'images_missing_dimensions', 'label' => __('Images have explicit width/height attributes', 'icap-seo'), 'layer' => __('Image optimization', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto', 'preempted_by' => ['no_images_detected']],
            ['issue_code' => 'images_not_lazy_loaded', 'label' => __('Below-the-fold images use lazy loading', 'icap-seo'), 'layer' => __('Image optimization', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto', 'preempted_by' => ['no_images_detected']],
            // Links (seo-links) — free on-site, except broken-link crawling
            ['issue_code' => 'no_links_detected', 'label' => __('Page includes crawlable links', 'icap-seo'), 'layer' => __('Internal and broken links', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto'],
            ['issue_code' => 'low_internal_linking', 'label' => __('Page links to enough related content', 'icap-seo'), 'layer' => __('Internal and broken links', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto', 'preempted_by' => ['no_links_detected']],
            ['issue_code' => 'no_external_references', 'label' => __('Page cites at least one external source', 'icap-seo'), 'layer' => __('Internal and broken links', 'icap-seo'), 'premium' => false, 'apply_type' => 'guidance', 'preempted_by' => ['no_links_detected']],
            ['issue_code' => 'broken_internal_link_detected', 'label' => __('Internal links resolve without errors', 'icap-seo'), 'layer' => __('Internal and broken links', 'icap-seo'), 'premium' => true, 'apply_type' => 'preview', 'preempted_by' => ['no_links_detected']],
            ['issue_code' => 'broken_external_link_detected', 'label' => __('External references resolve without errors', 'icap-seo'), 'layer' => __('Internal and broken links', 'icap-seo'), 'premium' => true, 'apply_type' => 'guidance', 'preempted_by' => ['no_links_detected']],
            ['issue_code' => 'nofollow_on_internal_link', 'label' => __('Internal links don\'t use rel="nofollow"', 'icap-seo'), 'layer' => __('Internal and broken links', 'icap-seo'), 'premium' => false, 'apply_type' => 'guidance', 'preempted_by' => ['no_links_detected']],
            ['issue_code' => 'no_inbound_internal_links', 'label' => __('Other pages on your site link to this page', 'icap-seo'), 'layer' => __('Internal and broken links', 'icap-seo'), 'premium' => false, 'apply_type' => 'auto'],
        ];
    }

    private function extract_post_id_from_content_key(string $content_key): int
    {
        $normalized = sanitize_text_field((string) $content_key);
        if (preg_match('/:(\d+)$/', $normalized, $matches) === 1) {
            return absint($matches[1]);
        }
        if (preg_match('/^post_(\d+)$/', $normalized, $matches) === 1) {
            return absint($matches[1]);
        }

        return 0;
    }

    private function build_seo_title_with_target_length(string $title): string
    {
        $normalized_title = preg_replace('/\s+/', ' ', trim($title));
        if (!is_string($normalized_title)) {
            $normalized_title = '';
        }
        if ($normalized_title === '') {
            return '';
        }

        $candidate = $normalized_title;
        $length = $this->string_length($candidate);
        if ($length > 65) {
            $candidate = $this->trim_title_to_max_length($candidate, 65);
            $length = $this->string_length($candidate);
        }

        if ($length < 20) {
            $site_title_phrase = $this->build_site_title_phrase();
            if ($site_title_phrase !== '') {
                $candidate = trim($candidate . ' ' . $site_title_phrase);
            }
            if ($this->string_length($candidate) < 20) {
                $candidate = trim($candidate . ' About Page');
            }
            if ($this->string_length($candidate) < 20) {
                $candidate = trim($candidate . ' Details');
            }
            if ($this->string_length($candidate) > 65) {
                $candidate = $this->trim_title_to_max_length($candidate, 65);
            }
        }

        return trim((string) $candidate);
    }

    private function build_site_title_phrase(): string
    {
        $site_name = sanitize_text_field((string) get_bloginfo('name'));
        $site_name = (string) preg_replace('/\.[a-z0-9]{2,}$/i', '', $site_name);
        $site_name = str_replace(['|', '-', '_'], ' ', $site_name);
        $site_name = trim((string) preg_replace('/\s+/', ' ', $site_name));
        return $site_name;
    }

    private function build_page_title_via_ai(WP_Post $post, string $content_key, string $site_name): ?string
    {
        if ($content_key === '') {
            return null;
        }

        $result = $this->service_client->request_ai_content_draft(
            $content_key,
            'page_title',
            [
                'existing_content_text' => mb_substr(wp_strip_all_tags((string) $post->post_content), 0, 4000),
                'site_name' => $site_name,
                'post_type' => (string) $post->post_type,
            ]
        );

        if (!$result['success'] || empty($result['data']['draft_text'])) {
            return null;
        }

        $candidate = trim((string) $result['data']['draft_text'], " \t\n\r\0\x0B\"'");
        $candidate = trim((string) preg_replace('/\s+/', ' ', $candidate));

        return $candidate !== '' ? $candidate : null;
    }

    private function build_title_for_empty_post(WP_Post $post, string $content_key): string
    {
        $site_name = trim((string) get_bloginfo('name'));
        $ai_seed = $this->build_page_title_via_ai($post, $content_key, $site_name);
        if ($ai_seed !== null) {
            $ai_candidate = $this->build_seo_title_with_target_length($ai_seed);
            if ($ai_candidate !== '') {
                return $ai_candidate;
            }
        }

        $content_text = trim(wp_strip_all_tags((string) $post->post_content, true));
        $content_text = trim((string) preg_replace('/\s+/', ' ', $content_text));
        $seed = '';
        if ($content_text !== '') {
            $words = preg_split('/\s+/', $content_text);
            if (is_array($words) && !empty($words)) {
                $seed = trim(implode(' ', array_slice($words, 0, 8)));
                $seed = rtrim($seed, " ,.;:!?\t\n\r\0\x0B");
            }
        }

        if ($seed === '') {
            $site_title_phrase = $this->build_site_title_phrase();
            $post_type_label = (string) $post->post_type === 'post' ? __('New Post', 'icap-seo') : __('New Page', 'icap-seo');
            $seed = $site_title_phrase !== '' ? ($post_type_label . ' on ' . $site_title_phrase) : $post_type_label;
        }

        $candidate = $this->build_seo_title_with_target_length($seed);

        return $candidate !== '' ? $candidate : $this->trim_title_to_max_length($seed, 65);
    }

    private function build_seo_meta_summary_via_ai(WP_Post $post, string $content_key, string $site_name): ?string
    {
        if ($content_key === '') {
            return null;
        }

        $result = $this->service_client->request_ai_content_draft(
            $content_key,
            'meta_description',
            [
                'title' => (string) $post->post_title,
                'existing_content_text' => mb_substr(wp_strip_all_tags((string) $post->post_content), 0, 4000),
                'site_name' => $site_name,
                'post_type' => (string) $post->post_type,
            ]
        );

        if (!$result['success'] || empty($result['data']['draft_text'])) {
            return null;
        }

        $candidate = trim((string) $result['data']['draft_text'], " \t\n\r\0\x0B\"'");
        $candidate = trim((string) preg_replace('/\s+/', ' ', $candidate));

        return $candidate !== '' ? $candidate : null;
    }

    private function build_seo_meta_description(WP_Post $post, string $content_key, bool $force_regenerate = false): string
    {
        $site_name = sanitize_text_field((string) get_bloginfo('name'));
        $title_phrase = $this->clean_title_phrase((string) $post->post_title);

        $summary = $this->build_seo_meta_summary_via_ai($post, $content_key, $site_name);
        $summary_from_ai = $summary !== null;
        if ($summary === null) {
            $summary = $this->extract_meta_summary_sentence($post, $force_regenerate);

            if (
                $force_regenerate
                || $summary === ''
                || $this->is_generic_wordpress_description($summary)
                || $this->is_low_quality_meta_description($summary)
            ) {
                $summary = $this->build_on_brand_meta_summary($post, $site_name);
            }
        }

        $candidate = trim((string) $summary);
        $candidate = rtrim($candidate, " .\t\n\r\0\x0B");

        // Prefer a natural page-intent sentence over token stuffing. The AI already writes
        // a complete sentence for this page, so only the extracted fallbacks get the title
        // and site name added.
        if (!$summary_from_ai && $title_phrase !== '' && stripos($candidate, $title_phrase) === false) {
            $candidate = trim($title_phrase . ' — ' . $candidate);
        }
        if (!$summary_from_ai && $site_name !== '' && stripos($candidate, $site_name) === false) {
            $candidate = trim($candidate . ' from ' . $site_name);
        }

        $candidate = preg_replace('/\s+/', ' ', (string) $candidate);
        if (!is_string($candidate)) {
            $candidate = '';
        }
        $candidate = trim($candidate);
        if ($candidate !== '' && !preg_match('/[.!?]$/', $candidate)) {
            $candidate .= '.';
        }

        if ($this->string_length($candidate) > 160) {
            $candidate = $this->clamp_meta_description($candidate, $site_name);
        }

        if ($this->string_length($candidate) < 120) {
            $fillers = [
                ' Learn what makes this page useful and what visitors can expect next.',
                ' Discover key highlights and practical details at a glance.',
                ' Find clear context and next steps for this page.',
            ];
            // A filler sentence is added only whole: cut off mid-way it reads as broken,
            // and a slightly short description is better than that.
            foreach ($fillers as $filler) {
                if ($this->string_length($candidate) >= 120) {
                    break;
                }
                if ($this->string_length($candidate . $filler) <= 160) {
                    $candidate = trim($candidate . $filler);
                }
            }
        }

        if ($this->string_length($candidate) > 160) {
            $candidate = $this->clamp_meta_description($candidate, $site_name);
        }

        if ($this->is_low_quality_meta_description($candidate)) {
            $candidate = $this->build_on_brand_meta_summary($post, $site_name);
            $filler = ' Learn what makes this page useful and what visitors can expect next.';
            if ($this->string_length($candidate) < 120 && $this->string_length($candidate . $filler) <= 160) {
                $candidate = trim($candidate . $filler);
            }
            if ($this->string_length($candidate) > 160) {
                $candidate = $this->clamp_meta_description($candidate, $site_name);
            }
        }

        return trim($candidate);
    }

    /**
     * Brings a description down to 160 characters without leaving a broken sentence:
     * keeps the whole sentences that fit, and only when not even the first one fits
     * cuts at a word and ends with an ellipsis instead of a period.
     */
    private function clamp_meta_description(string $candidate, string $site_name): string
    {
        $sentences = preg_split('/(?<=[.!?])\s+/u', trim($candidate));
        $kept = '';
        foreach (is_array($sentences) ? $sentences : [] as $sentence) {
            $next = trim($kept . ' ' . $sentence);
            if ($this->string_length($next) > 160) {
                break;
            }
            $kept = $next;
        }
        if ($kept !== '' && preg_match('/[.!?]$/u', $kept) === 1) {
            return $kept;
        }

        $trimmed = $this->trim_text_to_max_length($candidate, 159);
        $trimmed = $this->strip_dangling_site_name_suffix($trimmed, $site_name);
        $trimmed = (string) preg_replace('/(\s+(a|an|and|as|at|but|by|for|from|in|of|on|or|the|to|with))+$/iu', '', $trimmed);
        $trimmed = rtrim($trimmed, " ,;:-.\t\n\r\0\x0B");

        return $trimmed !== '' ? $trimmed . '…' : '';
    }

    private function strip_dangling_site_name_suffix(string $candidate, string $site_name): string
    {
        if ($site_name === '' || stripos($candidate, $site_name) !== false) {
            return $candidate;
        }

        // Length-clamping can cut the appended " from {site_name}" suffix mid-word,
        // leaving a dangling "from" connector with nothing after it (e.g. "...website from.").
        $stripped = preg_replace('/\s+from\.?$/i', '', $candidate);

        return is_string($stripped) ? trim($stripped) : $candidate;
    }

    private function is_generic_wordpress_description(string $value): bool
    {
        $normalized = strtolower((string) preg_replace('/\s+/', ' ', trim($value)));
        if ($normalized === '') {
            return false;
        }
        $generic_fragments = [
            'this is an example of a wordpress page',
            'you could edit this to put information about yourself',
            'so readers know where you are coming from',
            'you can create as',
            'wordpress page',
            'seo by icap',
        ];
        foreach ($generic_fragments as $fragment) {
            if (strpos($normalized, $fragment) !== false) {
                return true;
            }
        }

        return false;
    }

    private function is_low_quality_meta_description(string $value): bool
    {
        $normalized = strtolower((string) preg_replace('/\s+/', ' ', trim($value)));
        if ($normalized === '') {
            return true;
        }
        if (preg_match('/\bwith [a-z0-9]+ and [a-z0-9]+\.?$/', $normalized) === 1) {
            return true;
        }
        if (strpos($normalized, 'discover ') !== false && strpos($normalized, ' insights') !== false) {
            return true;
        }

        return false;
    }

    private function clean_title_phrase(string $title): string
    {
        $title_phrase = sanitize_text_field($title);
        $title_phrase = preg_replace('/\s*[\|\-–—]\s*.*/u', '', $title_phrase);
        if (!is_string($title_phrase)) {
            $title_phrase = '';
        }
        $title_phrase = trim((string) preg_replace('/\s+/', ' ', $title_phrase));

        return $title_phrase;
    }

    private function build_on_brand_meta_summary(WP_Post $post, string $site_name): string
    {
        $title_phrase = $this->clean_title_phrase((string) $post->post_title);
        if ($title_phrase === '') {
            $title_phrase = __('this page', 'icap-seo');
        }

        $post_type = sanitize_key((string) $post->post_type);
        if ($post_type === 'page' && strcasecmp($title_phrase, 'About') === 0 && $site_name !== '') {
            return sprintf(
                /* translators: %1$s: the site name */
                __('Meet the story behind %1$s. Learn who we are, what we share, and why visitors keep coming back.', 'icap-seo'),
                $site_name
            );
        }

        if ($site_name !== '') {
            return sprintf(
                /* translators: %1$s: the page/post title, %2$s: the site name */
                __('Explore %1$s on %2$s for clear highlights, useful details, and what to do next.', 'icap-seo'),
                $title_phrase,
                $site_name
            );
        }

        return sprintf(
            /* translators: %s: the page/post title */
            __('Explore %s for clear highlights, useful details, and what to do next.', 'icap-seo'),
            $title_phrase
        );
    }

    private function extract_meta_summary_sentence(WP_Post $post, bool $force_regenerate = false): string
    {
        $candidates = [];
        if (!$force_regenerate) {
            $stored_meta = get_post_meta((int) $post->ID, self::META_DESCRIPTION_META_KEY, true);
            if (is_string($stored_meta) && trim($stored_meta) !== '') {
                $candidates[] = $stored_meta;
            }
            if (has_excerpt($post)) {
                $candidates[] = (string) $post->post_excerpt;
            }
        }

        $content = (string) $post->post_content;
        $content = str_replace(
            [self::SEO_CHANGE_COMMENT_START, self::SEO_CHANGE_COMMENT_END],
            ' ',
            $content
        );
        $candidates[] = wp_strip_all_tags($content, true);
        $candidates[] = sanitize_text_field((string) $post->post_title);

        foreach ($candidates as $candidate) {
            $normalized = preg_replace('/\s+/', ' ', trim((string) $candidate));
            if (!is_string($normalized) || $normalized === '') {
                continue;
            }
            if ($this->is_generic_wordpress_description($normalized) || $this->is_low_quality_meta_description($normalized)) {
                continue;
            }
            $sentences = preg_split('/(?<=[.!?])\s+/', $normalized);
            if (is_array($sentences) && !empty($sentences)) {
                $first_sentence = trim((string) $sentences[0]);
                if ($first_sentence !== '' && !$this->is_generic_wordpress_description($first_sentence)) {
                    return $this->trim_text_to_max_length($first_sentence, 140);
                }
            }
            return $this->trim_text_to_max_length($normalized, 140);
        }

        return '';
    }

    private function get_remediation_history_for_post(int $post_id): array
    {
        $history = get_post_meta($post_id, self::REMEDIATION_HISTORY_META_KEY, true);
        if (!is_array($history)) {
            return [];
        }

        $normalized_entries = [];
        foreach ($history as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $normalized_entries[] = [
                'timestamp' => isset($entry['timestamp']) ? sanitize_text_field((string) $entry['timestamp']) : '',
                'issue_codes' => isset($entry['issue_codes']) && is_array($entry['issue_codes']) ? array_map('sanitize_key', $entry['issue_codes']) : [],
                'title_before' => isset($entry['title_before']) ? sanitize_text_field((string) $entry['title_before']) : '',
                'title_after' => isset($entry['title_after']) ? sanitize_text_field((string) $entry['title_after']) : '',
                'title_changed' => !empty($entry['title_changed']),
                'excerpt_before' => isset($entry['excerpt_before']) ? sanitize_text_field((string) $entry['excerpt_before']) : '',
                'excerpt_after' => isset($entry['excerpt_after']) ? sanitize_text_field((string) $entry['excerpt_after']) : '',
                'excerpt_changed' => !empty($entry['excerpt_changed']),
                'h1_before' => isset($entry['h1_before']) ? sanitize_text_field((string) $entry['h1_before']) : '',
                'h1_after' => isset($entry['h1_after']) ? sanitize_text_field((string) $entry['h1_after']) : '',
                'h1_changed' => !empty($entry['h1_changed']),
                'images_alt_before' => isset($entry['images_alt_before']) ? (int) $entry['images_alt_before'] : 0,
                'images_alt_after' => isset($entry['images_alt_after']) ? (int) $entry['images_alt_after'] : 0,
                'images_alt_changed' => !empty($entry['images_alt_changed']),
                'images_alt_updated_count' => isset($entry['images_alt_updated_count']) ? (int) $entry['images_alt_updated_count'] : 0,
                'images_dimensions_before' => isset($entry['images_dimensions_before']) ? (int) $entry['images_dimensions_before'] : 0,
                'images_dimensions_after' => isset($entry['images_dimensions_after']) ? (int) $entry['images_dimensions_after'] : 0,
                'images_dimensions_changed' => !empty($entry['images_dimensions_changed']),
                'images_dimensions_updated_count' => isset($entry['images_dimensions_updated_count']) ? (int) $entry['images_dimensions_updated_count'] : 0,
                'images_lazy_before' => isset($entry['images_lazy_before']) ? (int) $entry['images_lazy_before'] : 0,
                'images_lazy_after' => isset($entry['images_lazy_after']) ? (int) $entry['images_lazy_after'] : 0,
                'images_lazy_changed' => !empty($entry['images_lazy_changed']),
                'images_lazy_updated_count' => isset($entry['images_lazy_updated_count']) ? (int) $entry['images_lazy_updated_count'] : 0,
                'canonical_before' => isset($entry['canonical_before']) ? esc_url_raw((string) $entry['canonical_before']) : '',
                'canonical_after' => isset($entry['canonical_after']) ? esc_url_raw((string) $entry['canonical_after']) : '',
                'canonical_changed' => !empty($entry['canonical_changed']),
                'jsonld_schema_before' => isset($entry['jsonld_schema_before']) ? sanitize_text_field((string) $entry['jsonld_schema_before']) : '',
                'jsonld_schema_after' => isset($entry['jsonld_schema_after']) ? sanitize_text_field((string) $entry['jsonld_schema_after']) : '',
                'jsonld_schema_changed' => !empty($entry['jsonld_schema_changed']),
                'heading_structure_before' => isset($entry['heading_structure_before']) ? (int) $entry['heading_structure_before'] : 0,
                'heading_structure_after' => isset($entry['heading_structure_after']) ? (int) $entry['heading_structure_after'] : 0,
                'heading_structure_changed' => !empty($entry['heading_structure_changed']),
                'headings_added_count' => isset($entry['headings_added_count']) ? (int) $entry['headings_added_count'] : 0,
                'content_depth_changed' => !empty($entry['content_depth_changed']),
                'content_depth_words_added' => isset($entry['content_depth_words_added']) ? (int) $entry['content_depth_words_added'] : 0,
                'internal_links_before' => isset($entry['internal_links_before']) ? (int) $entry['internal_links_before'] : 0,
                'internal_links_after' => isset($entry['internal_links_after']) ? (int) $entry['internal_links_after'] : 0,
                'internal_linking_changed' => !empty($entry['internal_linking_changed']),
                'internal_links_added_count' => isset($entry['internal_links_added_count']) ? (int) $entry['internal_links_added_count'] : 0,
                'paragraph_structure_before' => isset($entry['paragraph_structure_before']) ? (int) $entry['paragraph_structure_before'] : 0,
                'paragraph_structure_after' => isset($entry['paragraph_structure_after']) ? (int) $entry['paragraph_structure_after'] : 0,
                'paragraph_structure_changed' => !empty($entry['paragraph_structure_changed']),
                'paragraphs_added_count' => isset($entry['paragraphs_added_count']) ? (int) $entry['paragraphs_added_count'] : 0,
            ];
        }

        return $normalized_entries;
    }

    private function store_remediation_history_entry(int $post_id, array $issue_codes, array $result): void
    {
        $history = $this->get_remediation_history_for_post($post_id);
        array_unshift($history, [
            'timestamp' => current_time('mysql'),
            'issue_codes' => array_values(array_unique(array_map(static fn($value): string => sanitize_key((string) $value), $issue_codes))),
            'title_before' => isset($result['title_before']) ? sanitize_text_field((string) $result['title_before']) : '',
            'title_after' => isset($result['title_after']) ? sanitize_text_field((string) $result['title_after']) : '',
            'title_changed' => !empty($result['title_changed']),
            'excerpt_before' => isset($result['excerpt_before']) ? sanitize_text_field((string) $result['excerpt_before']) : '',
            'excerpt_after' => isset($result['excerpt_after']) ? sanitize_text_field((string) $result['excerpt_after']) : '',
            'excerpt_changed' => !empty($result['excerpt_changed']),
            'h1_before' => isset($result['h1_before']) ? sanitize_text_field((string) $result['h1_before']) : '',
            'h1_after' => isset($result['h1_after']) ? sanitize_text_field((string) $result['h1_after']) : '',
            'h1_changed' => !empty($result['h1_changed']),
            'images_alt_before' => isset($result['images_alt_before']) ? (int) $result['images_alt_before'] : 0,
            'images_alt_after' => isset($result['images_alt_after']) ? (int) $result['images_alt_after'] : 0,
            'images_alt_changed' => !empty($result['images_alt_changed']),
            'images_alt_updated_count' => isset($result['images_alt_updated_count']) ? (int) $result['images_alt_updated_count'] : 0,
            'images_dimensions_before' => isset($result['images_dimensions_before']) ? (int) $result['images_dimensions_before'] : 0,
            'images_dimensions_after' => isset($result['images_dimensions_after']) ? (int) $result['images_dimensions_after'] : 0,
            'images_dimensions_changed' => !empty($result['images_dimensions_changed']),
            'images_dimensions_updated_count' => isset($result['images_dimensions_updated_count']) ? (int) $result['images_dimensions_updated_count'] : 0,
            'images_lazy_before' => isset($result['images_lazy_before']) ? (int) $result['images_lazy_before'] : 0,
            'images_lazy_after' => isset($result['images_lazy_after']) ? (int) $result['images_lazy_after'] : 0,
            'images_lazy_changed' => !empty($result['images_lazy_changed']),
            'images_lazy_updated_count' => isset($result['images_lazy_updated_count']) ? (int) $result['images_lazy_updated_count'] : 0,
            'canonical_before' => isset($result['canonical_before']) ? esc_url_raw((string) $result['canonical_before']) : '',
            'canonical_after' => isset($result['canonical_after']) ? esc_url_raw((string) $result['canonical_after']) : '',
            'canonical_changed' => !empty($result['canonical_changed']),
            'jsonld_schema_before' => isset($result['jsonld_schema_before']) ? sanitize_text_field((string) $result['jsonld_schema_before']) : '',
            'jsonld_schema_after' => isset($result['jsonld_schema_after']) ? sanitize_text_field((string) $result['jsonld_schema_after']) : '',
            'jsonld_schema_changed' => !empty($result['jsonld_schema_changed']),
            'heading_structure_before' => isset($result['heading_structure_before']) ? (int) $result['heading_structure_before'] : 0,
            'heading_structure_after' => isset($result['heading_structure_after']) ? (int) $result['heading_structure_after'] : 0,
            'heading_structure_changed' => !empty($result['heading_structure_changed']),
            'headings_added_count' => isset($result['headings_added_count']) ? (int) $result['headings_added_count'] : 0,
            'content_depth_changed' => !empty($result['content_depth_changed']),
            'content_depth_words_added' => isset($result['content_depth_words_added']) ? (int) $result['content_depth_words_added'] : 0,
            'internal_links_before' => isset($result['internal_links_before']) ? (int) $result['internal_links_before'] : 0,
            'internal_links_after' => isset($result['internal_links_after']) ? (int) $result['internal_links_after'] : 0,
            'internal_linking_changed' => !empty($result['internal_linking_changed']),
            'internal_links_added_count' => isset($result['internal_links_added_count']) ? (int) $result['internal_links_added_count'] : 0,
            'paragraph_structure_before' => isset($result['paragraph_structure_before']) ? (int) $result['paragraph_structure_before'] : 0,
            'paragraph_structure_after' => isset($result['paragraph_structure_after']) ? (int) $result['paragraph_structure_after'] : 0,
            'paragraph_structure_changed' => !empty($result['paragraph_structure_changed']),
            'paragraphs_added_count' => isset($result['paragraphs_added_count']) ? (int) $result['paragraphs_added_count'] : 0,
        ]);

        if (count($history) > self::REMEDIATION_HISTORY_MAX_ENTRIES) {
            $history = array_slice($history, 0, self::REMEDIATION_HISTORY_MAX_ENTRIES);
        }

        update_post_meta($post_id, self::REMEDIATION_HISTORY_META_KEY, $history);

        $latest = $history[0];
        $parts = [];
        if (!empty($latest['title_changed'])) {
            $parts[] = __('Title updated', 'icap-seo');
        }
        if (!empty($latest['excerpt_changed'])) {
            $parts[] = __('Meta description/excerpt updated', 'icap-seo');
        }
        if (!empty($latest['h1_changed'])) {
            $parts[] = __('H1 updated', 'icap-seo');
        }
        if (!empty($latest['images_alt_changed'])) {
            $parts[] = sprintf(
                /* translators: %d: number of image alt attributes updated */
                __('%d image alt attribute(s) updated', 'icap-seo'),
                isset($latest['images_alt_updated_count']) ? (int) $latest['images_alt_updated_count'] : 0
            );
        }
        if (!empty($latest['canonical_changed'])) {
            $parts[] = __('Canonical URL set', 'icap-seo');
        }
        if (!empty($latest['jsonld_schema_changed'])) {
            $parts[] = sprintf(
                /* translators: %s: the JSON-LD schema type added */
                __('JSON-LD schema added (%s)', 'icap-seo'),
                isset($latest['jsonld_schema_after']) ? (string) $latest['jsonld_schema_after'] : ''
            );
        }
        if (!empty($latest['heading_structure_changed'])) {
            $parts[] = sprintf(
                /* translators: %d: number of headings added */
                __('%d heading(s) added', 'icap-seo'),
                isset($latest['headings_added_count']) ? (int) $latest['headings_added_count'] : 0
            );
        }
        if (!empty($latest['content_depth_changed'])) {
            $parts[] = sprintf(
                /* translators: %d: number of words added */
                __('Content depth draft published (+%d words)', 'icap-seo'),
                isset($latest['content_depth_words_added']) ? (int) $latest['content_depth_words_added'] : 0
            );
        }
        if (!empty($latest['internal_linking_changed'])) {
            $parts[] = sprintf(
                /* translators: %d: number of internal links added */
                __('%d internal link(s) added', 'icap-seo'),
                isset($latest['internal_links_added_count']) ? (int) $latest['internal_links_added_count'] : 0
            );
        }
        if (!empty($latest['paragraph_structure_changed'])) {
            $parts[] = sprintf(
                /* translators: %d: number of paragraphs added */
                __('%d paragraph(s) added', 'icap-seo'),
                isset($latest['paragraphs_added_count']) ? (int) $latest['paragraphs_added_count'] : 0
            );
        }
        $summary = empty($parts) ? __('No field changes applied.', 'icap-seo') : implode('; ', $parts) . '.';
        if (!empty($latest['issue_codes']) && is_array($latest['issue_codes'])) {
            /* translators: %s: comma-separated list of issue codes fixed */
            $summary .= ' ' . sprintf(__('Issues: %s', 'icap-seo'), implode(', ', array_map('sanitize_key', $latest['issue_codes'])));
        }
        update_post_meta($post_id, self::REMEDIATION_SUMMARY_META_KEY, $summary);
    }

    public function register_remediation_meta_boxes(): void
    {
        add_meta_box(
            'icap-seo-remediation-log',
            __('iCap SEO Remediation Log', 'icap-seo'),
            [$this, 'render_remediation_meta_box'],
            'page',
            'side',
            'default'
        );
        add_meta_box(
            'icap-seo-remediation-log',
            __('iCap SEO Remediation Log', 'icap-seo'),
            [$this, 'render_remediation_meta_box'],
            'post',
            'side',
            'default'
        );
    }

    public function render_remediation_meta_box(WP_Post $post): void
    {
        if (!current_user_can('edit_post', $post->ID)) {
            echo '<p>' . esc_html__('No permission to view remediation history.', 'icap-seo') . '</p>';
            return;
        }

        $history = $this->get_remediation_history_for_post((int) $post->ID);
        if (empty($history)) {
            echo '<p>' . esc_html__('No remediation changes recorded yet for this content.', 'icap-seo') . '</p>';
            return;
        }

        echo '<div class="icap-seo-remediation-meta-box">';
        foreach (array_slice($history, 0, 5) as $entry) {
            $when = isset($entry['timestamp']) ? (string) $entry['timestamp'] : '';
            $issues = isset($entry['issue_codes']) && is_array($entry['issue_codes']) ? $entry['issue_codes'] : [];
            echo '<p><strong>' . esc_html($when !== '' ? $when : __('Unknown time', 'icap-seo')) . '</strong><br>';
            if (!empty($issues)) {
                /* translators: %s: comma-separated list of issue codes fixed */
                echo esc_html(sprintf(__('Issues: %s', 'icap-seo'), implode(', ', array_map('sanitize_key', $issues)))) . '<br>';
            }
            if (!empty($entry['title_changed'])) {
                echo esc_html__('Title changed', 'icap-seo') . '<br>';
            }
            if (!empty($entry['excerpt_changed'])) {
                echo esc_html__('Meta description/excerpt changed', 'icap-seo') . '<br>';
            }
            if (!empty($entry['h1_changed'])) {
                echo esc_html__('H1 changed', 'icap-seo') . '<br>';
            }
            if (!empty($entry['images_alt_changed'])) {
                echo esc_html(sprintf(
                    /* translators: %d: number of image alt attributes updated */
                    __('%d image alt attribute(s) updated', 'icap-seo'),
                    isset($entry['images_alt_updated_count']) ? (int) $entry['images_alt_updated_count'] : 0
                )) . '<br>';
            }
            if (!empty($entry['canonical_changed'])) {
                echo esc_html__('Canonical URL set', 'icap-seo') . '<br>';
            }
            if (!empty($entry['jsonld_schema_changed'])) {
                echo esc_html(sprintf(
                    /* translators: %s: the JSON-LD schema type added */
                    __('JSON-LD schema added (%s)', 'icap-seo'),
                    isset($entry['jsonld_schema_after']) ? (string) $entry['jsonld_schema_after'] : ''
                )) . '<br>';
            }
            if (!empty($entry['heading_structure_changed'])) {
                echo esc_html(sprintf(
                    /* translators: %d: number of headings added */
                    __('%d heading(s) added', 'icap-seo'),
                    isset($entry['headings_added_count']) ? (int) $entry['headings_added_count'] : 0
                )) . '<br>';
            }
            if (!empty($entry['content_depth_changed'])) {
                echo esc_html(sprintf(
                    /* translators: %d: number of words added */
                    __('Content depth draft published (+%d words)', 'icap-seo'),
                    isset($entry['content_depth_words_added']) ? (int) $entry['content_depth_words_added'] : 0
                )) . '<br>';
            }
            if (!empty($entry['internal_linking_changed'])) {
                echo esc_html(sprintf(
                    /* translators: %d: number of internal links added */
                    __('%d internal link(s) added', 'icap-seo'),
                    isset($entry['internal_links_added_count']) ? (int) $entry['internal_links_added_count'] : 0
                )) . '<br>';
            }
            if (!empty($entry['paragraph_structure_changed'])) {
                echo esc_html(sprintf(
                    /* translators: %d: number of paragraphs added */
                    __('%d paragraph(s) added', 'icap-seo'),
                    isset($entry['paragraphs_added_count']) ? (int) $entry['paragraphs_added_count'] : 0
                )) . '<br>';
            }
            echo '</p><hr>';
        }
        echo '</div>';
    }
    private function trim_title_to_max_length(string $title, int $max_length): string
    {
        $normalized = preg_replace('/\s+/', ' ', trim($title));
        if (!is_string($normalized)) {
            $normalized = '';
        }
        if ($normalized === '') {
            return '';
        }
        if ($this->string_length($normalized) <= $max_length) {
            return $normalized;
        }

        $words = preg_split('/\s+/', $normalized);
        if (!is_array($words)) {
            return $this->string_substr($normalized, 0, $max_length);
        }

        $assembled = '';
        foreach ($words as $word) {
            if (!is_string($word) || $word === '') {
                continue;
            }
            $next = $assembled === '' ? $word : ($assembled . ' ' . $word);
            if ($this->string_length($next) > $max_length) {
                break;
            }
            $assembled = $next;
        }

        if ($assembled === '') {
            return $this->string_substr($normalized, 0, $max_length);
        }

        return $assembled;
    }

    /**
     * Whole sentences from the first real paragraph, up to $max_length characters.
     * Headings are skipped so they don't run into the text; a first sentence longer
     * than the limit is cut at a word and ends with an ellipsis.
     */
    private function summarize_first_paragraph(string $content, int $max_length): string
    {
        // Classic-editor content only gets paragraph tags when WordPress displays it.
        $content = str_replace([self::SEO_CHANGE_COMMENT_START, self::SEO_CHANGE_COMMENT_END], ' ', $content);
        $content = wpautop($content);
        if (!preg_match_all('/<p\b[^>]*>(.*?)<\/p>/is', $content, $matches)) {
            $matches = [1 => [$content]];
        }
        foreach ($matches[1] as $paragraph_html) {
            // Editors often leave non-breaking spaces between sentences; treat them as spaces.
            $text = html_entity_decode(wp_strip_all_tags((string) $paragraph_html, true), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
            if ($this->string_length($text) < 40) {
                continue;
            }
            $summary = '';
            $sentences = preg_split('/(?<=[.!?])\s+/', $text);
            foreach (is_array($sentences) ? $sentences : [$text] as $sentence) {
                $candidate = $summary === '' ? $sentence : $summary . ' ' . $sentence;
                if ($this->string_length($candidate) > $max_length) {
                    break;
                }
                $summary = $candidate;
            }
            if ($summary === '') {
                $summary = rtrim($this->trim_text_to_max_length($text, $max_length - 1), " ,;:-") . '…';
            }
            return $summary;
        }
        return '';
    }

    private function trim_text_to_max_length(string $text, int $max_length): string
    {
        $normalized = preg_replace('/\s+/', ' ', trim($text));
        if (!is_string($normalized)) {
            $normalized = '';
        }
        if ($normalized === '') {
            return '';
        }
        if ($this->string_length($normalized) <= $max_length) {
            return $normalized;
        }

        $trimmed = trim((string) $this->string_substr($normalized, 0, $max_length));
        $trimmed = preg_replace('/\s+\S*$/', '', $trimmed);
        if (!is_string($trimmed) || trim($trimmed) === '') {
            return trim((string) $this->string_substr($normalized, 0, $max_length));
        }

        return trim($trimmed);
    }

    private function string_length(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return (int) mb_strlen($value);
        }

        return (int) strlen($value);
    }

    private function string_substr(string $value, int $start, int $length): string
    {
        if (function_exists('mb_substr')) {
            return (string) mb_substr($value, $start, $length);
        }

        return (string) substr($value, $start, $length);
    }
    private function build_billing_settings_return_url(string $billing_state): string
    {
        $normalized_state = sanitize_key($billing_state);
        if ($normalized_state === '') {
            $normalized_state = 'portal';
        }

        return add_query_arg(
            [
                'page' => 'icap-seo',
                'tab' => 'account',
                'billing' => $normalized_state,
            ],
            admin_url('admin.php')
        );
    }

    private function build_ai_credit_checkout_return_url(string $billing_state): string
    {
        $normalized_state = sanitize_key($billing_state);
        if ($normalized_state === '') {
            $normalized_state = 'ai_credit_cancel';
        }

        return add_query_arg(
            [
                'page' => 'icap-seo',
                'tab' => 'overview',
                'billing' => $normalized_state,
            ],
            admin_url('admin.php')
        );
    }

    private function build_google_connect_return_url(): string
    {
        // No extra query arg needed here (unlike the billing return URLs above) - the
        // backend's own OAuth callback appends google_connected=1 or
        // google_connect_error=<code> itself once the flow resolves.
        return add_query_arg(
            [
                'page' => 'icap-seo',
                'tab' => 'account',
            ],
            admin_url('admin.php')
        );
    }

    private function extract_error_code(array $result): string
    {
        if (isset($result['error']['code']) && is_string($result['error']['code'])) {
            return $result['error']['code'];
        }

        return '';
    }

    /**
     * Content Detail's sub-tabs (Recommendations/AI Drafts/History) are tracked via
     * a detail_tab query arg the view reads independently of the notice system - a
     * form submitted from the AI Drafts tab must carry a detail_tab hidden field so
     * this can echo it back, otherwise every redirect silently drops back to the
     * default Recommendations tab regardless of which sub-tab the action actually
     * happened on. Handled centrally here (not per call site) so any future
     * content-detail form gets this for free just by including the hidden field.
     */
    private function remember_ai_change(int $post_id, string $generator, array $change): void
    {
        set_transient(
            self::LAST_AI_CHANGE_TRANSIENT_PREFIX . get_current_user_id(),
            array_merge($change, ['post_id' => $post_id, 'generator' => $generator]),
            self::LAST_AI_CHANGE_TTL
        );
    }

    /**
     * The change the current admin just published on this post, if any.
     *
     * @return array{generator: string, html?: string, paragraphs?: array}|null
     */
    public function last_ai_change_for_post(int $post_id): ?array
    {
        $change = get_transient(self::LAST_AI_CHANGE_TRANSIENT_PREFIX . get_current_user_id());
        if (!is_array($change) || $post_id <= 0 || (int) ($change['post_id'] ?? 0) !== $post_id) {
            return null;
        }
        return $change;
    }

    private function redirect_with_notice(string $notice_code, string $tab, array $extra_query_args = []): void
    {
        // A suspended site gets account_suspended from nearly every service route.
        // Whatever the action was, say that plainly instead of that action's
        // generic "failed" message.
        if ($this->service_client->last_error_code() === 'account_suspended') {
            $notice_code = 'account_suspended';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- detail_tab is a hidden field on nonce-protected forms; every caller runs check_admin_referer() before reaching this helper.
        $posted_detail_tab = isset($_POST['detail_tab']) ? sanitize_key((string) wp_unslash($_POST['detail_tab'])) : '';
        $extra_query_args = array_filter(
            array_merge(['detail_tab' => $posted_detail_tab], $extra_query_args),
            static fn($value): bool => is_string($value) && $value !== ''
        );
        $url = add_query_arg(
            array_merge(
                [
                    'page' => 'icap-seo',
                    'tab' => $tab,
                    self::NOTICE_QUERY_KEY => $notice_code,
                ],
                $extra_query_args
            ),
            admin_url('admin.php')
        );
        // Lands back on the panel the form was in, not the top of the page.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- same nonce-protected forms as detail_tab above.
        $return_to = isset($_POST['return_to']) ? sanitize_key((string) wp_unslash($_POST['return_to'])) : '';
        if (strpos($return_to, 'icap-seo-') === 0) {
            $url .= '#' . $return_to;
        }

        wp_safe_redirect($url);
        exit;
    }
}

