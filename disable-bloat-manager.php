<?php
/**
 * Plugin Name: مدیریت کارایی وردپرس
 * Description: مجموعه‌ی دسته‌بندی‌شده برای غیرفعال‌کردن بخش‌های اضافه‌ی وردپرس، ووکامرس و افزونه‌ها.
 * Version: 2.7.0
 * Author: Mehdi Binam
 * Author URI: https://t.me/Mehdibinam
 * Plugin URI: https://github.com/mehdibinam/disable-bloat-manager
 * Update URI: https://github.com/mehdibinam/disable-bloat-manager
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: Proprietary - source available (see LICENSE)
 * Text Domain: disable-bloat-manager
 */
if (!defined('ABSPATH')) exit;

define('MB_VERSION', '2.7.0');
define('MB_DB_VERSION', 5);
define('MB_REPO', 'https://github.com/mehdibinam/disable-bloat-manager');
define('MB_FILE', __FILE__);
define('MB_DIR', plugin_dir_path(__FILE__));
define('MB_URL', plugin_dir_url(__FILE__));
define('MB_OPT', 'mb_options');
define('MB_SLUG', 'disable-bloat-manager');

/** رجیستری فقط وقتی لازم است بارگذاری می‌شود؛ در بازدید عادی سایت parse نمی‌شود. */
function mb_load_registry() {
    static $done = false;
    if ($done) return;
    $done = true;
    require_once MB_DIR . 'includes/mb-keywords.php';
    require_once MB_DIR . 'includes/mb-registry.php';
    require_once MB_DIR . 'includes/mb-registry-more.php';
    require_once MB_DIR . 'includes/mb-registry-secure.php';
    require_once MB_DIR . 'includes/mb-registry-extra.php';
    require_once MB_DIR . 'includes/mb-registry-snippets.php';
}

function mb_is_admin_context() {
    return is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('WP_CLI') && WP_CLI);
}

require_once MB_DIR . 'includes/mb-options.php';
require_once MB_DIR . 'includes/mb-external.php';
require_once MB_DIR . 'includes/mb-features.php';
require_once MB_DIR . 'includes/mb-features-more.php';
require_once MB_DIR . 'includes/mb-features-extra.php';
require_once MB_DIR . 'includes/mb-features-secure.php';
require_once MB_DIR . 'includes/mb-features-snippets.php';
require_once MB_DIR . 'includes/mb-dark-mode.php';

if (mb_is_admin_context()) {
    mb_load_registry();
    require_once MB_DIR . 'includes/mb-admin.php';
    require_once MB_DIR . 'includes/mb-updater.php';
}

// بارگذاری ترجمه روی init (زودتر از ساخت رابط پیشخوان). نام فایل باید disable-bloat-manager-{locale}.mo باشد.
add_action('init', function () { load_plugin_textdomain('disable-bloat-manager', false, dirname(plugin_basename(MB_FILE)) . '/languages'); }, 0);

register_activation_hook(__FILE__, 'mb_activate');
function mb_activate() {
    if (get_option(MB_OPT, null) === null) add_option(MB_OPT, [], '', 'yes');
    mb_stats_install();
    delete_option('mb_defaults_cache');
    update_option('mb_db_version', MB_DB_VERSION, false);
}

/** بعد از هر به‌روزرسانی، کش پیش‌فرض‌ها دور ریخته می‌شود */
add_action('upgrader_process_complete', function ($u, $hook) {
    if (!empty($hook['type']) && $hook['type'] === 'plugin') delete_option('mb_defaults_cache');
}, 10, 2);

/** مهاجرت نسخه‌ی داده؛ فقط یک‌بار و فقط در پیشخوان */
add_action('admin_init', function () {
    if ((int) get_option('mb_db_version', 1) >= MB_DB_VERSION) return;
    mb_stats_install();
    mb_stats_migrate_option();
    mb_migrate_250();
    mb_migrate_260();
    mb_migrate_270();
    delete_option('mb_defaults_cache');
    update_option('mb_db_version', MB_DB_VERSION, false);
}, 1);

/**
 * مهاجرت ۲٫۵: رفتار کاربران فعلی حفظ می‌شود.
 * فیچرهای ادغام‌شده به انتخاب‌های معادل در «مدیریت منوها» و «ویجت‌های داشبورد» تبدیل می‌شوند.
 */
