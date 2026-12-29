<?php

namespace App\Services;

use App\Models\Event\DomainEvent;
use Illuminate\Support\Facades\Auth;

/**
 * 域事件派发器：把业务动作写成不可变事件流（domain_events）。
 * 与 operation_logs（谁改了什么）互补：这里是"业务上发生了什么"。
 */
class DomainEventLogger
{
    public function emit(string $name, string $aggType, int|string|null $aggId = null, array $data = []): DomainEvent
    {
        return DomainEvent::create([
            'name' => $name,
            'agg_type' => $aggType,
            'agg_id' => $aggId,
            'data' => array_merge($data, [
                'actor_id' => Auth::id(),
                'actor_name' => Auth::user()?->name,
                'at' => now()->toDateTimeString(),
            ]),
        ]);
    }
}
