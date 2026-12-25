<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\DTO\FloatingIssueRequest;
use App\DTO\NodeLockIssueRequest;
use App\Libraries\DemoAccounts;
use App\Models\CustomerModel;
use App\Models\LicenseModel;
use App\Models\ModuleModel;
use App\Models\ProductModel;
use App\Models\ProductModuleModel;
use App\Models\ProductVersionModel;
use CodeIgniter\Database\Seeder;
use CodeIgniter\Model;
use Config\Demo;
use RuntimeException;

/**
 * 닫힌 테스트 사이트(데모 컨테이너)의 예시 데이터. 상품·고객·라이센스를 넣고 데모 계정 자리를 만든다.
 * 라이센스는 실제 발급 서비스로 만들어 파일 내려받기와 재발급까지 그대로 동작한다.
 *
 * 개발용 DemoSeeder·SampleDataSeeder 와 달리 데모 모드에서만 돌고, 예시는 한 번만 넣는다.
 */
final class DemoSiteSeeder extends Seeder
{
    /**
     * 예시 고객의 이메일 도메인. DemoSanitizer 가 실제 고객이 섞였는지 가릴 때 쓴다
     */
    public const string SAMPLE_DOMAIN = '@licet.test';

    private const int OPERATOR_ID = 1;

    /**
     * [코드, 이름, 제품군, 유형, 기간정책, 설명, 버전들(마지막이 현재), 모듈들]
     */
    private const array PRODUCTS = [
        ['PT101', 'TESLAB Pro', 'teslab', 'nodelock', 'perpetual', '안면 분석·시뮬레이션 설치형 프로그램', ['3.0', '3.1', '3.2'], ['안면윤곽 분석', '피부 진단', '리프팅 시뮬레이션', '3D 스캔']],
        ['PT102', 'TESLAB Cloud', 'teslab', 'floating', 'perpetual_credit', '병원 간 협진용 클라우드 프로그램', ['3.1', '3.2'], ['클라우드 동기화', '원격 협진', 'AI 리포트', '이미지 아카이브']],
        ['PT201', 'AQUA Analyzer', 'aqua', 'floating', 'period_count', '피부 수분·유분 측정 프로그램', ['2.4', '2.5'], ['수분 측정', '유분 분석', '색소 침착 진단', '모공 분석']],
        ['PT301', 'TMS LAB', 'tms', 'nodelock', 'period', '재활 자극 치료 기록 프로그램', ['1.7', '1.8'], ['근육 자극 매핑', '통증 분석', '재활 트래킹', '세션 리포트']],
        ['PT401', 'DermaScan AI', 'derma', 'floating', 'perpetual_credit', '피부 병변 검출 보조 프로그램', ['1.0'], ['병변 검출', '흑색종 스크리닝', '경과 비교', '위험도 스코어링']],
    ];

    /**
     * [키, 유형, 회원 번호, 소속 대행사 키, 회사명, 담당자]. 회원 번호는 Config\Demo::ACCOUNTS 와 짝이다
     */
    private const array CUSTOMERS = [
        ['medilink', 'agency', 2, null, '메디링크 파트너스', '김대행'],
        ['beauty', 'agency', null, null, '뷰티솔루션즈', '박대행'],
        ['seoulline', 'client', 3, 'medilink', '서울라인의원', '이원장'],
        ['hanbit', 'client', null, 'medilink', '한빛피부과', '정실장'],
        ['daon', 'client', null, 'medilink', '다온재활의학과', '최과장'],
        ['mirae', 'client', null, 'beauty', '미래성형외과', '윤실장'],
        ['purun', 'client', null, 'beauty', '푸른클리닉', '한원장'],
        ['haneul', 'client', null, null, '하늘대학교병원', '오교수'],
        ['raon', 'client', null, null, '라온메디컬', '서팀장'],
    ];

    /**
     * [상품, 고객 키, 며칠 전 발급, 만료까지 남은 날(없으면 null), 발급 뒤 처리]
     */
    private const array LICENSES = [
        ['PT101', 'seoulline', 160, null, 'reissue'],
        ['PT301', 'seoulline', 120, 7, null],
        ['PT201', 'seoulline', 75, 90, null],
        ['PT102', 'seoulline', 20, null, null],
        ['PT101', 'medilink', 150, null, null],
        ['PT102', 'medilink', 60, null, null],
        ['PT201', 'hanbit', 140, 12, null],
        ['PT401', 'hanbit', 45, null, null],
        ['PT301', 'daon', 130, -5, 'terminate'],
        ['PT301', 'daon', 4, 361, null],
        ['PT101', 'mirae', 95, null, 'suspend'],
        ['PT401', 'mirae', 35, null, null],
        ['PT201', 'purun', 100, 200, 'suspend'],
        ['PT102', 'purun', 10, null, null],
        ['PT401', 'haneul', 70, null, null],
        ['PT301', 'haneul', 30, 335, null],
        ['PT101', 'raon', 2, null, null],
        ['PT201', 'raon', 1, 30, null],
    ];

