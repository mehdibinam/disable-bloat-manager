<?php
if (!defined('ABSPATH')) exit;

/**
 * دارک مود پیشخوان — ادغام‌شده از «Dark Mode for WP Dashboard 1.3.12» (فایل کاربر).
 * فقط وقتی امکان admin_dark روشن باشد فعال می‌شود.
 * شناسه‌ها/اکشن‌های ایجکس مطابق نسخه‌ی اصلی نگه داشته شده‌اند تا دارایی‌های فشرده بدون تغییر کار کنند.
 * اگر افزونه‌ی اصلی دارک‌مود نصب و فعال باشد، این ماژول کنار می‌رود تا تداخل نکند.
 */
function mb_dark_enabled() {
    if (defined('DARK_MODE_DASHBOARD_VERSION')) return false;
    if (!function_exists('gzuncompress')) return false;
    $o = mb_get_options();
    return !empty($o['admin_dark']);
}

function mb_dark_asset($name) {
    static $cache = [];
    if (isset($cache[$name])) return $cache[$name];
    require_once MB_DIR . 'includes/mb-dark-assets.php';
    $assets = mb_dark_assets();
    if (empty($assets[$name])) return '';
    $compressed = base64_decode($assets[$name], true);
    $decoded = $compressed === false ? false : gzuncompress($compressed);
    $cache[$name] = $decoded === false ? '' : $decoded;
    return $cache[$name];
}

function mb_dark_tokens() {
    return [
        'bg-base' => '#1a1e26', 'bg-surface' => '#252a34', 'bg-input' => '#1e232c',
        'text-primary' => '#eceff4', 'text-secondary' => '#a0aab6', 'border' => '#3b4252', 'accent' => '#6b9cff',
    ];
}

/** ترجیح کاربر: enabled | disabled | auto (متا سازگار با نسخه‌ی اصلی) */
function mb_dark_get_preference($user_id = null) {
    $allowed = ['enabled', 'disabled', 'auto'];
    $user_id = $user_id === null ? get_current_user_id() : (int) $user_id;
    if (!$user_id) return 'disabled';
    $pref = get_user_meta($user_id, 'dark_mode_preference', true);
    if (in_array($pref, $allowed, true)) return $pref;
    return 'enabled';
}

function mb_dark_is_active() {
    return mb_dark_get_preference() !== 'disabled';
}

/** استایل‌های اختیاری افزونه‌ها/قالب‌ها؛ فقط وقتی هدف فعال باشد الحاق می‌شوند */
function mb_dark_style_modules() {
    return [
        'acf' => ['constants' => ['ACF_VERSION'], 'classes' => ['ACF']],
        'aioseo' => ['constants' => ['AIOSEO_VERSION'], 'functions' => ['aioseo']],
        'better-search-replace' => ['classes' => ['Better_Search_Replace'], 'plugin' => 'better-search-replace/better-search-replace.php'],
        'code-snippets' => ['constants' => ['CODE_SNIPPETS_VERSION'], 'plugin' => 'code-snippets/code-snippets.php'],
        'jetpack' => ['constants' => ['JETPACK__VERSION']],
        'kadence-blocks' => ['constants' => ['KADENCE_BLOCKS_VERSION']],
        'smartcrawl' => ['constants' => ['SMARTCRAWL_VERSION'], 'plugin' => 'smartcrawl-seo/wpmu-dev-seo.php'],
        'smush' => ['constants' => ['WP_SMUSH_VERSION'], 'plugin' => 'wp-smushit/wp-smush.php'],
        'the-seo-framework' => ['constants' => ['THE_SEO_FRAMEWORK_VERSION'], 'functions' => ['tsf']],
        'woocommerce' => ['classes' => ['WooCommerce']],
        'wp-nested-pages' => ['constants' => ['NESTEDPAGES_VERSION'], 'plugin' => 'wp-nested-pages/nestedpages.php'],
        'wpcode' => ['constants' => ['WPCODE_VERSION'], 'plugin' => 'insert-headers-and-footers/ihaf.php'],
        'yoast-seo' => ['constants' => ['WPSEO_VERSION']],
        'zamok' => ['constants' => ['ZAMOK_VERSION']],
        'cocoon' => ['themes' => ['cocoon-master', 'cocoon-child-master']],
    ];
}

