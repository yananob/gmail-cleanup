<?php declare(strict_types=1);

namespace Tests;

use App\Service\GmailClientFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GmailClientFactoryTest extends TestCase
{
    public function testParseCredentialsWithInstalledClient(): void
    {
        $credentials = (string) json_encode([
            'client' => ['installed' => ['client_id' => 'dummy-id', 'client_secret' => 'dummy-secret']],
            'token' => ['access_token' => 'dummy-access', 'refresh_token' => 'dummy-refresh'],
        ]);

        $parsed = GmailClientFactory::parseCredentials($credentials);
        $this->assertNotNull($parsed);

        $this->assertSame(['installed' => ['client_id' => 'dummy-id', 'client_secret' => 'dummy-secret']], $parsed['client']);
        $this->assertSame(['access_token' => 'dummy-access', 'refresh_token' => 'dummy-refresh'], $parsed['token']);
    }

    public function testParseCredentialsWithWebClient(): void
    {
        $credentials = (string) json_encode([
            'client' => ['web' => ['client_id' => 'dummy-id']],
            'token' => ['access_token' => 'dummy-access'],
        ]);

        $parsed = GmailClientFactory::parseCredentials($credentials);
        $this->assertNotNull($parsed);

        $this->assertSame(['web' => ['client_id' => 'dummy-id']], $parsed['client']);
    }

    public function testParseCredentialsReturnsNullWhenUnsetOrEmpty(): void
    {
        $this->assertNull(GmailClientFactory::parseCredentials(null));
        $this->assertNull(GmailClientFactory::parseCredentials(''));
        $this->assertNull(GmailClientFactory::parseCredentials('  '));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidCredentialsProvider(): array
    {
        return [
            '不正JSON' => ['not-json'],
            'JSON配列' => ['["client","token"]'],
            'JSON文字列' => ['"credentials"'],
            'client欠落' => [(string) json_encode(['token' => ['access_token' => 'dummy']] )],
            'token欠落' => [(string) json_encode(['client' => ['installed' => ['client_id' => 'dummy']]] )],
            'clientが文字列' => [(string) json_encode(['client' => 'dummy', 'token' => ['access_token' => 'dummy']] )],
            'tokenが空' => [(string) json_encode(['client' => ['installed' => ['client_id' => 'dummy']], 'token' => []] )],
            'installed/webなし' => [(string) json_encode([
                'client' => ['client_id' => 'dummy'],
                'token' => ['access_token' => 'dummy'],
            ] )],
        ];
    }

    #[DataProvider('invalidCredentialsProvider')]
    public function testParseCredentialsRejectsInvalid(string $credentials): void
    {
        $this->expectException(InvalidArgumentException::class);

        GmailClientFactory::parseCredentials($credentials);
    }

    public function testParseCredentialsErrorDoesNotContainValues(): void
    {
        $credentials = (string) json_encode([
            'client' => ['installed' => ['client_secret' => 'super-secret-value']],
            // token 欠落で例外になる
        ]);

        try {
            GmailClientFactory::parseCredentials($credentials);
            $this->fail('例外が投げられませんでした');
        } catch (InvalidArgumentException $e) {
            $this->assertStringNotContainsString('super-secret-value', $e->getMessage());
        }
    }
}
