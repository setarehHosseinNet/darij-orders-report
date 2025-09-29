<?php
/**
 * Plugin Name: Darij Orders Report PRO (Iframe + Jalali Datepicker)
 * Description: گزارش خرید/فروش داخل iframe ایزوله با جستجو، فیلتر تاریخ شمسی، خروجی PDF/Excel و سطح دسترسی نقش‌محور (Admin/Shop Manager/Customer).
 * Version: 3.0.0
 * Author: hossein Setareh
 * Author URI: https://github.com/setarehHosseinNet/darij-store-chat-frontend
 * Text Domain: darij-orders-report-pro
 */

if (!defined('ABSPATH')) exit;

define('DORP_VER', '3.0.0');
define('DORP_URL', plugin_dir_url(__FILE__));
define('DORP_DIR', plugin_dir_path(__FILE__));

/* ───────────────────── Shortcode: [darij_orders_report limit="-1"] ───────────────────── */
add_shortcode('darij_orders_report', function($atts){
  $a = shortcode_atts(['limit' => '-1'], $atts, 'darij_orders_report');
  $limit = (int)$a['limit'];

  // iframe به admin-post.php تا وردپرس کامل لود باشد
  $src = esc_url( add_query_arg([
      'action' => 'dorp_iframe',
      'limit'  => $limit,
  ], admin_url('admin-post.php')) );

  return '<iframe src="'.$src.'" style="width:100%;min-height:980px;border:none;" loading="lazy" referrerpolicy="no-referrer"></iframe>';
});

/* ─────────────────────────── Iframe Endpoint ─────────────────────────── */
add_action('admin_post_nopriv_dorp_iframe', 'dorp_render_iframe');
add_action('admin_post_dorp_iframe',        'dorp_render_iframe');