function mb_dark_module_is_active($rules) {
    foreach ((array) (isset($rules['constants']) ? $rules['constants'] : []) as $c) if (defined($c)) return true;
    foreach ((array) (isset($rules['classes']) ? $rules['classes'] : []) as $c) if (class_exists($c)) return true;
    foreach ((array) (isset($rules['functions']) ? $rules['functions'] : []) as $f) if (function_exists($f)) return true;
    foreach ((array) (isset($rules['themes']) ? $rules['themes'] : []) as $t) if (get_template() === $t || get_stylesheet() === $t) return true;
    if (!empty($rules['plugin']) && function_exists('is_plugin_active') && is_plugin_active($rules['plugin'])) return true;
    return false;
}

function mb_dark_is_editor_screen() {
    global $pagenow;
    if (in_array($pagenow, ['post.php', 'post-new.php', 'site-editor.php', 'widgets.php'], true)) return true;
    if (function_exists('get_current_screen')) {
        $screen = get_current_screen();
        if ($screen && ($screen->is_block_editor() || 'post' === $screen->base)) return true;
    }
    return false;
}

function mb_dark_screen_supported() {
    global $pagenow;
    return 'customize.php' !== $pagenow;
}

function mb_dark_css_bundle() {
    $dir = is_rtl() ? 'rtl' : 'ltr';
    $css = mb_dark_asset('css__dark_mode_' . $dir);
    foreach (mb_dark_style_modules() as $slug => $rules) {
        if (!mb_dark_module_is_active($rules)) continue;
        $css .= "\n" . mb_dark_asset('css__plugins__' . str_replace('-', '_', $slug) . '_' . $dir);
    }
    // صفحه‌ی خود افزونه (React) هم با کلاس دارک هماهنگ می‌شود
    $css .= "\n" . 'body.wp-admin.dark-mode.mb-page{background:#0E1621}body.wp-admin.dark-mode.mb-page #wpwrap,body.wp-admin.dark-mode.mb-page #wpcontent,body.wp-admin.dark-mode.mb-page #wpbody{background:#0E1621}';
    return $css;
}

function mb_dark_enqueue_styles() {
    if (!mb_dark_enabled() || !mb_dark_screen_supported()) return;
    $dir = is_rtl() ? 'rtl' : 'ltr';
    wp_register_style('dark-mode-dashboard-toggle', false, [], MB_VERSION);
    wp_enqueue_style('dark-mode-dashboard-toggle');
    wp_add_inline_style('dark-mode-dashboard-toggle', mb_dark_asset('css__toggle_' . $dir));
    wp_register_style('dark-mode-dashboard', false, [], MB_VERSION);
    if (mb_dark_is_active()) {
        wp_enqueue_style('dark-mode-dashboard');
        wp_add_inline_style('dark-mode-dashboard', mb_dark_css_bundle());
    }
}
add_action('admin_enqueue_scripts', 'mb_dark_enqueue_styles');

function mb_dark_ajax_css() {
    if (!mb_dark_enabled() || !check_ajax_referer('dark_mode_dashboard_nonce', 'security', false) || !current_user_can('read')) { status_header(403); exit; }
    nocache_headers();
    header('Content-Type: text/css; charset=UTF-8');
    echo mb_dark_css_bundle();
    exit;
}
add_action('wp_ajax_dark_mode_dashboard_css', 'mb_dark_ajax_css');

