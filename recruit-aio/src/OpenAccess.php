<?php
declare(strict_types=1);

namespace Aio;

/**
 * 完成までの間、ツールのログインを省く。config/no_login というファイルがある間だけ効き、消せばログインが戻る。
 * サイト入口のBasic認証を通った人だけが対象。入口の認証が外れているときは、ファイルがあってもログインを求める。
 */
final class OpenAccess
{
    public const USER = 'no-login';

    /**
     * @param array<string,mixed> $session
     * @param array<string,mixed> $server
     * @return array<string,mixed> 次に使うセッション
     */
    public static function apply(array $session, bool $enabled, array $server): array
    {
        $allowed = $enabled && self::passedBasicAuth($server);
        $user = $session['user'] ?? '';
        if ($user === self::USER && !$allowed) {
            return []; // 省略をやめたら、省略で入っていた人もログインし直す
        }
        return $user === '' && $allowed ? ['user' => self::USER, 'csrf' => bin2hex(random_bytes(16))] : $session;
    }

    /** @param array<string,mixed> $server */
    private static function passedBasicAuth(array $server): bool
    {
        // CGIで動くサーバーでは、内部転送のたびに REDIRECT_ が付く。値はすべてApacheが認証後に入れるもの
        foreach (['REMOTE_USER', 'REDIRECT_REMOTE_USER', 'REDIRECT_REDIRECT_REMOTE_USER'] as $key) {
            if (($server[$key] ?? '') !== '') {
                return true;
            }
        }
        return false;
    }
}
