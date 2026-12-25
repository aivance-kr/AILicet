<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Integrations\AitesseraClient;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use Config\Database;
use Config\Demo;

/**
 * 데모 모드에서만 쓰는 로그인 계정. 실제 회원은 AITessera 에 있어 이 저장소에는 회원 테이블이 없다.
 * 운영 DB 에 생기지 않도록 마이그레이션이 아니라 데모 시더가 테이블을 만든다.
 */
final class DemoAccounts
{
    public const string TABLE = 'demo_accounts';

    /**
     * 실제로 존재할 수 없는 도메인(RFC 2606)이라 다른 사람의 주소와 겹치지 않는다
     */
    private const string DOMAIN = '@demo.invalid';

    /**
     * @param BaseConnection<object, object> $db
     */
    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * 테이블과 계정 행을 만든다. 발급 전이라 아무도 로그인할 수 없다.
     */
    public function install(): void
    {
        $forge = Database::forge($this->db);
        $forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true],
            'email'         => ['type' => 'VARCHAR', 'constraint' => 190],
            'password_hash' => ['type' => 'VARCHAR', 'constraint' => 255],
            'is_active'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'updated_at'    => ['type' => 'TIMESTAMP', 'null' => true],
        ]);
        $forge->addPrimaryKey('id');
        $forge->addUniqueKey('email');
        $forge->createTable(self::TABLE, true);

        foreach (array_keys(Demo::ACCOUNTS) as $id) {
            if (! $this->exists($id)) {
                $this->db->table(self::TABLE)->insert(['id' => $id] + $this->lockedRow());
            }
        }
    }

    public function exists(int $id): bool
    {
        return $this->db->tableExists(self::TABLE)
            && $this->db->table(self::TABLE)->where('id', $id)->countAllResults() === 1;
    }

    /**
     * 새 아이디와 비밀번호를 준다. 비밀번호는 해시만 저장하므로 반환값으로만 볼 수 있다.
     *
     * @return array{email: string, password: string}|null 계정 행이 없으면 null
     */
    public function reissue(int $id): ?array
    {
        if (! $this->exists($id)) {
            return null;
        }

        $email    = $this->newEmail();
        $password = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $saved    = $this->db->table(self::TABLE)->where('id', $id)->update([
            'email'         => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'is_active'     => 1,
            'updated_at'    => Time::now()->toDateTimeString(),
        ]);

        return $saved ? ['email' => $email, 'password' => $password] : null;
    }

    /**
     * 모든 계정을 끊는다. 열려 있던 로그인도 다음 요청에서 풀린다(DemoSessionFilter).
     */
    public function revokeAll(): int
    {
        if (! $this->db->tableExists(self::TABLE)) {
            return 0;
        }

        $ids = array_column($this->db->table(self::TABLE)->select('id')->get()->getResultArray(), 'id');

        foreach ($ids as $id) {
            $this->db->table(self::TABLE)->where('id', $id)->update($this->lockedRow());
        }

        return count($ids);
    }

    /**
     * 로그인 정보가 맞으면 AITessera 로그인과 같은 모양의 세션 사용자를 준다.
     *
     * @return array{id: int, name: string, role: int, aff: string}|null
     */
    public function authenticate(string $email, string $password): ?array
    {
        $row  = $this->db->table(self::TABLE)->where('email', $email)->where('is_active', 1)->get()->getRowArray();
        $id   = (int) ($row['id'] ?? 0);
        $role = Demo::ACCOUNTS[$id]['role'] ?? null;

        if ($row === null || $role === null || ! password_verify($password, (string) $row['password_hash'])) {
            return null;
        }

        return ['id' => $id, 'name' => (string) $row['email'], 'role' => $role->value, 'aff' => AitesseraClient::AFFILIATION];
    }

    /**
     * 이메일은 발급할 때마다 새로 만들므로, 로그인할 때의 이메일이 그대로면 이번 개방의 로그인이다.
     *
     * @param array<string, mixed> $login 세션의 authUser
     */
    public function isCurrent(array $login): bool
    {
        return $this->db->tableExists(self::TABLE)
            && $this->db->table(self::TABLE)
                ->where('id', (int) ($login['id'] ?? 0))
                ->where('email', (string) ($login['name'] ?? ''))
                ->where('is_active', 1)
                ->countAllResults() === 1;
    }

    /**
     * 아무도 모르는 비밀번호로 잠근 상태. 아이디도 바꿔 지난 로그인 정보가 남지 않게 한다.
     *
     * @return array{email: string, password_hash: string, is_active: int, updated_at: string}
     */
    private function lockedRow(): array
    {
        return [
            'email'         => $this->newEmail(),
            'password_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
            'is_active'     => 0,
            'updated_at'    => Time::now()->toDateTimeString(),
        ];
    }

    private function newEmail(): string
    {
        return 'demo-' . bin2hex(random_bytes(5)) . self::DOMAIN;
    }
}
