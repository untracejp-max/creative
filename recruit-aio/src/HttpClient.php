<?php
declare(strict_types=1);

namespace Aio;

/** 外部APIへのHTTP。テストでは差し替える。 */
interface HttpClient
{
    /**
     * @param array<string,string> $headers
     * @return array{status:int,body:string,headers:array<string,string>}
     */
    public function request(string $method, string $url, array $headers = [], ?string $body = null, bool $followRedirects = true, int $timeout = 90): array;
}
