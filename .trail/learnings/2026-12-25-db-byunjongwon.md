---
title: "데모 사이트는 전용 로그인과 빈 DB, 파생 서명키로 운영과 분리해 연다"
author: Byunjongwon
date: 2026-12-25
branch: feature/demo-docker
cost: { minutes: 1, tokens: 2413 }
id: l-152caf73
scope: repo
status: active
src: agent
touches:
  - docker/compose.demo.yml
  - app/Config/Demo.php
  - app/Libraries/DemoAccounts.php
  - app/Database/Seeds/DemoSiteSeeder.php
  - app/Config/Filters.php
---

## Decided

- 데모에서만 동작하는 로그인을 licet 안에 둔다. 열 때마다 운영자·대행사·일반회원 계정을 하나씩 새로 발급한다. 이유: licet 에는 비밀번호 테이블이 없고 평소 로그인은 AITessera 가 맡으므로, 데모가 다른 서비스에 기대지 않게 한다.
- DB 는 빈 상태에서 마이그레이션과 데모 시더로 채운다. 라이선스 서명키는 데모 전용 암호화 키에서 계산한다. 이유: 다시 열어도 같은 키라 앞서 발급한 라이선스가 계속 검증되고, 운영 서명키가 데모에 들어갈 일이 없다.
- frontapi, 회원가입·계정 관리, AI·Slack 키, Redis 와 배치는 데모에서 뺀다. 이유: frontapi 는 화면이 없고, 계정 관리는 AITessera 없이 동작하지 않으며, Redis 는 frontapi 로그 수집에만 쓴다.
- CSRF 필터는 데모를 외부에 열기 전에 켠다. 운영에도 적용된다.

## Tried and ruled out

- 운영자 계정만 발급: 대행사·일반회원 화면을 보여 줄 수 없기 때문에 뺐다.
- AITessera 데모를 먼저 만들기: 데모 두 개를 늘 같이 열어야 하기 때문에 뺐다.
- 서명키를 따로 만들어 저장: 공용 데모 스크립트를 고쳐야 하고, 이미 등록된 다른 사이트도 다시 시험해야 하기 때문에 뺐다.
- 실제 DB 를 복사해 익명화: 고객 정보와 라이선스 키를 빠짐없이 지워야 하기 때문에 뺐다.
- Redis·배치·frontapi 포함: 별도 이미지와 외부 경로가 필요해 작업이 커지기 때문에 뺐다.

## Watch out

- 서명키를 손으로 확인할 때 env 값의 `hex2bin:` 접두어를 CI4 처럼 먼저 풀어야 한다. 그대로 넣으면 정상 라이선스도 검증에 실패한다.
- 데모 암호화 키를 새로 만들면 앞서 발급한 데모 라이선스는 검증되지 않는다.

In the code: `docker/compose.demo.yml`, `app/Config/Demo.php`, `app/Libraries/DemoAccounts.php`, `app/Database/Seeds/DemoSiteSeeder.php`, `LicenseSigner::fromDemoKey()`, `app/Config/Filters.php`
