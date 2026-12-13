<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- this is a template included from the render method in class-icap-seo-admin.php; its variables are method-scoped, not true globals.
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('icap_seo_meter_hue')) {
    // Maps a 0-100 value onto a red->green hue: flat red at/below
    // $red_below, flat green at/above $green_at, interpolated between.
    function icap_seo_meter_hue(int $percent, int $red_below = 50, int $green_at = 90): int
    {
        $percent = max(0, min(100, $percent));
        if ($percent <= $red_below) {
            $hue = 0;
        } elseif ($percent >= $green_at) {
            $hue = 120;
        } else {
            $hue = (($percent - $red_below) / max(1, ($green_at - $red_below))) * 120;
        }
        return (int) round($hue);
    }
}

if (!function_exists('icap_seo_meter_color')) {
    function icap_seo_meter_color(int $percent, int $red_below = 50, int $green_at = 90): string
    {
        return sprintf('hsl(%d, 70%%, 45%%)', icap_seo_meter_hue($percent, $red_below, $green_at));
    }
}

if (!function_exists('icap_seo_meter_gradient')) {
    // Builds a conic-gradient spanning the full red->green hue range
    // (0-100), so the ring always shows where the current value sits
    // on the whole scale. The segment above $filled_percent is kept
    // at the same hue but faded (lower alpha) so it reads as unfilled.
    function icap_seo_meter_gradient(int $filled_percent, int $red_below = 50, int $green_at = 90): string
    {
        $filled_percent = max(0, min(100, $filled_percent));
        $stops = range(0, 100, 5);
        if (!in_array($filled_percent, $stops, true)) {
            $stops[] = $filled_percent;
            sort($stops);
        }
        $segments = [];
        foreach ($stops as $stop) {
            $hue = icap_seo_meter_hue($stop, $red_below, $green_at);
            $alpha = $stop <= $filled_percent ? 1 : 0.2;
            $segments[] = sprintf('hsla(%d, 70%%, 45%%, %s) %d%%', $hue, rtrim(rtrim(sprintf('%.2f', $alpha), '0'), '.'), $stop);
        }
        return 'conic-gradient(' . implode(', ', $segments) . ')';
    }
}

if (!function_exists('icap_seo_score_band_colors')) {
    // Thin wrappers around ICap_SEO_Admin's canonical score-band palette
    // (always loaded, unlike this file) so every score display on this page
    // stays in sync with the Dashboard Home widget and editor panels.
    function icap_seo_score_band_colors(): array
    {
        return ICap_SEO_Admin::score_band_colors();
    }
}

if (!function_exists('icap_seo_score_band')) {
    function icap_seo_score_band(int $percent): string
    {
        return ICap_SEO_Admin::score_band($percent);
    }
}

if (!function_exists('icap_seo_score_color')) {
    // Fill color (ring/bar/swatch) - light, not meant for text on white.
    function icap_seo_score_color(int $percent): string
    {
        return ICap_SEO_Admin::score_color($percent);
    }
}

if (!function_exists('icap_seo_score_text_color')) {
    // Readable variant for a score number/label sitting directly on white.
    function icap_seo_score_text_color(int $percent): string
    {
        return ICap_SEO_Admin::score_text_color($percent);
    }
}

if (!function_exists('icap_seo_score_gradient')) {
    // Progress-ring version of icap_seo_score_color: a flat band color filled
    // from 0% to the score and faded past it, same pattern already used for
    // the AI Credits Remaining ring.
    function icap_seo_score_gradient(int $percent): string
    {
        $percent = max(0, min(100, $percent));
        $color = icap_seo_score_color($percent);
        return sprintf('conic-gradient(%s 0%% %d%%, #e5e5e5 %d%% 100%%)', $color, $percent, $percent);
    }
}

if (!function_exists('icap_seo_sparkline_points')) {
    // Plots one series (min->max, not zero-based - a sparkline's job is to show shape/
    // trend over the window, not compare to an absolute zero the way a bar chart does)
    // into SVG coordinates for the SEO Performance tab's small-multiples row. One series
    // per chart by design - see icap-seo/dataviz guidance on never combining
    // differently-scaled metrics (clicks vs. CTR vs. position) onto one shared axis.
    function icap_seo_sparkline_points(array $daily, string $value_key, int $width, int $height, int $pad_x, int $pad_top, int $pad_bottom): array
    {
        $values = [];
        foreach ($daily as $row) {
            $values[] = isset($row[$value_key]) ? (float) $row[$value_key] : 0.0;
        }
        $count = count($values);
        if ($count === 0) {
            return [];
        }
        $min = min($values);
        $max = max($values);
        $range = $max - $min;
        $plot_width = max(1, $width - ($pad_x * 2));
        $plot_height = max(1, $height - $pad_top - $pad_bottom);

        $points = [];
        foreach ($values as $index => $value) {
            $x = $count > 1
                ? $pad_x + ($plot_width * ($index / ($count - 1)))
                : $pad_x + ($plot_width / 2);
            $y = $range > 0
                ? $pad_top + $plot_height - ((($value - $min) / $range) * $plot_height)
                : $pad_top + ($plot_height / 2);
            $points[] = ['x' => round($x, 1), 'y' => round($y, 1), 'value' => $value];
        }
        return $points;
    }
}

if (!function_exists('icap_seo_sparkline_path')) {
    function icap_seo_sparkline_path(array $points): string
    {
        $segments = [];
        foreach ($points as $index => $point) {
            $segments[] = ($index === 0 ? 'M' : 'L') . $point['x'] . ',' . $point['y'];
        }
        return implode(' ', $segments);
    }
}

if (!function_exists('icap_seo_friendly_layer_names')) {
    // Maps raw backend scan-layer names to the same category labels used in
    // the Overview tab's feature summary, so scan-coverage text reads
    // consistently across tabs. Layers that share one Overview bullet
    // (robots/crawler policy + security headers) collapse into it.
    function icap_seo_friendly_layer_names(array $raw_names): array
    {
        $map = [
            'Robots and crawler policy' => __('Crawlability & security', 'icap-seo'),
            'Security headers' => __('Crawlability & security', 'icap-seo'),
            'Content quality and readability' => __('Content quality & readability', 'icap-seo'),
            'Structured data schema' => __('Structured data', 'icap-seo'),
            'Internal and broken links' => __('Internal & external links', 'icap-seo'),
        ];
        $friendly = array_map(
            static fn(string $raw_name): string => $map[$raw_name] ?? $raw_name,
            $raw_names
        );
        return array_values(array_unique($friendly));
    }
}

if (!function_exists('icap_seo_render_sortable_th')) {
    // Renders one <th> using WordPress's own native sortable-column markup/classes
    // (manage-column/sortable/sorted/sorting-indicators) - the same structure
    // WP_List_Table itself emits, so the up/down triangle is drawn by wp-admin's
    // already-loaded bundled CSS (list-tables.css, part of the global wp-admin
    // stylesheet), not a custom asset or styling. $desc_first controls which
    // direction clicking an unsorted column applies first (and which faint arrow
    // shows before it's clicked) - true for numeric/metric columns where "biggest
    // first" is the useful default, false for text/position columns where "A-Z" or
    // "best (lowest) first" is.
    function icap_seo_render_sortable_th(string $label, bool $is_sorted, string $current_order, bool $desc_first, string $href): void
    {
        $classes = ['manage-column'];
        if ($is_sorted) {
            $classes[] = 'sorted';
            $classes[] = $current_order;
        } else {
            $classes[] = 'sortable';
            $classes[] = $desc_first ? 'asc' : 'desc';
        }
        ?>
        <th scope="col" class="<?php echo esc_attr(implode(' ', $classes)); ?>"<?php echo $is_sorted ? ' aria-sort="' . esc_attr($current_order === 'asc' ? 'ascending' : 'descending') . '"' : ''; ?>>
            <a href="<?php echo esc_url($href); ?>">
                <span><?php echo esc_html($label); ?></span>
                <span class="sorting-indicators">
                    <span class="sorting-indicator asc" aria-hidden="true"></span>
                    <span class="sorting-indicator desc" aria-hidden="true"></span>
                </span>
            </a>
        </th>
        <?php
    }
}

if (!function_exists('icap_seo_render_premium_panel')) {
    // Shown where a Premium feature (full-site scans and scores) would be. Points a
    // site to Billing and an unregistered one to registration, both on the Account tab,
    // since a Premium subscription is attached to a registered site.
    function icap_seo_render_premium_panel(string $message, bool $is_registered): void
    {
        $upgrade_url = $is_registered
            ? add_query_arg(['page' => 'icap-seo', 'tab' => 'account'], admin_url('admin.php')) . '#icap-seo-billing'
            : add_query_arg(['page' => 'icap-seo', 'tab' => 'account'], admin_url('admin.php'));
        ?>
        <div class="icap-seo-panel icap-seo-premium-panel">
            <p><strong><?php esc_html_e('Premium feature', 'icap-seo'); ?></strong> &mdash; <?php echo esc_html($message); ?></p>
            <p><a class="button button-primary" href="<?php echo esc_url($upgrade_url); ?>"><?php echo $is_registered ? esc_html__('Upgrade to Premium', 'icap-seo') : esc_html__('Register to connect', 'icap-seo'); ?></a></p>
        </div>
        <?php
    }
}

if (!function_exists('icap_seo_render_connect_button')) {
    // Shown on the Overview tiles that aren't connected yet. Both labels lead to the
    // Account tab: an unregistered site registers there, a registered one connects Google.
    function icap_seo_render_connect_button(bool $is_registered): void
    {
        $account_url = add_query_arg(['page' => 'icap-seo', 'tab' => 'account'], admin_url('admin.php'));
        ?>
        <p class="icap-seo-card-action"><a class="button button-primary" href="<?php echo esc_url($account_url); ?>"><?php echo $is_registered ? esc_html__('Connect Google', 'icap-seo') : esc_html__('Register to connect', 'icap-seo'); ?></a></p>
        <?php
    }
}

if (!function_exists('icap_seo_format_credits')) {
    // Whole balances read as before ("25"); metered balances show two decimals ("24.87").
    function icap_seo_format_credits(float $credits): string
    {
        if (abs($credits - round($credits)) < 0.00005) {
            return number_format_i18n((int) round($credits));
        }
        // Round down so a balance never shows more than is there (0.005 reads 0.00, not 0.01).
        return number_format_i18n(floor($credits * 100 + 0.00001) / 100, 2);
    }
}

if (!function_exists('icap_seo_ai_credit_cost_text')) {
    // What one AI action costs, in the words the service's pricing allows: a fixed price,
    // or a typical charge when actions are metered from real AI cost.
    function icap_seo_ai_credit_cost_text(array $pricing, string $generator, int $fixed_credits): string
    {
        $estimate = isset($pricing['estimates'][$generator]) ? (float) $pricing['estimates'][$generator] : 0.0;
        if (!empty($pricing['metered']) && $estimate > 0) {
            /* translators: %s: typical number of AI credits, e.g. 0.16 */
            return sprintf(__('Usually about %s AI credits.', 'icap-seo'), icap_seo_format_credits($estimate));
        }
        $credits = $estimate > 0 ? (int) round($estimate) : $fixed_credits;
        /* translators: %d: number of AI credits */
        return sprintf(_n('Uses %d AI credit.', 'Uses %d AI credits.', $credits, 'icap-seo'), $credits);
    }
}

if (!function_exists('icap_seo_ai_actions_left')) {
    // Rough count of AI actions a metered balance still covers, from the median typical
    // charge across actions. Null when pricing is fixed or no estimates are known yet.
    function icap_seo_ai_actions_left(array $pricing, float $credits): ?int
    {
        if (empty($pricing['metered']) || empty($pricing['estimates'])) {
            return null;
        }
        $estimates = array_values(array_filter(array_map('floatval', $pricing['estimates']), static function ($value) {
            return $value > 0;
        }));
        if (empty($estimates)) {
            return null;
        }
        sort($estimates);
        $median = $estimates[intdiv(count($estimates), 2)];
        return (int) floor($credits / $median);
    }
}

if (!function_exists('icap_seo_ai_action_catalog')) {
    // Every AI action, in the order the AI Improvements tab shows them. 'codes' are the
    // findings it fixes (empty = runs on any page); 'tab' is where it runs: the Fixes tab
    // writes these with AI on Premium, the AI Improvements tab drafts the rest for review.
    // 'credits' is the fixed price, used until the service reports metered estimates.
    function icap_seo_ai_action_catalog(): array
    {
        return [
            'page_title' => [
                'label' => __('Title', 'icap-seo'),
                'benefit' => __('A title written for searchers, sized to show in full on Google.', 'icap-seo'),
                'codes' => ['title_length_out_of_range', 'missing_title_tag'],
                'tab' => 'recommendations',
                'icon' => 'title',
                'credits' => 1,
            ],
            'meta_description' => [
                'label' => __('Meta description', 'icap-seo'),
                'benefit' => __('A search snippet that sums up the page and earns the click.', 'icap-seo'),
                'codes' => ['missing_meta_description', 'meta_description_length_out_of_range'],
                'tab' => 'recommendations',
                'icon' => 'snippet',
                'credits' => 1,
            ],
            'heading_outline' => [
                'label' => __('Headings', 'icap-seo'),
                'benefit' => __('Section headings that break up long text, so readers and Google can scan it.', 'icap-seo'),
                'codes' => ['limited_heading_structure'],
                'tab' => 'recommendations',
                'icon' => 'headings',
                'credits' => 2,
            ],
            'internal_links' => [
                'label' => __('Internal links', 'icap-seo'),
                'benefit' => __('Links to your related pages, so visitors stay and Google finds them.', 'icap-seo'),
                'codes' => ['low_internal_linking', 'no_links_detected'],
                'tab' => 'recommendations',
                'icon' => 'links',
                'credits' => 2,
            ],
            'image_alt_text' => [
                'label' => __('Image alt text', 'icap-seo'),
                'benefit' => __('Descriptions of each image, for screen readers and image search.', 'icap-seo'),
                'codes' => ['images_missing_alt'],
                'tab' => 'recommendations',
                'icon' => 'image',
                'credits' => 6,
            ],
            'content_depth' => [
                'label' => __('Expanded content', 'icap-seo'),
                'benefit' => __('New paragraphs that fill out a thin page, drafted for you to review.', 'icap-seo'),
                'codes' => ['thin_content', 'no_visible_content', 'insufficient_content_depth', 'content_depth_improvement'],
                'tab' => 'ai-drafts',
                'icon' => 'expand',
                'credits' => 4,
            ],
            'readability_rewrite' => [
                'label' => __('Readability rewrite', 'icap-seo'),
                'benefit' => __('Long, dense paragraphs rewritten in plainer words, so visitors keep reading.', 'icap-seo'),
                'codes' => ['readability_score_low'],
                'tab' => 'ai-drafts',
                'icon' => 'readability',
                'credits' => 5,
            ],
            'spelling_grammar' => [
                'label' => __('Spelling & grammar', 'icap-seo'),
                'benefit' => __('Typos and grammar slips found and corrected, on any page, any time.', 'icap-seo'),
                'codes' => [],
                'tab' => 'ai-drafts',
                'icon' => 'spelling',
                'credits' => 3,
            ],
        ];
    }
}

if (!function_exists('icap_seo_ai_actions_for_issues')) {
    // The AI actions that would fix any of these open findings, in catalog order.
    function icap_seo_ai_actions_for_issues(array $issue_codes): array
    {
        $matched = [];
        foreach (icap_seo_ai_action_catalog() as $generator => $action) {
            if (!empty($action['codes']) && !empty(array_intersect($action['codes'], $issue_codes))) {
                $matched[] = $generator;
            }
        }
        return $matched;
    }
}

if (!function_exists('icap_seo_render_just_changed_paragraphs')) {
    // The before/after of paragraphs an AI action just published, highlighted.
    function icap_seo_render_just_changed_paragraphs(?array $change, string $permalink, string $heading): void
    {
        $paragraphs = $change !== null && isset($change['paragraphs']) && is_array($change['paragraphs']) ? $change['paragraphs'] : [];
        if (empty($paragraphs)) {
            return;
        }
        ?>
        <div>
            <?php if ($heading !== '' || $permalink !== '') : ?>
                <p><strong><?php echo esc_html($heading); ?></strong>
                <?php if ($permalink !== '') : ?>
                    <a href="<?php echo esc_url($permalink); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('View the page', 'icap-seo'); ?></a>
                <?php endif; ?></p>
            <?php endif; ?>
            <?php foreach ($paragraphs as $paragraph) : ?>
                <div class="icap-seo-just-changed-pair">
                    <p><strong><?php esc_html_e('Before:', 'icap-seo'); ?></strong> <del><?php echo esc_html((string) ($paragraph['before'] ?? '')); ?></del></p>
                    <p><strong><?php esc_html_e('Now:', 'icap-seo'); ?></strong> <ins><?php echo esc_html((string) ($paragraph['after'] ?? '')); ?></ins></p>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }
}

if (!function_exists('icap_seo_sitemap_findings')) {
    // Compares the sitemaps Search Console has on file with this site's own sitemap.
    // Returns ['site_sitemap' => url|'', 'submitted' => bool, 'problems' => [message, ...]],
    // or null when Google's list isn't known.
    function icap_seo_sitemap_findings($gsc_sitemaps): ?array
    {
        if (!is_array($gsc_sitemaps)) {
            return null;
        }
        $site_sitemap = function_exists('get_sitemap_url') ? (string) get_sitemap_url('index') : '';
        $normalize = static fn(string $url): string => strtolower(untrailingslashit(preg_replace('#^https?://#i', '', $url)));
        $site_key = $site_sitemap !== '' ? $normalize($site_sitemap) : '';
        $submitted = false;
        $problems = [];
        foreach ($gsc_sitemaps as $entry) {
            $path = (string) ($entry['path'] ?? '');
            $is_site_sitemap = $site_key !== '' && $normalize($path) === $site_key;
            $submitted = $submitted || $is_site_sitemap;
            if ((int) ($entry['errors'] ?? 0) > 0) {
                $problems[] = $is_site_sitemap || $site_key === ''
                    ? sprintf(
                        /* translators: 1: sitemap URL, 2: number of errors */
                        _n('Google reports %2$d error reading %1$s. Open it in Search Console to see what Google couldn\'t read.', 'Google reports %2$d errors reading %1$s. Open it in Search Console to see what Google couldn\'t read.', (int) $entry['errors'], 'icap-seo'),
                        $path,
                        (int) $entry['errors']
                    )
                    : sprintf(
                        /* translators: 1: old sitemap URL, 2: this site's sitemap URL */
                        __('Google can\'t read %1$s, an old sitemap this site no longer has. Remove it in Search Console; your sitemap is %2$s.', 'icap-seo'),
                        $path,
                        $site_sitemap
                    );
            }
        }
        if ($site_sitemap !== '' && !$submitted) {
            $problems[] = sprintf(
                /* translators: %s: this site's sitemap URL */
                __('Your sitemap, %s, isn\'t submitted to Google. Submit it in Search Console so Google finds every page.', 'icap-seo'),
                $site_sitemap
            );
        }
        return ['site_sitemap' => $site_sitemap, 'submitted' => $submitted, 'problems' => $problems];
    }
}

if (!function_exists('icap_seo_indexing_guidance')) {
    // What a Google Search Console coverage state means for this page, and which of the
    // plugin's fixes help. Google sends the state as display text, so it's matched on
    // phrases. 'fixes' keys: content_depth, internal_links, title_meta, redirect.
    // 'indexed' => true means there's nothing to fix.
    function icap_seo_indexing_guidance(string $coverage_state): array
    {
        $state = strtolower($coverage_state);
        $rules = [
            ['crawled - currently not indexed', false, ['content_depth', 'internal_links', 'title_meta'], __('Google read this page but decided not to add it to search results, usually because it looks thin or too similar to other pages. Make the page more useful, then ask Google to index it again.', 'icap-seo')],
            ['discovered - currently not indexed', false, ['internal_links', 'content_depth'], __('Google knows this page exists but hasn\'t read it yet. Links from your other pages and stronger content help Google decide it\'s worth reading.', 'icap-seo')],
            ['soft 404', false, ['content_depth', 'redirect'], __('The page loads, but Google thinks it looks empty or like an error page. Add real content, or redirect it if the page is gone.', 'icap-seo')],
            ['not found', false, ['redirect'], __('Google got a "not found" (404) error for this address. If the page moved, redirect the old address to its new one.', 'icap-seo')],
            ['indexed, though blocked by robots.txt', false, [], __('The page is in search results, but robots.txt stops Google from reading it, so its listing may show no description. Remove the robots.txt rule that blocks it.', 'icap-seo')],
            ['page indexed without content', false, [], __('The page is in search results, but Google couldn\'t read its content. Check the page doesn\'t rely on content that only loads in the browser.', 'icap-seo')],
            ['noindex', false, [], __('The page tells search engines not to index it. If that isn\'t intended, check Settings > Reading ("Discourage search engines") and any other SEO plugin\'s settings for this page.', 'icap-seo')],
            ['robots.txt', false, [], __('Your robots.txt file stops Google from reading this page. Remove the rule that blocks it if the page should be in search.', 'icap-seo')],
            ['page with redirect', false, [], __('This address redirects to another page, so Google indexes the destination instead. That\'s expected. Make sure your links point at the destination.', 'icap-seo')],
            ['redirect error', false, [], __('Google couldn\'t follow this page\'s redirect: it loops, is too long, or points at a bad address. Check the redirect on the Redirects tab or your server.', 'icap-seo')],
            ['alternate page with proper canonical', true, [], __('This page points Google at another version as the main one, and Google agreed. Nothing to fix.', 'icap-seo')],
            ['duplicate without user-selected canonical', false, [], __('Google sees this page as a copy of another and picked a different one to show. Make this page clearly different, or point it at the main version.', 'icap-seo')],
            ['google chose different canonical', false, [], __('This page names itself as the main version, but Google picked another page instead. Make the content more distinct, or point this page at the one Google chose.', 'icap-seo')],
            ['server error', false, [], __('Your server returned an error when Google tried to read this page. Check with your host if it keeps happening.', 'icap-seo')],
            ['unauthorized', false, [], __('The page asks for a login, so Google can\'t read it. Make it public if it should be in search.', 'icap-seo')],
            ['forbidden', false, [], __('Your server refused Google access to this page (403). A security plugin or firewall may be blocking Google.', 'icap-seo')],
            ['4xx', false, [], __('Your server returned an error when Google tried to read this page. Check the page loads for logged-out visitors.', 'icap-seo')],
            ['removal tool', false, [], __('This page was hidden with Search Console\'s Removals tool. Cancel the request in Search Console if it should come back.', 'icap-seo')],
            ['unknown to google', false, ['internal_links'],__('Google hasn\'t found this page yet. Link to it from your other pages, then ask Google to index it.', 'icap-seo')],
            ['indexed', true, [], __('This page is in Google\'s search results.', 'icap-seo')],
        ];
        foreach ($rules as [$phrase, $indexed, $fixes, $meaning]) {
            if (strpos($state, $phrase) !== false) {
                return ['indexed' => $indexed, 'fixes' => $fixes, 'meaning' => $meaning];
            }
        }
        return ['indexed' => false, 'fixes' => [], 'meaning' => __('Open the page in Search Console for details on this status.', 'icap-seo')];
    }
}

if (!function_exists('icap_seo_ai_icon')) {
    // Line icons for the AI actions, drawn in the same 24px style as the tab icons.
    function icap_seo_ai_icon(string $name, int $size = 20): string
    {
        $paths = [
            'sparkle' => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9Z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8Z"/>',
            'title' => '<path d="M4 6h16"/><path d="M12 6v13"/><path d="M8 19h8"/>',
            'snippet' => '<rect x="3" y="4" width="18" height="16" rx="2"/><line x1="7" y1="9" x2="17" y2="9"/><line x1="7" y1="13" x2="15" y2="13"/><line x1="7" y1="16" x2="12" y2="16"/>',
            'headings' => '<path d="M5 5v14"/><path d="M13 5v14"/><path d="M5 12h8"/><path d="M17 10l2-1v10"/>',
            'links' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
            'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M21 16l-5-5-9 9"/>',
            'expand' => '<line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="10" x2="20" y2="10"/><line x1="4" y1="14" x2="12" y2="14"/><path d="M17 13v6"/><path d="M14 16h6"/>',
            'readability' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
            'spelling' => '<path d="M4 16l4-11 4 11"/><line x1="5.5" y1="12" x2="10.5" y2="12"/><polyline points="13 15 16 18 21 11"/>',
        ];
        $inner = $paths[$name] ?? $paths['sparkle'];
        return sprintf(
            '<svg viewBox="0 0 24 24" width="%1$d" height="%1$d" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%2$s</svg>',
            $size,
            $inner
        );
    }
}

if (!function_exists('icap_seo_render_register_panel')) {
    // Shown where a free-with-registration feature (Google Search Console and Google
    // Analytics reports) would be, on a site that hasn't registered with the service yet.
    function icap_seo_render_register_panel(string $message): void
    {
        $register_url = add_query_arg(['page' => 'icap-seo', 'tab' => 'account'], admin_url('admin.php'));
        ?>
        <div class="icap-seo-panel icap-seo-register-panel">
            <p><strong><?php esc_html_e('Free with registration', 'icap-seo'); ?></strong> &mdash; <?php echo esc_html($message); ?></p>
            <p><a class="button button-primary" href="<?php echo esc_url($register_url); ?>"><?php esc_html_e('Register to connect', 'icap-seo'); ?></a></p>
        </div>
        <?php
    }
}

$service_is_registered = $connection_settings['site_id'] !== '' && $connection_settings['site_token'] !== '';
$ai_credit_pricing = isset($connection_settings['ai_credit_pricing']) && is_array($connection_settings['ai_credit_pricing'])
    ? $connection_settings['ai_credit_pricing']
    : ICap_SEO_Service_Client::default_ai_credit_pricing();

$icap_seo_tabs = [
    'overview' => __('Overview', 'icap-seo'),
    'content-scores' => __('Content Scores', 'icap-seo'),
    'seo-performance' => __('SEO Performance', 'icap-seo'),
    'site-analytics' => __('Site Analytics', 'icap-seo'),
    'keywords' => __('Keywords', 'icap-seo'),
    'notifications' => __('Notifications', 'icap-seo'),
    'redirects' => __('Redirects', 'icap-seo'),
    'local-seo' => __('Local SEO', 'icap-seo'),
    'account' => __('Account', 'icap-seo'),
];

// Small line icons matching the Overview cards' visual style, shown next to
// each tab label so the tab bar reads at a glance instead of as plain text.
$tab_icons = [
    'overview' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="8" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/><rect x="13" y="13" width="8" height="8" rx="1.5"/></svg>',
    'content-scores' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6a1 1 0 0 1 1 1v1H8V4a1 1 0 0 1 1-1Z"/><path d="M8 5H6a1 1 0 0 0-1 1v13a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1h-2"/><path d="m9 12 2 2 4-4"/></svg>',
    'seo-performance' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17l6-6 4 4 8-8"/><path d="M17 7h4v4"/></svg>',
    'site-analytics' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><rect x="7" y="13" width="3" height="5"/><rect x="12" y="9" width="3" height="9"/><rect x="17" y="5" width="3" height="13"/></svg>',
    'keywords' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>',
    'notifications' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
    'redirects' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h11a4 4 0 0 1 4 4v1"/><path d="m15 4 4 4-4 4"/><path d="M20 17H9a4 4 0 0 1-4-4v-1"/><path d="m9 20-4-4 4-4"/></svg>',
    'local-seo' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>',
    'account' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
];

// Allowed markup for the hardcoded icons above, so they are escaped at output like everything else.
$tab_icon_allowed_html = [
    'svg' => ['viewbox' => true, 'width' => true, 'height' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'aria-hidden' => true],
    'path' => ['d' => true],
    'rect' => ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true],
    'circle' => ['cx' => true, 'cy' => true, 'r' => true],
    'line' => ['x1' => true, 'y1' => true, 'x2' => true, 'y2' => true],
    'polyline' => ['points' => true],
];

