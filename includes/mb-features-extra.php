<?php
if (!defined('ABSPATH')) exit;

/* ───────────── آمار تأثیر (شمارنده‌ی اتمیک روی جدول اختصاصی) ───────────── */
function mb_stats_table() { global $wpdb; return $wpdb->prefix . 'mb_stats'; }

function mb_stats_install() {
    global $wpdb;
    $t = mb_stats_table();
    $charset = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta("CREATE TABLE $t (
        d DATE NOT NULL,
        k VARCHAR(16) NOT NULL,
        n BIGINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY  (d,k)
    ) $charset;");
}

/** انتقال یک‌باره‌ی داده‌ی آپشن قدیمی به جدول */
function mb_stats_migrate_option() {
    $s = get_option('mb_stats', []);
    if (!is_array($s) || empty($s['d'])) { delete_option('mb_stats'); return; }
    global $wpdb;
    $t = mb_stats_table();
    foreach ($s['d'] as $day => $row) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $day) || !is_array($row)) continue;
        foreach ($row as $k => $n) {
            $wpdb->query($wpdb->prepare(
                "INSERT INTO $t (d,k,n) VALUES (%s,%s,%d) ON DUPLICATE KEY UPDATE n = n + VALUES(n)",
                $day, mb_cut((string) $k, 0, 16), (int) $n
            ));
        }
    }
    delete_option('mb_stats');
}

function mb_stat_inc($k, $n = 1) {
    static $hooked = false;
    if (!$hooked) { $hooked = true; add_action('shutdown', 'mb_stats_flush', 99); }
    $GLOBALS['mb_stat_buf'][$k] = (isset($GLOBALS['mb_stat_buf'][$k]) ? $GLOBALS['mb_stat_buf'][$k] : 0) + $n;
    return null;
}

function mb_stats_flush() {
    if (empty($GLOBALS['mb_stat_buf'])) return;
    global $wpdb;
    $buf = $GLOBALS['mb_stat_buf'];
    $GLOBALS['mb_stat_buf'] = [];
    $t = mb_stats_table();
    // اگر جدول هنوز ساخته نشده (آپدیت بدون بازدید پیشخوان)، یک‌بار بساز
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) mb_stats_install();
    $d = gmdate('Y-m-d');
    $ph = [];
    $vals = [];
    foreach ($buf as $k => $n) {
        if ((int) $n < 1) continue;
        $ph[] = '(%s,%s,%d)';
        array_push($vals, $d, mb_cut((string) $k, 0, 16), (int) $n);
    }
    if (!$ph) return;
    // یک کوئری اتمیک؛ بدون خواندن قبلی و بدون شرایط رقابتی
    $wpdb->query($wpdb->prepare(
        "INSERT INTO $t (d,k,n) VALUES " . implode(',', $ph) . " ON DUPLICATE KEY UPDATE n = n + VALUES(n)",
        $vals
    ));
}

/** مجموع ۳۰ روز اخیر و مجموع هر روز در ۱۴ روز اخیر */
function mb_stats_summary() {
    global $wpdb;
    $t = mb_stats_table();
    $tot = ['http' => 0, 'fw' => 0, 'login' => 0, 'spam' => 0, 'assets' => 0];
    $days = [];
    for ($i = 13; $i >= 0; $i--) $days[gmdate('Y-m-d', time() - $i * DAY_IN_SECONDS)] = 0;
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
        $from30 = gmdate('Y-m-d', time() - 29 * DAY_IN_SECONDS);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT k, SUM(n) s FROM $t WHERE d >= %s GROUP BY k", $from30));
        if ($rows) foreach ($rows as $r) { if (isset($tot[$r->k])) $tot[$r->k] = (int) $r->s; }
        $from14 = gmdate('Y-m-d', time() - 13 * DAY_IN_SECONDS);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT d, SUM(n) s FROM $t WHERE d >= %s GROUP BY d", $from14));
        if ($rows) foreach ($rows as $r) { if (isset($days[$r->d])) $days[$r->d] = (int) $r->s; }
    }
    $out = [];
    foreach ($days as $k => $v) $out[] = ['d' => $k, 'n' => $v];
    return ['totals' => $tot, 'days' => $out];
}

/** نگه‌داشتن فقط ۳۰ روز؛ کران روزانه‌ی مستقل (وابسته به پاک‌سازی اسپم نیست) */
add_action('mb_stats_gc', function () {
    global $wpdb;
    $t = mb_stats_table();
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
        $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE d < %s", gmdate('Y-m-d', time() - 30 * DAY_IN_SECONDS)));
    }
});
add_action('init', function () {
    if ((is_admin() || wp_doing_cron()) && !wp_next_scheduled('mb_stats_gc')) wp_schedule_event(time() + 600, 'daily', 'mb_stats_gc');
});

