<?php

declare(strict_types=1);

use App\Enums\CustomerType;
use App\Enums\UserRole;
use App\Integrations\AiClient;
use App\Integrations\AiModelTier;
use App\Models\AuditLogModel;
use App\Models\CustomerModel;
use App\Models\LicenseHistoryModel;
use App\Models\LicenseModel;
use App\Models\ProductModel;
use App\Services\DashboardService;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use Tests\Support\DatabaseTestCase;

/**
 * 대시보드 역할별 조회 범위 feature 테스트.
 *
 * 운영자는 전체, 대행사는 하위 고객, 일반회원은 본인 라이선스만 본다.
 * 화면의 목록은 json_encode 로 출력돼 한글이 이스케이프되므로, 이름은 ASCII 로 두고 목록은 파싱해 비교한다.
 *
 * @internal
 */
final class DashboardScopeTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    private const int OPERATOR_USER     = 1;
    private const int AGENCY_USER       = 100;
    private const int OTHER_AGENCY_USER = 200;
    private const int MEMBER_USER       = 300;
    private const int UNMAPPED_USER     = 777;

    private int $productId      = 0;
    private int $agencyId       = 0;
    private int $mineId         = 0;
    private int $siblingId      = 0;
    private int $foreignId      = 0;

    /**
     * 우리 대행사: MineCo(라이선스 1, 회원 300)·SiblingCo(라이선스 1) / 타 대행사: ForeignCo(라이선스 3).
     * 라이선스마다 부정사용 기록 1건, 만료 임박 상태로 심는다.
     */
    protected function setUp(): void
    {
        parent::setUp();
        cache()->clean();

        $this->productId = (int) model(ProductModel::class)->insert([
            'product_code' => 'PT001', 'name' => 'LAB', 'license_type' => 'nodelock', 'is_active' => 1,
        ], true);

        $this->agencyId  = $this->seedCustomer(CustomerType::Agency, 'OurAgency', self::AGENCY_USER);
        $otherAgencyId   = $this->seedCustomer(CustomerType::Agency, 'OtherAgency', self::OTHER_AGENCY_USER);
        $this->mineId    = $this->seedCustomer(CustomerType::Client, 'MineCo', self::MEMBER_USER, $this->agencyId);
        $this->siblingId = $this->seedCustomer(CustomerType::Client, 'SiblingCo', null, $this->agencyId);
        $this->foreignId = $this->seedCustomer(CustomerType::Client, 'ForeignCo', null, $otherAgencyId);

        $this->seedLicense('SN-MINE-1', [$this->mineId]);
        $this->seedLicense('SN-SIBLING-1', [$this->siblingId]);
        foreach ([1, 2, 3] as $n) {
            $this->seedLicense("SN-FOREIGN-{$n}", [$this->foreignId]);
        }
    }

    protected function tearDown(): void
    {
        Services::resetSingle('dashboardService');
        cache()->clean();
        parent::tearDown();
    }

    private function seedCustomer(CustomerType $type, string $company, ?int $userId, ?int $parentId = null): int
    {
        return (int) model(CustomerModel::class)->insert([
            'customer_type' => $type->value, 'user_id' => $userId, 'parent_id' => $parentId,
            'company_name' => $company, 'name' => 'x', 'email' => strtolower($company) . '@n.com', 'is_active' => 1,
        ], true);
    }

    /**
     * @param list<int> $customerIds 연결 순서대로 매핑할 고객
     */
    private function seedLicense(string $serial, array $customerIds): int
    {
        $id = (int) model(LicenseModel::class)->insert([
            'product_id'   => $this->productId,
            'license_type' => 'nodelock',
            'period_code'  => 'period',
            'status'       => 'active',
            'host_id'      => 'H',
            'issue_date'   => date('Y-m-d'),
            'expire_date'  => date('Y-m-d', strtotime('+10 days')),
        ], true);
        foreach ($customerIds as $customerId) {
            db_connect()->table('customer_license')->insert(['customer_id' => $customerId, 'license_id' => $id]);
        }
        model(LicenseHistoryModel::class)->insert(['license_id' => $id, 'type' => 'issue', 'license_sn' => $serial]);
        model(AuditLogModel::class)->insert(['license_id' => $id, 'event_type' => 'illegal_host', 'license_key' => $serial]);

        return $id;
    }

    private function dashboardAs(UserRole $role, int $userId): TestResponse
    {
        $result = $this->withSession(['authUser' => ['id' => $userId, 'name' => 'u', 'role' => $role->value]])->get('admin');
        $result->assertStatus(200);

        return $result;
    }

    /**
     * 목록에 전달된 행.
     *
     * @return list<array<string, string>>
     */
    private function rows(TestResponse $result): array
    {
        $this->assertSame(1, preg_match('/rowData: (\[.*\]),/', (string) $result->response()->getBody(), $m));

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * 통계 카드 값 4종(활성·이번 달 발급·만료 임박·부정사용).
     *
     * @return list<string>
     */
    private function statValues(TestResponse $result): array
    {
        preg_match_all('/<div class="stat__value">(.*?)<\/div>/', (string) $result->response()->getBody(), $m);

        return $m[1];
    }

    /** 이번 달 발급 추이(차트 마지막 값). */
    private function chartThisMonth(TestResponse $result): int
    {
        $this->assertSame(1, preg_match('/data: (\[[\d,]+\]),/', (string) $result->response()->getBody(), $m));
        $values = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);

        return (int) end($values);
    }

    /**
     * @param list<string> $serials
     */
    private function assertScope(TestResponse $result, array $serials, string $listUrl): void
    {
        $count = (string) count($serials);

        $this->assertSame($serials, array_column($this->rows($result), 'sn'));
        $this->assertSame([$count, $count, $count, $count], $this->statValues($result));
        $this->assertSame(count($serials), $this->chartThisMonth($result));
        $this->assertStringContainsString(
            '<a href="' . $listUrl . '" class="btn btn--ghost">전체 보기</a>',
            (string) $result->response()->getBody(),
        );
    }

    public function testOperatorSeesEverything(): void
    {
        $this->assertScope(
            $this->dashboardAs(UserRole::Operator, self::OPERATOR_USER),
            ['SN-FOREIGN-3', 'SN-FOREIGN-2', 'SN-FOREIGN-1', 'SN-SIBLING-1', 'SN-MINE-1'],
            '/admin/licenses',
        );
    }

    public function testAgencySeesOnlyItsCustomers(): void
    {
        $result = $this->dashboardAs(UserRole::Agency, self::AGENCY_USER);

        $this->assertScope($result, ['SN-SIBLING-1', 'SN-MINE-1'], '/agency/licenses');
        $result->assertDontSee('SN-FOREIGN');
        $result->assertDontSee('ForeignCo');
    }

    public function testMemberSeesOnlyOwnLicenses(): void
    {
        $result = $this->dashboardAs(UserRole::Member, self::MEMBER_USER);

        $this->assertScope($result, ['SN-MINE-1'], '/client/licenses');
        $result->assertDontSee('SN-FOREIGN');
        $result->assertDontSee('ForeignCo');
        $result->assertDontSee('SN-SIBLING');
        $result->assertDontSee('SiblingCo');
    }

    public function testUnmappedAccountsSeeNothing(): void
    {
        $this->assertScope($this->dashboardAs(UserRole::Agency, self::UNMAPPED_USER), [], '/agency/licenses');
        $this->assertScope($this->dashboardAs(UserRole::Member, self::UNMAPPED_USER), [], '/client/licenses');
    }

    /** 운영자가 먼저 열어 캐시가 채워져도 다른 역할에 새지 않는다. */
    public function testCachedSummaryIsNotSharedAcrossScopes(): void
    {
        $this->assertCount(5, $this->rows($this->dashboardAs(UserRole::Operator, self::OPERATOR_USER)));
        $this->assertCount(2, $this->rows($this->dashboardAs(UserRole::Agency, self::AGENCY_USER)));
        $this->assertCount(3, $this->rows($this->dashboardAs(UserRole::Agency, self::OTHER_AGENCY_USER)));
        $this->assertCount(1, $this->rows($this->dashboardAs(UserRole::Member, self::MEMBER_USER)));
        $this->assertCount(5, $this->rows($this->dashboardAs(UserRole::Operator, self::OPERATOR_USER)));
    }

    /** 여러 고객에 연결된 라이선스는 범위 안의 고객명만 보인다. */
    public function testSharedLicenseShowsOnlyCustomerInScope(): void
    {
        $this->seedLicense('SN-SHARED-1', [$this->foreignId, $this->siblingId, $this->mineId]);

        $agency = $this->dashboardAs(UserRole::Agency, self::AGENCY_USER);
        $this->assertSame('SiblingCo', $this->rows($agency)[0]['customer']);
        $agency->assertDontSee('ForeignCo');

        $member = $this->dashboardAs(UserRole::Member, self::MEMBER_USER);
        $this->assertSame('MineCo', $this->rows($member)[0]['customer']);
        $member->assertDontSee('ForeignCo');
        $member->assertDontSee('SiblingCo');
    }

    // ── AI 질의 ──

    /** 지표 해석에는 $metric, 요약에는 빈 응답(→ 집계 수치 그대로의 기본 문장)을 주는 AI 로 바꾼다. */
    private function useAiMetric(string $metric): void
    {
        $ai = new class ($metric) implements AiClient {
            public function __construct(private readonly string $metric)
            {
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function complete(AiModelTier $tier, string $system, string $prompt, int $maxTokens = 1024): string
            {
                return $tier === AiModelTier::Reasoning
                    ? '{"metric":"' . $this->metric . '","period":"all_time"}'
                    : '';
            }
        };
        Services::injectMock('dashboardService', new DashboardService($ai));
    }

    /**
     * @return array<string, mixed>
     */
    private function queryAs(UserRole $role, int $userId, string $question): array
    {
        $result = $this->withSession(['authUser' => ['id' => $userId, 'name' => 'u', 'role' => $role->value]])
            ->post('admin/dashboard/query', ['question' => $question, csrf_token() => csrf_hash()]);
        $result->assertStatus(200);

        return json_decode($result->getJSON() ?: '', true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAiQueryIsScopedForEveryMetricCases(): iterable
    {
        yield '활성' => ['active_licenses'];
        yield '발급' => ['issued_licenses'];
        yield '만료 임박' => ['expiring_soon'];
        yield '부정사용' => ['abuse_detected'];
        yield '중지' => ['suspended_licenses'];
        yield '종료' => ['terminated_licenses'];
    }

    /** 같은 질문을 운영자부터 차례로 던져 캐시로도 새지 않는지 함께 본다. */
    #[PHPUnit\Framework\Attributes\DataProvider('provideAiQueryIsScopedForEveryMetricCases')]
    public function testAiQueryIsScopedForEveryMetric(string $metric): void
    {
        $status = match ($metric) {
            'suspended_licenses'  => 'suspended',
            'terminated_licenses' => 'terminated',
            default               => 'active',
        };
        db_connect()->table('licenses')->where('id >', 0)->update(['status' => $status]);
        $this->useAiMetric($metric);

        $this->assertSame(5, $this->queryAs(UserRole::Operator, self::OPERATOR_USER, 'q')['value']);
        $this->assertSame(2, $this->queryAs(UserRole::Agency, self::AGENCY_USER, 'q')['value']);

        $member = $this->queryAs(UserRole::Member, self::MEMBER_USER, 'q');
        $this->assertSame(1, $member['value']);
        $this->assertStringContainsString('1건', $member['insight']);

        $this->assertSame(0, $this->queryAs(UserRole::Agency, self::UNMAPPED_USER, 'q')['value']);
        $this->assertSame(0, $this->queryAs(UserRole::Member, self::UNMAPPED_USER, 'q')['value']);
    }
}
