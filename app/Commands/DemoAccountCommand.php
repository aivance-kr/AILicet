<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\DemoAccounts;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;
use Config\Demo;

/**
 * 개방할 때마다 새 데모 계정을 발급하고, 닫을 때 모두 무효로 만든다.
 * 비밀번호는 한 번만 출력하고 어디에도 저장하지 않는다.
 */
class DemoAccountCommand extends BaseCommand
{
    protected $group       = 'Demo';
    protected $name        = 'demo:account';
    protected $description = '데모 계정을 발급하거나 모두 비활성화합니다.';
    protected $usage       = 'demo:account <issue|revoke>';
    protected $arguments   = ['action' => 'issue: 이전 계정을 끊고 새로 발급, revoke: 모두 비활성화'];

    public function run(array $params)
    {
        if (! config(Demo::class)->enabled) {
            CLI::error('데모 모드(demo.enabled)에서만 실행할 수 있습니다.');

            return EXIT_CONFIG;
        }

        return match ($params[0] ?? '') {
            'issue'  => $this->issue(),
            'revoke' => $this->revoke(),
            default  => $this->fail('issue 또는 revoke 를 지정하세요.', EXIT_USER_INPUT),
        };
    }

    private function issue(): int
    {
        $this->revoke();

        $store    = new DemoAccounts(Database::connect());
        $accounts = [];

        foreach (Demo::ACCOUNTS as $id => $profile) {
            $account = $store->reissue($id);
            if ($account === null) {
                $this->revoke();

                return $this->fail("데모 계정을 발급하지 못했습니다: {$profile['label']}. DemoSiteSeeder 를 먼저 실행했는지 확인하세요.", EXIT_DATABASE);
            }
            $accounts[$profile['label']] = $account;
        }

        CLI::write('데모 계정(지금만 표시)', 'green');

        foreach ($accounts as $label => $account) {
            CLI::write("[{$label}]");
            CLI::write('로그인: ' . site_url(Demo::LOGIN_PATH));
            CLI::write('아이디: ' . $account['email']);
            CLI::write('비밀번호: ' . $account['password']);
        }

        return EXIT_SUCCESS;
    }

    private function revoke(): int
    {
        CLI::write('비활성화한 데모 계정: ' . (new DemoAccounts(Database::connect()))->revokeAll() . '개');

        return EXIT_SUCCESS;
    }

    private function fail(string $message, int $code): int
    {
        CLI::error($message);

        return $code;
    }
}
