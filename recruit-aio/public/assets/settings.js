// 設定の画面(一覧・追加・編集)。AioSettings.mount(要素, [出す項目]) で描く。
// データは AioApi.settings()、保存のあとの読み直しと全画面への反映は AioApi.loadSettings() が行う。
window.AioSettings = (function () {
  "use strict";
  const esc = (s) => String(s == null ? "" : s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const help = (title, text) => `<button type="button" class="help" data-help="${esc(text)}" aria-label="「${esc(title)}」の説明">?</button>`;
  const URL_FIRST = 30; // 自社URLの一覧に最初に出す件数
  const text = (name, label, max, more) => ({ name, label, max, type: "text", ...more });
  const options = (list) => list.map((v) => [v, v]);
  const areas = (d) => { const L = window.TENANTS.mugen; return options([...new Set([L.area, ...d.stores.map((s) => s.city).filter(Boolean), ...d.regions.flatMap((r) => r.cities)])]); };

  // 項目ごとの列と入力欄。stop:使わない/戻す にできる、remove:消せる
  const SECTIONS = {
    questions: {
      name: "プロンプト", unit: "問", add: "プロンプトを追加", stop: ["計測をやめる", "計測に戻す", "停止中"],
      help: "毎月AIに聞く質問です。足したり直したりしたものは、次の計測から使います。月ごとに入れ替えると推移を比べられなくなるので、入れ替えは数か月に一度が目安です。",
      head: ["番号", "プロンプト", "種類", "エリア"], row: (q) => [`<span class="sub">${esc(q.code)}</span>`, esc(q.text), esc(q.qtype), esc(q.area)], main: 1,
      fields: (d) => [text("text", "プロンプト", 300, { type: "area", wide: true }), { name: "qtype", label: "種類", type: "select", options: options(d.options.qtypes) }, { name: "area", label: "エリア", type: "select", options: areas(d) }],
      note: (q) => (q && q.answered ? "文を直すと新しい番号になり、これまでの結果は前の番号に残ります。" : ""),
    },
    stores: {
      name: "店舗", unit: "店", add: "店舗を追加", stop: ["使わない", "使う", "使わない"],
      help: "AIの回答に店名が出たかを、ここの名前と読み方で数えます。読み方は次の計測から使います。",
      head: ["店名", "市区町村", "読み方"], row: (s) => [esc(s.name), esc(s.city), esc(s.kana.join("、"))], main: 0,
      fields: () => [text("name", "店名(ブランド名と店の名前を空白で分ける)", 100, { wide: true, hint: "ange 千曲店" }), text("city", "市区町村", 50, { hint: "千曲市" }), text("kana", "読み方(「、」で区切る)", 200, { hint: "アンジュ", optional: true })],
    },
    competitors: {
      name: "競合", unit: "社", add: "競合を追加", stop: ["比較をやめる", "比較に戻す", "停止中"],
      help: "回答に会社の名前か店の名前が出たら、その競合として数えます。足した競合は、これまでの回答では名前が出たかだけを数えます。",
      head: ["会社・グループ", "店の名前", "サイト"], row: (c) => [esc(c.name), esc(c.aliases.join("、")), esc(c.sites.join("、"))], main: 0,
      fields: () => [text("name", "会社・グループの名前", 100, { wide: true }), text("aliases", "店の名前(「、」で区切る)", 1000, { wide: true, optional: true }), text("sites", "サイト(「、」で区切る)", 1000, { wide: true, optional: true, hint: "example.jp" })],
    },
    regions: {
      name: "地域", unit: "件", add: "地域を追加", remove: true,
      help: "市町村の名前が入ったプロンプトの回答だけで、地域の競合と比べます。競合を入れないときは、その地域の回答に多く出た3店を候補として出します。ここに入れた市町村は、プロンプトのエリアでも選べます。",
      head: ["地域", "市町村", "比べる相手", "競合"], main: 0,
      row: (r, d) => [esc(r.name), esc(r.cities.join("、")), esc(d.options.region_targets[r.target]), r.rivals.length ? esc(r.rivals.join("、")) : `<span class="sub">自動(候補)</span>`],
      fields: (d) => [text("name", "地域の名前", 40, { hint: "北信" }), { name: "target", label: "比べる相手", type: "select", options: Object.entries(d.options.region_targets) }, text("cities", "市町村(「、」で区切る)", 1000, { wide: true, hint: "長野市、千曲市" }), text("rivals", "競合(3社まで。空なら自動)", 300, { wide: true, optional: true })],
    },
    urls: {
      name: "自社URL", unit: "件", add: "URLを追加", remove: true,
      help: "AIが参考にしたページが、自社のものかをここで決めます。「自社」は、このURLで始まるページをすべて自社として数えます。変更は次の計測から使います。",
      head: ["扱い", "媒体", "URL"], main: 2,
      row: (u, d) => [`<span class="pill ${["prefix", "exact"].includes(u.kind) ? "done" : "lo"}">${esc(d.options.url_kinds[u.kind])}</span>`, esc(u.media || "—"), `<span class="src-url">${esc(u.pattern)}</span>${u.limited ? ` <span class="sub">(自社の店舗だけ)</span>` : ""}`],
      fields: (d) => [{ name: "kind", label: "扱い", type: "select", options: Object.entries(d.options.url_kinds) }, text("media", "媒体", 60, { hint: "リジョブ", optional: true }), text("pattern", "URL", 500, { wide: true, hint: "example.jp/recruit/" })],
    },
    facts: {
      name: "採用の情報", unit: "件", add: "情報を追加",
      help: "給与や休みなどの正しい内容です。「確認済み」にしたものだけを、チャットが答えに使います。",
      head: ["区分", "項目", "内容", ""], main: 1,
      row: (f) => [esc(f.grp), esc(f.topic), esc(f.value), f.use_in_chat ? `<span class="pill done">確認済み</span>` : `<span class="pill wait">未確認</span>`],
      fields: (d) => [{ name: "grp", label: "区分", type: "select", options: options(d.options.fact_groups) }, text("topic", "項目", 80, { hint: "初任給" }), text("value", "内容", 500, { type: "area", wide: true }), { name: "use_in_chat", label: "内容を確認した(チャットの答えに使う)", type: "check", wide: true }],
    },
  };
  let section = "questions", showAll = false;

  const isOff = (x) => x.active === false;
  const valueOf = (x, name) => (x ? (Array.isArray(x[name]) ? x[name].join("、") : x[name]) : "");

  function tableHTML(key, d) {
    const S = SECTIONS[key], all = [...d[key].filter((x) => !isOff(x)), ...d[key].filter(isOff)], list = key === "urls" && !showAll ? all.slice(0, URL_FIRST) : all;
    const rows = list.map((x) => `<tr class="click${isOff(x) ? " st-off" : ""}" data-id="${x.id}">${S.row(x, d).map((c, i) => `<td data-label="${esc(S.head[i])}">${i === S.main ? `<button type="button" class="st-edit">${c}</button>` : c}${i === S.main && isOff(x) ? ` <span class="pill lo">${esc(S.stop[2])}</span>` : ""}</td>`).join("")}</tr>`).join("");
    return `<div class="app-head"><h2>${esc(S.name)}${help(S.name, S.help)} <span class="st-count">${d[key].filter((x) => !isOff(x)).length}${S.unit}</span></h2><button type="button" class="primary" data-add>${esc(S.add)}</button></div>
      ${rows ? `<div class="tbl-wrap"><table class="st-table"><thead><tr>${S.head.map((h) => `<th>${esc(h)}</th>`).join("")}</tr></thead><tbody>${rows}</tbody></table></div>` : `<p class="sub">まだ登録がありません。</p>`}
      ${list.length < all.length ? `<button type="button" class="app-more" data-more>残り${all.length - list.length}件を見る</button>` : ""}`;
  }

  function fieldHTML(f, x) {
    const v = valueOf(x, f.name), cls = `form-row${f.wide ? " st-wide" : ""}`;
    if (f.type === "check") return `<label class="${cls} st-check"><input type="checkbox" name="${f.name}" value="1" ${v ? "checked" : ""}><span>${esc(f.label)}</span></label>`;
    if (f.type === "select") {
      const list = !v || f.options.some(([k]) => k === v) ? f.options : [[v, v], ...f.options]; // 今の値が選択肢にないときも、勝手に変えない
      return `<label class="${cls}"><span>${esc(f.label)}</span><select name="${f.name}">${list.map(([k, l]) => `<option value="${esc(k)}" ${k === v ? "selected" : ""}>${esc(l)}</option>`).join("")}</select></label>`;
    }
    const attrs = `name="${f.name}" maxlength="${f.max}" ${f.optional ? "" : "required"} placeholder="${esc(f.hint ? "例:" + f.hint : "")}"`;
    return `<label class="${cls}"><span>${esc(f.label)}</span>${f.type === "area" ? `<textarea rows="3" ${attrs}>${esc(v)}</textarea>` : `<input ${attrs} value="${esc(v)}">`}</label>`;
  }

  function openForm(key, x) {
    const S = SECTIONS[key], d = window.AioApi.settings(), title = x ? `${S.name}を編集` : S.add, note = S.note ? S.note(x) : "";
    const dlg = document.createElement("dialog");
    dlg.className = "app-dialog";
    dlg.setAttribute("aria-label", title);
    dlg.innerHTML = `<form method="dialog" class="app-form" novalidate><h2>${esc(title)}</h2>
      <div class="app-fields">${S.fields(d).map((f) => fieldHTML(f, x)).join("")}</div>${note ? `<p class="sub">${esc(note)}</p>` : ""}
      <p class="app-error" role="alert" hidden></p>
      <div class="app-actions">${x && S.stop ? `<button type="button" data-do="${isOff(x) ? "restore" : "stop"}">${esc(S.stop[isOff(x) ? 1 : 0])}</button>` : ""}${x && S.remove ? `<button type="button" class="app-delete" data-do="delete">削除</button>` : ""}<span></span>
        <button type="button" class="app-cancel">閉じる</button><button type="submit" class="primary">${x ? "保存" : "追加"}</button></div></form>`;
    document.body.appendChild(dlg);
    dlg.addEventListener("close", () => dlg.remove());
    dlg.querySelector(".app-cancel").addEventListener("click", () => dlg.close());
    const form = dlg.querySelector("form"), error = dlg.querySelector(".app-error"), buttons = [...dlg.querySelectorAll("button")];
    // 送信中はボタンを止める(二重登録を防ぐ)。失敗したら入力を残したまま理由を出す
    const send = async (path, body) => {
      buttons.forEach((b) => { b.disabled = true; });
      error.hidden = true;
      try {
        await window.AioApi.post(path, body);
        await window.AioApi.loadSettings();
        dlg.close();
      } catch (e) {
        error.textContent = e.message;
        error.hidden = false;
        buttons.forEach((b) => { b.disabled = false; });
      }
    };
    const path = `/settings/${key}${x ? "/" + x.id : ""}`;
    form.addEventListener("submit", (e) => {
      e.preventDefault();
      const body = Object.fromEntries(new FormData(form));
      S.fields(d).filter((f) => f.type === "check").forEach((f) => { body[f.name] = form.elements[f.name].checked ? "1" : "0"; });
      send(path, body);
    });
    dlg.querySelectorAll("[data-do]").forEach((b) => b.addEventListener("click", () => {
      if (b.dataset.do === "delete" && !b.dataset.sure) { b.dataset.sure = "1"; b.textContent = "本当に削除"; return; }
      send(`${path}/${b.dataset.do}`);
    }));
    dlg.showModal();
  }

  function mount(el, keys) {
    const d = window.AioApi.settings();
    if (!d) { el.innerHTML = `<div class="card"><p class="sub">${window.AioApi.settingsError() ? `<span role="alert">${esc(window.AioApi.settingsError())}</span>` : "読み込んでいます"}</p></div>`; return; }
    const key = keys.includes(section) ? section : keys[0];
    el.innerHTML = `${keys.length > 1 ? `<div class="tabs st-tabs">${keys.map((k) => `<button type="button" data-section="${k}" class="${k === key ? "on" : ""}" aria-pressed="${k === key}">${esc(SECTIONS[k].name)}</button>`).join("")}</div>` : ""}<div class="card">${tableHTML(key, d)}</div>`;
    el.querySelectorAll("[data-section]").forEach((b) => b.addEventListener("click", () => { section = b.dataset.section; mount(el, keys); }));
    el.querySelector("[data-add]").addEventListener("click", () => openForm(key, null));
    el.querySelectorAll("tr[data-id]").forEach((tr) => tr.addEventListener("click", () => openForm(key, d[key].find((x) => String(x.id) === tr.dataset.id))));
    const more = el.querySelector("[data-more]");
    if (more) more.addEventListener("click", () => { showAll = true; mount(el, keys); });
  }

  return { mount };
})();
