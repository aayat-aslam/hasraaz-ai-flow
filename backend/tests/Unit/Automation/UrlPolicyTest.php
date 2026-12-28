<?php

namespace Tests\Unit\Automation;

use App\Services\Automation\Http\UrlPolicy;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UrlPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'automation.http.allowed_hosts' => [
                'api.example.com',
            ],
        ]);
    }

    public function test_approved_https_hostname_is_allowed(): void
    {
        $this->assertSame(

            'api.example.com',

            (new UrlPolicy())->host(
                'https://api.example.com/customers'
            )
        );
    }

    #[DataProvider('prohibitedUrls')]
    public function test_prohibited_url_is_rejected(
        string $url
    ): void {
        $this->expectException(
            ValidationException::class
        );

        (new UrlPolicy())->host($url);
    }

    public static function prohibitedUrls(): array
    {
        return [

            ['http://api.example.com'],

            ['https://localhost'],

            ['https://127.0.0.1'],

            ['https://169.254.169.254'],

            ['https://10.0.0.1'],

            ['https://192.168.1.1'],

            ['https://[::1]'],

            ['https://api.example.com:8080'],

            ['https://api.example.com.attacker.example'],

            ['https://api.example.com@attacker.example'],

            ['https://user:pass@api.example.com'],

            ['file:///etc/passwd'],

            ['https://api.example.com/#fragment'],
        ];
    }

    #[DataProvider('prohibitedIps')]
    public function test_non_public_address_is_rejected(
        string $ip
    ): void {
        $this->assertFalse(
            (new UrlPolicy())->isPublicIpv4($ip)
        );
    }

    public static function prohibitedIps(): array
    {
        return [
            ['127.0.0.1'],
            ['10.0.0.1'],
            ['172.16.0.1'],
            ['192.168.1.1'],
            ['169.254.169.254'],
            ['100.64.0.1'],
            ['0.0.0.0'],
            ['224.0.0.1'],
            ['::1'],
            ['::ffff:127.0.0.1'],
        ];
    }
}
