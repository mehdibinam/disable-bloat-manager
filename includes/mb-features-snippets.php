<?php
if (!defined('ABSPATH')) exit;

/** اجرای امکان‌های تازه (۲٫۷) — بازنویسی اسنیپت‌های کاربر */
function mb_apply_snippets($o, $on) {
    mb_snippets_disable($o, $on);
    mb_snippets_admin($o, $on);
    mb_snippets_content($o, $on);
    mb_snippets_woo($o, $on);
}

/* ───── بخش ۱: غیرفعال‌سازی‌ها ───── */
function mb_snippets_disable($o, $on) {
    if ($on('wc_orderby_off')) {
        add_action('init', function () {
            remove_action('woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30);
            remove_action('woocommerce_after_shop_loop', 'woocommerce_catalog_ordering', 30);
        });
    }
    if ($on('wc_gallery_effects_off')) {
        add_action('wp', function () {
            remove_theme_support('wc-product-gallery-zoom');
            remove_theme_support('wc-product-gallery-lightbox');
        }, 100);
    }
    if ($on('wc_cart_message_off')) add_filter('wc_add_to_cart_message_html', '__return_false');
    if ($on('wc_coupon_one')) {
        add_filter('woocommerce_coupons_enabled', function ($enabled) {
            if (!$enabled || !function_exists('WC') || !WC()->cart) return $enabled;
            return WC()->cart->get_applied_coupons() ? false : $enabled;
        }, 99);
    }
    if ($on('update_emails_off')) {
        add_filter('auto_core_update_send_email', '__return_false');
        add_filter('auto_plugin_update_send_email', '__return_false');
        add_filter('auto_theme_update_send_email', '__return_false');
    }
    if ($on('video_preload_off')) {
        add_filter('wp_video_shortcode', function ($out) {
            return preg_replace('/\bpreload=["\'][^"\']*["\']/i', 'preload="none"', $out, 1) ?: $out;
        }, 99);
        // ویدئوهای داخل محتوا که خود کاربر گذاشته و preload ندارند
        add_filter('the_content', function ($content) {
            if (stripos($content, '<video') === false) return $content;
            return preg_replace_callback('#<video\b[^>]*>#i', function ($m) {
                return stripos($m[0], 'preload') === false ? substr($m[0], 0, 6) . ' preload="none"' . substr($m[0], 6) : $m[0];
            }, $content);
        }, 99);
    }
    if ($on('elementor_icons_off')) {
        // در ادیتور/پیش‌نمایش المنتور دست نمی‌زنیم؛ به‌جای deregister ساده، هندل خالی ثبت می‌شود
        // چون استایل اصلی المنتور به این هندل‌ها وابسته است.
        $eicons = !empty($o['elementor_eicons_off']);
        add_action('wp_enqueue_scripts', function () use ($eicons) {
            if (isset($_GET['elementor-preview'])) return;
            if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance)) {
                $el = \Elementor\Plugin::$instance;
                if ((isset($el->editor) && $el->editor->is_edit_mode()) || (isset($el->preview) && $el->preview->is_preview_mode())) return;
            }
            $styles = ['font-awesome', 'elementor-icons-shared-0', 'elementor-icons-fa-solid', 'elementor-icons-fa-regular', 'elementor-icons-fa-brands'];
            if ($eicons) $styles[] = 'elementor-icons';
            foreach ($styles as $h) { wp_dequeue_style($h); wp_deregister_style($h); wp_register_style($h, false); mb_stat_inc('assets'); }
            wp_dequeue_script('font-awesome-4-shim'); wp_deregister_script('font-awesome-4-shim'); wp_register_script('font-awesome-4-shim', false);
        }, 9999);
    }
    if ($on('rankmath_sitemap_cache_off')) add_filter('rank_math/sitemap/enable_caching', '__return_false');
    if ($on('abzarwp_fonts_off')) {
        add_filter('style_loader_tag', function ($tag, $handle) {
            if (in_array($handle, ['abzarwp-theme-woodmart-core-fonts', 'abzarwp-fonts-all'], true)) { mb_stat_inc('assets'); return ''; }
            return $tag;
        }, 10, 2);
    }
}

