<?php
if (!defined('ABSPATH')) exit;

/** برش رشته بدون وابستگی به افزونه‌ی mbstring (هاست‌های بدون mbstring هم کار می‌کنند) */
function mb_cut($s, $start, $len = null) {
    if (function_exists('mb_substr')) return mb_substr((string) $s, $start, $len);
    return _mb_substr((string) $s, $start, $len, 'UTF-8');
}
function mb_len($s) {
    if (function_exists('mb_strlen')) return mb_strlen((string) $s, 'UTF-8');
    return (int) preg_match_all('/./us', (string) $s);
}

/** فهرست همه‌ی گزینه‌ها (امکان‌ها و فیلدهای داخل آن‌ها) به‌صورت id => تعریف */
function mb_option_index() {
    static $index = null;
    if ($index !== null) return $index;
    mb_load_registry();
    $index = [];
    foreach (mb_features() as $f) {
        $index[$f['id']] = $f;
        if (!empty($f['fields'])) {
            foreach ($f['fields'] as $field) {
                $field['parent'] = $f['id'];
                $index[$field['id']] = $field;
            }
        }
    }
    return $index;
}

function mb_defaults() {
    $d = [];
    foreach (mb_option_index() as $id => $def) {
        $d[$id] = isset($def['default']) ? $def['default'] : 0;
    }
    return $d;
}

/** پیش‌فرض‌ها یک‌بار ساخته و تا تغییر نسخه کش می‌شوند؛ در فرانت رجیستری لود نمی‌شود */
function mb_defaults_cached() {
    static $mem = null;
    if (is_array($mem)) return $mem;
    $c = get_option('mb_defaults_cache');
    if (is_array($c) && isset($c['v'], $c['d']) && $c['v'] === MB_VERSION && is_array($c['d'])) {
        $mem = $c['d'];
        return $mem;
    }
    $mem = mb_defaults();
    update_option('mb_defaults_cache', ['v' => MB_VERSION, 'd' => $mem], 'yes');
    return $mem;
}

function mb_get_options() {
    $saved = get_option(MB_OPT, []);
    if (!is_array($saved)) $saved = [];
    $def = mb_defaults_cached();
    return array_merge($def, array_intersect_key($saved, $def));
}

/** گزینه‌های یک امکان از نوع checks (ثابت یا پویا) */
function mb_option_choices($def) {
    mb_load_registry();
    if (!empty($def['options_cb']) && function_exists($def['options_cb'])) return call_user_func($def['options_cb']);
    return isset($def['options']) ? $def['options'] : [];
}

