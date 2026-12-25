<?php

declare(strict_types=1);

namespace App\DTO;

/**
 * 대시보드 조회 범위.
 *
 * null 은 제한 없음(운영자), 빈 목록은 볼 수 있는 데이터가 없음을 뜻한다.
 */
final readonly class DashboardScope
{
    /**
     * @param list<int>|null $licenseIds  조회할 수 있는 라이선스 id
     * @param list<int>|null $customerIds 이름을 볼 수 있는 고객 id
     */
    private function __construct(
        public ?array $licenseIds,
        public ?array $customerIds,
    ) {
    }

    /** 전체 조회(운영자 전용). */
    public static function all(): self
    {
        return new self(null, null);
    }

    /**
     * 지정한 라이선스·고객으로 제한.
     *
     * @param list<int> $licenseIds
     * @param list<int> $customerIds
     */
    public static function only(array $licenseIds, array $customerIds): self
    {
        sort($licenseIds);
        sort($customerIds);

        return new self($licenseIds, $customerIds);
    }

    /** 범위가 다르면 달라지는 캐시 키 조각. 소속·소유가 바뀌면 키도 함께 바뀐다. */
    public function cacheKey(): string
    {
        return $this->licenseIds === null
            ? 'all'
            : md5((string) json_encode([$this->licenseIds, $this->customerIds]));
    }
}
