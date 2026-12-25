<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Database\Seeds\DemoSiteSeeder;
use CodeIgniter\Database\BaseConnection;
use Config\Demo;

/**
 * 데모 DB 에 DemoSiteSeeder 가 넣은 예시만 남기는 안전장치. 빈 DB 로 시작하므로 보통은 지울 것이 없다.
 * 새 테이블이 생겨도 새지 않도록, 남길 테이블만 적고 나머지는 모두 비운다.
 *
 * 라이센스·이력 같은 행에는 예시인지 가릴 표시가 없다. 예시가 아닌 고객이 한 명이라도 있으면 다른 DB 의
 * 데이터가 섞인 것으로 보고 전부 비운다. 그러면 기본 데이터 확인에서 걸려 데모가 만들어지지 않는다.
 */
final class DemoSanitizer
{
    /**
     * DemoSiteSeeder 가 채우는 테이블. 하나라도 비어 있으면 빈 화면으로 열린다
     */
    private const array SAMPLE_TABLES = [
        'audit_logs', 'customer_license', 'customers', DemoAccounts::TABLE, 'inquiries', 'license_history', 'licenses',
        'modules', 'notifications', 'product_modules', 'product_versions', 'products',
    ];

    /**
     * @param BaseConnection<object, object> $db
     */
    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * @return list<string> 비운 테이블
     */
    public function run(): array
    {
        $emptied = [];
        $keep    = $this->hasForeignCustomers() ? [] : self::SAMPLE_TABLES;
        $this->db->disableForeignKeyChecks();

        try {
            foreach ($this->db->listTables() as $table) {
                $name = substr((string) $table, strlen($this->db->getPrefix()));
                if ($name !== 'migrations' && ! in_array($name, $keep, true)) {
                    $this->db->table($name)->truncate();
                    $emptied[] = $name;
                }
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }

        return $emptied;
    }

    /**
     * 시더가 조용히 실패하면 빈 화면으로 열리므로 예시와 데모 계정이 있는지 확인한다.
     *
     * @return list<string> 비어 있는 항목
     */
    public function missingReferenceData(): array
    {
        $missing = array_values(array_filter(
            self::SAMPLE_TABLES,
            fn (string $table): bool => ! $this->db->tableExists($table)
                || $this->db->table($table)->countAllResults() === 0,
        ));

        $accounts = new DemoAccounts($this->db);

        foreach (Demo::ACCOUNTS as $id => $profile) {
            if (! $accounts->exists($id)) {
                $missing[] = DemoAccounts::TABLE . "({$profile['label']})";
            }
        }

        return $missing;
    }

    private function hasForeignCustomers(): bool
    {
        return $this->db->table('customers')
            ->notLike('email', DemoSiteSeeder::SAMPLE_DOMAIN, 'before')
            ->countAllResults() > 0;
    }
}