/* ───── بخش ۲: امکانات ویژه پیشخوان ───── */
function mb_snippets_admin($o, $on) {

    /* افزودن منوهای پیشخوان به نوار بالا (فقط سمت سایت) */
    if (!empty($o['admin_bar_menus'])) {
        $pick = (array) $o['admin_bar_menus'];
        add_action('admin_bar_menu', function ($bar) use ($pick) {
            if (is_admin()) return;
            $learned = get_option('mb_menus_learned', []);
            if (!is_array($learned)) return;
            foreach ($pick as $key) {
                if (strpos($key, 'm:') !== 0 || empty($learned[$key])) continue;
                $m = $learned[$key];
                $cap = !empty($m['c']) ? $m['c'] : 'manage_options';
                if (!current_user_can($cap)) continue;
                $slug = substr($key, 2);
                $href = strpos($slug, '.php') !== false ? admin_url($slug) : admin_url('admin.php?page=' . $slug);
                $id = 'mb-bar-' . sanitize_key($slug);
                $bar->add_node(['id' => $id, 'title' => esc_html($m['t']), 'href' => $href]);
                $n = 0;
                foreach ((array) (isset($m['k']) ? $m['k'] : []) as $kid => $kt) {
                    if (++$n > 12) break;
                    $khref = strpos($kid, '.php') !== false ? admin_url($kid) : admin_url('admin.php?page=' . $kid);
                    $bar->add_node(['id' => $id . '-' . sanitize_key($kid), 'parent' => $id, 'title' => esc_html($kt), 'href' => $khref]);
                }
            }
        }, 60);
    }

    /* برون‌بری اکسل کاربران */
    if ($on('users_export')) {
        add_action('admin_head-users.php', function () {
            if (!current_user_can('list_users')) return;
            $url = esc_url(admin_url('admin-post.php?action=mb_export_users_xlsx'));
            $label = esc_js(__('خروجی اکسل', 'disable-bloat-manager'));
            echo '<script>document.addEventListener("DOMContentLoaded",function(){var h=document.querySelector(".wrap h1.wp-heading-inline");if(!h||document.getElementById("mb-users-xlsx"))return;'
                . 'var b=document.createElement("a");b.id="mb-users-xlsx";b.className="page-title-action mb-injected";b.href="' . $url . '";b.textContent="' . $label . '";'
                . 'var a=h.nextElementSibling;if(a&&a.classList.contains("page-title-action"))a.after(b);else h.after(b);});</script>';
        });
        add_action('admin_post_mb_export_users_xlsx', 'mb_users_xlsx_handler');
    }

    /* نوار پیشرفت آپلود افزونه/قالب */
    if ($on('upload_progress')) {
        add_action('admin_footer', function () {
            global $pagenow;
            if (!in_array($pagenow, ['plugin-install.php', 'theme-install.php'], true)) return;
            mb_upload_progress_markup();
        });
    }

    /* تغییر عرض ستون جدول‌های پیشخوان */
    if ($on('column_resize')) {
        add_action('admin_footer', function () {
            $s = function_exists('get_current_screen') ? get_current_screen() : null;
            if ($s && $s->id === mb_admin_hook()) return; // صفحه‌ی خود افزونه جدول وردپرسی ندارد
            mb_column_resize_markup();
        });
    }

    /* پیش‌نمایش موبایل با عرض ثابت در سفارشی‌سازی */
    if ($on('customizer_mobile')) {
        $px = max(320, min(600, (int) $o['customizer_mobile_px']));
        add_action('customize_controls_print_styles', function () use ($px) {
            echo '<style>.wp-full-overlay.preview-mobile #customize-preview{width:' . $px . 'px!important;height:100%!important;max-width:none!important}</style>';
        });
    }
}

