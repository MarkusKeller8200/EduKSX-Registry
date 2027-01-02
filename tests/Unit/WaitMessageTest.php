<?php

namespace Tests\Unit;

use App\Auth\WaitMessage;
use PHPUnit\Framework\TestCase;

final class WaitMessageTest extends TestCase
{
    public function test_lange_wartezeit_in_minuten(): void
    {
        $this->assertStringContainsString('in einer Sekunde nochmals', WaitMessage::for(1));
        $this->assertStringContainsString('in 60 Sekunden nochmals', WaitMessage::for(60));
        $this->assertStringContainsString('in 2 Minuten nochmals', WaitMessage::for(91));
        $this->assertStringContainsString('in 15 Minuten nochmals', WaitMessage::for(900));
    }
}
