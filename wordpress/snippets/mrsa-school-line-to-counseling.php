<?php
/**
 * mrsa-school-line-to-counseling
 * 学校詳細ページ [tp_univ_page] の本文LINEボタン(tp-btn--line)を「無料留学カウンセリング」ボタンに合わせる（2026-11-30 追加・オーナー指示）
 *
 * - これまでの行き先 line.me/R/ti/p/@uyo4335j は現在使っていないLINE。サイト全体を調べた結果、このリンクが残っているのは
 *   学校詳細ページ9校 × 7個(タブ1・本文6)のこのボタンだけ（2026-11-30 調査、投稿・固定ページ・先輩ページ121件）。
 * - 行き先をヘッダーの「無料留学カウンセリング」と同じ https://x.gd/vlkUQ (@619nztzb のLINE LP)に変え、
 *   文字を「【無料】留学カウンセリング」、色をカウンセリングと同じオレンジにする。
 * - 計測: サイト共通JSが x.gd/vlkUQ へのリンクで文字に「カウンセリング」を含むものを counseling_click で送る（主CV）。
 *   mrsa-line-label-unify(id 40)が入れた見えない目印(｜特徴/学費/カウンセラー/タブ)はそのまま残すので、
 *   cta_label が「【無料】留学カウンセリング｜学費」のようになり設置場所が分かる。cta_location は body、school_slug も付く。
 * - id 40 の出力の後(優先度25)で書き換える。id 40・本体(id 26)には触らない。
 *
 * 2026-11-30 公開済み(true)。MRSA_SCHOOL_L2C_LIVE を false にすると、ログイン中の編集者か ?l2c=1 のときだけ反映。
 */
if (!defined('MRSA_SCHOOL_L2C_LIVE')) {
    define('MRSA_SCHOOL_L2C_LIVE', true);
}

add_filter('do_shortcode_tag', function ($out, $tag) {
    if ($tag !== 'tp_univ_page' || !is_string($out) || $out === '' || is_admin()) {
        return $out;
    }
    if (!MRSA_SCHOOL_L2C_LIVE && !current_user_can('edit_pages') && empty($_GET['l2c'])) {
        return $out;
    }
    $url   = 'https://x.gd/vlkUQ';
    $label = '【無料】留学カウンセリング';

    $out = preg_replace_callback(
        '#<a\b([^>]*\bclass="[^"]*\btp-btn--line\b[^"]*"[^>]*)>(.*?)</a>#su',
        function ($m) use ($url, $label) {
            $attrs = $m[1];
            $inner = $m[2];
            $attrs = preg_replace('#\bhref="[^"]*"#', 'href="' . esc_url($url) . '"', $attrs);
            $attrs = preg_replace('#\btp-btn--line\b#', 'tp-btn--line mrsa-l2c', $attrs, 1);
            // 見えない目印(id 40)があれば残す。無ければ元の文字から作る
            if (preg_match('#<span class="mrsa-line-mark" hidden>.*?</span>#su', $inner, $mk)) {
                $mark = $mk[0];
            } else {
                $mark = '<span class="mrsa-line-mark" hidden>｜' . esc_html(mb_substr(trim(wp_strip_all_tags($inner)), 0, 10)) . '</span>';
            }
            return '<a' . $attrs . '>' . esc_html($label) . $mark . '</a>';
        },
        $out
    );

    $css = '<style id="mrsa-l2c-css">'
        . 'a.tp-btn--line.mrsa-l2c{background:#ff8800!important;border-color:#ff8800!important;color:#fff!important}'
        . 'a.tp-btn--line.mrsa-l2c:hover{background:#e67a00!important}'
        . 'a.tp-btn--line.mrsa-l2c[data-mrsa-lead]::before{color:#e67a00!important;border-color:#ff8800!important}'
        . '</style>';
    return $css . $out;
}, 25, 2);
