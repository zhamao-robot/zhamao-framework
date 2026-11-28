# TaskWorker（Swoole）

炸毛框架 v3.3.0 起提供 TaskWorker 支持：把 CPU 密集或阻塞的任务放到独立的 Swoole Task 进程执行，不占用 HTTP / WebSocket Worker。

> 目前仅 Swoole 驱动支持；Workerman / Windows 环境请使用独立进程或队列方案。

## 配置

```php
// config/global.php
$config['swoole_options']['swoole_set']['task_worker_num'] = 2;
// ZM 3.3.0 会自动开启（连接池依赖协程）；显式设为 false 会启动失败
$config['swoole_options']['swoole_set']['task_enable_coroutine'] = true;

// TaskWorker 模式下必须使用 Redis KV（LightCache 不支持多进程）
// 同时要启用对应的 Redis 连接池，否则第一次 KV 操作会报 Pool not found
$config['redis']['default']['enable'] = true;
$config['redis']['default']['host'] = '127.0.0.1';
$config['redis']['default']['port'] = 6379;
$config['redis']['default']['auth'] = '';
$config['kv']['use'] = \ZM\Store\KV\Redis\KVRedis::class;
```

`task_worker_num` 只影响 Task 进程数量，不改变 Worker 数量。建议根据内存与任务类型控制并发；大内存任务建议只开 1 个 TaskWorker。

## 定义任务

```php
use ZM\Annotation\Framework\Task;

class ReportTask
{
    #[Task(name: 'report.render')]
    public function render(array $payload): array
    {
        // 这里运行在独立 Task 进程中
        return ['ok' => true, 'file' => $payload['file']];
    }
}
```

- 处理器必须是**具体类的方法**，接收一个 `array $payload`；
- 返回值会作为任务结果回传给驱动（Swoole `onFinish`），必须可序列化；
- 处理器在 Worker 启动时注册，重复名称会启动失败。

## 投递任务

```php
try {
    $task_id = zm_task('report.render', ['file' => '/tmp/a.docx']);
} catch (\ZM\Exception\DriverException $e) {
    // 驱动不支持 TaskWorker
} catch (\ZM\Exception\InvalidArgumentException $e) {
    // 任务名称未注册
}
if ($task_id === false) {
    // 驱动返回失败（例如队列已满）
}
```

- `zm_task()` 成功返回 `int` 任务 ID；**`0` 是合法 ID**，判断失败请用 `=== false`；
- 普通 Worker 与控制器中都可以投递；
- TaskWorker 进程内不允许继续投递（会返回 `false`）。

## 结果与错误

任务处理器抛出的异常会被框架捕获并记录日志，任务结果为：

```php
['ok' => false, 'error' => '...']
```

需要拿到结果时，可在普通 Worker 中用驱动 API（`SwooleDriver::taskwait()`）或监听 `TaskFinishEvent`。

## 与 Cron / Tick 的关系

TaskWorker 进程**不会**执行 `#[Cron]` / `#[Tick]`，避免定时任务按进程数重复执行。若确实需要在 TaskWorker 中跑定时逻辑，请在任务处理器内自行使用 `zm_timer_tick()`。

## 注意事项

1. `task_worker_num > 0` 时 `task_enable_coroutine` 缺省会自动开启；显式关闭会抛出 `ConfigException`（ZM 的 DB/Redis 连接池依赖协程环境）。
2. TaskWorker 模式下 `global.kv.use` 不能是 `LightCache`，否则启动失败；请使用 Redis KV。
3. 任务队列在 Swoole 内存中，进程重启/发版会丢失**排队中**和**执行中**的任务；需要可靠投递时请在业务侧落库并做启动重投。
4. TaskWorker 崩溃后由 Swoole Manager 重启；任务本身需要业务侧超时回收。