/* ───────────── رنگ‌ها (برای پالت پنل مدیریت) ───────────── */
function mb_hex_rgb($hex) {
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
}
function mb_shade($hex, $pct) { // pct مثبت: روشن‌تر، منفی: تیره‌تر
    $rgb = mb_hex_rgb($hex);
    foreach ($rgb as &$c) { $c = (int) max(0, min(255, round($pct >= 0 ? $c + (255 - $c) * $pct / 100 : $c * (100 + $pct) / 100))); }
    return sprintf('#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2]);
}
function mb_contrast($hex) {
    list($r, $g, $b) = mb_hex_rgb($hex);
    return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 150 ? '#1d2327' : '#ffffff';
}
function mb_palette_css($o) {
    $c1 = $o['palette_c1']; $c2 = $o['palette_c2']; $c3 = $o['palette_c3']; $c4 = $o['palette_c4'];
    $t1 = mb_contrast($c1); $t2 = mb_contrast($c2); $t3 = mb_contrast($c3);
    $rgb2 = implode(',', mb_hex_rgb($c2));
    return ":root{--wp-admin-theme-color:$c2;--wp-admin-theme-color--rgb:$rgb2;--wp-admin-theme-color-darker-10:" . mb_shade($c2, -10) . ";--wp-admin-theme-color-darker-20:" . mb_shade($c2, -20) . ";}
a{color:$c4}a:hover,a:active,a:focus{color:" . mb_shade($c4, -20) . "}
#adminmenu,#adminmenuback,#adminmenuwrap{background:$c1}
#adminmenu a,#adminmenu div.wp-menu-image:before{color:$t1}
#adminmenu li.menu-top:hover,#adminmenu li.opensub>a.menu-top,#adminmenu li>a.menu-top:focus{background:" . mb_shade($c1, 12) . ";color:$t1}
#adminmenu li.current a.menu-top,#adminmenu li.wp-has-current-submenu a.wp-has-current-submenu,#adminmenu li.wp-has-current-submenu .wp-submenu .wp-submenu-head{background:$c2;color:$t2}
#adminmenu li.current a.menu-top div.wp-menu-image:before,#adminmenu li.wp-has-current-submenu a div.wp-menu-image:before{color:$t2}
#adminmenu .wp-submenu,#adminmenu .wp-has-current-submenu .wp-submenu,#adminmenu a.wp-has-current-submenu:focus+.wp-submenu{background:" . mb_shade($c1, -25) . "}
#adminmenu .wp-submenu a{color:" . mb_shade($t1, $t1 === '#ffffff' ? -25 : 25) . "}
#adminmenu .wp-submenu li.current a,#adminmenu .wp-submenu a:hover,#adminmenu .wp-submenu a:focus{color:$c4}
#adminmenu .awaiting-mod,#adminmenu .update-plugins,#wpadminbar #wp-admin-bar-comments .ab-icon:before{background:$c3;color:$t3}
#wpadminbar{background:$c1;color:$t1}#wpadminbar .ab-item,#wpadminbar a.ab-item,#wpadminbar>#wp-toolbar span.ab-label,#wpadminbar>#wp-toolbar span.noticon{color:$t1}
#wpadminbar .ab-top-menu>li:hover>.ab-item,#wpadminbar .ab-top-menu>li.hover>.ab-item,#wpadminbar .ab-top-menu>li>.ab-item:focus{background:" . mb_shade($c1, 12) . ";color:$c4}
.wp-core-ui .button-primary{background:$c2;border-color:$c2;color:$t2}.wp-core-ui .button-primary:hover{background:" . mb_shade($c2, -12) . ";border-color:" . mb_shade($c2, -12) . ";color:$t2}
.wp-core-ui .button,.wp-core-ui .button-secondary{color:$c2;border-color:$c2}";
}

/* ───────────── اعتبارسنجی موبایل ایران ───────────── */
function mb_ir_mobile($v) {
    $v = strtr(trim((string) $v), ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    $v = preg_replace('/[^0-9+]/', '', $v);
    $v = preg_replace('/^(\+98|0098|98)/', '0', $v);
    if (preg_match('/^9[0-9]{9}$/', $v)) $v = '0' . $v;
    return preg_match('/^09[0-9]{9}$/', $v) ? $v : '';
}

/* ───────────── دارک مود ادمین ───────────── */
function mb_admin_dark_css() {
    return 'html{background:#1d2327}body.wp-admin{background:#1d2327;color:#c3c4c7}'
        . '#adminmenu,#adminmenuback,#adminmenuwrap{background:#1d2327}#adminmenu a{color:#c3c4c7}'
        . '#wpcontent,#wpbody,#wpbody-content,.wrap{background:#1d2327;color:#c3c4c7}'
        . '#wpfooter{color:#8c8f94}#wpadminbar{background:#1d2327}'
        . '.postbox,.stuffbox,#poststuff .inside,. metabox-holder{background:#2c3338;color:#c3c4c7;border-color:#3c434a}'
        . '.postbox .hndle,.stuffbox .hndle,.meta-box-sortables .hndle{background:#2c3338;color:#c3c4c7;border-color:#3c434a}'
        . 'table.widefat,table.wp-list-table,.wp-list-table td,.wp-list-table th{background:#2c3338;color:#c3c4c7;border-color:#3c434a}'
        . '.wp-list-table tr:hover td{background:#32373c}.striped>tbody>:nth-child(odd){background:#2a3035}'
        . 'input[type=text],input[type=password],input[type=email],input[type=number],input[type=search],textarea,select,.wp-core-ui input{background:#2c3338;color:#f0f0f1;border-color:#3c434a}'
        . '.wp-core-ui .button,.wp-core-ui .button-secondary{background:#2c3338;color:#c3c4c7;border-color:#3c434a}'
        . 'h1,h2,h3,h4,.wrap h1,.wrap h2{color:#f0f0f1}a{color:#72aee6}a:hover{color:#9ec2f0}'
        . '#major-publishing-actions,#minor-publishing-actions,.misc-pub-section{background:#2c3338;border-color:#3c434a;color:#c3c4c7}'
        . '.notice,.updated,.error{background:#2c3338;color:#c3c4c7;border-color:#3c434a}'
        . '#screen-meta,#screen-meta-links .show-settings{background:#2c3338;color:#c3c4c7}';
}

/* ───────────── تشخیص دستگاه و مرورگر برای شرایط نمایش ───────────── */
function mb_vis_device() {
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? strtolower((string) $_SERVER['HTTP_USER_AGENT']) : '';
    if ($ua === '') return 'desktop';
    if (preg_match('/ipad|tablet|kindle|silk|playbook|android(?!.*mobile)/i', $ua)) return 'tablet';
    if (function_exists('wp_is_mobile') && wp_is_mobile()) return 'mobile';
    return 'desktop';
}
function mb_vis_browser() {
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
    if (preg_match('/MSIE|Trident/i', $ua)) return 'ie';
    if (preg_match('/Edg\//i', $ua)) return 'edge';
    if (preg_match('/OPR\/|Opera/i', $ua)) return 'opera';
    if (preg_match('/Firefox\//i', $ua)) return 'firefox';
    if (preg_match('/Chrome\//i', $ua)) return 'chrome';
    if (preg_match('/Safari\//i', $ua)) return 'safari';
    return 'other';
}

/* ───────────── درون‌ریزی/تکثیر/برون‌بری: ابزارها ───────────── */
function mb_wxr_cdata($s) { return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', (string) $s) . ']]>'; }

function mb_apply_extra($o, $on) {
    $types = function ($key) use ($o) { return array_values(array_filter((array) $o[$key], 'post_type_exists')); };

    /* ── تصاویر و بارگذاری ── */
    if ($on('lazy_load_off')) { add_filter('wp_lazy_loading_enabled', '__return_false', 99); add_filter('wp_img_tag_add_loading_attr', '__return_false', 99); }
    if ($on('speculative_off')) add_filter('wp_speculation_rules_configuration', '__return_null');
    if ($on('srcset_off')) { add_filter('wp_calculate_image_srcset', '__return_empty_array', 99); add_filter('max_srcset_image_width', function () { return 1; }, 99); }
    if ($on('wp_cron_off') && !defined('DISABLE_WP_CRON')) define('DISABLE_WP_CRON', true);
    if ($on('login_bg') && $o['login_bg_url'] !== '') {
        $bg = esc_url($o['login_bg_url']);
        add_action('login_enqueue_scripts', function () use ($bg) {
            echo '<style>body.login{background:#111 url("' . $bg . '") center/cover no-repeat fixed}.login form{box-shadow:0 8px 30px rgba(0,0,0,.35)}.login #backtoblog a,.login #nav a{color:#fff;text-shadow:0 1px 2px rgba(0,0,0,.6)}</style>';
        });
    }
    if ($on('elementor_search_param')) {
        add_action('template_redirect', function () {
            if (!is_admin() && isset($_GET['e_search_props']) && (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] === 'GET')) {
                wp_safe_redirect(remove_query_arg('e_search_props'), 301);
                exit;
            }
        }, 1);
    }
    if ($on('cf7_smart')) {
        $needed = function () {
            $p = get_post();
            if (!$p) return false;
            if (has_shortcode($p->post_content, 'contact-form-7') || strpos($p->post_content, 'contact-form-7/contact-form-selector') !== false) return true;
            $e = get_post_meta($p->ID, '_elementor_data', true);
            return is_string($e) && (strpos($e, 'contact-form-7') !== false || strpos($e, 'wpcf7') !== false);
        };
        add_filter('wpcf7_load_js', function ($l) use ($needed) { return $needed(); }, 99);
        add_filter('wpcf7_load_css', function ($l) use ($needed) { return $needed(); }, 99);
    }

    /* ── ضد اسپم دیدگاه ── */
    if ($on('comment_url_field')) {
        add_filter('comment_form_default_fields', function ($f) { unset($f['url']); return $f; });
        add_filter('preprocess_comment', function ($d) { $d['comment_author_url'] = ''; return $d; }, 1);
    }
    if ($on('comment_honeypot')) {
        // مدت حضور در صفحه در مرورگر شمرده می‌شود؛ مستقل از ساعت کاربر و سازگار با کش
        $field = function () {
            echo '<p class="mb-hp" style="position:absolute;left:-9999px;top:-9999px" aria-hidden="true"><label>لطفاً این کادر را خالی بگذارید <input type="text" name="mb_hp" value="" tabindex="-1" autocomplete="off"></label></p>'
               . '<input type="hidden" name="mb_t" value="0">'
               . '<script>(function(){var s=Date.now(),f=document.querySelector(\'input[name="mb_t"]\');if(!f)return;var u=function(){f.value=Date.now()-s};document.addEventListener("submit",u,true);setInterval(u,1000)})();</script>';
        };
        add_action('comment_form_after_fields', $field);
        add_action('comment_form_logged_in_after', $field);
        add_filter('preprocess_comment', function ($d) {
            if (current_user_can('moderate_comments')) return $d;
            $elapsed = isset($_POST['mb_t']) ? (int) $_POST['mb_t'] : 0;
            $bot = !empty($_POST['mb_hp']) || ($elapsed > 0 && $elapsed < 3000);
            if ($bot) {
                mb_stat_inc('spam');
                // به‌جای خطای ۴۰۳، دیدگاه مشکوک به پوشه‌ی اسپم می‌رود و قابل بازبینی است
                add_filter('pre_comment_approved', function () { return 'spam'; }, 99);
            }
            return $d;
        }, 2);
    }
    if ($on('comment_persian_name')) {
        add_filter('preprocess_comment', function ($d) {
            if (is_user_logged_in() || $d['comment_type'] === 'pingback' || $d['comment_type'] === 'trackback') return $d;
            $name = trim((string) $d['comment_author']);
            $fa = (int) preg_match_all('/[\x{0600}-\x{06FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $name);
            $lat = (int) preg_match_all('/[A-Za-z]/u', $name);
            $len = max(1, mb_len(preg_replace('/\s+/u', '', $name)));
            // حداقل یک حرف فارسی و حداکثر ۳۰٪ لاتین؛ نام‌هایی مثل «علی M» رد نمی‌شوند
            if ($fa < 1 || ($lat / $len) > 0.3) {
                mb_stat_inc('spam');
                wp_die('لطفاً نام خود را با حروف فارسی بنویسید.', 'خطا', ['response' => 400, 'back_link' => true]);
            }
            return $d;
        }, 3);
    }
    if ($on('comment_email_field')) {
        add_filter('comment_form_default_fields', function ($f) { unset($f['email']); return $f; });
        add_filter('preprocess_comment', function ($d) {
            if (trim((string) $d['comment_author_email']) === '') {
                $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
                $d['comment_author_email'] = 'guest@' . ($host !== '' ? $host : 'example.com');
            }
            return $d;
        }, 1);
    }

    /* ── ویرایشگر: بلوک‌ها ── */
    if (!empty($o['blocks_disabled'])) {
        $dis = (array) $o['blocks_disabled'];
        add_filter('allowed_block_types_all', function ($allowed) use ($dis) {
            $base = $allowed === true ? array_keys(WP_Block_Type_Registry::get_instance()->get_all_registered()) : (array) $allowed;
            return array_values(array_diff($base, $dis));
        }, 99);
    }

    /* ── ووکامرس ── */
    if ($on('wc_default_styles_off')) add_filter('woocommerce_enqueue_styles', '__return_empty_array');
    if ($on('wc_hide_sku')) add_filter('wc_product_sku_enabled', function ($e) { return is_admin() ? $e : false; });
    if ($on('wc_product_tags_off')) {
        add_action('init', function () { unregister_taxonomy_for_object_type('product_tag', 'product'); }, 100);
        add_action('admin_menu', function () { remove_submenu_page('edit.php?post_type=product', 'edit-tags.php?taxonomy=product_tag&post_type=product'); }, 999);
    }
    if ($on('wc_coupons')) {
        add_filter('woocommerce_coupons_enabled', '__return_false');
        add_action('admin_menu', function () {
            remove_submenu_page('woocommerce', 'edit.php?post_type=shop_coupon');
            remove_submenu_page('woocommerce-marketing', 'edit.php?post_type=shop_coupon');
        }, 9999);
    }
    if ($on('wc_checkout_fields')) {
        $rm = (array) $o['wc_checkout_fields_pick'];
        add_filter('woocommerce_checkout_fields', function ($fields) use ($rm) {
            foreach ($fields as $sec => $list) foreach ($rm as $k) { if (isset($fields[$sec][$k])) unset($fields[$sec][$k]); }
            return $fields;
        }, 99);
    }
    if ($on('wc_no_payment')) add_filter('woocommerce_cart_needs_payment', '__return_false');

    /* ── منوی مربوط به امکان‌های خاموش‌شده خودکار پنهان می‌شود ── */
    $hide = [];
    if ($on('elementor_ai')) {
        $hide[] = [['elementor', 'edit.php?post_type=elementor_library'], '#(^|[^a-z])ai([^a-z]|$)#i'];
        $hide[] = [['elementor', 'edit.php?post_type=elementor_library'], '#mcp|agent#i'];
    }
    if ($on('jetpack_blaze')) $hide[] = [['jetpack'], '#blaze#i'];
    if ($hide) {
        add_action('admin_menu', function () use ($hide) {
            global $submenu;
            foreach ($hide as $h) {
                foreach ($h[0] as $parent) {
                    foreach ((array) (isset($submenu[$parent]) ? $submenu[$parent] : []) as $it) {
                        if (!isset($it[2])) continue;
                        if (preg_match($h[1], $it[2]) || preg_match($h[1], mb_clean_title(isset($it[0]) ? $it[0] : ''))) remove_submenu_page($parent, $it[2]);
                    }
                }
            }
        }, 99999);
    }

    /* ── امکانات ویژه ── */
    if ($on('page_categories')) add_action('init', function () { register_taxonomy_for_object_type('category', 'page'); });

    if ($on('editor_height')) {
        $h = (int) $o['editor_height_px'];
        add_filter('tiny_mce_before_init', function ($i) use ($h) { $i['height'] = $h; return $i; });
        add_filter('wp_editor_settings', function ($s) use ($h) { $s['editor_height'] = $h; return $s; });
        add_action('admin_head', function () use ($h) { echo '<style>#wp-content-editor-container .wp-editor-area{min-height:' . $h . 'px}</style>'; });
    }

    if ($on('thumb_column')) {
        foreach ($types('thumb_column_types') as $t) {
            $cf = $t === 'page' ? 'manage_pages_columns' : ($t === 'post' ? 'manage_posts_columns' : "manage_{$t}_posts_columns");
            $af = $t === 'page' ? 'manage_pages_custom_column' : ($t === 'post' ? 'manage_posts_custom_column' : "manage_{$t}_posts_custom_column");
            add_filter($cf, function ($cols) {
                if (isset($cols['thumb'])) return $cols;
                $new = [];
                foreach ($cols as $k => $v) { $new[$k] = $v; if ($k === 'cb') $new['mb_thumb'] = 'تصویر'; }
                return isset($new['mb_thumb']) ? $new : array_merge(['mb_thumb' => 'تصویر'], $cols);
            });
            add_action($af, function ($col, $id) { if ($col === 'mb_thumb') echo has_post_thumbnail($id) ? get_the_post_thumbnail($id, [50, 50], ['style' => 'width:50px;height:50px;object-fit:cover;border-radius:6px']) : '—'; }, 10, 2);
        }
        add_action('admin_head', function () { echo '<style>.column-mb_thumb{width:64px}</style>'; });
    }

    if ($on('dup_posts')) {
        $dt = $types('dup_posts_types');
        $link = function ($actions, $post) use ($dt) {
            if (in_array($post->post_type, $dt, true) && current_user_can('edit_post', $post->ID)) {
                $url = wp_nonce_url(admin_url('admin.php?action=mb_dup_post&post=' . (int) $post->ID), 'mb_dup_' . (int) $post->ID);
                $actions['mb_dup'] = '<a class="mb-injected" href="' . esc_url($url) . '">تکثیر</a>';
            }
            return $actions;
        };
        add_filter('post_row_actions', $link, 10, 2);
        add_filter('page_row_actions', $link, 10, 2);
        add_action('admin_action_mb_dup_post', function () use ($dt) {
            $id = isset($_GET['post']) ? absint($_GET['post']) : 0;
            check_admin_referer('mb_dup_' . $id);
            $p = get_post($id);
            if (!$p || !in_array($p->post_type, $dt, true) || !current_user_can('edit_post', $id)) wp_die('اجازه‌ی این کار را ندارید.', '', ['response' => 403]);
            $new = wp_insert_post(wp_slash([
                'post_title' => $p->post_title . ' (کپی)', 'post_content' => $p->post_content, 'post_excerpt' => $p->post_excerpt, 'post_status' => 'draft',
                'post_type' => $p->post_type, 'post_parent' => $p->post_parent, 'menu_order' => $p->menu_order, 'comment_status' => $p->comment_status,
                'ping_status' => $p->ping_status, 'post_author' => get_current_user_id(),
            ]), true);
            if (is_wp_error($new)) wp_die(esc_html($new->get_error_message()));
            foreach (get_object_taxonomies($p->post_type) as $tax) {
                // برای تاکسونومی غیرسلسله‌مراتبی (مثل برچسب‌ها) باید نام ترم‌ها منتقل شود، نه شناسه‌ها
                $fields = is_taxonomy_hierarchical($tax) ? 'ids' : 'names';
                wp_set_object_terms($new, wp_get_object_terms($id, $tax, ['fields' => $fields]), $tax);
            }
            foreach (get_post_meta($id) as $k => $vals) {
                if (in_array($k, ['_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_elementor_css', '_elementor_element_cache'], true)) continue;
                foreach ($vals as $v) add_post_meta($new, $k, wp_slash(maybe_unserialize($v)));
            }
            wp_safe_redirect(admin_url('edit.php?post_type=' . $p->post_type . '&mb_dup=1'));
            exit;
        });
        add_action('admin_notices', function () { if (isset($_GET['mb_dup'])) echo '<div class="notice notice-success is-dismissible mb-keep"><p>کپی به‌صورت پیش‌نویس ساخته شد.</p></div>'; });
    }

    if ($on('dup_menus')) {
        add_action('admin_post_mb_dup_menu', function () {
            $mid = isset($_GET['menu']) ? absint($_GET['menu']) : 0;
            check_admin_referer('mb_dup_menu_' . $mid);
            if (!current_user_can('edit_theme_options')) wp_die('اجازه‌ی این کار را ندارید.', '', ['response' => 403]);
            $menu = wp_get_nav_menu_object($mid);
            if (!$menu) wp_die('منو پیدا نشد.');
            $new = wp_create_nav_menu($menu->name . ' (کپی)');
            if (is_wp_error($new)) wp_die(esc_html($new->get_error_message()));
            $map = [];
            $items = wp_get_nav_menu_items($mid, ['post_status' => 'any']);
            foreach ((array) $items as $it) {
                $map[$it->db_id] = wp_update_nav_menu_item($new, 0, [
                    'menu-item-object-id' => $it->object_id, 'menu-item-object' => $it->object, 'menu-item-parent-id' => 0, 'menu-item-position' => $it->menu_order,
                    'menu-item-type' => $it->type, 'menu-item-title' => $it->title, 'menu-item-url' => $it->url, 'menu-item-description' => $it->description,
                    'menu-item-attr-title' => $it->attr_title, 'menu-item-target' => $it->target, 'menu-item-classes' => implode(' ', (array) $it->classes),
                    'menu-item-xfn' => $it->xfn, 'menu-item-status' => 'publish',
                ]);
            }
            foreach ((array) $items as $it) {
                if ($it->menu_item_parent && isset($map[$it->menu_item_parent], $map[$it->db_id]) && !is_wp_error($map[$it->db_id])) update_post_meta($map[$it->db_id], '_menu_item_menu_item_parent', (int) $map[$it->menu_item_parent]);
            }
            wp_safe_redirect(admin_url('nav-menus.php?action=edit&menu=' . (int) $new));
            exit;
        });
        add_action('admin_footer-nav-menus.php', function () {
            $mid = isset($_REQUEST['menu']) ? absint($_REQUEST['menu']) : (int) get_user_option('nav_menu_recently_edited');
            if (!$mid) return;
            $url = wp_nonce_url(admin_url('admin-post.php?action=mb_dup_menu&menu=' . $mid), 'mb_dup_menu_' . $mid);
            echo '<script>jQuery(function($){var b=$(".publishing-action").first();if(b.length)b.prepend(\'<a class="button mb-dup-menu mb-injected" style="margin-left:6px" href="' . esc_url($url) . '">تکثیر منو</a>\');});</script>';
        });
    }

    if ($on('elementor_tinymce')) {
        add_filter('mce_buttons_2', function ($b) { $b[] = 'mb_elementor_listbox'; return $b; });
        add_filter('tiny_mce_before_init', function ($i) {
            $prev = !empty($i['setup']) ? $i['setup'] : 'null';
            $i['setup'] = 'function(ed){var p=' . $prev . ';if(typeof p==="function")p(ed);if(window.mbTinymceSetup)window.mbTinymceSetup(ed);}';
            return $i;
        });
        add_action('admin_print_footer_scripts', function () {
            if (!current_user_can('edit_posts')) return;
            $items = [];
            foreach (get_posts(['post_type' => 'elementor_library', 'posts_per_page' => 100, 'post_status' => 'publish']) as $t) {
                $items[] = ['text' => $t->post_title, 'value' => '[elementor-template id="' . (int) $t->ID . '"]'];
            }
            if (!$items) $items[] = ['text' => 'هیچ قالبی پیدا نشد', 'value' => ''];
            echo '<script>window.mbTinymceSetup=function(ed){ed.addButton("mb_elementor_listbox",{type:"listbox",text:"قالب المنتور",icon:"template",tooltip:"درج قالب المنتور",values:' . wp_json_encode($items) . ',onselect:function(){if(this.value()){ed.insertContent(this.value());}}});};</script>';
        }, 20);
    }

    if ($on('ajax_publish')) {
        $pt = $types('ajax_publish_types');
        add_action('wp_ajax_mb_ajax_publish', function () use ($pt) {
            $id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
            $form = isset($_POST['form_data']) ? wp_unslash($_POST['form_data']) : '';
            $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
            if (!$id || $form === '') wp_send_json_error(['message' => 'اطلاعات نوشته کامل نیست.']);
            if (!wp_verify_nonce($nonce, 'update-post_' . $id) && !wp_verify_nonce($nonce, 'add-post')) wp_send_json_error(['message' => 'نشست شما منقضی شده است. صفحه را یک‌بار رفرش کنید.'], 403);
            $post = get_post($id);
            if (!$post || !in_array($post->post_type, $pt, true)) wp_send_json_error(['message' => 'این نوع محتوا پشتیبانی نمی‌شود.']);
            if (!current_user_can('edit_post', $id)) wp_send_json_error(['message' => 'اجازه‌ی ویرایش این مورد را ندارید.'], 403);
            parse_str($form, $data);
            $orig = $_POST;
            $_POST = wp_slash($data);
            $_POST['post_ID'] = $id;
            if (current_user_can('publish_post', $id)) $_POST['publish'] = 'Publish';
            if (!function_exists('edit_post')) require_once ABSPATH . 'wp-admin/includes/post.php';
            $res = edit_post();
            $_POST = $orig;
            if (is_wp_error($res) || !$res) wp_send_json_error(['message' => is_wp_error($res) ? $res->get_error_message() : 'ذخیره انجام نشد.'], 500);
            $p = get_post($id);
            wp_send_json_success(['message' => 'ذخیره شد.', 'edit_link' => get_edit_post_link($id, 'raw'), 'view_link' => get_permalink($id), 'status' => $p->post_status, 'post_id' => $id]);
        });
        add_action('admin_enqueue_scripts', function ($hook) use ($pt) {
            if (!in_array($hook, ['post.php', 'post-new.php'], true)) return;
            $s = get_current_screen();
            if (!$s || !in_array($s->post_type, $pt, true) || (method_exists($s, 'is_block_editor') && $s->is_block_editor())) return;
            $js = 'jQuery(function($){var busy=false;$(document).on("click","#publish",function(e){e.preventDefault();if(busy)return;var $b=$(this),$f=$("#post"),id=$("#post_ID").val();if(!id){alert("شناسه پیدا نشد. صفحه را رفرش کنید.");return}'
                . 'if(window.tinyMCE)tinyMCE.triggerSave();busy=true;var old=$b.val();$b.val("در حال ذخیره...").prop("disabled",true);'
                . '$.post(ajaxurl,{action:"mb_ajax_publish",post_id:id,nonce:$("[name=_wpnonce]").val(),form_data:$f.serialize()}).done(function(r){busy=false;if(!r.success){alert((r.data&&r.data.message)||"خطا در ذخیره‌سازی.");$b.val(old).prop("disabled",false);return}'
                . '$("#message").remove();$("#wpbody-content").prepend(\'<div id="message" class="notice notice-success is-dismissible mb-keep"><p><strong>\'+r.data.message+\'</strong> <a href="\'+r.data.view_link+\'" target="_blank">مشاهده</a></p></div>\');'
                . 'if(r.data.edit_link&&history.replaceState)history.replaceState({},document.title,r.data.edit_link);if(r.data.edit_link)$f.attr("action",r.data.edit_link);'
                . '$b.val(r.data.status==="publish"?"به‌روزرسانی":old).prop("disabled",false).css({background:"#00a32a",borderColor:"#00a32a"});setTimeout(function(){$b.css({background:"",borderColor:""})},1200);'
                . '}).fail(function(){busy=false;alert("ارتباط با سرور برقرار نشد.");$b.val(old).prop("disabled",false)});});});';
            wp_add_inline_script('jquery', $js);
        });
    }

    if ($on('post_export')) {
        $et = $types('post_export_types');
        $link = function ($actions, $post) use ($et) {
            if (in_array($post->post_type, $et, true) && current_user_can('export') && current_user_can('edit_post', $post->ID)) {
                $url = wp_nonce_url(admin_url('admin.php?action=mb_export_post&post=' . (int) $post->ID), 'mb_exp_' . (int) $post->ID);
                $actions['mb_export'] = '<a class="mb-injected" href="' . esc_url($url) . '">برون‌بری XML</a>';
            }
            return $actions;
        };
        add_filter('post_row_actions', $link, 10, 2);
        add_filter('page_row_actions', $link, 10, 2);
        add_action('admin_action_mb_export_post', function () use ($et) {
            $id = isset($_GET['post']) ? absint($_GET['post']) : 0;
            check_admin_referer('mb_exp_' . $id);
            $p = get_post($id);
            if (!$p || !in_array($p->post_type, $et, true) || !current_user_can('export') || !current_user_can('edit_post', $id)) wp_die('اجازه‌ی این کار را ندارید.', '', ['response' => 403]);
            global $wpdb;
            $a = get_userdata($p->post_author);
            $x = '<?xml version="1.0" encoding="UTF-8" ?>' . "\n" . '<rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:wfw="http://wellformedweb.org/CommentAPI/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/">' . "\n<channel>\n";
            $x .= '<title>' . esc_html(get_bloginfo('name')) . "</title>\n<link>" . esc_url(home_url()) . "</link>\n<description>" . esc_html(get_bloginfo('description')) . "</description>\n<pubDate>" . gmdate('D, d M Y H:i:s +0000') . "</pubDate>\n<language>" . esc_html(get_bloginfo('language')) . "</language>\n<wp:wxr_version>1.2</wp:wxr_version>\n<wp:base_site_url>" . esc_url(network_home_url()) . "</wp:base_site_url>\n<wp:base_blog_url>" . esc_url(home_url()) . "</wp:base_blog_url>\n";
            if ($a) $x .= '<wp:author><wp:author_id>' . (int) $a->ID . '</wp:author_id><wp:author_login>' . mb_wxr_cdata($a->user_login) . '</wp:author_login><wp:author_email>' . mb_wxr_cdata($a->user_email) . '</wp:author_email><wp:author_display_name>' . mb_wxr_cdata($a->display_name) . "</wp:author_display_name></wp:author>\n";
            $x .= "<item>\n<title>" . esc_html($p->post_title) . "</title>\n<link>" . esc_url(get_permalink($id)) . "</link>\n<pubDate>" . esc_html(mysql2date('D, d M Y H:i:s +0000', $p->post_date_gmt, false)) . "</pubDate>\n<dc:creator>" . mb_wxr_cdata($a ? $a->user_login : '') . "</dc:creator>\n<guid isPermaLink=\"false\">" . esc_url(get_the_guid($id)) . "</guid>\n<description></description>\n<content:encoded>" . mb_wxr_cdata($p->post_content) . "</content:encoded>\n<excerpt:encoded>" . mb_wxr_cdata($p->post_excerpt) . "</excerpt:encoded>\n";
            $x .= '<wp:post_id>' . $id . "</wp:post_id>\n<wp:post_date>" . mb_wxr_cdata($p->post_date) . "</wp:post_date>\n<wp:post_date_gmt>" . mb_wxr_cdata($p->post_date_gmt) . "</wp:post_date_gmt>\n<wp:post_modified>" . mb_wxr_cdata($p->post_modified) . "</wp:post_modified>\n<wp:post_modified_gmt>" . mb_wxr_cdata($p->post_modified_gmt) . "</wp:post_modified_gmt>\n<wp:comment_status>" . mb_wxr_cdata($p->comment_status) . "</wp:comment_status>\n<wp:ping_status>" . mb_wxr_cdata($p->ping_status) . "</wp:ping_status>\n<wp:post_name>" . mb_wxr_cdata($p->post_name) . "</wp:post_name>\n<wp:status>" . mb_wxr_cdata($p->post_status) . "</wp:status>\n<wp:post_parent>" . (int) $p->post_parent . "</wp:post_parent>\n<wp:menu_order>" . (int) $p->menu_order . "</wp:menu_order>\n<wp:post_type>" . mb_wxr_cdata($p->post_type) . "</wp:post_type>\n<wp:post_password>" . mb_wxr_cdata($p->post_password) . "</wp:post_password>\n<wp:is_sticky>" . (is_sticky($id) ? 1 : 0) . "</wp:is_sticky>\n";
            foreach (get_object_taxonomies($p->post_type) as $tax) {
                foreach ((array) wp_get_object_terms($id, $tax) as $t) $x .= '<category domain="' . esc_attr($tax) . '" nicename="' . esc_attr($t->slug) . '">' . mb_wxr_cdata($t->name) . "</category>\n";
            }
            $metas = $wpdb->get_results($wpdb->prepare("SELECT meta_key, meta_value FROM $wpdb->postmeta WHERE post_id = %d", $id));
            foreach ((array) $metas as $m) {
                if ($m->meta_key === '_edit_lock') continue;
                $x .= '<wp:postmeta><wp:meta_key>' . mb_wxr_cdata($m->meta_key) . '</wp:meta_key><wp:meta_value>' . mb_wxr_cdata($m->meta_value) . "</wp:meta_value></wp:postmeta>\n";
            }
            $x .= "</item>\n</channel>\n</rss>\n";
            nocache_headers();
            header('Content-Type: application/xml; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . sanitize_file_name(($p->post_name ? $p->post_name : 'post-' . $id) . '-' . gmdate('Y-m-d') . '.xml') . '"');
            echo $x;
            exit;
        });
    }

    if ($o['media_mode'] === 'infinite') add_filter('media_library_infinite_scrolling', '__return_true');
    if ($o['media_mode'] === 'loadmore') add_filter('media_library_infinite_scrolling', '__return_false');
    if ($o['media_mode'] !== 'default') { $mpp = (int) $o['media_per_page']; add_filter('upload_per_page', function () use ($mpp) { return $mpp; }); }

    if ($on('vazir_front')) {
        $sel = trim(preg_replace('/[^a-zA-Z0-9\s,.#*:\[\]=\-_>+~"\'()]/', '', (string) $o['vazir_selectors']));
        if ($sel === '') $sel = 'body';
        add_action('admin_head', function () {
            $u = MB_URL . 'assets/fonts/';
            echo '<style>@font-face{font-family:"MB Vazirmatn";font-weight:400;font-display:swap;src:url("' . esc_url($u . 'Vazirmatn-Regular.woff2') . '") format("woff2")}@font-face{font-family:"MB Vazirmatn";font-weight:700;font-display:swap;src:url("' . esc_url($u . 'Vazirmatn-Bold.woff2') . '") format("woff2")}body.wp-admin,#wpcontent,#wpbody,#wpbody-content,.wrap,input,textarea,select,button,.wp-core-ui{font-family:"MB Vazirmatn",Tahoma,sans-serif!important}</style>';
        });
        add_action('wp_head', function () use ($sel) {
            $u = MB_URL . 'assets/fonts/';
            echo '<link rel="preload" href="' . esc_url($u . 'Vazirmatn-Regular.woff2') . '" as="font" type="font/woff2" crossorigin>';
            echo '<style id="mb-vazir">@font-face{font-family:"MB Vazirmatn";font-weight:400;font-display:swap;src:url("' . esc_url($u . 'Vazirmatn-Regular.woff2') . '") format("woff2")}@font-face{font-family:"MB Vazirmatn";font-weight:500;font-display:swap;src:url("' . esc_url($u . 'Vazirmatn-Medium.woff2') . '") format("woff2")}@font-face{font-family:"MB Vazirmatn";font-weight:700;font-display:swap;src:url("' . esc_url($u . 'Vazirmatn-Bold.woff2') . '") format("woff2")}' . $sel . '{font-family:"MB Vazirmatn",Tahoma,sans-serif!important}</style>';
        }, 5);
    }

    if ($on('reading_resume')) {
        add_action('wp_footer', function () {
            if (!is_singular('post')) return;
            echo '<script>(function(){try{var k="mb-read-"+location.pathname,s=parseInt(localStorage.getItem(k)||"0",10);if(!location.hash&&s>200)window.scrollTo({top:s,behavior:"instant"});var t;window.addEventListener("scroll",function(){clearTimeout(t);t=setTimeout(function(){localStorage.setItem(k,String(Math.round(window.scrollY)))},300)},{passive:true})}catch(e){}})();</script>';
        });
    }

    if ($on('copy_credit')) {
        $cfg = ['t' => (string) $o['copy_credit_text'], 'min' => (int) $o['copy_credit_min'], 'site' => get_bloginfo('name')];
        add_action('wp_footer', function () use ($cfg) {
            echo '<script>(function(c){document.addEventListener("copy",function(e){var s=window.getSelection();if(!s||!s.rangeCount)return;var txt=s.toString();if(txt.trim().length<c.min)return;var a=document.activeElement;if(a&&/INPUT|TEXTAREA/.test(a.tagName))return;'
                . 'var line=c.t.replace("{title}",document.title).replace("{url}",location.href).replace("{site}",c.site);var d=document.createElement("div");d.appendChild(s.getRangeAt(0).cloneContents());'
                . 'var esc=function(x){var p=document.createElement("p");p.textContent=x;return p.innerHTML};e.clipboardData.setData("text/html",d.innerHTML+"<br><br>"+esc(line));e.clipboardData.setData("text/plain",txt+"\n\n"+line);e.preventDefault()})})(' . wp_json_encode($cfg) . ');</script>';
        }, 999);
    }

    if ($on('elementor_clickable')) {
        // قلاب‌های دقیقِ سازگار با المنتور (مطابق افزونه‌ی مرجعِ کارکرد):
        // section/column از section_advanced و بقیه (ویجت‌ها و container) از common/_section_style
        $ctl = function ($el) {
            if (!is_object($el) || !method_exists($el, 'get_name')) return;
            if (!in_array($el->get_name(), ['section', 'column', 'container'], true)) return;
            if ($el->get_controls('mb_click_link')) return;
            $el->start_controls_section('mb_click_section', ['label' => 'لینک کامل (مدیریت کارایی)', 'tab' => \Elementor\Controls_Manager::TAB_ADVANCED]);
            $el->add_control('mb_click_link', ['label' => 'لینک', 'type' => \Elementor\Controls_Manager::URL, 'dynamic' => ['active' => true], 'placeholder' => 'https://', 'show_external' => true]);
            $el->end_controls_section();
        };
        add_action('elementor/element/section/section_advanced/after_section_end', $ctl, 1);
        add_action('elementor/element/column/section_advanced/after_section_end', $ctl, 1);
        add_action('elementor/element/container/section_advanced/after_section_end', $ctl, 1);
        add_action('elementor/element/common/_section_style/after_section_end', $ctl, 1);
        add_action('elementor/frontend/before_render', function ($el) {
            if (!is_object($el) || !method_exists($el, 'get_settings_for_display')) return;
            $l = $el->get_settings_for_display('mb_click_link');
            if (empty($l['url'])) return;
            $url = esc_url_raw($l['url']);
            if (!wp_http_validate_url($url)) return;
            $el->add_render_attribute('_wrapper', 'class', 'mb-clickable');
            $el->add_render_attribute('_wrapper', 'data-mb-href', esc_url($url));
            if (!empty($l['is_external'])) $el->add_render_attribute('_wrapper', 'data-mb-blank', '1');
        }, 1);
        add_action('wp_footer', function () {
            echo '<style>.mb-clickable{cursor:pointer}</style><script>(function(){function go(el,ev){var u=el.getAttribute("data-mb-href");if(!u)return;if(ev&&(ev.ctrlKey||ev.metaKey||el.getAttribute("data-mb-blank")))window.open(u,"_blank","noopener");else location.href=u}'
                . 'document.addEventListener("click",function(e){var el=e.target.closest(".mb-clickable");if(!el||e.target.closest("a,button,input,select,textarea,label,summary,[role=button]"))return;go(el,e)});'
                . 'document.querySelectorAll(".mb-clickable").forEach(function(el){el.setAttribute("role","link");el.setAttribute("tabindex","0");el.addEventListener("keydown",function(e){if(e.key==="Enter"&&e.target===el)go(el,e)})})})();</script>';
        });
    }

    /* شرایط نمایش پیشرفته المنتور (Visibility Conditions) */
    if ($on('elementor_visibility')) {
        $vis_ctl = function ($el) {
            if (!is_object($el) || !method_exists($el, 'get_name')) return;
            if ($el->get_controls('mb_vis_enabled')) return;
            $el->start_controls_section('mb_vis_section', ['label' => 'شرایط نمایش (مدیریت کارایی)', 'tab' => \Elementor\Controls_Manager::TAB_ADVANCED]);
            $el->add_control('mb_vis_enabled', ['label' => 'فعال‌سازی شرایط نمایش', 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => '']);
            $el->add_control('mb_vis_action', ['label' => 'وقتی شرایط برقرار است', 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'hide', 'options' => ['hide' => 'مخفی شود', 'show' => 'نمایش داده شود'], 'condition' => ['mb_vis_enabled' => 'yes']]);
            $el->add_control('mb_vis_logic', ['label' => 'نوع شرط', 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'all', 'options' => ['all' => 'همه‌ی شرط‌ها', 'any' => 'حداقل یکی'], 'condition' => ['mb_vis_enabled' => 'yes']]);
            $el->add_control('mb_vis_keep', ['label' => 'نگه‌داشتن HTML (مخفی با CSS)', 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => '', 'condition' => ['mb_vis_enabled' => 'yes']]);
            $el->add_control('mb_vis_login', ['label' => 'وضعیت ورود', 'type' => \Elementor\Controls_Manager::SELECT, 'default' => '', 'options' => ['' => '—', 'in' => 'کاربر واردشده', 'out' => 'مهمان (واردنشده)'], 'condition' => ['mb_vis_enabled' => 'yes']]);
            $roles = [];
            if (function_exists('wp_roles')) foreach (wp_roles()->names as $rk => $rn) $roles[$rk] = translate_user_role($rn);
            $el->add_control('mb_vis_roles', ['label' => 'نقش کاربر', 'type' => \Elementor\Controls_Manager::SELECT2, 'multiple' => true, 'options' => $roles, 'condition' => ['mb_vis_enabled' => 'yes']]);
            $el->add_control('mb_vis_devices', ['label' => 'دستگاه', 'type' => \Elementor\Controls_Manager::SELECT2, 'multiple' => true, 'options' => ['desktop' => 'دسکتاپ', 'tablet' => 'تبلت', 'mobile' => 'موبایل'], 'condition' => ['mb_vis_enabled' => 'yes']]);
            $el->add_control('mb_vis_browser', ['label' => 'مرورگر', 'type' => \Elementor\Controls_Manager::SELECT2, 'multiple' => true, 'options' => ['chrome' => 'Chrome', 'firefox' => 'Firefox', 'safari' => 'Safari', 'edge' => 'Edge', 'opera' => 'Opera', 'ie' => 'IE'], 'condition' => ['mb_vis_enabled' => 'yes']]);
            $el->add_control('mb_vis_from', ['label' => 'از تاریخ', 'type' => \Elementor\Controls_Manager::DATE_TIME, 'condition' => ['mb_vis_enabled' => 'yes']]);
            $el->add_control('mb_vis_to', ['label' => 'تا تاریخ', 'type' => \Elementor\Controls_Manager::DATE_TIME, 'condition' => ['mb_vis_enabled' => 'yes']]);
            $el->add_control('mb_vis_days', ['label' => 'روزهای هفته', 'type' => \Elementor\Controls_Manager::SELECT2, 'multiple' => true, 'options' => ['sat' => 'شنبه', 'sun' => 'یکشنبه', 'mon' => 'دوشنبه', 'tue' => 'سه‌شنبه', 'wed' => 'چهارشنبه', 'thu' => 'پنجشنبه', 'fri' => 'جمعه'], 'condition' => ['mb_vis_enabled' => 'yes']]);
            $el->add_control('mb_vis_url', ['label' => 'آدرس صفحه شامل', 'type' => \Elementor\Controls_Manager::TEXT, 'placeholder' => 'مثلاً /shop', 'condition' => ['mb_vis_enabled' => 'yes']]);
            $el->end_controls_section();
        };
        add_action('elementor/element/section/section_advanced/after_section_end', $vis_ctl, 2);
        add_action('elementor/element/column/section_advanced/after_section_end', $vis_ctl, 2);
        add_action('elementor/element/container/section_advanced/after_section_end', $vis_ctl, 2);
        add_action('elementor/element/common/_section_style/after_section_end', $vis_ctl, 2);

        $eval = function ($el) {
            $s = $el->get_settings_for_display();
            if (empty($s['mb_vis_enabled']) || $s['mb_vis_enabled'] !== 'yes') return null;
            $checks = [];
            if (!empty($s['mb_vis_login'])) $checks[] = ($s['mb_vis_login'] === 'in') === is_user_logged_in();
            if (!empty($s['mb_vis_roles'])) {
                $u = wp_get_current_user();
                $checks[] = (bool) array_intersect((array) $s['mb_vis_roles'], (array) $u->roles);
            }
            if (!empty($s['mb_vis_devices'])) $checks[] = in_array(mb_vis_device(), (array) $s['mb_vis_devices'], true);
            if (!empty($s['mb_vis_browser'])) $checks[] = in_array(mb_vis_browser(), (array) $s['mb_vis_browser'], true);
            $now = current_time('timestamp');
            if (!empty($s['mb_vis_from'])) $checks[] = $now >= strtotime($s['mb_vis_from']);
            if (!empty($s['mb_vis_to'])) $checks[] = $now <= strtotime($s['mb_vis_to']);
            if (!empty($s['mb_vis_days'])) {
                $map = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];
                $checks[] = in_array($map[(int) current_time('w')], (array) $s['mb_vis_days'], true);
            }
            if (!empty($s['mb_vis_url'])) {
                $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
                $checks[] = strpos($uri, (string) $s['mb_vis_url']) !== false;
            }
            if (!$checks) return null;
            $met = ($s['mb_vis_logic'] === 'any') ? in_array(true, $checks, true) : !in_array(false, $checks, true);
            return ($s['mb_vis_action'] === 'show') ? !$met : $met;
        };
        foreach (['section', 'container', 'column', 'widget', 'repeater'] as $t) {
            add_filter("elementor/frontend/$t/should_render", function ($should, $el) use ($eval) {
                if (!$should || !is_object($el) || !method_exists($el, 'get_settings_for_display')) return $should;
                $hide = $eval($el);
                if ($hide === null) return $should;
                $s = $el->get_settings_for_display();
                if (!empty($s['mb_vis_keep']) && $s['mb_vis_keep'] === 'yes') return $should;
                return $hide ? false : $should;
            }, 99999, 2);
        }
        add_action('elementor/frontend/before_render', function ($el) use ($eval) {
            if (!is_object($el) || !method_exists($el, 'get_settings_for_display')) return;
            $hide = $eval($el);
            if ($hide !== true) return;
            $s = $el->get_settings_for_display();
            if (empty($s['mb_vis_keep']) || $s['mb_vis_keep'] !== 'yes') return;
            $el->add_render_attribute('_wrapper', 'class', 'mb-vis-hidden');
            $el->add_render_attribute('_wrapper', 'style', 'display:none!important');
        }, 999);
    }

    if ($on('iran_phone_elementor')) {
        add_action('elementor_pro/forms/validation', function ($record, $ajax) {
            foreach ((array) $record->get('fields') as $id => $f) {
                if (!isset($f['type']) || $f['type'] !== 'tel' || trim((string) $f['value']) === '') continue;
                if (mb_ir_mobile($f['value']) === '') $ajax->add_error($id, 'لطفاً شماره‌ی موبایل معتبر (مثل ۰۹۱۲۳۴۵۶۷۸۹) وارد کنید.');
            }
        }, 10, 2);
        add_action('wp_footer', function () {
            echo '<script>document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll(\'.elementor-field-type-tel input[type="tel"]\').forEach(function(i){i.maxLength=11;i.addEventListener("input",function(){this.value=this.value.replace(/[۰-۹]/g,function(d){return "۰۱۲۳۴۵۶۷۸۹".indexOf(d)}).replace(/[^0-9]/g,"").substring(0,11)})})});</script>';
        });
    }
    if ($on('iran_phone_gf')) {
        add_filter('gform_field_validation', function ($result, $value, $form, $field) {
            if ($field->type === 'phone' && trim((string) $value) !== '' && mb_ir_mobile($value) === '') {
                $result['is_valid'] = false;
                $result['message'] = 'لطفاً شماره‌ی موبایل معتبر (مثل ۰۹۱۲۳۴۵۶۷۸۹) وارد کنید.';
            }
            return $result;
        }, 10, 4);
        add_filter('gform_pre_validation', function ($form) {
            foreach ($form['fields'] as $f) {
                if ($f->type === 'phone' && isset($_POST['input_' . $f->id])) $_POST['input_' . $f->id] = mb_ir_mobile($_POST['input_' . $f->id]) ?: $_POST['input_' . $f->id];
            }
            return $form;
        });
    }

    if ($on('admin_palette')) {
        $pals = isset($o['palettes_list']) && is_array($o['palettes_list']) ? $o['palettes_list'] : [];
        if (!$pals) $pals = [['name' => 'پالت من', 'c1' => '#17212B', 'c2' => '#124A53', 'c3' => '#AB0104', 'c4' => '#FFB926']];
        add_action('admin_init', function () use ($pals) {
            foreach ($pals as $i => $p) {
                $v = substr(md5($p['c1'] . $p['c2'] . $p['c3'] . $p['c4']), 0, 8);
                wp_admin_css_color('mb_pal_' . $i, $p['name'], admin_url('admin-ajax.php?action=mb_colors_css&i=' . $i . '&v=' . $v), [$p['c1'], $p['c2'], $p['c3'], $p['c4']], ['base' => '#fff', 'focus' => '#fff', 'current' => '#fff']);
            }
        });
        add_action('wp_ajax_mb_colors_css', function () use ($pals) {
            $i = isset($_GET['i']) ? (int) $_GET['i'] : 0;
            $p = isset($pals[$i]) ? $pals[$i] : $pals[0];
            nocache_headers();
            header('Content-Type: text/css; charset=utf-8');
            header('Cache-Control: private, max-age=86400');
            echo mb_palette_css(['palette_c1' => $p['c1'], 'palette_c2' => $p['c2'], 'palette_c3' => $p['c3'], 'palette_c4' => $p['c4']]);
            exit;
        });
    }

    // نشان‌گذاری بصری افزونه‌های ما: هر دکمه/لینکی که خودمان اضافه کرده‌ایم زمینه‌ی متمایز دارد
    if ($on('dup_posts') || $on('dup_menus') || $on('post_export') || $on('elementor_tinymce')) {
        add_action('admin_head', function () {
            echo '<style>.mb-injected{background:#FFF3D6!important;border-radius:5px;padding:1px 6px!important;box-shadow:inset 0 0 0 1px #FFB92666}.mb-injected:hover{background:#FFE9B8!important}</style>';
        });
    }

    if ($on('plugin_logo_column')) {
        add_filter('manage_plugins_columns', function ($c) {
            $n = [];
            foreach ($c as $k => $v) { if ($k === 'name') $n['mb_logo'] = ''; $n[$k] = $v; }
            return isset($n['mb_logo']) ? $n : array_merge(['mb_logo' => ''], $c);
        });
        add_action('manage_plugins_custom_column', function ($col, $file, $data) {
            if ($col !== 'mb_logo') return;
            static $icons = null;
            if ($icons === null) {
                $icons = [];
                $t = get_site_transient('update_plugins');
                foreach (['response', 'no_update'] as $k) {
                    foreach ((array) (is_object($t) && isset($t->$k) ? $t->$k : []) as $f => $info) {
                        $i = isset($info->icons) ? (array) $info->icons : [];
                        $u = isset($i['svg']) ? $i['svg'] : (isset($i['2x']) ? $i['2x'] : (isset($i['1x']) ? $i['1x'] : ''));
                        if ($u) $icons[$f] = $u;
                    }
                }
            }
            $name = isset($data['Name']) ? $data['Name'] : $file;
            if (isset($icons[$file])) echo '<img src="' . esc_url($icons[$file]) . '" alt="" width="40" height="40" style="border-radius:8px;display:block">';
            else echo '<span style="display:grid;place-items:center;width:40px;height:40px;border-radius:8px;background:#124A53;color:#fff;font-weight:700">' . esc_html(function_exists('mb_substr') ? mb_substr(wp_strip_all_tags($name), 0, 1) : substr($name, 0, 1)) . '</span>';
        }, 10, 3);
        add_action('admin_head-plugins.php', function () { echo '<style>.plugins .column-mb_logo{width:56px;padding-right:8px}</style>'; });
    }

    /* ── قابلیت‌های تازه ۲٫۵ ── */
    if ($on('rankmath_currency')) {
        $cur = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $o['rankmath_currency_code']));
        if ($cur === '') $cur = 'IRR';
        add_filter('rank_math/snippet/rich_snippet_product_entity', function ($entity) use ($cur) {
            if (isset($entity['offers'])) {
                if (isset($entity['offers'][0])) {
                    foreach ($entity['offers'] as $i => $of) $entity['offers'][$i]['priceCurrency'] = $cur;
                } else {
                    $entity['offers']['priceCurrency'] = $cur;
                }
            }
            return $entity;
        }, 99);
    }

    if ($on('elementor_loader')) {
        add_action('elementor/editor/before_enqueue_scripts', function () {
            echo '<style>body.elementor-panel-loading #elementor-panel-state-loading{display:none!important}</style>';
        });
    }

    if ($on('remove_author_link')) {
        add_filter('the_author_posts_link', function ($link) {
            return '<span class="author">' . esc_html(get_the_author()) . '</span>';
        }, 99);
    }

    if ($on('admin_dark')) {
        add_action('admin_head', function () { echo '<style id="mb-admin-dark">' . mb_admin_dark_css() . '</style>'; }, 99);
    }

    if ($on('image_sizes_off')) add_filter('intermediate_image_sizes_advanced', function () { return []; }, 999);
    if ($on('big_image_off')) add_filter('big_image_size_threshold', '__return_false');

    if ($on('wc_auto_complete')) {
        add_filter('woocommerce_payment_complete_order_status', function ($status, $order_id, $order) {
            return 'completed';
        }, 99, 3);
    }
    if ($on('wc_quantity_off')) {
        // فیلد تعداد حذف می‌شود؛ هر سفارش حداکثر یک عدد از هر محصول (sold individually)
        add_filter('woocommerce_is_sold_individually', '__return_true', 99);
        add_filter('woocommerce_quantity_input_args', function ($args) { $args['input_value'] = 1; $args['min_value'] = 1; $args['max_value'] = 1; return $args; }, 99);
    }
    if ($on('wc_already_bought')) {
        add_action('woocommerce_single_product_summary', function () {
            global $product;
            if (!$product || !is_user_logged_in()) return;
            if (!function_exists('wc_customer_bought_product')) return;
            $u = wp_get_current_user();
            if (wc_customer_bought_product($u->user_email, $u->ID, $product->get_id())) {
                echo '<div class="mb-bought" style="background:#E2EFF1;border:1px solid #124A5333;color:#124A53;border-radius:10px;padding:12px 16px;margin:0 0 16px;font-weight:600">شما این محصول را قبلاً خریده‌اید؛ نیازی به خرید دوباره نیست.</div>';
            }
        }, 25);
        add_filter('woocommerce_is_purchasable', function ($purchasable, $product) {
            if (!$purchasable || !is_user_logged_in() || !function_exists('wc_customer_bought_product')) return $purchasable;
            $u = wp_get_current_user();
            return wc_customer_bought_product($u->user_email, $u->ID, $product->get_id()) ? false : $purchasable;
        }, 99, 2);
    }

    if (trim((string) $o['upload_block_ext']) !== '') {
        $exts = array_filter(array_map('trim', explode(',', strtolower((string) $o['upload_block_ext']))));
        $exts = array_map(function ($e) { return ltrim($e, '.'); }, $exts);
        add_filter('wp_handle_upload_prefilter', function ($file) use ($exts) {
            $ext = strtolower(pathinfo(isset($file['name']) ? $file['name'] : '', PATHINFO_EXTENSION));
            if ($ext !== '' && in_array($ext, $exts, true)) {
                $file['error'] = 'این نوع فایل مجاز نیست (' . $ext . ').';
            }
            return $file;
        });
    }

    if ($on('tinymce_snippet')) {
        $strip = function ($buttons) {
            if (!is_array($buttons)) return $buttons;
            foreach ($buttons as $i => $b) {
                if (is_string($b) && preg_match('/code\s*snippet|codesnippet|snippet/i', $b)) unset($buttons[$i]);
            }
            return array_values($buttons);
        };
        foreach (['mce_buttons', 'mce_buttons_2', 'mce_buttons_3', 'mce_buttons_4'] as $h) add_filter($h, $strip, 999);
    }

    if ($on('disable_search')) {
        add_action('parse_query', function ($q) {
            if (is_admin() || !$q->is_main_query() || !$q->is_search()) return;
            wp_safe_redirect(home_url('/'), 302);
            exit;
        }, 1);
        add_filter('get_search_form', function () { return ''; }, 99);
    }

    if ($on('generator_all')) {
        // حذف همه‌ی برچسب‌های generator (هسته و همه‌ی افزونه‌ها) با یک regex سبک
        add_action('template_redirect', function () {
            if (is_feed() || is_embed()) return;
            ob_start(function ($html) {
                if (!is_string($html) || stripos($html, '<html') === false) return $html;
                return preg_replace('#<meta\b[^>]*\bname=["\']generator["\'][^>]*>#i', '', $html);
            });
        }, 2);
    }

    if ($on('restore_widgets_menu')) {
        $n = max(1, min(4, (int) $o['restore_widgets_num']));
        add_action('widgets_init', function () use ($n) {
            if (!empty($GLOBALS['wp_registered_sidebars'])) return; // قالب خودش ناحیه دارد؛ دست نمی‌زنیم
            for ($i = 1; $i <= $n; $i++) {
                register_sidebar([
                    'id' => 'mb-sidebar-' . $i,
                    'name' => 'ناحیه‌ی ابزارک ' . $i,
                    'description' => 'ساخته‌ی مدیریت کارایی. با شورت‌کد [mb_sidebar id="mb-sidebar-' . $i . '"] در هر جای سایت (از جمله المنتور) نمایش دهید.',
                    'before_widget' => '<div id="%1$s" class="widget %2$s">',
                    'after_widget' => '</div>',
                    'before_title' => '<h4 class="widget-title">',
                    'after_title' => '</h4>',
                ]);
            }
        }, 20);
        add_shortcode('mb_sidebar', function ($a) {
            $a = shortcode_atts(['id' => 'mb-sidebar-1'], $a);
            if (!is_active_sidebar($a['id'])) return '';
            ob_start();
            dynamic_sidebar($a['id']);
            return ob_get_clean();
        });
    }


    if (!isset($o['mb_dash_widget']) || $on('mb_dash_widget')) {
        add_action('wp_dashboard_setup', function () {
            if (!current_user_can('manage_options')) return;
            wp_add_dashboard_widget('mb_dash', 'مدیریت کارایی وردپرس', 'mb_render_dash_widget');
        });
    }
}

