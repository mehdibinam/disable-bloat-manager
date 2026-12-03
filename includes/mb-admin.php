<?php
if (!defined('ABSPATH')) exit;

function mb_admin_hook() { return 'settings_page_' . MB_SLUG; }

add_action('admin_menu', function () {
    add_options_page('مدیریت کارایی وردپرس', 'مدیریت کارایی', 'manage_options', MB_SLUG, 'mb_render_page');
    // کلاس اختصاصی برای آیتم منوی افزونه (رنگ متمایز در سایدبار وردپرس)
    global $submenu;
    foreach ((array) (isset($submenu['options-general.php']) ? $submenu['options-general.php'] : []) as $i => $item) {
        if (isset($item[2]) && $item[2] === MB_SLUG) {
            $submenu['options-general.php'][$i][4] = trim((isset($item[4]) ? $item[4] . ' ' : '') . 'mb-current');
        }
    }
}, 20);

// رنگ منوی افزونه در سایدبار وردپرس
add_action('admin_head', function () {
    echo '<style>#adminmenu li.mb-current>a{background:#673AB7!important;color:#fff!important}#adminmenu li.mb-current>a .wp-menu-name{color:#fff}#adminmenu li.mb-current.current>a{background:#5E35B1!important}</style>';
});

// در صفحه‌ی خود افزونه، اعلان‌های بقیه‌ی افزونه‌ها نمایش داده نمی‌شود (به‌جز اعلان‌های بحرانی هسته)
add_action('current_screen', function ($screen) {
    if (!$screen || $screen->id !== mb_admin_hook()) return;
    foreach (['admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices'] as $h) {
        remove_all_actions($h);
    }
    add_action('admin_notices', 'update_nag', 3);
    add_action('admin_notices', 'maintenance_nag', 10);
});

add_filter('admin_body_class', function ($c) {
    return (isset($_GET['page']) && $_GET['page'] === MB_SLUG) ? $c . ' mb-page' : $c;
});

add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== mb_admin_hook()) return;
    wp_enqueue_media();
    wp_enqueue_style('mb-admin', MB_URL . 'assets/css/mb-admin.css', [], MB_VERSION);
    wp_enqueue_script('mb-admin', MB_URL . 'assets/js/mb-admin.js', [], MB_VERSION, true);

    $features = [];
    foreach (mb_features() as $f) {
        $f['type'] = isset($f['type']) ? $f['type'] : 'toggle';
        if (!empty($f['options_cb'])) { $f['options'] = mb_option_choices($f); unset($f['options_cb']); }
        if (!empty($f['fields'])) {
            foreach ($f['fields'] as $i => $fld) {
                if (!empty($fld['options_cb'])) { $f['fields'][$i]['options'] = mb_option_choices($fld); unset($f['fields'][$i]['options_cb']); }
            }
        }
        $f['available'] = true;
        if (!empty($f['requires']['plugin'])) {
            $f['available'] = mb_plugin_active($f['requires']['plugin']);
        }
        if (!empty($f['requires']['theme'])) {
            $t = wp_get_theme();
            $f['available'] = strtolower($t->get_template()) === strtolower($f['requires']['theme']);
        }
        $features[] = $f;
    }

    wp_localize_script('mb-admin', 'mbData', [
        'ajax'     => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('mb_nonce'),
        'version'  => MB_VERSION,
        'groups'   => mb_groups(),
        'features' => $features,
        'values'   => mb_get_options(),
        'repo'     => MB_REPO,
        'external' => mb_external_conflicts(),
        'learned'  => mb_learned_list(),
        'hiddenNotices' => mb_hidden_notices_list(),
        'update'   => mb_update_state(),
        'stats'    => mb_stats_summary(),
        'bench'    => mb_bench_summary(),
        'rtl'      => is_rtl(),
        'i18n'     => mb_js_i18n(),
        'site'     => [
            'wp'      => get_bloginfo('version'),
            'php'     => PHP_VERSION,
            'theme'   => wp_get_theme()->get('Name'),
            'plugins' => count((array) get_option('active_plugins', [])),
            'woo'     => mb_plugin_active('woocommerce/woocommerce.php'),
            'elementor' => mb_plugin_active('elementor/elementor.php'),
        ],
    ]);
});

