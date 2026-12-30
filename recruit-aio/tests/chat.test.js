// 実行: node --test tests/chat.test.js(店名・回答はすべて架空)
const test = require("node:test"), assert = require("node:assert");
const { create } = require("../public/assets/chat.js");

const GROUP = "MUGEN GROUP";
const STORES = [{ name: "ange 千曲店", city: "千曲市" }, { name: "ange 中野店", city: "中野市" }, { name: "Allure 長野駅前店", city: "長野市" }, { name: "GratiCo 長野駅前店", city: "長野市" }, { name: "VAN 松本店", city: "松本市" }];
const COMPS = [{ name: "アオバ", short: "アオバ" }, { name: "シロ美容室", short: "シロ", words: ["KURO"] }];
const QS = [{ id: "A1", text: "長野市でおすすめの美容室は?", city: "長野市", seg: "new" }, { id: "B1", text: "松本市でおすすめの美容室は?", city: "松本市", seg: "area" }, { id: "C1", text: "長野県で初任給が高い美容室は?", seg: "new" }];
const ans = (month, q, ai, mentioned, more) => ({ month, q, ai, mentioned, stores: [], stance: Object.fromEntries(mentioned.map((n) => [n, "rec"])), sources: [], body: "", ...more });
const ANSWERS = [
  ans("2026-11", "A1", "ChatGPT", []), ans("2026-11", "B1", "ChatGPT", []),
  ans("2026-12", "A1", "ChatGPT", [GROUP, "アオバ"], { stores: ["Allure 長野駅前店"], sources: [{ name: "自社採用サイト", type: "site", own: true }, { name: "求人サイトA", type: "media", own: false }], body: "初任給は**月給20万円**です" }),
  ans("2026-12", "A1", "Gemini", ["アオバ", GROUP], { sources: [{ name: "求人サイトA", type: "media", own: false }] }),
  ans("2026-12", "B1", "ChatGPT", ["アオバ"]), ans("2026-12", "B1", "Gemini", []),
  ans("2026-12", "C1", "ChatGPT", [GROUP]), ans("2026-12", "C1", "Gemini", ["シロ美容室"]),
];
const APPS = [
  { applied_on: "2026-11-05", store_name: "ange 千曲店", job_kind: "new", channel: "Indeed", known_via: "chatgpt", interviewed_on: "2026-11-10", offered_on: null, joined_on: "2026-12-01", retained_on: null, outcome: null },
  { applied_on: "2026-12-03", store_name: "ange 千曲店", job_kind: "mid", channel: "自社サイト", known_via: null, interviewed_on: null, offered_on: null, joined_on: null, retained_on: null, outcome: "withdrawn" },
  { applied_on: "2026-12-08", store_name: null, job_kind: "new", channel: "Indeed", known_via: "search", interviewed_on: "2026-12-10", offered_on: null, joined_on: null, retained_on: null, outcome: null },
];
const TASKS = [
  { title: "給与の表記をそろえる", status: "未対応", priority: "高", store: "", due: "2026-12-20", done: false }, { title: "写真を足す", status: "対応中", priority: "中", store: "ange 千曲店", due: null, done: false },
  { title: "店名を直す", status: "解決", priority: "低", store: "", due: null, done: true },
];
const FACTS = [{ grp: "新卒", topic: "休み", value: "週休2日", checked_on: "2026-12-30" }, { grp: "新卒", topic: "教育", value: "入社2か月の研修", checked_on: "2026-12-30" }];
const context = (over) => ({
  group: GROUP, area: "長野県", live: () => true, today: () => "2026-12", date: () => "2026-12-30", window: () => ["2026-12"], months: () => ["2026-11", "2026-12"], measuredOn: () => "2026-12-28",
  stores: () => STORES, competitors: () => COMPS, questions: () => QS, answers: () => ANSWERS, ais: () => ["ChatGPT", "Gemini"], segName: (s) => ({ new: "新卒" }[s] || s),
  metric(id, ms, { ai, store, comp }) {
    const list = ANSWERS.filter((a) => ms.includes(a.month) && (!ai || a.ai === ai)), name = comp || GROUP;
    if (id === "cite") { const c = list.filter((a) => a.mentioned.includes(name) && a.sources.length); return { n: c.length, hits: c.filter((a) => a.sources.some((s) => s.own)).length }; }
    const hit = store ? (a) => a.stores.includes(store) : id === "first" ? (a) => a.mentioned[0] === name : (a) => a.mentioned.includes(name);
    return { n: list.length, hits: list.filter(hit).length };
  },
  noDiff: 10, tasks: () => TASKS, facts: async () => FACTS,
  applicationOptions: async () => ({ job_kinds: { new: "新卒", mid: "中途", part: "パート" }, channels: ["自社サイト", "Indeed", "SNS", "その他"], known_via: { chatgpt: "ChatGPT", gemini: "Gemini", google_ai: "GoogleのAI概要", other_ai: "その他のAI", search: "検索" }, stages: { applied: "応募", interviewed: "面接", offered: "内定", joined: "入社", retained: "定着" }, outcomes: { withdrawn: "辞退", rejected: "不採用", left: "退職" } }),
  applications: async ({ from, to }) => APPS.filter((a) => (!from || a.applied_on.slice(0, 7) >= from) && (!to || a.applied_on.slice(0, 7) <= to)),
  ...over,
});
const ask = (q, over) => create(context(over)).answer(q);
const table = (r) => Object.fromEntries((r.rows || []).map((x) => [x.label, x.value]));
const answers = (q, pattern, over) => test(`答える:${q}`, async () => { const r = await ask(q, over); assert.equal(r.ok, true, r.text); assert.match(r.text, pattern); });
const refuses = (q, pattern, over) => test(`答えない:${q}`, async () => { const r = await ask(q, over); assert.equal(r.ok, false, r.text); assert.match(r.text, pattern || /./); });