$notice_map = [
    'settings_saved' => ['type' => 'updated', 'message' => __('Saved.', 'icap-seo')],
    'register_success' => ['type' => 'updated', 'message' => __('This site is connected.', 'icap-seo')],
    'registration_token_missing' => ['type' => 'error', 'message' => __('Paste the token from your email, then click Connect this site.', 'icap-seo')],
    'api_base_url_missing' => ['type' => 'error', 'message' => __('Site registration failed. The iCap SEO service address is not configured.', 'icap-seo')],
    'register_failed' => ['type' => 'error', 'message' => __('That token didn\'t work. A token works once, for this site only. Check that you copied all of it, or request a new one.', 'icap-seo')],
    'register_failed_already_connected' => ['type' => 'error', 'message' => __('That token didn\'t work. A token works once, so request a new one to reconnect this site.', 'icap-seo')],
    'registration_request_submitted' => ['type' => 'updated', 'message' => __('Check your email. Click the verification link and your token will follow.', 'icap-seo')],
    'registration_request_invalid_email' => ['type' => 'error', 'message' => __('Enter a valid email address to request registration.', 'icap-seo')],
    'registration_request_failed' => ['type' => 'error', 'message' => __('Registration request failed. Check that this site can reach the iCap SEO service, then retry.', 'icap-seo')],
    'registration_request_captcha_failed' => ['type' => 'error', 'message' => __('Registration request could not be verified. Reload the page and try again.', 'icap-seo')],
    'registration_request_already_pending' => ['type' => 'error', 'message' => __('A registration request for this email is already pending. Check your inbox (including spam), or try again in a few minutes.', 'icap-seo')],
    'registration_request_disposable_email' => ['type' => 'error', 'message' => __('Please use a permanent email address to register.', 'icap-seo')],
    'registration_request_unavailable' => ['type' => 'error', 'message' => __('Registration isn\'t available for this site. Contact iCap SEO support if you think this is a mistake.', 'icap-seo')],
    'connection_ok_authenticated' => ['type' => 'updated', 'message' => __('Connection test succeeded. API and saved site credentials are valid.', 'icap-seo')],
    'connection_ok_reachable' => ['type' => 'updated', 'message' => __('Connection test reached the API. Next step: register this site to provision credentials.', 'icap-seo')],
    'connection_api_base_url_missing' => ['type' => 'error', 'message' => __('Connection test failed. The iCap SEO service address is not configured.', 'icap-seo')],
    'connection_invalid_token' => ['type' => 'error', 'message' => __('Connection test reached the service, but it rejected this site. Reconnect this site with a new token under Advanced.', 'icap-seo')],
    'connection_endpoint_not_found' => ['type' => 'error', 'message' => __('Connection test reached the service host, but the API route was not found. The service may be temporarily unavailable; retry later.', 'icap-seo')],
    'connection_unreachable' => ['type' => 'error', 'message' => __('Connection test could not reach the API. Verify network access and API availability.', 'icap-seo')],
    'connection_failed' => ['type' => 'error', 'message' => __('Connection test failed with an unexpected API response. Check logs and retry.', 'icap-seo')],
    'scan_queued' => ['type' => 'updated', 'message' => __('Scan request queued.', 'icap-seo')],
    'scan_site_busy_no_retry' => ['type' => 'warning', 'message' => __('Your site was still busy after several automatic attempts (it may be updating, under heavy load or limiting requests). Try the full scan again later.', 'icap-seo')],
    'scan_site_busy' => ['type' => 'warning', 'message' => __('Your site was busy when the scan started (it may be updating, under heavy load or limiting requests). The full scan will try again automatically in a few minutes.', 'icap-seo')],
    'scan_premium_required' => ['type' => 'error', 'message' => __('Scans from the iCap SEO service are part of Premium. The 36 on-site checks still run on every page under Content Scores, free.', 'icap-seo')],
    'content_rescan_complete' => ['type' => 'updated', 'message' => __('Page rescan completed. Recommendations refreshed from the latest scan snapshot.', 'icap-seo')],
    'content_rescan_key_missing' => ['type' => 'error', 'message' => __('Page rescan failed: content key is required.', 'icap-seo')],
    'content_rescan_not_found' => ['type' => 'error', 'message' => __('Page rescan could not find this content item via the WordPress REST API.', 'icap-seo')],
    'content_rescan_validation_error' => ['type' => 'error', 'message' => __('Page rescan failed validation. Refresh this page and retry.', 'icap-seo')],
    'content_rescan_failed' => ['type' => 'error', 'message' => __('Page rescan failed. Confirm API connectivity and retry.', 'icap-seo')],
    'payment_required' => ['type' => 'error', 'message' => __('Scan request blocked: payment is required for this site subscription. Resolve billing and retry.', 'icap-seo')],
    'subscription_required' => ['type' => 'error', 'message' => __('Scan request blocked: no active subscription is associated with this site. Activate a plan and retry.', 'icap-seo')],
    'account_suspended' => ['type' => 'error', 'message' => __('This site\'s iCap SEO account is suspended, so that request was blocked. Contact iCap SEO support to restore access.', 'icap-seo')],
    'invalid_token' => ['type' => 'error', 'message' => __('Scan request failed: this site needs reconnecting. Use Advanced on the Account tab.', 'icap-seo')],
    'rate_limited' => ['type' => 'error', 'message' => __('Scan request was rate-limited. Wait and retry.', 'icap-seo')],
    'scan_failed' => ['type' => 'error', 'message' => __('Scan request failed. Confirm site is registered and billing/auth are active.', 'icap-seo')],
    'billing_status_active' => ['type' => 'updated', 'message' => __('Billing status check: site entitlement is active.', 'icap-seo')],
    'billing_status_attention' => ['type' => 'error', 'message' => __('Billing status check: account needs billing attention (past due or grace period).', 'icap-seo')],
    'billing_status_blocked' => ['type' => 'error', 'message' => __('Billing status check: account is blocked (canceled or suspended).', 'icap-seo')],
    'billing_status_not_configured' => ['type' => 'error', 'message' => __('Billing status check requires site registration credentials. Register this site first.', 'icap-seo')],
    'billing_status_unknown' => ['type' => 'error', 'message' => __('Billing status check returned an unknown entitlement state.', 'icap-seo')],
    'billing_status_unavailable' => ['type' => 'error', 'message' => __('Billing status check failed. Confirm API availability and retry.', 'icap-seo')],
    'billing_checkout_not_configured' => ['type' => 'error', 'message' => __('Billing checkout requires site registration credentials. Register this site first.', 'icap-seo')],
    'billing_checkout_misconfigured' => ['type' => 'error', 'message' => __('Billing checkout is not fully configured yet. Confirm price/URLs and retry.', 'icap-seo')],
    'billing_checkout_unavailable' => ['type' => 'error', 'message' => __('Billing checkout is temporarily unavailable. Please retry shortly.', 'icap-seo')],
    'billing_checkout_failed' => ['type' => 'error', 'message' => __('Billing checkout request failed. Confirm API and billing settings, then retry.', 'icap-seo')],
    'billing_checkout_returned' => ['type' => 'updated', 'message' => __('Checkout completed. Run Check Billing Status to confirm entitlement update.', 'icap-seo')],
    'billing_checkout_cancelled' => ['type' => 'error', 'message' => __('Checkout was canceled before completion.', 'icap-seo')],
    'billing_portal_not_configured' => ['type' => 'error', 'message' => __('Billing portal requires site registration credentials. Register this site first.', 'icap-seo')],
    'billing_portal_subscription_required' => ['type' => 'error', 'message' => __('Billing portal is unavailable until a billing customer/subscription exists for this site.', 'icap-seo')],
    'billing_portal_misconfigured' => ['type' => 'error', 'message' => __('Billing portal is not fully configured yet. Confirm return URL and retry.', 'icap-seo')],
    'billing_portal_unavailable' => ['type' => 'error', 'message' => __('Billing portal is temporarily unavailable. Please retry shortly.', 'icap-seo')],
    'billing_portal_failed' => ['type' => 'error', 'message' => __('Billing portal request failed. Confirm API and billing settings, then retry.', 'icap-seo')],
    'billing_portal_returned' => ['type' => 'updated', 'message' => __('Returned from billing portal.', 'icap-seo')],
    'google_connected' => ['type' => 'updated', 'message' => __('Google Search Console connected. Real indexing data will appear alongside content scores after the next scan.', 'icap-seo')],
    'google_connect_not_configured' => ['type' => 'error', 'message' => __('Connecting Google Search Console requires site registration credentials. Register this site first.', 'icap-seo')],
    'google_connect_unavailable' => ['type' => 'error', 'message' => __('Connecting Google Search Console is temporarily unavailable. Please retry shortly.', 'icap-seo')],
    'google_connect_invalid_state' => ['type' => 'error', 'message' => __('Google connection could not be verified (the request may have expired). Please try connecting again.', 'icap-seo')],
    'google_connect_consent_denied' => ['type' => 'error', 'message' => __('Google Search Console connection was not completed - access was not granted.', 'icap-seo')],
    'google_connect_premium_required' => ['type' => 'error', 'message' => __('The iCap SEO service declined the Google connection for this site\'s plan. Use Refresh billing status under Advanced on the Account tab, then try again.', 'icap-seo')],
    'google_connect_failed' => ['type' => 'error', 'message' => __('Google Search Console connection failed. Please try again.', 'icap-seo')],
    'google_disconnected' => ['type' => 'updated', 'message' => __('Google Search Console disconnected.', 'icap-seo')],
    'google_disconnect_failed' => ['type' => 'error', 'message' => __('Disconnecting Google Search Console failed. Please try again.', 'icap-seo')],
    'analytics_property_saved' => ['type' => 'updated', 'message' => __('Google Analytics property saved. Real traffic data will appear alongside content scores after the next scan.', 'icap-seo')],
    'analytics_property_invalid' => ['type' => 'error', 'message' => __('Please choose a valid Google Analytics property.', 'icap-seo')],
    'analytics_property_save_failed' => ['type' => 'error', 'message' => __('Saving the Google Analytics property failed. Please try again.', 'icap-seo')],
    'search_console_property_saved' => ['type' => 'updated', 'message' => __('Search Console property saved. Real indexing status and stats will use this property going forward.', 'icap-seo')],
    'search_console_property_invalid' => ['type' => 'error', 'message' => __('Please choose a valid Search Console property.', 'icap-seo')],
    'search_console_property_save_failed' => ['type' => 'error', 'message' => __('Saving the Search Console property failed. Please try again.', 'icap-seo')],
    'billing_status_free_tier' => ['type' => 'updated', 'message' => __('Billing status check: this site is on the free tier.', 'icap-seo')],
    'ai_credit_checkout_not_configured' => ['type' => 'error', 'message' => __('AI credit checkout requires site registration credentials. Register this site first.', 'icap-seo')],
    'ai_credit_checkout_premium_required' => ['type' => 'error', 'message' => __('AI credits can only be purchased on an active premium subscription. Upgrade to premium first.', 'icap-seo')],
    'ai_credit_checkout_misconfigured' => ['type' => 'error', 'message' => __('AI credit checkout is not fully configured yet. Please try again shortly.', 'icap-seo')],
    'ai_credit_checkout_unavailable' => ['type' => 'error', 'message' => __('AI credit checkout is temporarily unavailable. Please retry shortly.', 'icap-seo')],
    'ai_credit_checkout_failed' => ['type' => 'error', 'message' => __('AI credit checkout request failed. Please retry.', 'icap-seo')],
    'ai_credit_checkout_returned' => ['type' => 'updated', 'message' => __('AI credit purchase completed. Your balance has been updated below.', 'icap-seo')],
    'ai_credit_checkout_cancelled' => ['type' => 'error', 'message' => __('AI credit purchase was canceled before completion.', 'icap-seo')],
    'remediation_preview_ready' => ['type' => 'updated', 'message' => __('Remediation preview refreshed for this content item.', 'icap-seo')],
    'remediation_apply_title_updated' => ['type' => 'updated', 'message' => __('Remediation applied locally for this item. Open this page again to see its new score.', 'icap-seo')],
    'remediation_apply_noop' => ['type' => 'info', 'message' => __('Nothing changed on this page.', 'icap-seo')],
    'remediation_apply_title_update_failed' => ['type' => 'error', 'message' => __('Remediation request was accepted, but local field updates could not be applied. Verify edit permissions and content key mapping.', 'icap-seo')],
    'remediation_content_key_missing' => ['type' => 'error', 'message' => __('Remediation request failed: content key is required.', 'icap-seo')],
    'remediation_validation_error' => ['type' => 'error', 'message' => __('Remediation request failed validation. Refresh content details and retry.', 'icap-seo')],
    'remediation_auth_error' => ['type' => 'error', 'message' => __('Remediation request failed authentication. Re-register the site credentials and retry.', 'icap-seo')],
    'remediation_preview_unavailable' => ['type' => 'error', 'message' => __('Remediation preview is temporarily unavailable. Please retry shortly.', 'icap-seo')],
    'remediation_preview_failed' => ['type' => 'error', 'message' => __('Remediation preview failed with an unexpected response.', 'icap-seo')],
    'bulk_alt_ready' => ['type' => 'updated', 'message' => __('Alt text is ready to review below. Nothing on your pages changes until you apply it.', 'icap-seo')],
    'bulk_alt_applied' => ['type' => 'updated', 'message' => __('Alt text applied.', 'icap-seo')],
    'bulk_alt_discarded' => ['type' => 'updated', 'message' => __('Suggestions discarded. Nothing on your pages changed.', 'icap-seo')],
    'bulk_alt_nothing_left' => ['type' => 'updated', 'message' => __('Every image on your published pages has alt text, or already has a suggestion waiting below.', 'icap-seo')],
    'bulk_alt_nothing_selected' => ['type' => 'error', 'message' => __('Nothing applied: tick at least one image.', 'icap-seo')],
    'bulk_alt_no_credits' => ['type' => 'error', 'message' => __('Not enough AI credits left to write alt text. Add credits on the Account tab, then try again.', 'icap-seo')],
    'bulk_alt_failed' => ['type' => 'error', 'message' => __('The AI could not write alt text just now. The images must be reachable from the internet. Please try again shortly.', 'icap-seo')],
    'near_page_one_suggestions_ready' => ['type' => 'updated', 'message' => __('Suggestions are ready. Review them below; nothing changes on the page until you apply them.', 'icap-seo')],
    'near_page_one_applied' => ['type' => 'updated', 'message' => __('Applied. Google usually takes a few days to a few weeks to show the change; this list will show the position before and after.', 'icap-seo')],
    'near_page_one_undone' => ['type' => 'updated', 'message' => __('Undone. The page has its previous search title and description again.', 'icap-seo')],
    'near_page_one_discarded' => ['type' => 'updated', 'message' => __('Suggestions discarded. Nothing on the page changed.', 'icap-seo')],
    'near_page_one_nothing_selected' => ['type' => 'error', 'message' => __('Nothing applied: tick the title, the description, or both.', 'icap-seo')],
    'near_page_one_no_draft' => ['type' => 'error', 'message' => __('There is nothing to apply or undo for this page any more. Refresh the page and try again.', 'icap-seo')],
    'near_page_one_not_listed' => ['type' => 'error', 'message' => __('This page is not in the Near page one list right now, so there are no searches to aim at.', 'icap-seo')],
    'near_page_one_no_credits' => ['type' => 'error', 'message' => __('Not enough AI credits left to write suggestions. Add credits on the Account tab, then try again.', 'icap-seo')],
    'near_page_one_suggest_failed' => ['type' => 'error', 'message' => __('The AI could not write suggestions just now. Please try again shortly.', 'icap-seo')],
    'near_page_one_failed' => ['type' => 'error', 'message' => __('That page could not be found, or you cannot edit it.', 'icap-seo')],
    'content_depth_preview_ready' => ['type' => 'updated', 'message' => __('Content depth draft generated. Review it below before publishing.', 'icap-seo')],
    'content_depth_already_sufficient' => ['type' => 'info', 'message' => __('Nothing changed: this page already meets the word-count target.', 'icap-seo')],
    'content_depth_published' => ['type' => 'updated', 'message' => __('Content depth draft published to this page. Open this page again to see its new score.', 'icap-seo')],
    'content_depth_discarded' => ['type' => 'updated', 'message' => __('Content depth draft discarded.', 'icap-seo')],
    'content_depth_content_key_missing' => ['type' => 'error', 'message' => __('Content depth request failed: content key is required.', 'icap-seo')],
    'content_depth_preview_failed' => ['type' => 'error', 'message' => __('Could not generate a content depth draft for this page. Verify edit permissions and content key mapping.', 'icap-seo')],
    'content_depth_publish_failed' => ['type' => 'error', 'message' => __('Could not publish the content depth draft. Verify edit permissions and try again.', 'icap-seo')],
    'content_depth_no_draft' => ['type' => 'error', 'message' => __('No content depth draft is pending for this page. Generate a preview first.', 'icap-seo')],
    'render_fallback' => ['type' => 'error', 'message' => __('Dashboard loaded in fallback mode after an internal error. Please retry and check logs.', 'icap-seo')],
    'redirect_added' => ['type' => 'updated', 'message' => __('Redirect added.', 'icap-seo')],
    'redirect_deleted' => ['type' => 'updated', 'message' => __('Redirect deleted.', 'icap-seo')],
    'redirect_invalid' => ['type' => 'error', 'message' => __('Redirect not added: both a source path and a destination URL are required, and the source cannot be the site root.', 'icap-seo')],
    'redirect_duplicate' => ['type' => 'error', 'message' => __('Redirect not added: a redirect for that source path already exists.', 'icap-seo')],
    '404_dismissed' => ['type' => 'updated', 'message' => __('Dismissed from the 404 log.', 'icap-seo')],
    'notification_dismissed' => ['type' => 'updated', 'message' => __('Notification dismissed.', 'icap-seo')],
    'local_business_saved' => ['type' => 'updated', 'message' => __('Business info saved.', 'icap-seo')],
    'spelling_grammar_content_key_missing' => ['type' => 'error', 'message' => __('Spelling & grammar check failed: content key is required.', 'icap-seo')],
    'spelling_grammar_preview_failed' => ['type' => 'error', 'message' => __('Could not check spelling & grammar for this page. Verify edit permissions and content key mapping.', 'icap-seo')],
    'spelling_grammar_unavailable' => ['type' => 'error', 'message' => __('No eligible paragraphs found to check, or the AI request failed. Please retry.', 'icap-seo')],
    'spelling_grammar_preview_ready' => ['type' => 'updated', 'message' => __('Spelling & grammar draft generated. Review it below before publishing.', 'icap-seo')],
    'spelling_grammar_publish_failed' => ['type' => 'error', 'message' => __('Could not publish the spelling & grammar draft. Verify edit permissions and try again.', 'icap-seo')],
    'spelling_grammar_no_draft' => ['type' => 'error', 'message' => __('No spelling & grammar draft is pending for this page. Run the check first.', 'icap-seo')],
    'spelling_grammar_stale_draft' => ['type' => 'error', 'message' => __('This page changed since the draft was generated, so no corrections could be applied. Discard and re-check.', 'icap-seo')],
    'spelling_grammar_published' => ['type' => 'updated', 'message' => __('Spelling & grammar corrections published to this page.', 'icap-seo')],
    'spelling_grammar_discarded' => ['type' => 'updated', 'message' => __('Spelling & grammar draft discarded.', 'icap-seo')],
];

if (!isset($latest_content_scores_meta) || !is_array($latest_content_scores_meta)) {
    $latest_content_scores_meta = [];
}
$selected_content_key = isset($selected_content_key) && is_string($selected_content_key)
    ? sanitize_text_field($selected_content_key)
    : '';
$content_score_detail = isset($content_score_detail) && is_array($content_score_detail)
    ? $content_score_detail
    : [];
$content_score_detail_error = isset($content_score_detail_error) && is_string($content_score_detail_error)
    ? sanitize_text_field($content_score_detail_error)
    : '';
$remediation_preview = isset($remediation_preview) && is_array($remediation_preview)
    ? $remediation_preview
    : [];
$remediation_preview_error = isset($remediation_preview_error) && is_string($remediation_preview_error)
    ? sanitize_text_field($remediation_preview_error)
    : '';
$latest_scores_scan_id = (isset($latest_content_scores_meta['scan_id']) && is_string($latest_content_scores_meta['scan_id']))
    ? sanitize_text_field($latest_content_scores_meta['scan_id'])
    : '';
$latest_scores_scan_tier = (isset($latest_content_scores_meta['scan_tier']) && is_string($latest_content_scores_meta['scan_tier']))
    ? sanitize_key($latest_content_scores_meta['scan_tier'])
    : '';
$latest_scores_source = (isset($latest_content_scores_meta['source']) && is_string($latest_content_scores_meta['source']))
    ? sanitize_key($latest_content_scores_meta['source'])
    : 'unknown';
$latest_scores_item_count = isset($latest_content_scores_meta['item_count']) ? (int) $latest_content_scores_meta['item_count'] : count($content_scores ?? []);
$latest_scores_scan_layers = (isset($latest_content_scores_meta['scan_layers']) && is_array($latest_content_scores_meta['scan_layers']))
    ? $latest_content_scores_meta['scan_layers']
    : [];