    /**
     * [고객 키, 며칠 전, 상태, 제목, 내용, 답변]
     */
    private const array INQUIRIES = [
        ['seoulline', 1, 'open', 'PC 교체 후 재발급 문의', '진료실 PC 를 교체했습니다. 새 PC 에서 쓰려면 어떻게 해야 하나요?', null],
        ['seoulline', 18, 'answered', '모듈 추가 비용이 궁금합니다', '리프팅 시뮬레이션 모듈을 추가하고 싶습니다.', '모듈 추가는 재발급으로 처리됩니다. 견적서를 담당자 메일로 보내 드렸습니다.'],
        ['hanbit', 3, 'open', '라이센스 만료일 연장 요청', '이번 달에 만료되는 라이센스를 1년 연장하고 싶습니다.', null],
        ['daon', 26, 'closed', '설치 파일을 다시 받고 싶습니다', '라이센스 파일을 분실했습니다.', '라이센스 화면에서 다시 내려받을 수 있습니다.'],
        ['mirae', 9, 'answered', '정지된 라이센스 확인 부탁드립니다', '프로그램 실행 시 정지 안내가 나옵니다.', '계약 확인을 위해 잠시 정지했습니다. 확인되는 대로 해제하겠습니다.'],
        ['haneul', 5, 'open', '동시 접속 수 문의', '교육실에서 여러 명이 함께 쓸 수 있나요?', null],
    ];

    public function run(): void
    {
        if (! config(Demo::class)->enabled) {
            throw new RuntimeException('데모 모드(demo.enabled)에서만 실행할 수 있습니다.');
        }

        $this->setSilent(true);
        // 테이블 생성은 트랜잭션을 끝내 버리므로 먼저 한다
        (new DemoAccounts($this->db))->install();

        // 데모에서 고친 내용을 다시 열 때 덮어쓰지 않는다
        if ($this->db->table('products')->countAllResults() > 0) {
            return;
        }

        $this->db->transException(true)->transStart();
        $products  = $this->seedProducts();
        $customers = $this->seedCustomers();
        $licenses  = $this->seedLicenses($products, $customers);
        $this->seedInquiries($customers);
        $this->seedAuditLogs($licenses);
        $this->seedNotifications($licenses);
        $this->db->transComplete();
    }

    /**
     * @return array<string, array{id: int, type: string, period: string, version: string, modules: list<string>}> 상품 코드 => 발급에 쓸 정보
     */
    private function seedProducts(): array
    {
        $products = [];
        $sequence = 0;

        foreach (self::PRODUCTS as [$code, $name, $family, $type, $period, $description, $versions, $moduleNames]) {
            $current = $versions[count($versions) - 1];
            $id      = $this->insert(ProductModel::class, [
                'product_code' => $code, 'name' => $name, 'description' => $description, 'product_family' => $family,
                'license_type' => $type, 'version' => $current, 'period_code' => $period, 'is_active' => 1,
            ]);

            foreach ($versions as $version) {
                $this->insert(ProductVersionModel::class, ['product_id' => $id, 'version' => $version, 'is_active' => 1]);
            }

            $codes = [];

            foreach ($moduleNames as $moduleName) {
                $moduleCode = sprintf('MD%03d', ++$sequence);
                // product_modules 는 모듈 마스터 번호가 없으면 조용히 저장되지 않는다
                $moduleId = $this->insert(ModuleModel::class, ['code' => $moduleCode, 'name' => $moduleName, 'is_active' => 1]);
                $this->insert(ProductModuleModel::class, [
                    'product_id' => $id, 'module_id' => $moduleId, 'code' => $moduleCode, 'name' => $moduleName,
                ]);
                $codes[] = $moduleCode;
            }

            $this->backdate('products', $id, 200);
            $products[$code] = ['id' => $id, 'type' => $type, 'period' => $period, 'version' => $current, 'modules' => $codes];
        }

        return $products;
    }

    /**
     * @return array<string, array{id: int, company: string, name: string, phone: string, email: string}> 고객 키 => 고객
     */
    private function seedCustomers(): array
    {
        $customers = [];

        foreach (self::CUSTOMERS as $index => [$key, $type, $userId, $parentKey, $company, $name]) {
            $email = $key . self::SAMPLE_DOMAIN;
            $phone = sprintf('02-000-%04d', $index + 1);
            $id    = $this->insert(CustomerModel::class, [
                'customer_type' => $type, 'user_id' => $userId, 'parent_id' => $customers[$parentKey]['id'] ?? null,
                'company_name'  => $company, 'name' => $name, 'email' => $email, 'phone' => $phone, 'is_active' => 1,
            ]);
            $this->backdate('customers', $id, 190 - $index * 3);
            $customers[$key] = ['id' => $id, 'company' => $company, 'name' => $name, 'phone' => $phone, 'email' => $email];
        }

        return $customers;
    }

