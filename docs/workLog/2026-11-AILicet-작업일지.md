# 2026년 11월 AILicet 작업일지

- 대상 기간: 2026-11-01 ~ 2026-11-30 (KST)
- 집계: 닫힌 이슈 0건 · 이슈 없는 PR 5건 · 배포 4회
- 생성일: 2026-12-07

## 월간 요약

- 루트를 서비스 소개 페이지로 바꾸고 프로세스·가격정책·도구·SDK 섹션과 SEO·GEO를 적용했습니다.
- pre-push 검증 시점을 PR 전 단계로 옮겼습니다.
- 운영 서버 PHP-FPM 전환에 맞춰 배포 때 OPcache가 갱신되도록 고쳤습니다.

## 일자별 작업

### 2026-11-02 (월)

- **[PR #137]** ✨ feat: 메인 소개 페이지 추가 및 URL의 index.php 제거 — 루트의 로그인 리다이렉트를 소개 페이지로 바꾸고 URL의 index.php 제거 ([링크](https://github.com/aivance-kr/AILicet/pull/137))
- **[PR #139]** ✨ feat: 메인 소개 페이지에 프로세스·가격정책·도구·SDK 섹션 추가 — 소개 페이지에 라이선스 프로세스·가격정책·도구·SDK 섹션 추가 ([링크](https://github.com/aivance-kr/AILicet/pull/139))
- **[PR #141]** ✨ feat: 소개 페이지 SEO·GEO 적용 — 소개 페이지에 메타 태그, JSON-LD, FAQ 적용 ([링크](https://github.com/aivance-kr/AILicet/pull/141))
- **[배포 PR #138]** dev → main 배포
- **[배포 PR #142]** dev → main 배포

### 2026-11-25 (수)

- **[PR #145]** 🔧 chore: pre-push 검증을 PR 전(feature 브랜치 push)으로 변경 — pre-push 검증을 main 외 모든 브랜치 push에서 실행하도록 바꿔, PR 전에 검증이 돌게 함 ([링크](https://github.com/aivance-kr/AILicet/pull/145))
- **[배포 PR #146]** dev → main 배포

### 2026-11-27 (금)

- **[PR #149]** 🐛 fix: 배포 시 PHP-FPM을 리로드해 OPcache 갱신 — 운영 서버의 PHP-FPM 전환에 맞춰 배포 때 PHP-FPM도 리로드해 OPcache를 갱신 ([링크](https://github.com/aivance-kr/AILicet/pull/149))

### 2026-11-28 (토)

- **[배포 PR #150]** dev → main 배포
