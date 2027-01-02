<?php declare(strict_types=1);

namespace App\Service;

use Google\Client;
use Google\Service\Gmail;
use App\AppConfig;
use InvalidArgumentException;

class GmailClientFactory
{
    /**
     * GOOGLE_API_CREDENTIALS の JSON を検証して client / token に分解します。
     *
     * 未設定・空文字の場合は null を返します。不正な場合は、認証情報の値を
     * 含まないメッセージで InvalidArgumentException を投げます。
     *
     * @return array{client: array<string, mixed>, token: array<string, mixed>}|null
     */
    public static function parseCredentials(?string $credentials): ?array
    {
        if ($credentials === null || trim($credentials) === '') {
            return null;
        }

        $decoded = json_decode($credentials, true);
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new InvalidArgumentException(
                'GOOGLE_API_CREDENTIALS is not a valid JSON object.'
            );
        }

        foreach (['client', 'token'] as $key) {
            if (!isset($decoded[$key]) || !is_array($decoded[$key]) || $decoded[$key] === []) {
                throw new InvalidArgumentException(
                    "GOOGLE_API_CREDENTIALS is missing a valid '{$key}' object."
                );
            }
        }

        $client = $decoded['client'];
        $hasClientConfig = (isset($client['installed']) && is_array($client['installed']))
            || (isset($client['web']) && is_array($client['web']));
        if (!$hasClientConfig) {
            throw new InvalidArgumentException(
                "GOOGLE_API_CREDENTIALS 'client' must contain an 'installed' or 'web' object."
            );
        }

        return ['client' => $client, 'token' => $decoded['token']];
    }

    /**
     * Gmail API用の認可済みクライアントを取得します。
     */
    public function create(): Client
    {
        return $this->createClient();
    }

    /**
     * Gmail API用の認可済みクライアントを取得します。
     */
    public function createClient(): Client
    {
        $client = new Client();
        $client->setApplicationName('MyCFApp');
        $client->setScopes([
            Gmail::MAIL_GOOGLE_COM,  // Full access to Gmail
            Gmail::GMAIL_MODIFY,      // Modify Gmail labels and messages
            Gmail::GMAIL_SETTINGS_BASIC,
        ]);
        $client->setAccessType('offline');
        $client->setPrompt('select_account consent');

        try {
            $credentials = self::parseCredentials(getenv('GOOGLE_API_CREDENTIALS') ?: null);
        } catch (InvalidArgumentException $e) {
            // メッセージにはキー名のみ含まれ、認証情報の値は含まれない
            error_log($e->getMessage());
            $credentials = null;
        }

        if ($credentials !== null) {
            $client->setAuthConfig($credentials['client']);
            $client->setAccessToken($credentials['token']);
        }

        if ($userEmail = AppConfig::getGmailUserEmail()) {
            $client->setSubject($userEmail);
        }

        if ($client->isAccessTokenExpired()) {
            if ($client->getRefreshToken()) {
                try {
                    $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
                } catch (\Exception $e) {
                    // Log but don't crash here, as we might be able to recover or use service account
                    error_log('Failed to refresh token: ' . $e->getMessage());
                }
            }
        }

        return $client;
    }

    /**
     * Gmailサービスインスタンスを作成します。
     */
    public function createGmailService(Client $client): Gmail
    {
        return new Gmail($client);
    }
}
