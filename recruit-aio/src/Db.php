<?php
declare(strict_types=1);

namespace Aio;

final class Db
{
    public static function connect(Config $cfg): \PDO
    {
        $db = $cfg->get('db');
        return new \PDO($db['dsn'], $db['user'], $db['pass'], [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