    /**
     * @param array<string, array{id: int, type: string, period: string, version: string, modules: list<string>}> $products
     * @param array<string, array{id: int, company: string, name: string, phone: string, email: string}>          $customers
     *
     * @return list<array{id: int, key: string, host: ?string, days: ?int, action: ?string, ago: int}>
     */
    private function seedLicenses(array $products, array $customers): array
    {
        $licenses = [];

        foreach (self::LICENSES as $index => [$code, $customerKey, $ago, $days, $action]) {
            $product  = $products[$code];
            $customer = $customers[$customerKey];
            $expire   = $days === null ? null : $this->day($days);
            $limits   = match ($product['period']) {
                'period_count'     => ['count' => 100],
                'perpetual_credit' => ['credit' => 500],
                default            => [],
            };
            $modules = array_slice($product['modules'], 0, 2 + $index % 3);
            $host    = null;

            if ($product['type'] === 'nodelock') {
                $host   = $this->hostId("demo-host-{$index}");
                $issued = service('nodeLockLicenseService')->issue(new NodeLockIssueRequest(
                    productId: $product['id'],
                    hostId: $host,
                    periodCode: $product['period'],
                    issuedBy: self::OPERATOR_ID,
                    version: $product['version'],
                    expireDate: $expire,
                    supportEndDate: $expire,
                    modules: $modules,
                    customerId: $customer['id'],
                    companyName: $customer['company'],
                    chargeName: $customer['name'],
                    chargePhone: $customer['phone'],
                    chargeEmail: $customer['email'],
                    limits: $limits,
                ));
            } else {
                $issued = service('floatingLicenseService')->issue(new FloatingIssueRequest(
                    productId: $product['id'],
                    periodCode: $product['period'],
                    issuedBy: self::OPERATOR_ID,
                    version: $product['version'],
                    expireDate: $expire,
                    supportEndDate: $expire,
                    modules: $modules,
                    customerId: $customer['id'],
                    limits: $limits,
                ));
            }

            $id  = (int) $issued['license_id'];
            $key = (string) $issued['license_key'];
            $this->backdateLicense($id, $ago);
            $key        = $this->applyAction($id, $key, $action, $ago);
            $licenses[] = ['id' => $id, 'key' => $key, 'host' => $host, 'days' => $days, 'action' => $action, 'ago' => $ago];
        }

        return $licenses;
    }

    /**
     * 발급 뒤 정지·종료·재발급을 실제 서비스로 처리해 이력까지 남긴다.
     *
     * @return string 지금 쓰는 관리키
     */
    private function applyAction(int $id, string $key, ?string $action, int $ago): string
    {
        $lifecycle = service('licenseLifecycleService');

        match ($action) {
            'suspend'   => $lifecycle->suspend($id, self::OPERATOR_ID, '계약 확인을 위한 일시 정지'),
            'terminate' => $lifecycle->terminate($id, self::OPERATOR_ID, '기간 만료'),
            'reissue'   => $key = $lifecycle->reissue($id, self::OPERATOR_ID, null, '프로그램 재설치'),
            default     => null,
        };

        if ($action !== null) {
            // 처음 발급 이력은 이미 옮겼으므로 방금 생긴 마지막 이력만 옮긴다
            $last = $this->db->table('license_history')->selectMax('id')->where('license_id', $id)->get()->getRowArray();
            $this->backdate('license_history', (int) ($last['id'] ?? 0), $action === 'terminate' ? 5 : intdiv($ago, 3));
        }

        return $key;
    }

    /**
     * 발급 서비스는 늘 오늘 날짜로 발급한다. 대시보드의 월별 차트가 채워지도록 DB 의 발급일만 옮긴다.
     */
    private function backdateLicense(int $id, int $ago): void
    {
        model(LicenseModel::class)->update($id, ['issue_date' => $this->day(-$ago)]);
        $this->backdate('licenses', $id, $ago);

        foreach (['license_history', 'customer_license'] as $table) {
            $this->db->table($table)->where('license_id', $id)->update(['created_at' => $this->moment($ago)]);
        }
    }

    /**
     * @param array<string, array{id: int, company: string, name: string, phone: string, email: string}> $customers
     */
    private function seedInquiries(array $customers): void
    {
        foreach (self::INQUIRIES as [$customerKey, $ago, $status, $subject, $content, $reply]) {
            $this->db->table('inquiries')->insert([
                'customer_id' => $customers[$customerKey]['id'],
                'email'       => $customers[$customerKey]['email'],
                'subject'     => $subject,
                'content'     => $content,
                'status'      => $status,
                'reply'       => $reply,
                'replied_at'  => $reply === null ? null : $this->moment($ago - 1),
                'created_at'  => $this->moment($ago),
                'updated_at'  => $this->moment($reply === null ? $ago : $ago - 1),
            ]);
        }
    }

