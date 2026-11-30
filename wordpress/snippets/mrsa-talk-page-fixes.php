<?php
/**
 * mrsa-talk-page-fixes
 * /talk/（マレ留トーク）ページの不備をまとめて直す（2026-11-30 追加・マレ留トーク改善スレッドの修正案 01・オーナー回答反映）
 *
 * 1. 口コミ(User's Voice)のダミーカード「タイトルタイトル…／テキストテキスト…」を非表示。山形さんの1件だけ残す。
 * 2. 「ご利用の流れ」の直前に料金セクション(id="price")を追加。30分 ¥3,000／60分 ¥6,000（税込・全先輩共通）。
 *    既存の「先輩に相談する」「LINEを登録する」ボタン(#price 行き)がここに着地する。
 * 3. 「ご利用の流れ」を実際の流れ(LINEで完結)の4ステップに書き換え。
 *    STEP1 気になる先輩を選ぶ / STEP2 LINEで友だち追加 / STEP3 希望の日時と聞きたいことを入力 / STEP4 お支払い→予約完了・当日はZoom
 * 4. FAQ「留学手続きの相談もできますか？」の「（マレ留のURL）」を文中から消し、回答の下に
 *    「【無料】留学カウンセリング」ボタン(オレンジ・フローティングと同じ https://x.gd/vlkUQ)を置く（オーナー指示）。
 *    ボタン文字に「カウンセリング」を含むので、サイト共通JSが counseling_click(cta_location=body) で計測する。
 *
 * - 先輩ごとの予約ボタン・先輩ページには触らない（オーナー回答: 先輩により異なるので統一しない）。
 * - 新しいイベントは作らない。既存の talk_apply_click / talk_senpai_card_click / counseling_click で見る。
 * - Elementor のページ本体は編集せず、wp_footer の CSS/JS で表示だけ変える。スニペットを無効化すれば元に戻る。
 *
 * 2026-11-30 公開済み(true)。MRSA_TALK_FIX_LIVE を false にすると、ログイン中の編集者か ?talk_fix=1 のときだけ反映。
 */
if (!defined('MRSA_TALK_FIX_LIVE')) {
    define('MRSA_TALK_FIX_LIVE', true);
}

