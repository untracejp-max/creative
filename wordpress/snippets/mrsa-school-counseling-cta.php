<?php
/**
 * mrsa-school-counseling-cta
 * 学校詳細ページ [tp_univ_page] の入学条件(#admission)直後に「無料カウンセリング」への導線を置く（2026-11-30 追加・分析チーム週次案・主CV）
 *
 * - 主CVの無料カウンセリングは、11/9週以降、学校詳細ページ発が0件。出願を考える人が読む入学条件の直後にボタンを1つ置く。
 * - リンク先はヘッダーの「無料留学カウンセリング」と同じ (x.gd/vlkUQ)。
 * - 計測: 新しいイベントは作らない。サイト共通JSが x.gd/vlkUQ へのリンクで文字に「カウンセリング」を含むものを
 *   counseling_click(cta_location=body, cta_label=ボタン文字, page_type=school_detail, school_slug)で送る。
 *   ボタン文字「【無料】この大学の出願をカウンセリングで相談」で他の body ボタン(フッターの「カウンセリング予約」等)と区別できる。
 * - ページ内の固定要素ではないので、スマホの下部LINEフローティングとは重ならない。
 * - 本体(id 26)・先輩導線(id 39)・LINE文言(id 40)には触らない。do_shortcode_tag(優先度30)で出力の末尾にJSを足すだけ。
 *
 * MRSA_SCHOOL_COUNSEL_LIVE が false の間は、ログイン中の編集者か ?school_counsel=1 のときだけ反映。
 */
if (!defined('MRSA_SCHOOL_COUNSEL_LIVE')) {
    define('MRSA_SCHOOL_COUNSEL_LIVE', false);
}

add_filter('do_shortcode_tag', function ($out, $tag) {
    if ($tag !== 'tp_univ_page' || !is_string($out) || $out === '' || is_admin()) {
        return $out;
    }
    if (!MRSA_SCHOOL_COUNSEL_LIVE && !current_user_can('edit_pages') && empty($_GET['school_counsel'])) {
        return $out;
    }
    ob_start();
    ?>
<template id="mrsa-scounsel-tpl">
<section class="mrsa-scounsel" aria-label="無料カウンセリングで出願を相談">
  <p class="mrsa-scounsel__lead">入学条件・学費・出願の流れ、<br class="sp">自分の場合はどうなる？</p>
  <a class="mrsa-scounsel__btn" href="https://x.gd/vlkUQ" target="_blank" rel="noopener">【無料】この大学の出願をカウンセリングで相談</a>
  <p class="mrsa-scounsel__note">公認窓口のカウンセラーが、オンラインで個別にご案内します。保護者の方の同席もOKです。</p>
</section>
</template>
<style id="mrsa-scounsel-css">
.mrsa-scounsel{max-width:820px;margin:8px auto 40px;padding:22px 20px;border:2px solid #f39800;border-radius:14px;background:#fff8ee;text-align:center}
.mrsa-scounsel__lead{margin:0 0 12px;font-size:17px;font-weight:700;color:#333;line-height:1.5}
.mrsa-scounsel__lead .sp{display:none}
.mrsa-scounsel__btn{display:inline-block;max-width:100%;box-sizing:border-box;padding:15px 28px;border-radius:999px;background:#f39800;
  color:#fff!important;font-size:16px;font-weight:700;text-decoration:none!important;box-shadow:0 3px 0 #c77a00}
.mrsa-scounsel__note{margin:10px 0 0;font-size:12px;color:#666}
@media (max-width:768px){
  .mrsa-scounsel{margin:8px 16px 32px;padding:18px 14px}
  .mrsa-scounsel__lead{font-size:16px}
  .mrsa-scounsel__lead .sp{display:inline}
  .mrsa-scounsel__btn{display:block;padding:14px 12px;font-size:15px}
}
</style>
<script>
(function () {
  function run() {
    var tpl = document.getElementById('mrsa-scounsel-tpl');
    var adm = document.getElementById('admission');
    if (!tpl || !adm || document.querySelector('.mrsa-scounsel')) { return; }
    adm.parentNode.insertBefore(tpl.content.firstElementChild.cloneNode(true), adm.nextSibling);
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', run); } else { run(); }
})();
</script>
    <?php
    return $out . ob_get_clean();
}, 30, 2);
