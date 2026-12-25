<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Database\Seeds\DemoSiteSeeder;
use App\Integrations\AitesseraClient;
use App\Libraries\DemoAccounts;
use App\Licensing\Storage\LocalLicenseStorage;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\StreamFilterTrait;
use CodeIgniter\Test\TestResponse;
use Config\Database;
use Config\Demo;
use Config\Encryption;
use Config\Services;

/**
 * 데모 모드 공용 베이스. 마이그레이션과 시딩이 무거워 클래스당 한 번만 한다.
 *
 * @internal
 */
abstract class DemoTestCase extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;
    use StreamFilterTrait;

    private static bool $seeded = false;
    protected $migrateOnce      = true;
    protected $refresh          = true;
    protected $namespace;
    protected string $licensePath = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$seeded = false;
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(Demo::class)->enabled   = true;
        config(Encryption::class)->key = str_repeat('demo-key', 4);
        // 예시 라이센스 파일이 개발자의 writable 에 남지 않게 한다
        $this->licensePath = sys_get_temp_dir() . '/licet-demo-test-' . getmypid();
        Services::injectMock('licenseStorage', new LocalLicenseStorage($this->licensePath));

        if (! self::$seeded) {
            Database::seeder()->call(DemoSiteSeeder::class);
            self::$seeded = true;
        }
    }

    protected function tearDown(): void
    {
        config(Demo::class)->enabled   = false;
        config(Encryption::class)->key = '';
        $_SESSION                      = [];
        parent::tearDown();
    }

    /**
     * 앞 요청이 남긴 세션을 이어서 부른다.
     *
     * @param array<string, mixed>  $params
     * @param array<string, string> $headers
     */
    protected function request(string $method, string $path, array $params = [], array $headers = []): TestResponse
    {
        if ($method !== 'GET') {
            $params[csrf_token()] = csrf_hash();
        }

        return $this->withSession()->withHeaders($headers)->call($method, $path, $params);
    }

    /**
     * 데모 계정으로 바로 로그인한다. 발급은 비밀번호 해시가 여러 번 들어 느리므로 발급 자체를 볼 때만 issue() 를 쓴다.
     */
    protected function loginAs(string $label): void
    {
        $id = $this->accountId($label);
        db_connect()->table(DemoAccounts::TABLE)->where('id', $id)->update(['is_active' => 1]);
        $_SESSION = ['authUser' => [
            'id'   => $id,
            'name' => $this->account($label)['email'],
            'role' => Demo::ACCOUNTS[$id]['role']->value,
            'aff'  => AitesseraClient::AFFILIATION,
        ]];
    }

    /**
     * @return array<string, array{path: string, email: string, password: string}> 라벨 => 로그인 주소와 계정
     */
    protected function issue(): array
    {
        $this->resetStreamFilterBuffer();
        command('demo:account issue');
        $count = preg_match_all(
            '/\[(\S+)\]\R로그인: \S+?(admin\/login)\R아이디: (\S+)\R비밀번호: (\S+)/u',
            $this->getStreamFilterBuffer(),
            $matches,
            PREG_SET_ORDER,
        );
        $this->assertSame(3, $count);
        $accounts = [];

        foreach ($matches as $match) {
            $accounts[$match[1]] = ['path' => $match[2], 'email' => $match[3], 'password' => $match[4]];
        }

        return $accounts;
    }

    /**
     * @return array<string, mixed> 계정 테이블의 행
     */
    protected function account(string $label): array
    {
        return (array) db_connect()->table(DemoAccounts::TABLE)->where('id', $this->accountId($label))->get()->getRowArray();
    }

    protected function accountId(string $label): int
    {
        return (int) array_search($label, array_map(static fn (array $row): string => $row['label'], Demo::ACCOUNTS), true);
    }
}
