<?php

declare(strict_types=1);

namespace Tests\Task;

use OneBot\Driver\Event\Task\TaskEvent;
use Tests\TestCase as BaseTestCase;
use ZM\Annotation\Framework\Task;
use ZM\Event\Listener\TaskEventListener;
use ZM\Exception\DriverException;
use ZM\Exception\InvalidArgumentException;
use ZM\Task\TaskManager;

/**
 * TaskManager 注册/分发/执行测试。
 *
 * @internal
 */
class TaskManagerTest extends BaseTestCase
{
    protected function setUp(): void
    {
        TaskManager::reset();
    }

    protected function tearDown(): void
    {
        TaskManager::reset();
    }

    public function testRegisterAndHandle(): void
    {
        $task = new Task(name: 'demo');
        $task->class = DemoTaskHandler::class;
        $task->method = 'handle';
        TaskManager::register($task);

        self::assertTrue(TaskManager::has('demo'));
        self::assertSame(['demo'], TaskManager::getHandlerNames());

        $result = TaskManager::handle([
            '__zm_task' => 'demo',
            'payload' => ['value' => 42],
        ]);
        self::assertSame(['ok' => true, 'value' => 42], $result);
    }

    public function testDuplicateHandlerIsRejected(): void
    {
        $first = new Task(name: 'duplicate');
        $first->class = DemoTaskHandler::class;
        $first->method = 'handle';
        TaskManager::register($first);

        $second = new Task(name: 'duplicate');
        $second->class = DemoTaskHandler::class;
        $second->method = 'handle';
        $this->expectException(InvalidArgumentException::class);
        TaskManager::register($second);
    }

    public function testNumericTaskNameIsSupported(): void
    {
        $task = new Task(name: '0');
        $task->class = DemoTaskHandler::class;
        $task->method = 'handle';
        TaskManager::register($task);

        self::assertSame(['0'], TaskManager::getHandlerNames());
        $result = TaskManager::handle([
            '__zm_task' => '0',
            'payload' => ['value' => 9],
        ]);
        self::assertSame(['ok' => true, 'value' => 9], $result);
    }

    public function testHandleUnknownTask(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TaskManager::handle(['__zm_task' => 'missing', 'payload' => []]);
    }

    public function testHandleInvalidData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TaskManager::handle(['payload' => []]);
    }

    public function testDispatchWithoutTaskWorkerDriver(): void
    {
        $task = new Task(name: 'demo');
        $task->class = DemoTaskHandler::class;
        $task->method = 'handle';
        TaskManager::register($task);

        $this->expectException(DriverException::class);
        TaskManager::dispatch('demo', ['value' => 1]);
    }

    public function testTaskEventListenerSetsResult(): void
    {
        $this->requireTaskEvents();
        $task = new Task(name: 'event');
        $task->class = DemoTaskHandler::class;
        $task->method = 'handle';
        TaskManager::register($task);

        $event = new TaskEvent(1, 0, [
            '__zm_task' => 'event',
            'payload' => ['value' => 7],
        ]);
        (new TaskEventListener())->onTask($event);

        self::assertTrue($event->hasResult());
        self::assertSame(['ok' => true, 'value' => 7], $event->getResult());
    }

    public function testTaskEventListenerReturnsErrorOnException(): void
    {
        $this->requireTaskEvents();
        $task = new Task(name: 'boom');
        $task->class = DemoTaskHandler::class;
        $task->method = 'boom';
        TaskManager::register($task);

        $event = new TaskEvent(2, 0, ['__zm_task' => 'boom', 'payload' => []]);
        (new TaskEventListener())->onTask($event);

        self::assertTrue($event->hasResult());
        $result = $event->getResult();
        self::assertIsArray($result);
        self::assertFalse($result['ok']);
        self::assertStringContainsString('boom', $result['error']);
    }

    public function testTaskEventListenerIgnoresNonZmPayload(): void
    {
        $this->requireTaskEvents();
        $event = new TaskEvent(3, 0, ['foo' => 'bar']);
        (new TaskEventListener())->onTask($event);
        self::assertFalse($event->hasResult());
    }

    public function testTaskEventListenerKeepsBusinessResult(): void
    {
        $this->requireTaskEvents();
        $task = new Task(name: 'business');
        $task->class = DemoTaskHandler::class;
        $task->method = 'handle';
        TaskManager::register($task);

        $event = new TaskEvent(4, 0, [
            '__zm_task' => 'business',
            'payload' => ['value' => 1],
        ]);
        $event->setResult(['business' => true]);
        (new TaskEventListener())->onTask($event);

        self::assertSame(['business' => true], $event->getResult());
    }

    /**
     * libonebot < 0.7 没有 TaskEvent/TaskFinishEvent，跳过依赖事件类的测试。
     */
    private function requireTaskEvents(): void
    {
        if (!class_exists(TaskEvent::class)) {
            $this->markTestSkipped('需要 onebot/libonebot >= 0.7 提供的 TaskEvent');
        }
    }
}

/**
 * @internal
 */
class DemoTaskHandler
{
    /**
     * @param  array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function handle(array $payload): array
    {
        return ['ok' => true, 'value' => $payload['value'] ?? null];
    }

    public function boom(array $payload): void
    {
        throw new \RuntimeException('boom');
    }
}