// فهرست منوها بعد از ساخته‌شدن منو و نوار بالا، قبل از اجرای اسکریپت صفحه چاپ می‌شود
add_action('admin_print_footer_scripts', function () {
    if (!isset($_GET['page']) || $_GET['page'] !== MB_SLUG) return;
    $d = [
        'menus' => isset($GLOBALS['mb_menu_snapshot']) ? $GLOBALS['mb_menu_snapshot'] : [],
        'bar'   => mb_bar_tree(),
    ];
    echo '<script>window.mbMenus=' . wp_json_encode($d, JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
}, 5);

function mb_render_page() {
    if (!current_user_can('manage_options')) return;
    $dir = is_rtl() ? 'rtl' : 'ltr';
    echo '<div class="wrap mb-wrap"><div id="mb-app" class="mb-app mb-' . $dir . '" dir="' . $dir . '">';
    echo '<noscript><p style="padding:24px">برای استفاده از این صفحه باید جاوااسکریپت مرورگر فعال باشد.</p></noscript>';
    echo '</div></div>';
}

/* ───── ذخیره و بازنشانی (ایجکس) ───── */
function mb_ajax_guard() {
    if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'دسترسی ندارید.'], 403);
    check_ajax_referer('mb_nonce', 'nonce');
}

add_action('wp_ajax_mb_save', function () {
    mb_ajax_guard();
    $key = isset($_POST['key']) ? sanitize_key(wp_unslash($_POST['key'])) : '';
    $val = isset($_POST['value']) ? wp_unslash($_POST['value']) : '';
    if (!mb_save_option($key, $val)) wp_send_json_error(['message' => 'گزینه‌ی نامعتبر.'], 400);
    wp_send_json_success(['values' => mb_get_options()]);
});

add_action('wp_ajax_mb_recommended', function () {
    mb_ajax_guard();
    mb_apply_recommended();
    wp_send_json_success(['values' => mb_get_options()]);
});

add_action('wp_ajax_mb_reset', function () {
    mb_ajax_guard();
    mb_reset_options();
    wp_send_json_success(['values' => mb_get_options()]);
});

add_action('wp_ajax_mb_bulk', function () {
    mb_ajax_guard();
    $cat = isset($_POST['cat']) ? sanitize_key(wp_unslash($_POST['cat'])) : '';
    $val = empty($_POST['value']) ? 0 : 1;
    $opts = mb_get_options();
    $skipped = [];
    foreach (mb_features() as $f) {
        if ($f['cat'] !== $cat) continue;
        if ((isset($f['type']) ? $f['type'] : 'toggle') !== 'toggle') continue;
        if (isset($f['bulk']) && $f['bulk'] === false) { if ($val === 1) $skipped[] = $f['title']; continue; }
        // گزینه‌های حساس هرگز گروهی روشن نمی‌شوند (خاموش‌کردن گروهی مجاز است)
        if ($val === 1 && (isset($f['badge']) ? $f['badge'] : '') === 'danger') { $skipped[] = $f['title']; continue; }
        if (!empty($f['requires']['plugin']) && !mb_plugin_active($f['requires']['plugin'])) continue;
        if (!empty($f['requires']['theme'])) {
            $t = wp_get_theme();
            if (strtolower($t->get_template()) !== strtolower($f['requires']['theme'])) continue;
        }
        $opts[$f['id']] = $val;
    }
    update_option(MB_OPT, $opts);
    wp_send_json_success(['values' => mb_get_options(), 'skipped' => $skipped]);
});

/** اعلان‌هایی که کاربر فعلی مخفی کرده (برای بازگردانی تکی) */
function mb_hidden_notices_list() {
    $h = get_user_meta(get_current_user_id(), 'mb_hidden_notices', true);
    if (!is_array($h)) return [];
    $out = [];
    foreach ($h as $k => $v) {
        $out[] = ['hash' => (string) $k, 'text' => is_array($v) && isset($v['x']) ? (string) $v['x'] : '', 'time' => is_array($v) && isset($v['t']) ? (int) $v['t'] : (int) $v];
    }
    usort($out, function ($a, $b) { return $b['time'] <=> $a['time']; });
    return $out;
}

add_action('wp_ajax_mb_notice_show', function () {
    mb_ajax_guard();
    $uid = get_current_user_id();
    $h = get_user_meta($uid, 'mb_hidden_notices', true);
    if (!is_array($h)) $h = [];
    $hash = isset($_POST['hash']) ? sanitize_key(wp_unslash($_POST['hash'])) : '';
    if ($hash === 'all') $h = []; else unset($h[$hash]);
    update_user_meta($uid, 'mb_hidden_notices', $h);
    wp_send_json_success(['hidden' => mb_hidden_notices_list()]);
});

