<?php
/**
 * Plugin Name: Applimade Availability Beacon
 * Description: Displays a fresh, public-safe availability beacon powered by the Applimade Growth Engine.
 * Version: 0.1.2
 * Author: Applimade LLC
 * License: GPL-2.0-or-later
 */

defined('ABSPATH') || exit;

final class Applimade_Availability_Beacon {
    const OPTION = 'applimade_availability_beacon_settings';
    const CACHE_PREFIX = 'applimade_availability_';

    public static function boot() {
        add_action('admin_menu', [__CLASS__, 'admin_menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_shortcode('applimade_availability', [__CLASS__, 'shortcode']);
        add_shortcode('applimade_availability_badge', [__CLASS__, 'badge_shortcode']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'styles']);
    }

    public static function defaults() {
        return [
            'api_base_url' => 'https://api.applimade.com',
            'tenant_id' => '',
            'phone' => '',
            'cta_label' => 'Call to schedule a private tour',
            'show_rates' => '0',
        ];
    }

    public static function settings() {
        return wp_parse_args((array) get_option(self::OPTION, []), self::defaults());
    }

    public static function admin_menu() {
        add_options_page('Applimade Availability', 'Applimade Availability', 'manage_options', 'applimade-availability', [__CLASS__, 'settings_page']);
    }

    public static function register_settings() {
        register_setting('applimade_availability', self::OPTION, [
            'type' => 'array',
            'sanitize_callback' => [__CLASS__, 'sanitize_settings'],
            'default' => self::defaults(),
        ]);
        add_settings_section('applimade_availability_main', 'Availability beacon', '__return_false', 'applimade-availability');
        foreach ([
            'api_base_url' => ['API base URL', 'url'],
            'tenant_id' => ['Applimade tenant ID', 'text'],
            'phone' => ['Tour phone number', 'text'],
            'cta_label' => ['Call-to-action label', 'text'],
        ] as $key => $field) {
            add_settings_field($key, $field[0], [__CLASS__, 'field'], 'applimade-availability', 'applimade_availability_main', ['key' => $key, 'type' => $field[1]]);
        }
        add_settings_field('show_rates', 'Show public rates', [__CLASS__, 'checkbox'], 'applimade-availability', 'applimade_availability_main');
    }

    public static function sanitize_settings($input) {
        $defaults = self::defaults();
        return [
            'api_base_url' => esc_url_raw($input['api_base_url'] ?? $defaults['api_base_url']),
            'tenant_id' => sanitize_key($input['tenant_id'] ?? ''),
            'phone' => sanitize_text_field($input['phone'] ?? ''),
            'cta_label' => sanitize_text_field($input['cta_label'] ?? $defaults['cta_label']),
            'show_rates' => !empty($input['show_rates']) ? '1' : '0',
        ];
    }

    public static function field($args) {
        $settings = self::settings();
        printf('<input class="regular-text" type="%1$s" name="%2$s[%3$s]" value="%4$s" />', esc_attr($args['type']), esc_attr(self::OPTION), esc_attr($args['key']), esc_attr($settings[$args['key']]));
    }

    public static function checkbox() {
        $settings = self::settings();
        printf('<label><input type="checkbox" name="%s[show_rates]" value="1" %s /> Display rates only when the operator has approved them.</label>', esc_attr(self::OPTION), checked($settings['show_rates'], '1', false));
    }

    public static function settings_page() {
        if (!current_user_can('manage_options')) return;
        echo '<div class="wrap"><h1>Applimade Availability Beacon</h1><p>Configure the shared availability endpoint. Do not enter resident names, medical records, or private care notes.</p><form method="post" action="options.php">';
        settings_fields('applimade_availability');
        do_settings_sections('applimade-availability');
        submit_button('Save settings');
        echo '</form><hr><p>Place <code>[applimade_availability]</code> on the page where the public beacon should appear.</p></div>';
    }

    public static function fetch() {
        $settings = self::settings();
        if (!$settings['tenant_id'] || !$settings['api_base_url']) return null;
        $cache_key = self::CACHE_PREFIX . md5($settings['api_base_url'] . '|' . $settings['tenant_id']);
        $cached = get_transient($cache_key);
        if ($cached !== false) return $cached;
        $url = trailingslashit($settings['api_base_url']) . 'public/tenants/' . rawurlencode($settings['tenant_id']) . '/availability';
        $response = wp_remote_get($url, ['timeout' => 5, 'headers' => ['Accept' => 'application/json']]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return null;
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data)) return null;
        set_transient($cache_key, $data, 5 * MINUTE_IN_SECONDS);
        return $data;
    }

