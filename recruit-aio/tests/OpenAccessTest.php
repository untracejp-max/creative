<?php
declare(strict_types=1);

use Aio\OpenAccess;

$basic = ['REMOTE_USER' => 'gate'];
$in = OpenAccess::apply([], true, $basic);
check('入口を通っていれば、ログインなしで入れる', [OpenAccess::USER, 32], [$in['user'], strlen($in['csrf'])]);
check('CGIの内部転送で名前が変わっても入れる', OpenAccess::USER, OpenAccess::apply([], true, ['REDIRECT_REMOTE_USER' => 'gate'])['user']);
check('同じ人のCSRFは変わらない', $in, OpenAccess::apply($in, true, $basic));
check('ファイルがなければログインが要る', [], OpenAccess::apply([], false, $basic));
check('入口の認証がなければログインが要る', [], OpenAccess::apply([], true, []));
check('ブラウザが送れる見出しでは入れない', [], OpenAccess::apply([], true, ['HTTP_REMOTE_USER' => 'x', 'HTTP_AUTHORIZATION' => 'Basic eDp4', 'PHP_AUTH_USER' => 'x']));
check('ファイルを消すと、省略で入っていた人は外れる', [], OpenAccess::apply($in, false, $basic));
$real = ['user' => 'admin', 'csrf' => 'tok'];
check('本物のログインはそのまま', [$real, $real], [OpenAccess::apply($real, true, $basic), OpenAccess::apply($real, false, $basic)]);
