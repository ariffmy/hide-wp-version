<?php
/**
 * Plugin Name: Hide WordPress Version
 * Plugin URI: https://ariff.my/
 * Description: Reduces WordPress, Divi and JavaScript library version disclosure while preserving asset cache busting and compatibility.
 * Version: 1.3
 * Author: Ariff Samani
 * Author URI: https://ariff.my/
 */

defined('ABSPATH') || exit;

// Remove WordPress generator and legacy discovery links.
add_action('init', static function () {
    remove_action('wp_head', 'wp_generator', 10);
    remove_action('wp_head', 'rsd_link');
    remove_action('wp_head', 'wlwmanifest_link');
}, PHP_INT_MAX);

// Remove generator from HTML, RSS, Atom and RDF.
add_filter(
    'the_generator',
    '__return_empty_string',
    PHP_INT_MAX
);

foreach (array(
    'html',
    'xhtml',
    'rss2',
    'atom',
    'rdf',
    'comment',
    'export'
) as $type) {
    add_filter(
        'get_the_generator_' . $type,
        '__return_empty_string',
        PHP_INT_MAX
    );
}

// Reduce asset version disclosure while preserving cache busting.
$hide_wp_asset_version = static function ($src) {

    if (is_admin() || !is_string($src) || $src === '') {
        return $src;
    }

    global $wp_version;

    $path  = wp_parse_url($src, PHP_URL_PATH);
    $query = wp_parse_url($src, PHP_URL_QUERY);

    if (!$path || !$query) {
        return $src;
    }

    parse_str($query, $params);

    if (
        !isset($params['ver']) ||
        !is_string($params['ver']) ||
        $params['ver'] === ''
    ) {
        return $src;
    }

    $version = $params['ver'];

    $targets = array(
        '/wp-content/themes/divi/',
        '/wp-content/plugins/divi-builder/',
        '/wp-content/plugins/divi/',
        '/wp-includes/js/jquery/'
    );

    $matched = ($version === $wp_version);

    foreach ($targets as $target) {
        if (stripos($path, $target) !== false) {
            $matched = true;
            break;
        }
    }

    if (!$matched) {
        return $src;
    }

    // Generate a site-specific cache token.
    $cache_token = substr(
        hash_hmac(
            'sha256',
            $path . '|' . $version,
            wp_salt('auth')
        ),
        0,
        12
    );

    $src = remove_query_arg('ver', $src);

    return add_query_arg('v', $cache_token, $src);
};

add_filter(
    'style_loader_src',
    $hide_wp_asset_version,
    PHP_INT_MAX
);

add_filter(
    'script_loader_src',
    $hide_wp_asset_version,
    PHP_INT_MAX
);

// Remove public Divi version metadata.
add_action('template_redirect', static function () {

    if (strtolower(get_template()) !== 'divi') {
        return;
    }

    // Exclude administrative and non-standard requests.
    if (
        is_admin() ||
        is_feed() ||
        is_trackback() ||
        is_embed() ||
        is_preview() ||
        wp_doing_ajax() ||
        wp_doing_cron() ||
        (defined('REST_REQUEST') && REST_REQUEST) ||
        isset($_GET['et_fb'])
    ) {
        return;
    }

    ob_start(static function ($html) {

        if (!is_string($html) || $html === '') {
            return $html;
        }

        // Remove generator metadata.
        $html = preg_replace(
            '/<meta\b(?=[^>]*\bname\s*=\s*["\']generator["\'])[^>]*>/i',
            '',
            $html
        ) ?? $html;

        // Skip CSS processing when the target is absent.
        if (stripos($html, 'divi-style-parent-inline') === false) {
            return $html;
        }

        // Remove version metadata from Divi parent inline CSS.
        $html = preg_replace_callback(
            '~(<style\b(?=[^>]*\bid\s*=\s*["\']divi-style-parent-inline(?:-inline)?-css["\'])[^>]*>)(.*?)(</style\s*>)~is',
            static function ($matches) {

                // Process only the leading CSS metadata comment.
                $css = preg_replace_callback(
                    '~\A\s*/\*.*?\*/~s',
                    static function ($comment) {

                        // Verify that this is Divi theme metadata.
                        if (!preg_match(
                            '/^[ \t]*Theme Name:[ \t]*Divi[ \t]*\r?$/mi',
                            $comment[0]
                        )) {
                            return $comment[0];
                        }

                        // Remove only the version metadata line.
                        // Preserve copyright and license information.
                        return preg_replace(
                            '/^[ \t]*Version:[ \t]*[^\r\n]*(?:\r\n|\n|\r|$)/mi',
                            '',
                            $comment[0]
                        ) ?? $comment[0];

                    },
                    $matches[2],
                    1
                ) ?? $matches[2];

                return $matches[1] . $css . $matches[3];

            },
            $html
        ) ?? $html;

        return $html;

    });

}, 1);
