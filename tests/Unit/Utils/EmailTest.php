<?php

declare(strict_types=1);

namespace Tests\Unit\Utils;

use App\Utils\Email;
use Tests\TestCase;

class EmailTest extends TestCase
{
    public function testObfuscateEmail(): void
    {
        $obfuscatedEmail = Email::obfuscateEmail('test@example.com');
        $this->assertEquals('te**@exa****.com', $obfuscatedEmail);

        $obfuscatedEmail = Email::obfuscateEmail('w@example.com');
        $this->assertEquals('*@exa****.com', $obfuscatedEmail);

        $obfuscatedEmail = Email::obfuscateEmail('3@lan.net');
        $this->assertEquals('*@l**.net', $obfuscatedEmail);

        $obfuscatedEmail = Email::obfuscateEmail('reutyeruiteyruityeriuteyrtiuerytiuy4587435y847y4837534@yandex.ru');
        $this->assertEquals('reutyeruiteyruityeriuteyrti***************************@yan***.ru', $obfuscatedEmail);
    }

    public function testObfuscateEmailError(): void
    {
        $obfuscatedEmail = Email::obfuscateEmail('eroituert');
        $this->assertNull($obfuscatedEmail);

        $obfuscatedEmail = Email::obfuscateEmail('git@rtuo@gmail.com');
        $this->assertNull($obfuscatedEmail);
    }
}
