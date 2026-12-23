// 改善タスクの画面。AioTasks.mount(要素) で描く。概要やヘッダーは AioTasks.list() を使い、変わったら window の "aio:tasks" で知らせる。
window.AioTasks = (function () {
  "use strict";
  const esc = (s) => String(s == null ? "" : s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const PRI_CLS = { high: "hi", mid: "mid", low: "lo" };
  const TABS = [["open", "対応中"], ["done", "終わった"], ["all", "すべて"]];
  let tasks = [], opt = null, tab = "open", mounted = 0;

  const optionsHTML = (map, value) => Object.entries(map).map(([v, label]) => `<option value="${esc(v)}" ${v === String(value == null ? "" : value) ? "selected" : ""}>${esc(label)}</option>`).join("");
  const dueText = (d) => `${+d.slice(5, 7)}月${+d.slice(8)}日まで`;
  const late = (t) => t.due_on && !t.done && t.due_on < opt.today;

  async function load() {
    const d = await window.AioApi.get("/tasks");
    tasks = d.tasks; opt = d.options;
    window.dispatchEvent(new Event("aio:tasks"));
  }
  async function save(path, body) {
    await window.AioApi.post(path, body);
    await load();
  }

  function cardHTML(t) {
    const row = (label, v) => (v ? `<dt>${label}</dt><dd>${esc(v)}</dd>` : "");
    return `<div class="task" id="task-${t.id}"><div class="hd"><span class="pill ${t.kind === "fix" ? "lo" : "wip"}">${esc(opt.kinds[t.kind])}</span>
      <span class="pill ${PRI_CLS[t.priority]}">優先度 ${esc(opt.priorities[t.priority])}</span><span class="scope">${esc(t.store_name || "全店共通")}</span>
      ${t.due_on && !t.done ? `<span class="pill ${late(t) ? "hi" : "lo"}">${dueText(t.due_on)}</span>` : ""}
      <span class="task-st"><select class="st-sel" data-status="${t.id}" aria-label="${esc(t.title)}の状態">${optionsHTML(opt.statuses[t.kind], t.status)}</select></span></div>
      <h3><button type="button" class="tk-title" data-edit="${t.id}">${esc(t.title)}</button></h3>
      <dl>${row("場所", t.place)}${row("理由", t.reason)}${row("効果", t.effect)}</dl></div>`;
  }

  function formHTML(t) {
    const v = t || { kind: "fix", priority: "mid", status: "open" };
    const field = (label, control, wide) => `<label class="form-row${wide ? " tk-wide" : ""}"><span>${label}</span>${control}</label>`;
    const text = (name, label, max) => field(label, `<input name="${name}" maxlength="${max}" value="${esc(v[name])}">`, true);
    const stores = opt.stores.map((s) => [String(s.id), s.name]);
    if (v.store_id && !stores.some(([id]) => id === String(v.store_id))) stores.push([String(v.store_id), v.store_name || "(今は選べない店舗)"]);
    const storeOptions = [["", "全店共通"], ...stores].map(([id, name]) => `<option value="${esc(id)}" ${id === String(v.store_id || "") ? "selected" : ""}>${esc(name)}</option>`).join("");
    return `<form method="dialog" class="app-form" novalidate>
      <h2>${t ? "改善タスクを編集" : "改善タスクを追加"}</h2>
      <div class="app-fields">
        ${text("title", "やること", 100)}
        ${field("種類", `<select name="kind">${optionsHTML(opt.kinds, v.kind)}</select>`)}
        ${field("優先度", `<select name="priority">${optionsHTML(opt.priorities, v.priority)}</select>`)}
        ${field("店舗", `<select name="store_id">${storeOptions}</select>`)}
        ${field("期限", `<input type="date" name="due_on" value="${esc(v.due_on)}">`)}
        ${text("place", "場所", 200)}
        ${field("理由", `<textarea name="reason" rows="3" maxlength="500">${esc(v.reason)}</textarea>`, true)}
        ${text("effect", "効果の見方", 200)}
        ${field("状態", `<select name="status">${optionsHTML(opt.statuses[v.kind], v.status)}</select>`)}
      </div>
      <p class="app-error" role="alert" hidden></p>
      <div class="app-actions">${t ? `<button type="button" class="app-delete">削除</button>` : ""}<span></span>
        <button type="button" class="app-cancel">閉じる</button><button type="submit" class="primary">${t ? "保存" : "追加"}</button></div>
    </form>`;
  }

  function openForm(t, redraw) {
    const dlg = document.createElement("dialog");
    dlg.className = "app-dialog";
    dlg.setAttribute("aria-label", t ? "改善タスクを編集" : "改善タスクを追加");
    dlg.innerHTML = formHTML(t);
    document.body.appendChild(dlg);
    const form = dlg.querySelector("form"), error = dlg.querySelector(".app-error"), buttons = [...dlg.querySelectorAll("button")];
    dlg.addEventListener("close", () => dlg.remove());
    dlg.querySelector(".app-cancel").addEventListener("click", () => dlg.close());
    // 種類が変わると選べる状態も変わる。同じ状態がなければ「未対応」に戻る
    form.elements.kind.addEventListener("change", () => { form.elements.status.innerHTML = optionsHTML(opt.statuses[form.elements.kind.value], form.elements.status.value); });
    // 送信中はボタンを止める(二重登録を防ぐ)。失敗したら入力を残したまま理由を出す
    const send = async (path, body) => {
      buttons.forEach((b) => { b.disabled = true; });
      error.hidden = true;
      try {
        await save(path, body);
        dlg.close();
        redraw();
      } catch (e) {
        error.textContent = e.message;
        error.hidden = false;
        buttons.forEach((b) => { b.disabled = false; });
      }
    };
    form.addEventListener("submit", (e) => { e.preventDefault(); send(t ? `/tasks/${t.id}` : "/tasks", Object.fromEntries(new FormData(form))); });
    const del = dlg.querySelector(".app-delete");
    if (del) del.addEventListener("click", () => {
      if (!del.dataset.sure) { del.dataset.sure = "1"; del.textContent = "本当に削除"; return; }
      send(`/tasks/${t.id}/delete`);
    });
    dlg.showModal();
  }

  async function mount(el) {
    const id = ++mounted;
    const live = () => id === mounted && el.isConnected;
    const draw = () => {
      if (!live()) return;
      const shown = tasks.filter((t) => tab === "all" || t.done === (tab === "done"));
      el.innerHTML = `<div class="card"><div class="app-head"><h2>改善タスク</h2><button type="button" class="primary tk-add">追加</button></div>
        <div class="tabs">${TABS.map(([k, label]) => `<button type="button" data-tk="${k}" class="${tab === k ? "on" : ""}">${label}</button>`).join("")}</div>
        <p class="app-error" role="alert" hidden></p>
        ${shown.map(cardHTML).join("") || `<p class="sub">${tasks.length ? "当てはまる改善タスクはありません。" : "改善タスクはまだありません。"}</p>`}</div>`;
      el.querySelector(".tk-add").addEventListener("click", () => openForm(null, draw));
      el.querySelectorAll("[data-tk]").forEach((b) => b.addEventListener("click", () => { tab = b.dataset.tk; draw(); }));
      el.querySelectorAll("[data-edit]").forEach((b) => b.addEventListener("click", () => openForm(tasks.find((t) => t.id === +b.dataset.edit), draw)));
      el.querySelectorAll("[data-status]").forEach((s) => s.addEventListener("change", async () => {
        s.disabled = true;
        try { await setStatus(+s.dataset.status, s.value); draw(); } catch (e) {
          draw();
          const error = el.querySelector(".app-error");
          if (error) { error.textContent = e.message; error.hidden = false; }
        }
      }));
    };
    if (!opt) el.innerHTML = `<p class="sub">読み込んでいます</p>`;
    try { await load(); draw(); } catch (e) {
      if (live()) el.innerHTML = `<div class="card"><p role="alert">${esc(e.message)}</p></div>`;
    }
  }

  const setStatus = (id, status) => save(`/tasks/${id}`, { status });
  return { mount, load, list: () => tasks, options: () => opt };
})();