    /**
     * 최근 두 달에 걸친 감사 로그. 라이센스를 발급하기 전 날짜로는 남기지 않는다.
     *
     * @param list<array{id: int, key: string, host: ?string, days: ?int, action: ?string, ago: int}> $licenses
     */
    private function seedAuditLogs(array $licenses): void
    {
        // [이벤트, 라이센스 순번, 며칠 전, 설명]
        $rows = [
            ['illegal_host', 0, 1, '등록 호스트와 사용 호스트 불일치'],
            ['usage_over_limit', 2, 2, '월 사용 횟수 초과'],
            ['duplicate_activation', 3, 4, '플로팅 이중 활성화 시도'],
            ['expired_use', 8, 4, '만료된 라이센스 사용 시도'],
            ['revoked_key_use', 0, 6, '재발급 후 폐기된 키 사용'],
            ['illegal_host', 4, 8, '등록 호스트와 사용 호스트 불일치'],
            ['usage_over_limit', 7, 11, '크레딧 초과 사용 시도'],
            ['duplicate_activation', 11, 15, '플로팅 이중 활성화 시도'],
            ['illegal_host', 10, 21, '등록 호스트와 사용 호스트 불일치'],
            ['usage_over_limit', 6, 27, '월 사용 횟수 초과'],
            ['duplicate_activation', 5, 33, '플로팅 이중 활성화 시도'],
            ['illegal_host', 1, 38, '등록 호스트와 사용 호스트 불일치'],
            ['usage_over_limit', 14, 44, '크레딧 초과 사용 시도'],
            ['revoked_key_use', 0, 52, '재발급 후 폐기된 키 사용'],
        ];

        foreach ($rows as $index => [$event, $position, $ago, $message]) {
            $license = $licenses[$position];
            $host    = $license['host'] ?? $this->hostId("demo-client-{$position}");
            $this->db->table('audit_logs')->insert([
                'license_id'     => $license['id'],
                'event_type'     => $event,
                'host_id'        => $host,
                'client_host_id' => $event === 'illegal_host' ? $this->hostId("demo-intruder-{$index}") : $host,
                'license_key'    => $license['key'],
                // 문서용으로 예약된 주소(RFC 5737)
                'ip'         => '192.0.2.' . ($index + 10),
                'detail'     => json_encode(['message' => $message], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'created_at' => $this->moment($ago),
            ]);
        }
    }

    /**
     * @param list<array{id: int, key: string, host: ?string, days: ?int, action: ?string, ago: int}> $licenses
     */
    private function seedNotifications(array $licenses): void
    {
        $service  = service('notificationService');
        $expiring = [];

        foreach ($licenses as $license) {
            if ($license['days'] === null || $license['days'] < 0 || $license['days'] > 15) {
                continue;
            }
            $row        = (array) model(LicenseModel::class)->find($license['id']);
            $expiring[] = $row;
            $service->notifyLicenseExpiring($row, $license['days']);
        }

        $service->notifyExpiringSummaryToOperators(15, $expiring);
        $service->notifyLicenseExpired(array_column(
            array_filter($licenses, static fn (array $license): bool => $license['action'] === 'terminate'),
            'id',
        ));
    }

    /**
     * 모델 검증에 걸리면 false 만 돌아와 빈 화면으로 열리므로 바로 멈춘다.
     *
     * @param class-string<Model>  $model
     * @param array<string, mixed> $row
     */
    private function insert(string $model, array $row): int
    {
        $instance = new $model();
        $id       = $instance->insert($row, true);
        if ($id === false) {
            throw new RuntimeException("예시를 넣지 못했습니다({$model}): " . implode(' ', $instance->errors()));
        }

        return (int) $id;
    }

    private function backdate(string $table, int $id, int $ago): void
    {
        $moment = $this->moment($ago);
        $row    = ['created_at' => $moment];
        if ($this->db->fieldExists('updated_at', $table)) {
            $row['updated_at'] = $moment;
        }
        $this->db->table($table)->where('id', $id)->update($row);
    }

    private function hostId(string $seed): string
    {
        return implode('-', str_split(strtoupper(substr(hash('sha256', $seed), 0, 16)), 4));
    }

    private function day(int $offset): string
    {
        return date('Y-m-d', strtotime(sprintf('%+d days', $offset)));
    }

    private function moment(int $ago): string
    {
        return date('Y-m-d H:i:s', strtotime("-{$ago} days"));
    }
}
