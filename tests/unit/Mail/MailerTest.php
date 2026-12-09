<?php

declare(strict_types=1);

namespace Tests\Unit\Mail;

use CodeIgniter\Test\CIUnitTestCase;
use Config\Email;
use IgniterShop\Mail\Libraries\Mailer;
use ReflectionMethod;
use Tests\Support\Mail\SpoolingMailer;

/**
 * @internal
 */
final class MailerTest extends CIUnitTestCase
{
    public function testGreetsWithTheConfiguredHostName(): void
    {
        $mailer = new Mailer(['heloHostname' => 'shop.example.com']);

        $this->assertSame('shop.example.com', (new ReflectionMethod($mailer, 'getHostname'))->invoke($mailer));
    }

    public function testFallsBackToTheRequestHostName(): void
    {
        $mailer = new Mailer([]);

        $this->assertNotSame('', (new ReflectionMethod($mailer, 'getHostname'))->invoke($mailer));
    }

    public function testAddsTheDefaultReplyTo(): void
    {
        $mailer = $this->spool(['fromEmail' => 'noreply@example.com', 'replyToEmail' => 'info@example.com']);
        $mailer->setTo('customer@example.org')->setSubject('Hi')->setMessage('Body');

        $this->assertTrue($mailer->send(false));
        $this->assertStringContainsString('info@example.com', $mailer->replyTo());
    }

    public function testKeepsAReplyToSetByTheMessage(): void
    {
        $mailer = $this->spool(['fromEmail' => 'noreply@example.com', 'replyToEmail' => 'info@example.com']);
        $mailer->setTo('customer@example.org')->setReplyTo('seller@example.com')->setSubject('Hi')->setMessage('Body');

        $this->assertTrue($mailer->send(false));
        $this->assertStringContainsString('seller@example.com', $mailer->replyTo());
    }

    public function testWithoutADefaultTheSenderIsTheReplyTo(): void
    {
        $mailer = $this->spool(['fromEmail' => 'noreply@example.com']);
        $mailer->setTo('customer@example.org')->setSubject('Hi')->setMessage('Body');

        $this->assertTrue($mailer->send(false));
        $this->assertStringContainsString('noreply@example.com', $mailer->replyTo());
    }

    /**
     * @param array<string, string> $config on top of Config\Email
     */
    private function spool(array $config): SpoolingMailer
    {
        return new SpoolingMailer(array_merge(get_object_vars(config(Email::class)), $config, ['protocol' => 'mail']));
    }
}
