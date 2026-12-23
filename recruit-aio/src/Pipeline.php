<?php
declare(strict_types=1);

namespace Aio;

/**
 * 月次の計測バッチ。再実行しても二重に数えない(月×種類で run は1本、answers は一意キーで冪等)。
 * 月の上限額に達したら停止して通知する。
 */
final class Pipeline
{
    private const MAX_CONSECUTIVE_FAILURES = 5;
    private const RETRIES = 2;

    /** @param list<Engine> $engines */
    public function __construct(
        private readonly \PDO $pdo,
        private readonly string $tenantId,
        private readonly array $engines,
        private readonly AppearanceJudge $judge,
        private readonly CostCalculator $cost,
        private readonly string $judgeModel,
        private readonly Notifier $notifier,
        private readonly UrlClassifier $urls,
        private readonly NameJudge $names,
        private readonly int $attempts = 3,
        private readonly int $sleepMsOnRetry = 2000,
    ) {
    }

    /** @return array{status:string,answers:int,costYen:float} */
    public function runMeasure(string $month, ?int $limitCalls = null): array
    {
        if (preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
            throw new \InvalidArgumentException('月は YYYY-MM で指定してください');
        }
        $tenant = $this->one('SELECT name, monthly_budget_yen, warn_ratio FROM tenants WHERE id=?', [$this->tenantId]);
        $runId = $this->startRun($month);
        $run = $this->one('SELECT status, cost_yen FROM runs WHERE id=?', [$runId]);
        if ($run['status'] === 'done') {
            return ['status' => 'done', 'answers' => $this->countAnswers($runId), 'costYen' => (float)$run['cost_yen']];
        }
        $budget = new Budget((float)$tenant['monthly_budget_yen'], $this->spentInMonth($month), (float)$tenant['warn_ratio']);
        $questions = $this->measureQuestions();
        $calls = 0;
        $failures = 0;
        $lastCallYen = 0.0;

        foreach ($questions as $q) {
            foreach ($this->engines as $engine) {
                for ($attempt = 1; $attempt <= $this->attempts; $attempt++) {
                    if ($this->answerExists($runId, (int)$q['id'], $engine->id(), $attempt)) {
                        continue;
                    }
                    if ($limitCalls !== null && $calls >= $limitCalls) {
                        return $this->finish($runId, 'running', 'limit', $budget);
                    }
                    if (!$budget->canSpend($lastCallYen)) {
                        $this->notifier->notify('月の上限に達したため停止', "{$month} の計測を上限額で停止しました。使用額: " . round($budget->spent()) . '円');
                        return $this->finish($runId, 'stopped_budget', '上限額で停止', $budget);
                    }
                    try {
                        $lastCallYen = $this->collectOne($runId, $q, $engine, $attempt, $tenant['name']);
                        $budget->add($lastCallYen);
                        $failures = 0;
                        $calls++;
                    } catch (\Throwable $e) {
                        $failures++;
                        error_log('[aio] 取得失敗 ' . $q['code'] . '/' . $engine->id() . ': ' . $e->getMessage());
                        if ($failures >= self::MAX_CONSECUTIVE_FAILURES) {
                            $this->notifier->notify('計測が連続失敗', "{$month}: " . $e->getMessage());
                            return $this->finish($runId, 'failed', '連続失敗: ' . mb_substr($e->getMessage(), 0, 150), $budget);
                        }
                    }
                    if ($budget->shouldWarn()) {
                        $this->notifier->notify('月の上限の90%に到達', "{$month}: 使用額 " . round($budget->spent()) . '円');
                    }
                }
            }
        }
        $total = count($questions) * count($this->engines) * $this->attempts;
        if ($this->countAnswers($runId) < $total) {
            return $this->finish($runId, 'failed', '一部の回答が取得できず(再実行で続きから)', $budget);
        }
        $this->aggregate($month, $runId);
        return $this->finish($runId, 'done', null, $budget);
    }

