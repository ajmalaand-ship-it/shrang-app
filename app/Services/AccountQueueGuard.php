<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Validation\ValidationException;

class AccountQueueGuard
{
    public function assertIdle(array $identifiers): void
    {
        $driver = config('queue.connections.'.config('queue.default').'.driver');
        if ($driver === 'sync') {
            return;
        }
        if ($driver === 'database') {
            foreach ($identifiers as $id) {
                if (DB::table(config('queue.connections.database.table', 'jobs'))->where('payload', 'like', '%'.$id.'%')->exists()) {
                    $this->blocked();
                }
            }

            return;
        }
        if ($driver !== 'redis') {
            $this->blocked();
        }
        $queues = array_unique(['ai-generation', 'default', 'notifications', config('queue.connections.redis.queue', 'default')]);
        $keys = [];
        foreach ($queues as $queue) {
            foreach (['', ':delayed', ':reserved'] as $suffix) {
                $keys[] = 'queues:'.$queue.$suffix;
            }
        }
        // Atomic read-only snapshot avoids ready/delayed/reserved transfer races. Never deserialize commands.
        $script = <<<'LUA'
local total = 0
for i,key in ipairs(KEYS) do
 local n
 if (i-1)%3==0 then n=redis.call('LLEN',key) else n=redis.call('ZCARD',key) end
 total=total+n
 if total>1000 then return 2 end
end
for i,key in ipairs(KEYS) do
 local rows
 if (i-1)%3==0 then rows=redis.call('LRANGE',key,0,-1) else rows=redis.call('ZRANGE',key,0,-1) end
 for _,payload in ipairs(rows) do
  for _,id in ipairs(ARGV) do if string.find(payload,id,1,true) then return 1 end end
 end
end
return 0
LUA;
        try {
            $result = Redis::connection(config('queue.connections.redis.connection', 'default'))->eval($script, count($keys), ...[...$keys, ...$identifiers]);
        } catch (\Throwable) {
            $this->blocked();
        }
        if ((int) $result !== 0) {
            $this->blocked();
        }
    }

    private function blocked(): never
    {
        throw ValidationException::withMessages(['account' => 'Account deletion cannot proceed while work is still processing. Please try again later.']);
    }
}
