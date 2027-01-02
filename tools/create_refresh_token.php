<?php
// https://github.com/googleworkspace/php-samples/blob/main/gmail/quickstart/quickstart.php

/**
 * Copyright 2018 Google Inc.
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 *     http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 */
// [START gmail_quickstart]
require __DIR__ . '/../vendor/autoload.php';

if (php_sapi_name() != 'cli') {
    throw new Exception('This application must be run on the command line.');
}

use App\Service\GmailClientFactory;
use Google\Client;
use Google\Service\Gmail;

/**
 * Returns an authorized API client.
 * @return Client the authorized client object
 */
function getClient(array $scopes)
{
    $client = new Client();
    $client->setApplicationName('Gmail API PHP Quickstart');
    // $client->setScopes('https://www.googleapis.com/auth/gmail.addons.current.message.readonly');
    $client->setScopes($scopes);

    // GOOGLE_API_CREDENTIALS（{"client": {...}, "token": {...}}）を読み込む。
    // token は未取得の場合があるため、ここでは client のみ必須とする。
    $credentialsJson = getenv('GOOGLE_API_CREDENTIALS');
    $credentials = $credentialsJson ? json_decode($credentialsJson, true) : null;
    if (!is_array($credentials) || !isset($credentials['client']) || !is_array($credentials['client'])) {
        throw new InvalidArgumentException(
            'GOOGLE_API_CREDENTIALS is not set or does not contain a valid client object.'
        );
    }
    $clientConfig = $credentials['client'];
    $existingToken = (isset($credentials['token']) && is_array($credentials['token']))
        ? $credentials['token']
        : null;

    $client->setAuthConfig($clientConfig);
    $client->setAccessType('offline');
    $client->setPrompt('select_account consent');
    // $client->setRedirectUri('https://www.google.com/');

    $forceReauth = getenv('FORCE_GOOGLE_REAUTH') === 'true';
    if ($existingToken && !$forceReauth) {
        $client->setAccessToken($existingToken);
    } elseif ($existingToken && $forceReauth) {
        if (isset($existingToken['access_token'])) {
            $revokeClient = clone $client;
            $revokeClient->setAccessToken($existingToken);
            $revokeClient->revokeToken();
        }
    }

    // If there is no previous token or it's expired.
    if ($client->isAccessTokenExpired()) {
        echo "token expired \n";
        // Refresh the token if possible, else fetch a new one.
        if ($client->getRefreshToken()) {
            echo "getting AccessToken \n";
            $accessTokenReceived = $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
            if (isset($accessTokenReceived['error'])) {
                throw new Exception('Failed to refresh access token.');
            }
            // 更新レスポンスに refresh_token が含まれない場合は既存のものを保持する
            if (!isset($accessTokenReceived['refresh_token']) && $existingToken && isset($existingToken['refresh_token'])) {
                $accessTokenReceived['refresh_token'] = $existingToken['refresh_token'];
            }
            $client->setAccessToken($accessTokenReceived);
        } else {
            // Request authorization from the user.
            $authUrl = $client->createAuthUrl();
            printf("Open the following link in your browser:\n%s\n", $authUrl);
            print 'Enter verification code: ';
            $authCode = trim(fgets(STDIN));

            // Exchange authorization code for an access token.
            $accessToken = $client->fetchAccessTokenWithAuthCode($authCode);

            // Check to see if there was an error.
            if (array_key_exists('error', $accessToken)) {
                throw new Exception('Failed to fetch access token.');
            }
            $client->setAccessToken($accessToken);
        }
        // Save the updated credentials in GOOGLE_API_CREDENTIALS format.
        // 認証情報の値は標準出力に出さず、ファイルにのみ保存する。
        $updatedCredentials = [
            'client' => $clientConfig,
            'token' => $client->getAccessToken(),
        ];
        // 保存前に形式を検証する（値を含むエラーは出ない）
        GmailClientFactory::parseCredentials(json_encode($updatedCredentials));
        $credentialsPath = __DIR__ . '/credentials/googleapi_credentials.json';
        if (!file_exists(dirname($credentialsPath))) {
            mkdir(dirname($credentialsPath), 0700, true);
        }
        file_put_contents($credentialsPath, json_encode($updatedCredentials));
        printf("Saved updated GOOGLE_API_CREDENTIALS to %s\n", $credentialsPath);
        echo "Register its contents as the GOOGLE_API_CREDENTIALS secret.\n";
    }
    return $client;
}


// Get the API client and construct the service object.
$scopes = [
    Gmail::MAIL_GOOGLE_COM,
    Gmail::GMAIL_MODIFY,
    Gmail::GMAIL_SETTINGS_BASIC,
];
$client = getClient($scopes);
$service = new Gmail($client);

try {
    // Print the labels in the user's account.
    $user = 'me';
    $results = $service->users_labels->listUsersLabels($user);

    if (count($results->getLabels()) == 0) {
        print "No labels found.\n";
    } else {
        print "Labels:\n";
        foreach ($results->getLabels() as $label) {
            printf("- %s\n", $label->getName());
        }
    }
}
catch (Exception $e) {
    // TODO(developer) - handle error appropriately
    echo $e;
    // echo 'Message: ' .$e->getMessage();
}
// [END gmail_quickstart]
