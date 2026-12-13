<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once ICAP_SEO_PLUGIN_DIR . 'includes/class-icap-seo-service-client.php';
require_once ICAP_SEO_PLUGIN_DIR . 'includes/class-icap-seo-output.php';
require_once ICAP_SEO_PLUGIN_DIR . 'includes/class-icap-seo-editor-panel.php';
require_once ICAP_SEO_PLUGIN_DIR . 'includes/class-icap-seo-local-checks.php';
require_once ICAP_SEO_PLUGIN_DIR . 'admin/class-icap-seo-admin.php';

class ICap_SEO_Plugin
{
    private ICap_SEO_Admin $admin;
    private ICap_SEO_Output $output;
    private ICap_SEO_Editor_Panel $editor_panel;
    private ICap_SEO_Service_Client $service_client;

    public function __construct()
    {
        $service_client = new ICap_SEO_Service_Client();
        $this->service_client = $service_client;
        $this->admin = new ICap_SEO_Admin($service_client);
        $this->output = new ICap_SEO_Output();
        $this->editor_panel = new ICap_SEO_Editor_Panel($this->output, $service_client);
    }
    public function run(): void
    {
        add_action('admin_menu', [$this, 'register_admin']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('rest_api_init', [$this, 'register_rest_routes']);
        add_action('wp_dashboard_setup', [$this->admin, 'register_dashboard_widget']);
        $this->output->register();
        $this->editor_panel->register();
        add_action('template_redirect', [$this, 'maybe_apply_redirect'], 1);
        add_action('template_redirect', [$this, 'serve_indexnow_key_file'], 1);
        add_action('template_redirect', [$this, 'serve_llms_txt'], 1);
        add_action('template_redirect', [$this, 'maybe_log_404'], 5);
        add_action('save_post', [$this, 'ping_indexnow_on_publish'], 20, 3);
        add_action('save_post', ['ICap_SEO_Local_Checks', 'clear_cache_for_post']);
        // Any page or menu change can add or remove a link to another page.
        add_action('save_post', ['ICap_SEO_Local_Checks', 'clear_inbound_link_index']);
        add_action('deleted_post', ['ICap_SEO_Local_Checks', 'clear_inbound_link_index']);
        add_action('wp_update_nav_menu', ['ICap_SEO_Local_Checks', 'clear_inbound_link_index']);
        add_action('before_delete_post', [$this, 'ping_indexnow_on_delete']);
        add_action('wp_trash_post', [$this, 'ping_indexnow_on_delete']);
        add_action(ICap_SEO_Service_Client::SCAN_CONTINUATION_HOOK, [$this->service_client, 'continue_scan']);
        add_action(ICap_SEO_Service_Client::SCAN_RETRY_HOOK, [$this->service_client, 'retry_full_scan']);
        $this->admin->register_admin_actions();
        $this->admin->register_list_table_columns();
    }

    public function register_admin(): void
    {
        $this->admin->register_menu();
    }

    public function enqueue_assets(string $hook): void
    {
        if (strpos($hook, 'icap-seo') === false) {
            return;
        }

        wp_enqueue_style(
            'icap-seo-admin',
            ICAP_SEO_PLUGIN_URL . 'assets/css/admin.css',
            [],
            ICAP_SEO_VERSION
        );

        wp_enqueue_script(
            'icap-seo-admin',
            ICAP_SEO_PLUGIN_URL . 'assets/js/admin.js',
            [],
            ICAP_SEO_VERSION,
            true
        );

        wp_localize_script('icap-seo-admin', 'icapSeoAdmin', [
            'batchUrl' => esc_url_raw(rest_url('icap-seo/v1/local-checks/batch')),
            'linksUrl' => esc_url_raw(rest_url('icap-seo/v1/local-checks/links')),
            'restNonce' => wp_create_nonce('wp_rest'),
            'scanContinueUrl' => esc_url_raw(rest_url('icap-seo/v1/scan-continuation')),
        ]);
    }

    public function register_rest_routes(): void
    {
        // While the Overview is open, it calls this to keep a large full scan moving
        // (WP-Cron only runs when the site gets visits) and to show progress.
        register_rest_route('icap-seo/v1', '/scan-continuation', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => function (): WP_REST_Response {
                $this->service_client->continue_scan();
                $progress = $this->service_client->get_scan_continuation_progress();
                return new WP_REST_Response([
                    'remaining' => $progress['remaining'] ?? 0,
                    'total' => $progress['total'] ?? 0,
                    'scanned' => $progress['scanned'] ?? 0,
                ]);
            },
            'permission_callback' => static fn(): bool => current_user_can('manage_options'),
        ]);

        register_rest_route('icap-seo/v1', '/local-checks/batch', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => static function (WP_REST_Request $request): WP_REST_Response {
                return new WP_REST_Response(ICap_SEO_Local_Checks::run_batch((int) $request->get_param('offset')));
            },
            'permission_callback' => static fn(): bool => current_user_can('manage_options'),
            'args' => [
                'offset' => ['required' => false, 'type' => 'integer', 'minimum' => 0, 'default' => 0],
            ],
        ]);

