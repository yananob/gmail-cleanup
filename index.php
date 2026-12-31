<?php declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use Google\CloudFunctions\FunctionsFramework;
use Psr\Http\Message\ServerRequestInterface;
use CloudEvents\V1\CloudEventInterface;
use Google\Cloud\Firestore\FirestoreClient;
use Google\Service\Gmail;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;
use App\AppConfig;
use App\ConfigRepository;
use App\EventRunner;
use App\GmailCleanupHandler;
use App\Query;
use eftec\bladeone\BladeOne;
use Psr\Http\Message\ResponseInterface;
use App\Http\Controller;
use App\Http\RequestHelper;
use App\Service\GmailClientFactory;

FunctionsFramework::http('main_http', 'main_http');
function main_http(ServerRequestInterface $request): string|ResponseInterface
{
    $logger = new Logger('gmail-cleanup-http');
    $logger->pushHandler(new StreamHandler('php://stdout', Logger::INFO));

    // PHP 8.4 ランタイムにおける gRPC/gax (CredentialsWrapper) のコールスタック無限再帰エラーを回避するため 'transport' => 'rest' を指定
    $firestore = new FirestoreClient([
        'transport' => 'rest',
    ]);

    $rootCollection = AppConfig::getFirestoreRootCollection();
    $configRepository = new ConfigRepository($firestore, $rootCollection);

    $views = __DIR__ . '/views';
    $cache = '/tmp/cache';
    if (!is_dir($cache)) {
        mkdir($cache, 0777, true);
    }
    $blade = new BladeOne($views, $cache, BladeOne::MODE_AUTO);
    $basePath = AppConfig::getBasePath();

    $gmailClientFactory = new GmailClientFactory();
    $requestHelper = new RequestHelper();

    $controller = new Controller(
        $logger,
        $configRepository,
        $blade,
        $gmailClientFactory,
        $requestHelper,
        $basePath
    );

    return $controller->handle($request);
}

FunctionsFramework::cloudEvent('main_event', 'main_event');
function main_event(CloudEventInterface $event): void
{
    $logger = new Logger('gmail-cleanup');
    $logger->pushHandler(new StreamHandler('php://stdout', Logger::INFO));

    // 各種クライアントやサービスの初期化より前に開始ログを出し、
    // 初期化・ハンドラー実行の失敗もERRORログに残して再throwする
    (new EventRunner($logger))->run($event, function () use ($event, $logger): void {
        // PHP 8.4 ランタイムにおける gRPC/gax (CredentialsWrapper) のコールスタック無限再帰エラーを回避するため 'transport' => 'rest' を指定
        $firestore = new FirestoreClient([
            'transport' => 'rest',
        ]);

        // Google Client for Gmail API
        $clientFactory = new GmailClientFactory();
        $client = $clientFactory->create();
        $service = new Gmail($client);

        $rootCollection = AppConfig::getFirestoreRootCollection();
        $configRepository = new ConfigRepository($firestore, $rootCollection);
        $query = new Query();

        $handler = new GmailCleanupHandler($logger, $service, $query, $configRepository);
        $handler->handle($event);
    });
}