function mb_migrate_250() {
    $o = get_option(MB_OPT, []);
    if (!is_array($o)) $o = [];

    // سلامت سایت: کاربران قبلی همان خاموشی کامل را نگه می‌دارند
    if (!empty($o['site_health']) && empty($o['site_health_pick'])) {
        $o['site_health_pick'] = ['menu', 'tests', 'cron', 'rest'];
    }
    // گوگل مپ: کاربران قبلی حالت سخت‌گیرانه (بافر خروجی) را نگه می‌دارند
    if (!empty($o['google_maps']) && !isset($o['google_maps_strict'])) {
        $o['google_maps_strict'] = 1;
    }
    // ادغام تاگل‌های ویجت داشبورد در انتخاب‌گر هوشمند
    $wmap = [
        'elementor_widget' => ['e-dashboard-overview'],
        'yoast_widget' => ['wpseo-dashboard-overview'],
        'wc_status_widget' => ['woocommerce_dashboard_status'],
        'wc_setup_widget' => ['wc_admin_dashboard_setup'],
        'wpdesk_widgets' => ['flexible-checkout-fields', 'flexible-invoices', 'wpdesk_ltv_dashboard_widget', 'flexible-product-fields'],
    ];
    $pick = isset($o['dashboard_widgets_pick']) && is_array($o['dashboard_widgets_pick']) ? $o['dashboard_widgets_pick'] : [];
    foreach ($wmap as $old => $ids) {
        if (!empty($o[$old])) { $o['dashboard_widgets'] = 1; $pick = array_merge($pick, $ids); }
    }
    $o['dashboard_widgets_pick'] = array_values(array_unique($pick));

    // ادغام تاگل‌های مخفی‌سازی منو در «مدیریت منوها» (با بلاک دسترسی)
    $mmap = [
        'acf_menu' => ['m:edit.php?post_type=acf-field-group'],
        'skyverge_menu' => ['m:skyverge'],
        'flexible_shipping_menu' => ['s:woocommerce|octolize-shipping-extensions'],
        'wc_addons_submenu' => ['s:woocommerce|wc-addons', 's:woocommerce|wc-admin&path=/extensions', 's:woocommerce|wc-addons&section=helper'],
        'import_export' => ['s:tools.php|import.php', 's:tools.php|export.php'],
        'wc_home' => ['s:woocommerce|wc-admin'],
        'elementor_home' => ['s:elementor|elementor-home'],
    ];
    $hide = isset($o['menus_hide']) && is_array($o['menus_hide']) ? $o['menus_hide'] : [];
    foreach ($mmap as $old => $keys) {
        if (!empty($o[$old])) $hide = array_merge($hide, $keys);
    }
    $o['menus_hide'] = array_values(array_unique($hide));

    // لوگوی وردپرس در نوار بالا → مدیریت منوها
    $bar = isset($o['menus_bar']) && is_array($o['menus_bar']) ? $o['menus_bar'] : [];
    if (!empty($o['admin_bar_logo'])) $bar[] = 'b:wp-logo';
    $o['menus_bar'] = array_values(array_unique($bar));

    // ادغام MCP المنتور در «هوش مصنوعی المنتور»
    if (!empty($o['elementor_mcp'])) $o['elementor_ai'] = 1;

    // پالت رنگ: انتقال رنگ‌های قدیمی به اولین پالت named
    if (!isset($o['palettes_list']) && !empty($o['palette_c1'])) {
        $o['palettes_list'] = [[
            'name' => 'پالت من',
            'c1' => $o['palette_c1'], 'c2' => isset($o['palette_c2']) ? $o['palette_c2'] : '#124A53',
            'c3' => isset($o['palette_c3']) ? $o['palette_c3'] : '#AB0104', 'c4' => isset($o['palette_c4']) ? $o['palette_c4'] : '#FFB926',
        ]];
    }
    update_option(MB_OPT, $o);
}

/**
 * مهاجرت ۲٫۶: فیچرهای حذف/ادغام‌شده به معادل خود منتقل می‌شوند تا رفتار کاربر حفظ شود.
 */