// AI表示率など
answers("AI表示率は?", /MUGEN GROUPのAI表示率は50%\(3\/6回\)[\s\S]*2026年12月/);
answers("今月のAI表示率を教えてください", /50%/);
answers("ChatGPTでの表示率はどのくらい?", /67%\(2\/3回\)[\s\S]*ChatGPT/);
answers("松本市の表示率は?", /0%\(0\/2回\)[\s\S]*松本市/);
answers("新卒の表示率", /75%\(3\/4回\)[\s\S]*新卒/);
answers("アオバの表示率は?", /アオバのAI表示率は50%/);
answers("KUROはどう?", /シロ美容室のAI表示率は17%/);
answers("Allureの表示率", /Allure 長野駅前店のAI表示率は17%/);
answers("1位獲得率は?", /33%\(2\/6回\)/);
answers("自社引用率を教えて", /50%\(1\/2回\)/);
answers("11月の表示率は?", /0%\(0\/2回\)[\s\S]*2026年11月/);
answers("表示率は前年と比べてどう?", /50%[\s\S]*計測のある月だけ[\s\S]*比べられる月の計測はありません/);
test("先月と比べると、月ごとに並べる", async () => { assert.deepEqual(table(await ask("表示率は先月と比べてどう?")), { "2026年11月": "0%", "2026年12月": "50%" }); });
test("表示率の推移は、計測した月を並べる", async () => { assert.deepEqual(table(await ask("AI表示率の推移を見せて")), { "2026年11月": "0%", "2026年12月": "50%" }); });
test("競合との差は、自社と競合を高い順に並べる", async () => { assert.deepEqual((await ask("競合との差を教えて")).rows.map((x) => x.label), [GROUP, "アオバ", "シロ美容室"]); });
test("一番低い店舗を聞くと、低い順に並べる", async () => { const r = await ask("表示率が一番低い店舗は?"); assert.equal(r.rows.length, STORES.length); assert.equal(r.rows.at(-1).label, "Allure 長野駅前店"); });
test("AIごとに並べる", async () => { assert.deepEqual(table(await ask("AIごとの表示率は?")), { ChatGPT: "67%", Gemini: "33%" }); });
refuses("10月の表示率は?", /2026年10月の計測はありません/);
refuses("シロ美容室の自社引用率は?", /会社全体/);
refuses("表示率は?", /読み込めていない/, { live: () => false });
refuses("ange の表示率は?", /どの店ですか[\s\S]*千曲店/);
refuses("昨日の表示率は?", /昨日/);
refuses("12月5日の表示率は?", /5日/);
refuses("名古屋の表示率は?", /名古屋/);
refuses("Copilotの表示率は?", /copilot/i);
refuses("表示率はなぜ低いの?", /理由・予測/);
refuses("来月の表示率は?", /予測/);
refuses("ChatGPT以外の表示率は?", /以外/);
refuses("表示率と応募数を教えて", /./);

// プロンプト・引用元・回答の検索
test("名前が出ていないプロンプト", async () => { const r = await ask("名前が出ていないプロンプトは?"); assert.match(r.text, /3問のうち1問/); assert.deepEqual(r.rows.map((x) => x.label), [QS[1].text]); });
test("競合が出ているプロンプト", async () => { const r = await ask("アオバが出ているプロンプトは?"); assert.match(r.text, /アオバの名前が出ているプロンプトは、3問のうち2問/); });
test("引用元は回数の多い順", async () => { const r = await ask("よく参考にされているサイトは?"); assert.deepEqual(r.rows.map((x) => x.label), ["求人サイトA", "自社採用サイト"]); });
test("引用元の一覧", async () => { assert.deepEqual(table(await ask("引用元のサイトは?")), { "求人サイトA": "2回", "自社採用サイト": "1回" }); });
test("自社のページが参考にされた回数", async () => { assert.deepEqual(table(await ask("自社の引用元は?")), { "自社採用サイト": "1回" }); });
test("確認済みの採用の情報だけを答えにする", async () => { const r = await ask("休日は?"); assert.equal(r.ok, true); assert.equal(r.rows[0].text, "週休2日"); });
test("確認済みの情報がなければ、AIの回答は「正しいとは限らない」と断って見せる", async () => { const r = await ask("初任給はいくら?"); assert.equal(r.ok, false); assert.match(r.text, /確認済みの答えはありません[\s\S]*6件のうち1件[\s\S]*正しいとは限りません/); assert.match(r.rows[0].text, /初任給は 月給20万円/); });
refuses("駐車場はある?", /見つからない/);
refuses("天気は?", /天気/);
refuses("てんちょうはだれ?", /./);

