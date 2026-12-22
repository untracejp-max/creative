// 応募の画面。AioApplications.mount(要素) で描く。通信は画面側の AioApi.get(path, params) / AioApi.post(path, body) を使う。
window.AioApplications = (function () {
  "use strict";
  const PAGE = 50;
  const esc = (s) => String(s == null ? "" : s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const day = (d) => (d ? d.replace(/-/g, "/") : "—");
  let mounted = 0; // 画面を切り替えた後に、前の画面の応答で描き直さないための番号

  const optionsHTML = (pairs, value, empty) => (empty ? `<option value="">${esc(empty)}</option>` : "")
    + pairs.map(([v, label]) => `<option value="${esc(v)}" ${String(v) === String(value == null ? "" : value) ? "selected" : ""}>${esc(label)}</option>`).join("");

  // 応募した月で絞る。today はサーバーの日付(YYYY-MM-DD)
  const PERIODS = [["", "全期間"], ["this", "今月"], ["last", "先月"], ["p3", "過去3か月"], ["year", "今年"]];
  let periodId = "";
  function rangeOf(id, today) {
    const [y, m] = today.split("-").map(Number);
    const month = (back) => new Date(Date.UTC(y, m - 1 - back, 1)).toISOString().slice(0, 7);
    return { this: { from: month(0), to: month(0) }, last: { from: month(1), to: month(1) }, p3: { from: month(2), to: month(0) }, year: { from: `${y}-01`, to: month(0) } }[id] || {};
  }

  function stagePill(a, opt) {
    if (a.outcome) return `<span class="pill app-end">${esc(opt.outcomes[a.outcome])}</span>`;
    return `<span class="pill app-${esc(a.stage)}">${esc(opt.stages[a.stage])}</span>`;
  }

  function summaryHTML(s, opt) {
    return `<div class="app-steps">${Object.entries(opt.stages).map(([k, label]) => `<div class="app-step">
      <div class="label">${esc(label)}</div><div class="val">${s.total[k]}<small>人</small></div><div class="sub">AI ${s.ai[k]}</div></div>`).join("")}</div>`;
  }

  function rowsHTML(list, opt) {
    return list.map((a) => `<tr class="click" data-app="${a.id}">
      <td><button type="button" class="app-no">${esc(a.receipt_no)}</button></td><td>${stagePill(a, opt)}</td><td>${day(a.applied_on)}</td>
      <td>${esc(opt.job_kinds[a.job_kind])}</td><td>${esc(a.store_name || "—")}</td><td>${esc(a.channel)}</td>
      <td>${esc(a.known_via ? opt.known_via[a.known_via] : "—")}</td></tr>`).join("");
  }

  function formHTML(a, opt) {
    const v = a || { applied_on: opt.today };
    const field = (label, control) => `<label class="form-row"><span>${label}</span>${control}</label>`;
    const date = (name, label) => field(label, `<input type="date" name="${name}" value="${esc(v[name])}" max="${esc(opt.today)}">`);
    const stores = opt.stores.map((s) => [s.id, s.name]);
    if (v.store_id && !opt.stores.some((s) => s.id === v.store_id)) stores.push([v.store_id, v.store_name || "(今は選べない店舗)"]);
    return `<form method="dialog" class="app-form" novalidate>
      <h2>${a ? esc(a.receipt_no) : "応募を登録"}</h2>
      <div class="app-fields">
        ${field("区分", `<select name="job_kind">${optionsHTML(Object.entries(opt.job_kinds), v.job_kind)}</select>`)}
        ${field("店舗", `<select name="store_id">${optionsHTML(stores, v.store_id, "未定")}</select>`)}
        ${field("応募経路", `<select name="channel">${optionsHTML(opt.channels.map((c) => [c, c]), v.channel, "選択")}</select>`)}
        ${field("きっかけ", `<select name="known_via">${optionsHTML(Object.entries(opt.known_via), v.known_via, "未確認")}</select>`)}
      </div>
      <h3>進捗</h3>
      <div class="app-fields">${Object.entries(opt.stages).map(([k, label]) => date(k + "_on", label)).join("")}</div>
      <h3>終了</h3>
      <div class="app-fields">
        ${field("理由", `<select name="outcome">${optionsHTML(Object.entries(opt.outcomes), v.outcome, "なし")}</select>`)}
        ${date("outcome_on", "日付")}
      </div>
      <p class="app-error" role="alert" hidden></p>
      <div class="app-actions">${a ? `<button type="button" class="app-delete">削除</button>` : ""}<span></span>
        <button type="button" class="app-cancel">閉じる</button><button type="submit" class="primary">${a ? "保存" : "登録"}</button></div>
    </form>`;
  }

  function openForm(a, opt, onSaved) {
    const dlg = document.createElement("dialog");
    dlg.className = "app-dialog";
    dlg.setAttribute("aria-label", a ? `受付番号 ${a.receipt_no}` : "応募を登録");
    dlg.innerHTML = formHTML(a, opt);
    document.body.appendChild(dlg);
    const form = dlg.querySelector("form");
    const error = dlg.querySelector(".app-error");
    const buttons = [...dlg.querySelectorAll("button")];
    dlg.addEventListener("close", () => dlg.remove());
    dlg.querySelector(".app-cancel").addEventListener("click", () => dlg.close());
    // 送信中はボタンを止める(二重登録を防ぐ)。失敗したら入力を残したまま理由を出す
    const send = async (path, body) => {
      buttons.forEach((b) => { b.disabled = true; });
      error.hidden = true;
      try {
        await window.AioApi.post(path, body);
        dlg.close();
        onSaved();
      } catch (e) {
        error.textContent = e.message;
        error.hidden = false;
        buttons.forEach((b) => { b.disabled = false; });
      }
    };
    form.addEventListener("submit", (e) => {
      e.preventDefault();
      send(a ? `/applications/${a.id}` : "/applications", Object.fromEntries(new FormData(form)));
    });
    const del = dlg.querySelector(".app-delete");
    if (del) del.addEventListener("click", () => {
      if (!del.dataset.sure) { del.dataset.sure = "1"; del.textContent = "本当に削除"; return; }
      send(`/applications/${a.id}/delete`);
    });
    dlg.showModal();
  }

  async function mount(el) {
    const id = ++mounted;
    const live = () => id === mounted && el.isConnected;
    el.innerHTML = `<p class="sub">読み込んでいます</p>`;
    let opt, period = {}, list = [], total = 0;

    const page = (offset) => window.AioApi.get("/applications", { ...period, limit: PAGE, offset });
    const load = async () => {
      try {
        opt = opt || await window.AioApi.get("/applications/options");
        period = rangeOf(periodId, opt.today);
        const [summary, first] = await Promise.all([window.AioApi.get("/applications/summary", period), page(0)]);
        list = first.applications; total = first.total;
        if (live()) draw(summary);
      } catch (e) {
        if (live()) el.innerHTML = `<div class="card"><p role="alert">${esc(e.message)}</p></div>`;
      }
    };
    const draw = (summary) => {
      el.innerHTML = `<div class="card">${summaryHTML(summary, opt)}</div>
        <div class="card section"><div class="app-head"><h2>応募一覧</h2><select class="app-period" aria-label="応募した月">${optionsHTML(PERIODS, periodId)}</select><button type="button" class="primary app-add">応募を登録</button></div>
        ${list.length ? `<div class="tbl-wrap"><table><thead><tr><th>受付番号</th><th>進捗</th><th>応募日</th><th>区分</th><th>店舗</th><th>応募経路</th><th>きっかけ</th></tr></thead>
        <tbody>${rowsHTML(list, opt)}</tbody></table></div>` : `<p class="sub">応募はまだありません。</p>`}
        ${list.length < total ? `<button type="button" class="app-more">もっと見る(残り${total - list.length}件)</button>` : ""}</div>`;
      el.querySelector(".app-period").addEventListener("change", (e) => { periodId = e.target.value; load(); });
      el.querySelector(".app-add").addEventListener("click", () => openForm(null, opt, load));
      el.querySelectorAll("[data-app]").forEach((tr) => tr.addEventListener("click", () => openForm(list.find((a) => a.id === +tr.dataset.app), opt, load)));
      const more = el.querySelector(".app-more");
      if (more) more.addEventListener("click", async () => {
        more.disabled = true;
        try {
          const next = await page(list.length);
          list = list.concat(next.applications); total = next.total;
          if (live()) draw(summary);
        } catch (e) { more.disabled = false; more.textContent = e.message; }
      });
    };
    await load();
  }

  return { mount };
})();
