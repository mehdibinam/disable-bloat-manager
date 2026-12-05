<?php
if (!defined('ABSPATH')) exit;

/**
 * به‌روزرسانی و دانگرید از گیت‌هاب (Releases).
 * بررسی نسخه فقط در پس‌زمینه و با زمان انتظار کوتاه؛ نتیجه (حتی شکست) کش می‌شود.
 */
function mb_repo_slug() {
    $p = trim((string) wp_parse_url(MB_REPO, PHP_URL_PATH), '/');
    return $p !== '' ? $p : '';
}
function mb_plugin_basename() { return plugin_basename(MB_FILE); }

function mb_update_cached() {
    $d = get_site_transient('mb_update_info');
    return is_array($d) ? $d : null;
}

/** آدرس خام ارتقا/دانگرید؛ بدون esc_html تا در JS دچار double-encoding نشود */
function mb_upgrade_url() {
    if (!current_user_can('update_plugins')) return '';
    $b = mb_plugin_basename();
    $url = self_admin_url('update.php?action=upgrade-plugin&plugin=' . rawurlencode($b));
    return add_query_arg('_wpnonce', wp_create_nonce('upgrade-plugin_' . $b), $url);
}
function mb_update_link() { return mb_upgrade_url(); }

/** اولین asset زیپِ هم‌نام افزونه؛ وگرنه اولین زیپ؛ وگرنه zipball */
function mb_release_package($j) {
    $slug = mb_repo_slug();
    $name = $slug !== '' ? basename($slug) : '';
    $first = '';
    foreach ((isset($j['assets']) ? (array) $j['assets'] : []) as $a) {
        if (!isset($a['name'], $a['browser_download_url']) || substr($a['name'], -4) !== '.zip') continue;
        if ($name !== '' && stripos($a['name'], $name) !== false) return $a['browser_download_url'];
        if ($first === '') $first = $a['browser_download_url'];
    }
    if ($first !== '') return $first;
    return !empty($j['zipball_url']) ? $j['zipball_url'] : '';
}

function mb_update_fetch($force = false) {
    $c = mb_update_cached();
    if ($c && !$force) return $c;
    $slug = mb_repo_slug();
    $info = ['checked' => time(), 'version' => '', 'package' => '', 'url' => MB_REPO, 'ok' => false, 'notes' => ''];
    if ($slug !== '') {
        $GLOBALS['mb_updating'] = true;
        $r = wp_remote_get('https://api.github.com/repos/' . $slug . '/releases/latest', [
            'timeout' => 5,
            'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'MB-Updater'],
        ]);
        unset($GLOBALS['mb_updating']);
        if (!is_wp_error($r) && wp_remote_retrieve_response_code($r) === 200) {
            $j = json_decode(wp_remote_retrieve_body($r), true);
            if (is_array($j) && !empty($j['tag_name'])) {
                $pkg = mb_release_package($j);
                $info = [
                    'checked' => time(), 'version' => ltrim((string) $j['tag_name'], 'vV'), 'package' => $pkg, 'ok' => $pkg !== '',
                    'url' => !empty($j['html_url']) ? $j['html_url'] : MB_REPO,
                    'notes' => mb_cut(wp_strip_all_tags(isset($j['body']) ? (string) $j['body'] : ''), 0, 400),
                ];
            }
        }
    }
    set_site_transient('mb_update_info', $info, $info['ok'] ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS);
    return $info;
}

function mb_update_available() {
    $i = mb_update_cached();
    return ($i && !empty($i['ok']) && $i['version'] !== '' && version_compare($i['version'], MB_VERSION, '>')) ? $i : null;
}

function mb_update_state() {
    $i = mb_update_available();
    $c = mb_update_cached();
    return [
        'available' => (bool) $i,
        'version'   => $i ? $i['version'] : '',
        'url'       => $i ? mb_upgrade_url() : '',
        'notes'     => $i ? $i['notes'] : '',
        'stale'     => !$c || (time() - (int) $c['checked']) > HOUR_IN_SECONDS,
    ];
}

/** فهرست نسخه‌ها برای دانگرید (کش ۶ ساعته) */
function mb_releases_list($force = false) {
    if (!$force) {
        $c = get_site_transient('mb_releases');
        if (is_array($c)) return $c;
    }
    $out = [];
    $slug = mb_repo_slug();
    if ($slug !== '') {
        $GLOBALS['mb_updating'] = true;
        $r = wp_remote_get('https://api.github.com/repos/' . $slug . '/releases?per_page=5', [
            'timeout' => 6,
            'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'MB-Updater'],
        ]);
        unset($GLOBALS['mb_updating']);
        if (!is_wp_error($r) && wp_remote_retrieve_response_code($r) === 200) {
            $j = json_decode(wp_remote_retrieve_body($r), true);
            foreach ((array) $j as $rel) {
                if (!is_array($rel) || empty($rel['tag_name']) || !empty($rel['draft']) || !empty($rel['prerelease'])) continue;
                $pkg = mb_release_package($rel);
                if ($pkg === '') continue;
                $out[] = [
                    'version' => ltrim((string) $rel['tag_name'], 'vV'),
                    'name' => mb_cut(wp_strip_all_tags(isset($rel['name']) ? (string) $rel['name'] : ''), 0, 80),
                    'date' => isset($rel['published_at']) ? mb_cut((string) $rel['published_at'], 0, 10) : '',
                    'url' => isset($rel['html_url']) ? $rel['html_url'] : MB_REPO,
                    'package' => $pkg,
                    'current' => version_compare(ltrim((string) $rel['tag_name'], 'vV'), MB_VERSION, '='),
                ];
            }
        }
    }
    $out = array_slice($out, 0, 5);
    set_site_transient('mb_releases', $out, 6 * HOUR_IN_SECONDS);
    return $out;
}

