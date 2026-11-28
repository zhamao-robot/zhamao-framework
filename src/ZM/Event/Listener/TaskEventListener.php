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
        $data = $event->getData();
        // TaskEvent 也可能承载业务直接通过驱动 API 投递的任务；没有 __zm_task 标记时交给业务监听器
        if (!is_array($data) || !isset($data['__zm_task'])) {
            return;
        }
        // 业务监听器可能先于本监听器执行并设置结果，不要覆盖
        if ($event->hasResult()) {
            return;
        }

        try {
            $event->setResult(TaskManager::handle($data));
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
