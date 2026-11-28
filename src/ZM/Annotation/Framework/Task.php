<?php

declare(strict_types=1);

namespace ZM\Annotation\Framework;

use Doctrine\Common\Annotations\Annotation\NamedArgumentConstructor;
use Doctrine\Common\Annotations\Annotation\Target;
use ZM\Annotation\AnnotationBase;

/**
 * 标记一个方法为 TaskWorker 任务处理器。
 *
 * 用法：
 * ```php
 * #[Task(name: 'report')]
 * public function renderReport(array $payload): array
 * {
 *     return ['ok' => true];
 * }
 * ```
 *
 * 任务处理器由 {@see \ZM\Task\TaskManager} 注册，通过 `zm_task('report', $payload)` 投递。
 *
 * @Annotation
 * @NamedArgumentConstructor
 * @Target("METHOD")
 */
#[\Attribute(\Attribute::IS_REPEATABLE | \Attribute::TARGET_METHOD)]
class Task extends AnnotationBase
{
    /**
     * @param string $name 任务名称；留空时使用 `类名@方法名`
     */
    public function __construct(public string $name = '') {}
}