        register_rest_route('icap-seo/v1', '/local-checks/links', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => static function (WP_REST_Request $request) {
                $result = ICap_SEO_Local_Checks::check_links((int) $request->get_param('post_id'));

                return $result !== null
                    ? new WP_REST_Response($result)
                    : new WP_Error('icap_seo_post_not_found', __('That page no longer exists.', 'icap-seo'), ['status' => 404]);
            },
            'permission_callback' => static fn(): bool => current_user_can('manage_options'),
            'args' => [
                'post_id' => ['required' => true, 'type' => 'integer', 'minimum' => 1],
            ],
        ]);
    }

    /**
     * Redirect targets are admin-configured (manage_options capability, validated
     * with esc_url_raw() at save time in ICap_SEO_Admin::handle_add_redirect()), so
     * the destination host is allowed explicitly for this one redirect via the
     * allowed_redirect_hosts filter. Everything else still goes through
     * wp_safe_redirect()'s default host check.
     */
    public function maybe_apply_redirect(): void
    {
        $redirects = get_option('icap_seo_redirects', []);
        if (!is_array($redirects) || empty($redirects)) {
            return;
        }

        $request_path = $this->get_current_request_path();

        foreach ($redirects as $row) {
            if (!is_array($row) || ($row['source'] ?? '') !== $request_path) {
                continue;
            }
            $target = (string) ($row['target'] ?? '');
            if ($target === '') {
                continue;
            }
            $status = ((string) ($row['type'] ?? '301')) === '302' ? 302 : 301;
            $target_host = wp_parse_url($target, PHP_URL_HOST);
            $allow_target_host = static function (array $hosts) use ($target_host): array {
                if (is_string($target_host) && $target_host !== '') {
                    $hosts[] = $target_host;
                }
                return $hosts;
            };
            add_filter('allowed_redirect_hosts', $allow_target_host);
            wp_safe_redirect($target, $status);
            exit;
        }
    }

    /**
     * IndexNow (api.indexnow.org) requires a per-site key served as a plain-text
     * file at the site root before it will accept submissions from that key -
     * this serves it without needing a rewrite-rule flush, matching how simple
     * key-verification files are commonly handled from a plugin.
     */
    private function get_or_create_indexnow_key(): string
    {
        $key = get_option('icap_seo_indexnow_key');
        if (is_string($key) && $key !== '') {
            return $key;
        }

        $key = bin2hex(random_bytes(16));
        update_option('icap_seo_indexnow_key', $key, false);

        return $key;
    }

    public function serve_indexnow_key_file(): void
    {
        if (get_option('icap_seo_indexnow_enabled', '0') !== '1') {
            return;
        }

        $key = $this->get_or_create_indexnow_key();

        if ($this->get_current_request_path() !== '/' . $key . '.txt') {
            return;
        }

        // WordPress has already marked this path a 404, and IndexNow only accepts a key
        // file served with 200.
        status_header(200);
        header('Content-Type: text/plain; charset=utf-8');
        echo esc_html($key);
        exit;
    }

    /**
     * Shared by every feature that dispatches on the current request path
     * (redirects, the IndexNow key file, llms.txt) - a single normalized
     * form (leading slash, no trailing slash except root) so all of them
     * compare against the same shape.
     */
    private function get_current_request_path(): string
    {
        $request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $path = '/' . ltrim((string) wp_parse_url($request_uri, PHP_URL_PATH), '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path;
    }

    /**
     * Fire-and-forget: IndexNow has no response we act on, and a slow/unreachable
     * endpoint must never delay the actual publish/update/delete action.
     */
    private function ping_indexnow_for_url(string $url): void
    {
        if ($url === '' || $this->output->is_another_seo_plugin_active()) {
            return;
        }
        if (get_option('icap_seo_indexnow_enabled', '0') !== '1') {
            return;
        }

        $key = $this->get_or_create_indexnow_key();
        $endpoint = 'https://api.indexnow.org/indexnow'
            . '?url=' . rawurlencode($url)
            . '&key=' . rawurlencode($key)
            . '&keyLocation=' . rawurlencode(home_url('/' . $key . '.txt'));

        wp_remote_get($endpoint, [
            'timeout' => 3,
            'blocking' => false,
        ]);
    }

    public function ping_indexnow_on_publish(int $post_id, WP_Post $post, bool $update): void
    {
        unset($update);
        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
            return;
        }
        if ($post->post_status !== 'publish' || !in_array($post->post_type, ['post', 'page'], true)) {
            return;
        }

        $url = get_permalink($post);
        if (is_string($url)) {
            $this->ping_indexnow_for_url($url);
        }
    }

    public function ping_indexnow_on_delete(int $post_id): void
    {
        $post = get_post($post_id);
        if (!$post instanceof WP_Post || $post->post_status !== 'publish' || !in_array($post->post_type, ['post', 'page'], true)) {
            return;
        }

        $url = get_permalink($post);
        if (is_string($url)) {
            $this->ping_indexnow_for_url($url);
        }
    }

    /**
     * llms.txt (emerging convention, not an official standard) - a plain-text
     * map of a site's key content for AI assistants/crawlers, analogous to
     * robots.txt. Generated on request rather than cached, so it always
     * reflects current published content; reuses the same request-path
     * dispatch as the IndexNow key file and the same description-resolution
     * helper as the meta/social tags.
     */
    public function serve_llms_txt(): void
    {
        if ($this->get_current_request_path() !== '/llms.txt' || $this->output->is_another_seo_plugin_active()) {
            return;
        }

        $site_name = get_bloginfo('name');
        $tagline = get_bloginfo('description');

        $lines = ['# ' . $site_name];
        if ($tagline !== '') {
            $lines[] = '';
            $lines[] = '> ' . $tagline;
        }
        $lines[] = '';
        $lines[] = '## Pages';
        $lines[] = '';

        $posts = get_posts([
            'post_type' => ['page', 'post'],
            'post_status' => 'publish',
            'has_password' => false,
            'posts_per_page' => 50,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);
        foreach ($posts as $listed_post) {
            $listed_title = trim((string) $listed_post->post_title);
            if ($listed_title === '') {
                continue;
            }
            $listed_url = get_permalink($listed_post);
            $listed_description = $this->output->get_effective_meta_description($listed_post, 120);
            $line = '- [' . $listed_title . '](' . $listed_url . ')';
            if ($listed_description !== '') {
                $line .= ': ' . $listed_description;
            }
            $lines[] = $line;
        }

        // Plain-text response, not HTML - esc_html() would corrupt the file's own
        // markdown-style "> " blockquote marker (into "&gt; ") and double-encode any
        // "&"/quotes already present in real titles/descriptions. No injection risk
        // to escape against: Content-Type is already sent, and post titles can't
        // contain newlines to fake extra lines.
        // WordPress has already marked this path a 404; crawlers skip files served that way.
        status_header(200);
        header('Content-Type: text/plain; charset=utf-8');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain response; HTML escaping would corrupt the markdown output (see comment above).
        echo implode("\n", $lines);
        exit;
    }

    /**
     * A lightweight 404 log (icap_seo_404_log option, capped at 200 rows,
     * evicting the oldest by last-seen when full) so the Redirects tab can
     * surface real broken links to fix instead of requiring the user to
     * already know what's missing. Only counts genuine WordPress 404s that
     * reach this point - a request this plugin's own redirect/IndexNow/
     * llms.txt handlers already served above never reaches here, since each
     * of those exits immediately on a match.
     */
    public function maybe_log_404(): void
    {
        if (!is_404() || is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return;
        }

        $path = $this->get_current_request_path();
        if ($path === '/') {
            return;
        }

        // Any visitor can trigger a 404, so cap log writes per minute; a bot probing
        // random URLs otherwise turns into one options-table write per request.
        $window = (int) floor(time() / 60);
        $rate = get_option('icap_seo_404_log_rate', []);
        $writes = is_array($rate) && (int) ($rate['window'] ?? 0) === $window ? (int) ($rate['writes'] ?? 0) : 0;
        if ($writes >= 30) {
            return;
        }

        $log = get_option('icap_seo_404_log', []);
        if (!is_array($log)) {
            $log = [];
        }

        $now = gmdate('c');
        $found = false;
        foreach ($log as &$row) {
            if (is_array($row) && ($row['path'] ?? '') === $path) {
                $row['hits'] = (int) ($row['hits'] ?? 0) + 1;
                $row['last_seen'] = $now;
                $found = true;
                break;
            }
        }
        unset($row);

        if (!$found) {
            $referrer = wp_get_referer();
            $log[] = [
                'path' => $path,
                'hits' => 1,
                'last_seen' => $now,
                'referrer' => is_string($referrer) ? $referrer : '',
            ];
        }

        if (count($log) > 200) {
            usort($log, static fn($a, $b): int => strcmp((string) ($a['last_seen'] ?? ''), (string) ($b['last_seen'] ?? '')));
            $log = array_slice($log, count($log) - 200);
        }

        update_option('icap_seo_404_log', $log, false);
        update_option('icap_seo_404_log_rate', ['window' => $window, 'writes' => $writes + 1], false);
    }
}