add_action('wp_footer', function () {
    if (is_admin() || !is_page('talk')) {
        return;
    }
    if (!MRSA_TALK_FIX_LIVE && !current_user_can('edit_pages') && empty($_GET['talk_fix'])) {
        return;
    }
    ?>
<template id="mrsa-tprice-tpl">
<section class="mrsa-tprice" id="price" aria-label="料金">
  <p class="mrsa-tprice__en">Price</p>
  <h2 class="mrsa-tprice__ttl">料金</h2>
  <div class="mrsa-tprice__plans">
    <div class="mrsa-tprice__plan"><span class="mrsa-tprice__min">30<small>分</small></span><span class="mrsa-tprice__yen">¥3,000<small>（税込）</small></span></div>
    <div class="mrsa-tprice__plan"><span class="mrsa-tprice__min">60<small>分</small></span><span class="mrsa-tprice__yen">¥6,000<small>（税込）</small></span></div>
  </div>
  <ul class="mrsa-tprice__notes">
    <li>どの先輩でも同じ料金です。</li>
    <li>24時間前までのキャンセルは全額返金。</li>
  </ul>
  <a class="mrsa-tprice__btn" href="#senpai">話を聞きたい先輩を選ぶ</a>
</section>
</template>
<style id="mrsa-talk-fix-css">
/* 1. 口コミのダミーカード */
.elementor-element-228d1bd{display:none!important}
/* 2. 料金 */
.mrsa-tprice{margin:0 16px 8px;padding:28px 18px 24px;border-radius:16px;background:#f2fafb;text-align:center;scroll-margin-top:70px}
.mrsa-tprice__en{margin:0;font-size:12px;font-weight:700;letter-spacing:.15em;color:#2bb7c8}
.mrsa-tprice__ttl{margin:2px 0 16px;font-size:24px;font-weight:700;color:#325151}
.mrsa-tprice__plans{display:flex;gap:10px;justify-content:center}
.mrsa-tprice__plan{flex:1 1 0;max-width:200px;display:flex;flex-direction:column;align-items:center;gap:2px;padding:14px 8px;border-radius:12px;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.06)}
.mrsa-tprice__min{font-size:26px;font-weight:700;color:#2bb7c8;line-height:1.2}
.mrsa-tprice__min small{font-size:14px;margin-left:2px}
.mrsa-tprice__yen{font-size:20px;font-weight:700;color:#325151}
.mrsa-tprice__yen small{display:block;font-size:11px;font-weight:400;color:#777}
.mrsa-tprice__notes{list-style:none;margin:14px 0 16px;padding:0;font-size:13px;line-height:1.8;color:#325151}
.mrsa-tprice__btn{display:inline-block;padding:12px 28px;border-radius:999px;background:#e4407b;color:#fff!important;font-size:14px;font-weight:700;text-decoration:none!important}
/* 3. ご利用の流れ: 新しいステップ2は画像なし */
.mrsa-tflow-noimg .elementor-element-610b43e{display:none!important}
</style>
<script>
(function () {
  if (document.documentElement.getAttribute('data-mrsa-talk-fix')) { return; }
  document.documentElement.setAttribute('data-mrsa-talk-fix', '1');

  // 2. 料金セクションを「ご利用の流れ」の直前へ
  var flow = document.querySelector('.elementor-element-23f0adc');
  var tpl = document.getElementById('mrsa-tprice-tpl');
  if (flow && tpl && !document.getElementById('price')) {
    flow.parentNode.insertBefore(tpl.content.firstElementChild.cloneNode(true), flow);
  }

  // 3. ご利用の流れ → LINEで完結する4ステップ
  function setStep(card, num, title, desc, btn) {
    var h = card.querySelector('h3, h2');
    if (h) { h.textContent = title; }
    var te = card.querySelector('[data-widget_type^="text-editor"]');
    if (te) { (te.querySelector('.elementor-widget-container') || te).innerHTML = desc; }
    [].slice.call(card.querySelectorAll('p')).forEach(function (p) {
      if (/STEP\s*\d+/.test(p.textContent)) { p.textContent = 'STEP ' + num; }
    });
    var a = card.querySelector('a');
    if (a) {
      if (btn) { (a.querySelector('p') || a).textContent = btn.text; a.setAttribute('href', btn.href); } else { a.parentNode.removeChild(a); }
    }
  }
  var s1 = document.querySelector('.elementor-element-3dfc549');
  var s2 = document.querySelector('.elementor-element-6a83935');
  var s3 = document.querySelector('.elementor-element-b7fc220');
  if (s1 && s2 && s3) {
    var sLine = s2.cloneNode(true);
    [].slice.call(sLine.querySelectorAll('[id]')).forEach(function (e) { e.removeAttribute('id'); });
    sLine.classList.add('mrsa-tflow-noimg');
    s2.parentNode.insertBefore(sLine, s2);
    setStep(s1, '001', '気になる先輩を選ぶ', 'あなたが話を聞いてみたい、<br>あなたに合う先輩を選択します。', { text: '先輩を選ぶ', href: '#senpai' });
    setStep(sLine, '002', 'LINEで友だち追加', '先輩のプロフィールにある予約ボタンから、<br>LINEで友だち追加します（30秒）。', { text: '料金を見る', href: '#price' });
    setStep(s2, '003', '希望の日時と聞きたいことを入力', 'LINEで、希望の日時と<br>先輩に聞きたいことを送ります。', null);
    setStep(s3, '004', 'お支払い→予約完了', 'LINEでお支払いが済んだら予約完了。<br>当日はZoomで先輩に相談できます。', null);
  }

  // 4. FAQ「（マレ留のURL）」を文中から消し、回答の下に無料留学カウンセリングのボタンを置く（リンク先はフローティングと同じ）
  var faq = document.querySelector('.elementor-element-532af2e');
  if (faq) {
    var w = document.createTreeWalker(faq, NodeFilter.SHOW_TEXT), n, hits = [];
    while ((n = w.nextNode())) { if (n.nodeValue.indexOf('（マレ留のURL）') !== -1) { hits.push(n); } }
    hits.forEach(function (node) {
      var box = node.parentElement;
      node.nodeValue = node.nodeValue.replace('留学エージェント（マレ留のURL）', '留学エージェントを').replace('（マレ留のURL）', '');
      if (box && !box.querySelector('.mrsa-tfaq-btn')) {
        var p = document.createElement('p');
        p.className = 'mrsa-tfaq-wrap';
        var a = document.createElement('a');
        a.href = 'https://x.gd/vlkUQ';
        a.target = '_blank';
        a.rel = 'noopener';
        a.className = 'mrsa-tfaq-btn';
        a.textContent = '【無料】留学カウンセリング';
        p.appendChild(a);
        box.appendChild(p);
      }
    });
  }
})();
</script>
<style>.mrsa-tfaq-wrap{margin:12px 0 0}.mrsa-tfaq-btn{display:inline-block;padding:11px 24px;border-radius:999px;background:#ff8800;color:#fff!important;font-size:14px;font-weight:700;text-decoration:none!important}.mrsa-tfaq-btn:hover{background:#e67a00}</style>
    <?php
}, 100);
