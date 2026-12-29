<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class SecurityTest extends TestCase
{
    public function testGuardPathRejectsTraversal(): void
    {
        $base = realpath(sys_get_temp_dir());
        $this->assertNotFalse($base);
        $this->assertNull(jembar_guard_path($base, '../etc'));
        $this->assertNull(jembar_guard_path($base, '../../windows'));
        $this->assertNull(jembar_guard_path($base, "a\0b"));
        $this->assertNull(jembar_guard_path($base, 'php://filter/read=convert.base64-encode/resource=x'));
        $this->assertNull(jembar_guard_path($base, 'file:///etc/passwd'));
        $this->assertNull(jembar_guard_path($base, '.'));
        $this->assertNull(jembar_guard_path($base, './'));
    }

    public function testGuardPathAcceptsValidRelative(): void
    {
        $base = realpath(sys_get_temp_dir());
        $this->assertNotFalse($base);
        $sub = $base . DIRECTORY_SEPARATOR . 'jembar_sec_test_dir';
        if (!is_dir($sub)) {
            @mkdir($sub, 0775);
        }
        $result = jembar_guard_path($base, 'jembar_sec_test_dir');
        $this->assertNotNull($result);
        if (is_dir($sub)) {
            @rmdir($sub);
        }
    }

    public function testCsrfVerifyEmptyToken(): void
    {
        $_SESSION = [];
        $_POST = [];
        $this->assertFalse(verify_csrf());
    }

    public function testCsrfVerifyMatchingToken(): void
    {
        $_SESSION = ['csrf_token' => 'abc123'];
        $_POST = ['csrf_token' => 'abc123'];
        $this->assertTrue(verify_csrf());
    }

    public function testCsrfVerifyMismatchToken(): void
    {
        $_SESSION = ['csrf_token' => 'abc123'];
        $_POST = ['csrf_token' => 'def456'];
        $this->assertFalse(verify_csrf());
    }

    public function testEscapeOutput(): void
    {
        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', e('<script>alert(1)</script>'));
        $this->assertSame('&quot;hello&quot;', e('"hello"'));
    }
}
