<?php

declare(strict_types=1);

namespace ZM\Event\Listener;

use OneBot\Driver\Event\DriverInitEvent;
use OneBot\Driver\Swoole\SwooleDriver;
use OneBot\Util\Singleton;
use ZM\Framework;

/**
 * 在 DriverInitEvent 的最后校验 TaskWorker 的最终 server_set。
 *
 * 业务初始化监听器可能在 MasterEventListener 之后调用 setServerSet() 修改 task 配置；
 * ZM EventProvider 按 level 降序执行；本监听器以 PHP_INT_MIN 注册，确保在所有初始化监听器之后执行。
 */
class TaskWorkerConfigListener
{
    use Singleton;

    public function onDriverInit(DriverInitEvent $event): void
    {
        $driver = Framework::getInstance()->getDriver();
        if ($driver instanceof SwooleDriver) {
            $driver->setServerSet(Framework::getInstance()->validateSwooleTaskWorkerConfig($driver->getServerSet()));
        }
    }
}