/* ───── بخش ۳: ویرایش، محتوا و سایت ───── */
function mb_snippets_content($o, $on) {

    /* جستجو در فهرست دسته‌بندی‌ها هنگام ویرایش */
    if ($on('product_cat_search')) {
        add_action('admin_footer', function () {
            global $pagenow;
            if (!in_array($pagenow, ['post.php', 'post-new.php'], true)) return;
            $ph = esc_js(__('جستجو…', 'disable-bloat-manager'));
            echo '<script>document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll(\'.categorydiv [id$="-all"]\').forEach(function(box){'
                . 'if(box.querySelector(".mb-tax-search"))return;var i=document.createElement("input");i.type="text";i.className="mb-tax-search";i.placeholder="' . $ph . '";'
                . 'i.style.cssText="width:100%;margin:8px 0;box-sizing:border-box";box.prepend(i);'
                . 'i.addEventListener("input",function(){var q=this.value.toLowerCase();box.querySelectorAll("li").forEach(function(li){'
                . 'li.style.display=li.textContent.toLowerCase().indexOf(q)>-1?"":"none"})})})});</script>';
        });
    }

    /* ویرایشگر دیداری برای توضیح دسته‌بندی/برچسب محصول */
    if ($on('term_visual_editor')) {
        add_action('admin_print_footer_scripts', function () {
            global $pagenow;
            if ($pagenow !== 'edit-tags.php') return;
            $tax = isset($_GET['taxonomy']) ? sanitize_key($_GET['taxonomy']) : '';
            if (!in_array($tax, ['product_cat', 'product_tag'], true)) return;
            ob_start();
            wp_editor('', 'mb_term_desc', ['textarea_name' => 'description', 'media_buttons' => false, 'teeny' => true, 'textarea_rows' => 8]);
            $html = ob_get_clean();
            echo '<script>(function(){var old=document.getElementById("description");if(!old)return;'
                . 'var w=document.createElement("div");w.innerHTML=' . wp_json_encode($html, JSON_HEX_TAG | JSON_HEX_AMP) . ';'
                . 'var val=old.value;old.parentNode.replaceChild(w,old);var t=document.getElementById("mb_term_desc");if(t)t.value=val;})();</script>';
        }, 5);
    }

    /* نمایش فارسی آدرس نوشته‌ها */
    if ($on('persian_permalinks')) {
        $decode = function ($url) { return is_admin() ? $url : rawurldecode($url); };
        add_filter('post_link', $decode, 99);
        add_filter('post_type_link', $decode, 99);
        add_filter('page_link', $decode, 99);
        add_filter('term_link', $decode, 99);
    }

    /* ابزار تغییر اندازه‌ی متن نوشته‌ها */
    if ($on('font_resizer')) {
        add_filter('the_content', function ($content) {
            if (!is_singular('post') || !in_the_loop() || !is_main_query()) return $content;
            static $done = false;
            if ($done) return $content;
            $done = true;
            $small = esc_attr__('کوچک‌تر کردن متن', 'disable-bloat-manager');
            $reset = esc_attr__('بازنشانی اندازه متن', 'disable-bloat-manager');
            $big = esc_attr__('بزرگ‌تر کردن متن', 'disable-bloat-manager');
            $label = esc_attr__('اندازه متن', 'disable-bloat-manager');
            $toolbar = '<div class="mb-fs-toolbar" role="group" aria-label="' . $label . '">'
                . '<button type="button" data-fs="-1" aria-label="' . $small . '">A−</button>'
                . '<button type="button" data-fs="0" aria-label="' . $reset . '">A</button>'
                . '<button type="button" data-fs="1" aria-label="' . $big . '">A+</button></div>';
            return $toolbar . '<div class="mb-fs-body">' . $content . '</div>';
        }, 20);
        add_action('wp_footer', function () {
            if (!is_singular('post')) return;
            echo '<style>.mb-fs-toolbar{display:flex;gap:6px;margin:0 0 16px}.mb-fs-toolbar button{cursor:pointer;padding:4px 12px;border:1px solid #ccc;border-radius:6px;background:#f7f7f7;font-size:14px;line-height:1.6}.mb-fs-toolbar button:hover{background:#eee}</style>';
            echo <<<'HTML'
<script>(function(){var body=document.querySelector(".mb-fs-body"),bar=document.querySelector(".mb-fs-toolbar");if(!body||!bar)return;
var STEP=0.1,MIN=0.7,MAX=1.8,KEY="mb_fs_scale",scale=1;try{scale=parseFloat(localStorage.getItem(KEY))||1}catch(e){}
var els=body.querySelectorAll("p,li,h1,h2,h3,h4,h5,h6,blockquote,td,th,figcaption,span,a");
els.forEach(function(el){el.dataset.fsBase=parseFloat(getComputedStyle(el).fontSize)});
function apply(){els.forEach(function(el){el.style.fontSize=(el.dataset.fsBase*scale).toFixed(2)+"px"});try{localStorage.setItem(KEY,scale)}catch(e){}}
bar.addEventListener("click",function(e){var b=e.target.closest("button[data-fs]");if(!b)return;var d=parseInt(b.dataset.fs,10);scale=d===0?1:Math.min(MAX,Math.max(MIN,scale+d*STEP));apply()});
if(scale!==1)apply();})();</script>
HTML;
        }, 99);
    }

    /* اعتبارسنجی نام فارسی در فرم‌های المنتور پرو */
    if ($on('iran_name_elementor')) {
        add_action('elementor_pro/forms/validation', function ($record, $ajax) {
            foreach ((array) $record->get('fields') as $id => $field) {
                $v = trim((string) $field['value']);
                if ($v === '') continue;
                $is_name = in_array($id, ['name', 'form-field-name'], true) || stripos($id, 'name') !== false;
                if (!$is_name || (isset($field['type']) && in_array($field['type'], ['email', 'tel', 'url', 'number'], true))) continue;
                if (!preg_match('/^[\x{0600}-\x{06FF}\x{200C}\s]+$/u', $v)) {
                    $ajax->add_error($id, __('نام را فقط با حروف فارسی بنویسید.', 'disable-bloat-manager'));
                }
            }
        }, 10, 2);
    }
}

