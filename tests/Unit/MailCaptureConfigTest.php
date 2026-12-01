<?php

namespace Tests\Unit;

use Tests\TestCase;

class MailCaptureConfigTest extends TestCase
{
    public function test_local_capture_mailer_is_pinned_to_mailpit(): void
    {
        $mailer = config('mail.mailers.mailpit');

        $this->assertIsArray($mailer);
        $this->assertSame('smtp', $mailer['transport']);
        $this->assertSame('mailpit', $mailer['host']);
        $this->assertSame(1025, $mailer['port']);
        $this->assertArrayNotHasKey('username', $mailer);
        $this->assertArrayNotHasKey('password', $mailer);
    }
}
