// 設定の画面(一覧・追加・編集)。基本設定は AioSettings.mountPage(要素)、自社URLは mountTable(要素, "urls") で描く。並びと見た目はデモの設定画面に合わせる。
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
  let showAll = false, promptTab = "active", review = null; // review:見直し中に選んでいるプロンプトのid

  const isOff = (x) => x.active === false && !x.candidate;
  const valueOf = (x, name) => (x ? (Array.isArray(x[name]) ? x[name].join("、") : x[name]) : "");

  function rowHTML(key, x, d) {
    const S = SECTIONS[key];
    return `<tr class="click${isOff(x) ? " st-off" : ""}" data-key="${key}" data-id="${x.id}">${S.row(x, d).map((c, i) => `<td data-label="${esc(S.head[i])}">${i === S.main ? `<button type="button" class="st-edit">${c}</button>` : c}${i === S.main && isOff(x) ? ` <span class="pill lo">${esc(S.stop[2])}</span>` : ""}</td>`).join("")}</tr>`;
  }
  function tableHTML(key, d) {
    const S = SECTIONS[key], all = [...d[key].filter((x) => !isOff(x)), ...d[key].filter(isOff)], list = key === "urls" && !showAll ? all.slice(0, URL_FIRST) : all;
    const rows = list.map((x) => rowHTML(key, x, d)).join("");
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
      <div class="app-actions">${x && S.stop && !x.candidate ? `<button type="button" data-do="${isOff(x) ? "restore" : "stop"}">${esc(S.stop[isOff(x) ? 1 : 0])}</button>` : ""}${x && S.remove ? `<button type="button" class="app-delete" data-do="delete">削除</button>` : ""}<span></span>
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

  const RUNS = 3, ENGINES = 3; // 1問を、AI3種に3回ずつ聞く
  const MONTHLY = (n) => `${n}問・月${n * ENGINES * RUNS}回`;
  const notReady = () => `<div class="card"><p class="sub">${window.AioApi.settingsError() ? `<span role="alert">${esc(window.AioApi.settingsError())}</span>` : "読み込んでいます"}</p></div>`;
  const say = (text) => window.dispatchEvent(new CustomEvent("aio:toast", { detail: text }));

  // カードの中の入力欄からの保存。失敗したら入力を残したまま、その場に理由を出す
  async function save(box, path, body, done, reload = "loadSettings") {
    const error = box.querySelector(".app-error"), buttons = [...box.querySelectorAll("button")];
    buttons.forEach((b) => { b.disabled = true; });
    if (error) error.hidden = true;
    try {
      await window.AioApi.post(path, body);
      if (done) done();
      await window.AioApi[reload]();
      say("保存しました");
      return true;
    } catch (e) {
      if (error && error.isConnected) { error.textContent = e.message; error.hidden = false; } else say(e.message);
      return false;
    } finally { buttons.forEach((b) => { b.disabled = false; }); }
  }

  const title = (name, text) => `<h2>${esc(name)}${help(name, text)}</h2>`;
  const ERROR = `<p class="app-error" role="alert" hidden></p>`;
  const input = (name, hint, label, max) => `<input name="${name}" placeholder="${esc(hint)}" aria-label="${esc(label)}" maxlength="${max}" autocomplete="off">`;
  const addRow = (key, inputs, cls = "add-row") => `<form class="${cls}" data-new="${key}" novalidate>${inputs}<button type="submit" class="primary">追加</button></form>${ERROR}`;
  // デモと同じ「名前 … 補足」の一覧。行を押すと編集
  const listHTML = (key, items, side) => `<ul class="list-edit st-list">${items.map((x) => `<li class="${isOff(x) ? "st-off" : ""}"><button type="button" class="st-edit" data-open="${key}" data-id="${x.id}">${esc(x.name)}</button><span class="row-end">${isOff(x) ? `<span class="pill lo">${esc(SECTIONS[key].stop[2])}</span>` : ""}<span class="sub">${esc(side(x))}</span></span></li>`).join("")}</ul>`;
  const sorted = (list) => [...list.filter((x) => !isOff(x)), ...list.filter(isOff)];

  const CARDS = {
    goal(d) {
      const g = d.profile.goal || {}, hired = g.hired == null ? d.profile.joined : g.hired, left = Math.max(0, (g.target || 0) - hired);
      return `<form class="card inp" data-form="goal" novalidate>${title("採用目標", "採りたい人数と期限です。「もう採った人数」は、応募の画面で入社にした人数が入ります。書きかえると、その数字に固定します。")}
        <div class="inp-grid"><label>採りたい人数<span><input type="number" min="0" inputmode="numeric" name="target" value="${g.target == null ? "" : g.target}">人</span></label><label>もう採った人数<span><input type="number" min="0" inputmode="numeric" name="hired" value="${hired}">人</span></label><label>いつまでに<span><input type="month" name="due" value="${esc(g.due || "")}"></span></label></div>
        ${g.target ? `<div class="hm-gl st-goal"><span>${esc(g.due.replace(/-0?/, "年"))}月まで</span><b>${left ? `あと ${left}人` : "達成"}</b></div><div class="hm-bar"><u style="width:${Math.min(100, Math.round((100 * hired) / g.target))}%"></u></div>` : ""}
        <div class="dr-btns"><button type="submit" class="mini fill">保存する</button></div>${ERROR}</form>`;
    },
    recruit(d) {
      const on = (s, r) => (d.profile.recruit[s.id] || []).includes(r);
      return `<div class="card inp section" data-card="recruit">${title("募集の状況", "いま募集している職種にチェックします。押すとすぐ保存します。チャットで「募集中の店は?」と聞けます。")}
        <div class="tbl-wrap"><table class="rc-table"><thead><tr><th>店舗</th>${d.options.roles.map((r) => `<th class="c">${esc(r)}</th>`).join("")}</tr></thead><tbody>
        ${d.stores.filter((s) => !isOff(s)).map((s) => `<tr><td>${esc(s.name)}</td>${d.options.roles.map((r) => `<td class="c"><label class="rc"><input type="checkbox" data-recruit="${s.id}" data-role="${esc(r)}" ${on(s, r) ? "checked" : ""} aria-label="${esc(`${s.name} ${r} 募集中`)}"></label></td>`).join("")}</tr>`).join("")}</tbody></table></div></div>`;
    },
    group(d) {
      const T = window.TENANTS.mugen, g = d.profile.group || {}, row = (name, label, v, max) => `<div class="form-row"><label for="st-${name}">${esc(label)}</label><input id="st-${name}" name="${name}" value="${esc(v)}" maxlength="${max}"></div>`;
      return `<form class="card" data-form="group" novalidate>${title("グループ情報", "全部の画面に出る名前とエリアです。店舗数の表記は、空にすると店舗の一覧から数えます。")}
        ${row("name", "グループ名", T.groupName, 60)}${row("area", "エリア", T.area, 10)}${row("count_label", "店舗数の正式表記", g.count_label || T.storeCountLabel, 40)}<div><button type="submit" class="primary">保存</button></div>${ERROR}</form>`;
    },
    stores: (d) => `<div class="card">${title("店舗", SECTIONS.stores.help + "店名を押すと編集できます。")}${listHTML("stores", sorted(d.stores), (s) => s.city || "")}${addRow("stores", input("name", "店名(例:○○ △△店)", "店名", 100) + input("city", "市区町村(例:長野市)", "市区町村", 50))}</div>`,
    competitors: (d) => `<div class="card">${title("競合", SECTIONS.competitors.help + "名前を押すと編集できます。比較する競合を変えると、推移が比べにくくなります。")}${listHTML("competitors", sorted(d.competitors), (c) => c.sites.join("、"))}${addRow("competitors", input("name", "会社・グループの名前", "競合の名前", 100) + input("aliases", "店の名前(「、」で区切る。任意)", "競合の店の名前(任意)", 1000) + input("sites", "公式サイト(任意)", "競合の公式サイト(任意)", 1000))}</div>`,
    rules: () => `<div class="card"><h2>計測のルール</h2><ol class="st-rules"><li>プロンプトは固定して測る。見直しは数か月ごとに一部だけ</li><li>自社と競合は同じプロンプト・同じ時期・同じ回数で測る</li><li>AIの回答はすべて残す</li><li>差が10pt未満は「差なし」と表示</li><li>最後は応募数と「AIで知った」の件数で裏付ける</li></ol></div>`,
    regions: (d) => `<div class="card section">${title("地域", SECTIONS.regions.help + "行を押すと編集できます。")}${rowsHTML("regions", d.regions, d)}${addRow("regions", input("name", "地域の名前(例:北信)", "地域の名前", 40) + input("cities", "市町村(例:長野市、千曲市)", "市町村", 1000) + `<select name="target" aria-label="比べる相手">${optionTags(Object.entries(d.options.region_targets))}</select>` + input("rivals", "競合(3社まで。空なら自動)", "地域の競合(任意)", 300))}</div>`,
    prompts: (d) => `<div class="card section qset" id="stPrompts">${promptsHTML(d)}</div>`,
  };
  const optionTags = (list) => list.map(([k, l]) => `<option value="${esc(k)}">${esc(l)}</option>`).join("");
  const rowsHTML = (key, list, d) => { const S = SECTIONS[key]; return list.length ? `<div class="tbl-wrap"><table class="st-table"><thead><tr>${S.head.map((h) => `<th>${esc(h)}</th>`).join("")}</tr></thead><tbody>${list.map((x) => rowHTML(key, x, d)).join("")}</tbody></table></div>` : `<p class="sub">まだ登録がありません。</p>`; };

  // ---------- プロンプト:候補 → 見直し → 固定 ----------
  const TABS = [["active", "計測用"], ["candidate", "候補"], ["facts", "事実"]];
  const TAB_HELP = {
    active: "AIに毎月聞くプロンプトです。同じプロンプトを固定して測ります。「見直し」で候補と入れ替え、「固定する」と次の計測から使います。行を押すと編集できます。",
    candidate: "次の見直しで使うプロンプトの候補です。足しただけでは計測しません。",
    facts: "給与や休みなどの正しい内容です。「確認済み」にしたものだけを、チャットが答えに使います。行を押すと編集できます。",
  };
  function promptsHTML(d) {
    const act = d.questions.filter((q) => q.active), cand = d.questions.filter((q) => q.candidate), off = d.questions.filter((q) => !q.active && !q.candidate);
    const pickRow = (q) => `<tr><td><label><input type="checkbox" data-pick="${q.id}" ${review.has(q.id) ? "checked" : ""} aria-label="${esc(q.text)}を計測する"></label></td><td class="wrap">${esc(q.text)} ${q.candidate ? `<span class="pill wait">候補</span>` : isOff(q) ? `<span class="pill lo">停止中</span>` : ""}</td><td>${esc(q.qtype)}</td><td>${esc(q.area)}</td></tr>`;
    const body = {
      active: () => (review
        ? `<div class="qset-bar"><span data-count>${MONTHLY(review.size)}</span><span class="sp"></span><button type="button" data-review="cancel">やめる</button><button type="button" class="primary" data-review="fix">固定する</button></div>${ERROR}<div class="tbl-wrap"><table><thead><tr><th>計測</th><th>プロンプト</th><th>種類</th><th>エリア</th></tr></thead><tbody>${[...act, ...cand, ...off].map(pickRow).join("")}</tbody></table></div>`
        : `<div class="qset-bar"><span class="sub">${MONTHLY(act.length)}</span><span class="sp"></span><button type="button" data-review="start">見直し</button></div>${rowsHTML("questions", act, d)}${off.length ? `<p class="qset-h st-off-h">停止中 ${off.length}問</p>${rowsHTML("questions", off, d)}` : ""}`),
      candidate: () => `${addRow("questions", `<input name="text" placeholder="プロンプトを書く(例:長野県で週休3日の美容室はどこですか?)" aria-label="追加するプロンプト" maxlength="300" autocomplete="off"><select name="qtype" aria-label="求職者の種類">${optionTags(options(d.options.qtypes))}</select><select name="area" aria-label="エリア">${optionTags(areas(d))}</select>`, "qadd")}
        ${cand.map((q) => `<div class="qchg"><div>${esc(q.text)}<div class="sub">${esc(q.qtype)}・${esc(q.area)}</div></div><button type="button" data-open="questions" data-id="${q.id}">編集</button><button type="button" data-drop="${q.id}">外す</button></div>`).join("") || `<p class="sub">候補はまだありません。</p>`}`,
      facts: () => `${addRow("facts", `<select name="grp" aria-label="区分">${optionTags(options(d.options.fact_groups))}</select>${input("topic", "項目(例:初任給)", "項目", 80)}${input("value", "内容", "内容", 500)}`, "qadd")}${rowsHTML("facts", d.facts, d)}`,
    };
    return `${title("プロンプト", TAB_HELP[promptTab])}<div class="led-tabs" role="group" aria-label="プロンプトの種類">${TABS.map(([k, n]) => `<button type="button" data-ptab="${k}" class="${k === promptTab ? "on" : ""}" aria-pressed="${k === promptTab}">${n}</button>`).join("")}</div>${body[promptTab]()}`;
  }

  // 一覧の行・編集・追加の動き。どのカードでも同じ
  function bindLists(el) {
    const d = window.AioApi.settings(), item = (key, id) => d[key].find((x) => String(x.id) === id);
    el.querySelectorAll("tr[data-id]").forEach((tr) => tr.addEventListener("click", () => openForm(tr.dataset.key, item(tr.dataset.key, tr.dataset.id))));
    el.querySelectorAll("[data-open]").forEach((b) => b.addEventListener("click", () => openForm(b.dataset.open, item(b.dataset.open, b.dataset.id))));
    el.querySelectorAll("form[data-new]").forEach((form) => form.addEventListener("submit", (e) => {
      e.preventDefault();
      const key = form.dataset.new;
      save(form.parentElement, `/settings/${key}`, { ...Object.fromEntries(new FormData(form)), ...(key === "questions" ? { candidate: "1" } : {}) });
    }));
  }
  function bindPrompts(el) {
    const box = el.querySelector("#stPrompts"), d = window.AioApi.settings();
    const redraw = () => { box.innerHTML = promptsHTML(d); bindPrompts(el); };
    bindLists(box);
    box.querySelectorAll("[data-ptab]").forEach((b) => b.addEventListener("click", () => { promptTab = b.dataset.ptab; review = null; redraw(); }));
    box.querySelectorAll("[data-drop]").forEach((b) => b.addEventListener("click", () => save(box, `/settings/questions/${b.dataset.drop}/delete`)));
    box.querySelectorAll("[data-pick]").forEach((c) => c.addEventListener("change", () => {
      const id = +c.dataset.pick;
      review = new Set(c.checked ? [...review, id] : [...review].filter((x) => x !== id));
      box.querySelector("[data-count]").textContent = MONTHLY(review.size);
    }));
    box.querySelectorAll("[data-review]").forEach((b) => b.addEventListener("click", () => {
      if (b.dataset.review === "fix") { save(box, "/settings/review", { ids: [...review] }, () => { review = null; }); return; }
      review = b.dataset.review === "start" ? new Set(d.questions.filter((q) => q.active || q.candidate).map((q) => q.id)) : null;
      redraw();
    }));
  }

  function mountPage(el) {
    const d = window.AioApi.settings();
    if (!d) { el.innerHTML = notReady(); return; }
    el.innerHTML = `${CARDS.goal(d)}${CARDS.recruit(d)}<div class="grid half section">${CARDS.group(d)}${CARDS.stores(d)}</div><div class="grid half section">${CARDS.competitors(d)}${CARDS.rules()}</div>${CARDS.regions(d)}${CARDS.prompts(d)}`;
    [...el.querySelectorAll(".card")].filter((c) => c.id !== "stPrompts").forEach(bindLists);
    bindPrompts(el);
    el.querySelectorAll("form[data-form]").forEach((form) => form.addEventListener("submit", (e) => {
      e.preventDefault();
      const v = Object.fromEntries(new FormData(form)), T = window.TENANTS.mugen;
      // 画面が数えた数字のままなら固定せず、これからも自動で数える
      const auto = form.dataset.form === "goal" ? (+v.hired === d.profile.joined ? { hired: "" } : {}) : !(d.profile.group || {}).count_label && v.count_label === T.storeCountLabel ? { count_label: "" } : {};
      save(form, `/settings/${form.dataset.form}`, { ...v, ...auto });
    }));
    el.querySelectorAll("[data-recruit]").forEach((c) => c.addEventListener("change", async () => {
      c.disabled = true;
      const ok = await save(c.closest(".rc"), "/settings/recruit", { store_id: c.dataset.recruit, role: c.dataset.role, open: c.checked ? "1" : "0" }, null, "refreshSettings");
      if (!ok) c.checked = !c.checked;
      c.disabled = false;
    }));
  }

  function mountTable(el, key) {
    const d = window.AioApi.settings();
    if (!d) { el.innerHTML = notReady(); return; }
    el.innerHTML = `<div class="card">${tableHTML(key, d)}</div>`;
    bindLists(el);
    el.querySelector("[data-add]").addEventListener("click", () => openForm(key, null));
    const more = el.querySelector("[data-more]");
    if (more) more.addEventListener("click", () => { showAll = true; mountTable(el, key); });
  }

  return { mountPage, mountTable };
})();