    /** 1回答の取得→保存→判定。保存は1トランザクション。戻り値は費用(円)。 */
    private function collectOne(int $runId, array $q, Engine $engine, int $attempt, string $tenantName): float
    {
        $res = $this->askWithRetry($engine, (string)$q['text']);
        $callYen = $this->cost->yen($engine->model(), $res->inputTokens, $res->outputTokens, $res->searchCalls);

        $hit = $this->names->judge($res->body);
        $subjects = [];
        if ($hit['own']) {
            $subjects[] = $tenantName;
        }
        foreach ($hit['competitors'] as $c) {
            $subjects[] = $c;
        }
        $j = $this->judge->classify((string)$q['text'], $res->body, $subjects);
        $judgeYen = $this->cost->yen($this->judgeModel, $j['inputTokens'], $j['outputTokens']);

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO answers (run_id,question_id,engine_id,attempt,body,model_version,raw_json,cost_yen) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$runId, $q['id'], $engine->id(), $attempt, $res->body, $res->modelVersion, $res->rawJson, $callYen]);
            $answerId = (int)$this->pdo->lastInsertId();
            $this->saveCitations($answerId, $res->citations);
            $this->saveJudgements($answerId, $tenantName, $hit, $j, $judgeYen);
            $this->pdo->prepare('UPDATE runs SET cost_yen = cost_yen + ? WHERE id=?')->execute([$callYen + $judgeYen, $runId]);
            $ledger = new Ledger($this->pdo, $this->tenantId);
            $month = (string)$this->one('SELECT run_month FROM runs WHERE id=?', [$runId])['run_month'];
            $ledger->record($month, 'measure', $engine->id(), $engine->model(), $callYen, $res->inputTokens, $res->outputTokens, $res->searchCalls, $runId);
            $ledger->record($month, 'judge', 'openai', $this->judgeModel, $judgeYen, $j['inputTokens'], $j['outputTokens'], 0, $runId);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return $callYen + $judgeYen;
    }

    private function askWithRetry(Engine $engine, string $question): EngineResult
    {
        $last = null;
        for ($i = 0; $i <= self::RETRIES; $i++) {
            try {
                return $engine->ask($question);
            } catch (\Throwable $e) {
                $last = $e;
                if ($this->sleepMsOnRetry > 0) {
                    usleep($this->sleepMsOnRetry * 1000 * ($i + 1));
                }
            }
        }
        throw $last;
    }

    /** @param list<string> $urls */
    private function saveCitations(int $answerId, array $urls): void
    {
        $ins = $this->pdo->prepare('INSERT INTO citations (answer_id,url,domain,verdict,media) VALUES (?,?,?,?,?)');
        $unk = $this->pdo->prepare('INSERT INTO unknown_urls (tenant_id,url,first_seen) VALUES (?,?,CURDATE()) ON DUPLICATE KEY UPDATE seen_count = seen_count + 1');
        foreach ($urls as $u) {
            $r = $this->urls->classify($u);
            $ins->execute([$answerId, $u, parse_url($u, PHP_URL_HOST) ?: null, $r['verdict'], $r['media']]);
            if ($r['verdict'] === UrlClassifier::UNKNOWN) {
                $unk->execute([$this->tenantId, mb_substr($u, 0, 700)]);   // 捨てずに「不明URLのタスク」へ
            }
        }
    }

    /**
     * @param array{own:bool,fc:bool,ambiguous:bool,competitors:list<string>} $hit
     * @param array{results:array<string,array{appearance:string,reason:string}>} $j
     */
    private function saveJudgements(int $answerId, string $tenantName, array $hit, array $j, float $judgeYen): void
    {
        $ins = $this->pdo->prepare('INSERT INTO judgements (answer_id,subject_kind,subject_name,appearance,reason,method,cost_yen) VALUES (?,?,?,?,?,?,?)');
        $own = $hit['own'] ? ($j['results'][$tenantName] ?? ['appearance' => 'mentioned', 'reason' => '']) : ['appearance' => 'absent', 'reason' => $hit['ambiguous'] ? '店名なしのブランド名のみ(判定不能)' : '名前が出ていない'];
        $ins->execute([$answerId, 'own', $tenantName, $own['appearance'], $own['reason'], $hit['own'] ? 'llm' : 'rule', $judgeYen]);
        foreach ($hit['competitors'] as $c) {
            $r = $j['results'][$c] ?? ['appearance' => 'mentioned', 'reason' => ''];
            $ins->execute([$answerId, 'competitor', $c, $r['appearance'], $r['reason'], 'llm', 0]);
        }
        if ($hit['fc']) {
            $ins->execute([$answerId, 'fc', 'グループのFC', 'mentioned', 'FC店名が出現(自社にも競合にも数えない)', 'rule', 0]);
        }
        if ($hit['ambiguous']) {
            $ins->execute([$answerId, 'fc', '判定不能(店名なしブランド)', 'mentioned', '直営/FCの区別がつかず表示率から外す', 'rule', 0]);
        }
    }

    /** 回答ごとの記録 → Metrics::compute → metrics_monthly(月を置き換え)。 */
    public function aggregate(string $month, int $runId): void
    {
        $rows = $this->pdo->prepare('SELECT a.id, a.engine_id FROM answers a WHERE a.run_id=?');
        $rows->execute([$runId]);
        $records = [];
        foreach ($rows->fetchAll() as $a) {
            $js = $this->pdo->prepare('SELECT subject_kind, subject_name, appearance FROM judgements WHERE answer_id=?');
            $js->execute([$a['id']]);
            $own = 'absent';
            $ambiguous = false;
            $comps = [];
            foreach ($js->fetchAll() as $j) {
                if ($j['subject_kind'] === 'own') {
                    $own = $j['appearance'];
                } elseif ($j['subject_kind'] === 'competitor') {
                    $comps[$j['subject_name']] = $j['appearance'];
                } elseif (str_starts_with($j['subject_name'], '判定不能')) {
                    $ambiguous = true;
                }
            }
            $cs = $this->pdo->prepare('SELECT verdict, media FROM citations WHERE answer_id=?');
            $cs->execute([$a['id']]);
            $records[] = [
                'engine' => $a['engine_id'], 'own' => $own !== 'absent', 'ambiguous' => $ambiguous && $own === 'absent',
                'appearance' => $own, 'citations' => $cs->fetchAll(), 'competitors' => $comps,
            ];
        }
        $this->pdo->beginTransaction();
        $this->pdo->prepare('DELETE FROM metrics_monthly WHERE tenant_id=? AND run_month=? AND metric <> ?')->execute([$this->tenantId, $month, 'fact_match']);
        $ins = $this->pdo->prepare('INSERT INTO metrics_monthly (tenant_id,run_month,metric,dimension,dim_key,numerator,denominator) VALUES (?,?,?,?,?,?,?)');
        foreach (Metrics::compute($records) as $m) {
            $ins->execute([$this->tenantId, $month, $m['metric'], $m['dimension'], $m['dim_key'], $m['numerator'], $m['denominator']]);
        }
        $this->pdo->commit();
    }

    private function startRun(string $month): int
    {
        $this->pdo->prepare("INSERT INTO runs (tenant_id,run_month,kind) VALUES (?,?,'measure') ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)")
            ->execute([$this->tenantId, $month]);
        return (int)$this->pdo->lastInsertId();
    }

    /** @return array{status:string,answers:int,costYen:float} */
    private function finish(int $runId, string $status, ?string $note, Budget $budget): array
    {
        $this->pdo->prepare('UPDATE runs SET status=?, note=?, finished_at=IF(?="running", NULL, NOW()) WHERE id=?')
            ->execute([$status, $note, $status, $runId]);
        return ['status' => $status, 'answers' => $this->countAnswers($runId), 'costYen' => round($budget->spent(), 2)];
    }

    /** @return list<array<string,mixed>> */
    private function measureQuestions(): array
    {
        $st = $this->pdo->prepare("SELECT q.id, q.code, q.text FROM questions q JOIN question_sets s ON s.id=q.set_id WHERE s.tenant_id=? AND s.kind='measure' AND s.version=(SELECT MAX(version) FROM question_sets WHERE tenant_id=? AND kind='measure') ORDER BY q.id");
        $st->execute([$this->tenantId, $this->tenantId]);
        return $st->fetchAll();
    }

    private function answerExists(int $runId, int $qid, string $engine, int $attempt): bool
    {
        $st = $this->pdo->prepare('SELECT 1 FROM answers WHERE run_id=? AND question_id=? AND engine_id=? AND attempt=?');
        $st->execute([$runId, $qid, $engine, $attempt]);
        return (bool)$st->fetchColumn();
    }

    private function countAnswers(int $runId): int
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM answers WHERE run_id=?');
        $st->execute([$runId]);
        return (int)$st->fetchColumn();
    }

    private function spentInMonth(string $month): float
    {
        return (new Ledger($this->pdo, $this->tenantId))->monthTotal($month);   // 計測・判定・チャットの合算
    }

    /** @param list<mixed> $params @return array<string,mixed> */
    private function one(string $sql, array $params): array
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $r = $st->fetch();
        if ($r === false) {
            throw new \RuntimeException('データが見つかりません(seedを流しましたか): ' . $sql);
        }
        return $r;
    }
}
