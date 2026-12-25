<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CsrfFeatureTestTrait;

/**
 * 상태를 바꾸는 요청은 CSRF 토큰이 있어야 한다.
 *
 * @internal
 */
final class CsrfTest extends CIUnitTestCase
{
    use CsrfFeatureTestTrait;

    #[DataProvider('providePostWithoutTokenIsRejected')]
    public function testPostWithoutTokenIsRejected(string $path): void
    {
        $this->expectException(SecurityException::class);

        $this->withSession($this->operator())->callWithoutCsrf('POST', $path, ['question' => '이번 달 발급']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function providePostWithoutTokenIsRejected(): iterable
    {
        foreach (['admin/login', 'signup', 'admin/licenses', 'admin/licenses/1/suspend', 'admin/dashboard/query', 'client/support'] as $path) {
            yield $path => [$path];
        }
    }

    public function testDashboardQueryAcceptsHeaderTokenAndReturnsNextToken(): void
    {
        $token = csrf_hash();

        $result = $this->withSession($this->operator())
            ->withHeaders([csrf_header() => $token, 'Content-Type' => 'application/json'])
            ->withBodyFormat('json')
            ->callWithoutCsrf('POST', 'admin/dashboard/query', ['question' => '']);

        $body = json_decode((string) $result->response()->getBody(), true);
        $this->assertFalse($body['ok']);
        // 다음 질의가 막히지 않도록 바뀐 토큰을 돌려준다
        $this->assertNotSame($token, $body['csrf']);
        $this->assertSame(csrf_hash(), $body['csrf']);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function operator(): array
    {
        return ['authUser' => ['id' => 1, 'name' => '운영자', 'role' => 1, 'aff' => 'ailicet']];
    }
}
