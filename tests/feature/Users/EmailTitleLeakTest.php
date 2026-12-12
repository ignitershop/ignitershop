<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Testing\DatabaseTestCase;

/**
 * Shield renders the activation e-mail and then the page with the same shared
 * renderer; the e-mail's title section must not end up in the page title.
 *
 * @internal
 */
final class EmailTitleLeakTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        Services::resetSingle('renderer');

        parent::tearDown();
    }

    public function testEmailTitleDoesNotLeakIntoThePage(): void
    {
        $views = config('Auth')->views;

        view($views['action_email_activate_email'], ['code' => '123456', 'user' => new User(['username' => 'x']), 'ipAddress' => '127.0.0.1', 'userAgent' => 'test', 'date' => '2026-01-01']);
        $page = view($views['action_email_activate_show'], ['user' => new User(['username' => 'x'])]);

        preg_match('#<title>(.*?)</title>#s', $page, $match);

        $this->assertStringNotContainsString(lang('Auth.emailActivateSubject'), $match[1] ?? '');
    }
}