/* ───── بخش ۴: فروشگاه (افزودنی‌ها) ───── */
function mb_snippets_woo($o, $on) {
    if (!function_exists('WC') && !class_exists('WooCommerce')) return;

    /* ستون نوع مشتری در فهرست سفارش‌ها (کلاسیک + HPOS) */
    if ($on('wc_customer_column')) {
        $col = function ($columns) {
            $new = [];
            foreach ($columns as $key => $column) {
                $new[$key] = $column;
                if ($key === 'order_status') $new['mb_customer_type'] = __('نوع مشتری', 'disable-bloat-manager');
            }
            return isset($new['mb_customer_type']) ? $new : array_merge($new, ['mb_customer_type' => __('نوع مشتری', 'disable-bloat-manager')]);
        };
        add_filter('manage_edit-shop_order_columns', $col, 20);
        add_filter('manage_woocommerce_page_wc-orders_columns', $col, 20);
        $content = function ($column, $order_or_id) {
            if ($column !== 'mb_customer_type') return;
            $order = is_a($order_or_id, 'WC_Order') ? $order_or_id : wc_get_order($order_or_id);
            if (!$order) { echo '—'; return; }
            $cid = $order->get_customer_id();
            if ($cid) {
                $count = (int) wc_get_customer_order_count($cid);
            } else {
                $email = $order->get_billing_email();
                if (!$email) { echo esc_html__('مهمان', 'disable-bloat-manager'); return; }
                $count = count(wc_get_orders(['billing_email' => $email, 'limit' => -1, 'return' => 'ids', 'status' => array_keys(wc_get_order_statuses())]));
            }
            if ($count > 1) {
                /* translators: %s: number of purchases */
                echo esc_html(sprintf(__('مشتری · %s بار خرید', 'disable-bloat-manager'), number_format_i18n($count)));
            } else {
                echo esc_html__('مهمان', 'disable-bloat-manager');
            }
        };
        add_action('manage_shop_order_posts_custom_column', $content, 20, 2);
        add_action('manage_woocommerce_page_wc-orders_custom_column', $content, 20, 2);
    }

    /* تصویر محصول در تسویه‌حساب */
    if ($on('wc_checkout_thumb')) {
        add_filter('woocommerce_cart_item_name', function ($name, $cart_item) {
            if (!is_checkout() || empty($cart_item['data']) || !is_a($cart_item['data'], 'WC_Product')) return $name;
            return $cart_item['data']->get_image([50, 50], ['class' => 'alignleft', 'style' => 'margin-inline-end:10px;border-radius:6px']) . $name;
        }, 99, 2);
    }

    /* تصویر جایگزین محصولات بدون تصویر */
    if ($on('wc_placeholder_img') && !empty($o['wc_placeholder_img_url'])) {
        $url = esc_url($o['wc_placeholder_img_url']);
        add_filter('woocommerce_placeholder_img_src', function () use ($url) { return $url; }, 99);
    }

    /* حذف تصاویر محصول هنگام حذف محصول (اگر جای دیگری استفاده نشده باشند) */
    if ($on('wc_delete_images')) {
        add_action('before_delete_post', function ($post_id) {
            if (get_post_type($post_id) !== 'product' || !current_user_can('delete_post', $post_id)) return;
            $product = wc_get_product($post_id);
            if (!$product) return;
            $ids = array_filter(array_merge([(int) $product->get_image_id()], array_map('intval', $product->get_gallery_image_ids())));
            foreach (array_unique($ids) as $img) {
                if (!mb_product_image_used_elsewhere($img, $post_id)) wp_delete_attachment($img, true);
            }
        }, 10, 1);
    }
}