/** پاک‌سازی یک مقدار بر اساس نوع گزینه؛ اگر کلید ناشناخته باشد null برمی‌گرداند */
function mb_sanitize_value($id, $value) {
    $index = mb_option_index();
    if (!isset($index[$id])) return null;
    $def = $index[$id];
    $type = isset($def['type']) ? $def['type'] : 'toggle';
    if ($type === 'select') {
        $value = (string) $value;
        return isset($def['options'][$value]) ? $value : $def['default'];
    }
    if ($type === 'number') {
        $min = isset($def['min']) ? (int) $def['min'] : 0;
        $max = isset($def['max']) ? (int) $def['max'] : 100000;
        return max($min, min($max, (int) $value));
    }
    if ($type === 'text') return sanitize_text_field((string) $value);
    if ($type === 'image') return esc_url_raw((string) $value);
    if ($type === 'color') { $c = sanitize_hex_color((string) $value); return $c ? $c : $def['default']; }
    if ($type === 'textarea') {
        $lines = preg_split('/\r\n|\r|\n/', (string) $value);
        $out = [];
        foreach ($lines as $l) {
            $l = trim(sanitize_text_field($l));
            if ($l !== '') $out[$l] = $l;
        }
        return implode("\n", array_slice(array_values($out), 0, 5000));
    }
    if ($type === 'checks' || $type === 'tree') {
        $arr = is_array($value) ? $value : json_decode((string) $value, true);
        if (!is_array($arr)) $arr = [];
        $arr = array_map('sanitize_text_field', array_map('strval', $arr));
        if ($type === 'checks') $arr = array_values(array_intersect($arr, array_keys(mb_option_choices($def))));
        else $arr = array_values(array_unique(array_slice($arr, 0, 2000)));
        return $arr;
    }
    if ($type === 'palettes') {
        $arr = is_array($value) ? $value : json_decode((string) $value, true);
        if (!is_array($arr)) $arr = [];
        $out = [];
        foreach (array_slice($arr, 0, 8) as $p) {
            if (!is_array($p)) continue;
            $row = ['name' => mb_cut(sanitize_text_field(isset($p['name']) ? $p['name'] : ''), 0, 40)];
            foreach (['c1', 'c2', 'c3', 'c4'] as $k) {
                $c = sanitize_hex_color(isset($p[$k]) ? (string) $p[$k] : '');
                $row[$k] = $c ? $c : '#124A53';
            }
            if ($row['name'] === '') $row['name'] = 'پالت ' . (count($out) + 1);
            $out[] = $row;
        }
        return $out;
    }
    if ($type === 'order') {
        $arr = is_array($value) ? $value : json_decode((string) $value, true);
        if (!is_array($arr)) $arr = [];
        $seq = isset($arr['seq']) && is_array($arr['seq']) ? $arr['seq'] : [];
        $move = isset($arr['move']) && is_array($arr['move']) ? $arr['move'] : [];
        $seq = array_values(array_unique(array_map('sanitize_text_field', array_map('strval', array_slice($seq, 0, 300)))));
        $clean = [];
        foreach (array_slice($move, 0, 300, true) as $k => $v) {
            $clean[sanitize_text_field((string) $k)] = sanitize_text_field((string) $v);
        }
        return ['seq' => $seq, 'move' => $clean];
    }
    return empty($value) ? 0 : 1;
}

function mb_save_option($id, $value) {
    $clean = mb_sanitize_value($id, $value);
    if ($clean === null) return false;
    $opts = mb_get_options();
    $opts[$id] = $clean;
    update_option(MB_OPT, $opts);
    return true;
}

function mb_reset_options() {
    mb_load_registry();
    update_option(MB_OPT, mb_defaults());
    delete_option('mb_defaults_cache');
}

/** روشن‌کردن گزینه‌های پیشنهادی، بدون دست‌زدن به بقیه */
function mb_apply_recommended() {
    mb_load_registry();
    $opts = mb_get_options();
    foreach (mb_features() as $f) {
        if (isset($f['rec'])) $opts[$f['id']] = $f['rec'];
    }
    // ویجت‌های پیشخوان: همه به‌جز وضعیت ووکامرس، ویجت خود افزونه و نمای کلی Rank Math/Yoast
    $learned = get_option('mb_dash_learned', []);
    if (is_array($learned) && $learned) {
        $exclude = ['woocommerce_dashboard_status', 'mb_dash', 'rank-math-overview', 'wpseo-dashboard-overview'];
        $pick = [];
        foreach ($learned as $id => $t) if (!in_array($id, $exclude, true)) $pick[] = $id;
        $opts['dashboard_widgets'] = 1;
        $opts['dashboard_widgets_pick'] = $pick;
    }
    update_option(MB_OPT, $opts);
}

/** وضعیت نیازمندی‌ها (مثلاً نصب‌بودن ووکامرس)؛ در چندسایتی، فعال‌سازی شبکه‌ای هم دیده می‌شود */
function mb_plugin_active($file) {
    if (!function_exists('is_plugin_active')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
    if (is_plugin_active($file)) return true;
    if (is_multisite() && function_exists('is_plugin_active_for_network')) return is_plugin_active_for_network($file);
    return false;
}