<?php
/**
 * mrsa-home-senpai-band
 * トップページ(/)のファーストビュー直下(無料相談ボタンの下)に、マレ留トークの帯を置く（2026-11-30 追加・分析チーム週次案）
 *
 * - トップはランディング最多(週58回)なのに /→/talk は週1回、/→/senpai は週6回。
 * - 先輩カード3枚(写真・名前・大学・話せるトピック2つ)→ 各 /senpai/○○/、ボタン「先輩に話を聞く」→ /talk/。
 * - 先輩は「話せるトピック」が多い順に3人（/talk/ の先輩カード id 43 と同じ並び）。
 * - 計測: GA4 に home_senpai_click(senpai_slug, cta_location=card/button)。
 *
 * MRSA_HOME_SENPAI_LIVE が false の間は、ログイン中の編集者か ?home_senpai=1 のときだけ反映。
 */
if (!defined('MRSA_HOME_SENPAI_LIVE')) {
    define('MRSA_HOME_SENPAI_LIVE', false);
}

add_action('wp_footer', function () {
    if (is_admin() || !is_front_page()) {
        return;
    }
    if (!MRSA_HOME_SENPAI_LIVE && !current_user_can('edit_pages') && empty($_GET['home_senpai'])) {
        return;
    }
    $cards = array();
    foreach (get_posts(array('post_type' => 'senpai', 'post_status' => 'publish', 'numberposts' => 50)) as $s) {
        $topics = wp_get_post_terms($s->ID, 's-ryugaku-topic', array('fields' => 'names'));
        if (is_wp_error($topics) || !$topics || !has_post_thumbnail($s->ID)) {
            continue;
        }
        $topics = array_map(function ($t) { return preg_replace('/[（(].*$/u', '', $t); }, $topics);
        $cards[] = array('s' => $s, 'topics' => array_slice($topics, 0, 2), 'n' => count($topics));
    }
    if (!$cards) {
        return;
    }
    usort($cards, function ($a, $b) { return $b['n'] <=> $a['n']; });
    $total = count($cards);
    $cards = array_slice($cards, 0, 3);
    ob_start();
    ?>
<section class="mrsa-hband" aria-label="マレ留トーク 先輩に話を聞く">
  <div class="mrsa-hband__in">
    <div class="mrsa-hband__head">
      <span class="mrsa-hband__label">マレ留トーク</span>
      <p class="mrsa-hband__ttl">実際に留学した<span>先輩</span>に、直接聞いてみよう</p>
      <p class="mrsa-hband__sub">現役生・卒業生<?php echo (int) $total; ?>人とオンラインで1対1。30分 ¥3,000〜</p>
    </div>
    <div class="mrsa-hband__cards">
      <?php foreach ($cards as $c) : $s = $c['s']; ?>
      <a class="mrsa-hband__card" href="<?php echo esc_url(get_permalink($s)); ?>" data-senpai="<?php echo esc_attr($s->post_name); ?>" data-loc="card">
        <img src="<?php echo esc_url(get_the_post_thumbnail_url($s, 'medium')); ?>" alt="" loading="lazy">
        <span class="mrsa-hband__meta">
          <span class="mrsa-hband__univ"><?php echo esc_html(get_post_meta($s->ID, 's-univ-name', true)); ?></span>
          <span class="mrsa-hband__name"><?php echo esc_html(get_the_title($s)); ?>さん</span>
          <span class="mrsa-hband__tags"><?php foreach ($c['topics'] as $t) : ?><span><?php echo esc_html($t); ?></span><?php endforeach; ?></span>
        </span>
      </a>
      <?php endforeach; ?>
    </div>
    <a class="mrsa-hband__btn" href="/talk/" data-loc="button">先輩に話を聞く</a>
  </div>
</section>
    <?php
    $html = ob_get_clean();
    ?>
<template id="mrsa-hband-tpl"><?php echo $html; ?></template>
<style id="mrsa-hband-css">
.mrsa-hband{background:#fff4f8;padding:28px 16px}
.mrsa-hband__in{max-width:1040px;margin:0 auto;text-align:center}
.mrsa-hband__label{display:inline-block;padding:3px 12px;border-radius:999px;background:#e4407b;color:#fff;font-size:12px;font-weight:700}
.mrsa-hband__ttl{margin:8px 0 2px;font-size:22px;font-weight:700;color:#333;line-height:1.5}
.mrsa-hband__ttl span{color:#e4407b}
.mrsa-hband__sub{margin:0 0 16px;font-size:13px;color:#666}
.mrsa-hband__cards{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;text-align:left}
.mrsa-hband__card{display:flex;gap:12px;align-items:center;padding:14px;background:#fff;border-radius:12px;
  box-shadow:0 1px 4px rgba(0,0,0,.08);text-decoration:none!important;color:#333!important}
.mrsa-hband__card img{width:64px;height:64px;border-radius:50%;object-fit:cover;flex:none;margin:0!important}
.mrsa-hband__meta{display:flex;flex-direction:column;gap:2px;min-width:0}
.mrsa-hband__univ{font-size:11px;color:#888}
.mrsa-hband__name{font-size:15px;font-weight:700}
.mrsa-hband__tags{display:flex;flex-wrap:wrap;gap:4px;margin-top:2px}
.mrsa-hband__tags span{font-size:10px;line-height:1.3;padding:3px 6px;border-radius:999px;background:#ffe3ee;color:#c62c66}
.mrsa-hband__btn{display:inline-block;margin-top:18px;min-width:280px;padding:14px 28px;border-radius:999px;background:#e4407b;
  color:#fff!important;font-size:16px;font-weight:700;text-decoration:none!important;box-shadow:0 3px 0 #b8285c}
@media (max-width:768px){
  .mrsa-hband{padding:22px 0}
  .mrsa-hband__head{padding:0 16px}
  .mrsa-hband__ttl{font-size:18px}
  .mrsa-hband__cards{display:flex;overflow-x:auto;gap:10px;padding:4px 16px 8px;scroll-snap-type:x mandatory}
  .mrsa-hband__card{flex:0 0 78%;scroll-snap-align:start}
  .mrsa-hband__btn{min-width:0;width:calc(100% - 32px);box-sizing:border-box}
}
</style>
<script>
(function () {
  var tpl = document.getElementById('mrsa-hband-tpl');
  if (!tpl) { return; }
  var page = document.querySelector('[data-elementor-type="wp-page"]') || document.body;
  // 無料相談ボタン(個別カウンセリング・LINE)の帯の直後。見つからなければページ本体の先頭ブロックの後。
  var anchor = null;
  [].slice.call(page.querySelectorAll('.e-con')).some(function (el) {
    var t = el.textContent;
    if (t.indexOf('個別カウンセリング') !== -1 && t.indexOf('LINEで相談') !== -1 &&
        el.getBoundingClientRect().height < 320 && el.parentElement.children.length > 3) {
      anchor = el; return true;
    }
    return false;
  });
  var box = tpl.content.firstElementChild.cloneNode(true);
  if (anchor) {
    anchor.parentNode.insertBefore(box, anchor.nextSibling);
  } else {
    page.insertBefore(box, page.children[1] || null);
  }
  box.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[data-loc]') : null;
    if (!a || typeof window.gtag !== 'function') { return; }
    window.gtag('event', 'home_senpai_click', {
      senpai_slug: a.getAttribute('data-senpai') || 'talk',
      cta_location: a.getAttribute('data-loc'),
      transport_type: 'beacon'
    });
  }, true);
})();
</script>
    <?php
}, 100);
