<?php
declare(strict_types=1);

namespace Aio;

/**
 * 管理画面用のAPI(計測結果は読み取りのみ、応募は登録・更新あり)。HTTPから切り離してあり、テストでは配列で呼ぶ。
 * 認証: セッション(password_verify)。状態を変える操作(ログアウト含む)はCSRFトークン必須。
 * 応答は {ok, data|error} の形にそろえる。内部エラーの詳細は返さない。
 */
final class Api
{
    private const MAX_LOGIN_FAILS = 5;
    private const LOCK_SECONDS = 600;
    private const PAGE_MAX = 100;

    public function __construct(private readonly \PDO $pdo, private readonly string $tenantId, private readonly string $storageDir)
    {
    }

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $body
     * @param array<string,mixed> $session セッション配列(参照渡し)
     * @return array{status:int,body:array<string,mixed>}
     */
    public function handle(string $method, string $path, array $query, array $body, array &$session, string $csrfHeader = '', string $ip = ''): array
    {
        try {
            if ($method === 'POST' && $path === '/login') {
                return $this->login($body, $session, $ip);
            }
            if (empty($session['user'])) {
                return $this->err(401, 'ログインしてください');
            }
            if ($method === 'POST') {
                if (!hash_equals((string)($session['csrf'] ?? ''), $csrfHeader) || $csrfHeader === '') {
                    return $this->err(403, '不正なリクエストです');
                }
                if ($path === '/logout') {
                    $session = [];
                    return $this->ok(['loggedOut' => true]);
                }
                if ($path === '/password') {
                    return $this->changePassword($body, $session);
                }
            }
            if ($method !== 'GET' && $method !== 'POST') {
                return $this->err(405, '許可されていない操作です');
            }
            return match (true) {
                $method === 'GET' && $path === '/me' => $this->ok(['user' => $session['user'], 'csrf' => $session['csrf']]),
                $method === 'GET' && $path === '/months' => $this->months(),
                $method === 'GET' && $path === '/metrics' => $this->metrics($query),
                $method === 'GET' && $path === '/answers' => $this->answers($query),
                $method === 'GET' && $path === '/unknown_urls' => $this->unknownUrls(),
                $method === 'GET' && $path === '/runs' => $this->runs(),
                preg_match('#^/applications(/|$)#', $path) === 1 => $this->applications($method, $path, $query, $body, (string)$session['user']),
                preg_match('#^/tasks(/|$)#', $path) === 1 => $this->tasks($method, $path, $body, (string)$session['user']),
                $method === 'GET' && $path === '/usage' => $this->usage($query),
                default => $this->err(404, '見つかりません'),
            };
        } catch (\InvalidArgumentException $e) {
            return $this->err(400, $e->getMessage());
        } catch (\Throwable $e) {
            error_log('[aio-api] ' . $e->getMessage());
            return $this->err(500, 'サーバーでエラーが起きました');
        }
    }

    /** @param array<string,mixed> $body @param array<string,mixed> $session */
    private function login(array $body, array &$session, string $ip): array
    {
        $loginId = trim((string)($body['login_id'] ?? ''));
        $password = (string)($body['password'] ?? '');
        if ($loginId === '' || $password === '' || strlen($loginId) > 64 || strlen($password) > 200) {
            return $this->err(400, 'IDとパスワードを入力してください');
        }
        $lockFile = $this->storageDir . '/login_' . hash('sha256', $this->tenantId . '|' . $loginId . '|' . $ip) . '.json';
        $state = is_file($lockFile) ? (json_decode((string)file_get_contents($lockFile), true) ?: []) : [];
        if (($state['locked_until'] ?? 0) > time()) {
            return $this->err(429, 'しばらくしてからもう一度お試しください');
        }
        $st = $this->pdo->prepare('SELECT password_hash FROM users WHERE tenant_id=? AND login_id=?');
        $st->execute([$this->tenantId, $loginId]);
        $hash = $st->fetchColumn();
        // ユーザーの有無で処理時間が変わらないよう、常にpassword_verifyを通す
        $valid = password_verify($password, is_string($hash) ? $hash : '$2y$10$y14J/TmTkKgeUuW7E4NvNe98LYR5nw53pxA7k2fsPldZr2VImo39C');
        if (!$valid || !is_string($hash)) {
            $fails = (int)($state['fails'] ?? 0) + 1;
            file_put_contents($lockFile, json_encode(['fails' => $fails, 'locked_until' => $fails >= self::MAX_LOGIN_FAILS ? time() + self::LOCK_SECONDS : 0]), LOCK_EX);
            return $this->err(401, 'IDまたはパスワードが違います');
        }
        @unlink($lockFile);
        $session = ['user' => $loginId, 'csrf' => bin2hex(random_bytes(16))];   // 認証後はセッションIDの再生成を呼び出し側で行う
        $this->audit($loginId, 'login');
        return $this->ok(['user' => $loginId, 'csrf' => $session['csrf'], 'regenerate' => true]);
    }