/** CSS بحرانی قبل از اولین رندر تا صفحه‌ی تیره سفید فلش نزند */
function mb_dark_inline_critical_css() {
    if (!mb_dark_enabled() || !mb_dark_is_active() || !wp_style_is('dark-mode-dashboard', 'registered')) return;
    $t = mb_dark_tokens();
    $block = function ($scope) use ($t) {
        return $scope . '{color-scheme:dark;background-color:' . $t['bg-base'] . ';color:' . $t['text-primary'] . '}'
            . sprintf('%1$s #wpwrap,%1$s #wpcontent,%1$s #wpbody,%1$s #adminmenuback,%1$s #adminmenuwrap,%1$s #wpadminbar', $scope)
            . '{background-color:' . $t['bg-base'] . '}';
    };
    $css = $block('html body.wp-admin.dark-mode');
    if (mb_dark_get_preference() === 'auto') $css .= '@media (prefers-color-scheme:dark){' . $block('html body.wp-admin.dark-mode-auto') . '}';
    wp_add_inline_style('dark-mode-dashboard', $css);
}
add_action('admin_enqueue_scripts', 'mb_dark_inline_critical_css', 11);

/** بوم ویرایشگر بلوک (iframe) */
function mb_dark_enqueue_editor_styles() {
    if (!is_admin() || !mb_dark_enabled()) return;
    $dir = is_rtl() ? 'rtl' : 'ltr';
    wp_register_style('dark-mode-dashboard-editor', false, [], MB_VERSION);
    wp_enqueue_style('dark-mode-dashboard-editor');
    wp_add_inline_style('dark-mode-dashboard-editor', mb_dark_asset('css__dark_mode_editor_' . $dir));
}
add_action('enqueue_block_assets', 'mb_dark_enqueue_editor_styles');

function mb_dark_tinymce_css() {
    $t = mb_dark_tokens();
    return 'html,body,body#tinymce,body.mce-content-body{background:' . $t['bg-input'] . '!important;color:' . $t['text-primary'] . '!important}'
        . 'body a{color:' . $t['accent'] . '}'
        . 'body p,body li,body td,body th,body div,body span{color:' . $t['text-primary'] . '}';
}

function mb_dark_editor_settings($settings) {
    if (!is_admin() || !mb_dark_enabled() || !mb_dark_screen_supported()) return $settings;
    $pref = mb_dark_get_preference();
    if ($pref === 'disabled') return $settings;
    $t = mb_dark_tokens();
    $css = 'body:not(.dark-mode-off){color-scheme:dark;'
        . '--dm-bg-base:' . $t['bg-base'] . ';--dm-bg-surface:' . $t['bg-surface'] . ';--dm-bg-input:' . $t['bg-input'] . ';'
        . '--dm-text-primary:' . $t['text-primary'] . ';--dm-text-secondary:' . $t['text-secondary'] . ';'
        . '--dm-border:' . $t['border'] . ';--dm-accent:' . $t['accent'] . ';'
        . 'background-color:' . $t['bg-base'] . ';color:' . $t['text-primary'] . '}'
        . 'body:not(.dark-mode-off) .editor-styles-wrapper{background-color:' . $t['bg-base'] . ';color:' . $t['text-primary'] . '}';
    if ($pref === 'auto') $css = '@media (prefers-color-scheme:dark){' . $css . '}';
    $settings['styles'][] = ['css' => $css];
    return $settings;
}
add_filter('block_editor_settings_all', 'mb_dark_editor_settings');

function mb_dark_tinymce_init($init) {
    if (!is_admin() || !mb_dark_enabled() || !mb_dark_screen_supported()) return $init;
    $pref = mb_dark_get_preference();
    if ($pref === 'disabled') return $init;
    $styles = mb_dark_tinymce_css();
    if ($pref === 'auto') $styles = '@media (prefers-color-scheme:dark){' . $styles . '}';
    $init['content_style'] = isset($init['content_style']) ? $init['content_style'] . ' ' . $styles : $styles;
    return $init;
}
add_filter('tiny_mce_before_init', 'mb_dark_tinymce_init');

function mb_dark_body_class($classes) {
    if (!mb_dark_enabled()) return $classes;
    $pref = mb_dark_get_preference();
    if ($pref === 'enabled') $classes .= ' dark-mode';
    elseif ($pref === 'auto') $classes .= ' dark-mode-auto';
    return $classes;
}
add_filter('admin_body_class', 'mb_dark_body_class');