function mb_migrate_260() {
    $o = get_option(MB_OPT, []);
    if (!is_array($o)) $o = [];

    // «بستن دیدگاه نوشته‌های قدیمی» و «صفحه‌بندی دیدگاه‌ها» → تنظیمات خود وردپرس
    if (!empty($o['close_comments'])) {
        update_option('close_comments_for_old_posts', 1);
        update_option('close_comments_days_old', isset($o['close_comments_days']) ? (int) $o['close_comments_days'] : 28);
    }
    if (!empty($o['paginate_comments'])) {
        update_option('page_comments', 1);
        update_option('comments_per_page', isset($o['paginate_comments_num']) ? (int) $o['paginate_comments_num'] : 20);
    }

    // «ابزارک‌های ووکامرس» → انتخاب‌گر هوشمند ابزارک‌ها
    if (!empty($o['wc_widgets'])) {
        $wc = ['WC_Widget_Products', 'WC_Widget_Product_Categories', 'WC_Widget_Product_Tag_Cloud', 'WC_Widget_Cart', 'WC_Widget_Layered_Nav', 'WC_Widget_Layered_Nav_Filters', 'WC_Widget_Price_Filter', 'WC_Widget_Product_Search', 'WC_Widget_Recently_Viewed', 'WC_Widget_Recent_Reviews', 'WC_Widget_Top_Rated_Products', 'WC_Widget_Rating_Filter'];
        $pick = isset($o['widgets_pick']) && is_array($o['widgets_pick']) ? $o['widgets_pick'] : [];
        $o['widgets_pick'] = array_values(array_unique(array_merge($pick, $wc)));
    }

    // «Command Palette» و «UpdraftPlus/Yoast در نوار بالا» → مدیریت منوها
    $bar = isset($o['menus_bar']) && is_array($o['menus_bar']) ? $o['menus_bar'] : [];
    if (!empty($o['command_palette'])) { $bar[] = 'b:command-palette'; $bar[] = 'b:wp-command-palette'; }
    if (!empty($o['updraftplus_bar'])) $bar[] = 'b:updraftplus';
    if (!empty($o['yoast_admin_bar'])) $bar[] = 'b:wpseo-menu';
    $o['menus_bar'] = array_values(array_unique($bar));

    // «حذف لینک نویسنده وودمارت» → قابلیت عمومی حذف لینک نویسنده
    if (!empty($o['woodmart_author_link'])) $o['remove_author_link'] = 1;

    update_option(MB_OPT, $o);
}

/**
 * مهاجرت ۲٫۷: تاگل «ویجت مدیریت کارایی» حذف شد؛ خود ویجت حالا در فهرست
 * «حذف ویجت‌های پیشخوان» (مدیریت منو و ویجت‌ها) دیده می‌شود.
 * اگر کاربر قبلاً ویجت را خاموش کرده بود، همان رفتار حفظ می‌شود.
 */
function mb_migrate_270() {
    $o = get_option(MB_OPT, []);
    if (!is_array($o)) $o = [];
    if (isset($o['mb_dash_widget']) && empty($o['mb_dash_widget'])) {
        $pick = isset($o['dashboard_widgets_pick']) && is_array($o['dashboard_widgets_pick']) ? $o['dashboard_widgets_pick'] : [];
        if (!in_array('mb_dash', $pick, true)) $pick[] = 'mb_dash';
        $o['dashboard_widgets'] = 1;
        $o['dashboard_widgets_pick'] = array_values(array_unique($pick));
    }
    unset($o['mb_dash_widget']);
    update_option(MB_OPT, $o);
}
// لینک «تنظیمات» کنار «غیرفعال‌سازی» در صفحه‌ی افزونه‌ها
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    $url = admin_url('options-general.php?page=' . MB_SLUG);
    array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('تنظیمات', 'disable-bloat-manager') . '</a>');
    return $links;
});

// لینک گیت‌هاب در ردیف توضیحات افزونه (کنار نگارش و نویسنده)
add_filter('plugin_row_meta', function ($links, $file) {
    if ($file === plugin_basename(MB_FILE)) {
        $links[] = '<a href="' . esc_url(MB_REPO) . '" target="_blank" rel="noopener noreferrer">GitHub</a>';
    }
    return $links;
}, 10, 2);