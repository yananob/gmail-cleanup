<?php declare(strict_types=1);

namespace Tests;

use App\EventRunner;
use CloudEvents\V1\CloudEventInterface;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

final class EventRunnerTest extends TestCase
{
    private TestHandler $testHandler;
    private EventRunner $runner;

    protected function setUp(): void
    {
        $this->testHandler = new TestHandler();
        $logger = new Logger('test');
        $logger->pushHandler($this->testHandler);
        $this->runner = new EventRunner($logger);
    }

    private function createEvent(mixed $data): CloudEventInterface
    {
        $event = $this->createMock(CloudEventInterface::class);
        $event->method('getId')->willReturn('event-123');
        $event->method('getType')->willReturn('google.cloud.pubsub.topic.v1.messagePublished');
        $event->method('getData')->willReturn($data);
        return $event;
    }

    public function testLogsStartAndCompletionWithIdentifiersOnly(): void
    {
        $event = $this->createEvent([
            'message' => [
                'messageId' => 'pubsub-456',
                'data' => base64_encode('secret-body'),
                'attributes' => ['token' => 'secret-token'],
            ],
        ]);

        $processed = false;
        $this->runner->run($event, function () use (&$processed): void {
            $processed = true;
        });

        $this->assertTrue($processed);
        $records = $this->testHandler->getRecords();
        $this->assertCount(2, $records);
        $this->assertSame(Level::Info, $records[0]->level);
        $this->assertStringContainsString('開始', $records[0]->message);
        $this->assertSame(Level::Info, $records[1]->level);
        $this->assertStringContainsString('完了', $records[1]->message);

        foreach ($records as $record) {
            $this->assertSame('event-123', $record->context['event_id']);
            $this->assertSame('google.cloud.pubsub.topic.v1.messagePublished', $record->context['event_type']);
            $this->assertSame('pubsub-456', $record->context['pubsub_message_id']);
            $encodedContext = json_encode($record->context);
            $this->assertIsString($encodedContext);
            $this->assertStringNotContainsString('secret-body', $encodedContext);
            $this->assertStringNotContainsString('secret-token', $encodedContext);
        }
    }

    public function testLogsErrorWithExceptionAndRethrows(): void
    {
        $event = $this->createEvent(['message' => ['messageId' => 'pubsub-789']]);
        $exception = new \RuntimeException('初期化に失敗しました');

        try {
            $this->runner->run($event, function () use ($exception): void {
                throw $exception;
            });
            $this->fail('例外が再throwされませんでした');
        } catch (\RuntimeException $e) {
            $this->assertSame($exception, $e);
        }

        $records = $this->testHandler->getRecords();
        $this->assertCount(2, $records);
        $this->assertSame(Level::Info, $records[0]->level);
        $this->assertStringContainsString('開始', $records[0]->message);
        $this->assertSame(Level::Error, $records[1]->level);
        $this->assertStringContainsString('初期化に失敗しました', $records[1]->message);
        $this->assertSame($exception, $records[1]->context['exception']);
        $this->assertSame('pubsub-789', $records[1]->context['pubsub_message_id']);
    }

    public function testLogContextWithoutPubSubMessageId(): void
    {
        $context = EventRunner::logContext($this->createEvent(null));

        $this->assertSame([
            'event_id' => 'event-123',
            'event_type' => 'google.cloud.pubsub.topic.v1.messagePublished',
        ], $context);
    }

    public function testLogContextWithObjectData(): void
    {
        $data = (object) ['message' => (object) ['messageId' => 'pubsub-object']];

        $context = EventRunner::logContext($this->createEvent($data));

        $this->assertSame('pubsub-object', $context['pubsub_message_id']);
    }
}