// 応募
answers("応募は何人?", /応募は3人です[\s\S]*これまで/);
answers("12月の応募数は?", /応募は2人です[\s\S]*2026年12月に応募した人/);
answers("千曲店の応募は?", /応募は2人です[\s\S]*ange 千曲店/);
answers("AI経由の応募は何件?", /応募は1人です[\s\S]*AIで知った人/);
answers("ChatGPTから応募した人は?", /応募は1人です[\s\S]*ChatGPTで知った人/);
answers("面接まで進んだ人は何人?", /面接まで進んだ人は2人です[\s\S]*3人のうち/);
answers("11月に応募した人で入社した人は?", /入社まで進んだ人は1人です[\s\S]*1人のうち/);
answers("新卒の応募で辞退した人は?", /辞退は0人です[\s\S]*2人のうち/);
answers("応募は?", /まだ登録されていません/, { applications: async () => [] });
test("応募経路ごと", async () => { assert.deepEqual(table(await ask("応募経路ごとの応募は?")), { Indeed: "2人", "自社サイト": "1人" }); });
refuses("応募者の名前は?", /氏名や連絡先/);
refuses("Instagramの応募は?", /instagram/i);
refuses("入社率は?", /率/);
refuses("辞退していない応募は?", /ではない/);

// 改善タスク・店舗・計測
test("改善タスクは終わっていないものを出す", async () => { const r = await ask("改善タスクは?"); assert.match(r.text, /終わっていない改善タスクは2件/); });
answers("次に何をやればいい?", /終わっていない改善タスクは2件/);
answers("優先度が高いタスクは?", /優先度「高」、終わっていない改善タスクは1件/);
answers("期限切れのタスクは?", /期限を過ぎた、終わっていない改善タスクは1件/);
answers("終わったタスクは何件?", /終わった改善タスクは1件/);
refuses("田中さんのタスクは?", /田中/);
answers("直営店は何店?", /直営店は5店/);
answers("長野市の店舗は?", /長野市の直営店は2店/);
answers("最後の計測はいつ?", /2026年12月28日[\s\S]*3問をChatGPT・Gemini/);
answers("何が聞ける?", /AI表示率/);
refuses("", /質問を入れて/);
refuses("こんにちは", /./);
// 地域の名前は、設定した市町村として読む。まつエクのプロンプトは美容室の地域に混ぜない
const REGIONS = { regions: () => [{ name: "北信", cities: ["長野市", "千曲市"] }], questions: () => QS.concat({ id: "E1", text: "長野市でアイリストなら?", city: "長野市", seg: "eye" }), answers: () => ANSWERS.concat(ans("2026-12", "E1", "ChatGPT", [])) };
answers("北信の表示率は?", /100%\(2\/2回\)[\s\S]*長野市・千曲市/, REGIONS);
refuses("南信の表示率は?", /./, REGIONS);

answers("今月のAI表示率を上司向けにまとめて", /2026年12月の報告[\s\S]*AI表示率は50%\(3\/6回\)[\s\S]*応募は2人[\s\S]*終わったものが1件、残りが2件/);
answers("レポート", /採用目標は36人のうち5人/, { goal: () => ({ target: 36, hired: 5 }) });
refuses("まとめ買いは?", /./);
refuses("求人原稿を上司向けにまとめて", /./);
refuses("上司向けにまとめて", /読み込めていない/, { live: () => false });
answers("次に何をやればいい?", /タスクはありません[\s\S]*名前が出ていないプロンプト/, { tasks: () => [] });
test("次にやることは、期限切れと優先度の順", async () => assert.deepEqual((await ask("次に何をやればいい?")).rows.map((x) => x.label), ["給与の表記をそろえる", "写真を足す"]));
test("競合との差に、差のptを添える", async () => assert.match((await ask("競合との差を教えて")).rows.find((x) => x.label === "シロ美容室").sub, /自社が33pt上/));
const RECRUIT = { recruiting: () => [{ name: "ange 千曲店", roles: ["スタイリスト"] }, { name: "VAN 松本店", roles: ["アイリスト"] }, { name: "ange 中野店", roles: [] }] };
answers("募集中の店は?", /募集中の店は2店/, RECRUIT);
answers("アイリストを募集している店は?", /アイリストを募集中の店は1店/, RECRUIT);
refuses("募集中の店は?", /まだ設定に登録/);
