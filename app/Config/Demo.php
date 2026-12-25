<?php

declare(strict_types=1);

namespace Config;

use App\Enums\UserRole;
use CodeIgniter\Config\BaseConfig;

/**
 * 닫힌 테스트 사이트를 컨테이너로 잠깐 여는 데모 모드. env `demo.enabled` 로만 켠다.
 */
class Demo extends BaseConfig
{
    /**
     * 데모 계정(키 = 회원 번호). 개방할 때마다 이메일(로그인 아이디)과 비밀번호는 바꾸지만
     * 예시 고객·라이센스가 회원 번호에 묶여 있어 번호는 고정한다.
     */
    public const array ACCOUNTS = [
        1 => ['label' => '운영자', 'role' => UserRole::Operator],
        2 => ['label' => '대행사', 'role' => UserRole::Agency],
        3 => ['label' => '일반회원', 'role' => UserRole::Member],
    ];

    /**
     * 세 역할이 함께 쓰는 로그인 주소
     */
    public const string LOGIN_PATH = 'admin/login';

    public bool $enabled = false;
}