/** آیا تصویر در محصول دیگری (شاخص یا گالری) استفاده شده است؟ */
function mb_product_image_used_elsewhere($image_id, $current_product_id) {
    $q = new WP_Query([
        'post_type' => 'product', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => 20,
        'post__not_in' => [(int) $current_product_id],
        'meta_query' => ['relation' => 'OR',
            ['key' => '_thumbnail_id', 'value' => (int) $image_id, 'compare' => '='],
            ['key' => '_product_image_gallery', 'value' => (string) $image_id, 'compare' => 'LIKE'],
        ],
    ]);
    foreach ($q->posts as $pid) {
        if ((int) get_post_thumbnail_id($pid) === (int) $image_id) return true;
        $gallery = array_map('intval', array_filter(explode(',', (string) get_post_meta($pid, '_product_image_gallery', true))));
        if (in_array((int) $image_id, $gallery, true)) return true;
    }
    return false;
}
/* ───── برون‌بری اکسل کاربران ───── */
function mb_users_xlsx_handler() {
    if (!current_user_can('list_users')) wp_die(__('اجازه‌ی این کار را ندارید.', 'disable-bloat-manager'), '', ['response' => 403]);
    if (!class_exists('ZipArchive')) wp_die(__('افزونه‌ی PHP ZipArchive روی سرور فعال نیست.', 'disable-bloat-manager'));
    if (!function_exists('count_many_users_posts')) require_once ABSPATH . 'wp-admin/includes/user.php';
    @set_time_limit(0);
    $columns = apply_filters('manage_users_columns', [
        'username' => __('نام کاربری', 'disable-bloat-manager'), 'name' => __('نام', 'disable-bloat-manager'),
        'email' => __('ایمیل', 'disable-bloat-manager'), 'role' => __('نقش', 'disable-bloat-manager'), 'posts' => __('نوشته‌ها', 'disable-bloat-manager'),
    ]);
    unset($columns['cb']);
    $columns = array_filter($columns, function ($t) { return trim(wp_strip_all_tags((string) $t)) !== ''; });
    $excel_column = function ($n) { $name = ''; while ($n > 0) { $n--; $name = chr(65 + ($n % 26)) . $name; $n = (int) ($n / 26); } return $name; };
    $xml_escape = function ($v) { return htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8'); };
    $make_row = function ($rn, $values) use ($excel_column, $xml_escape) {
        $xml = '<row r="' . $rn . '">';
        foreach (array_values($values) as $i => $v) {
            $xml .= '<c r="' . $excel_column($i + 1) . $rn . '" t="inlineStr"><is><t xml:space="preserve">' . $xml_escape($v) . '</t></is></c>';
        }
        return $xml . '</row>';
    };
    $sheet_rows = $make_row(1, array_map(function ($t) { return trim(wp_strip_all_tags((string) $t)); }, array_values($columns)));
    $rn = 2; $offset = 0; $batch = 500;
    do {
        $users = get_users(['number' => $batch, 'offset' => $offset, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'all']);
        if (!$users) break;
        $post_counts = count_many_users_posts(wp_list_pluck($users, 'ID'));
        foreach ($users as $user) {
            $values = [];
            foreach ($columns as $cname => $ctitle) {
                switch ($cname) {
                    case 'username': $v = $user->user_login; break;
                    case 'name':
                        $v = trim($user->first_name . ' ' . $user->last_name);
                        if ($v === '') $v = '—';
                        break;
                    case 'email': $v = $user->user_email; break;
                    case 'role':
                        $roles = [];
                        foreach ($user->roles as $role) {
                            $names = wp_roles()->role_names;
                            if (isset($names[$role])) $roles[] = translate_user_role($names[$role]);
                        }
                        $v = implode(', ', $roles);
                        break;
                    case 'posts': $v = isset($post_counts[$user->ID]) ? (int) $post_counts[$user->ID] : 0; break;
                    default:
                        $custom = apply_filters('manage_users_custom_column', '', $cname, $user->ID);
                        $v = is_scalar($custom) ? html_entity_decode(wp_strip_all_tags((string) $custom), ENT_QUOTES, 'UTF-8') : '';
                }
                $values[] = $v;
            }
            $sheet_rows .= $make_row($rn++, $values);
        }
        $offset += $batch;
    } while (count($users) === $batch);
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $sheet_rows . '</sheetData></worksheet>';
    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Users" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => $workbook,
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
        'xl/worksheets/sheet1.xml' => $sheet,
    ];
    $temp = wp_tempnam('mb-users-export.xlsx');
    if (!$temp) wp_die(__('ساخت فایل موقت امکان‌پذیر نیست.', 'disable-bloat-manager'));
    $zip = new ZipArchive();
    if ($zip->open($temp, ZipArchive::OVERWRITE) !== true) { @unlink($temp); wp_die(__('ساخت فایل اکسل ناموفق بود.', 'disable-bloat-manager')); }
    foreach ($files as $path => $content) $zip->addFromString($path, $content);
    $zip->close();
    if (!file_exists($temp) || filesize($temp) === 0) { @unlink($temp); wp_die(__('فایل اکسل ساخته نشد.', 'disable-bloat-manager')); }
    nocache_headers();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="users-export-' . gmdate('Y-m-d') . '.xlsx"');
    header('Content-Length: ' . filesize($temp));
    readfile($temp);
    @unlink($temp);
    exit;
}