/** حالت auto قبل از اولین رندر با سیستم‌عامل حل می‌شود */
function mb_dark_auto_resolver() {
    if (!mb_dark_enabled() || mb_dark_get_preference() !== 'auto') return;
    $js = '(function(){var m=window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)");if(!m){return;}'
        . 'var a=function(){if(!document.body.classList.contains("dark-mode-auto")){return;}'
        . 'document.body.classList.toggle("dark-mode",m.matches);'
        . 'document.dispatchEvent(new CustomEvent("dark-mode-dashboard-change",{detail:{dark:m.matches}}));};'
        . 'a();if(m.addEventListener){m.addEventListener("change",a);}else if(m.addListener){m.addListener(a);}})();';
    wp_print_inline_script_tag($js, ['id' => 'dark-mode-dashboard-auto']);
}
add_action('in_admin_header', 'mb_dark_auto_resolver', 0);

function mb_dark_toolbar_link($wp_admin_bar) {
    if (!is_admin() || !mb_dark_enabled()) return;
    $moon = '<span class="dm-icon dm-icon-moon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M9.37 5.51A7.35 7.35 0 0 0 9.1 7.5c0 4.08 3.32 7.4 7.4 7.4.68 0 1.35-.09 1.99-.27A7.014 7.014 0 0 1 12 19c-3.86 0-7-3.14-7-7 0-2.93 1.81-5.45 4.37-6.49zM12 3a9 9 0 1 0 9 9c0-.46-.04-.92-.1-1.36a5.389 5.389 0 0 1-4.4 2.26 5.403 5.403 0 0 1-3.14-9.8c-.44-.06-.9-.1-1.36-.1z"/></svg></span>';
    $sun = '<span class="dm-icon dm-icon-sun" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 7c-2.76 0-5 2.24-5 5s2.24 5 5 5 5-2.24 5-5-2.24-5-5-5zM11 1h2v3h-2zm0 19h2v3h-2zM3.52 4.93l1.41-1.41 2.12 2.12-1.41 1.42zM16.95 18.36l1.41-1.41 2.12 2.12-1.41 1.41zM1 11h3v2H1zm19 0h3v2h-3zM4.93 20.48l2.12-2.12 1.42 1.41-2.13 2.12zM18.36 7.05l2.12-2.12 1.41 1.41-2.12 2.12z"/></svg></span>';
    $label = __('دارک مود', 'disable-bloat-manager');
    $wp_admin_bar->add_node([
        'id' => 'dark-mode-dashboard',
        'title' => $moon . $sun . '<span class="screen-reader-text dm-label">' . esc_html($label) . '</span>',
        'href' => '#',
        'meta' => ['class' => 'dark-mode-dashboard', 'title' => esc_attr($label), 'html' => '<div class="dm-live screen-reader-text" aria-live="polite"></div>'],
    ]);
}
add_action('admin_bar_menu', 'mb_dark_toolbar_link', 999);

function mb_dark_toggle_script() {
    if (!mb_dark_enabled() || !mb_dark_screen_supported()) return;
    $pref = mb_dark_get_preference();
    $nonce = wp_create_nonce('dark_mode_dashboard_nonce');
    $lazy = [];
    if ($pref === 'disabled') {
        $lazy['dark-mode-dashboard'] = add_query_arg(['action' => 'dark_mode_dashboard_css', 'security' => $nonce], admin_url('admin-ajax.php'));
    }
    $t = mb_dark_tokens();
    $config = [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => $nonce,
        'preference' => $pref,
        'editorCanvas' => mb_dark_is_editor_screen(),
        'tinymce' => true,
        'lazyStyles' => $lazy,
        'tinymceLight' => 'html,body,body#tinymce,body.mce-content-body{background:#fff!important;color:#444!important}body p,body li,body td,body th,body div,body span{color:#444}body a{color:#0073aa}',
        'tinymceDark' => mb_dark_tinymce_css(),
        'canvasDark' => 'body{background-color:' . $t['bg-base'] . ';color:' . $t['text-primary'] . '}',
        'i18n' => [
            'switchToLight' => __('تغییر به حالت روشن', 'disable-bloat-manager'),
            'switchToDark' => __('تغییر به حالت تیره', 'disable-bloat-manager'),
            'nowDark' => __('دارک مود روشن شد.', 'disable-bloat-manager'),
            'nowLight' => __('دارک مود خاموش شد.', 'disable-bloat-manager'),
            'saveFailed' => __('ذخیره‌ی تنظیمات دارک مود انجام نشد؛ حالت قبلی برگردانده شد.', 'disable-bloat-manager'),
        ],
    ];
    wp_print_inline_script_tag('window.darkModeDashboard = ' . wp_json_encode($config) . ';', ['id' => 'dark-mode-dashboard-config']);
    wp_print_inline_script_tag(mb_dark_asset('js__toggle'), ['id' => 'dark-mode-dashboard-toggle']);
}
add_action('admin_footer', 'mb_dark_toggle_script', 99);