    public static function styles() {
        wp_register_style('applimade-availability-beacon', false, [], '0.1.0');
        wp_enqueue_style('applimade-availability-beacon');
        wp_add_inline_style('applimade-availability-beacon', '.applimade-beacon{border:1px solid #d9d4cc;border-radius:14px;padding:24px;background:#fffaf4;color:#243b36}.applimade-beacon h2{margin:0 0 8px}.applimade-beacon p{margin:8px 0}.applimade-beacon__cta{display:inline-block;margin-top:14px;padding:12px 18px;border-radius:999px;background:#0097b2;color:#fff;text-decoration:none;font-weight:700}.applimade-beacon__meta{font-size:.85em;color:#6b716d}.applimade-availability-badge{display:inline-flex;align-items:center;gap:8px;border:1px solid #b9dfe7;border-radius:999px;padding:8px 13px;background:#eefafd;color:#174c57;font-size:.92em;font-weight:700}.applimade-availability-badge__dot{width:8px;height:8px;border-radius:50%;background:#0097b2;display:inline-block}.applimade-availability-badge--unknown{border-color:#d9d4cc;background:#fffaf4;color:#5d625e}.applimade-availability-badge--unknown .applimade-availability-badge__dot{background:#9b8d7a}');
    }

    public static function shortcode($atts) {
        $settings = self::settings();
        $data = self::fetch();
        if (!$data || ($data['availabilityStatus'] ?? '') !== 'current' || empty($data['availableBedCount'])) {
            return '<section class="applimade-beacon"><h2>Ask about current availability</h2><p>Call to learn whether this home may be a fit and schedule a private tour.</p>' . self::cta($settings) . '</section>';
        }
        $count = absint($data['availableBedCount']);
        $html = '<section class="applimade-beacon"><h2>' . esc_html($count . ' ' . ($count === 1 ? 'bed' : 'beds') . ' currently available') . '</h2><p>Ask about care fit, room details, and tour availability.</p><div class="applimade-beacon__beds">';
        foreach ((array) ($data['beds'] ?? []) as $bed) {
            $html .= '<article><strong>' . esc_html($bed['label'] ?? 'Available room') . '</strong>';
            if (!empty($bed['roomType'])) $html .= '<p>' . esc_html($bed['roomType']) . '</p>';
            if (!empty($bed['publicNotes'])) $html .= '<p>' . esc_html($bed['publicNotes']) . '</p>';
            if ($settings['show_rates'] === '1' && (isset($bed['monthlyRateMin']) || isset($bed['monthlyRateMax']))) $html .= '<p>' . esc_html('$' . ($bed['monthlyRateMin'] ?? '—') . '–$' . ($bed['monthlyRateMax'] ?? '—') . '/month') . '</p>';
            $html .= '</article>';
        }
        $updated_at = !empty($data['updatedAt']) ? strtotime($data['updatedAt']) : false;
        $freshness_label = $updated_at ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $updated_at) : 'recently';
        $html .= '</div><p class="applimade-beacon__meta">Availability last updated ' . esc_html($freshness_label) . '.</p>' . self::cta($settings) . '</section>';
        return $html;
    }

    public static function badge_shortcode() {
        $data = self::fetch();
        if (!$data || ($data['availabilityStatus'] ?? '') !== 'current' || empty($data['availableBedCount'])) {
            return '<span class="applimade-availability-badge applimade-availability-badge--unknown"><span class="applimade-availability-badge__dot"></span>Ask about current availability</span>';
        }
        $count = absint($data['availableBedCount']);
        return '<span class="applimade-availability-badge"><span class="applimade-availability-badge__dot"></span>' . esc_html($count . ' ' . ($count === 1 ? 'bed' : 'beds') . ' currently available') . '</span>';
    }

    private static function cta($settings) {
        if (!$settings['phone']) return '';
        $href = 'tel:' . preg_replace('/[^0-9+]/', '', $settings['phone']);
        return '<a class="applimade-beacon__cta" href="' . esc_attr($href) . '" data-applimade-cta="availability-call">' . esc_html($settings['cta_label']) . '</a>';
    }
}

Applimade_Availability_Beacon::boot();