/* ========================== Helpers (Pure PHP) ========================== */
/* ارقام فارسی/عربی → لاتین */
if (!function_exists('drj_to_latin')) {
  function drj_to_latin($s){
    return strtr((string)$s, [
      '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
      '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'
    ]);
  }
}
/* نرمال‌سازی موبایل → 09XXXXXXXXX */
if (!function_exists('darij_norm_mobile')) {
  function darij_norm_mobile($raw){
    $s = drj_to_latin(is_array($raw)? implode(' ', array_map('strval',$raw)) : (string)$raw);
    $s = preg_replace('/[^\d\+]/','',$s);
    if (preg_match('/^(?:\+?98|0098|0)?(9\d{9})$/', $s, $m)) return '0'.$m[1];
    if (preg_match('/(?:\+?98|0098|0)?(9\d{9})/', $s, $m))     return '0'.$m[1];
    return trim($raw) !== '' ? (string)$raw : '';
  }
}
/* وضعیت ووکامرس → فارسی */
if (!function_exists('darij_status_fa')) {
  function darij_status_fa($status) {
    $s = strtolower(trim((string)$status));
    $s = preg_replace('~^wc-~','',$s);
    $map = [
      'pending'=>'در انتظار پرداخت','processing'=>'در حال پردازش','on-hold'=>'در انتظار (on-hold)',
      'completed'=>'تکمیل شد','cancelled'=>'لغو شد','refunded'=>'بازپرداخت شد','failed'=>'ناموفق','trash'=>'زباله‌دان',
    ];
    return $map[$s] ?? ($status ?: '—');
  }
}
/* تاریخ گرگوری (برای ذخیره نمایشی/سرچ؛ نمایش نهایی در JS شمسی می‌شود) */
if (!function_exists('darij_date_gregorian')) {
  function darij_date_gregorian($in, $fmt='Y/m/d H:i'){
    if ($in instanceof WC_DateTime || $in instanceof DateTimeInterface) $ts = $in->getTimestamp();
    elseif (is_numeric($in)) $ts = (strlen((string)$in)>10) ? floor(((int)$in)/1000) : (int)$in;
    else { $try = strtotime((string)$in); if ($try === false) return (string)$in; $ts = $try; }
    return date_i18n($fmt, $ts);
  }
}
/* باز کردن مقادیر سریال/JSON به آرایه سادهٔ رشته */
if (!function_exists('darij_flatten_field_values')) {
  function darij_flatten_field_values($v){
    if (is_array($v)) {
      $out=[];
      foreach($v as $x){ $out = array_merge($out, darij_flatten_field_values($x)); }
      return $out;
    }
    $s = trim((string)$v);
    if ($s==='') return [];
    if ($s[0]=='{' || $s[0]=='[') {
      $j = json_decode($s, true);
      if (is_array($j)) return darij_flatten_field_values($j);
    }
    return [$s];
  }
}
/* خواندن فیلدهای یک submission (جدول e_submissions_values) */
if (!function_exists('darij_get_submission_fields')) {
  function darij_get_submission_fields($sub_id){
    global $wpdb; $tbl = $wpdb->prefix.'e_submissions_values';
    $pairs = (array)$wpdb->get_results($wpdb->prepare(
      "SELECT `key`,`value` FROM {$tbl} WHERE submission_id=%d", (int)$sub_id
    ), ARRAY_A);
    $out=[];
    foreach($pairs as $p){
      $k=(string)$p['key']; $v=$p['value'];
      if (is_serialized($v)) $v = maybe_unserialize($v);
      else {
        $tmp = json_decode((string)$v, true);
        if (json_last_error()===JSON_ERROR_NONE) $v=$tmp;
      }
      $out[$k]=$v;
    }
    return $out;
  }
}
/* استخراج URL تصاویر از ورودی‌های چندشکلی */
if (!function_exists('darij_image_urls_from_value')) {
  function darij_image_urls_from_value($raw){
    $urls=[]; $push=function($u)use(&$urls){ if($u && filter_var($u,FILTER_VALIDATE_URL)) $urls[]=$u; };
    $probe=function($x)use(&$push,&$probe){
      if (is_array($x)){
        if(isset($x['url'])) $push($x['url']);
        if(isset($x[0]['url'])) $push($x[0]['url']);
        if(isset($x['id'])){ $u=wp_get_attachment_url((int)$x['id']); if($u)$push($u); }
        foreach($x as $v){ if(is_string($v)) $push($v); }
        return;
      }
      $s=trim((string)$x); if($s==='') return;
      if ($s[0]=='{' || $s[0]=='['){ $j=json_decode($s,true); if(is_array($j)) return $probe($j); }
      if (ctype_digit(drj_to_latin($s))){ $u=wp_get_attachment_url((int)drj_to_latin($s)); if($u)$push($u); return; }
      $push($s);
    };
    $probe($raw);
    return array_values(array_unique($urls));
  }
}
/* فرمت مبلغ */
if (!function_exists('darij_plain_price')) {
  function darij_plain_price($amount, $suffix=' ریال'){
    $s = is_string($amount) ? drj_to_latin($amount) : (string)$amount;
    if (preg_match_all('/\d+/', $s, $m) && !empty($m[0])) {
      $num = (int) implode('', $m[0]);
      return number_format($num, 0, '.', ',') . $suffix;
    }
    return trim((string)$amount) !== '' ? (string)$amount : '—';
  }
}
/* آیا submission مال همین کاربر است؟ */
if (!function_exists('darij_submission_belongs_to_user')) {
  function darij_submission_belongs_to_user(array $fields, $user_id){
    $uid = (string)(int)$user_id;
    $a = isset($fields['field_86eb58a']) ? trim((string)reset(darij_flatten_field_values($fields['field_86eb58a']))) : '';
    if ($a !== '') { $a = drj_to_latin($a); if ((string)(int)$a === $uid) return true; }
    $b = isset($fields['field_37797dc']) ? trim((string)reset(darij_flatten_field_values($fields['field_37797dc']))) : '';
    if ($b !== '') { $digits = preg_replace('/\D+/', '', drj_to_latin($b)); if ($digits !== '' && $digits === $uid) return true; }
    return false;
  }
}
/* لود submissions از جدول e_submissions */
if (!function_exists('darij_get_form_submissions')) {
  function darij_get_form_submissions($form_name, $limit=-1, $only_uid=null){
    global $wpdb;
    $tbl = $wpdb->prefix.'e_submissions';
    $limit = (int)$limit;
    $rows = (array)$wpdb->get_results($wpdb->prepare(
      "SELECT id, form_name, created_at FROM {$tbl} WHERE form_name=%s ORDER BY id DESC".($limit>0?" LIMIT {$limit}":""),
      (string)$form_name
    ), ARRAY_A);
    $out=[];
    foreach($rows as $r){
      $sid = (int)$r['id'];
      $fields = darij_get_submission_fields($sid);
      if ($only_uid !== null && !darij_submission_belongs_to_user($fields, $only_uid)) continue;
      $created_at = (string)$r['created_at'];
      $created_ts = strtotime($created_at) ?: 0;
      $out[] = ['sid'=>$sid, 'created_at'=>$created_at, 'created_ts'=>$created_ts, 'fields'=>$fields];
    }
    return $out;
  }
}
/* نام+موبایل از user_id */
if (!function_exists('darij_user_name_phone')) {
  function darij_user_name_phone($user_id){
    $u = get_userdata((int)$user_id);
    if(!$u) return ['—','—'];
    $first = get_user_meta($u->ID,'first_name',true);
    $last  = get_user_meta($u->ID,'last_name',true);
    $full  = trim(($first?:'').' '.($last?:''));
    if($full==='') $full = $u->display_name ?: ('user#'.$u->ID);
    $phone_meta_key = apply_filters('wp_sms_user_mobile_field', '');
    $cands = array_filter([$phone_meta_key, 'mobile_number','billing_phone','digits_phone','wpsms_mobile','user_mobile','mobile','phone']);
    $phone='';
    foreach($cands as $k){ $v = get_user_meta($u->ID, $k, true); if($v){ $phone = darij_norm_mobile($v); if($phone) break; } }
    return [$full, ($phone?:'—')];
  }
}
/* حدس موبایل از فیلدهای فرم */
if (!function_exists('darij_guess_phone_from_fields')) {
  function darij_guess_phone_from_fields(array $f){
    $candKeys = ['mobile_number','billing_phone','user_mobile','mobile','phone','tel','digits_phone','wpsms_mobile','شماره','شماره تماس','شماره_تماس','شماره موبایل','شماره_موبایل'];
    $cands=[];
    foreach ($candKeys as $k){
      foreach ($f as $fk=>$fv){
        if (strcasecmp($fk,$k)===0) $cands = array_merge($cands, darij_flatten_field_values($fv));
      }
    }
    if (empty($cands)) {
      foreach ($f as $fv){ $cands = array_merge($cands, darij_flatten_field_values($fv)); }
    }
    foreach ($cands as $s){
      $m = darij_norm_mobile($s);
      if ($m) return $m;
    }
    return '';
  }
}
/* پیدا کردن کاربر از سرنخ (ID/login/email/نام) */
if (!function_exists('darij_find_user_from_hint')) {
  function darij_find_user_from_hint($hint, array $fields){
    $hint = trim((string)$hint);
    if ($hint==='') return null;

    $digits = preg_replace('/\D+/', '', drj_to_latin($hint));
    if ($digits !== '') {
      $u = get_userdata((int)$digits);
      if ($u instanceof WP_User) return $u;
    }
    if (is_email($hint)) {
      $u = get_user_by('email', $hint);
      if ($u instanceof WP_User) return $u;
    }
    $u = get_user_by('login', $hint);
    if ($u instanceof WP_User) return $u;
    $u = get_user_by('slug', sanitize_title($hint));
    if ($u instanceof WP_User) return $u;

    $q = new WP_User_Query([
      'number' => 1,
      'search' => '*'.esc_sql($hint).'*',
      'search_columns' => ['user_login','user_nicename','display_name','user_email'],
    ]);
    $r = $q->get_results();
    if (!empty($r)) return $r[0];

    if (strpos($hint, ' ') !== false) {
      [$fn,$ln] = array_map('trim', explode(' ', $hint, 2));
      if ($fn && $ln) {
        $q2 = new WP_User_Query([
          'number' => 1,
          'meta_query' => [
            'relation' => 'AND',
            ['key'=>'first_name','value'=>$fn,'compare'=>'LIKE'],
            ['key'=>'last_name', 'value'=>$ln,'compare'=>'LIKE'],
          ],
        ]);
        $r2 = $q2->get_results();
        if (!empty($r2)) return $r2[0];
      }
    }

    $keys = ['user_login','username','نام کاربری','نام_کاربری','email','user_email'];
    foreach ($keys as $k){
      foreach ($fields as $fk=>$fv){
        if (strcasecmp($fk,$k)===0){
          foreach (darij_flatten_field_values($fv) as $v){
            $u = null;
            if (is_email($v)) $u = get_user_by('email', $v);
            if (!$u)          $u = get_user_by('login', $v);
            if ($u instanceof WP_User) return $u;
          }
        }
      }
    }
    return null;
  }
}