function mb_dark_ajax_toggle() {
    if (!mb_dark_enabled() || !check_ajax_referer('dark_mode_dashboard_nonce', 'security', false)) {
        wp_send_json_error(['message' => __('نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.', 'disable-bloat-manager')], 403);
    }
    if (!current_user_can('read')) wp_send_json_error(['message' => __('اجازه‌ی این کار را ندارید.', 'disable-bloat-manager')], 403);
    $pref = isset($_POST['preference']) ? sanitize_text_field(wp_unslash($_POST['preference'])) : '';
    if (!in_array($pref, ['enabled', 'disabled', 'auto'], true)) wp_send_json_error(['message' => __('مقدار نامعتبر.', 'disable-bloat-manager')], 400);
    $uid = get_current_user_id();
    if ($pref !== get_user_meta($uid, 'dark_mode_preference', true) && !update_user_meta($uid, 'dark_mode_preference', $pref)) {
        wp_send_json_error(['message' => __('ذخیره‌ی تنظیمات انجام نشد.', 'disable-bloat-manager')], 500);
    }
    wp_send_json_success(['preference' => $pref]);
}
add_action('wp_ajax_dark_mode_dashboard_toggle', 'mb_dark_ajax_toggle');

/** فیلد ترجیح در پروفایل کاربر */
function mb_dark_profile_fields($user) {
    if (!mb_dark_enabled()) return;
    $pref = mb_dark_get_preference($user->ID);
    $choices = [
        'enabled' => __('تیره (همیشه)', 'disable-bloat-manager'),
        'disabled' => __('روشن (همیشه)', 'disable-bloat-manager'),
        'auto' => __('خودکار (مطابق سیستم‌عامل)', 'disable-bloat-manager'),
    ];
    echo '<h3>' . esc_html__('دارک مود', 'disable-bloat-manager') . '</h3><table class="form-table" role="presentation"><tr><th scope="row">'
        . esc_html__('ظاهر پیشخوان', 'disable-bloat-manager') . '</th><td><fieldset>';
    foreach ($choices as $value => $label) {
        echo '<label><input type="radio" name="dark_mode_preference" value="' . esc_attr($value) . '" ' . checked($pref, $value, false) . '> ' . esc_html($label) . '</label><br>';
    }
    echo '</fieldset></td></tr></table>';
}
add_action('show_user_profile', 'mb_dark_profile_fields');
add_action('edit_user_profile', 'mb_dark_profile_fields');

function mb_dark_save_profile_fields($user_id) {
    if (!mb_dark_enabled()) return;
    if (empty($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'update-user_' . $user_id)) return;
    if (!current_user_can('edit_user', $user_id) || !isset($_POST['dark_mode_preference'])) return;
    $pref = sanitize_text_field(wp_unslash($_POST['dark_mode_preference']));
    if (!in_array($pref, ['enabled', 'disabled', 'auto'], true)) return;
    update_user_meta($user_id, 'dark_mode_preference', $pref);
}
add_action('personal_options_update', 'mb_dark_save_profile_fields');
add_action('edit_user_profile_update', 'mb_dark_save_profile_fields');