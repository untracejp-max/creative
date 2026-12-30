// データ検索チャット。AIは使わず、画面に出ているのと同じデータを探して答える。
// 読み取れない言葉が1つでもあれば「答えられない」と返す(読み飛ばして、別の質問の答えを出さないため)。
// AioChat.create(ctx).answer(質問) → Promise<{ ok, text, rows, src, href }>。ctx は app.js が用意する(tests/chat.test.js に見本)。
(function (root) {
  "use strict";
  const ROWS = 8, EXCERPTS = 3, EXCERPT = 44;
  const pct = (v) => Math.round(v * 100);
  const squash = (s) => String(s == null ? "" : s).normalize("NFKC").replace(/\s+/g, "").toLowerCase();
  const monthLabel = (m) => m.replace(/^(\d+)-0?(\d+)$/, "$1年$2月");
  const shift = (m, by) => new Date(Date.UTC(+m.slice(0, 4), +m.slice(5) - 1 + by, 1)).toISOString().slice(0, 7);
  const span = (from, to) => { const out = []; for (let m = from; m <= to && out.length < 60; m = shift(m, 1)) out.push(m); return out; };
  const rangeLabel = (ms) => (ms.length === 1 ? monthLabel(ms[0]) : `${monthLabel(ms[0])}〜${monthLabel(ms[ms.length - 1])}`);

  const AI_WORDS = [["ChatGPT", "chatgpt|チャットgpt|gpt"], ["Gemini", "gemini|ジェミニ"], ["Muse", "metaai|muse|ミューズ"]];
  const SEGS = [["new", "新卒|美容学生"], ["mid", "中途"], ["blank", "ブランク|パート"], ["eye", "アイリスト"]];
  const JOBS = [["new", "新卒"], ["mid", "中途"], ["part", "パート"]];
  const STAGES = [["interviewed", "面接"], ["offered", "内定"], ["joined", "入社"], ["retained", "定着"]];
  const OUTCOMES = [["withdrawn", "辞退"], ["rejected", "不採用"], ["left", "退職"]];
  const AI_VIA = ["chatgpt", "gemini", "google_ai", "other_ai"];
  const METRICS = [["first", "1位獲得率|1位獲得|1位の?割合"], ["cite", "自社引用率|引用率"], ["rec", "ai推薦率?|推薦率|推薦|すすめられた(?:割合)?"], ["rate", "ai表示率|表示率|ai表示"]];
  const METRIC_NAME = { rate: "AI表示率", first: "1位獲得率", cite: "自社引用率", rec: "AI推薦" };
  // 並べて見る単位。「店舗ごと」「どのAI」など
  const BY = [["store", "店舗|お店|店"], ["ai", "ai"], ["comp", "競合|他社"], ["month", "月"], ["channel", "経路|応募経路|媒体"], ["via", "きっかけ"], ["job", "区分"]];
  // 保存したデータからは出せないこと
  const BEYOND = /なぜ|なんで|どうして|理由|原因|どうすれば|どうしたら|どうやって|対策|改善案|アドバイス|予測|予想|来月|来年|見込み|作って|書いて|直して|要約|考えて|提案|べき/;
  const NEGATIVE = /以外|除[いくき]|ではな|でな[いく]|じゃな|ていな|てな[いく]|ません|なし|ゼロ/;
  // 意味を変えない言い回し。ここにない言葉が残ったら、読み取れなかったとみなす
  const POLITE = /教えて(?:ください|下さい|くれますか|くれない|ほしい|欲しい)?|知りたい(?:です)?|見せて(?:ください)?|出して(?:ください)?|調べて(?:ください)?|(?:でしょう|です|ます)か|ください|下さい|お願い(?:します)?/g;
  const FILLER = /何(?:件|人|回|問|%|パーセント|個|位|店舗?|つ)|いくつ|いくら|どのくらい|どれくらい|どれぐらい|どの|どこ|どれ|なに|何|合計|全部で|全体|一覧|リスト|件数|人数|回数|数字|割合|結果|状況|現在|今の|いまの|一番|1番|最も|高い|多い|少ない|低い|ランキング|順番|順に?|比較|比べ(?:て|る|ると)|違い|差|推移|ai|美容室|サロン|データ|最新|自社|当社|弊社|名前|それぞれ|ぜんぶ|すべて|全て|書(?:かれ|いて)(?:いる|てる|た|ある)?|言(?:われ|って)(?:いる|てる|た)?|載っ(?:ている|てる|た)/g;
  // ひらがなだけの続きがこれでできていれば、意味を変えない言葉とみなす
  const PARTICLES = /^(?:について|ついて|として|という|ている|ました|でした|だった|くらい|ぐらい|それ|この|その|よく|ですか|です|ます|って|から|まで|より|ある|あった|いる|いた|する|した|だけ|こと|もの|ところ|さん|どう|うち|は|が|の|を|に|で|と|も|へ|や|か|ね|よ|な|う|た|て|だ)*$/;
  // 同じ意味で書かれる言葉(採用の事実を探すときに使う)
  const SYNONYMS = [["給料", "給与", "月給", "初任給", "時給"], ["休み", "休日", "休暇"], ["ボーナス", "賞与"], ["寮", "住宅手当", "家賃補助"], ["駐車場", "車通勤", "車"], ["学費", "奨学金"], ["産休", "育休"]];

  function create(ctx) {
    const no = (text) => ({ ok: false, text });
    const yes = (text, more) => ({ ok: true, text, rows: [], ...more });
    const words = (list) => new RegExp(`(?:${list})`, "g");
    const literal = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");

    // ---------- 質問を読み取る ----------
    function storeWords() {
      const map = new Map(), put = (k, s) => { k = squash(k); if (k.length > 1) map.set(k, new Set([...(map.get(k) || []), s])); };
      ctx.stores().forEach((s) => { const parts = s.name.split(/\s+/); put(s.name, s.name); if (parts.length > 1) { put(parts[parts.length - 1], s.name); put(parts.slice(0, -1).join(""), s.name); } });
      return [...map].map(([k, set]) => [k, [...set]]).sort((a, b) => b[0].length - a[0].length);
    }
    function read(question) {
      const r = { stores: [], comps: [], ais: [], cities: [], regions: [], segs: [], bys: [], months: null, quoted: [], group: false, ambiguous: null };
      let t = squash(question).replace(/[「『"“]([^」』"”]+)[」』"”]/g, (_, w) => { r.quoted.push(w); return " "; });
      // 見つけた言葉は空白に置きかえ、最後に残った言葉を「読み取れなかった」とする
      const take = (re, fn) => { let hit = false; t = t.replace(re, (...m) => { hit = true; if (fn) fn(...m); return " "; }); return hit; };
      r.take = take; r.text = () => t;
      const edge = (k) => new RegExp(`${/^[a-z0-9]/.test(k) ? "(?<![a-z0-9])" : /^[ァ-ヶー]/.test(k) ? "(?<![ァ-ヶー])" : ""}${literal(k)}${/[a-z0-9]$/.test(k) ? "(?![a-z0-9])" : /[ァ-ヶー]$/.test(k) ? "(?![ァ-ヶー])" : ""}`, "g");
      ctx.competitors().flatMap((c) => [c.name, c.short, ...(c.words || [])].filter(Boolean).map((w) => [squash(w), c.name])).sort((a, b) => b[0].length - a[0].length)
        .forEach(([k, name]) => take(edge(k), () => { if (!r.comps.includes(name)) r.comps.push(name); }));
      take(edge(squash(ctx.group)), () => { r.group = true; });
      take(/(?<!その)(?:うち(?=[のはが])|自社(?!サイト|引用|採用|url)|当社|弊社|mugen(?![a-z])|ムゲン(?:グループ)?)/g, () => { r.group = true; });
      storeWords().forEach(([k, names]) => take(edge(k), () => { if (names.length > 1) r.ambiguous = r.ambiguous || names; else if (!r.stores.includes(names[0])) r.stores.push(names[0]); }));
      AI_WORDS.forEach(([name, w]) => take(new RegExp(`(?:${w})(?![a-z])`, "g"), () => { if (!r.ais.includes(name)) r.ais.push(name); }));
      const cities = [...new Set(ctx.stores().map((s) => s.city).concat(ctx.questions().map((q) => q.city)).filter(Boolean))];
      take(new RegExp(literal(squash(ctx.area)), "g"));
      cities.forEach((c) => take(edge(squash(c)), () => { r.cities.push(c); }));
      cities.filter((c) => !ctx.area.startsWith(c.slice(0, -1))).forEach((c) => take(new RegExp(`${literal(c.slice(0, -1))}(?![市県駅])`, "g"), () => { if (!r.cities.includes(c)) r.cities.push(c); }));
      // 地域の名前(市の名前と同じものは、上で市として読んでいる)
      ((ctx.regions && ctx.regions()) || []).forEach((g) => take(edge(squash(g.name.replace(/[((].*$/, ""))), () => { r.regions.push(g); r.cities.push(...g.cities.filter((c) => !r.cities.includes(c))); }));
      readMonths(r, take);
      return r;
    }
    function readMonths(r, take) {
      const now = ctx.today(), got = [];
      const of = (y, m) => { if (y) return `${y}-${String(m).padStart(2, "0")}`; const same = `${now.slice(0, 4)}-${String(m).padStart(2, "0")}`; return same <= now ? same : `${+now.slice(0, 4) - 1}${same.slice(4)}`; }; // 年がなければ、いちばん近い過去の月
      const M = "(?:(20\\d\\d)年)?(1[0-2]|0?[1-9])月(?!給|\\d|末|中旬|上旬|下旬)";
      take(new RegExp(`${M}(?:から|~|〜|-)${M}(?:まで)?`, "g"), (_, y1, m1, y2, m2) => { const to = of(y2, m2), from = of(y1 || (y2 && +m1 <= +m2 ? y2 : ""), m1); got.push(...(from <= to ? span(from, to) : span(to, from))); });
      take(new RegExp(M, "g"), (_, y, m) => got.push(of(y, m)));
      take(/(?:過去|直近|ここ)(\d{1,2})(?:か|ヶ|ケ|カ|ヵ|箇)?月(?:間)?/g, (_, n) => got.push(...span(shift(now, 1 - Math.max(1, +n)), now)));
      take(/今月|当月/g, () => got.push(now));
      take(/先々月/g, () => got.push(shift(now, -2)));
      take(/先月|前月/g, () => { got.push(shift(now, -1)); r.lastMonth = true; });
      take(/今年/g, () => got.push(...span(`${now.slice(0, 4)}-01`, now)));
      take(/去年|昨年|前年/g, () => { r.lastYear = true; const y = +now.slice(0, 4) - 1; got.push(...span(`${y}-01`, `${y}-12`)); });
      take(/(20\d\d)年(?!\d)/g, (_, y) => got.push(...span(`${y}-01`, `${y}-12`)));
      if (take(/全期間|これまで|今まで/g)) r.allTime = true;
      if (got.length) r.months = [...new Set(got)].sort();
    }
    // 読み取れなかった言葉を返す。「取りやすい」のように、漢字に続くひらがなはつないで1語にする
    function leftover(r) {
      const t = r.text().replace(POLITE, " ").replace(FILLER, " ");
      return t.split(/[^ぁ-んァ-ヶー一-龯々〆a-z0-9%]+/).flatMap((part) => {
        const out = []; let joined = false;
        (part.match(/[ぁ-ん]+|[^ぁ-ん]+/g) || []).forEach((w) => {
          const kana = /^[ぁ-ん]/.test(w);
          if (kana && PARTICLES.test(w)) { joined = false; return; }
          if (joined) out[out.length - 1] += w; else out.push(w);
          joined = true;
        });
        return out;
      }).filter((w) => w !== "ー");
    }

    // ---------- 数え方 ----------
    const scopeLabel = (r) => [r.months && rangeLabel(r.months), r.ais.join("・"), r.cities.join("・"), r.segs.map((s) => ctx.segName(s)).join("・")].filter(Boolean).join("、");
    // 計測した月だけを使う。なければ、いま画面で選んでいる期間
    function measured(r) {
      const have = ctx.months();
      if (!have.length || !ctx.live()) return { error: "計測したデータを読み込めていないため、答えられません。" };
      if (r.allTime) return { ms: have };
      if (!r.months) return { ms: ctx.window() };
      const ms = r.months.filter((m) => have.includes(m));
      if (!ms.length) return { error: `${rangeLabel(r.months)}の計測はありません。計測があるのは${rangeLabel(have)}です。` };
      // 頼まれた期間の一部しかないときは、実際に使った月を答えに出す
      return { ms, missing: r.months.length > ms.length };
    }
    const inScope = (r, ms) => { const qs = new Set(ctx.questions().filter((q) => (!r.cities.length || r.cities.includes(q.city)) && (!r.segs.length || r.segs.includes(q.seg)) && r.regions.every((g) => !g.cities.includes(q.city) || r.segs.length || (q.seg === "eye") === (g.seg === "eye"))).map((q) => q.id)); return (a) => ms.includes(a.month) && (!r.ais.length || r.ais.includes(a.ai)) && qs.has(a.q); };
    const answersIn = (r, ms) => ctx.answers().filter(inScope(r, ms));

    function measure(id, r, ms, o) {
      const narrowed = r.cities.length || r.segs.length || r.ais.length > 1;
      if (!narrowed) return ctx.metric(id, ms, { ai: o.ai || r.ais[0] || "", store: o.store || "", comp: o.comp || "" });
      const list = answersIn(o.ai ? { ...r, ais: [o.ai] } : r, ms), name = o.comp || ctx.group;
      const hit = o.store ? (a) => a.stores.includes(o.store) && (id !== "first" || a.mentioned[0] === name) : id === "first" ? (a) => a.mentioned[0] === name : id === "rec" ? (a) => a.stance[name] === "rec" : (a) => a.mentioned.includes(name);
      return { n: list.length, hits: list.filter(hit).length };
    }

    function metricAnswer(id, r) {
      const w = measured(r); if (w.error) return no(w.error);
      if (id === "cite" && (r.stores.length || r.comps.length || r.cities.length || r.segs.length || r.bys.some((b) => b === "store" || b === "comp"))) return no("自社引用率は、会社全体・AI別・月別だけ答えられます。");
      if (id === "rec" && (r.stores.length || r.comps.length || r.bys.some((b) => b === "store" || b === "comp"))) return no("AI推薦は、自社全体・AI別・月別だけ答えられます。");
      const bys = r.bys.filter((b) => b !== "comp" || !r.comps.length);
      if (bys.length > 1 || bys.some((b) => !["store", "ai", "comp", "month"].includes(b))) return no("その分け方では答えられません。店舗・AI・競合・月のどれか1つで聞いてください。");
      const by = bys[0] || (r.months && r.months.length === 2 && w.ms.length === 2 ? "month" : r.ais.length > 1 ? "ai" : "");
      const names = [...(r.group || (!r.stores.length && !r.comps.length) || r.versus ? [{ label: ctx.group }] : []), ...r.stores.map((s) => ({ label: s, store: s })), ...r.comps.map((c) => ({ label: c, comp: c }))];
      const row = (label, o, ms = w.ms) => ({ label, ...measure(id, r, ms, o) });
      let rows;
      if (by && names.length > 1 && !["store", "comp"].includes(by)) return no("1つずつ聞いてください。");
      const one = names[0] || {};
      if (by === "store") rows = ctx.stores().filter((s) => !r.stores.length || r.stores.includes(s.name)).map((s) => row(s.name, { store: s.name }));
      else if (by === "comp") rows = [row(ctx.group, {}), ...ctx.competitors().map((c) => row(c.name, { comp: c.name }))];
      else if (by === "ai") rows = (r.ais.length ? r.ais : ctx.ais()).map((ai) => row(ai, { ...one, ai }));
      else if (by === "month") rows = w.ms.map((m) => row(monthLabel(m), one, [m]));
      else rows = names.map((n) => row(n.label, n));
      if (rows.every((x) => !x.n)) return no("その条件の計測はありません。");
      if (by !== "month") rows.sort((a, b) => (r.asc ? 1 : -1) * ((a.n ? a.hits / a.n : 0) - (b.n ? b.hits / b.n : 0)));
      const cell = (x) => (x.n ? { value: `${pct(x.hits / x.n)}%`, sub: `${x.hits}/${x.n}回` } : { value: "—", sub: "計測なし" });
      const scope = [rangeLabel(w.ms), scopeLabel({ ...r, months: null, ais: by === "ai" ? [] : r.ais })].filter(Boolean).join("、");
      const notes = [w.missing ? "計測のある月だけです。" : "", r.compare && w.ms.length < 2 ? compareNote() : ""].filter(Boolean).join("");
      const more = { src: METRIC_NAME[id], href: "#/dashboard" };
      if (rows.length === 1 && by !== "month") { const c = cell(rows[0]); return yes(`${rows[0].label}の${METRIC_NAME[id]}は${c.value}(${c.sub})です。\n${scope}${notes ? "\n" + notes : ""}`, more); }
      const who = ["ai", "month"].includes(by) ? `${one.label}の` : "";
      const own = by === "comp" && rows.find((x) => x.label === ctx.group), withGap = (x) => (own && own.n && x.n && x !== own ? { ...cell(x), sub: `${cell(x).sub}・${gapLabel(pct(own.hits / own.n) - pct(x.hits / x.n))}` } : cell(x));
      return yes(`${who}${METRIC_NAME[id]}です。\n${scope}${notes ? "\n" + notes : ""}`, { ...more, rows: rows.map((x) => ({ label: x.label, ...withGap(x) })) });
    }
    const gapLabel = (d) => (Math.abs(d) < ctx.noDiff ? "差なし" : d > 0 ? `自社が${d}pt上` : `競合が${-d}pt上`);

    // 上司への報告:決まった形の文に、保存した数字だけを入れる(良し悪しの理由は書かない)
    async function reportAnswer() {
      const w = measured({}); if (w.error) return no(w.error);
      const all = read(""), rate = (id, o = {}) => measure(id, all, w.ms, o), show = (v) => `${pct(v.hits / v.n)}%(${v.hits}/${v.n}回)`;
      const line = (id) => { const v = rate(id); return v.n ? [`・${METRIC_NAME[id]}は${show(v)}`] : []; };
      const rivals = ctx.competitors().map((c) => ({ name: c.name, v: rate("rate", { comp: c.name }) })).filter((x) => x.v.n).sort((a, b) => b.v.hits / b.v.n - a.v.hits / a.v.n);
      const own = rate("rate"), top = rivals[0], ais = ctx.ais().map((ai) => ({ ai, v: rate("rate", { ai }) })).filter((x) => x.v.n);
      const missing = promptAnswer(all, true, false), tasks = ctx.tasks(), apps = await ctx.applications({ from: w.ms[0], to: w.ms[w.ms.length - 1] });
      const goal = ctx.goal && ctx.goal();
      return yes([`${rangeLabel(w.ms)}の報告(案)です。`, "", ...["rate", "first", "cite"].flatMap(line),
        ...(ais.length > 1 ? [`・AI別の表示率は、${ais.map((x) => `${x.ai} ${pct(x.v.hits / x.v.n)}%`).join("、")}`] : []),
        ...(top && own.n ? [`・競合でいちばん多いのは${top.name}の${pct(top.v.hits / top.v.n)}%(${gapLabel(pct(own.hits / own.n) - pct(top.v.hits / top.v.n))})`] : []),
        ...(missing.ok ? [`・${missing.text.split("\n")[0].replace(/。$/, "")}`] : []),
        `・応募は${apps.length}人、入社は${apps.filter((a) => a.joined_on).length}人`,
        ...(goal ? [`・採用目標は${goal.target}人のうち${goal.hired}人まで採用済み`] : []),
        ...(tasks ? [`・改善タスクは、終わったものが${tasks.filter((t) => t.done).length}件、残りが${tasks.filter((t) => !t.done).length}件`] : [])].join("\n"), { src: "AI表示率", href: "#/dashboard" });
    }
    // 次にやること:登録済みの改善タスク。なければ、名前が出ていないプロンプトを見せる
    function nextAnswer(r, f) {
      const PRI = ["高", "中", "低"], a = taskAnswer(r, f);
      if (!a.ok) return a;
      if (a.rows.length) { const at = (t) => [t.due && t.due < f.date ? 0 : 1, PRI.indexOf(t.priority), t.due || "9999"].join("|"); const list = ctx.tasks().filter((t) => !t.done).sort((x, y) => (at(x) < at(y) ? -1 : 1));
        return { ...a, text: `${a.text}\n期限と優先度の順です。`, rows: list.slice(0, 3).map((t) => ({ label: t.title, value: t.due ? `${+t.due.slice(5, 7)}/${+t.due.slice(8, 10)}まで` : t.status, sub: `優先度 ${t.priority}` })), rest: Math.max(0, list.length - 3) }; }
      const p = promptAnswer(r, true, false);
      return p.ok && p.rows.length ? { ...p, text: `終わっていない改善タスクはありません。\n${p.text}` } : a;
    }
    function recruitAnswer(q) {
      const list = (ctx.recruiting && ctx.recruiting()) || [], more = { src: "設定", href: "#/settings" };
      if (!list.length) return no("募集の状況は、まだ設定に登録されていません。");
      const role = ["スタイリスト", "アシスタント", "アイリスト"].filter((x) => q.includes(x)), hit = list.filter((s) => (role.length ? role.every((x) => s.roles.includes(x)) : s.roles.length));
      return yes(`${role.length ? role.join("・") + "を" : ""}募集中の店は${hit.length}店です。`, { ...more, rows: hit.map((s) => ({ label: s.name, value: s.roles.join("・") })) });
    }
    const compareNote = () => `比べられる月の計測はありません(計測は${rangeLabel(ctx.months())})。`;

    function promptAnswer(r, absent, present) {
      const w = measured(r); if (w.error) return no(w.error);
      if (r.comps.length + r.stores.length > 1 || r.bys.length) return no("プロンプトは、自社・店舗・競合のどれか1つで聞いてください。");
      const store = r.stores[0], name = r.comps[0] || ctx.group, by = {};
      answersIn(r, w.ms).forEach((a) => { const c = by[a.q] || (by[a.q] = { n: 0, hits: 0, sum: 0 }), i = store && !a.stores.includes(store) ? -1 : a.mentioned.indexOf(name); c.n++; if (i >= 0) { c.hits++; c.sum += i + 1; } });
      let list = ctx.questions().filter((q) => by[q.id]).map((q) => ({ q, ...by[q.id] })), total = list.length;
      if (!total) return no("その条件の計測はありません。");
      if (absent) list = list.filter((x) => !x.hits); else if (present) list = list.filter((x) => x.hits);
      list.sort((a, b) => (r.asc ? 1 : -1) * (a.hits / a.n - b.hits / b.n) || a.sum / (a.hits || 1) - b.sum / (b.hits || 1));
      const who = store || name, head = absent ? `${who}の名前が出ていないプロンプトは、${total}問のうち${list.length}問です。` : present ? `${who}の名前が出ているプロンプトは、${total}問のうち${list.length}問です。` : `計測したプロンプトは${total}問です。`;
      return yes(`${head}\n${rangeLabel(w.ms)}${scopeLabel({ ...r, months: null }) ? "、" + scopeLabel({ ...r, months: null }) : ""}`, {
        rows: list.slice(0, ROWS).map((x) => ({ label: x.q.text, value: x.hits ? `${x.hits}/${x.n}回` : "0回", sub: x.hits ? `平均${(x.sum / x.hits).toFixed(1)}位` : `${x.n}回中` })), rest: Math.max(0, list.length - ROWS), src: "プロンプト別順位", href: "#/rank",
      });
    }

    function sourceAnswer(r, own, jobSites) {
      const w = measured(r); if (w.error) return no(w.error);
      if (r.stores.length || r.comps.length || r.bys.some((b) => b !== "channel")) return no("引用元は、期間・AI・エリアで絞って聞いてください。");
      const m = {}; let total = 0;
      answersIn(r, w.ms).forEach((a) => a.sources.forEach((s) => { if ((own && !s.own) || (jobSites && s.type !== "media")) return; total++; m[s.name] = (m[s.name] || 0) + 1; }));
      const list = Object.entries(m).sort((a, b) => (r.asc ? a[1] - b[1] : b[1] - a[1])), kind = own ? "自社のページ" : jobSites ? "求人媒体" : "サイト";
      if (!list.length) return yes(`AIが参考にした${kind}は、${rangeLabel(w.ms)}の回答にはありません。`, { src: "引用分析", href: "#/sources" });
      return yes(`AIが参考にした${kind}は${list.length}件、のべ${total}回です。\n${[rangeLabel(w.ms), scopeLabel({ ...r, months: null })].filter(Boolean).join("、")}`, { rows: list.slice(0, ROWS).map(([label, n]) => ({ label, value: `${n}回` })), rest: Math.max(0, list.length - ROWS), src: "引用分析", href: "#/sources" });
    }

    async function applicationAnswer(r, f) {
      if (r.comps.length || r.cities.length) return no("応募は、期間・店舗・区分・経路・きっかけで絞って聞いてください。");
      if (r.bys.length > 1 || r.bys.some((b) => b === "comp")) return no("その分け方では答えられません。");
      const opt = await ctx.applicationOptions();
      const ms = r.months, all = await ctx.applications(ms ? { from: ms[0], to: ms[ms.length - 1] } : {});
      const order = STAGES.map(([k]) => k), reached = (a, k) => order.slice(order.indexOf(k)).some((s) => a[`${s}_on`]);
      const via = r.ais.map((n) => n.toLowerCase());
      if (via.some((v) => !(v in opt.known_via))) return no(`応募の「きっかけ」に${r.ais.join("・")}はありません。`);
      const base = all.filter((a) => (!ms || ms.includes(a.applied_on.slice(0, 7))) && (!r.stores.length || r.stores.includes(a.store_name)) && (!f.jobs.length || f.jobs.includes(a.job_kind)) && (!f.channels.length || f.channels.includes(a.channel))
        && (!f.viaAi || AI_VIA.includes(a.known_via)) && (!via.length || via.includes(a.known_via)));
      const scope = [ms ? `${rangeLabel(ms)}に応募した人` : "これまでに応募した人", ...r.stores, ...f.jobs.map((j) => opt.job_kinds[j]), ...f.channels, f.viaAi ? "AIで知った人" : "", ...r.ais.map((a) => `${a}で知った人`)].filter(Boolean).join("、");
      const more = { src: "応募", href: "#/applications" };
      if (!all.length) return yes(ms ? `${rangeLabel(ms)}の応募は登録されていません。` : "応募はまだ登録されていません。", more);
      const step = f.stages[0] || f.outcomes[0], label = f.stages.length ? opt.stages[step] : f.outcomes.length ? opt.outcomes[step] : "応募";
      if (f.stages.length + f.outcomes.length > 1) return no("面接・内定・入社などは、1つずつ聞いてください。");
      const hit = f.stages.length ? base.filter((a) => reached(a, step)) : f.outcomes.length ? base.filter((a) => a.outcome === step) : base;
      const text = `${label}${f.stages.length ? "まで進んだ人" : ""}は${hit.length}人です。\n${scope}${f.stages.length || f.outcomes.length ? `${base.length}人のうち` : ""}`;
      const key = { store: (a) => a.store_name || "店舗未定", channel: (a) => a.channel, via: (a) => opt.known_via[a.known_via] || "未確認", ai: (a) => (AI_VIA.includes(a.known_via) ? opt.known_via[a.known_via] : "AI以外・未確認"), job: (a) => opt.job_kinds[a.job_kind], month: (a) => monthLabel(a.applied_on.slice(0, 7)) }[r.bys[0]];
      if (!key) return yes(text, more);
      const m = {}; hit.forEach((a) => { m[key(a)] = (m[key(a)] || 0) + 1; });
      const list = Object.entries(m).sort((a, b) => (r.asc ? a[1] - b[1] : b[1] - a[1]));
      return yes(text, { ...more, rows: list.slice(0, ROWS).map(([l, n]) => ({ label: l, value: `${n}人` })), rest: Math.max(0, list.length - ROWS) });
    }

    function taskAnswer(r, f) {
      if (r.months || r.ais.length || r.comps.length || r.cities.length || r.segs.length || r.bys.length) return no("改善タスクは、状態・優先度・店舗で絞って聞いてください。");
      const all = ctx.tasks(); if (!all) return no("改善タスクを読み込めていないため、答えられません。");
      const list = all.filter((t) => (f.status ? (f.status === "done" ? t.done : t.status === f.status) : !t.done) && (!f.pri || t.priority === f.pri) && (!r.stores.length || r.stores.includes(t.store)) && (!f.late || (!t.done && t.due && t.due < f.date)));
      const label = [r.stores.join("・"), f.pri ? `優先度「${f.pri}」` : "", f.late ? "期限を過ぎた" : ""].filter(Boolean).join("、"), st = f.status === "done" ? "終わった" : f.status ? `「${f.status}」の` : "終わっていない";
      return yes(`${label ? label + "、" : ""}${st}改善タスクは${list.length}件です。`, { rows: list.slice(0, ROWS).map((t) => ({ label: t.title, value: t.status, sub: t.store || "全店共通" })), rest: Math.max(0, list.length - ROWS), src: "改善タスク", href: "#/tasks" });
    }

    function storeAnswer(r) {
      const list = ctx.stores().filter((s) => !r.cities.length || r.cities.includes(s.city));
      return yes(`${r.cities.length ? r.cities.join("・") + "の" : ""}直営店は${list.length}店です。`, { rows: list.map((s) => ({ label: s.name, value: s.city })), src: "設定", href: "#/settings" });
    }

    // 言葉で探す:確認済みの採用の事実 → なければ、AIの回答の中
    async function search(r, terms) {
      const same = (w) => SYNONYMS.find((l) => l.some((x) => w === x)) || [w];
      const has = (text, w) => squash(text).includes(w);
      const facts = !r.stores.length && !r.comps.length && !r.cities.length && !r.ais.length && !r.months ? (await ctx.facts()).filter((f) => terms.every((w) => same(w).some((x) => has(`${f.grp} ${f.topic} ${f.value}`, x)))) : [];
      if (facts.length) return yes(`「${terms.join("・")}」で見つかった採用の情報です。`, { rows: facts.slice(0, ROWS).map((f) => ({ label: `${f.grp}・${f.topic}`, text: f.value, sub: `${f.checked_on.replace(/-/g, "/")} 確認` })), rest: Math.max(0, facts.length - ROWS), src: "設定の「採用の情報」", href: "#/settings" });
      const w = measured(r); if (w.error) return no(w.error);
      const pool = answersIn(r, w.ms).filter((a) => r.stores.every((s) => a.stores.includes(s)) && r.comps.every((c) => a.mentioned.includes(c)));
      const list = pool.filter((a) => terms.every((k) => has(a.body, k)));
      const quoted = `「${terms.join("・")}」`;
      if (!list.length) return no(`${quoted}は、いまのデータに見つからないため答えられません。`);
      return { ok: false, text: `${quoted}の確認済みの答えはありません。AIの回答では、${pool.length}件のうち${list.length}件に書かれています(正しいとは限りません)。`,
        rows: list.slice(0, EXCERPTS).map((a) => ({ label: `${a.ai}・${(ctx.questions().find((q) => q.id === a.q) || {}).text || a.q}`, text: excerpt(a.body, terms[0]) })), rest: Math.max(0, list.length - EXCERPTS), src: "回答エクスプローラ", href: "#/answers" };
    }
    function excerpt(body, word) {
      const line = body.normalize("NFKC").replace(/[*#|_`]+/g, " ").replace(/\s+/g, " "), i = line.toLowerCase().search(new RegExp(word.split("").map(literal).join("\\s*")));
      const from = Math.max(0, i - EXCERPT / 2), to = Math.max(0, i) + word.length + EXCERPT;
      return `${from ? "…" : ""}${line.slice(from, to).trim()}${to < line.length ? "…" : ""}`;
    }

    function runAnswer() {
      const have = ctx.months(); if (!have.length || !ctx.live()) return no("計測したデータを読み込めていないため、答えられません。");
      const m = have[have.length - 1], list = ctx.answers().filter((a) => a.month === m);
      return yes(`最後の計測は${ctx.measuredOn().replace(/^(\d+)-0?(\d+)-0?(\d+)$/, "$1年$2月$3日")}です。\n${new Set(list.map((a) => a.q)).size}問を${[...new Set(list.map((a) => a.ai))].join("・")}に聞き、回答は${list.length}件です。`, { src: "回答エクスプローラ", href: "#/answers" });
    }

    const HELP = "次のことを、保存したデータから探して答えます。\n・上司向けのまとめ、次にやること\n・AI表示率、1位獲得率、自社引用率(店舗・AI・競合・月・市ごと)\n・名前が出ている/出ていないプロンプト\n・AIが参考にしたサイト\n・応募と、面接・内定・入社・定着の人数\n・改善タスク\n・確認済みの採用の情報\n・AIの回答に出てくる言葉";

    // ---------- 何を聞かれたかを決める ----------
    async function answer(question) {
      const q = squash(question);
      if (!q) return no("質問を入れてください。");
      if (/何が(?:聞け|できる|分かる|わかる)|何を聞け|使い方|ヘルプ/.test(q)) return yes(HELP);
      if (/^(?:(?:今|当)?月の?)?(?:ai表示率を|結果を|数字を)?(?:上司(?:向け)?(?:に|の|へ)?(?:報告)?(?:を)?)?(?:まとめて?|報告|レポート)(?:を?(?:作って|出して|見せて|教えて))?(?:ください)?$/.test(q.replace(/[。??!!]/g, ""))) return reportAnswer();
      if (/^(?:(?:いま|今)?(?:スタイリスト|アシスタント|アイリスト)?(?:を|の)?)*募集(?:中|して(?:い)?る)(?:の)?(?:店舗?|お店)?(?:は|はどこ|を教えて)?(?:ですか)?$/.test(q.replace(/[。??!!]/g, ""))) return recruitAnswer(q);
      const next = /次(?:に|は)?(?:何|なに)を?(?:や|す)/.test(q);
      if (BEYOND.test(q) && !next) return no("理由・予測・提案・文章づくりは、いまは答えられません。保存したデータにある数字や文章だけを答えます。");
      const r = read(next ? "改善タスク" : question);
      if (r.ambiguous) return no(`どの店ですか。${r.ambiguous.join("、")}があります。`);
      const { take } = r;
      // 「出ていないプロンプト」「終わっていないタスク」だけは、否定の形でも読み取る
      const absent = take(/(?:名前が?|1回も|一度も|どのaiにも)*(?:出て(?:い)?な(?:い|かった)|出な(?:い|かった)|出ていません)/g), present = !absent && take(/(?:名前が)?出(?:ている|てる|た)/g);
      const open = take(/終わって(?:い)?な(?:い|かった)|未完了|残って(?:いる|る)|残りの?/g);
      take(/教えてくれ(?:ない|ません)か?|(?:分|わ)かりません/g);
      if (NEGATIVE.test(r.text())) return no("「〜以外」「〜ではない」の聞き方には、まだ答えられません。");
      r.asc = /低い|少ない|最下位|弱い/.test(r.text()); take(/最下位|弱い|強い/g);
      r.compare = /比べ|比較|推移|前月比|増え|減っ|上が|下が|伸び/.test(r.text());
      if (r.lastMonth && r.compare && r.months.length === 1) r.months = [r.months[0], ctx.today()];
      if (r.lastYear && r.compare) r.months = [shift(ctx.today(), -12), ctx.today()];
      take(/前月比|比(?=[はの]?$)|増え(?:た|ている)?|減っ(?:た|ている)?|上がっ(?:た|ている)?|下がっ(?:た|ている)?|伸び(?:た|ている)?/g);

      const found = {};
      const application = /応募|面接|内定|入社|定着|辞退|不採用|退職|採用(?:人数|数|できた)/.test(r.text());
      BY.forEach(([k, w]) => { if (take(new RegExp(`(?:${w})(?:ごと|毎|別)に?|どの(?:${w})(?!率|表示)`, "g"))) r.bys.push(k); });
      if (/推移/.test(r.text()) && !r.bys.includes("month")) { r.bys.push("month"); if (!r.months) r.allTime = true; }
      if (application) return applicationIntent(r, take);
      METRICS.forEach(([k, w]) => { if (take(words(w))) found[k] = true; });
      const versus = take(/競合|他社|ライバル/g);
      r.versus = versus || (r.comps.length > 0 && (r.compare || /差|違い|比較|比べ/.test(r.text())));
      const task = take(/改善タスク|タスク|やること/g), prompt = take(/プロンプト|質問/g), source = take(/引用元|参考に(?:している|した|されている|される|された|する)?|参照元?|出典|引用(?:され(?:た|ている))?/g);
      const site = take(/サイト|ページ|ソース|url/g), media = take(/求人媒体|求人サイト|媒体/g), body = take(/回答|答え/g);
      const run = take(/最終計測日?|最後の計測日?|計測日|いつ計測|計測(?:した|された)?|測っ(?:た|ている)/g), when = take(/いつ/g);
      const storeList = !r.stores.length && take(/直営店舗?|店舗数|店舗|お店|直営/g);
      SEGS.forEach(([k, w]) => { if (take(words(w))) r.segs.push(k); });
      const metrics = Object.keys(found);
      const kinds = [metrics.length > 0, task, prompt, source || media].filter(Boolean).length;
      const f = task ? taskFilter(take, open) : null;
      const rest = leftover(r).concat(r.quoted);

      if (kinds > 1 || metrics.length > 1) return no("1つずつ聞いてください。");
      const known = () => (rest.length ? no(`「${rest.join("・")}」は、いまのデータでは答えられません。`) : null);
      if (task) return known() || (next ? nextAnswer(r, f) : taskAnswer(r, f));
      if (metrics.length) { if (versus && !r.comps.length) r.bys.push("comp"); if (storeList && !r.bys.length) r.bys.push("store"); return known() || (absent || run && when ? no("聞き方を読み取れませんでした。") : metricAnswer(metrics[0], r)); }
      if (prompt || absent) return known() || promptAnswer(r, absent, present);
      if (source || media || site) return known() || sourceAnswer(r, r.group, media);
      if (rest.length) return search(r, rest);
      if (body && !run && !r.stores.length && !r.comps.length) return no("回答の中から探したい言葉を入れてください。例:「初任給」が書かれた回答");
      if (run || when) return runAnswer();
      if (storeList) return storeAnswer(r);
      if (versus && !r.comps.length) { r.bys.push("comp"); return metricAnswer("rate", r); }
      if (r.stores.length || r.comps.length || r.cities.length || r.ais.length || r.group) return metricAnswer("rate", r);
      return no("聞き方を読み取れませんでした。「何が聞ける?」で、答えられることを見られます。");
    }

    async function applicationIntent(r, take) {
      if (/名前|氏名|連絡先|電話番号|住所|メール/.test(r.text())) return no("応募者の氏名や連絡先は、このツールに登録していないため答えられません。");
      const opt = await ctx.applicationOptions(), f = { stages: [], outcomes: [], jobs: [], channels: [], viaAi: false };
      take(/ai(?:経由|から|で知った)/g, () => { f.viaAi = true; });
      opt.channels.slice().sort((a, b) => b.length - a.length).forEach((c) => { if (c !== "その他") take(new RegExp(literal(squash(c)), "g"), () => f.channels.push(c)); });
      STAGES.forEach(([k, w]) => { if (take(words(w))) f.stages.push(k); });
      OUTCOMES.forEach(([k, w]) => { if (take(words(w))) f.outcomes.push(k); });
      if (take(/採用(?:人数|数|できた)/g)) f.stages.push("joined");
      JOBS.forEach(([k, w]) => { if (take(words(w))) f.jobs.push(k); });
      if (take(/どこから/g)) r.bys.push("channel");
      take(/応募者?数?|進んだ|人数?|経由/g);
      const rest = leftover(r).concat(r.quoted);
      return rest.length ? no(`「${rest.join("・")}」で絞った応募は、答えられません。`) : applicationAnswer(r, f);
    }

    function taskFilter(take, open) {
      const f = { status: "", pri: "", late: false, date: ctx.date() };
      ["未対応", "対応中", "反映待ち"].forEach((s) => { if (take(new RegExp(s, "g"))) f.status = s; });
      if (!open && take(/終わった|完了(?:した)?|済み/g)) f.status = "done";
      take(/優先度?(?:が|の|は)?(高|中|低)い?/g, (_, p) => { f.pri = p; });
      if (take(/期限(?:切れ|が切れた|を?過ぎた)/g)) f.late = true;
      return f;
    }

    return { answer };
  }

  const api = { create };
  if (typeof module === "object" && module.exports) module.exports = api; else root.AioChat = api;
})(typeof window === "undefined" ? globalThis : window);