/* ─────────────────────────── Render Iframe ─────────────────────────── */
function dorp_render_iframe(){
  // احراز هویت و نقش
  if (!is_user_logged_in()){
    header('Content-Type:text/html; charset=utf-8');
    echo '<div style="direction:rtl;text-align:right;font-family:tahoma">برای مشاهدهٔ گزارش باید وارد شوید.</div>';
    exit;
  }
  header("Content-Type: text/html; charset=utf-8");
  header("X-Frame-Options: SAMEORIGIN");

  $uid   = get_current_user_id();
  $user  = get_userdata($uid);
  $roles = (array)($user->roles ?? []);
  $allowed_roles = ['administrator','shop_manager','customer'];
  if (!array_intersect($allowed_roles, $roles)) {
    echo '<div style="direction:rtl;text-align:right;color:#b91c1c;font-family:tahoma">دسترسی شما برای مشاهدهٔ گزارش کافی نیست.</div>';
    exit;
  }

  $is_manager = user_can($uid,'manage_woocommerce') || in_array('administrator',$roles,true) || in_array('shop_manager',$roles,true);
  $only_uid   = $is_manager ? null : $uid;

  $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : -1;

  /* داده‌ها */
  $cu_first = get_user_meta($uid,'first_name',true);
  $cu_last  = get_user_meta($uid,'last_name',true);
  $cu_dn    = trim(($cu_first?:'').' '.($cu_last?:''));

  $subs_buy  = darij_get_form_submissions('Cart Snapshot Form', $limit, $only_uid);
  $subs_sell = darij_get_form_submissions('مشخصات کالا', $limit, null);

  $records = [];

  /* خرید */
  foreach ($subs_buy as $s) {
    $f = $s['fields']; $sid=(int)$s['sid']; $created_ts=(int)$s['created_ts'];

    $oid_raw = isset($f['woo_order_id']) ? reset(darij_flatten_field_values($f['woo_order_id'])) : '';
    $oid     = ctype_digit(drj_to_latin((string)$oid_raw)) ? (int)drj_to_latin((string)$oid_raw) : 0;
    $order   = ($oid>0 && function_exists('wc_get_order')) ? wc_get_order($oid) : null;

    $order_no      = $order ? $order->get_order_number() : ($oid ?: '');
    $order_display = ($order_no !== '' ? (string)$order_no : ($oid ? (string)$oid : ('SID-'.$sid)));

    $uid_field_raw = isset($f['field_86eb58a']) ? reset(darij_flatten_field_values($f['field_86eb58a'])) : '';
    $uid_field = (int)drj_to_latin($uid_field_raw);

    $full_name='—'; $phone='—';
    if ($uid_field>0) { [$full_name,$phone] = darij_user_name_phone($uid_field); }
    if ($order) {
      if ($full_name==='—') $full_name = trim(($order->get_billing_first_name()?:'').' '.($order->get_billing_last_name()?:'')) ?: '—';
      if ($phone==='—')     $phone     = darij_norm_mobile($order->get_billing_phone()) ?: '—';
    }
    if (!$is_manager && $uid_field === $uid && $cu_dn !== '') $full_name = $cu_dn;

    $order_ts = 0;
    if ($order) { $dc = $order->get_date_created(); if ($dc instanceof WC_DateTime) $order_ts = $dc->getTimestamp(); }
    if (!$order_ts) $order_ts = $created_ts;

    $order_date_g  = $order_ts ? darij_date_gregorian($order_ts,'Y/m/d H:i') : '—';
    $status_label  = $order ? darij_status_fa($order->get_status()) : '—';

    $items_arr = [];
    if ($order) {
      foreach ($order->get_items() as $item_id=>$it) {
        $qty      = (int)$it->get_quantity();
        $subtotal = (float)$it->get_subtotal();
        $unit     = $qty>0 ? ($subtotal/$qty) : 0;
        $serials = wc_get_order_item_meta($item_id, '_darij_serials', true);
        if(!is_array($serials)) $serials=[];
        $serials = array_values(array_unique(array_map('trim',$serials)));
        $items_arr[] = [
          'name'            => (string)$it->get_name(),
          'qty'             => $qty,
          'unit_price_txt'  => darij_plain_price($unit),
          'line_total_txt'  => darij_plain_price((float)$it->get_total()),
          'serials'         => $serials,
        ];
      }
    }

    $settle     = implode(' ',darij_flatten_field_values($f['Settlement_type'] ?? ''));
    $pay_id     = implode(' ',darij_flatten_field_values($f['Payment_ID'] ?? ''));
    $deposit    = implode(' ',darij_flatten_field_values($f['field_1c97dcd'] ?? ''));
    $form_date  = implode(' ',darij_flatten_field_values($f['field_fe5aa15'] ?? ''));
    $branch     = implode(' ',darij_flatten_field_values($f['StoreAddress'] ?? ''));
    $receipts   = darij_image_urls_from_value($f['Receipt_image'] ?? '');
    $order_total_txt = $order ? darij_plain_price($order->get_total()) : '—';

    $search = strtolower(trim(preg_replace('/\s+/u',' ',
      $full_name.' '.$phone.' '.$order_display.' '.$status_label.' '.$order_date_g.' '.$settle.' '.$pay_id.' '.$deposit.' '.$branch.' '.
      implode(' ', array_map(function($x){ return $x['name'].' '.$x['qty'].' '.implode(' ',$x['serials']); }, $items_arr))
    )));

    $records[] = [
      'type'=>'purchase','sid'=>$sid,'created_ts'=>$created_ts,'order_id'=>$oid,
      'order_no'=>(string)$order_no,'order_display'=>(string)$order_display,
      'order_ts'=>$order_ts,'order_date'=>$order_date_g,
      'customer'=>$full_name,'phone'=>$phone,'status'=>$status_label,
      'items'=>$items_arr,'order_total'=>$order_total_txt,'settlement'=>$settle,'payment_id'=>$pay_id,
      'deposit_code'=>$deposit,'form_date'=>$form_date,'branch'=>$branch,'receipts'=>array_values($receipts),
      'search'=>$search,
    ];
  }

  /* فروش */
  foreach ($subs_sell as $s) {
    $f = $s['fields']; $sid=(int)$s['sid']; $created_ts=(int)$s['created_ts'];

    $cust_candidates = [];
    foreach (['field_37797dc','user_name','username','user_login','display_name','field_a919eed','نام کاربری','نام_کاربری'] as $k){
      if (isset($f[$k])) $cust_candidates = array_merge($cust_candidates, darij_flatten_field_values($f[$k]));
    }
    $cust_raw = ''; foreach ($cust_candidates as $c){ $c=trim($c); if($c!==''){ $cust_raw=$c; break; } }
    if ($cust_raw==='') {
      foreach ($f as $fv){ foreach (darij_flatten_field_values($fv) as $c){ $c=trim($c); if($c!==''){ $cust_raw=$c; break 2; } } }
    }
    $full_name = ($cust_raw!=='') ? $cust_raw : '—';

    $phone = '—'; $u = darij_find_user_from_hint($cust_raw, $f);
    if ($u instanceof WP_User) {
      $first = get_user_meta($u->ID,'first_name',true);
      $last  = get_user_meta($u->ID,'last_name',true);
      $dn    = trim(($first?:'').' '.($last?:''));
      if ($dn!=='') $full_name = $dn;
      $phone_meta_key = apply_filters('wp_sms_user_mobile_field', '');
      $cands = array_filter([$phone_meta_key, 'mobile_number','billing_phone','digits_phone','wpsms_mobile','user_mobile','mobile','phone']);
      foreach($cands as $mk){
        $val = get_user_meta($u->ID,$mk,true);
        $m = darij_norm_mobile($val);
        if ($m){ $phone=$m; break; }
      }
    }
    if ($phone==='—') {
      $guess = darij_guess_phone_from_fields($f);
      if ($guess!=='') $phone=$guess;
    }

    if (!$is_manager) {
      $belongs = false;
      if (darij_submission_belongs_to_user($f, $uid)) $belongs = true;
      if (!$belongs && $u instanceof WP_User && (int)$u->ID === (int)$uid) $belongs = true;

      $cu_first = get_user_meta($uid,'first_name',true);
      $cu_last  = get_user_meta($uid,'last_name',true);
      $cu_dn    = trim(($cu_first?:'').' '.($cu_last?:''));
      if (!$belongs && $full_name !== '' && $cu_dn !== '') {
        $n1 = mb_strtolower(trim(preg_replace('/\s+/u',' ',$full_name)));
        $n2 = mb_strtolower(trim(preg_replace('/\s+/u',' ',$cu_dn)));
        if ($n1 === $n2) $belongs = true;
      }
      if (!$belongs) continue;
    }

    $status_label = darij_status_fa(implode(' ',darij_flatten_field_values($f['field_3637eb2'] ?? '')));
    $qty_raw      = implode(' ',darij_flatten_field_values($f['email'] ?? ''));
    $img_urls     = darij_image_urls_from_value($f['field_cd9c4d0'] ?? '');
    $visit_time   = implode(' ',darij_flatten_field_values($f['field_33bf239'] ?? ''));
    $branch       = implode(' ',darij_flatten_field_values($f['StoreAddress'] ?? ''));
    $product_title= implode(' ',darij_flatten_field_values($f['product_title'] ?? ($f['product_titleproduct_title'] ?? '')));
    $price_txt    = darij_plain_price(implode(' ',darij_flatten_field_values($f['product_price'] ?? '')));

    $sell_oid_raw = implode(' ',darij_flatten_field_values($f['woo_order_id'] ?? ''));
    $sell_oid     = ctype_digit(drj_to_latin($sell_oid_raw)) ? (int)drj_to_latin($sell_oid_raw) : 0;
    $sell_order_no = '';
    if ($sell_oid > 0 && function_exists('wc_get_order')) {
      $so = wc_get_order($sell_oid);
      if ($so) $sell_order_no = $so->get_order_number();
    }
    $sell_order_display = ($sell_order_no !== '' ? (string)$sell_order_no : ($sell_oid ? (string)$sell_oid : ('SID-'.$sid)));

    $search = strtolower(trim(preg_replace('/\s+/u',' ',
      'sale '.$full_name.' '.$phone.' '.$sell_order_display.' '.$product_title.' '.$price_txt.' '.$branch.' '.$qty_raw.' '.$status_label.' '.$visit_time
    )));

    $records[] = [
      'type'=>'sale','sid'=>$sid,'created_ts'=>$created_ts,
      'order_no'=>(string)$sell_order_no,'order_display'=>(string)$sell_order_display,
      'customer'=>$full_name,'phone'=>$phone,'status'=>$status_label,'qty'=>$qty_raw,
      'product_title'=>$product_title,'product_price_txt'=>$price_txt,'visit_time'=>$visit_time,
      'branch'=>$branch,'images'=>array_values($img_urls),'search'=>$search,
    ];
  }

  usort($records, function($a,$b){ return $b['sid'] <=> $a['sid']; });

  $json = [
    'page_size'   => 20,
    'generated'   => current_time('mysql'),
    'generated_ts'=> time(),
    'records'     => $records
  ];

  $assets = DORP_URL.'assets/';
  ?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>گزارش سفارش‌ها (ایزوله)</title>

<link rel="stylesheet" href="<?php echo esc_url($assets.'report.css'); ?>?v=<?php echo DORP_VER; ?>">

<!-- Persian Date + Datepicker فقط داخل iframe -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/persian-datepicker@1.2.0/dist/css/persian-datepicker.min.css">
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/persian-date@1.1.0/dist/persian-date.js"></script>
<script src="https://cdn.jsdelivr.net/npm/persian-datepicker@1.2.0/dist/js/persian-datepicker.js"></script>

<!-- کتابخانه‌های خروجی PDF/Excel و جلالی -->
<script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jalaali-js@1.2.3/dist/jalaali.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>

<script>
  // دادهٔ اولیه برای اسکریپت فرانت
  window.DORP_BOOT = {
    json: <?php echo wp_json_encode($json, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>
  };
</script>
<script src="<?php echo esc_url($assets.'report.js'); ?>?v=<?php echo DORP_VER; ?>"></script>
</head>
<body>
  <div id="dorp-app" class="orders-report" dir="rtl">
    <div class="dorp-toolbar">
      <input type="text" id="dorp-q" class="dorp-search" placeholder="جستجو (نام، موبایل، شماره سفارش/ID، کالا، سریال، وضعیت...)">
      <div class="dorp-tabs" role="tablist" aria-label="فیلتر فرم">
        <button class="dorp-tab is-active" id="dorp-tab-all"  role="tab" aria-selected="true">همه فرم‌ها</button>
        <button class="dorp-tab"         id="dorp-tab-buy"  role="tab" aria-selected="false">خرید</button>
        <button class="dorp-tab"         id="dorp-tab-sell" role="tab" aria-selected="false">فروش</button>
      </div>

      <div class="dorp-export">
        <label>از
          <input type="text" id="dorp-from-fa" class="dorp-date dorp-date-fa" placeholder="مثلاً 1403/01/01">
        </label>
        <label>تا
          <input type="text" id="dorp-to-fa" class="dorp-date dorp-date-fa" placeholder="مثلاً 1403/01/31">
        </label>
        <button type="button" id="dorp-export-pdf"  class="dorp-btn"         title="ذخیره نتیجهٔ فیلتر شده به PDF">ذخیره PDF</button>
        <button type="button" id="dorp-export-xlsx" class="dorp-btn dorp-xls" title="خروجی اکسل از نتیجهٔ فیلتر">خروجی Excel</button>
      </div>
    </div>

    <div id="dorp-list"></div>
  </div>
</body>
</html>
<?php
  exit;
}