    /** ログイン中の本人のパスワード変更。現在のパスワードの確認と12文字以上が必要。 @param array<string,mixed> $body @param array<string,mixed> $session */
    private function changePassword(array $body, array $session): array
    {
        $current = (string)($body['current_password'] ?? '');
        $new = (string)($body['new_password'] ?? '');
        if ($current === '' || strlen($current) > 200) {
            return $this->err(400, '現在のパスワードを入力してください');
        }
        if (strlen($new) < 12 || strlen($new) > 200) {
            return $this->err(400, '新しいパスワードは12文字以上にしてください');
        }
        if ($new === $current) {
            return $this->err(400, '現在と違うパスワードにしてください');
        }
        $user = (string)$session['user'];
        $lockFile = $this->storageDir . '/pw_' . hash('sha256', $this->tenantId . '|' . $user) . '.json';
        $state = is_file($lockFile) ? (json_decode((string)file_get_contents($lockFile), true) ?: []) : [];
        if (($state['locked_until'] ?? 0) > time()) {
            return $this->err(429, 'しばらくしてからもう一度お試しください');
        }
        $st = $this->pdo->prepare('SELECT password_hash FROM users WHERE tenant_id=? AND login_id=?');
        $st->execute([$this->tenantId, $user]);
        $hash = $st->fetchColumn();
        if (!is_string($hash) || !password_verify($current, $hash)) {
            $fails = (int)($state['fails'] ?? 0) + 1;
            file_put_contents($lockFile, json_encode(['fails' => $fails, 'locked_until' => $fails >= self::MAX_LOGIN_FAILS ? time() + self::LOCK_SECONDS : 0]), LOCK_EX);
            return $this->err(403, '現在のパスワードが違います');
        }
        @unlink($lockFile);
        $this->pdo->prepare('UPDATE users SET password_hash=? WHERE tenant_id=? AND login_id=?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $this->tenantId, $user]);
        $this->audit($user, 'password_change');
        return $this->ok(['changed' => true]);
    }

    private function months(): array
    {
        $st = $this->pdo->prepare('SELECT DISTINCT run_month FROM metrics_monthly WHERE tenant_id=? ORDER BY run_month DESC');
        $st->execute([$this->tenantId]);
        return $this->ok(['months' => $st->fetchAll(\PDO::FETCH_COLUMN)]);
    }

    /** 指定月と前月の指標(分子・分母つき)。差10pt未満は差なしの判定は画面側で Metrics と同じ規則。 */
    private function metrics(array $q): array
    {
        $month = $this->month($q['month'] ?? null);
        $prev = date('Y-m', (int)strtotime($month . '-01 -1 month'));
        $st = $this->pdo->prepare('SELECT metric, dimension, dim_key, numerator, denominator FROM metrics_monthly WHERE tenant_id=? AND run_month=? ORDER BY metric, dimension, dim_key');
        $rows = static function (\PDOStatement $st, string $m, string $t): array {
            $st->execute([$t, $m]);
            return $st->fetchAll();
        };
        return $this->ok(['month' => $month, 'previous_month' => $prev, 'metrics' => $rows($st, $month, $this->tenantId), 'previous' => $rows($st, $prev, $this->tenantId)]);
    }

    private function answers(array $q): array
    {
        $month = $this->month($q['month'] ?? null);
        $limit = max(1, min(self::PAGE_MAX, (int)($q['limit'] ?? 20)));
        $offset = max(0, (int)($q['offset'] ?? 0));
        $where = 'r.tenant_id=? AND r.run_month=?';
        $params = [$this->tenantId, $month];
        if (!empty($q['engine'])) {
            $where .= ' AND a.engine_id=?';
            $params[] = (string)$q['engine'];
        }
        if (!empty($q['question'])) {
            $where .= ' AND qs.code=?';
            $params[] = (string)$q['question'];
        }
        $sql = "SELECT a.id, qs.code AS question_code, qs.text AS question, a.engine_id, a.attempt, a.body, a.model_version, a.fetched_at
                FROM answers a JOIN runs r ON r.id=a.run_id JOIN questions qs ON qs.id=a.question_id
                WHERE {$where} ORDER BY qs.id, a.engine_id, a.attempt LIMIT {$limit} OFFSET {$offset}";
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $answers = $st->fetchAll();
        foreach ($answers as &$a) {
            $c = $this->pdo->prepare('SELECT url, verdict, media FROM citations WHERE answer_id=?');
            $c->execute([$a['id']]);
            $a['citations'] = $c->fetchAll();
            $j = $this->pdo->prepare('SELECT subject_kind, subject_name, appearance, reason FROM judgements WHERE answer_id=?');
            $j->execute([$a['id']]);
            $a['judgements'] = $j->fetchAll();
        }
        unset($a);
        return $this->ok(['month' => $month, 'limit' => $limit, 'offset' => $offset, 'answers' => $answers]);
    }

    private function unknownUrls(): array
    {
        $st = $this->pdo->prepare("SELECT url, first_seen, seen_count FROM unknown_urls WHERE tenant_id=? AND status='open' ORDER BY seen_count DESC, id LIMIT 200");
        $st->execute([$this->tenantId]);
        return $this->ok(['urls' => $st->fetchAll()]);
    }

    private function runs(): array
    {
        $st = $this->pdo->prepare('SELECT run_month, kind, status, started_at, finished_at, cost_yen, note FROM runs WHERE tenant_id=? ORDER BY run_month DESC LIMIT 24');
        $st->execute([$this->tenantId]);
        return $this->ok(['runs' => $st->fetchAll()]);
    }

    /** @param array<string,mixed> $query @param array<string,mixed> $body */
    private function applications(string $method, string $path, array $query, array $body, string $actor): array
    {
        $data = (new Applications($this->pdo, $this->tenantId))->handle($method, $path, $query, $body, $actor);
        return $data === null ? $this->err(404, '見つかりません') : $this->ok($data);
    }

    /** @param array<string,mixed> $body */
    private function tasks(string $method, string $path, array $body, string $actor): array
    {
        $data = (new Tasks($this->pdo, $this->tenantId))->handle($method, $path, $body, $actor);
        return $data === null ? $this->err(404, '見つかりません') : $this->ok($data);
    }

    /** 月の使用額(用途別の合計と上限)。 */
    private function usage(array $q): array
    {
        $month = (string)($q['month'] ?? date('Y-m'));
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            throw new \InvalidArgumentException('月は YYYY-MM で指定してください');
        }
        $ledger = new Ledger($this->pdo, $this->tenantId);
        $st = $this->pdo->prepare('SELECT monthly_budget_yen FROM tenants WHERE id=?');
        $st->execute([$this->tenantId]);
        $by = $ledger->byPurpose($month);
        return $this->ok([
            'month' => $month,
            'limit_yen' => (int)$st->fetchColumn(),
            'total_yen' => round(array_sum($by), 2),
            'by_purpose' => array_map(static fn (float $y) => round($y, 2), $by),
        ]);
    }

    private function month(mixed $m): string
    {
        $m = (string)($m ?? '');
        if ($m === '') {
            $st = $this->pdo->prepare('SELECT MAX(run_month) FROM metrics_monthly WHERE tenant_id=?');
            $st->execute([$this->tenantId]);
            $m = (string)$st->fetchColumn();
            if ($m === '') {
                throw new \InvalidArgumentException('まだ計測結果がありません');
            }
        }
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) !== 1) {
            throw new \InvalidArgumentException('月は YYYY-MM で指定してください');
        }
        return $m;
    }

    private function audit(string $actor, string $action): void
    {
        $this->pdo->prepare('INSERT INTO audit_log (tenant_id,actor,action) VALUES (?,?,?)')->execute([$this->tenantId, $actor, $action]);
    }

    /** @param array<string,mixed> $data */
    private function ok(array $data): array
    {
        return ['status' => 200, 'body' => ['ok' => true, 'data' => $data]];
    }

    private function err(int $status, string $message): array
    {
        return ['status' => $status, 'body' => ['ok' => false, 'error' => $message]];
    }
}