/** ویجت داشبورد */
function mb_render_dash_widget() {
    $feats = mb_features();
    $o = mb_get_options();
    $active = 0;
    foreach ($feats as $f) {
        $t = isset($f['type']) ? $f['type'] : 'toggle';
        $v = $o[$f['id']];
        $on = $t === 'select' ? ($v !== $f['default']) : (in_array($t, ['checks', 'tree'], true) ? !empty($v) : (in_array($t, ['text', 'textarea', 'learned'], true) ? ($t !== 'learned' && $v !== '') : !empty($v)));
        if ($on) $active++;
    }
    $total = count($feats);
    $s = mb_stats_summary();
    $max = max(1, max(array_map(function ($d) { return $d['n']; }, $s['days'])));
    $labels = ['http' => 'درخواست خروجی مسدودشده', 'fw' => 'درخواست مشکوک مسدودشده', 'login' => 'ورود ناموفقِ قفل‌شده', 'spam' => 'دیدگاه اسپم ردشده', 'assets' => 'فایل خارجی حذف‌شده'];
    echo '<div class="mb-dw" dir="rtl" style="font-family:inherit"><p style="margin:0 0 8px"><strong>' . (int) $active . '</strong> امکان از ' . (int) $total . ' امکان فعال است.</p>';
    echo '<div style="height:8px;background:#e2e8ec;border-radius:99px;overflow:hidden;margin-bottom:12px"><i style="display:block;height:100%;width:' . (int) round($active / max(1, $total) * 100) . '%;background:#124A53"></i></div>';
    echo '<table style="width:100%;border-collapse:collapse">';
    foreach ($labels as $k => $l) echo '<tr><td style="padding:3px 0;color:#50575e">' . esc_html($l) . '</td><td style="text-align:left;font-weight:600">' . number_format_i18n($s['totals'][$k]) . '</td></tr>';
    echo '</table><p style="margin:10px 0 4px;color:#787c82;font-size:12px">رویدادهای مسدودشده در ۱۴ روز اخیر</p><div style="display:flex;align-items:flex-end;gap:3px;height:46px">';
    foreach ($s['days'] as $d) echo '<i title="' . esc_attr($d['d'] . ': ' . $d['n']) . '" style="flex:1;border-radius:3px 3px 0 0;background:' . ($d['n'] ? '#124A53' : '#e2e8ec') . ';height:' . max(4, (int) round($d['n'] / $max * 46)) . 'px"></i>';
    echo '</div>';
    $u = function_exists('mb_update_available') ? mb_update_available() : null;
    if ($u) echo '<p style="margin:12px 0 0;padding:8px 10px;background:#fff3d6;border-radius:8px">نسخه‌ی <strong>' . esc_html($u['version']) . '</strong> آماده‌ی به‌روزرسانی است. <a href="' . esc_url(mb_update_link()) . '">به‌روزرسانی</a></p>';
    echo '<p style="margin:12px 0 0"><a class="button button-primary" href="' . esc_url(admin_url('options-general.php?page=' . MB_SLUG)) . '">باز کردن تنظیمات</a></p></div>';
}

/* ───────────── حذف لینک نویسنده (عمومی + تشخیص هوشمند وودمارت) ───────────── */
$mb_author_o = mb_get_options();
if (!empty($mb_author_o['remove_author_link']) && get_option('template') === 'woodmart' && !function_exists('woodmart_post_meta_author')) {
    function woodmart_post_meta_author($avatar = true, $label = 'short', $author_name = true, $size = 18) {
        if ('short' === $label) {
            echo '<span>' . esc_html__('By', 'woodmart') . '</span>';
        } elseif ('long' === $label) {
            echo '<span>' . esc_html__('Posted by', 'woodmart') . '</span>';
        }
        if ($avatar && $size) {
            echo get_avatar(get_the_author_meta('ID'), $size, '', 'author-avatar');
        }
        if ($author_name) {
            echo '<span class="author">' . esc_html(get_the_author()) . '</span>';
        }
    }
}
unset($mb_author_o);
