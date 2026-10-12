<?php

namespace Tests\Unit;

use App\Models\SystemSetting;
use PHPUnit\Framework\TestCase;

class SystemSettingTest extends TestCase
{
    public function test_boolean_setting_preserves_default_until_it_is_saved(): void
    {
        $this->assertTrue(SystemSetting::toBoolean(null, true));
        $this->assertFalse(SystemSetting::toBoolean(null, false));
        $this->assertTrue(SystemSetting::toBoolean('1'));
        $this->assertFalse(SystemSetting::toBoolean('0'));
    }
}
