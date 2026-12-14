<?php
/**
 * mrsa-school-related-posts
 * 学校詳細ページ [tp_univ_page] に「この大学の関連記事」を出す（2026-12-14 追加）
 *
 * - 大学ページ /school/○○-info/ のスラッグから大学カテゴリー（taylors, inti …）を引き、
 *   そのカテゴリーのブログ記事を新しい順に最大 MRSA_SCHOOL_POSTS_MAX 件カードで並べる。
 * - 「先輩の体験談」(カテゴリー experiences) は既存の #experiences 枠で出ているので除く（重複させない）。
 * - 場所は #experiences の直後（無い大学は #flow の直前）。該当記事が0件の大学では何も出さない。
 * - 見た目は既存の体験談カード(.tp-exp)と同じ。クリックは GA4 に univ_post_click(post_slug, page_path) で送る。
 * - 本体スニペット [tp_univ_page] は触らず do_shortcode_tag フィルターで差し込む。無効化すれば元に戻る。
 *
 * 2026-12-14 公開済み(true)。MRSA_SCHOOL_POSTS_LIVE が false の間は、ログイン中の編集者か ?univ_posts=1 のときだけ表示。
 */
if (!defined('MRSA_SCHOOL_POSTS_LIVE')) {
    define('MRSA_SCHOOL_POSTS_LIVE', true);
}
if (!defined('MRSA_SCHOOL_POSTS_MAX')) {
    define('MRSA_SCHOOL_POSTS_MAX', 4);
}

function mrsa_school_posts_category() {
    $page = get_queried_object();
    if (!($page instanceof WP_Post) || $page->post_type !== 'page') {
        return null;
    }
    $slug = preg_replace('/-info$/', '', $page->post_name);
    $cat = get_category_by_slug($slug);
    return ($cat && !is_wp_error($cat)) ? $cat : null;
}

function mrsa_school_posts_html($cat) {
    $exclude = get_category_by_slug('experiences');
    $posts = get_posts(array(
        'post_type'        => 'post',
        'post_status'      => 'publish',
        'numberposts'      => MRSA_SCHOOL_POSTS_MAX,
        'cat'              => $cat->term_id,
        'category__not_in' => $exclude ? array($exclude->term_id) : array(),
        'no_found_rows'    => true,
    ));
    if (!$posts) {
        return '';
    }
    $chev = content_url('uploads/tp-univ/img/chevron-right.svg');
    $html = '<section class="tp-sec mrsa-uposts" id="univ-posts"><div class="tp-inner">'
        . '<h2 class="tp-h2">' . esc_html($cat->name) . 'の関連記事</h2><div class="tp-explist">';
    foreach ($posts as $p) {
        $thumb = get_the_post_thumbnail_url($p, 'medium');
        $text = wp_strip_all_tags(has_excerpt($p) ? $p->post_excerpt : strip_shortcodes($p->post_content));
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text) > 70) {
            $text = mb_substr($text, 0, 69) . '…';
        }
        $html .= '<a class="tp-exp" href="' . esc_url(get_permalink($p)) . '" data-univ-post="' . esc_attr($p->post_name) . '">'
            . '<i class="tp-exp__th"' . ($thumb ? ' style="background:url(' . esc_url($thumb) . ') center/cover"' : '') . '></i>'
            . '<div><p class="tp-exp__t">' . esc_html(get_the_title($p)) . '</p>'
            . '<p class="tp-exp__x">' . esc_html($text) . '</p></div>'
            . '<img loading="lazy" src="' . esc_url($chev) . '" alt="" width="20" height="20"></a>';
    }
    $html .= '</div></div></section>';
    return $html;
}

add_filter('do_shortcode_tag', function ($out, $tag) {
    if ($tag !== 'tp_univ_page' || !is_string($out) || $out === '' || is_admin()) {
        return $out;
    }
    if (!MRSA_SCHOOL_POSTS_LIVE && !current_user_can('edit_pages') && empty($_GET['univ_posts'])) {
        return $out;
    }
    if (strpos($out, 'id="univ-posts"') !== false) {
        return $out;
    }
    $cat = mrsa_school_posts_category();
    if (!$cat) {
        return $out;
    }
    $block = mrsa_school_posts_html($cat);
    if ($block === '') {
        return $out;
    }

    $done = 0;
    $new = preg_replace_callback(
        '#<section[^>]*id="experiences".*?</section>#s',
        function ($m) use ($block) { return $m[0] . $block; },
        $out, 1, $done
    );
    if (!$done) {
        $new = preg_replace('#<section[^>]*id="flow"#', $block . '$0', $out, 1, $done);
    }
    if (!$done || !is_string($new)) {
        return $out;
    }

    $js = '<script>document.addEventListener("click",function(e){var a=e.target&&e.target.closest?e.target.closest("a[data-univ-post]"):null;'
        . 'if(!a||typeof window.gtag!=="function")return;window.gtag("event","univ_post_click",{post_slug:a.getAttribute("data-univ-post"),'
        . 'link_url:a.href.split("?")[0],page_path:location.pathname,transport_type:"beacon"});},true);</script>';
    return $new . $js;
}, 30, 2);
