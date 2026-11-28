<?php

declare(strict_types=1);

namespace ZM\Event\Listener;

use OneBot\Driver\Event\Task\TaskEvent;
use OneBot\Driver\Event\Task\TaskFinishEvent;
use OneBot\Util\Singleton;
use ZM\Task\TaskManager;

/**
 * 将驱动层的 TaskWorker 事件转发给 {@see TaskManager}。
 */
class TaskEventListener
{
    use Singleton;

    /**
     * 在 TaskWorker 进程中执行任务。
     */
    public function onTask(TaskEvent $event): void
    {
        try {
            $event->setResult(TaskManager::handle($event->getData()));
        } catch (\Throwable $e) {
            logger()->error('TaskWorker 任务执行失败：{message}', [
                'message' => $e->getMessage(),
                'task_id' => $event->getTaskId(),
                'exception' => $e::class,
            ]);
            $event->setResult([
                'ok' => false,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 任务完成后的回调（仅用于日志/调试）。
     */
    public function onTaskFinish(TaskFinishEvent $event): void
    {
        logger()->debug('TaskWorker 任务已完成', ['task_id' => $event->getTaskId()]);
    }
}
