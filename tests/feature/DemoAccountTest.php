<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Libraries\DemoAccounts;
use App\Libraries\DemoSanitizer;
use Config\Demo;
use Tests\Support\DemoTestCase;

/**
 * 데모 계정 발급·무효화와 데모 DB 정리.
 *
 * @internal
 */
final class DemoAccountTest extends DemoTestCase
{
    public function testIssuedAccountsLogInAndSeeSamples(): void
    {
        $screens = ['운영자' => 'admin/licenses', '대행사' => 'agency/licenses', '일반회원' => 'client/licenses'];

        foreach ($this->issue() as $label => $account) {
            $_SESSION = [];
            $this->request('POST', $account['path'], $account)->assertRedirectTo('/admin');
            $this->assertSame(['id', 'name', 'role', 'aff'], array_keys(session('authUser')));
            $this->request('GET', $screens[$label])->assertStatus(200);
        }
    }

    public function testWrongPasswordIsRejected(): void
    {
        $account = $this->issue()['운영자'];

        $this->request('POST', 'admin/login', ['password' => 'wrong-password'] + $account)
            ->assertSee('이메일 또는 비밀번호가 올바르지 않습니다.');
        $this->assertNull(session('authUser'));
    }

    public function testReissueReplacesIdAndPasswordButKeepsUser(): void
    {
        $first  = $this->issue();
        $second = $this->issue();

        foreach (['운영자', '대행사', '일반회원'] as $label) {
            $this->assertNotSame($first[$label]['email'], $second[$label]['email']);
            $this->assertNotSame($first[$label]['password'], $second[$label]['password']);
        }

        $_SESSION = [];
        $this->request('POST', 'admin/login', $first['일반회원']);
        $this->assertNull(session('authUser'));
        // 새 아이디에 지난 비밀번호도 통하지 않는다
        $this->request('POST', 'admin/login', ['email' => $second['일반회원']['email'], 'password' => $first['일반회원']['password']]);
        $this->assertNull(session('authUser'));
    }

    public function testSessionFromPreviousOpeningIsLoggedOut(): void
    {
        $this->loginAs('운영자');
        $this->request('GET', 'admin/licenses')->assertStatus(200);

        $this->issue();

        $this->request('GET', 'admin/licenses')->assertRedirectTo('/admin/login');
    }

    public function testRevokeStopsEveryLoginAndOpenSession(): void
    {
        $account = $this->issue()['일반회원'];
        $this->request('POST', 'admin/login', $account);
        $this->request('GET', 'client/licenses')->assertStatus(200);

        command('demo:account revoke');

        $this->request('GET', 'client/licenses')->assertRedirectTo('/admin/login');
        $this->assertSame(0, db_connect()->table(DemoAccounts::TABLE)->where('is_active', 1)->countAllResults());
        $this->request('POST', 'admin/login', $account);
        $this->assertNull(session('authUser'));
    }

    public function testCommandsRefuseOutsideDemoMode(): void
    {
        $this->issue();
        $before                      = $this->account('운영자');
        config(Demo::class)->enabled = false;

        command('demo:account issue');
        command('demo:account revoke');
        command('demo:sanitize');

        $this->assertSame($before, $this->account('운영자'));
    }

    public function testDemoAccountCannotLogInOutsideDemoMode(): void
    {
        $account                     = $this->issue()['운영자'];
        config(Demo::class)->enabled = false;

        $this->request('POST', 'admin/login', $account);

        $this->assertNull(session('authUser'));
    }

    public function testSanitizerKeepsSamplesAndEmptiesTheRest(): void
    {
        $db = db_connect();
        $db->table('logs')->insert(['created_at' => '2026-01-01 00:00:00']);

        $sanitizer = new DemoSanitizer($db);
        $emptied   = $sanitizer->run();

        $this->assertContains('logs', $emptied);
        $this->assertNotContains('migrations', $emptied);
        $this->assertSame([], $sanitizer->missingReferenceData());
    }

    public function testSanitizerEmptiesEverythingWhenRealCustomerIsMixedIn(): void
    {
        $db = db_connect();
        $db->table('customers')->insert([
            'customer_type' => 'client', 'company_name' => '실제 고객', 'name' => '담당자', 'email' => 'real@example.com',
        ]);

        $sanitizer = new DemoSanitizer($db);
        $sanitizer->run();

        $this->assertSame(0, $db->table('customers')->countAllResults());
        $this->assertSame(0, $db->table('licenses')->countAllResults());
        $this->assertContains('licenses', $sanitizer->missingReferenceData());
    }
}