add_action('wp_ajax_mb_import', function () {
    mb_ajax_guard();
    $raw = isset($_POST['data']) ? wp_unslash($_POST['data']) : '';
    $d = json_decode($raw, true);
    if (!is_array($d) || !isset($d['mb_settings']) || !is_array($d['mb_settings'])) wp_send_json_error(['message' => 'فایل معتبر نیست.'], 400);
    $from = isset($d['mb_version']) ? (string) $d['mb_version'] : (isset($d['plugin_version']) ? (string) $d['plugin_version'] : '');
    if ($from !== '' && version_compare($from, MB_VERSION, '>')) {
        wp_send_json_error(['message' => 'این فایل مربوط به نگارش ' . $from . ' است و از نگارش فعلی جدیدتر است. اول افزونه را به‌روزرسانی کنید.'], 400);
    }
    $opts = mb_get_options();
    $n = 0; $skipped = 0;
    foreach ($d['mb_settings'] as $k => $v) {
        $k = sanitize_key($k);
        $c = mb_sanitize_value($k, $v);
        if ($c === null) { $skipped++; continue; }
        $opts[$k] = $c;
        $n++;
    }
    update_option(MB_OPT, $opts);
    wp_send_json_success(['values' => mb_get_options(), 'count' => $n, 'skipped' => $skipped]);
});

