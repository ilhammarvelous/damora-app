<?php

namespace Tests\Unit;

use App\Support\DeviceInfo;
use PHPUnit\Framework\TestCase;

class DeviceInfoTest extends TestCase
{
    private const MOBILE = 'DamoraMobile/1.0 (Android 14; Pixel 7)';
    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
    private const EDGE = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 Edg/120.0.0.0';
    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

    public function test_platform_is_read_from_the_device_info(): void
    {
        $this->assertSame('mobile', DeviceInfo::platform(self::MOBILE));
        $this->assertSame('website', DeviceInfo::platform(self::CHROME));
        $this->assertNull(DeviceInfo::platform(null));
        $this->assertNull(DeviceInfo::platform(''));

        $this->assertSame('Mobile', DeviceInfo::platformLabel(self::MOBILE));
        $this->assertSame('Website', DeviceInfo::platformLabel(self::CHROME));
        $this->assertSame('-', DeviceInfo::platformLabel(null));
    }

    public function test_summary_describes_the_device(): void
    {
        $this->assertSame('Android 14; Pixel 7', DeviceInfo::summary(self::MOBILE));
        $this->assertSame('Chrome • Windows', DeviceInfo::summary(self::CHROME));
        $this->assertSame('Edge • Windows', DeviceInfo::summary(self::EDGE));
        $this->assertSame('Safari • iOS', DeviceInfo::summary(self::IPHONE));
        $this->assertNull(DeviceInfo::summary(null));
        $this->assertNull(DeviceInfo::summary('DamoraMobile/1.0'));
    }

    public function test_normalize_strips_control_characters_and_limits_length(): void
    {
        $this->assertNull(DeviceInfo::normalize(null));
        $this->assertNull(DeviceInfo::normalize("  \n\t "));
        $this->assertSame('Chrome 120', DeviceInfo::normalize("  Chrome\n120 "));
        $this->assertSame(255, mb_strlen((string) DeviceInfo::normalize(str_repeat('a', 400))));
    }
}
