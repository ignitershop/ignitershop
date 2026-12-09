<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Security\Exceptions\SecurityException;
use IgniterShop\Testing\AdminFeatureTestCase;

/**
 * Logging out is a POST behind CSRF: a link or an image on another page
 * cannot log anyone out.
 *
 * @internal
 */
final class LogoutTest extends AdminFeatureTestCase
{
    public function testAPostLogsOut(): void
    {
        $user = $this->admin();

        $result = $this->postAs($user, 'logout');

        $result->assertRedirectTo(url_to('login'));
        $this->assertFalse(auth()->loggedIn());
        $this->seeInDatabase('audit_logs', ['action' => 'user.logout', 'subject_id' => $user->id]);
    }

    public function testAGetDoesNotLogOut(): void
    {
        $user = $this->userInGroup('customer');

        try {
            $status = $this->actingAs($user)->get('logout')->response()->getStatusCode();
        } catch (PageNotFoundException) {
            $status = 404; // the 404 page
        }

        $this->assertSame(404, $status);
        $this->assertTrue(auth()->loggedIn());
    }

    public function testAPostWithoutTheCsrfTokenDoesNotLogOut(): void
    {
        $user = $this->userInGroup('customer');

        try {
            $this->actingAs($user)->post('logout');
        } catch (SecurityException) {
            // The CSRF filter refuses it
        }

        $this->assertTrue(auth()->loggedIn());
    }

    public function testTheMenusLogOutWithAForm(): void
    {
        $shop = (string) $this->actingAs($this->userInGroup('customer'))->get('/')->response()->getBody();

        // The header menu and the mobile menu
        $this->assertSame(2, preg_match_all('#<form method="post" action="' . preg_quote(esc(url_to('logout'), 'attr'), '#') . '">\s*<input type="hidden" name="' . preg_quote(csrf_token(), '#') . '"#', $shop));
        $this->assertStringNotContainsString('href="' . esc(url_to('logout')) . '"', $shop);

        $admin = (string) $this->actingAs($this->admin())->get('admin')->response()->getBody();

        $this->assertSame(1, preg_match('#<form method="post" action="' . preg_quote(esc(url_to('logout'), 'attr'), '#') . '" class="m-0">\s*<input type="hidden" name="' . preg_quote(csrf_token(), '#') . '"[^>]*>\s*<button type="submit" class="dropdown-item">#', $admin));
    }
}
