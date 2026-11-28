<?php

declare(strict_types=1);

namespace ZM\Task;

use ZM\Annotation\Framework\Task;
use ZM\Exception\DriverException;
use ZM\Exception\InvalidArgumentException;
use ZM\Framework;

/**
 * TaskWorker 任务注册与分发。
 *
 * - 任务处理器通过 {@see Task} 注解声明，由 AnnotationParser 在 Worker 启动时注册；
 * - 普通 Worker 通过 {@see TaskManager::dispatch()}（或全局函数 `zm_task()`）投递任务；
 * - TaskWorker 进程收到任务后调用 {@see TaskManager::handle()} 执行对应处理器，并把返回值回传给驱动。
 *
 * 任务处理器必须接收一个 `array $payload` 参数；返回值必须可被驱动序列化。
 */
class TaskManager
{
    /**
     * 已注册的任务处理器。
     *
     * @var array<string, array{class: string, method: string}>
     */
    private static array $handlers = [];

    /**
     * 注册一个任务处理器。
     *
     * @throws InvalidArgumentException 任务名为空或重复注册
     */
    public static function register(Task $task): void
    {
        $class = (string) $task->class;
        $method = is_string($task->method) ? $task->method : '';
        if ($class === '' || $method === '') {
            throw new InvalidArgumentException('Task 处理器必须绑定到具体类方法');
        }

        $name = $task->name !== '' ? $task->name : $class . '@' . $method;
        // 纯数字名称会被 PHP 数组键转成 int，破坏 getHandlerNames() 的 string[] 契约
        if (preg_match('/^\d+$/', $name) === 1) {
            throw new InvalidArgumentException("Task 名称不能是纯数字：{$name}");
        }
        if (isset(self::$handlers[$name])) {
            throw new InvalidArgumentException("Task 处理器名称重复：{$name}");
        }

        self::$handlers[$name] = ['class' => $class, 'method' => $method];
    }

    /**
     * 当前进程是否注册了指定任务处理器。
     */
    public static function has(string $name): bool
    {
        return isset(self::$handlers[$name]);
    }

    /**
     * 获取已注册的任务处理器名称列表。
     *
     * @return string[]
     */
    public static function getHandlerNames(): array
    {
        return array_keys(self::$handlers);
    }

    /**
     * 清空已注册的任务处理器（仅用于测试）。
     */
    public static function reset(): void
    {
        self::$handlers = [];
    }

    /**
     * 投递一个 TaskWorker 任务。
     *
     * @param  string               $name    任务名称
     * @param  array<string, mixed> $payload 任务参数
     * @return false|int            成功返回 task_id（Swoole 的 task_id 可能为 0），失败返回 false
     *
     * @throws DriverException          当前驱动不支持 TaskWorker
     * @throws InvalidArgumentException 任务未注册
     */
    public static function dispatch(string $name, array $payload = [])
    {
        $driver = Framework::getInstance()->getDriver();
        if (!method_exists($driver, 'supportsTaskWorker') || !$driver->supportsTaskWorker()) {
            throw new DriverException('当前驱动未启用 TaskWorker，无法投递任务');
        }
        if (!self::has($name)) {
            throw new InvalidArgumentException("Task 处理器未注册：{$name}");
        }

        return $driver->task([
            '__zm_task' => $name,
            'payload' => $payload,
        ]);
    }

    /**
     * 在 TaskWorker 中执行任务。
     *
     * @param  mixed $data 驱动传入的任务数据（由 {@see TaskManager::dispatch()} 生成）
     * @return mixed 任务处理器返回值
     *
     * @throws InvalidArgumentException 任务数据结构或名称非法
     */
    public static function handle($data)
    {
        if (!is_array($data) || !isset($data['__zm_task'])) {
            throw new InvalidArgumentException('Task 数据格式错误：缺少 __zm_task');
        }

        $name = (string) $data['__zm_task'];
        if (!isset(self::$handlers[$name])) {
            throw new InvalidArgumentException("Task 处理器未注册：{$name}");
        }

        $handler = self::$handlers[$name];
        $payload = $data['payload'] ?? [];
        if (!is_array($payload)) {
            throw new InvalidArgumentException('Task payload 必须是数组');
        }

        return container()->call([$handler['class'], $handler['method']], [$payload]);
    }

    /**
     * 当前进程是否为 TaskWorker 进程。
     */
    public static function isTaskWorker(): bool
    {
        return Framework::getInstance()->getDriver()->isTaskWorker();
    }
}
