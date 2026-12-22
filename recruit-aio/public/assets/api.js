// 本番APIとのやりとり。応答は {ok, data|error}。CSRFトークンはログイン時と /me で受け取り、メモリにだけ持つ。
window.AioApi = (function () {
  "use strict";
  const BASE = "/api";
  let csrf = "";
  let onExpired = function () {};

  async function request(method, path, body) {
    let res, json;
    try {
      res = await fetch(BASE + path, {
        method, credentials: "same-origin",
        headers: method === "POST" ? { "Content-Type": "application/json", "X-CSRF-Token": csrf } : {},
        body: method === "POST" ? JSON.stringify(body || {}) : undefined,
      });
    } catch (e) {
      throw new Error("通信できませんでした。接続を確かめてください");
    }
    try { json = await res.json(); } catch (e) { throw new Error("サーバーから正しい応答がありませんでした"); }
    if (res.ok && json.ok) return json.data;
    if (res.status === 401 && path !== "/login" && path !== "/me") onExpired();
    throw new Error(json.error || "エラーが起きました");
  }
  const keep = (d) => { csrf = d.csrf; return d; };

  return {
    get: (path, params) => {
      const q = new URLSearchParams(Object.entries(params || {}).filter(([, v]) => v !== "" && v != null)).toString();
      return request("GET", path + (q ? "?" + q : ""));
    },
    post: (path, body) => request("POST", path, body),
    me: () => request("GET", "/me").then(keep),
    login: (id, password) => request("POST", "/login", { login_id: id, password }).then(keep),
    logout: () => request("POST", "/logout").then(() => { csrf = ""; }),
    onExpired: (fn) => { onExpired = fn; },
  };
})();
