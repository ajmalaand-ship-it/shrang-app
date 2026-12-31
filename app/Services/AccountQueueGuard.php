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
        $queues = array_unique(['ai-generation', 'cover-generation', 'reels', 'default', 'notifications', 'wide-reels', config('queue.connections.redis.queue', 'default')]);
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

    /** Called only after the deletion marker is durable. Never deserialize payloads. */
    public function quiesce(array $identifiers): bool
    {
        $driver = config('queue.connections.'.config('queue.default').'.driver');
        if ($driver === 'sync') {
            return true;
        }
        if ($driver === 'database') {
            $table = config('queue.connections.database.table', 'jobs');
            $matching = DB::table($table)->where(function ($q) use ($identifiers) {
                foreach ($identifiers as $id) {
                    $q->orWhere('payload', 'like', '%'.$id.'%');
                }
            });
            (clone $matching)->whereNull('reserved_at')->delete();

            return ! (clone $matching)->whereNotNull('reserved_at')->exists();
        }
        if ($driver !== 'redis') {
            return false;
        }
        $keys = [];
        foreach (array_unique(['ai-generation', 'cover-generation', 'reels', 'default', 'notifications', 'wide-reels', config('queue.connections.redis.queue', 'default')]) as $queue) {
            foreach (['', ':delayed', ':reserved'] as $suffix) {
                $keys[] = 'queues:'.$queue.$suffix;
            }
        }
        $script = <<<'LUA'
local active = 0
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
  local matches=false
  for _,id in ipairs(ARGV) do if string.find(payload,id,1,true) then matches=true break end end
  if matches then
   if (i-1)%3==2 then active=1
   elseif (i-1)%3==0 then redis.call('LREM',key,0,payload)
   else redis.call('ZREM',key,payload) end
  end
 end
end
return active
LUA;
        try {
            return (int) Redis::connection(config('queue.connections.redis.connection', 'default'))
                ->eval($script, count($keys), ...[...$keys, ...$identifiers]) === 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private function blocked(): never
    {
        throw ValidationException::withMessages(['account' => __('Account deletion cannot proceed while work is still processing. Please try again later.')]);
    }
}