$latest_scores_executed_layer_names = [];
if (isset($latest_scores_scan_layers['executed']) && is_array($latest_scores_scan_layers['executed'])) {
    foreach ($latest_scores_scan_layers['executed'] as $layer_row) {
        if (is_array($layer_row) && isset($layer_row['name']) && is_string($layer_row['name'])) {
            $latest_scores_executed_layer_names[] = sanitize_text_field($layer_row['name']);
        } elseif (is_string($layer_row)) {
            $latest_scores_executed_layer_names[] = sanitize_text_field($layer_row);
        }
    }
}
$notice_override_message = '';
if ($notice_code === 'remediation_apply_title_updated') {
    $title_before = isset($_GET['title_before']) ? sanitize_text_field((string) wp_unslash($_GET['title_before'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $title_after = isset($_GET['title_after']) ? sanitize_text_field((string) wp_unslash($_GET['title_after'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $title_changed = isset($_GET['title_changed']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        ? sanitize_key((string) wp_unslash($_GET['title_changed'])) === '1' // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        : $title_before !== $title_after;
    $excerpt_before = isset($_GET['excerpt_before']) ? sanitize_text_field((string) wp_unslash($_GET['excerpt_before'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $excerpt_after = isset($_GET['excerpt_after']) ? sanitize_text_field((string) wp_unslash($_GET['excerpt_after'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $excerpt_changed = isset($_GET['excerpt_changed']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        ? sanitize_key((string) wp_unslash($_GET['excerpt_changed'])) === '1' // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        : $excerpt_before !== $excerpt_after;

    if ($title_changed) {
        $notice_override_message = sprintf(
            /* translators: %1$s: previous title, %2$s: new title */
            __('Title updated: "%1$s" → "%2$s".', 'icap-seo'),
            $title_before !== '' ? $title_before : __('(empty)', 'icap-seo'),
            $title_after !== '' ? $title_after : __('(empty)', 'icap-seo')
        );
    }
    if ($excerpt_changed) {
        $notice_override_message .= ' ' . sprintf(
            /* translators: %1$s: previous excerpt/meta description, %2$s: new excerpt/meta description */
            __('Page excerpt/meta description updated: "%1$s" → "%2$s".', 'icap-seo'),
            $excerpt_before !== '' ? $excerpt_before : __('(empty)', 'icap-seo'),
            $excerpt_after !== '' ? $excerpt_after : __('(empty)', 'icap-seo')
        );
    }
    $h1_before = isset($_GET['h1_before']) ? sanitize_text_field((string) wp_unslash($_GET['h1_before'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $h1_after = isset($_GET['h1_after']) ? sanitize_text_field((string) wp_unslash($_GET['h1_after'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $h1_changed = isset($_GET['h1_changed']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        ? sanitize_key((string) wp_unslash($_GET['h1_changed'])) === '1' // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        : $h1_before !== $h1_after;
    if ($h1_changed) {
        $notice_override_message .= ' ' . sprintf(
            /* translators: %1$s: previous H1 text, %2$s: new H1 text */
            __('H1 updated: "%1$s" → "%2$s".', 'icap-seo'),
            $h1_before !== '' ? $h1_before : __('(empty)', 'icap-seo'),
            $h1_after !== '' ? $h1_after : __('(empty)', 'icap-seo')
        );
    }
    $images_alt_before = isset($_GET['images_alt_before']) ? (int) sanitize_text_field((string) wp_unslash($_GET['images_alt_before'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $images_alt_updated_count = isset($_GET['images_alt_updated_count']) ? (int) sanitize_text_field((string) wp_unslash($_GET['images_alt_updated_count'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $images_alt_changed = isset($_GET['images_alt_changed']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        && sanitize_key((string) wp_unslash($_GET['images_alt_changed'])) === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    if ($images_alt_changed) {
        $notice_override_message .= ' ' . sprintf(
            /* translators: %1$d: number of images updated, %2$d: number of images that were missing alt text */
            __('Image alt text added/updated for %1$d of %2$d image(s) missing alt text.', 'icap-seo'),
            $images_alt_updated_count,
            $images_alt_before
        );
    }
    $images_dimensions_before = isset($_GET['images_dimensions_before']) ? (int) sanitize_text_field((string) wp_unslash($_GET['images_dimensions_before'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $images_dimensions_updated_count = isset($_GET['images_dimensions_updated_count']) ? (int) sanitize_text_field((string) wp_unslash($_GET['images_dimensions_updated_count'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $images_dimensions_changed = isset($_GET['images_dimensions_changed']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        && sanitize_key((string) wp_unslash($_GET['images_dimensions_changed'])) === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    if ($images_dimensions_changed) {
        $notice_override_message .= ' ' . sprintf(
            /* translators: %1$d: number of images updated, %2$d: number of images that were missing dimensions */
            __('Width/height added for %1$d of %2$d image(s) missing dimensions.', 'icap-seo'),
            $images_dimensions_updated_count,
            $images_dimensions_before
        );
    }
    $images_lazy_before = isset($_GET['images_lazy_before']) ? (int) sanitize_text_field((string) wp_unslash($_GET['images_lazy_before'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $images_lazy_updated_count = isset($_GET['images_lazy_updated_count']) ? (int) sanitize_text_field((string) wp_unslash($_GET['images_lazy_updated_count'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $images_lazy_changed = isset($_GET['images_lazy_changed']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        && sanitize_key((string) wp_unslash($_GET['images_lazy_changed'])) === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    if ($images_lazy_changed) {
        $notice_override_message .= ' ' . sprintf(
            /* translators: %1$d: number of images updated, %2$d: number of eligible images */
            __('loading="lazy" added to %1$d of %2$d eligible image(s).', 'icap-seo'),
            $images_lazy_updated_count,
            $images_lazy_before
        );
    }
    $canonical_after = isset($_GET['canonical_after']) ? esc_url_raw((string) wp_unslash($_GET['canonical_after'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $canonical_changed = isset($_GET['canonical_changed']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        && sanitize_key((string) wp_unslash($_GET['canonical_changed'])) === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    if ($canonical_changed) {
        $notice_override_message .= ' ' . sprintf(
            /* translators: %s: the new canonical URL */
            __('Canonical URL set to "%s".', 'icap-seo'),
            $canonical_after !== '' ? $canonical_after : __('(empty)', 'icap-seo')
        );
    }
    $jsonld_schema_after = isset($_GET['jsonld_schema_after']) ? sanitize_text_field((string) wp_unslash($_GET['jsonld_schema_after'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $jsonld_schema_changed = isset($_GET['jsonld_schema_changed']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        && sanitize_key((string) wp_unslash($_GET['jsonld_schema_changed'])) === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    if ($jsonld_schema_changed) {
        $notice_override_message .= ' ' . sprintf(
            /* translators: %s: the JSON-LD schema type added */
            __('JSON-LD schema added (%s).', 'icap-seo'),
            $jsonld_schema_after !== '' ? $jsonld_schema_after : __('unknown type', 'icap-seo')
        );
    }
    $headings_added_count = isset($_GET['headings_added_count']) ? (int) sanitize_text_field((string) wp_unslash($_GET['headings_added_count'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $heading_structure_changed = isset($_GET['heading_structure_changed']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        && sanitize_key((string) wp_unslash($_GET['heading_structure_changed'])) === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    if ($heading_structure_changed) {
        $notice_override_message .= ' ' . sprintf(
            /* translators: %d: number of headings added */
            __('%d heading(s) added to improve page structure.', 'icap-seo'),
            $headings_added_count
        );
    }
    $internal_links_added_count = isset($_GET['internal_links_added_count']) ? (int) sanitize_text_field((string) wp_unslash($_GET['internal_links_added_count'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $internal_linking_changed = isset($_GET['internal_linking_changed']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        && sanitize_key((string) wp_unslash($_GET['internal_linking_changed'])) === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    if ($internal_linking_changed) {
        $notice_override_message .= ' ' . sprintf(
            /* translators: %d: number of internal links added */
            __('%d internal link(s) added.', 'icap-seo'),
            $internal_links_added_count
        );
    }
    $paragraphs_added_count = isset($_GET['paragraphs_added_count']) ? (int) sanitize_text_field((string) wp_unslash($_GET['paragraphs_added_count'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $paragraph_structure_changed = isset($_GET['paragraph_structure_changed']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
        && sanitize_key((string) wp_unslash($_GET['paragraph_structure_changed'])) === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    if ($paragraph_structure_changed) {
        $notice_override_message .= ' ' . sprintf(
            /* translators: %d: number of paragraphs added */
            __('%d paragraph(s) added to improve readability.', 'icap-seo'),
            $paragraphs_added_count
        );
    }
    $inbound_linked_from_ids = isset($_GET['inbound_linked_from']) ? array_filter(array_map('absint', explode(',', sanitize_text_field((string) wp_unslash($_GET['inbound_linked_from']))))) : []; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    if (!empty($inbound_linked_from_ids)) {
        $notice_override_message .= ' ' . sprintf(
            /* translators: %s: comma-separated titles of the pages that now link to this one */
            __('Added a link to this page from: %s. WordPress saved a revision of each, so you can undo it from that page\'s revision history.', 'icap-seo'),
            implode(', ', array_map(static fn(int $linked_id): string => wp_strip_all_tags(get_the_title($linked_id)), $inbound_linked_from_ids))
        );
    }
    if ($notice_override_message !== '') {
        $notice_override_message = trim($notice_override_message) . ' ' . __('Open this page again to see its new score.', 'icap-seo');
    }
}
if ($notice_code === 'bulk_alt_ready' || $notice_code === 'bulk_alt_applied') {
    $bulk_alt_written = isset($_GET['bulk_alt_written']) ? absint(wp_unslash($_GET['bulk_alt_written'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $bulk_alt_images = isset($_GET['bulk_alt_images']) ? absint(wp_unslash($_GET['bulk_alt_images'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $bulk_alt_pages = isset($_GET['bulk_alt_pages']) ? absint(wp_unslash($_GET['bulk_alt_pages'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    if ($notice_code === 'bulk_alt_ready' && $bulk_alt_written > 0) {
        $notice_override_message = sprintf(
            /* translators: %d: number of images */
            _n('Alt text written for %d image. Review it below; nothing changes until you apply it.', 'Alt text written for %d images. Review them below; nothing changes until you apply them.', $bulk_alt_written, 'icap-seo'),
            $bulk_alt_written
        );
    }
    if ($notice_code === 'bulk_alt_applied') {
        $notice_override_message = sprintf(
            /* translators: 1: number of images, 2: number of pages */
            __('Alt text applied to %1$d image(s), on %2$d page(s). WordPress saved a revision of each page first, so you can undo it from that page\'s revision history.', 'icap-seo'),
            $bulk_alt_images,
            $bulk_alt_pages
        );
    }
}
if ($notice_code === 'content_rescan_complete') {
    $scan_id_notice = isset($_GET['scan_id']) ? sanitize_text_field((string) wp_unslash($_GET['scan_id'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    if ($scan_id_notice !== '') {
        $notice_override_message = sprintf(
            /* translators: %s: the scan ID */
            __('Page rescan completed (scan %s). Recommendations refreshed from the latest scan snapshot.', 'icap-seo'),
            $scan_id_notice
        );
    }
}
if ($notice_code === 'content_depth_published') {
    $content_depth_words_added_notice = isset($_GET['content_depth_words_added']) ? (int) sanitize_text_field((string) wp_unslash($_GET['content_depth_words_added'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    $notice_override_message = sprintf(
        /* translators: %d: number of words added */
        __('Content depth draft published: %d words added to this page. Open this page again to see its new score.', 'icap-seo'),
        $content_depth_words_added_notice
    );
}
if ($notice_code === 'remediation_apply_noop') {
    $noop_reason = isset($_GET['noop_reason']) ? sanitize_key((string) wp_unslash($_GET['noop_reason'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
    if ($noop_reason === 'title_already_within_range') {
        $notice_override_message = __('Nothing changed: the title is already 20–65 characters, the recommended length.', 'icap-seo');
    } elseif ($noop_reason === 'title_generation_failed') {
        $notice_override_message = __('Nothing changed: a new title couldn\'t be written for this page.', 'icap-seo');
    } elseif ($noop_reason === 'meta_description_already_optimized') {
        $notice_override_message = __('Nothing changed: the meta description already fits this page and the recommended length.', 'icap-seo');
    } elseif ($noop_reason === 'meta_description_already_within_range') {
        $notice_override_message = __('Nothing changed: the meta description is already 120–170 characters, the recommended length.', 'icap-seo');
    } elseif ($noop_reason === 'meta_description_generation_failed') {
        $notice_override_message = __('Nothing changed: a new meta description couldn\'t be written from this page\'s content.', 'icap-seo');
    } elseif ($noop_reason === 'issue_not_supported_for_local_apply') {
        $notice_override_message = __('Nothing changed: this check can\'t be fixed automatically. Make this change in the editor.', 'icap-seo');
    } elseif ($noop_reason === 'h1_already_present') {
        $notice_override_message = __('Nothing changed: this page already has an H1 heading.', 'icap-seo');
    } elseif ($noop_reason === 'h1_generation_failed') {
        $notice_override_message = __('Nothing changed: an H1 heading couldn\'t be made from this page\'s title.', 'icap-seo');
    } elseif ($noop_reason === 'images_alt_already_present') {
        $notice_override_message = __('Nothing changed: every image on this page already has alt text.', 'icap-seo');
    } elseif ($noop_reason === 'no_images_in_content') {
        $notice_override_message = __('Nothing changed: this page has no images to add alt text to.', 'icap-seo');
    } elseif ($noop_reason === 'images_alt_generation_failed') {
        $notice_override_message = __('Nothing changed: alt text couldn\'t be written for the images on this page.', 'icap-seo');
    } elseif ($noop_reason === 'canonical_already_set') {
        $notice_override_message = __('Nothing changed: this page already has the right canonical URL.', 'icap-seo');
    } elseif ($noop_reason === 'canonical_generation_failed') {
        $notice_override_message = __('Nothing changed: a canonical URL couldn\'t be set for this page.', 'icap-seo');
    } elseif ($noop_reason === 'jsonld_schema_already_set') {
        $notice_override_message = __('Nothing changed: this page\'s structured data is already up to date.', 'icap-seo');
    } elseif ($noop_reason === 'jsonld_schema_generation_failed') {
        $notice_override_message = __('Nothing changed: structured data couldn\'t be generated for this page.', 'icap-seo');
    } elseif ($noop_reason === 'heading_structure_already_present') {
        $notice_override_message = __('Nothing changed: this page already has enough H2/H3 headings.', 'icap-seo');
    } elseif ($noop_reason === 'internal_linking_already_sufficient') {
        $notice_override_message = __('Nothing changed: this page already has enough internal links.', 'icap-seo');
    } elseif ($noop_reason === 'no_related_pages_found') {
        $notice_override_message = __('Nothing changed: no other page shares a category, tag, or title words with this one. Link to it from a page you choose, or add it to a menu.', 'icap-seo');
    } elseif ($noop_reason === 'no_link_candidates_available') {
        $notice_override_message = __('Nothing changed: there are no other published pages to link to.', 'icap-seo');
    } elseif ($noop_reason === 'paragraph_structure_already_sufficient') {
        $notice_override_message = __('Nothing changed: this page already has enough paragraphs.', 'icap-seo');
    } elseif ($noop_reason === 'insufficient_plain_content_for_paragraph_split') {
        $notice_override_message = __('Nothing changed: this page\'s text couldn\'t be split into more paragraphs without risking its links or formatting.', 'icap-seo');
    } elseif ($noop_reason === 'content_too_short_for_headings') {
        $notice_override_message = __('Nothing changed: this page is too short to split into sections. Add more content first, for example with Content depth expansion on the AI Improvements tab, then add headings.', 'icap-seo');
    } elseif ($noop_reason === 'nothing_to_change_for_any') {
        $notice_override_message = __('Nothing changed: the fixes that can be applied automatically had nothing left to change on this page. Anything still listed needs a change in the editor.', 'icap-seo');
    } elseif ($noop_reason === 'no_effective_change_computed') {
        $notice_override_message = __('Nothing changed: the fix produced the same result that\'s already on the page.', 'icap-seo');
    } else {
        $notice_override_message = __('Nothing changed: no changes were needed.', 'icap-seo');
    }
}
?>
<div class="wrap icap-seo-wrap">
    <h1 class="icap-seo-header">
        <img src="<?php echo esc_url(ICAP_SEO_PLUGIN_URL . 'assets/images/icap-brand-mark.png'); ?>" alt="<?php esc_attr_e('iCap SEO', 'icap-seo'); ?>" class="icap-seo-logo">
        <?php esc_html_e('iCap SEO', 'icap-seo'); ?>
    </h1>
    <p><?php esc_html_e('SEO intelligence for WordPress sites by iCapSolutions.', 'icap-seo'); ?></p>
    <?php if ($notice_code !== '' && isset($notice_map[$notice_code])) : ?>
        <div class="notice icap-seo-action-notice <?php echo esc_attr(['error' => 'notice-error', 'info' => 'notice-info', 'warning' => 'notice-warning'][$notice_map[$notice_code]['type']] ?? 'notice-success'); ?> is-dismissible">
            <p><?php echo esc_html($notice_override_message !== '' ? $notice_override_message : $notice_map[$notice_code]['message']); ?></p>
        </div>
    <?php endif; ?>
    <?php if (!empty($show_review_prompt)) : ?>
        <div class="notice notice-info icap-seo-review-prompt">
            <p><strong><?php esc_html_e('Is iCap SEO helping your site?', 'icap-seo'); ?></strong></p>
            <p><?php esc_html_e('You\'ve been using iCap SEO for a couple of weeks. If it\'s been useful, a short review on WordPress.org helps other site owners find it. It takes about a minute.', 'icap-seo'); ?></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-review-prompt-form">
                <input type="hidden" name="action" value="icap_seo_review_prompt">
                <?php wp_nonce_field('icap_seo_review_prompt'); ?>
                <button type="submit" name="review_choice" value="review" class="button button-primary" formtarget="_blank"><?php esc_html_e('Leave a review', 'icap-seo'); ?></button>
                <button type="submit" name="review_choice" value="later" class="button"><?php esc_html_e('Maybe later', 'icap-seo'); ?></button>
                <button type="submit" name="review_choice" value="never" class="button-link"><?php esc_html_e('Don\'t ask again', 'icap-seo'); ?></button>
            </form>
        </div>
    <?php endif; ?>

    <nav class="nav-tab-wrapper">
        <?php foreach ($icap_seo_tabs as $tab_key => $label) : ?>
            <?php
            $tab_url = add_query_arg(
                [
                    'page' => 'icap-seo',
                    'tab' => $tab_key,
                ],
                admin_url('admin.php')
            );
            $active_class = $active_tab === $tab_key ? ' nav-tab-active' : '';
            ?>
            <a href="<?php echo esc_url($tab_url); ?>" class="nav-tab<?php echo esc_attr($active_class); ?>">
                <span class="icap-seo-tab-icon" aria-hidden="true"><?php echo wp_kses($tab_icons[$tab_key] ?? '', $tab_icon_allowed_html); ?></span>
                <?php echo esc_html($label); ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <section class="icap-seo-content">
        <?php if ($active_tab === 'account') : ?>
            <?php
            $is_connected = $connection_settings['site_id'] !== '' && $connection_settings['site_token'] !== '';
            $account_step = isset($_GET['account_step']) ? sanitize_key(wp_unslash($_GET['account_step'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
            $account_token_url = add_query_arg(['page' => 'icap-seo', 'tab' => 'account', 'account_step' => 'token'], admin_url('admin.php'));
            $account_start_url = wp_nonce_url(add_query_arg(['page' => 'icap-seo', 'tab' => 'account', 'icap_seo_start_registration' => '1'], admin_url('admin.php')), 'icap_seo_start_registration');
            ?>
            <h2 class="icap-seo-tab-heading"><span class="icap-seo-heading-icon" aria-hidden="true"><?php echo wp_kses($tab_icons['account'], $tab_icon_allowed_html); ?></span><?php esc_html_e('Account', 'icap-seo'); ?></h2>
            <?php if ($account_step === 'token') : ?>
                <div class="icap-seo-panel">
                    <h3><?php esc_html_e('Paste your token', 'icap-seo'); ?></h3>
                    <p><?php esc_html_e('We emailed you a verification link, then your token. Check your spam folder if you don\'t see them.', 'icap-seo'); ?></p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="icap_seo_register_site">
                        <?php wp_nonce_field('icap_seo_register_site'); ?>
                        <p>
                            <label for="icap-seo-registration-token"><?php esc_html_e('Token', 'icap-seo'); ?></label><br>
                            <input id="icap-seo-registration-token" name="registration_token" type="text" class="regular-text" autocomplete="off" required>
                        </p>
                        <button type="submit" class="button button-primary"><?php esc_html_e('Connect this site', 'icap-seo'); ?></button>
                    </form>
                    <p class="description"><a href="<?php echo esc_url($account_start_url); ?>"><?php esc_html_e('Need a new token?', 'icap-seo'); ?></a></p>
                </div>
            <?php elseif ($registration_started) : ?>
                <div class="icap-seo-panel">
                    <h3><?php esc_html_e('Get your token', 'icap-seo'); ?></h3>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-registration-request-form"<?php echo !empty($registration_challenge) ? ' data-altcha-challenge="' . esc_attr(wp_json_encode($registration_challenge)) . '"' : ''; ?>>
                <input type="hidden" name="action" value="icap_seo_request_registration">
                <?php wp_nonce_field('icap_seo_request_registration'); ?>
                <input type="hidden" name="altcha_payload" value="">
                <div aria-hidden="true" style="position:absolute;left:-9999px;top:-9999px;">
                    <label for="icap-seo-registration-request-website"><?php esc_html_e('Leave this field blank', 'icap-seo'); ?></label>
                    <input id="icap-seo-registration-request-website" name="website" type="text" tabindex="-1" autocomplete="off">
                </div>
                <p>
                    <label for="icap-seo-registration-request-email"><?php esc_html_e('Your email', 'icap-seo'); ?></label><br>
                    <input id="icap-seo-registration-request-email" name="registration_request_email" type="email" class="regular-text" required placeholder="you@example.com">
                </p>
                <button type="submit" class="button button-primary"><?php esc_html_e('Email me a token', 'icap-seo'); ?></button>
            </form>
                    <p class="description"><a href="<?php echo esc_url($account_token_url); ?>"><?php esc_html_e('Already have a token?', 'icap-seo'); ?></a></p>
                </div>
            <?php elseif (!$is_connected) : ?>
                <div class="icap-seo-panel">
                    <h3><?php esc_html_e('Connect this site', 'icap-seo'); ?></h3>
                    <p><?php esc_html_e('The 36 checks and their fixes already work without an account. Connecting this site, for free, adds your Google Search Console and Analytics reports.', 'icap-seo'); ?></p>
                    <p>
                        <strong><?php esc_html_e('What\'s shared:', 'icap-seo'); ?></strong>
                        <?php esc_html_e('Connecting links this site to the iCap SEO service at api.icapsolutions.com. The service receives the email you enter, the site URL and name, the site\'s admin email address, the WordPress and plugin versions, and the site\'s time zone.', 'icap-seo'); ?>
                        <a href="https://www.icapsolutions.com/about/terms-of-service.html" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Terms of Service', 'icap-seo'); ?></a>
                        &middot;
                        <a href="https://www.icapsolutions.com/about/privacy-policy.html" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Privacy Policy', 'icap-seo'); ?></a>
                    </p>
                    <p><a class="button button-primary" href="<?php echo esc_url($account_start_url); ?>"><?php esc_html_e('Get started', 'icap-seo'); ?></a></p>
                    <p class="description"><a href="<?php echo esc_url($account_token_url); ?>"><?php esc_html_e('Already have a token?', 'icap-seo'); ?></a></p>
                </div>
            <?php else : ?>
                <div class="icap-seo-panel">
                    <h3><?php esc_html_e('This site is connected', 'icap-seo'); ?></h3>
                    <p><?php echo esc_html($service_is_premium ? __('Your plan: Premium', 'icap-seo') : __('Your plan: Free', 'icap-seo')); ?></p>
                </div>
                <div class="icap-seo-panel">
            <h3><?php esc_html_e('Google reports', 'icap-seo'); ?></h3>
            <p class="description"><?php esc_html_e('Connect your own Google account to show real Search Console indexing status alongside content scores.', 'icap-seo'); ?></p>
            <?php
            $google_status_value = isset($google_connection_status['status']) ? (string) $google_connection_status['status'] : 'not_connected';
            $google_account_email_value = isset($google_connection_status['google_account_email']) ? (string) $google_connection_status['google_account_email'] : '';
            $google_last_verified_value = isset($google_connection_status['last_verified_at']) ? (string) $google_connection_status['last_verified_at'] : '';
            $google_last_error_value = isset($google_connection_status['last_error']) ? (string) $google_connection_status['last_error'] : '';
            ?>
            <?php if ($google_status_value === 'connected') : ?>
                <p class="description">
                    <?php
                    echo esc_html(
                        sprintf(
                            /* translators: %s: connected Google account email address */
                            __('Connected as %s.', 'icap-seo'),
                            $google_account_email_value !== '' ? $google_account_email_value : __('unknown account', 'icap-seo')
                        )
                    );
                    ?>
                    <?php if ($google_last_verified_value !== '') : ?>
                        <?php esc_html_e('Last verified:', 'icap-seo'); ?> <code><?php echo esc_html($google_last_verified_value); ?></code>
                    <?php endif; ?>
                </p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-settings-form">
                    <input type="hidden" name="action" value="icap_seo_google_disconnect">
                    <?php wp_nonce_field('icap_seo_google_disconnect'); ?>
                    <p>
                        <button type="submit" class="button"><?php esc_html_e('Disconnect', 'icap-seo'); ?></button>
                    </p>
                </form>

                <?php
                $search_console_property_url_value = isset($google_connection_status['search_console_property_url'])
                    ? (string) $google_connection_status['search_console_property_url']
                    : '';
                ?>
                <?php if (!$service_is_registered) : ?>
                    <?php // A connected Google account implies a registered site, so this never renders. ?>
                <?php elseif (!empty($search_console_property_candidates)) : ?>
                    <p class="description"><?php echo $search_console_property_url_value !== '' ? esc_html__('Choose the Search Console property this site should use:', 'icap-seo') : esc_html__('We couldn\'t confirm which Search Console property matches this site (it may be registered under a different URL, or as a domain property). Select the right one:', 'icap-seo'); ?></p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-settings-form">
                        <input type="hidden" name="action" value="icap_seo_save_search_console_property">
                        <?php wp_nonce_field('icap_seo_save_search_console_property'); ?>
                        <p>
                            <select name="search_console_property_url">
                                <?php foreach ($search_console_property_candidates as $sc_candidate) : ?>
                                    <option value="<?php echo esc_attr($sc_candidate['property_url']); ?>" <?php selected(!empty($sc_candidate['matches_site_url']), true); ?>>
                                        <?php echo esc_html($sc_candidate['property_url']); ?><?php echo !empty($sc_candidate['is_domain_property']) ? ' (' . esc_html__('domain property', 'icap-seo') . ')' : ''; ?><?php echo !empty($sc_candidate['matches_site_url']) ? ' — ' . esc_html__('likely match', 'icap-seo') : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="button button-primary"><?php esc_html_e('Save', 'icap-seo'); ?></button>
                        </p>
                    </form>
                <?php elseif (!empty($search_console_discovery_failed)) : ?>
                    <p class="description"><?php esc_html_e('Looking up your Search Console properties failed. Please retry shortly.', 'icap-seo'); ?></p>
                <?php elseif ($search_console_property_url_value !== '') : ?>
                    <p class="description">
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: %s: the selected Search Console property */
                                __('Search Console property: %s', 'icap-seo'),
                                $search_console_property_url_value
                            )
                        );
                        ?>
                        &mdash;
                        <a href="<?php echo esc_url(add_query_arg('refresh_search_console_property', '1')); ?>"><?php esc_html_e('Change property', 'icap-seo'); ?></a>
                    </p>
                <?php else : ?>
                    <p class="description"><?php esc_html_e('No Search Console properties were found for this Google account. iCap SEO will use a property derived from this site\'s URL, which may not match what\'s registered in Search Console - verify access in Search Console if Search Console stats elsewhere in this plugin look wrong (e.g. showing zero).', 'icap-seo'); ?></p>
                <?php endif; ?>

                <?php
                $analytics_property_id_value = isset($google_connection_status['analytics_property_id'])
                    ? (string) $google_connection_status['analytics_property_id']
                    : '';
                ?>
                <?php if (!$service_is_registered) : ?>
                    <?php // A connected Google account implies a registered site, so this never renders. ?>
                <?php elseif (!$analytics_scope_granted) : ?>
                    <p class="notice notice-info inline" style="padding:8px 12px; margin-top:12px;">
                        <?php esc_html_e('New: iCap SEO can also show real traffic data from Google Analytics. Reconnect Google to add it — your existing Search Console connection won\'t be affected.', 'icap-seo'); ?>
                    </p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-settings-form">
                        <input type="hidden" name="action" value="icap_seo_google_connect_start">
                        <?php wp_nonce_field('icap_seo_google_connect_start'); ?>
                        <p>
                            <button type="submit" class="button button-primary"><?php esc_html_e('Reconnect Google (add Analytics)', 'icap-seo'); ?></button>
                        </p>
                    </form>
                <?php elseif (!empty($analytics_property_candidates)) : ?>
                    <p class="description"><?php echo $analytics_property_id_value !== '' ? esc_html__('Choose the Google Analytics property this site should use:', 'icap-seo') : esc_html__('We couldn\'t auto-detect your Google Analytics property. Select one:', 'icap-seo'); ?></p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-settings-form">
                        <input type="hidden" name="action" value="icap_seo_save_analytics_property">
                        <?php wp_nonce_field('icap_seo_save_analytics_property'); ?>
                        <p>
                            <select name="analytics_property_id">
                                <?php foreach ($analytics_property_candidates as $candidate) : ?>
                                    <option value="<?php echo esc_attr($candidate['property_id']); ?>" <?php selected($candidate['property_id'] === $analytics_property_id_value, true); ?>>
                                        <?php echo esc_html($candidate['display_name'] !== '' ? $candidate['display_name'] : $candidate['property_id']); ?>
                                        (<?php echo esc_html($candidate['property_id']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="button button-primary"><?php esc_html_e('Save', 'icap-seo'); ?></button>
                        </p>
                    </form>
                <?php elseif (!empty($analytics_discovery_failed)) : ?>
                    <p class="description"><?php esc_html_e('Looking up your Google Analytics properties failed. Please retry shortly.', 'icap-seo'); ?></p>
                <?php elseif ($analytics_property_id_value !== '') : ?>
                    <p class="description">
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: %s: the connected Google Analytics property id */
                                __('Google Analytics property: %s', 'icap-seo'),
                                $analytics_property_id_value
                            )
                        );
                        ?>
                        &mdash;
                        <a href="<?php echo esc_url(add_query_arg('refresh_analytics_property', '1')); ?>"><?php esc_html_e('Change property', 'icap-seo'); ?></a>
                    </p>
                <?php else : ?>
                    <p class="description"><?php esc_html_e('No Google Analytics properties found for this Google account.', 'icap-seo'); ?></p>
                <?php endif; ?>
            <?php else : ?>
                <?php $google_needs_reconnect = in_array($google_status_value, ['error', 'revoked'], true); ?>
                <?php if ($google_status_value === 'revoked') : ?>
                    <p class="description">
                        <?php esc_html_e('Connection was revoked. Reconnect to resume real Search Console indexing status.', 'icap-seo'); ?>
                    </p>
                <?php elseif ($google_status_value === 'error') : ?>
                    <p class="description">
                        <?php esc_html_e('Connection needs attention:', 'icap-seo'); ?>
                        <code><?php echo esc_html($google_last_error_value !== '' ? $google_last_error_value : 'unknown_error'); ?></code>
                    </p>
                <?php else : ?>
                    <p class="description"><?php esc_html_e('Not connected.', 'icap-seo'); ?></p>
                <?php endif; ?>
                <?php if (!$service_is_registered) : ?>
                    <?php icap_seo_render_register_panel(__('Register this site to connect your Google Search Console and Google Analytics accounts and see their reports here, free.', 'icap-seo')); ?>
                <?php else : ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-settings-form">
                    <input type="hidden" name="action" value="icap_seo_google_connect_start">
                    <?php wp_nonce_field('icap_seo_google_connect_start'); ?>
                    <p>
                        <button type="submit" class="button button-primary"><?php echo esc_html($google_needs_reconnect ? __('Reconnect Google Search Console', 'icap-seo') : __('Connect Google Search Console', 'icap-seo')); ?></button>
                    </p>
                </form>
                <?php endif; ?>
            <?php endif; ?>
                </div>
                <div class="icap-seo-panel">
                    <h3 id="icap-seo-billing"><?php esc_html_e('Billing', 'icap-seo'); ?></h3>
                    <?php if ($service_is_premium) : ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-settings-form">
                            <input type="hidden" name="action" value="icap_seo_open_billing_portal">
                            <?php wp_nonce_field('icap_seo_open_billing_portal'); ?>
                            <button type="submit" class="button"><?php esc_html_e('Manage billing', 'icap-seo'); ?></button>
                        </form>
                    <?php else : ?>
                        <p><?php esc_html_e('Premium adds AI Improvements, plus scans and link checks from outside your site. The annual plan includes 25 AI credits a year.', 'icap-seo'); ?></p>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-settings-form">
                            <input type="hidden" name="action" value="icap_seo_start_billing_checkout">
                            <?php wp_nonce_field('icap_seo_start_billing_checkout'); ?>
                            <button type="submit" name="plan" value="annual" class="button button-primary"><?php esc_html_e('Annual: $59.95/year (2 months free)', 'icap-seo'); ?></button>
                            <button type="submit" name="plan" value="monthly" class="button"><?php esc_html_e('Monthly: $5.99/month', 'icap-seo'); ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <details class="icap-seo-advanced">
                <summary><?php esc_html_e('Advanced', 'icap-seo'); ?></summary>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-settings-form">
                    <input type="hidden" name="action" value="icap_seo_save_settings">
                    <?php wp_nonce_field('icap_seo_save_settings'); ?>
                    <p>
                        <label><input type="checkbox" name="indexnow_enabled" value="1" <?php checked(get_option('icap_seo_indexnow_enabled', '0') === '1'); ?>> <?php esc_html_e('IndexNow pings', 'icap-seo'); ?></label><br>
                        <span class="description"><?php esc_html_e('Sends the URL of each changed post or page to the IndexNow service (api.indexnow.org), which shares it with participating search engines. Off by default.', 'icap-seo'); ?></span>
                    </p>
                    <button type="submit" class="button"><?php esc_html_e('Save', 'icap-seo'); ?></button>
                </form>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-settings-form">
                    <input type="hidden" name="action" value="icap_seo_test_connection">
                    <?php wp_nonce_field('icap_seo_test_connection'); ?>
                    <button type="submit" class="button"><?php esc_html_e('Test connection', 'icap-seo'); ?></button>
                </form>
                <?php if ($is_connected) : ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-settings-form">
                        <input type="hidden" name="action" value="icap_seo_check_billing_status">
                        <?php wp_nonce_field('icap_seo_check_billing_status'); ?>
                        <button type="submit" class="button"><?php esc_html_e('Refresh billing status', 'icap-seo'); ?></button>
                    </form>
                    <p class="description"><a href="<?php echo esc_url($account_start_url); ?>"><?php esc_html_e('Reconnect this site with a new token', 'icap-seo'); ?></a></p>
                <?php endif; ?>
            </details>
        <?php elseif ($active_tab === 'content-scores') : ?>
            <?php if ($selected_content_key === '') : ?>
            <h2 class="icap-seo-tab-heading"><span class="icap-seo-heading-icon" aria-hidden="true"><?php echo wp_kses($tab_icons['content-scores'], $tab_icon_allowed_html); ?></span><?php esc_html_e('Content Scores', 'icap-seo'); ?></h2>
            <?php if ($latest_scores_scan_id !== '') : ?>
                <p class="icap-seo-meta-line">
                    <?php esc_html_e('Latest scan:', 'icap-seo'); ?>
                    <span class="icap-seo-meta-value"><?php echo esc_html($latest_scores_scan_id); ?></span>
                    <?php if ($latest_scores_scan_tier !== '') : ?>
                        &middot;
                        <?php esc_html_e('Tier:', 'icap-seo'); ?>
                        <span class="icap-seo-meta-value"><?php echo esc_html($latest_scores_scan_tier); ?></span>
                    <?php endif; ?>
                    &middot;
                    <?php esc_html_e('Scored items:', 'icap-seo'); ?>
                    <span class="icap-seo-meta-value"><?php echo esc_html((string) $latest_scores_item_count); ?></span>
                </p>
            <?php endif; ?>
            <?php if (!empty($latest_scores_executed_layer_names)) : ?>
                <p class="icap-seo-meta-line">
                    <?php esc_html_e('Executed layers:', 'icap-seo'); ?>
                    <span class="icap-seo-meta-value"><?php echo esc_html(implode(', ', icap_seo_friendly_layer_names($latest_scores_executed_layer_names))); ?></span>
                </p>
            <?php endif; ?>
            <?php
            $content_scores_orderby = $content_scores_orderby ?? 'title';
            $content_scores_order = $content_scores_order ?? 'asc';
            $content_scores_sort_link = static function (string $column, bool $desc_first) use ($content_scores_orderby, $content_scores_order): string {
                if ($content_scores_orderby === $column) {
                    $next_order = $content_scores_order === 'asc' ? 'desc' : 'asc';
                } else {
                    $next_order = $desc_first ? 'desc' : 'asc';
                }
                return esc_url(add_query_arg(
                    [
                        'page' => 'icap-seo',
                        'tab' => 'content-scores',
                        'orderby' => $column,
                        'order' => $next_order,
                    ],
                    admin_url('admin.php')
                ));
            };
            ?>
            <?php $content_scores_has_service_rows = in_array('api', array_column($content_scores, 'source'), true); ?>
            <div class="icap-seo-local-batch">
                    <p>
                        <button type="button" class="button button-primary icap-seo-local-batch-start"
                            data-starting="<?php esc_attr_e('Starting…', 'icap-seo'); ?>"
                            <?php /* translators: 1: pages checked so far, 2: total pages */ ?>
                            data-progress="<?php esc_attr_e('Checked %1$d of %2$d pages…', 'icap-seo'); ?>"
                            <?php /* translators: %d: number of pages */ ?>
                            data-partial="<?php esc_attr_e('Finished, but %d pages couldn\'t be read. Check that your server or firewall allows the site to request itself.', 'icap-seo'); ?>"
                            data-reload="<?php esc_attr_e('Show results', 'icap-seo'); ?>"
                            data-error="<?php esc_attr_e('The check stopped because of a connection problem. Results so far are saved. Click to try again.', 'icap-seo'); ?>"><?php esc_html_e('Check all pages', 'icap-seo'); ?></button>
                        <span class="icap-seo-local-batch-status" role="status"></span>
                    </p>
                    <p class="description">
                        <?php esc_html_e('Runs the 36 free checks on every published page, a few at a time, on this site. Nothing is sent anywhere. Stay on this page until it finishes.', 'icap-seo'); ?>
                        <?php if ($content_scores_has_service_rows) : ?>
                            <?php esc_html_e('Pages your Premium scans cover keep their scan score, and the rest show their on-site score.', 'icap-seo'); ?>
                        <?php endif; ?>
                    </p>
            </div>
            <?php if (!empty($content_scores_rollup) && ($content_scores_rollup['total_scored'] ?? 0) > 0) :
                $rollup = $content_scores_rollup;
                $rollup_total_scored = $rollup['total_scored'];
                $rollup_band_colors = icap_seo_score_band_colors();
                $rollup_band_text_colors = ICap_SEO_Admin::score_band_text_colors();
                $rollup_band_labels = [
                    'good' => __('Good (80-100)', 'icap-seo'),
                    'warn' => __('Needs attention (50-79)', 'icap-seo'),
                    'poor' => __('Poor (below 50)', 'icap-seo'),
                ];
                $rollup_gradient_segments = [];
                $rollup_cursor = 0.0;
                foreach (['good', 'warn', 'poor'] as $rollup_band_key) {
                    $rollup_band_count = $rollup['bands'][$rollup_band_key] ?? 0;
                    if ($rollup_band_count <= 0) {
                        continue;
                    }
                    $rollup_band_percent = ($rollup_band_count / $rollup_total_scored) * 100;
                    $rollup_gradient_segments[] = sprintf(
                        '%s %s%% %s%%',
                        $rollup_band_colors[$rollup_band_key],
                        round($rollup_cursor, 2),
                        round($rollup_cursor + $rollup_band_percent, 2)
                    );
                    $rollup_cursor += $rollup_band_percent;
                }
                $rollup_gradient = 'conic-gradient(' . implode(', ', $rollup_gradient_segments) . ')';
                $rollup_not_scanned = $rollup['total_pages'] - $rollup_total_scored;
                ?>
                <div class="icap-seo-rollup">
                    <div class="icap-seo-card icap-seo-card--meter icap-seo-rollup-donut">
                        <h3><?php esc_html_e('Score distribution', 'icap-seo'); ?></h3>
                        <div class="icap-seo-meter" style="background: <?php echo esc_attr($rollup_gradient); ?>;">
                            <div class="icap-seo-meter-inner">
                                <span class="icap-seo-meter-value" style="color: <?php echo esc_attr(icap_seo_score_text_color((int) $rollup['average'])); ?>;"><?php echo esc_html((string) $rollup['average']); ?></span>
                            </div>
                        </div>
                        <p class="icap-seo-card-subtext">
                            <?php
                            printf(
                                /* translators: 1: average score (0-100), 2: median score (0-100) */
                                esc_html__('Avg %1$d · Median %2$d', 'icap-seo'),
                                (int) $rollup['average'],
                                (int) $rollup['median']
                            );
                            ?>
                        </p>
                    </div>
                    <ul class="icap-seo-rollup-legend">
                        <?php foreach (['good', 'warn', 'poor'] as $rollup_band_key) :
                            $rollup_band_count = $rollup['bands'][$rollup_band_key] ?? 0;
                            ?>
                            <li>
                                <span class="icap-seo-rollup-swatch" style="background-color: <?php echo esc_attr($rollup_band_colors[$rollup_band_key]); ?>;" aria-hidden="true"></span>
                                <span class="icap-seo-rollup-legend-label"><?php echo esc_html($rollup_band_labels[$rollup_band_key]); ?></span>
                                <span class="icap-seo-rollup-legend-count" style="color: <?php echo esc_attr($rollup_band_text_colors[$rollup_band_key]); ?>;"><?php echo esc_html((string) $rollup_band_count); ?></span>
                            </li>
                        <?php endforeach; ?>
                        <?php if ($rollup_not_scanned > 0) : ?>
                            <li class="icap-seo-rollup-legend-muted">
                                <?php
                                printf(
                                    /* translators: %d: number of pages not yet scanned */
                                    esc_html(_n('%d page not yet scanned', '%d pages not yet scanned', $rollup_not_scanned, 'icap-seo')),
                                    (int) $rollup_not_scanned
                                );
                                ?>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <?php
            $ai_banner_pages_to_improve = !empty($content_scores_rollup)
                ? (int) (($content_scores_rollup['bands']['warn'] ?? 0) + ($content_scores_rollup['bands']['poor'] ?? 0))
                : 0;
            $ai_banner_credits = ICap_SEO_Service_Client::normalize_credit_amount($connection_settings['ai_credits_remaining'] ?? 0);
            $ai_banner_actions_left = icap_seo_ai_actions_left($ai_credit_pricing, $ai_banner_credits);
            ?>
            <div class="icap-seo-ai-banner">
                <span class="icap-seo-ai-banner-art" aria-hidden="true"><?php echo wp_kses(icap_seo_ai_icon('sparkle', 36), $tab_icon_allowed_html); ?></span>
                <div class="icap-seo-ai-banner-body">
                    <h3><?php esc_html_e('Let AI do the rewriting', 'icap-seo'); ?></h3>
                    <p>
                        <?php
                        if ($ai_banner_pages_to_improve > 0) {
                            echo esc_html(sprintf(
                                /* translators: %d: number of pages scoring below 80 */
                                _n('%d page scores below 80.', '%d pages score below 80.', $ai_banner_pages_to_improve, 'icap-seo'),
                                $ai_banner_pages_to_improve
                            )) . ' ';
                        }
                        esc_html_e('Choose Improve with AI on any page to draft its title, description, headings, alt text, links, and rewrites. Nothing on the page changes until you apply it.', 'icap-seo');
                        ?>
                    </p>
                    <?php if ($service_is_premium) : ?>
                        <p class="icap-seo-ai-banner-meta">
                            <?php
                            echo esc_html(sprintf(
                                /* translators: %s: AI credit balance */
                                __('%s AI credits', 'icap-seo'),
                                icap_seo_format_credits($ai_banner_credits)
                            ));
                            if ($ai_banner_actions_left !== null) {
                                echo ' &middot; ' . esc_html(sprintf(
                                    /* translators: %s: approximate number of AI actions */
                                    _n('About %s AI action left', 'About %s AI actions left', $ai_banner_actions_left, 'icap-seo'),
                                    number_format_i18n($ai_banner_actions_left)
                                ));
                            }
                            ?>
                        </p>
                    <?php else : ?>
                        <p><a class="button button-primary" href="<?php echo esc_url(add_query_arg(['page' => 'icap-seo', 'tab' => 'account'], admin_url('admin.php')) . ($service_is_registered ? '#icap-seo-billing' : '')); ?>"><?php echo $service_is_registered ? esc_html__('Upgrade to Premium', 'icap-seo') : esc_html__('Register to connect', 'icap-seo'); ?></a></p>
                    <?php endif; ?>
                </div>
            </div>
            <?php
            $bulk_alt_drafts = $this->bulk_alt_drafts();
            $bulk_alt_counts = $this->bulk_alt_counts();
            // Two requests of up to five images each.
            $bulk_alt_estimate = (float) ($ai_credit_pricing['estimates']['image_alt_text'] ?? 0);
            $bulk_alt_cost_text = !empty($ai_credit_pricing['metered']) && $bulk_alt_estimate > 0
                /* translators: %s: typical number of AI credits */
                ? sprintf(__('Usually about %s AI credits for 10 images.', 'icap-seo'), icap_seo_format_credits($bulk_alt_estimate * 2))
                /* translators: %d: number of AI credits */
                : sprintf(_n('Uses up to %d AI credit for 10 images.', 'Uses up to %d AI credits for 10 images.', 12, 'icap-seo'), 12);
            ?>
            <?php if ($bulk_alt_counts['images'] > 0 || !empty($bulk_alt_drafts)) : ?>
            <div class="icap-seo-panel" id="icap-seo-bulk-alt">
                <h3 class="icap-seo-section-heading"><?php esc_html_e('Images without alt text', 'icap-seo'); ?></h3>
                <p><?php
                echo esc_html(sprintf(
                    /* translators: 1: number of images, 2: number of pages */
                    __('%1$d image(s) on %2$d published page(s) have no alt text. Alt text describes an image for people using screen readers and for search engines.', 'icap-seo'),
                    (int) $bulk_alt_counts['images'],
                    (int) $bulk_alt_counts['pages']
                ));
                ?></p>
                <?php if (!$service_is_premium) : ?>
                    <p><?php esc_html_e('With AI Improvements, iCap SEO looks at each image and writes alt text for you to review. You can also fix one page at a time with the free alt text fix on its Recommendations tab.', 'icap-seo'); ?></p>
                    <p><a class="button button-primary" href="<?php echo esc_url(add_query_arg(['page' => 'icap-seo', 'tab' => 'account'], admin_url('admin.php')) . ($service_is_registered ? '#icap-seo-billing' : '')); ?>"><?php echo $service_is_registered ? esc_html__('Upgrade to Premium', 'icap-seo') : esc_html__('Register to connect', 'icap-seo'); ?></a></p>
                <?php else : ?>
                    <?php if ($bulk_alt_counts['images'] > count($bulk_alt_drafts)) : ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form" data-progress-label="<?php esc_attr_e('Looking at images and writing alt text…', 'icap-seo'); ?>">
                            <input type="hidden" name="action" value="icap_seo_bulk_alt_generate">
                            <?php wp_nonce_field('icap_seo_bulk_alt_generate'); ?>
                            <button type="submit" class="button button-primary icap-seo-ai-button"><?php esc_html_e('Write alt text for the next 10 images', 'icap-seo'); ?></button>
                            <span class="description"><?php echo esc_html($bulk_alt_cost_text); ?></span>
                        </form>
                    <?php endif; ?>
                    <?php if (!empty($bulk_alt_drafts)) : ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:12px;">
                            <input type="hidden" name="action" value="icap_seo_bulk_alt_apply">
                            <?php wp_nonce_field('icap_seo_bulk_alt_apply'); ?>
                            <div class="icap-seo-table-wrap">
                                <table class="wp-list-table widefat striped">
                                    <thead>
                                        <tr>
                                            <th style="width:2em;"><span class="screen-reader-text"><?php esc_html_e('Apply', 'icap-seo'); ?></span></th>
                                            <th style="width:96px;"><?php esc_html_e('Image', 'icap-seo'); ?></th>
                                            <th><?php esc_html_e('Suggested alt text', 'icap-seo'); ?></th>
                                            <th><?php esc_html_e('Used on', 'icap-seo'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($bulk_alt_drafts as $bulk_alt_key => $bulk_alt_row) :
                                            $bulk_alt_key = sanitize_key((string) $bulk_alt_key);
                                            $bulk_alt_post_ids = array_map('intval', is_array($bulk_alt_row['post_ids'] ?? null) ? $bulk_alt_row['post_ids'] : []);
                                            ?>
                                            <tr>
                                                <td><input type="checkbox" name="apply[<?php echo esc_attr($bulk_alt_key); ?>]" value="1" checked aria-label="<?php esc_attr_e('Apply this alt text', 'icap-seo'); ?>"></td>
                                                <td><img src="<?php echo esc_url((string) ($bulk_alt_row['preview'] ?? '')); ?>" alt="" loading="lazy" style="max-width:88px;max-height:88px;height:auto;"></td>
                                                <td><input type="text" class="large-text" maxlength="125" name="alt[<?php echo esc_attr($bulk_alt_key); ?>]" value="<?php echo esc_attr((string) ($bulk_alt_row['alt'] ?? '')); ?>"></td>
                                                <td><?php
                                                $bulk_alt_links = [];
                                                foreach (array_slice($bulk_alt_post_ids, 0, 3) as $bulk_alt_post_id) {
                                                    $bulk_alt_links[] = '<a href="' . esc_url((string) get_permalink($bulk_alt_post_id)) . '" target="_blank" rel="noopener noreferrer">' . esc_html(get_the_title($bulk_alt_post_id)) . '</a>';
                                                }
                                                echo wp_kses(implode(', ', $bulk_alt_links), ['a' => ['href' => [], 'target' => [], 'rel' => []]]);
                                                if (count($bulk_alt_post_ids) > 3) {
                                                    /* translators: %d: number of other pages */
                                                    echo esc_html(sprintf(__(' and %d more', 'icap-seo'), count($bulk_alt_post_ids) - 3));
                                                }
                                                if (empty($bulk_alt_row['srcs'])) {
                                                    echo '<br><span class="description">' . esc_html__('Featured image: saved in the Media Library', 'icap-seo') . '</span>';
                                                }
                                                ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <p><button type="submit" class="button button-primary"><?php esc_html_e('Apply selected alt text', 'icap-seo'); ?></button></p>
                        </form>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="icap_seo_bulk_alt_discard">
                            <?php wp_nonce_field('icap_seo_bulk_alt_discard'); ?>
                            <button type="submit" class="button-link"><?php esc_html_e('Discard all suggestions', 'icap-seo'); ?></button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <div class="icap-seo-table-wrap">
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <?php icap_seo_render_sortable_th(__('Title', 'icap-seo'), $content_scores_orderby === 'title', $content_scores_order, false, $content_scores_sort_link('title', false)); ?>
                            <th><?php esc_html_e('Type', 'icap-seo'); ?></th>
                            <th><?php esc_html_e('Status', 'icap-seo'); ?></th>
                            <?php icap_seo_render_sortable_th(__('iCap Score', 'icap-seo'), $content_scores_orderby === 'score', $content_scores_order, true, $content_scores_sort_link('score', true)); ?>
                            <th><?php esc_html_e('Search Console', 'icap-seo'); ?></th>
                            <th><?php esc_html_e('AI', 'icap-seo'); ?></th>
                            <?php icap_seo_render_sortable_th(__('Clicks (28d)', 'icap-seo'), $content_scores_orderby === 'clicks', $content_scores_order, true, $content_scores_sort_link('clicks', true)); ?>
                            <?php icap_seo_render_sortable_th(__('Avg Position', 'icap-seo'), $content_scores_orderby === 'position', $content_scores_order, false, $content_scores_sort_link('position', false)); ?>
                            <?php icap_seo_render_sortable_th(__('Sessions (28d)', 'icap-seo'), $content_scores_orderby === 'sessions', $content_scores_order, true, $content_scores_sort_link('sessions', true)); ?>
                            <?php icap_seo_render_sortable_th(__('Engagement Rate', 'icap-seo'), $content_scores_orderby === 'engagement', $content_scores_order, true, $content_scores_sort_link('engagement', true)); ?>
                            <th><?php esc_html_e('Details', 'icap-seo'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($content_scores)) : ?>
                            <tr>
                                <td colspan="11">
                                    <?php if ($latest_scores_source === 'api') : ?>
                                        <?php esc_html_e('No scored content rows were returned for the latest scan yet.', 'icap-seo'); ?>
                                    <?php else : ?>
                                        <?php esc_html_e('No pages or posts found.', 'icap-seo'); ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php else : ?>
                            <?php foreach ($content_scores as $row) : ?>
                                <?php
                                $row_content_key = (isset($row['content_key']) && is_string($row['content_key']))
                                    ? sanitize_text_field($row['content_key'])
                                    : '';
                                ?>
                                <tr>
                                    <td>
                                        <a href="<?php echo esc_url($row['edit_link']); ?>">
                                            <?php echo esc_html($row['title']); ?>
                                        </a>
                                    </td>
                                    <td><?php echo esc_html($row['type']); ?></td>
                                    <td><?php echo esc_html($row['status']); ?></td>
                                    <td>
                                        <?php
                                        $row_score_percent = isset($row['icap_score_numeric']) ? max(0, min(100, (int) $row['icap_score_numeric'])) : 0;
                                        $row_score_color = icap_seo_score_color($row_score_percent);
                                        ?>
                                        <?php if (!isset($row['icap_score_numeric'])) : ?>
                                            <span class="icap-seo-score-bar-label"><?php echo esc_html($row['icap_score']); ?></span>
                                        <?php else : ?>
                                        <div class="icap-seo-score-bar-wrap">
                                            <div class="icap-seo-score-bar-track">
                                                <div class="icap-seo-score-bar-fill" style="width: <?php echo esc_attr((string) $row_score_percent); ?>%; background-color: <?php echo esc_attr($row_score_color); ?>;"></div>
                                            </div>
                                            <span class="icap-seo-score-bar-label"><?php echo esc_html($row['icap_score']); ?></span>
                                        </div>
                                        <?php if (!empty($row['local_partial'])) : ?>
                                            <span class="icap-seo-card-subtext"><?php esc_html_e('From WordPress data', 'icap-seo'); ?></span>
                                        <?php elseif ($content_scores_has_service_rows && ($row['source'] ?? '') === 'local') : ?>
                                            <span class="icap-seo-card-subtext"><?php esc_html_e('Checked on this site', 'icap-seo'); ?></span>
                                        <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $row_google_coverage_state = isset($row['google_coverage_state']) && is_string($row['google_coverage_state'])
                                            ? $row['google_coverage_state']
                                            : '';
                                        if ($row_google_coverage_state === '') {
                                            $row_google_bg = '#f1f1f1';
                                            $row_google_fg = '#6b7481';
                                            $row_google_label = __('No signal yet', 'icap-seo');
                                        } elseif (stripos($row_google_coverage_state, 'not indexed') === false && stripos($row_google_coverage_state, 'indexed') !== false) {
                                            $row_google_bg = '#eafaf0';
                                            $row_google_fg = '#1e7f4f';
                                            $row_google_label = $row_google_coverage_state;
                                        } else {
                                            $row_google_bg = '#fdf0e0';
                                            $row_google_fg = '#9a5b0a';
                                            $row_google_label = $row_google_coverage_state;
                                        }
                                        ?>
                                        <?php $row_google_style = 'display:inline-block; padding:2px 9px; border-radius:999px; font-size:11px; font-weight:600; white-space:nowrap; text-decoration:none; background:' . $row_google_bg . '; color:' . $row_google_fg . ';'; ?>
                                        <?php if ($row_google_coverage_state !== '' && $row_content_key !== '') : ?>
                                            <a href="<?php echo esc_url(add_query_arg(['page' => 'icap-seo', 'tab' => 'content-scores', 'content_key' => $row_content_key], admin_url('admin.php')) . '#icap-seo-indexing'); ?>" style="<?php echo esc_attr($row_google_style); ?>">
                                                <?php echo esc_html($row_google_label); ?>
                                            </a>
                                        <?php else : ?>
                                        <span style="<?php echo esc_attr($row_google_style); ?>">
                                            <?php echo esc_html($row_google_label); ?>
                                        </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($row_content_key !== '') : ?>
                                            <a class="icap-seo-ai-button" href="<?php echo esc_url(add_query_arg(['page' => 'icap-seo', 'tab' => 'content-scores', 'content_key' => $row_content_key, 'detail_tab' => 'ai-drafts'], admin_url('admin.php'))); ?>">
                                                <?php echo wp_kses(icap_seo_ai_icon('sparkle', 14), $tab_icon_allowed_html); ?><?php esc_html_e('Improve with AI', 'icap-seo'); ?>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        // null means "no data for this window", never rendered as 0 - a real
                                        // zero-click page (google_clicks === 0) must still show "0", not "—".
                                        echo isset($row['google_clicks']) && $row['google_clicks'] !== null
                                            ? esc_html((string) (int) $row['google_clicks'])
                                            : '&mdash;';
                                        ?>
                                    </td>
                                    <td>
                                        <?php
                                        echo isset($row['google_position']) && $row['google_position'] !== null
                                            ? esc_html(number_format((float) $row['google_position'], 1))
                                            : '&mdash;';
                                        ?>
                                    </td>
                                    <td>
                                        <?php
                                        // Same null-vs-real-zero discipline as clicks/position above, for GA4.
                                        echo isset($row['google_sessions']) && $row['google_sessions'] !== null
                                            ? esc_html((string) (int) $row['google_sessions'])
                                            : '&mdash;';
                                        ?>
                                    </td>
                                    <td>
                                        <?php
                                        echo isset($row['google_engagement_rate']) && $row['google_engagement_rate'] !== null
                                            ? esc_html(number_format((float) $row['google_engagement_rate'] * 100, 1)) . '%'
                                            : '&mdash;';
                                        ?>
                                    </td>
                                    <td>
                                        <?php if ($row_content_key !== '') : ?>
                                            <?php
                                            $detail_link = add_query_arg(
                                                [
                                                    'page' => 'icap-seo',
                                                    'tab' => 'content-scores',
                                                    'content_key' => $row_content_key,
                                                ],
                                                admin_url('admin.php')
                                            );
                                            ?>
                                            <a href="<?php echo esc_url($detail_link); ?>">
                                                <?php esc_html_e('View details', 'icap-seo'); ?>
                                            </a>
                                        <?php else : ?>
                                            <span>&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <p class="description">
                <?php if ($latest_scores_source === 'api') : ?>
                    <?php esc_html_e('Data source: live iCap SEO API scan results.', 'icap-seo'); ?>
                <?php elseif (!$service_is_premium) : ?>
                    <?php esc_html_e('Scores come from the 36 free checks on this site. Open any page for its results and fixes.', 'icap-seo'); ?>
                <?php else : ?>
                    <?php esc_html_e('Data source: placeholder fallback (API results unavailable for this view).', 'icap-seo'); ?>
                <?php endif; ?>
            </p>
            <?php endif; // selected_content_key === '' ?>
            <?php if ($selected_content_key !== '') : ?>
                <p class="icap-seo-breadcrumb">
                    <a href="<?php echo esc_url(add_query_arg(['page' => 'icap-seo', 'tab' => 'content-scores'], admin_url('admin.php'))); ?>">&larr; <?php esc_html_e('Back to Content Scores', 'icap-seo'); ?></a>
                </p>
                <h2><?php esc_html_e('Content Detail', 'icap-seo'); ?></h2>
                <?php if (!empty($content_detail_is_posts_page)) : ?>
                    <div class="notice notice-warning inline" style="margin: 0 0 12px;">
                        <p>
                            <?php esc_html_e('This page is set as your site\'s Posts page (Settings > Reading), so WordPress shows your latest posts here instead of this page\'s own content. Title, meta description, canonical URL, and structured data recommendations still work. Content-body recommendations (headings, paragraphs, images, links, content depth) can\'t be verified or fixed here, because the content that would contain them is never displayed.', 'icap-seo'); ?>
                        </p>
                    </div>
                <?php endif; ?>
                <?php if ($content_score_detail_error !== '') : ?>
                    <div class="notice notice-error inline">
                        <p><?php echo esc_html($content_score_detail_error); ?></p>
                    </div>
                <?php elseif (empty($content_score_detail)) : ?>
                    <p><?php esc_html_e('No detail data available for this content key yet.', 'icap-seo'); ?></p>
                <?php else : ?>
                    <?php
                    $detail_title = isset($content_score_detail['title']) && is_string($content_score_detail['title']) && $content_score_detail['title'] !== ''
                        ? sanitize_text_field($content_score_detail['title'])
                        : __('Untitled content', 'icap-seo');
                    $detail_status = isset($content_score_detail['status']) && is_string($content_score_detail['status'])
                        ? sanitize_text_field($content_score_detail['status'])
                        : '';
                    $detail_type = isset($content_score_detail['post_type']) && is_string($content_score_detail['post_type'])
                        ? sanitize_text_field($content_score_detail['post_type'])
                        : '';
                    $detail_permalink = isset($content_score_detail['permalink']) && is_string($content_score_detail['permalink'])
                        ? esc_url_raw($content_score_detail['permalink'])
                        : '';
                    $detail_score = isset($content_score_detail['overall_score']) ? (int) $content_score_detail['overall_score'] : 0;
                    $detail_category_scores = isset($content_score_detail['category_scores']) && is_array($content_score_detail['category_scores'])
                        ? $content_score_detail['category_scores']
                        : [];
                    if (!empty($detail_category_scores)) {
                        arsort($detail_category_scores);
                    }
                    $detail_issues = isset($content_score_detail['issues']) && is_array($content_score_detail['issues'])
                        ? $content_score_detail['issues']
                        : [];
                    // Free image and heading checks run against this page's rendered HTML, so
                    // they don't depend on the scan service. Service rows win when both report a code.
                    $local_post_id = $detail_permalink !== '' ? url_to_postid($detail_permalink) : 0;
                    $local_body_html = $local_post_id > 0 ? (string) apply_filters('the_content', get_post_field('post_content', $local_post_id)) : '';
                    $local_result = ICap_SEO_Local_Checks::run_for_post($detail_permalink, $local_body_html, $local_post_id > 0 ? get_post($local_post_id) : null);
                    $local_codes_ran = $local_result['ran'];
                    $detail_issue_codes = array_map(
                        static fn($row): string => is_array($row) && isset($row['issue_code']) ? sanitize_key((string) $row['issue_code']) : '',
                        $detail_issues
                    );
                    foreach ($local_result['issues'] as $local_row) {
                        if (!in_array($local_row['issue_code'], $detail_issue_codes, true)) {
                            $detail_issues[] = $local_row;
                        }
                    }
                    $severity_order = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];
                    usort($detail_issues, static function ($left, $right) use ($severity_order): int {
                        $left_severity = isset($left['severity']) && is_string($left['severity']) ? sanitize_key($left['severity']) : 'medium';
                        $right_severity = isset($right['severity']) && is_string($right['severity']) ? sanitize_key($right['severity']) : 'medium';
                        $left_rank = $severity_order[$left_severity] ?? 4;
                        $right_rank = $severity_order[$right_severity] ?? 4;
                        return $left_rank <=> $right_rank;
                    });
                    $locally_applied_issue_codes = isset($locally_applied_issue_codes) && is_array($locally_applied_issue_codes)
                        ? array_values(array_unique(array_map(static fn($value): string => sanitize_key((string) $value), $locally_applied_issue_codes)))
                        : [];
                    $current_meta_description_value = isset($current_meta_description_value) && is_string($current_meta_description_value)
                        ? sanitize_text_field($current_meta_description_value)
                        : '';
                    $open_detail_issues = [];
                    $applied_detail_issues = [];
                    foreach ($detail_issues as $issue_row) {
                        if (!is_array($issue_row)) {
                            continue;
                        }
                        $code = isset($issue_row['issue_code']) ? sanitize_key((string) $issue_row['issue_code']) : '';
                        if ($code !== '' && in_array($code, $locally_applied_issue_codes, true)) {
                            $applied_detail_issues[] = $issue_row;
                        } else {
                            $open_detail_issues[] = $issue_row;
                        }
                    }
                    $detail_history = isset($content_score_detail['history']) && is_array($content_score_detail['history'])
                        ? $content_score_detail['history']
                        : [];
                    $trend_summary = __('Insufficient history for trend.', 'icap-seo');
                    if (count($detail_history) >= 2) {
                        $latest_history_score = isset($detail_history[0]['overall_score']) ? (int) $detail_history[0]['overall_score'] : 0;
                        $oldest_history_score = isset($detail_history[count($detail_history) - 1]['overall_score']) ? (int) $detail_history[count($detail_history) - 1]['overall_score'] : 0;
                        $trend_delta = $latest_history_score - $oldest_history_score;
                        if ($trend_delta > 0) {
                            /* translators: %1$+d: signed score change, %2$d: number of scans */
                            $trend_summary = sprintf(__('Improving (%1$+d over %2$d scans).', 'icap-seo'), $trend_delta, count($detail_history));
                        } elseif ($trend_delta < 0) {
                            /* translators: %1$+d: signed score change, %2$d: number of scans */
                            $trend_summary = sprintf(__('Declining (%1$+d over %2$d scans).', 'icap-seo'), $trend_delta, count($detail_history));
                        } else {
                            /* translators: %d: number of scans */
                            $trend_summary = sprintf(__('Flat trend (0 over %d scans).', 'icap-seo'), count($detail_history));
                        }
                    }
                    ?>
                    <?php
                    // Page/Type/Status/Overall score plus per-page Search Console/Analytics
                    // stats as icon cards, matching the Overview tab's .icap-seo-cards
                    // grid pattern rather than the plain meta-line text used elsewhere -
                    // these are scannable at-a-glance stats, not a single label:value line.
                    $detail_google_performance = isset($content_score_detail['google_performance']) && is_array($content_score_detail['google_performance'])
                        ? $content_score_detail['google_performance']
                        : null;
                    $detail_google_analytics = isset($content_score_detail['google_analytics']) && is_array($content_score_detail['google_analytics'])
                        ? $content_score_detail['google_analytics']
                        : null;
                    // The Google cards and the indexing panel always show, so every page has
                    // the same layout; when there's no data they say why instead of vanishing.
                    $detail_google_connected = ($google_connection_status['status'] ?? '') === 'connected';
                    $detail_gsc_property = (string) ($google_connection_status['search_console_property_url'] ?? '');
                    // From WordPress itself: on-site detail shows a label in the Status card, not the post status.
                    $detail_is_private = in_array((string) get_post_status($this->extract_post_id_from_content_key($selected_content_key)), ['private', 'draft', 'pending', 'future'], true);
                    $detail_google_empty_reason = static function (bool $source_connected, string $no_data) use ($service_is_registered, $detail_is_private, $detail_google_connected): string {
                        if (!$service_is_registered) {
                            return __('Register this site to see Google data here', 'icap-seo');
                        }
                        if ($detail_is_private) {
                            return __('Google doesn\'t see pages that aren\'t public', 'icap-seo');
                        }
                        if (!$detail_google_connected || !$source_connected) {
                            return __('Connect Google on the Account tab', 'icap-seo');
                        }
                        return $no_data;
                    };
                    ?>
                    <div class="icap-seo-cards">
                        <div class="icap-seo-card icap-seo-card--icon icap-seo-card--page">
                            <div class="icap-seo-card-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16"/><path d="M4 12h10"/><path d="M4 18h7"/></svg>
                            </div>
                            <div class="icap-seo-card-text">
                                <h3><?php esc_html_e('Page', 'icap-seo'); ?></h3>
                                <p class="icap-seo-card-value"><?php echo esc_html($detail_title); ?></p>
                                <?php if ($detail_permalink !== '') : ?>
                                    <p class="icap-seo-card-subtext"><a href="<?php echo esc_url($detail_permalink); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('View published page', 'icap-seo'); ?></a></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="icap-seo-card icap-seo-card--icon">
                            <div class="icap-seo-card-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2h9l5 5v15H6z"/><path d="M15 2v5h5"/></svg>
                            </div>
                            <div class="icap-seo-card-text">
                                <h3><?php esc_html_e('Type', 'icap-seo'); ?></h3>
                                <p class="icap-seo-card-value"><?php echo esc_html($detail_type !== '' ? $detail_type : 'n/a'); ?></p>
                            </div>
                        </div>
                        <div class="icap-seo-card icap-seo-card--icon">
                            <div class="icap-seo-card-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 6-6"/></svg>
                            </div>
                            <div class="icap-seo-card-text">
                                <h3><?php esc_html_e('Status', 'icap-seo'); ?></h3>
                                <?php $detail_status_object = $detail_status !== '' ? get_post_status_object($detail_status) : null; ?>
                                <p class="icap-seo-card-value"><?php echo esc_html($detail_status_object !== null ? $detail_status_object->label : ($detail_status !== '' ? $detail_status : 'n/a')); ?></p>
                                <?php if (!empty($content_detail_is_local)) : ?>
                                    <p class="icap-seo-card-subtext"><?php esc_html_e('Checked on this site', 'icap-seo'); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="icap-seo-card icap-seo-card--icon">
                            <div class="icap-seo-card-icon" aria-hidden="true" style="background: <?php echo esc_attr(ICap_SEO_Admin::score_color($detail_score)); ?>;">
                                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l3 2"/><path d="M9 2h6"/></svg>
                            </div>
                            <div class="icap-seo-card-text">
                                <h3><?php esc_html_e('Overall score', 'icap-seo'); ?></h3>
                                <p class="icap-seo-card-value" style="color: <?php echo esc_attr(ICap_SEO_Admin::score_text_color($detail_score)); ?>;"><?php echo esc_html(sprintf('%d/100', $detail_score)); ?></p>
                            </div>
                        </div>
                        <?php if ($detail_google_performance !== null) : ?>
                            <div class="icap-seo-card icap-seo-card--icon">
                                <div class="icap-seo-card-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.35-4.35"/></svg>
                                </div>
                                <div class="icap-seo-card-text">
                                    <h3><?php esc_html_e('Search Console (28d)', 'icap-seo'); ?></h3>
                                    <p class="icap-seo-card-value">
                                        <?php
                                        $detail_gsc_clicks = (int) $detail_google_performance['clicks'];
                                        echo esc_html(sprintf(
                                            /* translators: %d: clicks in the last 28 days */
                                            _n('%d click', '%d clicks', $detail_gsc_clicks, 'icap-seo'),
                                            $detail_gsc_clicks
                                        ));
                                        ?>
                                    </p>
                                    <p class="icap-seo-card-subtext">
                                        <?php
                                        echo esc_html(sprintf(
                                            /* translators: 1: impressions, 2: CTR percentage, 3: average position, all from Google Search Console, last 28 days */
                                            __('%1$d impressions · %2$s CTR · avg position %3$s', 'icap-seo'),
                                            (int) $detail_google_performance['impressions'],
                                            number_format((float) $detail_google_performance['ctr'] * 100, 1) . '%',
                                            number_format((float) $detail_google_performance['position'], 1)
                                        ));
                                        ?>
                                    </p>
                                </div>
                            </div>
                        <?php else : ?>
                            <div class="icap-seo-card icap-seo-card--icon is-empty">
                                <div class="icap-seo-card-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.35-4.35"/></svg>
                                </div>
                                <div class="icap-seo-card-text">
                                    <h3><?php esc_html_e('Search Console (28d)', 'icap-seo'); ?></h3>
                                    <p class="icap-seo-card-value icap-seo-card-value--muted"><?php esc_html_e('No data', 'icap-seo'); ?></p>
                                    <p class="icap-seo-card-subtext"><?php echo esc_html($detail_google_empty_reason($detail_gsc_property !== '', __('This page hasn\'t appeared in Google searches in the last 28 days', 'icap-seo'))); ?></p>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php if ($detail_google_analytics !== null) : ?>
                            <div class="icap-seo-card icap-seo-card--icon">
                                <div class="icap-seo-card-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V10M12 20V4M20 20v-7"/></svg>
                                </div>
                                <div class="icap-seo-card-text">
                                    <h3><?php esc_html_e('Google Analytics (28d)', 'icap-seo'); ?></h3>
                                    <p class="icap-seo-card-value">
                                        <?php
                                        $detail_ga_sessions = (int) $detail_google_analytics['sessions'];
                                        echo esc_html(sprintf(
                                            /* translators: %d: sessions in the last 28 days */
                                            _n('%d session', '%d sessions', $detail_ga_sessions, 'icap-seo'),
                                            $detail_ga_sessions
                                        ));
                                        ?>
                                    </p>
                                    <p class="icap-seo-card-subtext">
                                        <?php
                                        echo esc_html(sprintf(
                                            /* translators: 1: page views, 2: engagement rate percentage, 3: average session duration in seconds, all from Google Analytics, last 28 days */
                                            __('%1$d page views · %2$s engagement · %3$ss avg duration', 'icap-seo'),
                                            (int) $detail_google_analytics['page_views'],
                                            number_format((float) $detail_google_analytics['engagement_rate'] * 100, 1) . '%',
                                            number_format((float) $detail_google_analytics['avg_session_duration'], 0)
                                        ));
                                        ?>
                                    </p>
                                </div>
                            </div>
                        <?php else : ?>
                            <div class="icap-seo-card icap-seo-card--icon is-empty">
                                <div class="icap-seo-card-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/></svg>
                                </div>
                                <div class="icap-seo-card-text">
                                    <h3><?php esc_html_e('Google Analytics (28d)', 'icap-seo'); ?></h3>
                                    <p class="icap-seo-card-value icap-seo-card-value--muted"><?php esc_html_e('No data', 'icap-seo'); ?></p>
                                    <p class="icap-seo-card-subtext"><?php echo esc_html($detail_google_empty_reason(!empty($google_connection_status['analytics_property_id']), __('No visits to this page in the last 28 days', 'icap-seo'))); ?></p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($current_meta_description_value !== '') : ?>
                        <p class="description">
                            <strong><?php esc_html_e('Current meta description:', 'icap-seo'); ?></strong>
                            <?php echo esc_html($current_meta_description_value); ?>
                        </p>
                    <?php endif; ?>
                    <?php
                    $detail_google_verification = isset($content_score_detail['google_verification']) && is_array($content_score_detail['google_verification'])
                        ? $content_score_detail['google_verification']
                        : null;
                    ?>
                    <?php
                    // After an AI change is published the admin lands at the top of this
                    // page; show what changed here, once, with a link to see it live.
                    $detail_last_ai_change = $notice_code !== '' && substr($notice_code, -10) === '_published'
                        ? $this->last_ai_change_for_post($this->extract_post_id_from_content_key($selected_content_key))
                        : null;
                    if ($detail_last_ai_change !== null && $notice_code !== $detail_last_ai_change['generator'] . '_published') {
                        $detail_last_ai_change = null;
                    }
                    ?>
                    <?php if ($detail_last_ai_change !== null) : ?>
                        <div class="icap-seo-panel icap-seo-just-changed">
                            <h3><?php esc_html_e('What changed on the page', 'icap-seo'); ?></h3>
                            <?php if ($detail_permalink !== '') : ?>
                                <p><a href="<?php echo esc_url($detail_permalink); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('View the published page', 'icap-seo'); ?></a></p>
                            <?php endif; ?>
                            <?php if (!empty($detail_last_ai_change['html'])) : ?>
                                <p><strong><?php esc_html_e('Added to the end of the page:', 'icap-seo'); ?></strong></p>
                                <div><?php echo wp_kses_post((string) $detail_last_ai_change['html']); ?></div>
                            <?php else : ?>
                                <?php icap_seo_render_just_changed_paragraphs($detail_last_ai_change, '', ''); ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php
                    $detail_coverage_state = $detail_google_verification !== null ? (string) ($detail_google_verification['coverage_state'] ?? '') : '';
                    // Search Console's inspect page only opens with the page id Google hands
                    // out during a scan. Until a scan brings that link, open the property's
                    // Pages report, where the page can be pasted into the inspect box.
                    $detail_gsc_inspection_link = $detail_google_verification !== null ? (string) ($detail_google_verification['inspection_link'] ?? '') : '';
                    $detail_gsc_inspect_url = $detail_gsc_inspection_link !== ''
                        ? $detail_gsc_inspection_link
                        : ($detail_gsc_property !== ''
                            ? add_query_arg('resource_id', rawurlencode($detail_gsc_property), 'https://search.google.com/search-console/index')
                            : 'https://search.google.com/search-console');
                    ?>
                    <?php if ($detail_coverage_state === '') : ?>
                        <div class="icap-seo-panel icap-seo-indexing is-unknown" id="icap-seo-indexing">
                            <h3><?php esc_html_e('Google indexing', 'icap-seo'); ?></h3>
                            <p class="icap-seo-indexing-state"><?php esc_html_e('No report from Google yet', 'icap-seo'); ?></p>
                            <p>
                                <?php
                                $detail_indexing_unknown_reason = $detail_google_empty_reason(
                                    $detail_gsc_property !== '',
                                    __('Google hasn\'t reported on this page yet. iCap SEO asks Google about each page during scans; new or rarely visited pages can take a while to show up.', 'icap-seo')
                                );
                                echo esc_html($detail_indexing_unknown_reason);
                                ?>
                            </p>
                            <?php if ($service_is_registered && !$detail_is_private && $detail_google_connected && $detail_gsc_property !== '') : ?>
                                <p><a href="<?php echo esc_url($detail_gsc_inspect_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Check this page in Search Console', 'icap-seo'); ?></a></p>
                            <?php endif; ?>
                        </div>
                    <?php else : ?>
                        <?php
                        $detail_indexing = icap_seo_indexing_guidance($detail_coverage_state);
                        $detail_indexing_checked = (string) ($detail_google_verification['checked_at'] ?? '');
                        $detail_indexing_checked_ts = $detail_indexing_checked !== '' ? strtotime($detail_indexing_checked) : false;
                        $detail_indexing_codes = array_map(
                            static fn($issue_row): string => is_array($issue_row) && isset($issue_row['issue_code']) ? sanitize_key((string) $issue_row['issue_code']) : '',
                            $open_detail_issues
                        );
                        $detail_indexing_base_url = add_query_arg(
                            ['page' => 'icap-seo', 'tab' => 'content-scores', 'content_key' => $selected_content_key],
                            admin_url('admin.php')
                        );
                        // Content expanded since Google last crawled the page has done its job;
                        // what's left is asking Google to look again, so don't suggest it twice.
                        $detail_indexing_crawled_ts = !empty($detail_google_verification['last_crawl_time']) ? strtotime((string) $detail_google_verification['last_crawl_time']) : 0;
                        $detail_content_expanded = null;
                        foreach ((isset($remediation_audit_entries) && is_array($remediation_audit_entries) ? $remediation_audit_entries : []) as $audit_entry) {
                            if (empty($audit_entry['content_depth_changed']) || empty($audit_entry['timestamp'])) {
                                continue;
                            }
                            $expanded_ts = strtotime(get_gmt_from_date((string) $audit_entry['timestamp']) . ' UTC');
                            if ($expanded_ts && $expanded_ts > $detail_indexing_crawled_ts && ($detail_content_expanded === null || $expanded_ts > $detail_content_expanded['ts'])) {
                                $detail_content_expanded = ['ts' => $expanded_ts, 'words' => (int) ($audit_entry['content_depth_words_added'] ?? 0)];
                            }
                        }
                        if ($detail_content_expanded !== null) {
                            $detail_indexing['fixes'] = array_values(array_diff($detail_indexing['fixes'], ['content_depth']));
                        }
                        // Each step links to the plugin tool that does it; steps whose finding
                        // isn't open on this page are left out rather than shown as no-ops.
                        $detail_indexing_steps = [];
                        if ($detail_content_expanded !== null) {
                            $detail_indexing_steps[] = [
                                'label' => sprintf(
                                    /* translators: 1: number of words, 2: date */
                                    __('Done: %1$d words added with AI on %2$s, after Google\'s last visit', 'icap-seo'),
                                    $detail_content_expanded['words'],
                                    date_i18n(get_option('date_format'), $detail_content_expanded['ts'])
                                ),
                                'href' => '',
                                'note' => '',
                            ];
                        }
                        // Google finds pages through the sitemap, so a missing or broken one
                        // comes first. Read from the cached Search Console report only.
                        $detail_sitemap_findings = icap_seo_sitemap_findings($detail_seo_performance['gsc']['sitemaps'] ?? null);
                        if ($detail_sitemap_findings !== null && !empty($detail_sitemap_findings['problems'])) {
                            $detail_indexing_steps[] = [
                                'label' => $detail_sitemap_findings['submitted']
                                    ? __('Fix your sitemap in Search Console', 'icap-seo')
                                    : __('Submit your sitemap to Google', 'icap-seo'),
                                'href' => add_query_arg(['page' => 'icap-seo', 'tab' => 'seo-performance'], admin_url('admin.php')) . '#icap-seo-sitemaps',
                                'note' => '',
                            ];
                        }
                        foreach ($detail_indexing['fixes'] as $indexing_fix) {
                            if ($indexing_fix === 'content_depth') {
                                $detail_indexing_steps[] = [
                                    'label' => __('Expand the page\'s content with AI', 'icap-seo'),
                                    'href' => add_query_arg('detail_tab', 'ai-drafts', $detail_indexing_base_url) . '#icap-seo-ai-content_depth',
                                    'note' => $service_is_premium ? '' : __('Premium', 'icap-seo'),
                                    // Writes a draft to review on the AI Improvements tab; nothing publishes yet.
                                    'form' => $service_is_premium ? [
                                        'action' => 'icap_seo_preview_content_depth',
                                        'fields' => ['return_to' => 'icap-seo-ai-content_depth', 'detail_tab' => 'ai-drafts'],
                                        'button' => __('Write a draft', 'icap-seo'),
                                        'progress' => __('Writing expanded content…', 'icap-seo'),
                                    ] : null,
                                ];
                            } elseif ($indexing_fix === 'internal_links') {
                                // Links from other pages are how Google finds this one; that's done by hand on those pages.
                                if (in_array('no_inbound_internal_links', $detail_indexing_codes, true)) {
                                    $detail_indexing_steps[] = [
                                        'label' => __('Link to this page from a related page or a menu (nothing on your site links here yet)', 'icap-seo'),
                                        'href' => add_query_arg('detail_tab', 'recommendations', $detail_indexing_base_url),
                                        'note' => '',
                                        'form' => [
                                            'action' => 'icap_seo_apply_remediation',
                                            'codes' => ['no_inbound_internal_links'],
                                            'fields' => ['return_to' => 'icap-seo-indexing'],
                                            'button' => __('Add links to it', 'icap-seo'),
                                            'progress' => __('Adding links…', 'icap-seo'),
                                        ],
                                    ];
                                }
                                if (!array_intersect(['low_internal_linking', 'no_links_detected'], $detail_indexing_codes)) {
                                    continue;
                                }
                                $detail_indexing_steps[] = [
                                    'label' => __('Add internal links to this page\'s content', 'icap-seo'),
                                    'href' => add_query_arg('detail_tab', 'recommendations', $detail_indexing_base_url),
                                    'note' => '',
                                    'form' => [
                                        'action' => 'icap_seo_apply_remediation',
                                        'codes' => array_values(array_intersect(['no_links_detected', 'low_internal_linking'], $detail_indexing_codes)),
                                        'fields' => ['return_to' => 'icap-seo-indexing'],
                                        'button' => __('Add links', 'icap-seo'),
                                        'progress' => __('Applying fixes…', 'icap-seo'),
                                    ],
                                ];
                            } elseif ($indexing_fix === 'title_meta' && array_intersect(['title_length_out_of_range', 'missing_title_tag', 'missing_meta_description', 'meta_description_length_out_of_range'], $detail_indexing_codes)) {
                                $detail_indexing_steps[] = [
                                    'label' => __('Fix the title and meta description', 'icap-seo'),
                                    'href' => add_query_arg('detail_tab', 'recommendations', $detail_indexing_base_url),
                                    'note' => '',
                                    'form' => [
                                        'action' => 'icap_seo_apply_remediation',
                                        'codes' => array_values(array_intersect(['missing_title_tag', 'title_length_out_of_range', 'missing_meta_description', 'meta_description_length_out_of_range'], $detail_indexing_codes)),
                                        'fields' => ['return_to' => 'icap-seo-indexing'],
                                        'button' => __('Fix them', 'icap-seo'),
                                        'progress' => __('Applying fixes…', 'icap-seo'),
                                    ],
                                ];
                            } elseif ($indexing_fix === 'redirect' && $detail_permalink !== '') {
                                $detail_indexing_path = (string) wp_parse_url($detail_permalink, PHP_URL_PATH);
                                $detail_indexing_steps[] = [
                                    'label' => __('Redirect this address to another page', 'icap-seo'),
                                    'href' => add_query_arg(['page' => 'icap-seo', 'tab' => 'redirects', 'prefill_source' => $detail_indexing_path !== '' ? $detail_indexing_path : '/'], admin_url('admin.php')),
                                    'note' => '',
                                ];
                            }
                        }
                        ?>
                        <div class="icap-seo-panel icap-seo-indexing<?php echo $detail_indexing['indexed'] ? ' is-indexed' : ''; ?>" id="icap-seo-indexing">
                            <h3><?php esc_html_e('Google indexing', 'icap-seo'); ?></h3>
                            <p>
                                <span class="icap-seo-indexing-state"><?php echo esc_html($detail_coverage_state); ?></span>
                                <?php if ($detail_indexing_checked_ts) : ?>
                                    <span class="description">
                                        <?php
                                        /* translators: %s: date Google Search Console was last checked */
                                        echo esc_html(sprintf(__('Checked %s', 'icap-seo'), date_i18n(get_option('date_format'), $detail_indexing_checked_ts)));
                                        ?>
                                    </span>
                                <?php endif; ?>
                            </p>
                            <p><?php echo esc_html($detail_indexing['meaning']); ?></p>
                            <?php if (!$detail_indexing['indexed']) : ?>
                                <ol class="icap-seo-indexing-steps">
                                    <?php foreach ($detail_indexing_steps as $indexing_step) : ?>
                                        <li>
                                            <?php if ($indexing_step['href'] === '') : ?>
                                                <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php echo esc_html($indexing_step['label']); ?>
                                            <?php else : ?>
                                            <a href="<?php echo esc_url($indexing_step['href']); ?>"><?php echo esc_html($indexing_step['label']); ?></a>
                                            <?php endif; ?>
                                            <?php if ($indexing_step['note'] !== '') : ?>
                                                <span class="icap-seo-ai-badge"><?php echo esc_html($indexing_step['note']); ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($indexing_step['form'])) : ?>
                                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form icap-seo-indexing-step-form" data-progress-label="<?php echo esc_attr($indexing_step['form']['progress']); ?>">
                                                    <input type="hidden" name="action" value="<?php echo esc_attr($indexing_step['form']['action']); ?>">
                                                    <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                                    <?php foreach (($indexing_step['form']['codes'] ?? []) as $indexing_step_code) : ?>
                                                        <input type="hidden" name="approved_issue_codes[]" value="<?php echo esc_attr($indexing_step_code); ?>">
                                                    <?php endforeach; ?>
                                                    <?php foreach ($indexing_step['form']['fields'] as $indexing_field_name => $indexing_field_value) : ?>
                                                        <input type="hidden" name="<?php echo esc_attr($indexing_field_name); ?>" value="<?php echo esc_attr($indexing_field_value); ?>">
                                                    <?php endforeach; ?>
                                                    <?php wp_nonce_field($indexing_step['form']['action']); ?>
                                                    <button type="submit" class="button button-small"><?php echo esc_html($indexing_step['form']['button']); ?></button>
                                                </form>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                    <li>
                                        <a href="<?php echo esc_url($detail_gsc_inspect_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html(empty($detail_indexing_steps) ? __('Open this page in Search Console', 'icap-seo') : __('Then ask Google to index it again in Search Console', 'icap-seo')); ?></a>
                                        <span class="description"><?php echo esc_html($detail_gsc_inspection_link !== ''
                                            ? __('Click "Request indexing" there. Google only allows this from Search Console.', 'icap-seo')
                                            : __('Paste this page\'s address into the search box at the top, then click "Request indexing". Google only allows this from Search Console.', 'icap-seo')); ?></span>
                                    </li>
                                </ol>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($content_detail_is_local)) : ?>
                    <div class="notice notice-info inline" style="margin:12px 0;">
                        <p><?php esc_html_e('These free checks ran on this site, and their fixes apply here without any connection. Registering adds free Google Search Console and Google Analytics reports. Premium adds AI Improvements, plus scans, reachability, and broken-link checks from outside your site.', 'icap-seo'); ?></p>
                        <?php if (!empty($content_score_detail['partial'])) : ?>
                            <p><?php esc_html_e('This site couldn\'t request its own page, so these checks read the page\'s WordPress content instead. Results can differ from the live page, and checks that need the live page show as Couldn\'t check.', 'icap-seo'); ?></p>
                        <?php endif; ?>
                    </div>
                    <?php else : ?>
                    <div class="icap-seo-actions" style="margin:12px 0;">
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form">
                            <input type="hidden" name="action" value="icap_seo_rescan_content">
                            <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                            <?php wp_nonce_field('icap_seo_rescan_content'); ?>
                            <button type="submit" class="button button-secondary"><?php esc_html_e('Rescan this page', 'icap-seo'); ?></button>
                            <div class="icap-seo-scan-progress" data-scanning-label="<?php esc_attr_e('Scanning this page…', 'icap-seo'); ?>">
                                <span class="icap-seo-scan-progress-track"></span>
                                <span class="icap-seo-scan-progress-label"></span>
                            </div>
                        </form>
                        <p class="description" style="margin:6px 0 0;">
                            <?php esc_html_e('Scans this page from outside your site with the iCap SEO service.', 'icap-seo'); ?>
                        </p>
                    </div>
                    <?php endif; ?>
                    <?php
                    $content_detail_tab = isset($_GET['detail_tab']) ? sanitize_key(wp_unslash($_GET['detail_tab'])) : 'recommendations'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing.
                    if (!in_array($content_detail_tab, ['recommendations', 'ai-drafts', 'history'], true)) {
                        $content_detail_tab = 'recommendations';
                    }
                    $content_detail_tabs = [
                        'recommendations' => __('Fixes', 'icap-seo'),
                        'ai-drafts' => __('AI Improvements', 'icap-seo'),
                        'history' => __('History', 'icap-seo'),
                    ];
                    $open_detail_issue_codes = array_map(
                        static fn($issue_row): string => is_array($issue_row) && isset($issue_row['issue_code']) ? sanitize_key((string) $issue_row['issue_code']) : '',
                        $open_detail_issues
                    );
                    // Findings on this page that an AI action fixes. Posts-page body fixes have
                    // no visible effect (see the notice above), so they don't count here.
                    $detail_ai_actions = empty($content_detail_is_posts_page)
                        ? icap_seo_ai_actions_for_issues($open_detail_issue_codes)
                        : array_values(array_intersect(icap_seo_ai_actions_for_issues($open_detail_issue_codes), ['page_title', 'meta_description']));
                    // Google not indexing the page for thin content counts as a suggestion too,
                    // so the card, the tab count and the indexing panel agree.
                    if (
                        empty($content_detail_is_posts_page)
                        && isset($detail_indexing)
                        && in_array('content_depth', $detail_indexing['fixes'], true)
                        && !in_array('content_depth', $detail_ai_actions, true)
                    ) {
                        $detail_ai_actions = array_values(array_intersect(array_keys(icap_seo_ai_action_catalog()), array_merge($detail_ai_actions, ['content_depth'])));
                    }
                    // Once a page has been rewritten and its sentence checks pass, only the
                    // reading-ease score is left, and that comes down to long words and names.
                    // Another rewrite rarely moves it, so stop suggesting one.
                    $readability_rewrite_count = 0;
                    foreach ((isset($remediation_audit_entries) && is_array($remediation_audit_entries) ? $remediation_audit_entries : []) as $audit_entry) {
                        if (in_array('readability_score_low', (array) ($audit_entry['issue_codes'] ?? []), true)) {
                            $readability_rewrite_count++;
                        }
                    }
                    $readability_only_word_choice = in_array('readability_score_low', $open_detail_issue_codes, true)
                        && !array_intersect(['readability_long_sentences_high', 'readability_low_transition_word_usage', 'readability_passive_voice_high'], $open_detail_issue_codes);
                    $readability_ai_done = $readability_only_word_choice && $readability_rewrite_count > 0;
                    if ($readability_ai_done) {
                        $detail_ai_actions = array_values(array_diff($detail_ai_actions, ['readability_rewrite']));
                    }
                    $ai_action_catalog = icap_seo_ai_action_catalog();
                    $ai_drafts_tab_url = add_query_arg(
                        [
                            'page' => 'icap-seo',
                            'tab' => 'content-scores',
                            'content_key' => $selected_content_key,
                            'detail_tab' => 'ai-drafts',
                        ],
                        admin_url('admin.php')
                    );
                    ?>
                    <nav class="icap-seo-subnav">
                        <?php foreach ($content_detail_tabs as $detail_tab_key => $detail_tab_label) : ?>
                            <?php
                            $detail_tab_url = add_query_arg(
                                [
                                    'page' => 'icap-seo',
                                    'tab' => 'content-scores',
                                    'content_key' => $selected_content_key,
                                    'detail_tab' => $detail_tab_key,
                                ],
                                admin_url('admin.php')
                            );
                            $detail_tab_active = $content_detail_tab === $detail_tab_key;
                            ?>
                            <a href="<?php echo esc_url($detail_tab_url); ?>" class="icap-seo-subnav-link<?php echo $detail_tab_active ? ' is-active' : ''; ?><?php echo $detail_tab_key === 'ai-drafts' ? ' icap-seo-subnav-link--ai' : ''; ?>">
                                <?php if ($detail_tab_key === 'ai-drafts') : ?>
                                    <?php echo wp_kses(icap_seo_ai_icon('sparkle', 14), $tab_icon_allowed_html); ?>
                                <?php endif; ?>
                                <?php echo esc_html($detail_tab_label); ?>
                                <?php if ($detail_tab_key === 'ai-drafts' && !empty($detail_ai_actions)) : ?>
                                    <span class="icap-seo-subnav-count">
                                        <?php echo esc_html(number_format_i18n(count($detail_ai_actions))); ?>
                                        <span class="screen-reader-text"><?php esc_html_e('AI improvements suggested', 'icap-seo'); ?></span>
                                    </span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                    <?php if ($content_detail_tab === 'recommendations' && !empty($detail_ai_actions)) : ?>
                        <div class="icap-seo-ai-callout">
                            <span class="icap-seo-ai-callout-art" aria-hidden="true"><?php echo wp_kses(icap_seo_ai_icon('sparkle', 24), $tab_icon_allowed_html); ?></span>
                            <div class="icap-seo-ai-callout-body">
                                <strong>
                                    <?php
                                    echo esc_html(sprintf(
                                        /* translators: %d: number of fixes AI can write on this page */
                                        _n('AI can write %d of these fixes for you', 'AI can write %d of these fixes for you', count($detail_ai_actions), 'icap-seo'),
                                        count($detail_ai_actions)
                                    ));
                                    ?>
                                </strong>
                                <span>
                                    <?php
                                    echo esc_html(implode(', ', array_map(static fn(string $generator): string => $ai_action_catalog[$generator]['label'], $detail_ai_actions)));
                                    echo $service_is_premium
                                        ? ' &mdash; ' . esc_html__('marked AI below.', 'icap-seo')
                                        : ' &mdash; ' . esc_html__('with Premium.', 'icap-seo');
                                    ?>
                                </span>
                            </div>
                            <a class="button button-primary" href="<?php echo esc_url($ai_drafts_tab_url); ?>"><?php esc_html_e('See AI Improvements', 'icap-seo'); ?></a>
                        </div>
                    <?php endif; ?>
                    <?php if ($content_detail_tab === 'recommendations') : ?>
                    <?php
                    $detail_near_page_one = $this->near_page_one_entry_for_post((int) $local_post_id);
                    if ($detail_near_page_one !== null) :
                        $detail_near_query = $detail_near_page_one['queries'][0] ?? null;
                        ?>
                        <div class="icap-seo-panel">
                            <h4><?php esc_html_e('Close to Google\'s first page', 'icap-seo'); ?></h4>
                            <p><?php
                            echo esc_html(is_array($detail_near_query)
                                ? sprintf(
                                    /* translators: 1: average position, 2: a search */
                                    __('Google shows this page at about #%1$s for "%2$s". A title, description or section aimed at that search could move it onto page one.', 'icap-seo'),
                                    number_format_i18n((float) $detail_near_page_one['position'], 1),
                                    (string) $detail_near_query['query']
                                )
                                : __('Google shows this page just past its first page for some searches.', 'icap-seo'));
                            ?></p>
                            <a class="button" href="<?php echo esc_url(add_query_arg(['page' => 'icap-seo', 'tab' => 'seo-performance', 'near_page_one_post' => (string) $local_post_id], admin_url('admin.php')) . '#icap-seo-near-page-one'); ?>"><?php esc_html_e('Improve it on SEO Performance', 'icap-seo'); ?></a>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($detail_category_scores)) : ?>
                        <div class="icap-seo-panel">
                        <h4><?php esc_html_e('Scores by category', 'icap-seo'); ?></h4>
                        <ul>
                            <?php foreach ($detail_category_scores as $category_name => $category_score) : ?>
                                <li>
                                    <strong><?php echo esc_html(ucwords(str_replace('_', ' ', sanitize_text_field((string) $category_name)))); ?>:</strong>
                                    <?php echo esc_html(sprintf('%d/100', (int) $category_score)); ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        </div>
                    <?php endif; ?>
                    <?php
                    $seo_recommendation_catalog = isset($seo_recommendation_catalog) && is_array($seo_recommendation_catalog) ? $seo_recommendation_catalog : [];
                    $catalog_label_by_code = [];
                    foreach ($seo_recommendation_catalog as $catalog_label_lookup_item) {
                        if (!is_array($catalog_label_lookup_item) || !isset($catalog_label_lookup_item['issue_code'])) {
                            continue;
                        }
                        $catalog_label_by_code[sanitize_key((string) $catalog_label_lookup_item['issue_code'])] =
                            isset($catalog_label_lookup_item['label']) ? (string) $catalog_label_lookup_item['label'] : '';
                    }
                    // Full issue rows keyed by code (not just presence) so an open row's Details/Fix
                    // column can show the same description/fix/Apply button that used to live in the
                    // separate "Open recommendations" list below this table.
                    $catalog_issue_rows_by_code = [];
                    foreach ($detail_issues as $catalog_issue_row) {
                        if (is_array($catalog_issue_row) && isset($catalog_issue_row['issue_code'])) {
                            $catalog_issue_rows_by_code[sanitize_key((string) $catalog_issue_row['issue_code'])] = $catalog_issue_row;
                        }
                    }
                    $catalog_is_premium_scan = $latest_scores_scan_tier === 'premium' && empty($content_detail_is_local);
                    $catalog_status_colors = [
                        'good' => ['bg' => '#eafaf0', 'fg' => '#1e7f4f', 'label' => __('Passing', 'icap-seo')],
                        'warn' => ['bg' => '#fdf0e0', 'fg' => '#9a5b0a', 'label' => __('Needs attention', 'icap-seo')],
                        'applied' => ['bg' => '#eef3fc', 'fg' => '#2455c7', 'label' => __('Applied', 'icap-seo')],
                        'premium_service' => ['bg' => '#f1f1f1', 'fg' => '#6b7481', 'label' => __('Premium service check', 'icap-seo')],
                        'not_scanned' => ['bg' => '#f1f1f1', 'fg' => '#6b7481', 'label' => __('Couldn\'t check', 'icap-seo')],
                        'not_evaluated' => ['bg' => '#f1f1f1', 'fg' => '#6b7481', 'label' => __('Not evaluated', 'icap-seo')],
                    ];
                    ?>
                    <?php if (empty($seo_recommendation_catalog)) : ?>
                        <p><?php esc_html_e('Recommendation catalog is unavailable right now.', 'icap-seo'); ?></p>
                    <?php else : ?>
                        <?php
                        $catalog_fix_count = 0;
                        foreach ($seo_recommendation_catalog as $catalog_count_item) {
                            $catalog_count_code = isset($catalog_count_item['issue_code']) ? sanitize_key((string) $catalog_count_item['issue_code']) : '';
                            if (isset($catalog_issue_rows_by_code[$catalog_count_code]) && !in_array($catalog_count_code, $locally_applied_issue_codes, true)) {
                                $catalog_fix_count++;
                            }
                        }
                        ?>
                        <?php foreach (['fix', 'other'] as $catalog_section) : ?>
                        <?php if ($catalog_section === 'fix') : ?>
                            <h3 class="icap-seo-fix-heading">
                                <?php
                                if ($catalog_fix_count === 0) {
                                    esc_html_e('Nothing to fix on this page', 'icap-seo');
                                } else {
                                    echo esc_html(sprintf(
                                        /* translators: %d: number of things to fix on this page */
                                        _n('%d thing to fix', '%d things to fix', $catalog_fix_count, 'icap-seo'),
                                        $catalog_fix_count
                                    ));
                                }
                                ?>
                            </h3>
                            <?php if ($catalog_fix_count === 0) { continue; } ?>
                        <?php else : ?>
                            <details class="icap-seo-all-checks">
                            <summary><?php esc_html_e('All other checks', 'icap-seo'); ?></summary>
                        <?php endif; ?>
                        <div style="overflow-x:auto;">
                            <table class="widefat striped">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Check', 'icap-seo'); ?></th>
                                        <?php if ($catalog_section === 'other') : ?>
                                            <th><?php esc_html_e('Plan', 'icap-seo'); ?></th>
                                            <th><?php esc_html_e('Status', 'icap-seo'); ?></th>
                                        <?php endif; ?>
                                        <th><?php echo $catalog_section === 'fix' ? esc_html__('How to fix it', 'icap-seo') : esc_html__('Details', 'icap-seo'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($seo_recommendation_catalog as $catalog_item) : ?>
                                        <?php
                                        $catalog_code = isset($catalog_item['issue_code']) ? sanitize_key((string) $catalog_item['issue_code']) : '';
                                        $catalog_label = isset($catalog_item['label']) ? (string) $catalog_item['label'] : $catalog_code;
                                        $catalog_premium = !empty($catalog_item['premium']);

                                        $catalog_is_applied = in_array($catalog_code, $locally_applied_issue_codes, true);
                                        $catalog_open_issue = $catalog_issue_rows_by_code[$catalog_code] ?? null;
                                        $catalog_is_open = $catalog_open_issue !== null;
                                        $catalog_preempted_by = isset($catalog_item['preempted_by']) && is_array($catalog_item['preempted_by']) ? $catalog_item['preempted_by'] : [];
                                        $catalog_blocking_codes = [];
                                        foreach ($catalog_preempted_by as $catalog_preempt_code) {
                                            $catalog_preempt_code = sanitize_key((string) $catalog_preempt_code);
                                            if (isset($catalog_issue_rows_by_code[$catalog_preempt_code])) {
                                                $catalog_blocking_codes[] = $catalog_label_by_code[$catalog_preempt_code] ?? $catalog_preempt_code;
                                            }
                                        }
                                        $catalog_is_preempted = !empty($catalog_blocking_codes);

                                        if ($catalog_is_applied) {
                                            $catalog_status_key = 'applied';
                                        } elseif ($catalog_is_open) {
                                            $catalog_status_key = 'warn';
                                        } elseif ($catalog_premium && !$catalog_is_premium_scan) {
                                            $catalog_status_key = 'premium_service';
                                        } elseif (!$catalog_is_premium_scan && in_array($catalog_code, ICap_SEO_Local_Checks::CHECKED_CODES, true) && !in_array($catalog_code, $local_codes_ran, true)) {
                                            // The page couldn't be fetched for the local check, so "Passing" would be unverified.
                                            $catalog_status_key = 'not_scanned';
                                        } elseif ($catalog_is_preempted) {
                                            // This check is structurally gated behind another (e.g. schema_missing_required_properties
                                            // can't evaluate without a JSON-LD block existing first) - it never ran, so "Passing"
                                            // would be misleading. Resolve the blocking issue first to let this check run.
                                            $catalog_status_key = 'not_evaluated';
                                        } else {
                                            $catalog_status_key = 'good';
                                        }
                                        $catalog_status = $catalog_status_colors[$catalog_status_key];
                                        if (($catalog_section === 'fix') !== ($catalog_status_key === 'warn')) {
                                            continue;
                                        }
                                        ?>
                                        <tr>
                                            <td>
                                                <?php echo esc_html($catalog_label); ?>
                                                <?php if ($catalog_section === 'fix' && $service_is_premium && !empty(array_intersect(icap_seo_ai_actions_for_issues([$catalog_code]), $detail_ai_actions))) : ?>
                                                    <span class="icap-seo-ai-badge" title="<?php esc_attr_e('AI writes this fix', 'icap-seo'); ?>"><?php echo wp_kses(icap_seo_ai_icon('sparkle', 12), $tab_icon_allowed_html); ?><?php esc_html_e('AI', 'icap-seo'); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <?php if ($catalog_section === 'other') : ?>
                                            <td><?php echo $catalog_premium ? esc_html__('Premium', 'icap-seo') : esc_html__('Free', 'icap-seo'); ?></td>
                                            <td>
                                                <span style="display:inline-block; padding:2px 9px; border-radius:999px; font-size:11px; font-weight:600; white-space:nowrap; background:<?php echo esc_attr($catalog_status['bg']); ?>; color:<?php echo esc_attr($catalog_status['fg']); ?>;">
                                                    <?php echo esc_html($catalog_status['label']); ?>
                                                </span>
                                            </td>
                                            <?php endif; ?>
                                            <td style="min-width:260px;">
                                                <?php if ($catalog_status_key === 'warn' && $catalog_open_issue !== null) : ?>
                                                    <?php
                                                    $issue_description = isset($catalog_open_issue['description']) ? sanitize_text_field((string) $catalog_open_issue['description']) : '';
                                                    $issue_recommended_fix = isset($catalog_open_issue['recommended_fix']) ? sanitize_text_field((string) $catalog_open_issue['recommended_fix']) : '';
                                                    $is_content_depth_code = in_array($catalog_code, ['thin_content', 'no_visible_content', 'insufficient_content_depth', 'content_depth_improvement'], true);
                                                    $is_readability_code = in_array($catalog_code, ['readability_score_low'], true);
                                                    $catalog_apply_type = isset($catalog_item['apply_type']) ? sanitize_key((string) $catalog_item['apply_type']) : '';
                                                    // These evaluate/fix content that lives in post_content - meaningless on a
                                                    // page assigned as the site's Posts page, since WordPress never renders
                                                    // that page's own content there (see the notice above this table).
                                                    $is_content_body_code = in_array($catalog_code, [
                                                        'missing_h1',
                                                        'limited_heading_structure',
                                                        'limited_paragraph_structure',
                                                        'images_missing_alt',
                                                        'images_missing_dimensions',
                                                        'images_not_lazy_loaded',
                                                        'low_internal_linking',
                                                        'no_links_detected',
                                                        'broken_internal_link_detected',
                                                        'broken_external_link_detected',
                                                        'no_external_references',
                                                        'thin_content',
                                                        'no_visible_content',
                                                        'insufficient_content_depth',
                                                        'content_depth_improvement',
                                                        'readability_score_low',
                                                    ], true);
                                                    ?>
                                                    <div><?php echo esc_html($issue_description !== '' ? $issue_description : __('No issue description provided.', 'icap-seo')); ?></div>
                                                    <?php if ($issue_recommended_fix !== '') : ?>
                                                        <div><em><?php echo esc_html($issue_recommended_fix); ?></em></div>
                                                    <?php endif; ?>
                                                    <?php if (!empty($content_detail_is_posts_page) && $is_content_body_code) : ?>
                                                        <div style="margin-top:6px;"><em><?php esc_html_e('This page\'s content isn\'t displayed here (see the notice above) — applying this fix would have no visible effect.', 'icap-seo'); ?></em></div>
                                                    <?php elseif ($is_content_depth_code) : ?>
                                                        <div style="margin-top:6px;"><em><?php echo $service_is_premium ? esc_html__('Use Content depth expansion on the AI Improvements tab. You review the draft before anything is published.', 'icap-seo') : esc_html__('Add more useful content to this page in the editor. Premium\'s AI Improvements can draft it for you.', 'icap-seo'); ?></em></div>
                                                    <?php elseif ($is_readability_code && $readability_ai_done) : ?>
                                                        <div style="margin-top:6px;"><em><?php esc_html_e('Sentences already pass after the AI rewrite. What\'s left is long words and names, which can stay. Edit by hand if you want a higher score.', 'icap-seo'); ?></em></div>
                                                    <?php elseif ($is_readability_code) : ?>
                                                        <div style="margin-top:6px;"><em><?php echo $service_is_premium ? esc_html__('Use the Readability rewrite on the AI Improvements tab. You review the draft before anything is published.', 'icap-seo') : esc_html__('Edit this page using shorter sentences and simpler words. Premium\'s AI Improvements can rewrite it for you.', 'icap-seo'); ?></em></div>
                                                    <?php elseif ($catalog_apply_type === 'auto') : ?>
                                                        <div style="margin-top:6px;">
                                                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form" data-progress-label="<?php esc_attr_e('Applying fixes…', 'icap-seo'); ?>">
                                                                <input type="hidden" name="action" value="icap_seo_apply_remediation">
                                                                <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                                                <input type="hidden" name="approved_issue_codes[]" value="<?php echo esc_attr($catalog_code); ?>">
                                                                <input type="hidden" name="return_to" value="<?php echo esc_attr('icap-seo-applied-' . $catalog_code); ?>">
                                                                <?php wp_nonce_field('icap_seo_apply_remediation'); ?>
                                                                <button type="submit" class="button button-secondary"><?php esc_html_e('Fix this', 'icap-seo'); ?></button>
                                                            </form>
                                                        </div>
                                                    <?php else : ?>
                                                        <div style="margin-top:6px;"><em><?php esc_html_e('Make this change in the editor, then open this page again to check it.', 'icap-seo'); ?></em></div>
                                                    <?php endif; ?>
                                                <?php elseif ($catalog_status_key === 'not_evaluated') : ?>
                                                    <?php
                                                    echo esc_html(sprintf(
                                                        /* translators: %s: comma-separated list of blocking check names */
                                                        __('Blocked by: %s — fix that first.', 'icap-seo'),
                                                        implode(', ', $catalog_blocking_codes)
                                                    ));
                                                    ?>
                                                <?php elseif ($catalog_status_key === 'applied') : ?>
                                                    <?php esc_html_e('Applied on your site. Reload this page to check it again.', 'icap-seo'); ?>
                                                <?php elseif ($catalog_status_key === 'premium_service') : ?>
                                                    <?php if (in_array($catalog_code, ['broken_internal_link_detected', 'broken_external_link_detected'], true)) : ?>
                                                        <?php esc_html_e('Premium checks this across your pages from outside your site. Use Check links below for this page, free.', 'icap-seo'); ?>
                                                    <?php else : ?>
                                                        <?php esc_html_e('This check runs in the iCap SEO Premium scan service.', 'icap-seo'); ?>
                                                    <?php endif; ?>
                                                <?php elseif ($catalog_status_key === 'not_scanned') : ?>
                                                    <?php esc_html_e('This site couldn\'t read its own page. Check that the page is public and that your server or firewall allows the site to request itself, then reload.', 'icap-seo'); ?>
                                                <?php else : ?>
                                                    <span aria-hidden="true">&mdash;</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($catalog_section === 'other') : ?>
                            </details>
                        <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <?php $link_check_post_id = $this->extract_post_id_from_content_key($selected_content_key); ?>
                    <?php if ($link_check_post_id > 0) : ?>
                        <div class="icap-seo-link-check" data-post-id="<?php echo esc_attr((string) $link_check_post_id); ?>">
                            <h3><?php esc_html_e('Check this page\'s links', 'icap-seo'); ?></h3>
                            <p class="description">
                                <?php
                                printf(
                                    /* translators: %d: maximum number of links checked at once */
                                    esc_html__('Your site requests up to %d links from this page and lists any that are broken. The sites it links to see a normal request from your server. Nothing else is sent.', 'icap-seo'),
                                    (int) ICap_SEO_Local_Checks::MAX_LINKS_PER_CHECK
                                );
                                ?>
                            </p>
                            <p>
                                <button type="button" class="button icap-seo-link-check-start"
                                    data-checking="<?php esc_attr_e('Checking links…', 'icap-seo'); ?>"
                                    <?php /* translators: 1: links checked, 2: links on the page */ ?>
                                    data-summary="<?php esc_attr_e('Checked %1$d of %2$d links.', 'icap-seo'); ?>"
                                    <?php /* translators: %d: number of broken links */ ?>
                                    data-broken="<?php esc_attr_e('%d broken:', 'icap-seo'); ?>"
                                    data-clean="<?php esc_attr_e('None are broken.', 'icap-seo'); ?>"
                                    data-not-found="<?php esc_attr_e('page not found', 'icap-seo'); ?>"
                                    data-server-error="<?php esc_attr_e('that site had an error', 'icap-seo'); ?>"
                                    <?php /* translators: %d: number of links that could not be checked */ ?>
                                    data-unchecked="<?php esc_attr_e('%d couldn\'t be checked, so they may be fine:', 'icap-seo'); ?>"
                                    data-reason-refused="<?php esc_attr_e('that site refused an automated check', 'icap-seo'); ?>"
                                    data-reason-certificate="<?php esc_attr_e('your server couldn\'t verify that site\'s security certificate', 'icap-seo'); ?>"
                                    data-reason-timeout="<?php esc_attr_e('that site took too long to answer', 'icap-seo'); ?>"
                                    data-reason-dns="<?php esc_attr_e('your server couldn\'t look up that address', 'icap-seo'); ?>"
                                    data-reason-connection="<?php esc_attr_e('your server couldn\'t connect to that site', 'icap-seo'); ?>"
                                    data-reason-not-allowed="<?php esc_attr_e('WordPress doesn\'t request this kind of address', 'icap-seo'); ?>"
                                    data-no-response="<?php esc_attr_e('no response', 'icap-seo'); ?>"
                                    data-error="<?php esc_attr_e('The link check stopped because of a connection problem. Click to try again.', 'icap-seo'); ?>"><?php esc_html_e('Check links', 'icap-seo'); ?></button>
                                <span class="icap-seo-link-check-status" role="status"></span>
                            </p>
                            <ul class="icap-seo-link-check-results"></ul>
                            <p class="icap-seo-link-check-unchecked-summary" hidden></p>
                            <ul class="icap-seo-link-check-unchecked"></ul>
                            <p class="icap-seo-link-check-fix" hidden>
                                <?php esc_html_e('To fix a broken link, update or remove it in the page editor. If the address moved within your own site, add a redirect.', 'icap-seo'); ?>
                                <?php $link_check_edit_url = get_edit_post_link($link_check_post_id, ''); ?>
                                <?php if (is_string($link_check_edit_url) && $link_check_edit_url !== '') : ?>
                                    <a href="<?php echo esc_url($link_check_edit_url); ?>"><?php esc_html_e('Edit this page', 'icap-seo'); ?></a>
                                    &middot;
                                <?php endif; ?>
                                <a href="<?php echo esc_url(add_query_arg(['page' => 'icap-seo', 'tab' => 'redirects'], admin_url('admin.php'))); ?>"><?php esc_html_e('Add a redirect', 'icap-seo'); ?></a>
                            </p>
                        </div>
                    <?php endif; ?>
                    <?php endif; // content_detail_tab === 'recommendations' ?>
                    <?php if ($content_detail_tab === 'ai-drafts') : ?>
                    <?php
                    $fixes_tab_url = add_query_arg('detail_tab', 'recommendations', $ai_drafts_tab_url);
                    ?>
                    <div class="icap-seo-ai-intro">
                        <span class="icap-seo-ai-banner-art" aria-hidden="true"><?php echo wp_kses(icap_seo_ai_icon('sparkle', 32), $tab_icon_allowed_html); ?></span>
                        <div>
                            <h3><?php esc_html_e('What AI can do for this page', 'icap-seo'); ?></h3>
                            <p>
                                <?php
                                if (!empty($detail_ai_actions)) {
                                    echo esc_html(sprintf(
                                        /* translators: %d: number of AI actions suggested for this page */
                                        _n('%d improvement is suggested for this page from its scan.', '%d improvements are suggested for this page from its scan.', count($detail_ai_actions), 'icap-seo'),
                                        count($detail_ai_actions)
                                    )) . ' ';
                                }
                                esc_html_e('Spelling & grammar works on any page. Nothing on the page changes until you apply it.', 'icap-seo');
                                ?>
                            </p>
                        </div>
                    </div>
                    <div class="icap-seo-ai-grid">
                        <?php foreach ($ai_action_catalog as $ai_generator => $ai_action) : ?>
                            <?php
                            $ai_action_suggested = in_array($ai_generator, $detail_ai_actions, true);
                            $ai_action_ready = $ai_action_suggested || $ai_generator === 'spelling_grammar';
                            if (!$service_is_premium) {
                                $ai_action_state = $ai_action_suggested ? __('Suggested for this page', 'icap-seo') : __('Premium', 'icap-seo');
                                $ai_action_href = '';
                            } elseif ($ai_generator === 'readability_rewrite' && $readability_ai_done) {
                                $ai_action_state = __('Done, sentences pass', 'icap-seo');
                                $ai_action_href = '#icap-seo-ai-readability_rewrite';
                            } elseif (!$ai_action_ready) {
                                $ai_action_state = __('Nothing to fix on this page', 'icap-seo');
                                $ai_action_href = '';
                            } elseif ($ai_action['tab'] === 'recommendations') {
                                $ai_action_state = __('Ready on the Fixes tab', 'icap-seo');
                                $ai_action_href = $fixes_tab_url;
                            } else {
                                $ai_action_state = $ai_action_suggested ? __('Ready below', 'icap-seo') : __('Available below for any page', 'icap-seo');
                                $ai_action_href = '#icap-seo-ai-' . $ai_generator;
                            }
                            ?>
                            <?php // Highlight only the actions the scan suggested, so the highlighted cards match the tab's count. ?>
                            <div class="icap-seo-ai-card<?php echo $ai_action_suggested ? ' is-ready' : ''; ?>">
                                <span class="icap-seo-ai-card-icon" aria-hidden="true"><?php echo wp_kses(icap_seo_ai_icon($ai_action['icon'], 20), $tab_icon_allowed_html); ?></span>
                                <strong class="icap-seo-ai-card-title"><?php echo esc_html($ai_action['label']); ?></strong>
                                <span class="icap-seo-ai-card-benefit"><?php echo esc_html($ai_action['benefit']); ?></span>
                                <span class="icap-seo-ai-card-cost"><?php echo esc_html(icap_seo_ai_credit_cost_text($ai_credit_pricing, $ai_generator, (int) $ai_action['credits'])); ?></span>
                                <?php if ($ai_action_href !== '') : ?>
                                    <a class="icap-seo-ai-card-state" href="<?php echo esc_url($ai_action_href); ?>"><?php echo esc_html($ai_action_state); ?> &rarr;</a>
                                <?php else : ?>
                                    <span class="icap-seo-ai-card-state"><?php echo esc_html($ai_action_state); ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (!empty($ai_credit_pricing['metered'])) : ?>
                        <p class="description icap-seo-ai-action-costs"><?php esc_html_e('You are charged for the AI work each action actually takes, and a failed draft costs nothing.', 'icap-seo'); ?></p>
                    <?php endif; ?>
                    <?php if (!$service_is_premium) : ?>
                        <div class="icap-seo-ai-example">
                            <h4><?php esc_html_e('Example: a title rewritten by AI', 'icap-seo'); ?></h4>
                            <div class="icap-seo-ai-example-row">
                                <div class="icap-seo-ai-example-before">
                                    <span><?php esc_html_e('Before', 'icap-seo'); ?></span>
                                    <p><?php esc_html_e('Home', 'icap-seo'); ?></p>
                                </div>
                                <span class="icap-seo-ai-example-arrow" aria-hidden="true">&rarr;</span>
                                <div class="icap-seo-ai-example-after">
                                    <span><?php echo wp_kses(icap_seo_ai_icon('sparkle', 12), $tab_icon_allowed_html); ?><?php esc_html_e('After', 'icap-seo'); ?></span>
                                    <p><?php esc_html_e('Handmade Leather Dog Collars, Made to Order | Your Shop', 'icap-seo'); ?></p>
                                </div>
                            </div>
                        </div>
                        <?php icap_seo_render_premium_panel(__('Premium writes these improvements with AI, with 25 AI credits a year on the annual plan.', 'icap-seo'), $service_is_registered); ?>
                    <?php else : ?>
                    <?php
                    $content_depth_open_issue_codes = array_values(array_intersect(
                        array_map(
                            static fn($issue_row): string => is_array($issue_row) && isset($issue_row['issue_code']) ? sanitize_key((string) $issue_row['issue_code']) : '',
                            $open_detail_issues
                        ),
                        ['thin_content', 'no_visible_content', 'insufficient_content_depth', 'content_depth_improvement']
                    ));
                    $content_depth_draft = isset($content_depth_draft) && is_array($content_depth_draft) ? $content_depth_draft : ['html' => '', 'word_count' => 0];
                    $content_depth_draft_html = isset($content_depth_draft['html']) && is_string($content_depth_draft['html']) ? $content_depth_draft['html'] : '';
                    $content_depth_draft_word_count = isset($content_depth_draft['word_count']) ? (int) $content_depth_draft['word_count'] : 0;
                    ?>
                    <?php
                    // Google not indexing a page is usually about thin content, so the
                    // indexing panel's "Expand the content" step lands here even when the
                    // scan didn't flag content depth.
                    $content_depth_for_indexing = isset($detail_indexing) && in_array('content_depth', $detail_indexing['fixes'], true);
                    ?>
                    <?php if (!empty($content_depth_open_issue_codes) || $content_depth_draft_html !== '' || $content_depth_for_indexing) : ?>
                        <div class="icap-seo-panel" id="icap-seo-ai-content_depth">
                        <h4><?php esc_html_e('Content depth expansion', 'icap-seo'); ?></h4>
                        <p class="description"><?php esc_html_e('Generates draft paragraphs to review before anything is saved. Nothing publishes to this page until you explicitly accept the draft.', 'icap-seo'); ?></p>
                        <?php if ($content_depth_draft_html !== '') : ?>
                            <div class="icap-seo-content-depth-draft" style="border:1px solid #ccd0d4; padding:12px; margin:8px 0; background:#fff;">
                                <p class="description"><?php
                                echo esc_html(sprintf(
                                    /* translators: %d: number of words in the draft */
                                    __('Draft preview (%d words). Review and edit for accuracy and brand voice before publishing — this is a starting point, not finished copy.', 'icap-seo'),
                                    $content_depth_draft_word_count
                                ));
                                ?></p>
                                <div><?php echo wp_kses_post($content_depth_draft_html); ?></div>
                            </div>
                        <?php endif; ?>
                        <?php if ($content_depth_draft_html === '') : ?>
                            <div class="icap-seo-actions">
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form" data-progress-label="<?php esc_attr_e('Writing expanded content…', 'icap-seo'); ?>">
                                    <input type="hidden" name="action" value="icap_seo_preview_content_depth">
                                    <input type="hidden" name="return_to" value="icap-seo-ai-content_depth">
                                    <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                    <input type="hidden" name="detail_tab" value="ai-drafts">
                                    <?php wp_nonce_field('icap_seo_preview_content_depth'); ?>
                                    <button type="submit" class="button button-primary"><?php esc_html_e('Preview expanded content', 'icap-seo'); ?></button>
                                </form>
                            </div>
                        <?php else : ?>
                            <div class="icap-seo-actions">
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="icap_seo_publish_content_depth">
                                    <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                    <?php wp_nonce_field('icap_seo_publish_content_depth'); ?>
                                    <button type="submit" class="button button-primary"><?php esc_html_e('Accept & publish', 'icap-seo'); ?></button>
                                </form>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="icap_seo_discard_content_depth">
                                    <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                    <?php wp_nonce_field('icap_seo_discard_content_depth'); ?>
                                    <button type="submit" class="button"><?php esc_html_e('Discard', 'icap-seo'); ?></button>
                                </form>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form" data-progress-label="<?php esc_attr_e('Writing expanded content…', 'icap-seo'); ?>">
                                    <input type="hidden" name="action" value="icap_seo_preview_content_depth">
                                    <input type="hidden" name="return_to" value="icap-seo-ai-content_depth">
                                    <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                    <input type="hidden" name="detail_tab" value="ai-drafts">
                                    <?php wp_nonce_field('icap_seo_preview_content_depth'); ?>
                                    <button type="submit" class="button"><?php esc_html_e('Regenerate draft', 'icap-seo'); ?></button>
                                </form>
                            </div>
                        <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php
                    $readability_open = in_array('readability_score_low', array_map(
                        static fn($issue_row): string => is_array($issue_row) && isset($issue_row['issue_code']) ? sanitize_key((string) $issue_row['issue_code']) : '',
                        $open_detail_issues
                    ), true);
                    $readability_draft_paragraphs = isset($readability_draft_paragraphs) && is_array($readability_draft_paragraphs) ? $readability_draft_paragraphs : [];
                    ?>
                    <?php if ($readability_open || !empty($readability_draft_paragraphs)) : ?>
                        <div class="icap-seo-panel" id="icap-seo-ai-readability_rewrite">
                        <h4><?php esc_html_e('Readability rewrite', 'icap-seo'); ?></h4>
                        <p class="description"><?php esc_html_e('Generates simplified paragraph drafts to review before anything is saved. Nothing publishes to this page until you explicitly accept the draft.', 'icap-seo'); ?></p>
                        <?php
                        // A page can pass the sentence checks and still score low on reading
                        // ease, which also weighs word length. Say so, so a repeat rewrite
                        // isn't a mystery, and note that names can't be shortened.
                        ?>
                        <?php if ($readability_ai_done) : ?>
                            <div class="notice notice-info inline">
                                <p>
                                    <?php
                                    echo esc_html(sprintf(
                                        /* translators: %d: number of times this page has been rewritten for readability */
                                        _n(
                                            'Done: this page has been rewritten for readability %d time, and its sentences now pass. The reading-ease score that\'s left comes from long words and names (such as product and company names), which a rewrite keeps as written, so it isn\'t suggested again. You can still try another rewrite, or leave it.',
                                            'Done: this page has been rewritten for readability %d times, and its sentences now pass. The reading-ease score that\'s left comes from long words and names (such as product and company names), which a rewrite keeps as written, so it isn\'t suggested again. You can still try another rewrite, or leave it.',
                                            $readability_rewrite_count,
                                            'icap-seo'
                                        ),
                                        $readability_rewrite_count
                                    ));
                                    ?>
                                </p>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($readability_draft_paragraphs)) : ?>
                            <div class="icap-seo-readability-draft" style="border:1px solid #ccd0d4; padding:12px; margin:8px 0; background:#fff;">
                                <p class="description">
                                    <?php
                                    echo esc_html(sprintf(
                                        /* translators: %d: number of paragraphs proposed for simplification */
                                        _n(
                                            '%d paragraph proposed for simplification. Review each before publishing — this is a starting point, not finished copy.',
                                            '%d paragraphs proposed for simplification. Review each before publishing — this is a starting point, not finished copy.',
                                            count($readability_draft_paragraphs),
                                            'icap-seo'
                                        ),
                                        count($readability_draft_paragraphs)
                                    ));
                                    ?>
                                </p>
                                <?php foreach ($readability_draft_paragraphs as $paragraph_entry) : ?>
                                    <?php
                                    $original_text = isset($paragraph_entry['original_text']) ? (string) $paragraph_entry['original_text'] : '';
                                    $rewritten_text = isset($paragraph_entry['rewritten_text']) ? (string) $paragraph_entry['rewritten_text'] : '';
                                    ?>
                                    <div style="margin-bottom:12px; padding-bottom:12px; border-bottom:1px solid #eee;">
                                        <p><strong><?php esc_html_e('Before:', 'icap-seo'); ?></strong> <?php echo esc_html($original_text); ?></p>
                                        <p><strong><?php esc_html_e('After:', 'icap-seo'); ?></strong> <?php echo esc_html($rewritten_text); ?></p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if (empty($readability_draft_paragraphs)) : ?>
                            <div class="icap-seo-actions">
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form" data-progress-label="<?php esc_attr_e('Simplifying paragraphs…', 'icap-seo'); ?>">
                                    <input type="hidden" name="action" value="icap_seo_preview_readability_rewrite">
                                    <input type="hidden" name="return_to" value="icap-seo-ai-readability_rewrite">
                                    <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                    <input type="hidden" name="detail_tab" value="ai-drafts">
                                    <?php wp_nonce_field('icap_seo_preview_readability_rewrite'); ?>
                                    <?php if ($readability_ai_done) : ?>
                                        <button type="submit" class="button"><?php esc_html_e('Try another rewrite anyway', 'icap-seo'); ?></button>
                                    <?php else : ?>
                                        <button type="submit" class="button button-primary"><?php esc_html_e('Preview simplified paragraphs', 'icap-seo'); ?></button>
                                    <?php endif; ?>
                                </form>
                            </div>
                        <?php else : ?>
                            <div class="icap-seo-actions">
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="icap_seo_publish_readability_rewrite">
                                    <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                    <?php wp_nonce_field('icap_seo_publish_readability_rewrite'); ?>
                                    <button type="submit" class="button button-primary"><?php esc_html_e('Accept & publish', 'icap-seo'); ?></button>
                                </form>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="icap_seo_discard_readability_rewrite">
                                    <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                    <?php wp_nonce_field('icap_seo_discard_readability_rewrite'); ?>
                                    <button type="submit" class="button"><?php esc_html_e('Discard', 'icap-seo'); ?></button>
                                </form>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form" data-progress-label="<?php esc_attr_e('Simplifying paragraphs…', 'icap-seo'); ?>">
                                    <input type="hidden" name="action" value="icap_seo_preview_readability_rewrite">
                                    <input type="hidden" name="return_to" value="icap-seo-ai-readability_rewrite">
                                    <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                    <input type="hidden" name="detail_tab" value="ai-drafts">
                                    <?php wp_nonce_field('icap_seo_preview_readability_rewrite'); ?>
                                    <button type="submit" class="button"><?php esc_html_e('Regenerate draft', 'icap-seo'); ?></button>
                                </form>
                            </div>
                        <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php
                    $spelling_grammar_draft_paragraphs = isset($spelling_grammar_draft_paragraphs) && is_array($spelling_grammar_draft_paragraphs) ? $spelling_grammar_draft_paragraphs : [];
                    ?>
                    <div class="icap-seo-panel" id="icap-seo-ai-spelling_grammar">
                    <h4><?php esc_html_e('Spelling & grammar', 'icap-seo'); ?></h4>
                    <p class="description"><?php esc_html_e('Not tied to a scan finding - run this any time to check this page\'s prose for spelling and grammar mistakes.', 'icap-seo'); ?> <?php echo esc_html(icap_seo_ai_credit_cost_text($ai_credit_pricing, 'spelling_grammar', 3)); ?> <?php esc_html_e('Generates a draft to review before anything is saved.', 'icap-seo'); ?></p>
                    <?php if (!empty($spelling_grammar_draft_paragraphs)) : ?>
                        <div class="icap-seo-spelling-grammar-draft" style="border:1px solid #ccd0d4; padding:12px; margin:8px 0; background:#fff;">
                            <p class="description">
                                <?php
                                echo esc_html(sprintf(
                                    /* translators: %d: number of paragraphs with proposed spelling/grammar corrections */
                                    _n(
                                        '%d paragraph with a proposed correction. Review before publishing — this is a starting point, not finished copy.',
                                        '%d paragraphs with proposed corrections. Review each before publishing — this is a starting point, not finished copy.',
                                        count($spelling_grammar_draft_paragraphs),
                                        'icap-seo'
                                    ),
                                    count($spelling_grammar_draft_paragraphs)
                                ));
                                ?>
                            </p>
                            <?php foreach ($spelling_grammar_draft_paragraphs as $paragraph_entry) : ?>
                                <?php
                                $original_text = isset($paragraph_entry['original_text']) ? (string) $paragraph_entry['original_text'] : '';
                                $corrected_text = isset($paragraph_entry['corrected_text']) ? (string) $paragraph_entry['corrected_text'] : '';
                                ?>
                                <div style="margin-bottom:12px; padding-bottom:12px; border-bottom:1px solid #eee;">
                                    <p><strong><?php esc_html_e('Before:', 'icap-seo'); ?></strong> <?php echo esc_html($original_text); ?></p>
                                    <p><strong><?php esc_html_e('After:', 'icap-seo'); ?></strong> <?php echo esc_html($corrected_text); ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (empty($spelling_grammar_draft_paragraphs)) : ?>
                        <div class="icap-seo-actions">
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form" data-progress-label="<?php esc_attr_e('Checking spelling and grammar…', 'icap-seo'); ?>">
                                <input type="hidden" name="action" value="icap_seo_preview_spelling_grammar">
                                <input type="hidden" name="return_to" value="icap-seo-ai-spelling_grammar">
                                <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                <input type="hidden" name="detail_tab" value="ai-drafts">
                                <?php wp_nonce_field('icap_seo_preview_spelling_grammar'); ?>
                                <button type="submit" class="button button-primary"><?php esc_html_e('Check spelling & grammar', 'icap-seo'); ?></button>
                            </form>
                        </div>
                    <?php else : ?>
                        <div class="icap-seo-actions">
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <input type="hidden" name="action" value="icap_seo_publish_spelling_grammar">
                                <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                <?php wp_nonce_field('icap_seo_publish_spelling_grammar'); ?>
                                <button type="submit" class="button button-primary"><?php esc_html_e('Accept & publish', 'icap-seo'); ?></button>
                            </form>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <input type="hidden" name="action" value="icap_seo_discard_spelling_grammar">
                                <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                <?php wp_nonce_field('icap_seo_discard_spelling_grammar'); ?>
                                <button type="submit" class="button"><?php esc_html_e('Discard', 'icap-seo'); ?></button>
                            </form>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form" data-progress-label="<?php esc_attr_e('Checking spelling and grammar…', 'icap-seo'); ?>">
                                <input type="hidden" name="action" value="icap_seo_preview_spelling_grammar">
                                <input type="hidden" name="return_to" value="icap-seo-ai-spelling_grammar">
                                <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                <input type="hidden" name="detail_tab" value="ai-drafts">
                                <?php wp_nonce_field('icap_seo_preview_spelling_grammar'); ?>
                                <button type="submit" class="button"><?php esc_html_e('Regenerate draft', 'icap-seo'); ?></button>
                            </form>
                        </div>
                    <?php endif; ?>
                    </div>
                    <?php endif; // service_is_premium ?>
                    <?php endif; // content_detail_tab === 'ai-drafts' ?>
                    <?php if ($content_detail_tab === 'recommendations') : ?>
                    <?php if (!empty($applied_detail_issues)) : ?>
                        <div class="icap-seo-panel" id="icap-seo-applied">
                        <h4><?php esc_html_e('Applied recommendations (local)', 'icap-seo'); ?></h4>
                        <p class="description"><?php esc_html_e('These were applied in WordPress already. Use regenerate if you want a new AI draft.', 'icap-seo'); ?></p>
                        <ol>
                            <?php foreach ($applied_detail_issues as $issue) : ?>
                                <?php
                                $issue_code = isset($issue['issue_code']) ? sanitize_key((string) $issue['issue_code']) : '';
                                $issue_severity = isset($issue['severity']) ? sanitize_text_field((string) $issue['severity']) : 'medium';
                                $issue_description = isset($issue['description']) ? sanitize_text_field((string) $issue['description']) : '';
                                $issue_recommended_fix = isset($issue['recommended_fix']) ? sanitize_text_field((string) $issue['recommended_fix']) : '';
                                $can_regenerate = in_array($issue_code, ['missing_meta_description', 'meta_description_length_out_of_range', 'title_length_out_of_range', 'missing_title_tag', 'missing_h1', 'images_missing_alt', 'images_missing_dimensions', 'images_not_lazy_loaded', 'missing_canonical', 'missing_jsonld_schema', 'limited_heading_structure', 'low_internal_linking', 'no_links_detected', 'limited_paragraph_structure'], true);
                                ?>
                                <li id="<?php echo esc_attr('icap-seo-applied-' . $issue_code); ?>">
                                    <strong><?php echo esc_html(strtoupper($issue_severity)); ?></strong>
                                    <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                                    <em><?php esc_html_e('Applied locally', 'icap-seo'); ?></em>
                                    <div><?php echo esc_html($issue_description !== '' ? $issue_description : __('No issue description provided.', 'icap-seo')); ?></div>
                                    <?php if ($issue_recommended_fix !== '') : ?>
                                        <div><em><?php echo esc_html($issue_recommended_fix); ?></em></div>
                                    <?php endif; ?>
                                    <?php if ($issue_code !== '' && $can_regenerate) : ?>
                                        <div style="margin-top:8px;">
                                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form" data-progress-label="<?php esc_attr_e('Applying fixes…', 'icap-seo'); ?>">
                                                <input type="hidden" name="action" value="icap_seo_apply_remediation">
                                                <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                                                <input type="hidden" name="approved_issue_codes[]" value="<?php echo esc_attr($issue_code); ?>">
                                                <input type="hidden" name="force_regenerate" value="1">
                                                <input type="hidden" name="return_to" value="<?php echo esc_attr('icap-seo-applied-' . $issue_code); ?>">
                                                <?php wp_nonce_field('icap_seo_apply_remediation'); ?>
                                                <button type="submit" class="button"><?php esc_html_e('Regenerate & re-apply', 'icap-seo'); ?></button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                        </div>
                    <?php endif; ?>
                    <div class="icap-seo-panel">
                    <h4><?php esc_html_e('Fix everything at once', 'icap-seo'); ?></h4>
                    <p class="description"><?php esc_html_e('Applies every fix on this page that doesn\'t need your review.', 'icap-seo'); ?></p>
                    <?php if (!empty($content_detail_is_local)) : ?>
                        <?php // The proposed-changes preview comes from the iCap SEO service; on-site detail applies fixes directly. ?>
                    <?php elseif ($remediation_preview_error !== '') : ?>
                        <div class="notice notice-error inline">
                            <p><?php echo esc_html($remediation_preview_error); ?></p>
                        </div>
                    <?php else : ?>
                        <?php
                        $preview_changes = (isset($remediation_preview['proposed_changes']) && is_array($remediation_preview['proposed_changes']))
                            ? $remediation_preview['proposed_changes']
                            : [];
                        $preview_summary = (isset($remediation_preview['summary']) && is_array($remediation_preview['summary']))
                            ? $remediation_preview['summary']
                            : [];
                        ?>
                        <?php if (empty($preview_changes)) : ?>
                            <p><?php esc_html_e('No proposed remediation changes are currently available for this content item.', 'icap-seo'); ?></p>
                        <?php else : ?>
                            <div class="icap-seo-panel">
                            <p class="description">
                                <?php
                                $queued_estimate = isset($preview_summary['proposed_change_count']) ? (int) $preview_summary['proposed_change_count'] : count($preview_changes);
                                echo esc_html(sprintf(
                                    /* translators: %d: number of proposed changes */
                                    __('Proposed changes: %d', 'icap-seo'),
                                    $queued_estimate
                                ));
                                ?>
                            </p>
                            <ul>
                                <?php foreach ($preview_changes as $change_row) : ?>
                                    <?php
                                    $change_issue_code = isset($change_row['issue_code']) ? sanitize_text_field((string) $change_row['issue_code']) : '';
                                    $change_summary = isset($change_row['summary']) ? sanitize_text_field((string) $change_row['summary']) : '';
                                    $change_severity = isset($change_row['severity']) ? sanitize_text_field((string) $change_row['severity']) : 'medium';
                                    $change_effort = isset($change_row['estimated_effort']) ? sanitize_text_field((string) $change_row['estimated_effort']) : '';
                                    $change_review = !empty($change_row['requires_editor_review']);
                                    ?>
                                    <li>
                                        <strong><?php echo esc_html(strtoupper($change_severity)); ?></strong>
                                        <?php if ($change_issue_code !== '') : ?>
                                            <span class="icap-seo-meta-value"><?php echo esc_html($change_issue_code); ?></span>
                                        <?php endif; ?>
                                        <?php if ($change_effort !== '') : ?>
                                            <span>(<?php
                                            echo esc_html(sprintf(
                                                /* translators: %s: effort level (low/medium/high) */
                                                __('effort: %s', 'icap-seo'),
                                                $change_effort
                                            ));
                                            ?>)</span>
                                        <?php endif; ?>
                                        <div><?php echo esc_html($change_summary !== '' ? $change_summary : __('No summary provided.', 'icap-seo')); ?></div>
                                        <?php if ($change_review) : ?>
                                            <div><em><?php esc_html_e('Requires editor review before publish.', 'icap-seo'); ?></em></div>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                    <div class="icap-seo-actions">
                        <?php if (empty($content_detail_is_local)) : ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="icap_seo_preview_remediation">
                            <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                            <?php wp_nonce_field('icap_seo_preview_remediation'); ?>
                            <?php foreach ($open_detail_issues as $issue) : ?>
                                <?php
                                $issue_code = isset($issue['issue_code']) && is_string($issue['issue_code'])
                                    ? sanitize_key($issue['issue_code'])
                                    : '';
                                ?>
                                <?php if ($issue_code !== '') : ?>
                                    <input type="hidden" name="approved_issue_codes[]" value="<?php echo esc_attr($issue_code); ?>">
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <button type="submit" class="button"><?php esc_html_e('Refresh remediation preview', 'icap-seo'); ?></button>
                        </form>
                        <?php endif; ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form" data-progress-label="<?php esc_attr_e('Applying fixes…', 'icap-seo'); ?>">
                            <input type="hidden" name="action" value="icap_seo_apply_remediation">
                            <input type="hidden" name="content_key" value="<?php echo esc_attr($selected_content_key); ?>">
                            <?php wp_nonce_field('icap_seo_apply_remediation'); ?>
                            <?php
                            $apply_all_issue_codes = [];
                            foreach ($open_detail_issues as $issue) {
                                $issue_code = isset($issue['issue_code']) && is_string($issue['issue_code'])
                                    ? sanitize_key($issue['issue_code'])
                                    : '';
                                if (
                                    $issue_code !== ''
                                    && !in_array($issue_code, ['thin_content', 'no_visible_content', 'insufficient_content_depth', 'content_depth_improvement'], true)
                                ) {
                                    $apply_all_issue_codes[] = $issue_code;
                                }
                            }
                            ?>
                            <?php foreach ($apply_all_issue_codes as $issue_code) : ?>
                                <input type="hidden" name="approved_issue_codes[]" value="<?php echo esc_attr($issue_code); ?>">
                            <?php endforeach; ?>
                            <input type="hidden" name="return_to" value="icap-seo-applied">
                            <button type="submit" class="button button-primary" <?php disabled(empty($apply_all_issue_codes)); ?>><?php esc_html_e('Apply all open recommendations', 'icap-seo'); ?></button>
                        </form>
                    </div>
                    </div>
                    <?php endif; // content_detail_tab === 'recommendations' ?>
                    <?php if ($content_detail_tab === 'history') : ?>
                    <div class="icap-seo-panel">
                    <h4><?php esc_html_e('Latest remediation changes', 'icap-seo'); ?></h4>
                    <?php
                    $remediation_audit_entries = isset($remediation_audit_entries) && is_array($remediation_audit_entries)
                        ? $remediation_audit_entries
                        : [];
                    ?>
                    <?php if (empty($remediation_audit_entries)) : ?>
                        <p><?php esc_html_e('No local remediation change entries are recorded for this content yet.', 'icap-seo'); ?></p>
                    <?php else : ?>
                        <ul>
                            <?php foreach (array_slice($remediation_audit_entries, 0, 8) as $audit_entry) : ?>
                                <?php
                                $audit_timestamp = isset($audit_entry['timestamp']) ? sanitize_text_field((string) $audit_entry['timestamp']) : '';
                                $audit_issue_codes = isset($audit_entry['issue_codes']) && is_array($audit_entry['issue_codes'])
                                    ? array_map(static fn($value): string => sanitize_key((string) $value), $audit_entry['issue_codes'])
                                    : [];
                                $audit_title_changed = !empty($audit_entry['title_changed']);
                                $audit_excerpt_changed = !empty($audit_entry['excerpt_changed']);
                                $audit_title_before = isset($audit_entry['title_before']) ? sanitize_text_field((string) $audit_entry['title_before']) : '';
                                $audit_title_after = isset($audit_entry['title_after']) ? sanitize_text_field((string) $audit_entry['title_after']) : '';
                                $audit_excerpt_before = isset($audit_entry['excerpt_before']) ? sanitize_text_field((string) $audit_entry['excerpt_before']) : '';
                                $audit_excerpt_after = isset($audit_entry['excerpt_after']) ? sanitize_text_field((string) $audit_entry['excerpt_after']) : '';
                                $audit_h1_changed = !empty($audit_entry['h1_changed']);
                                $audit_h1_before = isset($audit_entry['h1_before']) ? sanitize_text_field((string) $audit_entry['h1_before']) : '';
                                $audit_h1_after = isset($audit_entry['h1_after']) ? sanitize_text_field((string) $audit_entry['h1_after']) : '';
                                $audit_images_alt_changed = !empty($audit_entry['images_alt_changed']);
                                $audit_images_alt_updated_count = isset($audit_entry['images_alt_updated_count']) ? (int) $audit_entry['images_alt_updated_count'] : 0;
                                $audit_images_alt_before = isset($audit_entry['images_alt_before']) ? (int) $audit_entry['images_alt_before'] : 0;
                                $audit_images_dimensions_changed = !empty($audit_entry['images_dimensions_changed']);
                                $audit_images_dimensions_updated_count = isset($audit_entry['images_dimensions_updated_count']) ? (int) $audit_entry['images_dimensions_updated_count'] : 0;
                                $audit_images_dimensions_before = isset($audit_entry['images_dimensions_before']) ? (int) $audit_entry['images_dimensions_before'] : 0;
                                $audit_images_lazy_changed = !empty($audit_entry['images_lazy_changed']);
                                $audit_images_lazy_updated_count = isset($audit_entry['images_lazy_updated_count']) ? (int) $audit_entry['images_lazy_updated_count'] : 0;
                                $audit_images_lazy_before = isset($audit_entry['images_lazy_before']) ? (int) $audit_entry['images_lazy_before'] : 0;
                                $audit_canonical_changed = !empty($audit_entry['canonical_changed']);
                                $audit_canonical_after = isset($audit_entry['canonical_after']) ? esc_url_raw((string) $audit_entry['canonical_after']) : '';
                                $audit_jsonld_schema_changed = !empty($audit_entry['jsonld_schema_changed']);
                                $audit_jsonld_schema_after = isset($audit_entry['jsonld_schema_after']) ? sanitize_text_field((string) $audit_entry['jsonld_schema_after']) : '';
                                $audit_heading_structure_changed = !empty($audit_entry['heading_structure_changed']);
                                $audit_headings_added_count = isset($audit_entry['headings_added_count']) ? (int) $audit_entry['headings_added_count'] : 0;
                                $audit_content_depth_changed = !empty($audit_entry['content_depth_changed']);
                                $audit_content_depth_words_added = isset($audit_entry['content_depth_words_added']) ? (int) $audit_entry['content_depth_words_added'] : 0;
                                $audit_internal_linking_changed = !empty($audit_entry['internal_linking_changed']);
                                $audit_internal_links_added_count = isset($audit_entry['internal_links_added_count']) ? (int) $audit_entry['internal_links_added_count'] : 0;
                                $audit_paragraph_structure_changed = !empty($audit_entry['paragraph_structure_changed']);
                                $audit_paragraphs_added_count = isset($audit_entry['paragraphs_added_count']) ? (int) $audit_entry['paragraphs_added_count'] : 0;
                                ?>
                                <li>
                                    <strong><?php echo esc_html($audit_timestamp !== '' ? $audit_timestamp : __('Unknown time', 'icap-seo')); ?></strong>
                                    <?php if (!empty($audit_issue_codes)) : ?>
                                        <div><span class="icap-seo-meta-value"><?php echo esc_html(implode(', ', $audit_issue_codes)); ?></span></div>
                                    <?php endif; ?>
                                    <?php if ($audit_title_changed) : ?>
                                        <div><?php
                                        echo esc_html(sprintf(
                                            /* translators: %1$s: previous title, %2$s: new title */
                                            __('Title: "%1$s" → "%2$s"', 'icap-seo'),
                                            $audit_title_before,
                                            $audit_title_after
                                        ));
                                        ?></div>
                                    <?php endif; ?>
                                    <?php if ($audit_excerpt_changed) : ?>
                                        <div><?php
                                        echo esc_html(sprintf(
                                            /* translators: %1$s: previous excerpt/meta description, %2$s: new excerpt/meta description */
                                            __('Meta description/excerpt: "%1$s" → "%2$s"', 'icap-seo'),
                                            $audit_excerpt_before,
                                            $audit_excerpt_after
                                        ));
                                        ?></div>
                                    <?php endif; ?>
                                    <?php if ($audit_h1_changed) : ?>
                                        <div><?php
                                        echo esc_html(sprintf(
                                            /* translators: %1$s: previous H1 text, %2$s: new H1 text */
                                            __('H1: "%1$s" → "%2$s"', 'icap-seo'),
                                            $audit_h1_before,
                                            $audit_h1_after
                                        ));
                                        ?></div>
                                    <?php endif; ?>
                                    <?php if ($audit_images_alt_changed) : ?>
                                        <div><?php
                                        echo esc_html(sprintf(
                                            /* translators: %1$d: number of images updated, %2$d: number of images that were missing alt text */
                                            __('Image alt text: %1$d of %2$d missing image(s) updated', 'icap-seo'),
                                            $audit_images_alt_updated_count,
                                            $audit_images_alt_before
                                        ));
                                        ?></div>
                                    <?php endif; ?>
                                    <?php if ($audit_images_dimensions_changed) : ?>
                                        <div><?php
                                        echo esc_html(sprintf(
                                            /* translators: %1$d: number of images updated, %2$d: number of images that were missing dimensions */
                                            __('Image dimensions: %1$d of %2$d missing image(s) updated', 'icap-seo'),
                                            $audit_images_dimensions_updated_count,
                                            $audit_images_dimensions_before
                                        ));
                                        ?></div>
                                    <?php endif; ?>
                                    <?php if ($audit_images_lazy_changed) : ?>
                                        <div><?php
                                        echo esc_html(sprintf(
                                            /* translators: %1$d: number of images updated, %2$d: number of eligible images */
                                            __('Lazy loading: %1$d of %2$d eligible image(s) updated', 'icap-seo'),
                                            $audit_images_lazy_updated_count,
                                            $audit_images_lazy_before
                                        ));
                                        ?></div>
                                    <?php endif; ?>
                                    <?php if ($audit_canonical_changed) : ?>
                                        <div><?php
                                        echo esc_html(sprintf(
                                            /* translators: %s: the new canonical URL */
                                            __('Canonical URL set: "%s"', 'icap-seo'),
                                            $audit_canonical_after
                                        ));
                                        ?></div>
                                    <?php endif; ?>
                                    <?php if ($audit_jsonld_schema_changed) : ?>
                                        <div><?php
                                        echo esc_html(sprintf(
                                            /* translators: %s: the JSON-LD schema type added */
                                            __('JSON-LD schema added: %s', 'icap-seo'),
                                            $audit_jsonld_schema_after
                                        ));
                                        ?></div>
                                    <?php endif; ?>
                                    <?php if ($audit_heading_structure_changed) : ?>
                                        <div><?php
                                        echo esc_html(sprintf(
                                            /* translators: %d: number of headings added */
                                            __('%d heading(s) added', 'icap-seo'),
                                            $audit_headings_added_count
                                        ));
                                        ?></div>
                                    <?php endif; ?>
                                    <?php if ($audit_content_depth_changed) : ?>
                                        <div><?php
                                        echo esc_html(sprintf(
                                            /* translators: %d: number of words added */
                                            __('Content depth draft published (+%d words)', 'icap-seo'),
                                            $audit_content_depth_words_added
                                        ));
                                        ?></div>
                                    <?php endif; ?>
                                    <?php if ($audit_internal_linking_changed) : ?>
                                        <div><?php
                                        echo esc_html(sprintf(
                                            /* translators: %d: number of internal links added */
                                            __('%d internal link(s) added', 'icap-seo'),
                                            $audit_internal_links_added_count
                                        ));
                                        ?></div>
                                    <?php endif; ?>
                                    <?php if ($audit_paragraph_structure_changed) : ?>
                                        <div><?php
                                        echo esc_html(sprintf(
                                            /* translators: %d: number of paragraphs added */
                                            __('%d paragraph(s) added', 'icap-seo'),
                                            $audit_paragraphs_added_count
                                        ));
                                        ?></div>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    </div>
                    <div class="icap-seo-panel">
                    <h4><?php esc_html_e('Score trend history', 'icap-seo'); ?></h4>
                    <p class="description"><?php echo esc_html($trend_summary); ?></p>
                    <?php if (empty($detail_history)) : ?>
                        <p><?php esc_html_e('No historical scan points available yet.', 'icap-seo'); ?></p>
                    <?php endif; ?>
                    </div>
                    <?php if (!empty($detail_history)) : ?>
                        <table class="widefat striped">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e('Scored At', 'icap-seo'); ?></th>
                                    <th><?php esc_html_e('Score', 'icap-seo'); ?></th>
                                    <th><?php esc_html_e('Scan ID', 'icap-seo'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($detail_history as $history_row) : ?>
                                    <?php
                                    $history_scored_at = isset($history_row['scored_at']) ? sanitize_text_field((string) $history_row['scored_at']) : '';
                                    $history_score = isset($history_row['overall_score']) ? (int) $history_row['overall_score'] : 0;
                                    $history_scan_id = isset($history_row['scan_id']) ? sanitize_text_field((string) $history_row['scan_id']) : '';
                                    ?>
                                    <tr>
                                        <td><?php echo esc_html($history_scored_at !== '' ? $history_scored_at : 'n/a'); ?></td>
                                        <td><?php echo esc_html(sprintf('%d/100', $history_score)); ?></td>
                                        <td><?php echo esc_html($history_scan_id !== '' ? $history_scan_id : 'n/a'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                    <?php endif; // content_detail_tab === 'history' ?>
                <?php endif; ?>
            <?php endif; ?>
        <?php elseif ($active_tab === 'seo-performance') : ?>
            <h2 class="icap-seo-tab-heading"><span class="icap-seo-heading-icon" aria-hidden="true"><?php echo wp_kses($tab_icons['seo-performance'], $tab_icon_allowed_html); ?></span><?php esc_html_e('SEO Performance', 'icap-seo'); ?></h2>
            <?php
            $performance_gsc = isset($seo_performance['gsc']) && is_array($seo_performance['gsc']) ? $seo_performance['gsc'] : [];
            $performance_gsc_connected = !empty($performance_gsc['connected']);
            $performance_gsc_totals = isset($performance_gsc['totals']) && is_array($performance_gsc['totals']) ? $performance_gsc['totals'] : [];
            $performance_gsc_daily = isset($performance_gsc['daily']) && is_array($performance_gsc['daily']) ? $performance_gsc['daily'] : [];
            $performance_gsc_pages = isset($performance_gsc['pages']) && is_array($performance_gsc['pages']) ? $performance_gsc['pages'] : [];


            $seo_performance_pages_orderby = $seo_performance_pages_orderby ?? 'clicks';
            $seo_performance_pages_order = $seo_performance_pages_order ?? 'desc';
            $seo_performance_pages_columns = [
                'url' => ['label' => __('Page', 'icap-seo'), 'desc_first' => false],
                'clicks' => ['label' => __('Clicks', 'icap-seo'), 'desc_first' => true],
                'impressions' => ['label' => __('Impressions', 'icap-seo'), 'desc_first' => true],
                'ctr' => ['label' => __('CTR', 'icap-seo'), 'desc_first' => true],
                'position' => ['label' => __('Position', 'icap-seo'), 'desc_first' => false],
            ];
            $seo_performance_pages_sort_link = static function (string $column, bool $desc_first) use ($seo_performance_pages_orderby, $seo_performance_pages_order): string {
                if ($seo_performance_pages_orderby === $column) {
                    $next_order = $seo_performance_pages_order === 'asc' ? 'desc' : 'asc';
                } else {
                    $next_order = $desc_first ? 'desc' : 'asc';
                }
                return esc_url(add_query_arg(
                    ['page' => 'icap-seo', 'tab' => 'seo-performance', 'orderby' => $column, 'order' => $next_order],
                    admin_url('admin.php')
                ));
            };
            ?>

            <?php if (!$service_is_registered) : ?>
                <?php icap_seo_render_register_panel(__('Register this site to connect Google Search Console and see clicks, impressions, CTR and position for the whole site here, free.', 'icap-seo')); ?>
            <?php elseif (!$performance_gsc_connected) : ?>
                <div class="icap-seo-panel">
                    <p><?php esc_html_e('Connect Google Search Console to see clicks, impressions, CTR and position here.', 'icap-seo'); ?></p>
                    <?php icap_seo_render_connect_button(true); ?>
                </div>
            <?php else : ?>
                <p class="description"><?php esc_html_e('Site-wide search visibility from Google Search Console, over the last 28 days.', 'icap-seo'); ?></p>
                <div class="icap-seo-cards">
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Total Clicks', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format_i18n((int) ($performance_gsc_totals['clicks'] ?? 0))); ?></p>
                    </div>
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Total Impressions', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format_i18n((int) ($performance_gsc_totals['impressions'] ?? 0))); ?></p>
                    </div>
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Avg CTR', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format((float) ($performance_gsc_totals['ctr'] ?? 0) * 100, 1) . '%'); ?></p>
                    </div>
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Avg Position', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format((float) ($performance_gsc_totals['position'] ?? 0), 1)); ?></p>
                    </div>
                </div>

                <?php
                $performance_sitemaps = $performance_gsc['sitemaps'] ?? null;
                $performance_sitemap_findings = icap_seo_sitemap_findings($performance_sitemaps);
                $performance_gsc_property = (string) ($google_connection_status['search_console_property_url'] ?? '');
                $performance_sitemaps_report_url = $performance_gsc_property !== ''
                    ? add_query_arg('resource_id', rawurlencode($performance_gsc_property), 'https://search.google.com/search-console/sitemaps')
                    : 'https://search.google.com/search-console';
                ?>
                <?php if ($performance_sitemap_findings !== null) : ?>
                    <div class="icap-seo-panel" id="icap-seo-sitemaps">
                        <h3><?php esc_html_e('Sitemaps in Search Console', 'icap-seo'); ?></h3>
                        <p class="description"><?php esc_html_e('A sitemap lists your pages so Google can find them. Google only reads the sitemaps submitted in Search Console.', 'icap-seo'); ?></p>
                        <?php if (!empty($performance_sitemap_findings['problems'])) : ?>
                            <div class="notice notice-warning inline">
                                <?php foreach ($performance_sitemap_findings['problems'] as $sitemap_problem) : ?>
                                    <p><?php echo esc_html($sitemap_problem); ?></p>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($performance_sitemap_findings['submitted']) : ?>
                            <p><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e('Your sitemap is submitted and Google reads it without errors.', 'icap-seo'); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($performance_sitemaps)) : ?>
                            <table class="widefat striped">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Sitemap', 'icap-seo'); ?></th>
                                        <th><?php esc_html_e('Last read by Google', 'icap-seo'); ?></th>
                                        <th><?php esc_html_e('Status', 'icap-seo'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($performance_sitemaps as $sitemap_row) : ?>
                                        <?php $sitemap_read_ts = $sitemap_row['last_downloaded'] !== '' ? strtotime($sitemap_row['last_downloaded']) : false; ?>
                                        <tr>
                                            <td><?php echo esc_html($sitemap_row['path']); ?></td>
                                            <td><?php echo $sitemap_read_ts ? esc_html(date_i18n(get_option('date_format'), $sitemap_read_ts)) : esc_html__('Not yet', 'icap-seo'); ?></td>
                                            <td>
                                                <?php
                                                if ($sitemap_row['errors'] > 0) {
                                                    /* translators: %d: number of errors */
                                                    echo esc_html(sprintf(_n('%d error', '%d errors', $sitemap_row['errors'], 'icap-seo'), $sitemap_row['errors']));
                                                } elseif ($sitemap_row['is_pending']) {
                                                    esc_html_e('Waiting for Google', 'icap-seo');
                                                } elseif ($sitemap_row['warnings'] > 0) {
                                                    /* translators: %d: number of warnings */
                                                    echo esc_html(sprintf(_n('%d warning', '%d warnings', $sitemap_row['warnings'], 'icap-seo'), $sitemap_row['warnings']));
                                                } else {
                                                    esc_html_e('OK', 'icap-seo');
                                                }
                                                ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php elseif ($performance_sitemap_findings['site_sitemap'] === '') : ?>
                            <p><?php esc_html_e('No sitemaps are submitted, and WordPress\'s built-in sitemap is turned off on this site.', 'icap-seo'); ?></p>
                        <?php endif; ?>
                        <p><a class="button" href="<?php echo esc_url($performance_sitemaps_report_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Open Sitemaps in Search Console', 'icap-seo'); ?></a></p>
                    </div>
                <?php endif; ?>

                <?php if (count($performance_gsc_daily) > 1) :
                    // One combined chart, not four - but clicks/impressions/CTR/position don't
                    // share a value scale, and a shared axis across differently-scaled metrics
                    // is the classic dual/multi-axis chart mistake (CTR and position would flatten
                    // to near-invisible lines next to raw click/impression counts). Each series is
                    // instead indexed to its own 28-day high/low (icap_seo_sparkline_points already
                    // does this per series) and overlaid on one shared 0-100%-indexed axis - the
                    // standard alternative to a dual-axis chart for differently-scaled series.
                    $spark_metrics = [
                        'clicks' => ['label' => __('Clicks', 'icap-seo'), 'format' => 'int'],
                        'impressions' => ['label' => __('Impressions', 'icap-seo'), 'format' => 'int'],
                        'ctr' => ['label' => __('CTR', 'icap-seo'), 'format' => 'percent'],
                        'position' => ['label' => __('Position', 'icap-seo'), 'format' => 'decimal1'],
                    ];
                    $spark_width = 900;
                    $spark_height = 165;
                    $spark_pad_x = 12;
                    $spark_pad_top = 16;
                    $spark_pad_bottom = 16;
                    $spark_baseline_y = $spark_height - $spark_pad_bottom;

                    $spark_format_value = static function (float $value, string $format): string {
                        if ($format === 'percent') {
                            return number_format($value * 100, 1) . '%';
                        }
                        if ($format === 'decimal1') {
                            return number_format($value, 1);
                        }
                        return number_format_i18n((int) round($value));
                    };

                    // Precompute each series' plotted points/path/min/max/current once - reused
                    // below for the SVG lines, the right-hand stats list, and the JSON payload
                    // the hover crosshair (assets/js/admin.js) reads to build its tooltip.
                    $spark_series = [];
                    foreach ($spark_metrics as $spark_key => $spark_meta) {
                        $spark_points = icap_seo_sparkline_points($performance_gsc_daily, $spark_key, $spark_width, $spark_height, $spark_pad_x, $spark_pad_top, $spark_pad_bottom);
                        if (empty($spark_points)) {
                            continue;
                        }
                        $spark_values = array_column($spark_points, 'value');
                        $spark_series[$spark_key] = [
                            'label' => $spark_meta['label'],
                            'format' => $spark_meta['format'],
                            'points' => $spark_points,
                            'path' => icap_seo_sparkline_path($spark_points),
                            'min' => min($spark_values),
                            'max' => max($spark_values),
                            'current' => $spark_values[count($spark_values) - 1],
                        ];
                    }

                    $spark_chart_data = [
                        'width' => $spark_width,
                        'height' => $spark_height,
                        'padX' => $spark_pad_x,
                        'padTop' => $spark_pad_top,
                        'padBottom' => $spark_pad_bottom,
                        'dates' => array_map(static function (array $row): string {
                            return (string) ($row['date'] ?? '');
                        }, $performance_gsc_daily),
                        'series' => array_map(static function (array $series): array {
                            return [
                                'label' => $series['label'],
                                'format' => $series['format'],
                                'points' => array_map(static function (array $point): array {
                                    return ['x' => $point['x'], 'y' => $point['y'], 'value' => $point['value']];
                                }, $series['points']),
                            ];
                        }, $spark_series),
                    ];
                    ?>
                    <div class="icap-seo-performance-chart">
                        <ul class="icap-seo-performance-chart-legend">
                            <?php foreach ($spark_metrics as $spark_key => $spark_meta) : ?>
                                <li class="icap-seo-performance-chart-legend-item">
                                    <span class="icap-seo-performance-chart-legend-swatch icap-seo-performance-chart-legend-swatch--<?php echo esc_attr($spark_key); ?>" aria-hidden="true"></span>
                                    <?php echo esc_html($spark_meta['label']); ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="icap-seo-performance-chart-body">
                            <div class="icap-seo-performance-chart-plot" data-chart="<?php echo esc_attr(wp_json_encode($spark_chart_data)); ?>">
                                <svg class="icap-seo-performance-chart-svg" viewBox="0 0 <?php echo esc_attr((string) $spark_width); ?> <?php echo esc_attr((string) $spark_height); ?>" preserveAspectRatio="none" role="img" aria-label="<?php esc_attr_e('Clicks, impressions, CTR and position over the last 28 days, each shown relative to its own high/low for the window', 'icap-seo'); ?>">
                                    <line class="icap-seo-performance-chart-gridline" x1="<?php echo esc_attr((string) $spark_pad_x); ?>" y1="<?php echo esc_attr((string) $spark_pad_top); ?>" x2="<?php echo esc_attr((string) ($spark_width - $spark_pad_x)); ?>" y2="<?php echo esc_attr((string) $spark_pad_top); ?>" />
                                    <line class="icap-seo-performance-chart-gridline" x1="<?php echo esc_attr((string) $spark_pad_x); ?>" y1="<?php echo esc_attr((string) $spark_baseline_y); ?>" x2="<?php echo esc_attr((string) ($spark_width - $spark_pad_x)); ?>" y2="<?php echo esc_attr((string) $spark_baseline_y); ?>" />
                                    <?php foreach ($spark_series as $spark_key => $spark_data) :
                                        $spark_last = $spark_data['points'][count($spark_data['points']) - 1];
                                        ?>
                                        <g class="icap-seo-performance-chart-series icap-seo-performance-chart-series--<?php echo esc_attr($spark_key); ?>">
                                            <path class="icap-seo-performance-chart-line" d="<?php echo esc_attr($spark_data['path']); ?>" />
                                            <?php foreach ($spark_data['points'] as $spark_index => $spark_point) :
                                                $spark_row = $performance_gsc_daily[$spark_index] ?? [];
                                                $spark_date = isset($spark_row['date']) ? (string) $spark_row['date'] : '';
                                                $spark_date_label = $spark_date !== '' ? date_i18n('M j', strtotime($spark_date)) : '';
                                                ?>
                                                <circle class="icap-seo-performance-chart-point" cx="<?php echo esc_attr((string) $spark_point['x']); ?>" cy="<?php echo esc_attr((string) $spark_point['y']); ?>" r="10">
                                                    <title><?php echo esc_html(trim($spark_data['label'] . ' — ' . $spark_date_label . ': ' . $spark_format_value($spark_point['value'], $spark_data['format']))); ?></title>
                                                </circle>
                                            <?php endforeach; ?>
                                            <circle class="icap-seo-performance-chart-dot" cx="<?php echo esc_attr((string) $spark_last['x']); ?>" cy="<?php echo esc_attr((string) $spark_last['y']); ?>" r="4" />
                                        </g>
                                    <?php endforeach; ?>
                                </svg>
                            </div>
                            <ul class="icap-seo-performance-chart-stats">
                                <?php foreach ($spark_series as $spark_key => $spark_data) : ?>
                                    <li class="icap-seo-performance-chart-stats-item">
                                        <span class="icap-seo-performance-chart-stats-label">
                                            <span class="icap-seo-performance-chart-legend-swatch icap-seo-performance-chart-legend-swatch--<?php echo esc_attr($spark_key); ?>" aria-hidden="true"></span>
                                            <?php echo esc_html($spark_data['label']); ?>
                                        </span>
                                        <span class="icap-seo-performance-chart-stats-current"><?php echo esc_html($spark_format_value($spark_data['current'], $spark_data['format'])); ?></span>
                                        <span class="icap-seo-performance-chart-stats-range">
                                            <?php
                                            echo esc_html(sprintf(
                                                /* translators: 1: lowest value in the 28-day window, 2: highest value in the 28-day window */
                                                __('%1$s – %2$s', 'icap-seo'),
                                                $spark_format_value($spark_data['min'], $spark_data['format']),
                                                $spark_format_value($spark_data['max'], $spark_data['format'])
                                            ));
                                            ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <p class="description icap-seo-performance-chart-caption"><?php esc_html_e('Each line is shown relative to its own high/low for the window, not a shared value scale. Hover the chart for exact values on any day.', 'icap-seo'); ?></p>
                    </div>
                <?php endif; ?>

                <?php
                $near_page_one = isset($performance_gsc['near_page_one']) && is_array($performance_gsc['near_page_one'])
                    ? $performance_gsc['near_page_one']
                    : ICap_SEO_Service_Client::empty_near_page_one();
                $near_page_one_pages = is_array($near_page_one['pages'] ?? null) ? $near_page_one['pages'] : [];
                $near_page_one_brand = is_array($near_page_one['brand'] ?? null) ? $near_page_one['brand'] : [];
                $near_page_one_next_up = is_array($near_page_one['next_up'] ?? null) ? $near_page_one['next_up'] : [];
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which row to highlight after an action.
                $near_page_one_focus = isset($_GET['near_page_one_post']) ? absint(wp_unslash($_GET['near_page_one_post'])) : 0;
                // Optimize asks for a title and a description.
                $near_page_one_cost_estimate = (float) ($ai_credit_pricing['estimates']['page_title'] ?? 0) + (float) ($ai_credit_pricing['estimates']['meta_description'] ?? 0);
                $near_page_one_cost_text = !empty($ai_credit_pricing['metered']) && $near_page_one_cost_estimate > 0
                    /* translators: %s: typical number of AI credits */
                    ? sprintf(__('Usually about %s AI credits.', 'icap-seo'), icap_seo_format_credits($near_page_one_cost_estimate))
                    /* translators: %d: number of AI credits */
                    : sprintf(_n('Uses %d AI credit.', 'Uses %d AI credits.', 2, 'icap-seo'), 2);
                $near_page_one_section_cost_text = icap_seo_ai_credit_cost_text($ai_credit_pricing, 'content_depth', 4);
                $near_page_one_changed_posts = get_posts([
                    'post_type' => 'any',
                    'post_status' => 'publish',
                    'posts_per_page' => 20,
                    'meta_key' => '_icap_seo_near_page_one_applied', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- at most 20 posts that carry this key.
                    'fields' => 'ids',
                ]);
                $near_page_one_query_list = static function (array $row): string {
                    $parts = [];
                    foreach (array_slice(is_array($row['queries'] ?? null) ? $row['queries'] : [], 0, 3) as $query_row) {
                        /* translators: 1: a search, 2: its average position */
                        $parts[] = sprintf(__('"%1$s" (#%2$s)', 'icap-seo'), (string) $query_row['query'], number_format_i18n((float) $query_row['position'], 1));
                    }
                    return implode(', ', $parts);
                };
                ?>
                <div class="icap-seo-panel" id="icap-seo-near-page-one">
                    <h3 class="icap-seo-section-heading"><?php esc_html_e('Near page one', 'icap-seo'); ?></h3>
                    <p class="description"><?php esc_html_e('Pages Google shows just past its first page (positions 8 to 20) for searches people really make. Moving one of these into the top 5 usually brings several times the clicks, so they are the quickest traffic to win.', 'icap-seo'); ?></p>

                    <?php if (empty($near_page_one['available'])) : ?>
                        <p><?php esc_html_e('These could not be loaded from Search Console just now. They will show up the next time this tab refreshes.', 'icap-seo'); ?></p>
                    <?php elseif (empty($near_page_one_pages)) : ?>
                        <p><strong><?php esc_html_e('No pages are close to page one yet.', 'icap-seo'); ?></strong> <?php esc_html_e('That is normal for a newer site: Google needs to show your pages for a while before there is enough to work with.', 'icap-seo'); ?></p>
                        <?php if (!empty($near_page_one_next_up)) : ?>
                            <p><?php esc_html_e('Closest so far:', 'icap-seo'); ?></p>
                            <ul class="ul-disc">
                                <?php foreach ($near_page_one_next_up as $next_up_row) :
                                    $next_up_url = (string) ($next_up_row['url'] ?? ''); ?>
                                    <li><a href="<?php echo esc_url($next_up_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html(wp_parse_url($next_up_url, PHP_URL_PATH) ?: $next_up_url); ?></a>: <?php echo esc_html($near_page_one_query_list($next_up_row)); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    <?php else : ?>
                        <p class="description"><?php
                        echo esc_html(sprintf(
                            /* translators: %d: minimum impressions over 28 days */
                            __('Searches with at least %d impressions in the last 28 days. "Extra clicks" estimates what reaching about #4 would add each month.', 'icap-seo'),
                            (int) $near_page_one['min_impressions']
                        ));
                        ?></p>
                        <div class="icap-seo-table-wrap">
                            <table class="wp-list-table widefat striped">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Page', 'icap-seo'); ?></th>
                                        <th><?php esc_html_e('Searches it nearly ranks for', 'icap-seo'); ?></th>
                                        <th><?php esc_html_e('Position', 'icap-seo'); ?></th>
                                        <th><?php esc_html_e('Impressions', 'icap-seo'); ?></th>
                                        <th><?php esc_html_e('Extra clicks a month', 'icap-seo'); ?></th>
                                        <th><?php esc_html_e('Improve it', 'icap-seo'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($near_page_one_pages as $near_row) :
                                        $near_url = (string) ($near_row['url'] ?? '');
                                        $near_post_id = $this->near_page_one_post_id($near_url);
                                        $near_post = $near_post_id > 0 ? get_post($near_post_id) : null;
                                        $near_can_edit = $near_post instanceof WP_Post && current_user_can('edit_post', $near_post_id);
                                        $near_draft = $near_can_edit ? $this->near_page_one_draft_for_post($near_post_id) : null;
                                        $near_applied = $near_can_edit ? $this->near_page_one_applied_for_post($near_post_id) : null;
                                        $near_label = $near_post instanceof WP_Post && trim((string) $near_post->post_title) !== ''
                                            ? (string) $near_post->post_title
                                            : (wp_parse_url($near_url, PHP_URL_PATH) ?: $near_url);
                                        ?>
                                        <tr<?php echo $near_post_id > 0 && $near_post_id === $near_page_one_focus ? ' class="icap-seo-row-focus"' : ''; ?>>
                                            <td><a href="<?php echo esc_url($near_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($near_label); ?></a></td>
                                            <td><?php echo esc_html($near_page_one_query_list($near_row)); ?></td>
                                            <td><?php echo esc_html('#' . number_format_i18n((float) ($near_row['position'] ?? 0), 1)); ?></td>
                                            <td><?php echo esc_html(number_format_i18n((int) ($near_row['impressions'] ?? 0))); ?></td>
                                            <td><?php echo esc_html('+' . number_format_i18n((int) ($near_row['est_extra_clicks'] ?? 0))); ?></td>
                                            <td>
                                                <?php if (!$near_can_edit) : ?>
                                                    <em><?php esc_html_e('Not a page you can edit here.', 'icap-seo'); ?></em>
                                                <?php elseif ($near_draft !== null) : ?>
                                                    <strong><?php esc_html_e('Suggestions ready below', 'icap-seo'); ?></strong>
                                                <?php else : ?>
                                                    <?php if ($near_applied !== null) : ?>
                                                        <div><?php
                                                        echo esc_html(sprintf(
                                                            /* translators: 1: date, 2: position then */
                                                            __('Changed %1$s, at #%2$s then.', 'icap-seo'),
                                                            (string) $near_applied['applied_at'],
                                                            number_format_i18n((float) $near_applied['position'], 1)
                                                        ));
                                                        ?></div>
                                                    <?php endif; ?>
                                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form" style="display:inline-block;margin:2px 4px 2px 0;" data-progress-label="<?php esc_attr_e('Writing suggestions…', 'icap-seo'); ?>">
                                                        <input type="hidden" name="action" value="icap_seo_near_page_one_suggest">
                                                        <input type="hidden" name="post_id" value="<?php echo esc_attr((string) $near_post_id); ?>">
                                                        <?php wp_nonce_field('icap_seo_near_page_one_suggest'); ?>
                                                        <button type="submit" class="button button-primary icap-seo-ai-button" title="<?php echo esc_attr($near_page_one_cost_text); ?>"><?php esc_html_e('Optimize title and description', 'icap-seo'); ?></button>
                                                    </form>
                                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form" style="display:inline-block;margin:2px 0;" data-progress-label="<?php esc_attr_e('Writing a section…', 'icap-seo'); ?>">
                                                        <input type="hidden" name="action" value="icap_seo_near_page_one_section">
                                                        <input type="hidden" name="post_id" value="<?php echo esc_attr((string) $near_post_id); ?>">
                                                        <?php wp_nonce_field('icap_seo_near_page_one_section'); ?>
                                                        <button type="submit" class="button" title="<?php echo esc_attr($near_page_one_section_cost_text); ?>"><?php esc_html_e('Add a section for these searches', 'icap-seo'); ?></button>
                                                    </form>
                                                    <div class="description"><?php echo esc_html($near_page_one_cost_text); ?></div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php if ($near_draft !== null) :
                                            $near_current_title = $this->effective_search_title($near_post);
                                            $near_current_description = (string) get_post_meta($near_post_id, '_icap_seo_meta_description', true);
                                            ?>
                                            <tr class="icap-seo-row-focus">
                                                <td colspan="6">
                                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                                        <input type="hidden" name="action" value="icap_seo_near_page_one_apply">
                                                        <input type="hidden" name="post_id" value="<?php echo esc_attr((string) $near_post_id); ?>">
                                                        <?php wp_nonce_field('icap_seo_near_page_one_apply'); ?>
                                                        <p><?php esc_html_e('Suggestions aimed at these searches. Edit them if you like, then apply either or both. The search title replaces what search results and the browser tab show; the heading on the page stays as it is.', 'icap-seo'); ?></p>
                                                        <?php if ($near_draft['title'] !== '') : ?>
                                                            <p>
                                                                <label><input type="checkbox" name="apply_title" value="1" checked> <strong><?php esc_html_e('Search title', 'icap-seo'); ?></strong></label><br>
                                                                <span class="description"><?php
                                                                /* translators: %s: current title */
                                                                echo esc_html(sprintf(__('Now: %s', 'icap-seo'), $near_current_title !== '' ? $near_current_title : __('(none)', 'icap-seo')));
                                                                ?></span><br>
                                                                <input type="text" class="large-text" name="search_title" maxlength="70" value="<?php echo esc_attr((string) $near_draft['title']); ?>">
                                                            </p>
                                                        <?php endif; ?>
                                                        <?php if ($near_draft['description'] !== '') : ?>
                                                            <p>
                                                                <label><input type="checkbox" name="apply_description" value="1" checked> <strong><?php esc_html_e('Meta description', 'icap-seo'); ?></strong></label><br>
                                                                <span class="description"><?php
                                                                /* translators: %s: current meta description */
                                                                echo esc_html(sprintf(__('Now: %s', 'icap-seo'), $near_current_description !== '' ? $near_current_description : __('(none)', 'icap-seo')));
                                                                ?></span><br>
                                                                <textarea class="large-text" rows="2" name="meta_description" maxlength="160"><?php echo esc_textarea((string) $near_draft['description']); ?></textarea>
                                                            </p>
                                                        <?php endif; ?>
                                                        <button type="submit" class="button button-primary"><?php esc_html_e('Apply', 'icap-seo'); ?></button>
                                                    </form>
                                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:6px;">
                                                        <input type="hidden" name="action" value="icap_seo_near_page_one_discard">
                                                        <input type="hidden" name="post_id" value="<?php echo esc_attr((string) $near_post_id); ?>">
                                                        <?php wp_nonce_field('icap_seo_near_page_one_discard'); ?>
                                                        <button type="submit" class="button-link"><?php esc_html_e('Discard suggestions', 'icap-seo'); ?></button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($near_page_one_brand)) : ?>
                        <h4><?php esc_html_e('Searches for your site\'s own name', 'icap-seo'); ?></h4>
                        <p class="description"><?php esc_html_e('When a search for your own name is not #1, Google usually does not know the site well yet; a rewrite will not fix that. Check that your home page is indexed (Content Scores shows each page\'s Google status), that your site name is set in Settings > General, and that your business profiles and social accounts link to the site.', 'icap-seo'); ?></p>
                        <ul class="ul-disc">
                            <?php foreach ($near_page_one_brand as $brand_row) :
                                $brand_url = (string) ($brand_row['url'] ?? ''); ?>
                                <li><a href="<?php echo esc_url($brand_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html(wp_parse_url($brand_url, PHP_URL_PATH) ?: $brand_url); ?></a>: <?php echo esc_html($near_page_one_query_list($brand_row)); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?php if (!empty($near_page_one_changed_posts)) :
                        $near_page_one_results = $this->near_page_one_results($near_page_one_changed_posts);
                        $near_page_one_format_position = static function ($position): string {
                            return $position === null ? '—' : '#' . number_format_i18n((float) $position, 1);
                        };
                        ?>
                        <h4><?php esc_html_e('Pages you changed', 'icap-seo'); ?></h4>
                        <p class="description"><?php esc_html_e('Each search\'s position when the suggestions were written, and over the last 28 days. Google takes a few days to a few weeks to reflect a change, and the 28-day figure still includes days before it until four weeks have passed.', 'icap-seo'); ?></p>
                        <div class="icap-seo-table-wrap">
                            <table class="wp-list-table widefat striped">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Page', 'icap-seo'); ?></th>
                                        <th><?php esc_html_e('Changed', 'icap-seo'); ?></th>
                                        <th><?php esc_html_e('Search', 'icap-seo'); ?></th>
                                        <th><?php esc_html_e('Then', 'icap-seo'); ?></th>
                                        <th><?php esc_html_e('Now', 'icap-seo'); ?></th>
                                        <th><?php esc_html_e('Change', 'icap-seo'); ?></th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($near_page_one_results as $result_row) :
                                        $result_applied = $result_row['applied'];
                                        $result_now = $result_row['now'];
                                        $result_then_by_query = isset($result_applied['query_positions']) && is_array($result_applied['query_positions']) ? $result_applied['query_positions'] : [];
                                        $result_queries = isset($result_applied['queries']) && is_array($result_applied['queries']) ? array_slice($result_applied['queries'], 0, 3) : [];
                                        if (empty($result_queries)) {
                                            $result_queries = [''];
                                        }
                                        foreach ($result_queries as $result_index => $result_query) :
                                            $result_query = (string) $result_query;
                                            // Changes made before 0.1.167 kept one position for the page, not one per search.
                                            $result_then = $result_then_by_query[$result_query] ?? ($result_index === 0 ? (float) ($result_applied['position'] ?? 0) : null);
                                            $result_then = $result_then !== null && (float) $result_then > 0 ? (float) $result_then : null;
                                            $result_current = $result_now !== null && $result_query !== '' ? ($result_now['queries'][$result_query] ?? null) : null;
                                            $result_delta = $result_then !== null && $result_current !== null ? $result_then - $result_current : null;
                                            ?>
                                            <tr>
                                                <?php if ($result_index === 0) : ?>
                                                    <td rowspan="<?php echo esc_attr((string) count($result_queries)); ?>">
                                                        <a href="<?php echo esc_url($result_row['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html(get_the_title($result_row['post_id'])); ?></a>
                                                        <?php if ($result_now !== null && $result_now['position'] !== null) : ?>
                                                            <br><span class="description"><?php
                                                            /* translators: %s: the page's average position over all searches */
                                                            echo esc_html(sprintf(__('All searches: %s', 'icap-seo'), $near_page_one_format_position($result_now['position'])));
                                                            ?></span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td rowspan="<?php echo esc_attr((string) count($result_queries)); ?>"><?php echo esc_html((string) $result_applied['applied_at']); ?></td>
                                                <?php endif; ?>
                                                <td><?php echo esc_html($result_query !== '' ? $result_query : '—'); ?></td>
                                                <td><?php echo esc_html($near_page_one_format_position($result_then)); ?></td>
                                                <td><?php
                                                if ($result_now === null) {
                                                    esc_html_e('Not available right now', 'icap-seo');
                                                } elseif ($result_current === null) {
                                                    esc_html_e('Not shown for this search in the last 28 days', 'icap-seo');
                                                } else {
                                                    echo esc_html($near_page_one_format_position($result_current));
                                                }
                                                ?></td>
                                                <td><?php
                                                if ($result_delta === null || abs($result_delta) < 0.05) {
                                                    echo esc_html($result_delta === null ? '—' : __('No change', 'icap-seo'));
                                                } elseif ($result_delta > 0) {
                                                    /* translators: %s: number of positions */
                                                    echo '<span style="color:#008a20;">' . esc_html(sprintf(__('Up %s', 'icap-seo'), number_format_i18n($result_delta, 1))) . '</span>';
                                                } else {
                                                    /* translators: %s: number of positions */
                                                    echo '<span style="color:#b32d2e;">' . esc_html(sprintf(__('Down %s', 'icap-seo'), number_format_i18n(abs($result_delta), 1))) . '</span>';
                                                }
                                                ?></td>
                                                <?php if ($result_index === 0) : ?>
                                                    <td rowspan="<?php echo esc_attr((string) count($result_queries)); ?>">
                                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                                            <input type="hidden" name="action" value="icap_seo_near_page_one_undo">
                                                            <input type="hidden" name="post_id" value="<?php echo esc_attr((string) $result_row['post_id']); ?>">
                                                            <?php wp_nonce_field('icap_seo_near_page_one_undo'); ?>
                                                            <button type="submit" class="button-link"><?php esc_html_e('Undo', 'icap-seo'); ?></button>
                                                        </form>
                                                    </td>
                                                <?php endif; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($performance_gsc_pages)) : ?>
                <div class="icap-seo-panel">
                        <h3 class="icap-seo-section-heading"><?php esc_html_e('Top Pages', 'icap-seo'); ?></h3>
                        <p class="description"><?php esc_html_e('Your highest-clicking pages in Search Console over the last 28 days.', 'icap-seo'); ?></p>
                        <div class="icap-seo-table-wrap">
                            <table class="wp-list-table widefat striped">
                                <thead>
                                    <tr>
                                        <?php foreach ($seo_performance_pages_columns as $seo_performance_pages_column_key => $seo_performance_pages_column_meta) :
                                            icap_seo_render_sortable_th(
                                                $seo_performance_pages_column_meta['label'],
                                                $seo_performance_pages_orderby === $seo_performance_pages_column_key,
                                                $seo_performance_pages_order,
                                                $seo_performance_pages_column_meta['desc_first'],
                                                $seo_performance_pages_sort_link($seo_performance_pages_column_key, $seo_performance_pages_column_meta['desc_first'])
                                            );
                                        endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($performance_gsc_pages as $gsc_page_row) :
                                        $gsc_page_url = isset($gsc_page_row['url']) ? (string) $gsc_page_row['url'] : '';
                                        if ($gsc_page_url === '') {
                                            continue;
                                        }
                                        $gsc_page_display = wp_parse_url($gsc_page_url, PHP_URL_PATH) ?: $gsc_page_url;
                                        ?>
                                        <tr>
                                            <td><a href="<?php echo esc_url($gsc_page_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($gsc_page_display); ?></a></td>
                                            <td><?php echo esc_html(number_format_i18n((int) ($gsc_page_row['clicks'] ?? 0))); ?></td>
                                            <td><?php echo esc_html(number_format_i18n((int) ($gsc_page_row['impressions'] ?? 0))); ?></td>
                                            <td><?php echo esc_html(number_format((float) ($gsc_page_row['ctr'] ?? 0) * 100, 1) . '%'); ?></td>
                                            <td><?php echo esc_html(number_format((float) ($gsc_page_row['position'] ?? 0), 1)); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        <?php elseif ($active_tab === 'site-analytics') : ?>
            <h2 class="icap-seo-tab-heading"><span class="icap-seo-heading-icon" aria-hidden="true"><?php echo wp_kses($tab_icons['site-analytics'], $tab_icon_allowed_html); ?></span><?php esc_html_e('Site Analytics', 'icap-seo'); ?></h2>
            <?php
            $performance_ga4 = isset($seo_performance['ga4']) && is_array($seo_performance['ga4']) ? $seo_performance['ga4'] : [];
            $performance_ga4_connected = !empty($performance_ga4['connected']);
            $performance_ga4_totals = isset($performance_ga4['totals']) && is_array($performance_ga4['totals']) ? $performance_ga4['totals'] : [];
            $performance_ga4_pages = isset($performance_ga4['pages']) && is_array($performance_ga4['pages']) ? $performance_ga4['pages'] : [];
            $performance_ga4_channels = isset($performance_ga4['channels']) && is_array($performance_ga4['channels']) ? $performance_ga4['channels'] : [];


            $site_analytics_pages_orderby = $site_analytics_pages_orderby ?? 'sessions';
            $site_analytics_pages_order = $site_analytics_pages_order ?? 'desc';
            $site_analytics_pages_columns = [
                'path' => ['label' => __('Page', 'icap-seo'), 'desc_first' => false],
                'sessions' => ['label' => __('Sessions', 'icap-seo'), 'desc_first' => true],
                'page_views' => ['label' => __('Page Views', 'icap-seo'), 'desc_first' => true],
                'users' => ['label' => __('Users', 'icap-seo'), 'desc_first' => true],
                'engagement_rate' => ['label' => __('Engagement Rate', 'icap-seo'), 'desc_first' => true],
            ];
            $site_analytics_pages_sort_link = static function (string $column, bool $desc_first) use ($site_analytics_pages_orderby, $site_analytics_pages_order): string {
                if ($site_analytics_pages_orderby === $column) {
                    $next_order = $site_analytics_pages_order === 'asc' ? 'desc' : 'asc';
                } else {
                    $next_order = $desc_first ? 'desc' : 'asc';
                }
                return esc_url(add_query_arg(
                    ['page' => 'icap-seo', 'tab' => 'site-analytics', 'orderby' => $column, 'order' => $next_order],
                    admin_url('admin.php')
                ));
            };
            ?>

            <?php if (!$service_is_registered) : ?>
                <?php icap_seo_render_register_panel(__('Register this site to connect Google Analytics and see users, sessions, page views, engagement and traffic channels for the whole site here, free.', 'icap-seo')); ?>
            <?php elseif (!$performance_ga4_connected) : ?>
                <div class="icap-seo-panel">
                    <p><?php esc_html_e('Connect Google Analytics to see sessions, page views, engagement and session duration here.', 'icap-seo'); ?></p>
                    <?php icap_seo_render_connect_button(true); ?>
                </div>
            <?php else : ?>
                <p class="description"><?php esc_html_e('Site-wide traffic from Google Analytics, over the last 28 days.', 'icap-seo'); ?></p>
                <div class="icap-seo-cards icap-seo-cards--5">
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Users', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format_i18n((int) ($performance_ga4_totals['users'] ?? 0))); ?></p>
                    </div>
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Sessions', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format_i18n((int) ($performance_ga4_totals['sessions'] ?? 0))); ?></p>
                    </div>
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Page Views', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format_i18n((int) ($performance_ga4_totals['page_views'] ?? 0))); ?></p>
                    </div>
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Engagement Rate', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format((float) ($performance_ga4_totals['engagement_rate'] ?? 0) * 100, 1) . '%'); ?></p>
                    </div>
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Avg Session Duration', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format((float) ($performance_ga4_totals['avg_session_duration'] ?? 0), 0) . 's'); ?></p>
                    </div>
                </div>

                <?php if (!empty($performance_ga4_channels)) :
                    $channel_max_sessions = max(array_column($performance_ga4_channels, 'sessions'));
                    ?>
                <div class="icap-seo-panel">
                        <h3 class="icap-seo-section-heading"><?php esc_html_e('Traffic by Channel', 'icap-seo'); ?></h3>
                        <p class="description"><?php esc_html_e('Where sessions came from over the last 28 days.', 'icap-seo'); ?></p>
                        <ul class="icap-seo-channel-breakdown">
                            <?php foreach ($performance_ga4_channels as $channel_row) :
                                $channel_name = isset($channel_row['channel']) ? (string) $channel_row['channel'] : '';
                                if ($channel_name === '') {
                                    continue;
                                }
                                $channel_sessions = (int) ($channel_row['sessions'] ?? 0);
                                $channel_users = (int) ($channel_row['users'] ?? 0);
                                $channel_bar_percent = $channel_max_sessions > 0 ? round(($channel_sessions / $channel_max_sessions) * 100, 1) : 0;
                                ?>
                                <li class="icap-seo-channel-breakdown-item">
                                    <span class="icap-seo-channel-breakdown-label"><?php echo esc_html($channel_name); ?></span>
                                    <span class="icap-seo-channel-breakdown-bar-track">
                                        <span class="icap-seo-channel-breakdown-bar-fill" style="width: <?php echo esc_attr((string) $channel_bar_percent); ?>%;"></span>
                                    </span>
                                    <span class="icap-seo-channel-breakdown-value">
                                        <?php
                                        echo esc_html(sprintf(
                                            /* translators: 1: session count, 2: user count */
                                            __('%1$s sessions · %2$s users', 'icap-seo'),
                                            number_format_i18n($channel_sessions),
                                            number_format_i18n($channel_users)
                                        ));
                                        ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                </div>
                <?php endif; ?>

                <?php if (!empty($performance_ga4_pages)) : ?>
                <div class="icap-seo-panel">
                        <h3 class="icap-seo-section-heading"><?php esc_html_e('Top Pages', 'icap-seo'); ?></h3>
                        <p class="description"><?php esc_html_e('Your highest-traffic pages in Google Analytics over the last 28 days.', 'icap-seo'); ?></p>
                        <div class="icap-seo-table-wrap">
                            <table class="wp-list-table widefat striped">
                                <thead>
                                    <tr>
                                        <?php foreach ($site_analytics_pages_columns as $site_analytics_pages_column_key => $site_analytics_pages_column_meta) :
                                            icap_seo_render_sortable_th(
                                                $site_analytics_pages_column_meta['label'],
                                                $site_analytics_pages_orderby === $site_analytics_pages_column_key,
                                                $site_analytics_pages_order,
                                                $site_analytics_pages_column_meta['desc_first'],
                                                $site_analytics_pages_sort_link($site_analytics_pages_column_key, $site_analytics_pages_column_meta['desc_first'])
                                            );
                                        endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($performance_ga4_pages as $ga4_page_row) :
                                        $ga4_page_path = isset($ga4_page_row['path']) ? (string) $ga4_page_row['path'] : '';
                                        if ($ga4_page_path === '') {
                                            continue;
                                        }
                                        $ga4_page_url = home_url($ga4_page_path);
                                        ?>
                                        <tr>
                                            <td><a href="<?php echo esc_url($ga4_page_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($ga4_page_path); ?></a></td>
                                            <td><?php echo esc_html(number_format_i18n((int) ($ga4_page_row['sessions'] ?? 0))); ?></td>
                                            <td><?php echo esc_html(number_format_i18n((int) ($ga4_page_row['page_views'] ?? 0))); ?></td>
                                            <td><?php echo esc_html(number_format_i18n((int) ($ga4_page_row['users'] ?? 0))); ?></td>
                                            <td><?php echo esc_html(number_format((float) ($ga4_page_row['engagement_rate'] ?? 0) * 100, 1) . '%'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        <?php elseif ($active_tab === 'keywords') : ?>
            <h2 class="icap-seo-tab-heading"><span class="icap-seo-heading-icon" aria-hidden="true"><?php echo wp_kses($tab_icons['keywords'], $tab_icon_allowed_html); ?></span><?php esc_html_e('Keywords', 'icap-seo'); ?></h2>
            <?php
            $performance_gsc_keywords_tab = isset($seo_performance['gsc']) && is_array($seo_performance['gsc']) ? $seo_performance['gsc'] : [];
            $performance_gsc_keywords_connected = !empty($performance_gsc_keywords_tab['connected']);
            $performance_gsc_keyword_totals = isset($performance_gsc_keywords_tab['keyword_totals']) && is_array($performance_gsc_keywords_tab['keyword_totals']) ? $performance_gsc_keywords_tab['keyword_totals'] : [];
            $performance_gsc_keywords_list = isset($performance_gsc_keywords_tab['keywords']) && is_array($performance_gsc_keywords_tab['keywords']) ? $performance_gsc_keywords_tab['keywords'] : [];
            $performance_gsc_total_keywords = (int) ($performance_gsc_keywords_tab['total_keywords'] ?? 0);


            $keywords_orderby = $keywords_orderby ?? 'clicks';
            $keywords_order = $keywords_order ?? 'desc';
            // WordPress-native sortable-column markup (manage-column/sortable/sorted +
            // sorting-indicators) - the small up/down triangle is drawn by wp-admin's own
            // bundled CSS (no image asset), so no custom arrow styling is needed here, just
            // the same classes/structure WP_List_Table itself emits.
            $keywords_sort_columns = [
                'query' => ['label' => __('Keyword', 'icap-seo'), 'desc_first' => false],
                'clicks' => ['label' => __('Clicks', 'icap-seo'), 'desc_first' => true],
                'impressions' => ['label' => __('Impressions', 'icap-seo'), 'desc_first' => true],
                'ctr' => ['label' => __('CTR', 'icap-seo'), 'desc_first' => true],
                'position' => ['label' => __('Position', 'icap-seo'), 'desc_first' => false],
            ];
            $keywords_sort_link = static function (string $column, bool $desc_first) use ($keywords_orderby, $keywords_order): string {
                if ($keywords_orderby === $column) {
                    $next_order = $keywords_order === 'asc' ? 'desc' : 'asc';
                } else {
                    $next_order = $desc_first ? 'desc' : 'asc';
                }
                return esc_url(add_query_arg(
                    ['page' => 'icap-seo', 'tab' => 'keywords', 'orderby' => $column, 'order' => $next_order],
                    admin_url('admin.php')
                ));
            };
            ?>

            <?php if (!$service_is_registered) : ?>
                <?php icap_seo_render_register_panel(__('Register this site to see the search keywords bringing visitors to your site, from Google Search Console, free.', 'icap-seo')); ?>
            <?php elseif (!$performance_gsc_keywords_connected) : ?>
                <div class="icap-seo-panel">
                    <p><?php esc_html_e('Connect Google Search Console to see which keywords are driving clicks and impressions here.', 'icap-seo'); ?></p>
                    <?php icap_seo_render_connect_button(true); ?>
                </div>
            <?php else : ?>
                <p class="description"><?php esc_html_e('Search queries driving clicks and impressions in Google Search Console, over the last 28 days.', 'icap-seo'); ?></p>
                <div class="icap-seo-cards icap-seo-cards--5">
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Total Keywords', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format_i18n($performance_gsc_total_keywords)); ?></p>
                    </div>
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Top 3 Rankings', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format_i18n((int) ($performance_gsc_keyword_totals['top3'] ?? 0))); ?></p>
                    </div>
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Top 10 Rankings', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format_i18n((int) ($performance_gsc_keyword_totals['top10'] ?? 0))); ?></p>
                    </div>
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Total Clicks', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format_i18n((int) ($performance_gsc_keyword_totals['clicks'] ?? 0))); ?></p>
                    </div>
                    <div class="icap-seo-card">
                        <h3><?php esc_html_e('Avg Position', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html(number_format((float) ($performance_gsc_keyword_totals['avg_position'] ?? 0), 1)); ?></p>
                    </div>
                </div>

                <?php if (!empty($performance_gsc_keywords_list)) : ?>
                <div class="icap-seo-panel">
                        <h3 class="icap-seo-section-heading"><?php esc_html_e('Top Keywords', 'icap-seo'); ?></h3>
                        <p class="description"><?php esc_html_e('Your highest-clicking search queries in Search Console over the last 28 days.', 'icap-seo'); ?></p>
                        <div class="icap-seo-table-wrap">
                            <table class="wp-list-table widefat striped">
                                <thead>
                                    <tr>
                                        <?php foreach ($keywords_sort_columns as $keywords_column_key => $keywords_column_meta) :
                                            icap_seo_render_sortable_th(
                                                $keywords_column_meta['label'],
                                                $keywords_orderby === $keywords_column_key,
                                                $keywords_order,
                                                $keywords_column_meta['desc_first'],
                                                $keywords_sort_link($keywords_column_key, $keywords_column_meta['desc_first'])
                                            );
                                        endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($performance_gsc_keywords_list as $gsc_keyword_row) :
                                        $gsc_keyword_query = isset($gsc_keyword_row['query']) ? (string) $gsc_keyword_row['query'] : '';
                                        if ($gsc_keyword_query === '') {
                                            continue;
                                        }
                                        ?>
                                        <tr>
                                            <td><?php echo esc_html($gsc_keyword_query); ?></td>
                                            <td><?php echo esc_html(number_format_i18n((int) ($gsc_keyword_row['clicks'] ?? 0))); ?></td>
                                            <td><?php echo esc_html(number_format_i18n((int) ($gsc_keyword_row['impressions'] ?? 0))); ?></td>
                                            <td><?php echo esc_html(number_format((float) ($gsc_keyword_row['ctr'] ?? 0) * 100, 1) . '%'); ?></td>
                                            <td><?php echo esc_html(number_format((float) ($gsc_keyword_row['position'] ?? 0), 1)); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        <?php elseif ($active_tab === 'notifications') : ?>
            <h2 class="icap-seo-tab-heading"><span class="icap-seo-heading-icon" aria-hidden="true"><?php echo wp_kses($tab_icons['notifications'], $tab_icon_allowed_html); ?></span><?php esc_html_e('Notifications', 'icap-seo'); ?></h2>
            <div class="icap-seo-panel">
                <p class="description"><?php esc_html_e('Things worth your attention, pulled from across this plugin into one place - Google connection issues, billing problems, and unresolved broken links.', 'icap-seo'); ?></p>

                <?php if (empty($notifications)) : ?>
                    <p class="description"><?php esc_html_e('Nothing needs your attention right now.', 'icap-seo'); ?></p>
                <?php else : ?>
                    <ul class="icap-seo-notification-list">
                        <?php foreach ($notifications as $notification) : ?>
                            <li class="icap-seo-notification icap-seo-notification-<?php echo esc_attr($notification['severity']); ?>">
                                <p class="icap-seo-notification-message"><?php echo esc_html($notification['message']); ?></p>
                                <p class="icap-seo-notification-actions">
                                    <a href="<?php echo esc_url($notification['action_url']); ?>"><?php echo esc_html($notification['action_label']); ?></a>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-notification-dismiss-form">
                                        <input type="hidden" name="action" value="icap_seo_dismiss_notification">
                                        <input type="hidden" name="notification_id" value="<?php echo esc_attr($notification['id']); ?>">
                                        <input type="hidden" name="notification_fingerprint" value="<?php echo esc_attr($notification['fingerprint']); ?>">
                                        <?php wp_nonce_field('icap_seo_dismiss_notification'); ?>
                                        <button type="submit" class="button-link"><?php esc_html_e('Dismiss', 'icap-seo'); ?></button>
                                    </form>
                                </p>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php elseif ($active_tab === 'redirects') : ?>
            <h2 class="icap-seo-tab-heading"><span class="icap-seo-heading-icon" aria-hidden="true"><?php echo wp_kses($tab_icons['redirects'], $tab_icon_allowed_html); ?></span><?php esc_html_e('Redirects', 'icap-seo'); ?></h2>
            <?php
            $redirects_orderby = $redirects_orderby ?? 'source';
            $redirects_order = $redirects_order ?? 'asc';
            $redirects_columns = [
                'source' => ['label' => __('Old path', 'icap-seo'), 'desc_first' => false],
                'target' => ['label' => __('New URL', 'icap-seo'), 'desc_first' => false],
                'type' => ['label' => __('Type', 'icap-seo'), 'desc_first' => false],
            ];
            $redirects_sort_link = static function (string $column, bool $desc_first) use ($redirects_orderby, $redirects_order): string {
                if ($redirects_orderby === $column) {
                    $next_order = $redirects_order === 'asc' ? 'desc' : 'asc';
                } else {
                    $next_order = $desc_first ? 'desc' : 'asc';
                }
                return esc_url(add_query_arg(
                    ['page' => 'icap-seo', 'tab' => 'redirects', 'redirects_orderby' => $column, 'redirects_order' => $next_order],
                    admin_url('admin.php')
                ));
            };

            $log_404_orderby = $log_404_orderby ?? 'hits';
            $log_404_order = $log_404_order ?? 'desc';
            $log_404_columns = [
                'path' => ['label' => __('Path', 'icap-seo'), 'desc_first' => false],
                'hits' => ['label' => __('Hits', 'icap-seo'), 'desc_first' => true],
                'last_seen' => ['label' => __('Last seen', 'icap-seo'), 'desc_first' => true],
                'referrer' => ['label' => __('Referrer', 'icap-seo'), 'desc_first' => false],
            ];
            $log_404_sort_link = static function (string $column, bool $desc_first) use ($log_404_orderby, $log_404_order): string {
                if ($log_404_orderby === $column) {
                    $next_order = $log_404_order === 'asc' ? 'desc' : 'asc';
                } else {
                    $next_order = $desc_first ? 'desc' : 'asc';
                }
                return esc_url(add_query_arg(
                    ['page' => 'icap-seo', 'tab' => 'redirects', 'log_404_orderby' => $column, 'log_404_order' => $next_order],
                    admin_url('admin.php')
                ));
            };
            ?>

            <div class="icap-seo-panel">
                <h3><?php esc_html_e('Add a redirect', 'icap-seo'); ?></h3>
                <p class="description"><?php esc_html_e('Send visitors and search engines from an old URL on this site to a new one. Useful after moving or renaming a page so you don\'t lose traffic or backlinks to a broken link.', 'icap-seo'); ?></p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-add-redirect-form">
                    <input type="hidden" name="action" value="icap_seo_add_redirect">
                    <?php wp_nonce_field('icap_seo_add_redirect'); ?>
                    <table class="form-table" role="presentation">
                        <tbody>
                            <tr>
                                <th scope="row"><label for="icap-seo-redirect-source"><?php esc_html_e('Old path', 'icap-seo'); ?></label></th>
                                <td>
                                    <?php $redirect_source_prefill = isset($_GET['prefill_source']) ? sanitize_text_field((string) wp_unslash($_GET['prefill_source'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state; changes nothing. ?>
                                    <input id="icap-seo-redirect-source" name="redirect_source" type="text" class="regular-text" placeholder="/old-page/" value="<?php echo esc_attr($redirect_source_prefill); ?>">
                                    <p class="description"><?php esc_html_e('The path on this site to redirect from, e.g. /old-page/.', 'icap-seo'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="icap-seo-redirect-target"><?php esc_html_e('New URL', 'icap-seo'); ?></label></th>
                                <td>
                                    <input id="icap-seo-redirect-target" name="redirect_target" type="url" class="regular-text" placeholder="https://example.com/new-page/">
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="icap-seo-redirect-type"><?php esc_html_e('Redirect type', 'icap-seo'); ?></label></th>
                                <td>
                                    <select id="icap-seo-redirect-type" name="redirect_type">
                                        <option value="301"><?php esc_html_e('301 (Permanent)', 'icap-seo'); ?></option>
                                        <option value="302"><?php esc_html_e('302 (Temporary)', 'icap-seo'); ?></option>
                                    </select>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p>
                        <button type="submit" class="button button-primary"><?php esc_html_e('Add Redirect', 'icap-seo'); ?></button>
                    </p>
                </form>
            </div>

            <div class="icap-seo-panel">
                <h3><?php esc_html_e('Active redirects', 'icap-seo'); ?></h3>
                <?php if (empty($redirects)) : ?>
                    <p class="description"><?php esc_html_e('No redirects yet.', 'icap-seo'); ?></p>
                <?php else : ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <?php foreach ($redirects_columns as $redirects_column_key => $redirects_column_meta) :
                                    icap_seo_render_sortable_th(
                                        $redirects_column_meta['label'],
                                        $redirects_orderby === $redirects_column_key,
                                        $redirects_order,
                                        $redirects_column_meta['desc_first'],
                                        $redirects_sort_link($redirects_column_key, $redirects_column_meta['desc_first'])
                                    );
                                endforeach; ?>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($redirects as $redirect_row) : ?>
                                <?php
                                if (!is_array($redirect_row)) {
                                    continue;
                                }
                                $redirect_id_value = (string) ($redirect_row['id'] ?? '');
                                $redirect_source_value = (string) ($redirect_row['source'] ?? '');
                                $redirect_target_value = (string) ($redirect_row['target'] ?? '');
                                $redirect_type_value = (string) ($redirect_row['type'] ?? '301');
                                ?>
                                <tr>
                                    <td><code><?php echo esc_html($redirect_source_value); ?></code></td>
                                    <td><code><?php echo esc_html($redirect_target_value); ?></code></td>
                                    <td><?php echo esc_html($redirect_type_value); ?></td>
                                    <td>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
                                            <input type="hidden" name="action" value="icap_seo_delete_redirect">
                                            <input type="hidden" name="redirect_id" value="<?php echo esc_attr($redirect_id_value); ?>">
                                            <?php wp_nonce_field('icap_seo_delete_redirect'); ?>
                                            <button type="submit" class="button button-link-delete"><?php esc_html_e('Delete', 'icap-seo'); ?></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="icap-seo-panel">
                <h3><?php esc_html_e('Recently seen 404s', 'icap-seo'); ?></h3>
                <p class="description"><?php esc_html_e('Pages visitors and search engines hit that don\'t exist on your site. Fix the ones worth fixing by turning them into a redirect above.', 'icap-seo'); ?></p>
                <?php if (empty($log_404)) : ?>
                    <p class="description"><?php esc_html_e('No 404s logged yet.', 'icap-seo'); ?></p>
                <?php else : ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <?php foreach ($log_404_columns as $log_404_column_key => $log_404_column_meta) :
                                    icap_seo_render_sortable_th(
                                        $log_404_column_meta['label'],
                                        $log_404_orderby === $log_404_column_key,
                                        $log_404_order,
                                        $log_404_column_meta['desc_first'],
                                        $log_404_sort_link($log_404_column_key, $log_404_column_meta['desc_first'])
                                    );
                                endforeach; ?>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($log_404 as $log_row) : ?>
                                <?php
                                if (!is_array($log_row)) {
                                    continue;
                                }
                                $log_path_value = (string) ($log_row['path'] ?? '');
                                $log_hits_value = (int) ($log_row['hits'] ?? 0);
                                $log_last_seen_value = (string) ($log_row['last_seen'] ?? '');
                                $log_referrer_value = (string) ($log_row['referrer'] ?? '');
                                $create_redirect_url = add_query_arg(
                                    [
                                        'page' => 'icap-seo',
                                        'tab' => 'redirects',
                                        'prefill_source' => $log_path_value,
                                    ],
                                    admin_url('admin.php')
                                );
                                ?>
                                <tr>
                                    <td><code><?php echo esc_html($log_path_value); ?></code></td>
                                    <td><?php echo esc_html((string) $log_hits_value); ?></td>
                                    <td><?php echo esc_html($log_last_seen_value); ?></td>
                                    <td><?php echo $log_referrer_value !== '' ? esc_html($log_referrer_value) : '&mdash;'; ?></td>
                                    <td>
                                        <a href="<?php echo esc_url($create_redirect_url); ?>#icap-seo-redirect-source" class="button button-small"><?php esc_html_e('Create redirect', 'icap-seo'); ?></a>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
                                            <input type="hidden" name="action" value="icap_seo_dismiss_404">
                                            <input type="hidden" name="404_path" value="<?php echo esc_attr($log_path_value); ?>">
                                            <?php wp_nonce_field('icap_seo_dismiss_404'); ?>
                                            <button type="submit" class="button button-small button-link-delete"><?php esc_html_e('Dismiss', 'icap-seo'); ?></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        <?php elseif ($active_tab === 'local-seo') : ?>
            <h2 class="icap-seo-tab-heading"><span class="icap-seo-heading-icon" aria-hidden="true"><?php echo wp_kses($tab_icons['local-seo'], $tab_icon_allowed_html); ?></span><?php esc_html_e('Local SEO', 'icap-seo'); ?></h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-local-business-form">
                <input type="hidden" name="action" value="icap_seo_save_local_business">
                <?php wp_nonce_field('icap_seo_save_local_business'); ?>
                <div class="icap-seo-panel">
                    <h3><?php esc_html_e('Business details', 'icap-seo'); ?></h3>
                    <p class="description"><?php esc_html_e('For businesses with a physical location or local service area. Fill this in to add LocalBusiness structured data to every page, so Google can build a Maps/Knowledge Panel listing from it. Leave it blank if this doesn\'t apply to your site - nothing is output until a business name and address are set.', 'icap-seo'); ?></p>
                    <table class="form-table" role="presentation">
                        <tbody>
                            <tr>
                                <th scope="row"><label for="icap-seo-business-name"><?php esc_html_e('Business name', 'icap-seo'); ?></label></th>
                                <td><input id="icap-seo-business-name" name="business_name" type="text" class="regular-text" value="<?php echo esc_attr((string) ($local_business['business_name'] ?? '')); ?>"></td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="icap-seo-business-type"><?php esc_html_e('Business type', 'icap-seo'); ?></label></th>
                                <td>
                                    <select id="icap-seo-business-type" name="business_type">
                                        <?php foreach ($local_business_types as $type_option) : ?>
                                            <option value="<?php echo esc_attr($type_option); ?>" <?php selected((string) ($local_business['business_type'] ?? 'LocalBusiness'), $type_option); ?>><?php echo esc_html($type_option); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="icap-seo-street-address"><?php esc_html_e('Street address', 'icap-seo'); ?></label></th>
                                <td><input id="icap-seo-street-address" name="street_address" type="text" class="regular-text" value="<?php echo esc_attr((string) ($local_business['street_address'] ?? '')); ?>"></td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="icap-seo-city"><?php esc_html_e('City', 'icap-seo'); ?></label></th>
                                <td><input id="icap-seo-city" name="city" type="text" class="regular-text" value="<?php echo esc_attr((string) ($local_business['city'] ?? '')); ?>"></td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="icap-seo-region"><?php esc_html_e('State / Region', 'icap-seo'); ?></label></th>
                                <td><input id="icap-seo-region" name="region" type="text" class="regular-text" value="<?php echo esc_attr((string) ($local_business['region'] ?? '')); ?>"></td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="icap-seo-postal-code"><?php esc_html_e('Postal code', 'icap-seo'); ?></label></th>
                                <td><input id="icap-seo-postal-code" name="postal_code" type="text" class="regular-text" value="<?php echo esc_attr((string) ($local_business['postal_code'] ?? '')); ?>"></td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="icap-seo-country"><?php esc_html_e('Country', 'icap-seo'); ?></label></th>
                                <td><input id="icap-seo-country" name="country" type="text" class="regular-text" placeholder="US" value="<?php echo esc_attr((string) ($local_business['country'] ?? '')); ?>">
                                    <p class="description"><?php esc_html_e('Two-letter country code, e.g. US, GB, CA.', 'icap-seo'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="icap-seo-phone"><?php esc_html_e('Phone', 'icap-seo'); ?></label></th>
                                <td><input id="icap-seo-phone" name="phone" type="text" class="regular-text" value="<?php echo esc_attr((string) ($local_business['phone'] ?? '')); ?>"></td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="icap-seo-price-range"><?php esc_html_e('Price range', 'icap-seo'); ?></label></th>
                                <td><input id="icap-seo-price-range" name="price_range" type="text" class="regular-text" placeholder="$$" value="<?php echo esc_attr((string) ($local_business['price_range'] ?? '')); ?>">
                                    <p class="description"><?php esc_html_e('Optional, e.g. $, $$, $$$.', 'icap-seo'); ?></p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="icap-seo-panel">
                    <h3><?php esc_html_e('Hours', 'icap-seo'); ?></h3>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Day', 'icap-seo'); ?></th>
                                <th><?php esc_html_e('Closed', 'icap-seo'); ?></th>
                                <th><?php esc_html_e('Opens', 'icap-seo'); ?></th>
                                <th><?php esc_html_e('Closes', 'icap-seo'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($local_business_days as $day_key) : ?>
                                <?php $day_hours = $local_business['hours'][$day_key] ?? ['closed' => false, 'opens' => '', 'closes' => '']; ?>
                                <tr>
                                    <td><?php echo esc_html(ucfirst($day_key)); ?></td>
                                    <td><input type="checkbox" name="hours[<?php echo esc_attr($day_key); ?>][closed]" value="1" <?php checked(!empty($day_hours['closed'])); ?>></td>
                                    <td><input type="time" name="hours[<?php echo esc_attr($day_key); ?>][opens]" value="<?php echo esc_attr((string) ($day_hours['opens'] ?? '')); ?>"></td>
                                    <td><input type="time" name="hours[<?php echo esc_attr($day_key); ?>][closes]" value="<?php echo esc_attr((string) ($day_hours['closes'] ?? '')); ?>"></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <p>
                        <button type="submit" class="button button-primary"><?php esc_html_e('Save Business Info', 'icap-seo'); ?></button>
                    </p>
                </div>
            </form>
        <?php else : ?>
            <?php
            $overview_is_connected = $connection_settings['site_id'] !== '' && $connection_settings['site_token'] !== '';
            $overview_scan_tier_value = '';
            if (isset($scan_status_data['scan_tier']) && is_string($scan_status_data['scan_tier'])) {
                $overview_scan_tier_value = sanitize_text_field($scan_status_data['scan_tier']);
            }
            if ($overview_scan_tier_value === '' && $latest_scores_scan_tier !== '') {
                $overview_scan_tier_value = $latest_scores_scan_tier;
            }
            $overview_latest_scan_id_display = $connection_settings['last_scan_id'];
            if (isset($scan_status_data['scan_id']) && is_string($scan_status_data['scan_id'])) {
                $overview_latest_scan_id_display = sanitize_text_field($scan_status_data['scan_id']);
            } elseif ($overview_latest_scan_id_display === '' && $latest_scores_scan_id !== '') {
                $overview_latest_scan_id_display = $latest_scores_scan_id;
            }
            $overview_is_premium = $service_is_premium;
            $overview_ai_credits_remaining = ICap_SEO_Service_Client::normalize_credit_amount($connection_settings['ai_credits_remaining'] ?? 0);
            // Out of credits once the balance can't cover the smallest possible charge.
            $overview_ai_credit_minimum = max(0.0001, (float) ($ai_credit_pricing['minimum_credits'] ?? 1));
            $overview_ai_credits_exhausted = $overview_is_premium && $overview_ai_credits_remaining < $overview_ai_credit_minimum;
            $overview_ai_actions_left = icap_seo_ai_actions_left($ai_credit_pricing, $overview_ai_credits_remaining);

            $overview_score_percent = null;
            if (!empty($score_snapshot['score']) && preg_match('/(\d+)\s*\/\s*100/', (string) $score_snapshot['score'], $overview_score_match)) {
                $overview_score_percent = max(0, min(100, (int) $overview_score_match[1]));
            }
            $overview_score_color = $overview_score_percent !== null ? icap_seo_score_text_color($overview_score_percent) : '#8c8f94';
            $overview_score_fill = $overview_score_percent ?? 0;
            $overview_score_gradient = $overview_score_percent !== null ? icap_seo_score_gradient($overview_score_fill) : '#e5e5e5';
            $overview_score_display = $overview_score_percent !== null ? (string) $overview_score_percent : __('Pending', 'icap-seo');

            $overview_ai_credit_fill = $overview_is_premium ? (int) max(0, min(100, round($overview_ai_credits_remaining))) : 0;
            $overview_ai_credit_color = $overview_is_premium ? icap_seo_meter_color($overview_ai_credit_fill, 0, 100) : '#dcdcde';

            $overview_scored_items_count = count(array_filter(array_column($content_scores, 'icap_score_numeric'), 'is_numeric'));

            // Site-wide environment/config checks - local get_option() reads, no backend
            // scan or page fetch involved. Distinct from the per-page 38-check catalog,
            // which the backend emits; these are checked entirely client-side.
            $overview_permalink_structure_ok = (string) get_option('permalink_structure', '') !== '';
            $overview_rss_shows_full_text = (int) get_option('rss_use_excerpt', 0) === 0;
            $overview_site_health_ok = $overview_permalink_structure_ok && !$overview_rss_shows_full_text;
            ?>
            <h2 class="icap-seo-tab-heading"><span class="icap-seo-heading-icon" aria-hidden="true"><?php echo wp_kses($tab_icons['overview'], $tab_icon_allowed_html); ?></span><?php esc_html_e('Overview', 'icap-seo'); ?></h2>

            <?php if (isset($google_connection_status['status']) && $google_connection_status['status'] === 'revoked') : ?>
                <?php
                $google_reconnect_url = add_query_arg(['page' => 'icap-seo', 'tab' => 'account'], admin_url('admin.php'));
                ?>
                <p class="notice notice-warning inline" style="padding:8px 12px; margin-bottom:16px;">
                    <?php
                    echo wp_kses(
                        sprintf(
                            /* translators: %s: link to the Account tab */
                            __('Your Google Search Console connection was revoked. Content scores will keep working, but real indexing status won\'t update until you reconnect it in %s.', 'icap-seo'),
                            '<a href="' . esc_url($google_reconnect_url) . '">' . esc_html__('Account', 'icap-seo') . '</a>'
                        ),
                        ['a' => ['href' => []]]
                    );
                    ?>
                </p>
            <?php endif; ?>

            <div class="icap-seo-cards">
                <div class="icap-seo-card icap-seo-card--icon">
                    <div class="icap-seo-card-icon icap-seo-status-icon icap-seo-status-icon--<?php echo $overview_is_connected ? 'connected' : 'disconnected'; ?>" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 2v4M15 2v4M7.5 8h9a1.5 1.5 0 0 1 1.5 1.5V11a6 6 0 0 1-6 6h0a6 6 0 0 1-6-6V9.5A1.5 1.5 0 0 1 7.5 8Z"/><path d="M12 17v3M9 22h6"/></svg>
                    </div>
                    <div class="icap-seo-card-text">
                        <h3><?php esc_html_e('Connection Status', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html($overview_is_connected ? __('Connected', 'icap-seo') : __('Not Connected', 'icap-seo')); ?></p>
                        <?php if (!$overview_is_connected) : ?>
                            <?php icap_seo_render_connect_button(false); ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="icap-seo-card icap-seo-card--icon">
                    <div class="icap-seo-card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.35-4.35"/></svg>
                    </div>
                    <div class="icap-seo-card-text">
                        <h3><?php esc_html_e('Search Console', 'icap-seo'); ?></h3>
                        <?php
                        $overview_google_status = isset($google_connection_status['status']) ? (string) $google_connection_status['status'] : 'not_connected';
                        if ($overview_google_status === 'connected') {
                            $overview_google_value = __('Connected', 'icap-seo');
                            $overview_google_value_class = '';
                        } elseif ($overview_google_status === 'revoked') {
                            $overview_google_value = __('Revoked — reconnect', 'icap-seo');
                            $overview_google_value_class = ' icap-seo-card-value--muted';
                        } elseif ($overview_google_status === 'error') {
                            $overview_google_value = __('Needs attention', 'icap-seo');
                            $overview_google_value_class = ' icap-seo-card-value--muted';
                        } else {
                            $overview_google_value = __('Not connected', 'icap-seo');
                            $overview_google_value_class = ' icap-seo-card-value--muted';
                        }
                        ?>
                        <p class="icap-seo-card-value<?php echo esc_attr($overview_google_value_class); ?>"><?php echo esc_html($overview_google_value); ?></p>
                        <?php if ($overview_google_status !== 'connected') : ?>
                            <?php icap_seo_render_connect_button($overview_is_connected); ?>
                        <?php else : ?>
                            <?php
                            // Site-wide totals computed client-side from the already-fetched
                            // content-scores rows, not a separate API call. Only pages with
                            // real position data count toward the average - a page with no
                            // data yet must not drag the average toward zero.
                            $overview_google_total_clicks = 0;
                            $overview_google_position_sum = 0.0;
                            $overview_google_position_count = 0;
                            foreach ($content_scores as $overview_google_row) {
                                if (isset($overview_google_row['google_clicks']) && $overview_google_row['google_clicks'] !== null) {
                                    $overview_google_total_clicks += (int) $overview_google_row['google_clicks'];
                                }
                                if (isset($overview_google_row['google_position']) && $overview_google_row['google_position'] !== null) {
                                    $overview_google_position_sum += (float) $overview_google_row['google_position'];
                                    $overview_google_position_count++;
                                }
                            }
                            ?>
                            <?php if ($overview_google_position_count > 0) : ?>
                                <p class="icap-seo-card-subtext">
                                    <?php
                                    echo esc_html(
                                        sprintf(
                                            /* translators: 1: total clicks across all scored pages in the last 28 days, 2: average search position across pages with data */
                                            __('%1$d clicks (28d), avg position %2$s', 'icap-seo'),
                                            $overview_google_total_clicks,
                                            number_format($overview_google_position_sum / $overview_google_position_count, 1)
                                        )
                                    );
                                    ?>
                                </p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="icap-seo-card icap-seo-card--icon">
                    <div class="icap-seo-card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V10M12 20V4M20 20v-7"/></svg>
                    </div>
                    <div class="icap-seo-card-text">
                        <h3><?php esc_html_e('Google Analytics', 'icap-seo'); ?></h3>
                        <?php
                        $overview_analytics_scope_granted = in_array(
                            'https://www.googleapis.com/auth/analytics.readonly',
                            $google_connection_status['granted_scopes'] ?? [],
                            true
                        );
                        $overview_analytics_property_set = !empty($google_connection_status['analytics_property_id']);
                        $overview_analytics_is_connected = $overview_google_status === 'connected' && $overview_analytics_scope_granted && $overview_analytics_property_set;
                        if ($overview_analytics_is_connected) {
                            $overview_analytics_value = __('Connected', 'icap-seo');
                            $overview_analytics_value_class = '';
                        } else {
                            $overview_analytics_value = __('Not connected', 'icap-seo');
                            $overview_analytics_value_class = ' icap-seo-card-value--muted';
                        }
                        ?>
                        <p class="icap-seo-card-value<?php echo esc_attr($overview_analytics_value_class); ?>"><?php echo esc_html($overview_analytics_value); ?></p>
                        <?php if ($overview_analytics_is_connected) : ?>
                            <?php
                            // Same client-side aggregation approach as the Search Console
                            // card above - no separate API call, just summed from the
                            // content-scores rows already fetched for this page load.
                            $overview_analytics_total_sessions = 0;
                            $overview_analytics_engagement_sum = 0.0;
                            $overview_analytics_engagement_count = 0;
                            foreach ($content_scores as $overview_analytics_row) {
                                if (isset($overview_analytics_row['google_sessions']) && $overview_analytics_row['google_sessions'] !== null) {
                                    $overview_analytics_total_sessions += (int) $overview_analytics_row['google_sessions'];
                                }
                                if (isset($overview_analytics_row['google_engagement_rate']) && $overview_analytics_row['google_engagement_rate'] !== null) {
                                    $overview_analytics_engagement_sum += (float) $overview_analytics_row['google_engagement_rate'];
                                    $overview_analytics_engagement_count++;
                                }
                            }
                            ?>
                            <?php if ($overview_analytics_engagement_count > 0) : ?>
                                <p class="icap-seo-card-subtext">
                                    <?php
                                    echo esc_html(
                                        sprintf(
                                            /* translators: 1: total sessions across all scored pages in the last 28 days, 2: average engagement rate percentage across pages with data */
                                            __('%1$d sessions (28d), %2$s%% avg engagement', 'icap-seo'),
                                            $overview_analytics_total_sessions,
                                            number_format(($overview_analytics_engagement_sum / $overview_analytics_engagement_count) * 100, 1)
                                        )
                                    );
                                    ?>
                                </p>
                            <?php endif; ?>
                        <?php else : ?>
                            <?php icap_seo_render_connect_button($overview_is_connected); ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="icap-seo-card icap-seo-card--icon">
                    <div class="icap-seo-card-icon icap-seo-status-icon icap-seo-status-icon--<?php echo $overview_site_health_ok ? 'connected' : 'disconnected'; ?>" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6.5 12 3l8 3.5-8 3.5-8-3.5Z"/><path d="M4 12l8 3.5 8-3.5M4 17.5l8 3.5 8-3.5"/></svg>
                    </div>
                    <div class="icap-seo-card-text">
                        <h3><?php esc_html_e('Site Health', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value<?php echo $overview_site_health_ok ? '' : ' icap-seo-card-value--muted'; ?>"><?php echo esc_html($overview_site_health_ok ? __('Good', 'icap-seo') : __('Needs attention', 'icap-seo')); ?></p>
                        <?php if (!$overview_permalink_structure_ok) : ?>
                            <p class="icap-seo-card-subtext">
                                <?php
                                echo wp_kses(
                                    sprintf(
                                        /* translators: %s: link to WordPress's own Permalinks settings screen */
                                        __('Plain permalinks (?p=123) hurt SEO — %s', 'icap-seo'),
                                        '<a href="' . esc_url(admin_url('options-permalink.php')) . '">' . esc_html__('set a pretty permalink structure', 'icap-seo') . '</a>'
                                    ),
                                    ['a' => ['href' => []]]
                                );
                                ?>
                            </p>
                        <?php endif; ?>
                        <?php if ($overview_rss_shows_full_text) : ?>
                            <p class="icap-seo-card-subtext">
                                <?php
                                echo wp_kses(
                                    sprintf(
                                        /* translators: %s: link to WordPress's own Reading settings screen */
                                        __('Your RSS feed publishes full post content, which content-scraping sites can republish — %s', 'icap-seo'),
                                        '<a href="' . esc_url(admin_url('options-reading.php')) . '">' . esc_html__('switch feeds to a summary', 'icap-seo') . '</a>'
                                    ),
                                    ['a' => ['href' => []]]
                                );
                                ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="icap-seo-card icap-seo-card--icon">
                    <div class="icap-seo-card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l3 2"/><path d="M9 2h6"/></svg>
                    </div>
                    <div class="icap-seo-card-text">
                        <h3><?php esc_html_e('Last Scan', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html($score_snapshot['last_scan'] ?? __('Not available', 'icap-seo')); ?></p>
                        <?php if ($overview_latest_scan_id_display !== '') : ?>
                            <p class="icap-seo-card-subtext"><?php esc_html_e('ID:', 'icap-seo'); ?> <span class="icap-seo-card-subtext-value"><?php echo esc_html($overview_latest_scan_id_display); ?></span></p>
                        <?php endif; ?>
                        <?php if ($overview_scan_tier_value !== '') : ?>
                            <p class="icap-seo-card-subtext"><?php esc_html_e('Tier:', 'icap-seo'); ?> <span class="icap-seo-card-subtext-value"><?php echo esc_html($overview_scan_tier_value); ?></span></p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="icap-seo-card icap-seo-card--icon">
                    <div class="icap-seo-card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6.5 12 3l8 3.5-8 3.5-8-3.5Z"/><path d="M4 12l8 3.5 8-3.5M4 17.5l8 3.5 8-3.5"/></svg>
                    </div>
                    <div class="icap-seo-card-text">
                        <h3><?php esc_html_e('Scored Content Items', 'icap-seo'); ?></h3>
                        <p class="icap-seo-card-value"><?php echo esc_html((string) $overview_scored_items_count); ?></p>
                    </div>
                </div>
                <div class="icap-seo-card icap-seo-card--meter">
                    <h3><?php esc_html_e('Overall SEO Score', 'icap-seo'); ?></h3>
                    <?php if ($overview_is_premium || $overview_score_percent !== null) : ?>
                        <div class="icap-seo-meter" style="background: <?php echo esc_attr($overview_score_gradient); ?>;">
                            <div class="icap-seo-meter-inner">
                                <span class="icap-seo-meter-value" style="color: <?php echo esc_attr($overview_score_color); ?>;"><?php echo esc_html($overview_score_display); ?><?php if ($overview_score_percent !== null) : ?><span class="icap-seo-meter-suffix">/100</span><?php endif; ?></span>
                            </div>
                        </div>
                    <?php else : ?>
                        <p class="icap-seo-card-value icap-seo-card-value--muted"><?php esc_html_e('Run Check all pages in Content Scores', 'icap-seo'); ?></p>
                    <?php endif; ?>
                </div>
                <div class="icap-seo-card icap-seo-card--meter">
                    <h3><?php esc_html_e('AI Credits Remaining', 'icap-seo'); ?></h3>
                    <?php if ($overview_is_premium) : ?>
                        <div class="icap-seo-meter" style="background: conic-gradient(<?php echo esc_attr($overview_ai_credit_color); ?> 0% <?php echo esc_attr((string) $overview_ai_credit_fill); ?>%, #e5e5e5 <?php echo esc_attr((string) $overview_ai_credit_fill); ?>% 100%);">
                            <div class="icap-seo-meter-inner">
                                <span class="icap-seo-meter-value"><?php echo esc_html(icap_seo_format_credits($overview_ai_credits_remaining)); ?></span>
                            </div>
                        </div>
                        <?php if ($overview_ai_actions_left !== null && !$overview_ai_credits_exhausted) : ?>
                            <p class="description">
                                <?php
                                /* translators: %s: approximate number of AI actions */
                                echo esc_html(sprintf(_n('About %s AI action left', 'About %s AI actions left', $overview_ai_actions_left, 'icap-seo'), number_format_i18n($overview_ai_actions_left)));
                                ?>
                            </p>
                        <?php endif; ?>
                    <?php else : ?>
                        <p class="icap-seo-card-value icap-seo-card-value--muted"><?php esc_html_e('Requires Premium', 'icap-seo'); ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($overview_is_premium) : ?>
                <div class="icap-seo-panel icap-seo-overview-actions">
                    <?php if ($overview_ai_credits_exhausted) : ?>
                        <p class="notice notice-warning inline" style="padding:8px 12px;">
                            <?php esc_html_e('AI content generation is paused — this site is out of AI credits.', 'icap-seo'); ?>
                        </p>
                    <?php endif; ?>
                    <?php
                    $overview_scan_progress = $this->service_client->get_scan_continuation_progress();
                    ?>
                    <?php
                    $overview_scan_retry = $overview_scan_progress === null ? $this->service_client->get_full_scan_retry() : null;
                    ?>
                    <?php if ($overview_scan_retry !== null) : ?>
                        <p class="notice notice-warning inline" style="padding:8px 12px;">
                            <?php
                            echo esc_html(sprintf(
                                /* translators: %s: time of the next automatic attempt, in the site's time zone */
                                __('Your site was busy when the last full scan started. It will try again automatically at %s.', 'icap-seo'),
                                wp_date(get_option('time_format'), $overview_scan_retry['next'])
                            ));
                            ?>
                        </p>
                    <?php endif; ?>
                    <?php if ($overview_scan_progress !== null) : ?>
                        <p class="notice notice-info inline icap-seo-scan-continuation" style="padding:8px 12px;"
                            data-remaining="<?php echo esc_attr((string) $overview_scan_progress['remaining']); ?>"
                            data-done-label="<?php esc_attr_e('Full scan finished. Reload the page to see every score.', 'icap-seo'); ?>"
                            data-progress-label="<?php
                                /* translators: 1: pages scanned so far, 2: total pages in this scan */
                                esc_attr_e('Full scan in progress: %1$d of %2$d pages scanned. The rest are checked in the background, a few at a time, and their scores appear as each batch finishes. Keeping this page open speeds it up.', 'icap-seo');
                            ?>">
                            <?php
                            echo esc_html(sprintf(
                                /* translators: 1: pages scanned so far, 2: total pages in this scan */
                                __('Full scan in progress: %1$d of %2$d pages scanned. The rest are checked in the background, a few at a time, and their scores appear as each batch finishes. Keeping this page open speeds it up.', 'icap-seo'),
                                $overview_scan_progress['scanned'],
                                $overview_scan_progress['total']
                            ));
                            ?>
                        </p>
                    <?php endif; ?>
                    <div class="icap-seo-actions">
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="icap-seo-async-scan-form">
                            <input type="hidden" name="action" value="icap_seo_trigger_scan">
                            <?php wp_nonce_field('icap_seo_trigger_scan'); ?>
                            <button type="submit" class="button button-primary"><?php esc_html_e('Trigger Full Scan', 'icap-seo'); ?></button>
                            <div class="icap-seo-scan-progress" data-scanning-label="<?php esc_attr_e('Scanning your site…', 'icap-seo'); ?>">
                                <span class="icap-seo-scan-progress-track"></span>
                                <span class="icap-seo-scan-progress-label"></span>
                            </div>
                        </form>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="icap_seo_start_ai_credit_checkout">
                            <input type="hidden" name="credit_pack" value="starter">
                            <?php wp_nonce_field('icap_seo_start_ai_credit_checkout'); ?>
                            <button type="submit" class="button<?php echo $overview_ai_credits_exhausted ? ' button-primary' : ''; ?>">
                                <?php esc_html_e('Add 25 credits — $4.99', 'icap-seo'); ?>
                            </button>
                        </form>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="icap_seo_start_ai_credit_checkout">
                            <input type="hidden" name="credit_pack" value="standard">
                            <?php wp_nonce_field('icap_seo_start_ai_credit_checkout'); ?>
                            <button type="submit" class="button">
                                <?php esc_html_e('Add 100 credits — $19.95', 'icap-seo'); ?>
                            </button>
                        </form>
                    </div>
                </div>
            <?php else : ?>
                <?php icap_seo_render_premium_panel(__('Premium improves your pages with AI, with 25 AI credits a year on the annual plan, and adds scans, broken-link, and reachability checks from outside your site. The 36 on-site checks, your site-wide score, and the Google reports are free.', 'icap-seo'), $overview_is_connected); ?>
            <?php endif; ?>

            <div class="icap-seo-feature-summary">
                <p><?php esc_html_e('iCap SEO checks your pages — 36 checks run on this site, plus 3 that only the iCap SEO scan service can run from outside it — and fixes most of what it finds, with one click or with a preview you approve first.', 'icap-seo'); ?></p>
                <ul>
                    <li><?php esc_html_e('Baseline on-page audit — title tags, meta descriptions, headings, paragraphs, content depth', 'icap-seo'); ?> <em>(<?php esc_html_e('Free, runs on this site', 'icap-seo'); ?>)</em></li>
                    <li><?php esc_html_e('Image checks — alt text, dimensions, lazy loading', 'icap-seo'); ?> <em>(<?php esc_html_e('Free, runs on this site', 'icap-seo'); ?>)</em></li>
                    <li><?php esc_html_e('Crawlability — HTTPS, robots.txt, noindex and other robots meta rules, canonical URLs, security headers', 'icap-seo'); ?> <em>(<?php esc_html_e('Free, runs on this site', 'icap-seo'); ?>)</em></li>
                    <li><?php esc_html_e('Content quality & readability — depth, reading ease, long sentences, transitions, passive voice', 'icap-seo'); ?> <em>(<?php esc_html_e('Free, runs on this site', 'icap-seo'); ?>)</em></li>
                    <li><?php esc_html_e('Structured data — JSON-LD presence, @type, and required properties', 'icap-seo'); ?> <em>(<?php esc_html_e('Free, runs on this site', 'icap-seo'); ?>)</em></li>
                    <li><?php esc_html_e('Links — internal links, external references, internal nofollow', 'icap-seo'); ?> <em>(<?php esc_html_e('Free, runs on this site', 'icap-seo'); ?>)</em></li>
                    <li><?php esc_html_e('Google Search Console and Google Analytics reports — search performance, traffic, and keywords', 'icap-seo'); ?> <em>(<?php esc_html_e('Free with registration', 'icap-seo'); ?>)</em></li>
                    <li><?php esc_html_e('Site-wide score from checking all pages on this site', 'icap-seo'); ?> <em>(<?php esc_html_e('Free, runs on this site', 'icap-seo'); ?>)</em></li>
                    <li><?php esc_html_e('Broken-link check for any page, when you click Check links', 'icap-seo'); ?> <em>(<?php esc_html_e('Free, runs on this site', 'icap-seo'); ?>)</em></li>
                    <li><?php esc_html_e('Scans run from the iCap SEO service, from outside your site', 'icap-seo'); ?> <em>(<?php esc_html_e('Premium', 'icap-seo'); ?>)</em></li>
                    <li><?php esc_html_e('Page reachability and broken internal and external links, checked by crawling from outside your site', 'icap-seo'); ?> <em>(<?php esc_html_e('Premium', 'icap-seo'); ?>)</em></li>
                    <li><?php esc_html_e('AI Improvements — titles, descriptions, headings, alt text, internal links, expanded content, and rewrites, with 25 AI credits a year on the annual plan', 'icap-seo'); ?> <em>(<?php esc_html_e('Premium', 'icap-seo'); ?>)</em></li>
                </ul>
                <p><?php esc_html_e('Also included, free, outside the 38-check catalog: social sharing previews (Open Graph, X Cards), a redirect manager with a 404 log, optional IndexNow pings (off by default), an llms.txt file for AI assistants, and LocalBusiness structured data for businesses with a physical location.', 'icap-seo'); ?></p>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals ?>