/* ───── نوار پیشرفت آپلود افزونه/قالب ───── */
function mb_upload_progress_markup() {
    $i18n = [
        'uploading' => __('در حال آپلود…', 'disable-bloat-manager'),
        'uploadInstall' => __('در حال آپلود و نصب…', 'disable-bloat-manager'),
        'installed' => __('آپلود کامل شد، در حال نصب…', 'disable-bloat-manager'),
        'remaining' => __('حدود {t} مانده', 'disable-bloat-manager'),
        'finishing' => __('در حال اتمام…', 'disable-bloat-manager'),
        'minutes' => __('{m} دقیقه و {s} ثانیه', 'disable-bloat-manager'),
        'seconds' => __('{s} ثانیه', 'disable-bloat-manager'),
    ];
    echo '<style>#mb-upl-toast{display:none;position:fixed;top:50px;left:20px;z-index:999999;width:290px;background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;border-radius:8px;padding:12px 14px;box-shadow:0 3px 12px rgba(0,0,0,.15)}#mb-upl-toast.show{display:block}#mb-upl-title{font-size:13px;font-weight:600;margin:0 0 8px;color:#1d2327}#mb-upl-track{height:8px;background:#dcdcde;border-radius:4px;overflow:hidden;position:relative}#mb-upl-bar{height:100%;width:0;background:#2271b1;border-radius:4px;transition:width .15s linear;position:absolute;top:0;left:0}#mb-upl-track.indet #mb-upl-bar{width:35%;transition:none;animation:mb-upl-move 1.2s ease-in-out infinite}@keyframes mb-upl-move{0%{left:-35%}100%{left:100%}}#mb-upl-info{margin-top:8px;font-size:12px;color:#50575e;display:flex;justify-content:space-between}</style>';
    echo '<div id="mb-upl-toast"><p id="mb-upl-title"></p><div id="mb-upl-track"><div id="mb-upl-bar"></div></div><div id="mb-upl-info"><span id="mb-upl-pct"></span><span id="mb-upl-time"></span></div></div>';
    echo '<script>window.mbUplI18n=' . wp_json_encode($i18n, JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
    echo <<<'HTML'
<script>(function(){var T=window.mbUplI18n||{};
var toast=document.getElementById("mb-upl-toast"),title=document.getElementById("mb-upl-title"),track=document.getElementById("mb-upl-track"),bar=document.getElementById("mb-upl-bar"),pct=document.getElementById("mb-upl-pct"),timeEl=document.getElementById("mb-upl-time");
var NATIVE_KEY="mbUplUseNative",SPEED_KEY="mbUplSpeedBps",DEFAULT_SPEED=1048576,timer=null,deadline=0;
function getSpeed(){try{var s=parseFloat(localStorage.getItem(SPEED_KEY));if(s>20480)return s}catch(e){}return DEFAULT_SPEED}
function saveSpeed(b){try{if(b>20480)localStorage.setItem(SPEED_KEY,String(Math.round(b)))}catch(e){}}
function installSeconds(b){return 3+(b/1048576)*0.7}
function fmt(b){return b>1048576?(b/1048576).toFixed(1)+" MB":(b/1024).toFixed(0)+" KB"}
function fmtTime(s){return s>=60?(T.minutes||"").replace("{m}",Math.floor(s/60)).replace("{s}",s%60):(T.seconds||"").replace("{s}",s)}
function tick(){var left=Math.ceil((deadline-Date.now())/1000);timeEl.textContent=left>0?(T.remaining||"").replace("{t}",fmtTime(left)):(T.finishing||"")}
function startTimer(s){deadline=Date.now()+s*1000;tick();clearInterval(timer);timer=setInterval(tick,500)}
function indeterminate(msg){title.textContent=msg;track.classList.add("indet");pct.textContent=""}
function nativeSubmit(form,size){try{sessionStorage.setItem(NATIVE_KEY,"1")}catch(e){}indeterminate(T.uploadInstall);startTimer(size/getSpeed()+installSeconds(size));HTMLFormElement.prototype.submit.call(form)}
document.addEventListener("submit",function(e){var form=e.target;if(!form.matches||!form.matches("form.wp-upload-form"))return;
var fi=form.querySelector('input[type="file"]');if(!fi||!fi.files.length)return;var size=fi.files[0].size;toast.classList.add("show");
var useNative=false;try{useNative=sessionStorage.getItem(NATIVE_KEY)==="1"}catch(e2){}
if(useNative){indeterminate(T.uploadInstall);startTimer(size/getSpeed()+installSeconds(size));return}
e.preventDefault();track.classList.remove("indet");bar.style.width="0";title.textContent=T.uploading;startTimer(size/getSpeed()+installSeconds(size));
var xhr=new XMLHttpRequest(),t0=Date.now();xhr.open("POST",form.action,true);
xhr.upload.addEventListener("progress",function(ev){if(!ev.lengthComputable)return;var p=Math.round(ev.loaded/ev.total*100);bar.style.width=p+"%";pct.textContent=p+"%  ("+fmt(ev.loaded)+" / "+fmt(ev.total)+")";var el=(Date.now()-t0)/1000;if(el>0.8&&ev.loaded>0)deadline=Date.now()+((ev.total-ev.loaded)/(ev.loaded/el)+installSeconds(ev.total))*1000});
xhr.upload.addEventListener("load",function(){var el=(Date.now()-t0)/1000;if(el>0.8)saveSpeed(size/el);bar.style.width="100%";indeterminate(T.installed);deadline=Date.now()+installSeconds(size)*1000});
xhr.addEventListener("load",function(){if(xhr.status===403||xhr.status===0){nativeSubmit(form,size);return}clearInterval(timer);document.open();document.write(xhr.responseText);document.close()});
xhr.addEventListener("error",function(){nativeSubmit(form,size)});
xhr.send(new FormData(form))},false);
window.addEventListener("pageshow",function(){toast.classList.remove("show");clearInterval(timer)});})();</script>
HTML;
}

/* ───── تغییر عرض ستون جدول‌های پیشخوان ───── */
function mb_column_resize_markup() {
    echo <<<'HTML'
<style>
.mb-cr-wrap{width:100%;max-width:100%;overflow:hidden}
.mb-cr-wrap>.wp-list-table{margin:0}
.wp-list-table.mb-cr-ready{table-layout:fixed!important;width:100%!important;max-width:100%!important}
.wp-list-table.mb-cr-ready>thead>tr>th,.wp-list-table.mb-cr-ready>thead>tr>td,.wp-list-table.mb-cr-ready>tbody>tr>th,.wp-list-table.mb-cr-ready>tbody>tr>td,.wp-list-table.mb-cr-ready>tfoot>tr>th,.wp-list-table.mb-cr-ready>tfoot>tr>td{width:auto!important;min-width:0!important;max-width:none!important;overflow-wrap:anywhere}
.wp-list-table th,.wp-list-table td.manage-column{position:relative}
.wp-list-table .mb-col-resizer{position:absolute;top:0;width:9px;height:100%;z-index:99;cursor:col-resize;touch-action:none;user-select:none}
.wp-list-table .mb-col-resizer::after{content:"";position:absolute;top:0;bottom:0;left:4px;width:1px;background:#a7aaad;transition:background .15s,width .15s}
.wp-list-table .mb-col-resizer:hover::after,.wp-list-table .mb-col-resizer.active::after{width:3px;left:3px;background:#2271b1}
.wp-list-table .mb-col-resizer.active{background:rgba(34,113,177,.08)}
body.mb-col-resizing,body.mb-col-resizing *{cursor:col-resize!important;user-select:none!important}
</style>
<script>(function(){
var MOBILE_MAX=782,MIN_PX=60;
var bodyMatch=document.body.className.match(/(?:^|\s)([a-z0-9_-]+)-php(?:\s|$)/);
var screenName=bodyMatch?bodyMatch[1]:location.pathname;
var instances=[];
function setup(table,tableIndex){
var tableId=table.id||table.className.replace(/\s+/g,"_");
var storageKey="mb_colw_"+screenName+"_"+tableId+"_"+tableIndex;
var isRTL=getComputedStyle(table).direction==="rtl";
var wrap=table.parentElement;
if(!wrap.classList.contains("mb-cr-wrap")){wrap=document.createElement("div");wrap.className="mb-cr-wrap";table.parentNode.insertBefore(wrap,table);wrap.appendChild(table)}
var colgroup=null,fr=[],defaults=[],minsPx=[],ids=[];
function loadSaved(){try{return JSON.parse(localStorage.getItem(storageKey)||"{}")}catch(e){return{}}}
function save(){var data={};ids.forEach(function(id,i){data[id]=fr[i]});try{localStorage.setItem(storageKey,JSON.stringify(data))}catch(e){}}
function clearSaved(){try{localStorage.removeItem(storageKey)}catch(e){}}
function normalize(arr){var sum=arr.reduce(function(a,b){return a+b},0)||1;return arr.map(function(v){return v/sum})}
function apply(){fr.forEach(function(f,i){colgroup.children[i].style.setProperty("width",(f*100)+"%","important")})}
function teardown(){table.querySelectorAll("thead .mb-col-resizer").forEach(function(el){el.remove()});if(colgroup){colgroup.remove();colgroup=null}table.classList.remove("mb-cr-ready")}
function build(){
teardown();
if(window.innerWidth<=MOBILE_MAX)return;
var all=[].slice.call(table.querySelectorAll("thead tr:first-child > th, thead tr:first-child > td"));
var headers=all.filter(function(h){return !h.classList.contains("hidden")&&getComputedStyle(h).display!=="none"});
if(!headers.length)return;
ids=headers.map(function(h,i){var c=[].slice.call(h.classList).find(function(n){return n.indexOf("column-")===0});return c||"column-"+i});
var defaultsPx=headers.map(function(h){return h.getBoundingClientRect().width});
defaults=normalize(defaultsPx);
minsPx=defaultsPx.map(function(w){return Math.min(MIN_PX,w)});
var saved=loadSaved();
fr=normalize(headers.map(function(h,i){var s=parseFloat(saved[ids[i]]);return s>0?s:defaults[i]}));
colgroup=document.createElement("colgroup");
headers.forEach(function(){colgroup.appendChild(document.createElement("col"))});
table.insertBefore(colgroup,table.firstChild);
table.classList.add("mb-cr-ready");
apply();
headers.forEach(function(header,i){
if(i===headers.length-1||header.classList.contains("check-column"))return;
var resizer=document.createElement("span");
resizer.className="mb-col-resizer";resizer.setAttribute("aria-hidden","true");
resizer.style[isRTL?"left":"right"]="0";
header.appendChild(resizer);
resizer.addEventListener("click",function(e){e.stopPropagation()});
resizer.addEventListener("dblclick",function(e){e.preventDefault();e.stopPropagation();fr=defaults.slice();apply();clearSaved()});
resizer.addEventListener("pointerdown",function(e){
if(e.pointerType==="mouse"&&e.button!==0)return;
e.preventDefault();e.stopPropagation();
resizer.setPointerCapture(e.pointerId);
var startX=e.clientX,startFr=fr.slice(),tableW=table.getBoundingClientRect().width||1;
var pair=startFr[i]+startFr[i+1],minA=minsPx[i]/tableW,minB=minsPx[i+1]/tableW;
resizer.classList.add("active");document.body.classList.add("mb-col-resizing");
var move=function(ev){var deltaPx=isRTL?startX-ev.clientX:ev.clientX-startX;var a=startFr[i]+deltaPx/tableW;a=Math.max(minA,Math.min(a,pair-minB));fr[i]=a;fr[i+1]=pair-a;apply()};
var stop=function(ev){resizer.removeEventListener("pointermove",move);resizer.removeEventListener("pointerup",stop);resizer.removeEventListener("pointercancel",stop);try{resizer.releasePointerCapture(ev.pointerId)}catch(err){}resizer.classList.remove("active");document.body.classList.remove("mb-col-resizing");save()};
resizer.addEventListener("pointermove",move);
resizer.addEventListener("pointerup",stop);
resizer.addEventListener("pointercancel",stop);
});
});
}
build();
instances.push({build:build,teardown:teardown});
}
function init(){
document.querySelectorAll(".wp-list-table").forEach(setup);
document.querySelectorAll(".hide-column-tog").forEach(function(cb){cb.addEventListener("change",function(){setTimeout(function(){instances.forEach(function(inst){inst.build()})},50)})});
var wasMobile=window.innerWidth<=MOBILE_MAX;
window.addEventListener("resize",function(){var isMobile=window.innerWidth<=MOBILE_MAX;if(isMobile!==wasMobile){wasMobile=isMobile;instances.forEach(function(inst){inst.build()})}});
}
if(document.readyState==="complete")init();else window.addEventListener("load",init);
})();</script>
HTML;
}
