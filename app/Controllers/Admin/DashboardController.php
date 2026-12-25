<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseAdminController;
use App\DTO\DashboardScope;
use App\Enums\UserRole;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * 대시보드 — 라이선스 발급·사용 현황 요약.
 *
 * 집계는 DashboardService(집계 쿼리·캐시)에 위임하고, 컨트롤러는 역할별 조회 범위 결정과 렌더만 담당한다.
 */
final class DashboardController extends BaseAdminController
{
    /** 자연어 질의 Rate Limit — 사용자별 분당 허용 횟수. */
    private const int QUERY_RATE_LIMIT = 20;

    public function index(): string
    {
        $summary = service('dashboardService')->summary($this->scope());

        return $this->render('admin/dashboard', [
            'title'      => '대시보드',
            'activeMenu' => 'dashboard',
            'stats'      => $summary['stats'],
            'chart'      => $summary['chart'],
            'rows'       => $summary['rows'],
            'listUrl'    => match ($this->role()) {
                UserRole::Operator => '/admin/licenses',
                UserRole::Agency   => '/agency/licenses',
                UserRole::Member   => '/client/licenses',
            },
        ]);
    }

    /** 로그인 사용자의 역할(adminAuth 필터가 유효한 값임을 보장한다). */
    private function role(): UserRole
    {
        return UserRole::from((int) (session()->get('authUser')['role'] ?? 0));
    }

    /** 역할별 조회 범위. */
    private function scope(): DashboardScope
    {
        return match ($this->role()) {
            UserRole::Operator => DashboardScope::all(),
            UserRole::Agency   => $this->agencyScope(),
            UserRole::Member   => $this->memberScope(),
        };
    }

    /** 대행사 — 하위 고객과 그 라이선스. 회원 정보가 연결되지 않은 계정은 아무것도 보지 못한다. */
    private function agencyScope(): DashboardScope
    {
        $agencies = service('agencyService');
        $agencyId = $agencies->resolveAgencyId($this->authUserId());

        return $agencyId === null
            ? DashboardScope::only([], [])
            : DashboardScope::only($agencies->licenseIds($agencyId), $agencies->customerIds($agencyId));
    }

    /** 일반회원 — 본인과 본인 라이선스. 회원 정보가 연결되지 않은 계정은 아무것도 보지 못한다. */
    private function memberScope(): DashboardScope
    {
        $clients    = service('clientService');
        $customerId = $clients->resolveCustomerId($this->authUserId());

        return $customerId === null
            ? DashboardScope::only([], [])
            : DashboardScope::only($clients->licenseIds($customerId), [$customerId]);
    }

    /**
     * 자연어 질의 — 화이트리스트 집계 + AI 인사이트(JSON).
     *
     * 읽기 전용(상태 변경 없음)이라 POST 본문으로 질문을 받되, AI 호출 비용·부하 방어를 위해
     * 사용자별 Rate Limit 을 적용한다. AI 미설정 시 서비스가 no-op 결과를 돌려준다.
     */
    public function query(): ResponseInterface
    {
        $throttler = service('throttler');
        $bucket    = 'dash-query-' . ($this->authUserId() ?: $this->request->getIPAddress());
        if ($throttler->check(md5($bucket), self::QUERY_RATE_LIMIT, MINUTE) === false) {
            return $this->response->setStatusCode(429)->setJSON([
                'ok'      => false,
                'error'   => 'RATE_LIMITED',
                'insight' => '요청이 많습니다. 잠시 후 다시 시도해 주세요.',
                'csrf'    => csrf_hash(),
            ]);
        }

        $body     = $this->request->getJSON(true);
        $question = is_array($body) && isset($body['question'])
            ? (string) $body['question']
            : (string) ($this->request->getPost('question') ?? '');

        $result = service('dashboardService')->queryInsight($question, $this->scope());

        $status = match ($result['error']) {
            null                 => 200,
            'AI_NOT_CONFIGURED'  => 503,
            'AI_ERROR'           => 502,
            default              => 200, // EMPTY_QUESTION·UNRECOGNIZED 는 정상 응답으로 안내
        };

        return $this->response->setStatusCode($status)->setJSON($result + ['csrf' => csrf_hash()]);
    }
}
