<?php
/**
 * mrsa-cta-counseling-label
 * 追従ボタン(.mrsa-cta)のLINEボタンとトップのスライダーのLINEバナーを「無料留学カウンセリング」として扱う（2026-12-10 追加・分析チーム 11/30週の改善案）
 *
 * - 行き先 x.gd/vlkUQ (@619nztzb) はすでにヘッダーの「無料留学カウンセリング」と同じ。行き先は変えない。
 * - 追従ボタン: 文字「【無料】LINEで相談・資料請求」→「【無料】留学カウンセリング｜LINEで予約」。吹き出し(気軽にサクッと相談！)はそのまま。
 * - スライダー: 画像バナー(合否判定・公式LINE)で文字が無いので、見えない文字「無料留学カウンセリング｜合否判定バナー」を足す。見た目は変わらない。
 * - 計測: サイト共通JS(mrsa-line-click-xgd)は x.gd/vlkUQ のリンクの文字に「カウンセリング」があれば counseling_click、
 *   無ければ line_consult_click を送る。この文字変更で、cta_location=floating / slider のクリックが counseling_click になる。新しいイベントは無し。
 * - 資料DLの導線はヘッダー・フッターの /download/ に任せる。
 * - 本体(追従ボタン・スライダー・計測JS)のスニペットには触らない。wp_footer のJSで文字だけ書き換える。
 *
 * MRSA_CTA_COUNSEL_LIVE が false の間は、ログイン中の編集者か ?cta_counsel=1 のときだけ反映。
 */
if (!defined('MRSA_CTA_COUNSEL_LIVE')) {
    define('MRSA_CTA_COUNSEL_LIVE', false);
}

add_action('wp_footer', function () {
    if (is_admin()) {
        return;
    }
    if (!MRSA_CTA_COUNSEL_LIVE && !current_user_can('edit_pages') && empty($_GET['cta_counsel'])) {
        return;
    }
    ?>
<style id="mrsa-cta-counsel-css">.mrsa-cta-counsel-hide{position:absolute!important;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}</style>
<script>
(function () {
  var RE = /x\.gd\/vlkUQ/i;
  function run() {
    [].slice.call(document.querySelectorAll('.mrsa-cta a.mrsa-cta__btn--line')).forEach(function (a) {
      if (!RE.test(a.href)) { return; }
      var t = a.querySelector('.mrsa-cta__btn-text');
      if (t && t.textContent.indexOf('カウンセリング') === -1) { t.textContent = '【無料】留学カウンセリング｜LINEで予約'; }
    });
    [].slice.call(document.querySelectorAll('.mrsa-slider a')).forEach(function (a) {
      if (!RE.test(a.href) || a.textContent.indexOf('カウンセリング') !== -1) { return; }
      var s = document.createElement('span');
      s.className = 'mrsa-cta-counsel-hide';
      s.textContent = '無料留学カウンセリング｜合否判定バナー';
      a.appendChild(s);
    });
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', run); } else { run(); }
})();
</script>
    <?php
}, 100);
