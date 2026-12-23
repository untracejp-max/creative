// 改善タスクのボード。AioTasks.mount(要素) で描く。概要やヘッダーは AioTasks.list() を使い、変わったら window の "aio:tasks" で知らせる。
window.AioTasks = (function () {
  "use strict";
  const esc = (s) => String(s == null ? "" : s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const PRI_CLS = { high: "hi", mid: "mid", low: "lo" };
  const DONE_SHOWN = 10; // 終わった列に最初に出す件数
  let tasks = [], opt = null, mounted = 0;
  let column = "open"; // スマホで開いている列
  let doneAll = false;

  const optionsHTML = (map, value) => Object.entries(map).map(([v, label]) => `<option value="${esc(v)}" ${v === String(value == null ? "" : value) ? "selected" : ""}>${esc(label)}</option>`).join("");
  const dueText = (d) => `${+d.slice(5, 7)}月${+d.slice(8)}日まで`;
  const columnOf = (status) => Object.keys(opt.columns).find((c) => opt.columns[c].statuses.includes(status));
  // その種類で、その列に入れられる状態
  const statusesIn = (kind, col) => opt.columns[col].statuses.filter((s) => s in opt.statuses[kind]);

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
    const late = t.due_on && !t.done && t.due_on < opt.today;
    return `<li class="tk-card" draggable="true" data-id="${t.id}"><button type="button" class="tk-title" data-edit="${t.id}">${esc(t.title)}</button>
      <div class="tk-meta"><span class="pill ${t.kind === "fix" ? "lo" : "wip"}">${esc(opt.kinds[t.kind])}</span>${t.done ? "" : `<span class="pill ${PRI_CLS[t.priority]}">優先度 ${esc(opt.priorities[t.priority])}</span>`}
      ${t.done && t.kind === "measure" ? `<span class="pill ${t.status === "effective" ? "tk-good" : "lo"}">${esc(opt.statuses[t.kind][t.status])}</span>` : ""}<span class="scope">${esc(t.store_name || "全店共通")}</span></div>
      ${t.due_on && !t.done ? `<div class="tk-due${late ? " late" : ""}">${dueText(t.due_on)}</div>` : ""}</li>`;
  }

  function columnHTML(col) {
    const all = tasks.filter((t) => columnOf(t.status) === col);
    if (col === "done") all.sort((a, b) => b.status_on.localeCompare(a.status_on) || b.id - a.id); // 新しく終わった順
    const shown = col === "done" && !doneAll ? all.slice(0, DONE_SHOWN) : all;
    return `<section class="tk-col${col === column ? " on" : ""}" data-col="${col}" aria-label="${esc(opt.columns[col].label)}"><h2>${esc(opt.columns[col].label)}<span>${all.length}</span></h2>
      <ul>${shown.map(cardHTML).join("")}</ul>
      ${shown.length < all.length ? `<button type="button" class="tk-more">残り${all.length - shown.length}件を見る</button>` : ""}
      <button type="button" class="tk-add" data-add="${col}">+ 追加</button></section>`;
  }

  function formHTML(t, col) {
    const v = t || { kind: "fix", priority: "mid", status: statusesIn("fix", col)[0] };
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
        ${field("状態", `<select name="status">${optionsHTML(opt.statuses[v.kind], v.status)}</select>`)}
        ${field("優先度", `<select name="priority">${optionsHTML(opt.priorities, v.priority)}</select>`)}
        ${field("期限", `<input type="date" name="due_on" value="${esc(v.due_on)}">`)}
        ${field("店舗", `<select name="store_id">${storeOptions}</select>`, true)}
        ${text("place", "場所", 200)}
        ${field("理由", `<textarea name="reason" rows="3" maxlength="500">${esc(v.reason)}</textarea>`, true)}
        ${text("effect", "効果の見方", 200)}
      </div>
      <p class="app-error" role="alert" hidden></p>
      <div class="app-actions">${t ? `<button type="button" class="app-delete">削除</button>` : ""}<span></span>
        <button type="button" class="app-cancel">閉じる</button><button type="submit" class="primary">${t ? "保存" : "追加"}</button></div>
    </form>`;
  }

  function openDialog(label, html) {
    const dlg = document.createElement("dialog");
    dlg.className = "app-dialog";
    dlg.setAttribute("aria-label", label);
    dlg.innerHTML = html;
    document.body.appendChild(dlg);
    dlg.addEventListener("close", () => dlg.remove());
    dlg.querySelector(".app-cancel").addEventListener("click", () => dlg.close());
    dlg.showModal();
    return dlg;
  }

  function openForm(t, col, redraw) {
    const dlg = openDialog(t ? "改善タスクを編集" : "改善タスクを追加", formHTML(t, col));
    const form = dlg.querySelector("form"), error = dlg.querySelector(".app-error"), buttons = [...dlg.querySelectorAll("button")];
    const { kind, status } = form.elements;
    // 種類が変わると選べる状態も変わる。今と同じ列の状態を選んでおく
    kind.addEventListener("change", () => {
      const next = statusesIn(kind.value, columnOf(status.value));
      status.innerHTML = optionsHTML(opt.statuses[kind.value], next.includes(status.value) ? status.value : next[0]);
    });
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
  }

  // 施策を「終わった」に移すときの結果。選ばずに閉じたら null
  function askResult(t, choices) {
    return new Promise((resolve) => {
      const dlg = openDialog("結果を選ぶ", `<div class="app-form"><h2>結果</h2><p class="sub">${esc(t.title)}</p>
        <div class="tk-results">${choices.map((s) => `<button type="button" data-result="${s}">${esc(opt.statuses[t.kind][s])}</button>`).join("")}</div>
        <div class="app-actions"><span></span><button type="button" class="app-cancel">閉じる</button></div></div>`);
      let picked = null;
      dlg.querySelectorAll("[data-result]").forEach((b) => b.addEventListener("click", () => { picked = b.dataset.result; dlg.close(); }));
      dlg.addEventListener("close", () => resolve(picked));
    });
  }

  async function mount(el) {
    const id = ++mounted;
    const live = () => id === mounted && el.isConnected;
    const fail = (message) => { const p = live() && el.querySelector(".tk-error"); if (p) { p.textContent = message; p.hidden = false; } };

    const move = async (t, col) => {
      if (columnOf(t.status) === col) return;
      const choices = statusesIn(t.kind, col);
      const status = choices.length > 1 ? await askResult(t, choices) : choices[0];
      if (!status) return;
      const before = tasks;
      tasks = tasks.map((x) => (x.id === t.id ? { ...x, status, done: col === "done", status_on: opt.today } : x)); // 先に動かし、失敗したら戻す
      draw();
      try { await save(`/tasks/${t.id}`, { status }); draw(); } catch (e) { tasks = before; draw(); fail(e.message); }
    };

    const draw = () => {
      if (!live()) return;
      el.innerHTML = `<p class="app-error tk-error" role="alert" hidden></p>
        <div class="tabs tk-tabs">${Object.entries(opt.columns).map(([c, x]) => `<button type="button" data-tab-col="${c}" class="${c === column ? "on" : ""}">${esc(x.label)} ${tasks.filter((t) => columnOf(t.status) === c).length}</button>`).join("")}</div>
        <div class="tk-board">${Object.keys(opt.columns).map(columnHTML).join("")}</div>`;
      el.querySelectorAll("[data-tab-col]").forEach((b) => b.addEventListener("click", () => { column = b.dataset.tabCol; draw(); }));
      el.querySelectorAll("[data-add]").forEach((b) => b.addEventListener("click", () => openForm(null, b.dataset.add, draw)));
      const more = el.querySelector(".tk-more");
      if (more) more.addEventListener("click", () => { doneAll = true; draw(); });
      bindDrag();
    };

    const bindDrag = () => {
      let dragged = null;
      const cols = [...el.querySelectorAll(".tk-col")];
      const clear = () => cols.forEach((c) => c.classList.remove("over"));
      el.querySelectorAll(".tk-card").forEach((card) => {
        const task = () => tasks.find((t) => t.id === +card.dataset.id);
        card.addEventListener("click", () => openForm(task(), null, draw));
        card.addEventListener("dragstart", (e) => { dragged = task(); e.dataTransfer.effectAllowed = "move"; e.dataTransfer.setData("text/plain", dragged.title); card.classList.add("dragging"); });
        card.addEventListener("dragend", () => { dragged = null; card.classList.remove("dragging"); clear(); });
      });
      cols.forEach((c) => {
        c.addEventListener("dragover", (e) => { if (!dragged) return; e.preventDefault(); clear(); c.classList.add("over"); });
        c.addEventListener("dragleave", (e) => { if (!c.contains(e.relatedTarget)) c.classList.remove("over"); });
        c.addEventListener("drop", (e) => { if (!dragged) return; e.preventDefault(); clear(); move(dragged, c.dataset.col); });
      });
    };

    if (!opt) el.innerHTML = `<p class="sub">読み込んでいます</p>`;
    try { await load(); draw(); } catch (e) {
      if (live()) el.innerHTML = `<div class="card"><p role="alert">${esc(e.message)}</p></div>`;
    }
  }

  return { mount, load, list: () => tasks, options: () => opt };
})();
