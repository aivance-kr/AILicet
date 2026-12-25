<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\DemoAccounts;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Config\Demo;

/**
 * 데모 계정은 예시 데이터를 지키려고 같은 회원 번호로 다시 발급한다. 그래서 회원 번호만으로는
 * 지난번 개방 때 로그인한 사람을 가려낼 수 없어, 계정이 바뀌었으면 여기서 로그인을 푼다.
 */
class DemoSessionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! config(Demo::class)->enabled) {
            return null;
        }

        $login = session()->get('authUser');
        if ($login !== null && ! (is_array($login) && (new DemoAccounts(Database::connect()))->isCurrent($login))) {
            session()->remove('authUser');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
