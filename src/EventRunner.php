<?php declare(strict_types=1);

namespace App;

use CloudEvents\V1\CloudEventInterface;
use Psr\Log\LoggerInterface;

/**
 * Pub/Sub（Eventarc）イベント処理の開始・完了・失敗をログに残すランナー。
 *
 * 初期化処理やハンドラー実行で例外が発生した場合も、ERRORログを残したうえで
 * 例外を再throwし、実行基盤側で失敗として扱えるようにします。
 */
class EventRunner
{
    public function __construct(private LoggerInterface $logger) {}

    /**
     * 開始ログを出力してから処理を実行し、完了または失敗をログに残します。
     *
     * @param callable(): void $process 初期化とイベントハンドラーを含む処理
     */
    public function run(CloudEventInterface $event, callable $process): void
    {
        $context = self::logContext($event);
        $this->logger->info('Pub/Subイベント処理を開始します。', $context);

        try {
            $process();
        } catch (\Throwable $e) {
            $this->logger->error(
                'Pub/Subイベント処理で例外が発生しました: ' . $e->getMessage(),
                $context + ['exception' => $e]
            );
            throw $e;
        }

        $this->logger->info('Pub/Subイベント処理が完了しました。', $context);
    }

    /**
     * ログに含めるイベントの識別情報だけを取り出します。
     * メッセージ本文や属性など、機密情報を含みうる項目は含めません。
     *
     * @return array<string, string>
     */
    public static function logContext(CloudEventInterface $event): array
    {
        $context = [
            'event_id' => $event->getId(),
            'event_type' => $event->getType(),
        ];

        $messageId = self::extractPubSubMessageId($event->getData());
        if ($messageId !== null) {
            $context['pubsub_message_id'] = $messageId;
        }

        return $context;
    }

    /**
     * Pub/SubメッセージIDを取り出します。取得できない場合はnullを返します。
     */
    private static function extractPubSubMessageId(mixed $data): ?string
    {
        $message = null;
        if (is_array($data) && isset($data['message'])) {
            $message = $data['message'];
        } elseif (is_object($data) && isset($data->message)) {
            $message = $data->message;
        }

        $messageId = null;
        if (is_array($message) && isset($message['messageId'])) {
            $messageId = $message['messageId'];
        } elseif (is_object($message) && isset($message->messageId)) {
            $messageId = $message->messageId;
        }

        return is_string($messageId) && $messageId !== '' ? $messageId : null;
    }
}