function mb_update_response($i) {
    return (object) [
        'id' => 'github.com/' . mb_repo_slug(), 'slug' => 'disable-bloat-manager', 'plugin' => mb_plugin_basename(),
        'new_version' => $i['version'], 'url' => $i['url'], 'package' => $i['package'],
        'icons' => [], 'banners' => [], 'tested' => get_bloginfo('version'), 'requires_php' => '7.4',
    ];
}

// نمایش نسخه‌ی جدید (یا بسته‌ی دانگرید انتخاب‌شده) در فهرست به‌روزرسانی‌های وردپرس
add_filter('site_transient_update_plugins', function ($t) {
    if (!is_object($t)) return $t;
    $force = get_site_transient('mb_force_package');
    $i = (is_array($force) && !empty($force['package'])) ? $force : mb_update_available();
    if ($i) {
        if (!isset($t->response) || !is_array($t->response)) $t->response = [];
        $t->response[mb_plugin_basename()] = mb_update_response($i);
    }
    return $t;
});

add_filter('pre_set_site_transient_update_plugins', function ($t) {
    if (is_object($t) && mb_repo_slug() !== '') mb_update_fetch(true);
    return $t;
});

// بسته‌ی گیت‌هاب پوشه‌ی دیگری دارد؛ آن را به disable-bloat-manager برمی‌گردانیم
add_filter('upgrader_source_selection', function ($source, $remote, $upgrader, $extra = []) {
    if (empty($extra['plugin']) || $extra['plugin'] !== mb_plugin_basename()) return $source;
    global $wp_filesystem;
    $main = 'disable-bloat-manager.php';
    $dir = untrailingslashit($source);
    if (!file_exists($dir . '/' . $main)) {
        foreach ((array) glob($dir . '/*', GLOB_ONLYDIR) as $sub) {
            if (file_exists($sub . '/' . $main)) { $dir = $sub; break; }
        }
    }
    if (!file_exists($dir . '/' . $main)) return new WP_Error('mb_bad_package', 'بسته‌ی به‌روزرسانی معتبر نیست.');
    $want = trailingslashit(dirname($dir)) . 'disable-bloat-manager/';
    if (trailingslashit($dir) === $want) return $want;
    if ($wp_filesystem && $wp_filesystem->move($dir, $want, true)) return $want;
    return new WP_Error('mb_move_failed', 'تغییر نام پوشه‌ی به‌روزرسانی انجام نشد.');
}, 10, 4);

add_filter('upgrader_pre_download', function ($r, $package) {
    if (is_string($package) && mb_repo_slug() !== '' && (strpos($package, mb_repo_slug()) !== false || strpos($package, 'githubusercontent.com') !== false)) $GLOBALS['mb_updating'] = true;
    return $r;
}, 1, 2);

// پرچم عبور از مسدودسازی فقط برای همان دانلود باز می‌ماند
add_filter('upgrader_post_install', function ($r) { unset($GLOBALS['mb_updating']); return $r; }, 99);
add_action('upgrader_process_complete', function () { unset($GLOBALS['mb_updating']); delete_site_transient('mb_force_package'); }, 99);
add_action('shutdown', function () { unset($GLOBALS['mb_updating']); }, 0);

add_action('wp_ajax_mb_update_check', function () {
    mb_ajax_guard();
    mb_update_fetch(true);
    wp_send_json_success(['update' => mb_update_state()]);
});

/** فهرست نسخه‌ها برای دکمه‌ی دانگرید */
add_action('wp_ajax_mb_releases', function () {
    mb_ajax_guard();
    $force = !empty($_POST['force']);
    wp_send_json_success(['releases' => mb_releases_list($force), 'current' => MB_VERSION]);
});

/** آماده‌سازی دانگرید: بسته‌ی نسخه‌ی انتخابی در صف به‌روزرسانی قرار می‌گیرد */
add_action('wp_ajax_mb_downgrade', function () {
    mb_ajax_guard();
    $ver = isset($_POST['version']) ? sanitize_text_field(wp_unslash($_POST['version'])) : '';
    if ($ver === '' || version_compare($ver, MB_VERSION, '=')) wp_send_json_error(['message' => 'نسخه‌ی نامعتبر.'], 400);
    $rel = null;
    foreach (mb_releases_list() as $r) if ($r['version'] === $ver) { $rel = $r; break; }
    if (!$rel) wp_send_json_error(['message' => 'این نسخه در گیت‌هاب پیدا نشد.'], 404);
    set_site_transient('mb_force_package', ['version' => $ver, 'package' => $rel['package'], 'url' => $rel['url']], 15 * MINUTE_IN_SECONDS);
    wp_send_json_success(['url' => mb_upgrade_url(), 'version' => $ver]);
});