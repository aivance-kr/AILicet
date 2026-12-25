<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Seeds\DemoSiteSeeder;
use App\Filters\DemoGuardFilter;
use App\Libraries\DemoAccounts;
use App\Libraries\LicenseSigner;
use Config\Database;
use Config\Demo;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\DemoTestCase;

/**
 * 데모 모드의 경로 차단·열린 화면·예시 데이터·서명키.
 *
 * @internal
 */
final class DemoModeTest extends DemoTestCase
{
    #[DataProvider('provideBlocksPathForEveryAccount')]
    public function testBlocksPathForEveryAccount(string $label, string $method, string $path): void
    {
        $this->loginAs($label);

        $this->request($method, $path)->assertStatus(403);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideBlocksPathForEveryAccount(): iterable
    {
        $paths = [
            'GET'  => ['signup', 'verify', 'admin/accounts', 'admin/accounts/data', 'admin/accounts/new', 'admin/accounts/1/edit'],
            'POST' => ['signup', 'admin/accounts', 'admin/accounts/1'],
        ];

        foreach (['운영자', '대행사', '일반회원'] as $label) {
            foreach ($paths as $method => $list) {
                foreach ($list as $path) {
                    yield "{$label} {$method} {$path}" => [$label, $method, $path];
                }
            }
        }
    }

    #[DataProvider('provideScreensStayOpen')]
    public function testScreensStayOpen(string $label, string $path): void
    {
        $this->loginAs($label);

        $this->request('GET', $path)->assertStatus(200);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideScreensStayOpen(): iterable
    {
        $screens = [
            '운영자' => [
                '/', 'admin', 'admin/members', 'admin/licenses', 'admin/licenses/data', 'admin/licenses/new', 'admin/licenses/1',
                'admin/licenses/1/download', 'admin/products', 'admin/audit-logs', 'admin/inquiries', 'admin/notifications',
            ],
            '대행사'  => ['agency/customers', 'agency/licenses', 'agency/notifications'],
            '일반회원' => ['client/licenses', 'client/support', 'client/profile', 'client/notifications'],
        ];

        foreach ($screens as $label => $paths) {
            foreach ($paths as $path) {
                yield "{$label} {$path}" => [$label, $path];
            }
        }
    }

    public function testGuardPassesOutsideDemoMode(): void
    {
        config(Demo::class)->enabled = false;

        $this->assertNull((new DemoGuardFilter())->before(service('request')));
        $this->request('GET', 'signup')->assertStatus(200);
    }

    public function testBlockedFetchGetsJsonAndPageGetsHtml(): void
    {
        $this->loginAs('운영자');

        $json = $this->request('POST', 'admin/accounts', [], ['Accept' => '*/*']);
        $json->assertStatus(403);
        $body = json_decode((string) $json->response()->getBody(), true);
        $this->assertFalse($body['success']);
        $this->assertSame(DemoGuardFilter::MESSAGE, $body['message']);
        $this->assertNotEmpty($body['csrf']);

        $html = $this->request('GET', 'signup', [], ['Accept' => 'text/html,application/xhtml+xml']);
        $html->assertStatus(403);
        $html->assertSee(DemoGuardFilter::MESSAGE);
    }

    public function testSeederRefusesOutsideDemoMode(): void
    {
        config(Demo::class)->enabled = false;

        $this->expectException(RuntimeException::class);
        Database::seeder()->call(DemoSiteSeeder::class);
    }

    public function testSeederFillsEveryTableOnceOnly(): void
    {
        $expected = [
            'products' => 5, 'product_versions' => 10, 'modules' => 20, 'product_modules' => 20, 'customers' => 9,
            'licenses' => 18, 'customer_license' => 18, 'license_history' => 22, 'inquiries' => 6, 'audit_logs' => 14,
            DemoAccounts::TABLE => 3,
        ];
        $count = static fn (string $table): int => db_connect()->table($table)->countAllResults();

        Database::seeder()->call(DemoSiteSeeder::class);

        foreach ($expected as $table => $rows) {
            $this->assertSame($rows, $count($table), $table);
        }

        // 세 역할의 알림함이 모두 비어 있지 않다
        foreach (Demo::ACCOUNTS as $id => $profile) {
            $inbox = db_connect()->table('notifications')->where('recipient_role', $profile['role']->value);
            if ($id !== 1) {
                $inbox->where('recipient_user_id', $id);
            }
            $this->assertGreaterThan(0, $inbox->countAllResults(), $profile['label']);
        }
    }

    public function testLicenseIsSignedWithKeyDerivedFromDemoKey(): void
    {
        $_ENV['license.ed25519SecretKey'] = 'production-key-must-not-be-read';

        try {
            $file = service('licenseSigner', false)->sign(['host_id' => 'A']);
        } finally {
            unset($_ENV['license.ed25519SecretKey']);
        }

        // 다시 열어도 같은 키라 앞서 발급한 파일이 검증되고, 다른 데모의 키로는 검증되지 않는다
        $this->assertSame('A', LicenseSigner::fromDemoKey(str_repeat('demo-key', 4))->verify($file)['host_id'] ?? null);
        $this->assertNull(LicenseSigner::fromDemoKey(str_repeat('other-ke', 4))->verify($file));
    }

    public function testDemoSignerRefusesMissingKey(): void
    {
        $this->expectException(RuntimeException::class);
        LicenseSigner::fromDemoKey('');
    }
}