/* ───── اندازه‌گیری قبل/بعد ───── */
add_action('wp_ajax_mb_bench', function () {
    mb_ajax_guard();
    $op = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : 'status';
    $s = mb_bench_state();
    if ($op === 'before' || $op === 'after') {
        // مرحله‌ی قبل تمام‌شده را به‌عنوان مبنا نگه می‌داریم
        if ($op === 'after' && !empty($s['samples'])) {
            $s['before'] = $s['samples'];
        }
        if ($op === 'before') { $s['before'] = []; $s['after'] = []; }
        $s['phase'] = $op;
        $s['samples'] = [];
        $s['started'] = time();
        update_option('mb_bench', $s, 'yes');
    }
    if ($op === 'stop') {
        if (!empty($s['samples'])) { $s[$s['phase'] === 'after' ? 'after' : 'before'] = $s['samples']; }
        $s['phase'] = 'off';
        $s['samples'] = [];
        update_option('mb_bench', $s, 'yes');
    }
    wp_send_json_success(['bench' => mb_bench_summary()]);
});
/** رشته‌های رابط جاوااسکریپت (قابل ترجمه) */
function mb_js_i18n() {
    $s = [
        ' آماده است. برای به‌روزرسانی کلیک کنید.',
        ' هم اجرا می‌شود. بهتر است فقط در یکی از آن‌ها روشن باشد تا تداخل پیش نیاید.',
        ' هم فعال است',
        '«حذف فونت‌های گوگل» خاموش شد (با میزبانی محلی ناسازگار است).',
        '«میزبانی محلی فونت گوگل» خاموش شد (با حذف فونت‌ها ناسازگار است).',
        '» پیدا شد.',
        '» که فعال است هم‌پوشانی دارد؛ لازم نیست هر دو را روشن نگه دارید.',
        'آدرس ولت (USDT/ETH)',
        'ابتدا «اندازه‌گیری قبل» را بزنید و ۳-۴ صفحه از سایت را باز کنید؛ سپس تنظیمات را تغییر دهید و «اندازه‌گیری بعد» را بزنید و دوباره چند صفحه باز کنید. مقایسه‌ی زمان، کوئری و حافظه نمایش داده می‌شود. نمونه‌گیری فقط هنگام فعال بودن اندازه‌گیری انجام می‌شود.',
        'از',
        'از ۱۲ نمونه. چند صفحه‌ی سایت را در زبانه‌ی جدید باز کنید.',
        'استفاده از این تصویر',
        'اطلاعات سایت',
        'اعلان (متنی ذخیره نشده است)',
        'اعلان دوباره نمایش داده می‌شود',
        'اعلان‌های مخفی‌شده',
        'اعمال شود',
        'اعمال نشد. دوباره تلاش کنید.',
        'افزایش',
        'افزودن سریع:',
        'افزودن پالت',
        'افزونه‌های فعال',
        'المنتور',
        'امکان در این بخش روشن می‌شود.',
        'امکان فعال',
        'امکان موجود',
        'امکانات فعال',
        'امکان‌های کم‌خطر و پیشنهادی روشن می‌شوند.',
        'انتخاب از رسانه‌ها',
        'انتخاب تصویر',
        'انتخاب همه',
        'انجام نشد.',
        'اندازه‌گیری بعد',
        'اندازه‌گیری شروع شد؛ صفحات سایت را باز کنید.',
        'اندازه‌گیری قبل',
        'اندازه‌گیری قبل/بعد',
        'انصراف',
        'اگر افزونه مشکلی داشت، امکانی خراب کار کرد یا پیشنهادی دارید، آن را در بخش Issues گیت‌هاب ثبت کنید. هر چه توضیح دقیق‌تر باشد، زودتر رفع می‌شود (نسخه‌ی وردپرس، نسخه‌ی افزونه و مراحل بروز مشکل را بنویسید).',
        'اگر این افزونه به کارتان آمد، در گیت‌هاب ستاره بدهید',
        'این افزونه رایگان است و با حمایت شما توسعه می‌یابد. اگر برایتان مفید بوده، می‌توانید از روش‌های زیر حمایت کنید.',
        'این امکان همزمان توسط ',
        'این فایل تنظیمات معتبر نیست.',
        'این منو (تنظیمات وردپرس) قابل مخفی‌شدن نیست، چون صفحه‌ی همین افزونه داخل آن است.',
        'این کار بلافاصله اعمال می‌شود. آیا مطمئن هستید؟',
        'این کار قابل بازگشت نیست.',
        'با «',
        'با انتخاب هر نسخه، بسته‌ی آن از گیت‌هاب نصب می‌شود. قبل از دانگرید از تنظیمات برون‌بری بگیرید.',
        'بار',
        'بازنشانی تنظیمات',
        'بازنشانی شود',
        'بازنشانی نشد. دوباره تلاش کنید.',
        'بازنشانی چیدمان',
        'بازگرداندن اتصال‌های خارجی',
        'بازگردانی شود',
        'بازگشت به نسخه‌ی قبلی (دانگرید)',
        'بخش‌ها',
        'بروزرسانی',
        'برون‌بری تنظیمات',
        'بستن',
        'بسته‌ی این نسخه از گیت‌هاب دانلود و جایگزین نسخه‌ی فعلی می‌شود.',
        'بعد',
        'به‌روزرسانی به نسخه‌ی ',
        'تأیید نهایی',
        'تغییر تصویر',
        'تغییر حالت روشن و تیره',
        'تفاوت',
        'تماس با ما',
        'تنظیمات بازنشانی شد',
        'تنظیمات درون‌ریزی شد',
        'تنظیمات شما حفظ می‌شود؛ ولی اگر فایل پشتیبان دارید، مطمئن‌تر است.',
        'تنظیمات فعلی با مقادیر این فایل جایگزین می‌شوند.',
        'تنظیمات پیشنهادی',
        'تنظیمات پیشنهادی اعمال شد',
        'ثبت گزارش در گیت‌هاب',
        'جستجوی تنظیمات',
        'حافظه‌ی مصرفی',
        'حذف تصویر',
        'حذف پالت',
        'حساسیت بالا',
        'حمایت از توسعه‌ی افزونه',
        'حمایت مالی',
        'دانگرید',
        'دانگرید (بازگشت به نسخه‌ی قبلی)',
        'دانگرید به نسخه‌ی ',
        'دانگرید شود',
        'در ',
        'در حال انتقال به صفحه‌ی نصب…',
        'در حال دریافت فهرست نسخه‌ها از گیت‌هاب…',
        'در حال نمونه‌گیری:',
        'درخواست خروجی مسدودشده',
        'درخواست مشکوک مسدودشده',
        'درصد فعال‌سازی',
        'درون‌ریزی انجام نشد.',
        'درون‌ریزی تنظیمات',
        'درون‌ریزی شود',
        'درگ برای جابه‌جایی',
        'درگ کنید: جابه‌جایی ترتیب؛ رها روی یک منو: زیرمجموعه شدن؛ رها در کادر پایین: منوی اصلی شدن',
        'درگاه پرداخت، پیامک، به‌روزرسانی وردپرس و همه‌ی سرویس‌های خارجی از کار می‌افتند.',
        'دیدگاه اسپم ردشده',
        'ذخیره شد',
        'ذخیره نشد. دوباره تلاش کنید.',
        'رنگ اعلان',
        'رنگ برجسته',
        'رنگ لینک',
        'رها کردن اینجا ← تبدیل به منوی اصلی',
        'روشن شود',
        'رویدادهای مسدودشده در ۱۴ روز اخیر',
        'زمان تولید صفحه',
        'زمینه‌ی منو',
        'سپاس از حمایت شما',
        'شماره کارت بلوبانک',
        'غیرفعال‌سازی همه',
        'فایل برون‌بری تنظیمات دریافت شد',
        'فایل خارجی حذف‌شده',
        'فعال',
        'فعال‌سازی همه',
        'فقط در شرایط اضطراری (قطعی اینترنت، حمله) استفاده کنید.',
        'فهرست نسخه‌ها دریافت نشد.',
        'فهرست نسخه‌ها دریافت نشد. اتصال به گیت‌هاب را بررسی کنید.',
        'فهرست پیشنهادهای شناسایی‌شده خالی می‌شود و دوباره از نو یاد گرفته می‌شود.',
        'فهرستی پیدا نشد. یک بار این صفحه را دوباره باز کنید.',
        'قالب فعال',
        'قبل',
        'قبل از فعال‌سازی',
        'قطع اضطراری اتصال‌های خارجی',
        'قطع اضطراری فعال است — بازگردانی',
        'قطع اضطراری همه‌ی اتصال‌های خارجی',
        'قطع شود',
        'قفل',
        'لغو همه',
        'متوجه شدم، فعال شود',
        'مدیریت کارایی وردپرس',
        'مرحله‌ی اول تأیید',
        'مزیت:',
        'مسدود کردن',
        'مورد از آن‌ها «نیازمند بررسی» هستند و ممکن است ظاهر یا کارکرد سایت را تغییر بدهند. بعد از اعمال، سایت را یک بار ببینید.',
        'مورد انتخاب شده',
        'مورد برای «',
        'مورد غیرفعال',
        'نام پالت',
        'نتیجه‌ی جستجو',
        'نسخه‌ی',
        'نسخه‌ی PHP',
        'نسخه‌ی جدید ',
        'نسخه‌ی فعلی',
        'نسخه‌ی فعلی:',
        'نسخه‌ی وردپرس',
        'نصب این نسخه',
        'نصب نیست',
        'نصب و فعال',
        'نمای کلی',
        'نمایش دوباره',
        'نمایش همه',
        'نمودار رویدادهای مسدودشده',
        'نیازمند ',
        'نیازمند بررسی',
        'همه خاموش شدند',
        'همه روشن شدند',
        'همه‌ی اتصال‌های خارجی دوباره برقرار می‌شوند.',
        'همه‌ی دامنه‌های این فهرست پاک می‌شوند.',
        'همه‌ی درخواست‌های خروجی سایت و مرورگر به دامنه‌های بیرونی قطع می‌شوند.',
        'همه‌ی گزینه‌ها به حالت اولیه برمی‌گردند.',
        'همین امکان را اجرا می‌کند؛ بهتر است فقط در یکی روشن باشد.',
        'هنوز دامنه‌ای شناسایی نشده. با بازدید از صفحه‌های سایت، این فهرست خودکار پر می‌شود.',
        'هیچ موردی انتخاب نشده',
        'ورود ناموفقِ قفل‌شده',
        'وضعیت امکان‌های فعال و اطلاعات سایت.',
        'ووکامرس',
        'پالت جدید',
        'پاک شود',
        'پاک‌کردن',
        'پاک‌کردن فهرست',
        'پاک‌کردن پیشنهادها',
        'پایان و مقایسه',
        'پیشنهادی',
        'چیزی پیدا نشد. کلمه‌ی ساده‌تری بنویسید، مثلاً «فید» یا «دیدگاه».',
        'کاهش',
        'کتابخانه‌ی رسانه در دسترس نیست.',
        'کد دعوت بلوبانک',
        'کوئری دیتابیس',
        'کپی',
        'کپی شد',
        'گزارش تأثیر (۳۰ روز اخیر)',
        'گزینه از فایل خوانده شد.',
        'گزینه‌های «حساسیت بالا» هرگز گروهی روشن نمی‌شوند.',
        'گزینه‌های حساس روشن نشدند: ',
        'گزینه‌هایی که الان روشن کرده‌اید خاموش نمی‌شوند.',
    ];
    $out = [];
    foreach ($s as $x) $out[$x] = __($x, 'disable-bloat-manager');
    return $out;
}
