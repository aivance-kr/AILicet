<?php

declare(strict_types=1);

namespace Tests\Support;

use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

/**
 * 화면의 폼처럼 POST 에 CSRF 토큰을 실어 보내는 feature 테스트 trait.
 *
 * 토큰이 없을 때 막히는지 볼 때만 callWithoutCsrf() 를 쓴다.
 */
trait CsrfFeatureTestTrait
{
    use FeatureTestTrait {
        call as private callWithoutCsrf;
    }

    /**
     * @param array<string, mixed>|null $params
     */
    public function call(string $method, string $path, ?array $params = null): TestResponse
    {
        if ($method === 'POST') {
            $params = ($params ?? []) + [csrf_token() => csrf_hash()];
        }

        return $this->callWithoutCsrf($method, $path, $params);
    }
}
