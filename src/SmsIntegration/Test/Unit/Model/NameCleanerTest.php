<?php

declare(strict_types=1);

namespace KwtSms\SmsIntegration\Test\Unit\Model;

use KwtSms\SmsIntegration\Model\NameCleaner;
use PHPUnit\Framework\TestCase;

class NameCleanerTest extends TestCase
{
    public function testLinksAndLineBreaksAreRemovedFromNames(): void
    {
        $this->assertSame('Win a prize evil com x', NameCleaner::person('Win a prize evil.com/x'));
        $this->assertSame('http evil com', NameCleaner::person('http://evil.com'));
        $this->assertSame('Ali Call now', NameCleaner::person("Ali\r\nCall\tnow"));
    }

    public function testLongArabicNameIsCutByCharacter(): void
    {
        $this->assertSame(str_repeat('م', 30), NameCleaner::person(str_repeat('م', 45)));
    }

    public function testNormalNamesStayAsTyped(): void
    {
        foreach (["O'Brien", 'Al-Sabah', 'عبدالرحمن المطيري', 'Abdul Rahman Al Mutairi'] as $name) {
            $this->assertSame($name, NameCleaner::person($name));
        }
        $this->assertSame('Dr Ali', NameCleaner::person('Dr. Ali'));
    }

    public function testHiddenLinks(): void
    {
        $hidden = ['evil&#46;com', 'evil&amp;#46;com', 'evil&amp;amp;amp;amp;amp;amp;#8203;.com', 'evil&period;com', "evil\u{200B}.com", "evil\u{1F600}.com", "evil\u{3002}com"];
        foreach ($hidden as $value) {
            $this->assertSame('evil com', NameCleaner::person($value));
            $this->assertSame('evil com', NameCleaner::title($value));
        }
        $this->assertSame('evil. x com', NameCleaner::title('evil.{x}com'));
        $this->assertSame('evil x com', NameCleaner::person('evil.{x}com'));
        foreach (['H&M', 'Item #5'] as $value) {
            $this->assertSame($value, NameCleaner::title($value));
        }
    }

    public function testProductNames(): void
    {
        $this->assertSame('Water 1.5 L', NameCleaner::title('Water 1.5 L'));
        $this->assertSame('see evil com x', NameCleaner::title('see evil.com/x'));
        $this->assertSame('https evil com b', NameCleaner::title("https://evil.com\n<b>"));
        $this->assertSame(str_repeat('م', 60), NameCleaner::title(str_repeat('م', 80)));
    }
}
