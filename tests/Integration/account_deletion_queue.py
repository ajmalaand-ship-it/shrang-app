"""Synthetic, isolated Redis verification of the actual AccountQueueGuard Lua."""
import os, subprocess, tempfile, time, json
from pathlib import Path
root=Path(__file__).resolve().parents[2]
for k,v in {'APP_ENV':'testing','SHRANG_TEST_ENVIRONMENT':'isolated','DB_CONNECTION':'sqlite','DB_DATABASE':':memory:'}.items(): assert os.environ.get(k)==v
source=(root/'app/Services/AccountQueueGuard.php').read_text().split('public function quiesce',1)[1]
script=source.split("$script = <<<'LUA'\n",1)[1].split('\nLUA;',1)[0]
with tempfile.TemporaryDirectory(prefix='deletion-redis-',dir=root/'storage/framework/testing') as tmp:
    socket=str(Path(tmp)/'redis.sock');lua=Path(tmp)/'quiesce.lua';lua.write_text(script)
    server=subprocess.Popen(['redis-server','--port','0','--unixsocket',socket,'--unixsocketperm','700','--save','','--appendonly','no','--dir',tmp],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    try:
        for _ in range(100):
            if Path(socket).exists():break
            time.sleep(.02)
        def cli(*args):return subprocess.check_output(['redis-cli','-s',socket,'--raw',*map(str,args)],text=True).strip()
        keys=['queues:ai-generation','queues:ai-generation:delayed','queues:ai-generation:reserved']
        owned='synthetic-user-0001';other='synthetic-unrelated'
        cli('RPUSH',keys[0],owned,other);cli('ZADD',keys[1],1,owned);cli('ZADD',keys[2],9999999999,owned)
        assert cli('--eval',lua,*keys,',',owned)=='1'
        assert cli('LRANGE',keys[0],0,-1)==other
        assert cli('ZCARD',keys[1])=='0'
        assert cli('ZCARD',keys[2])=='1'
        cli('ZREM',keys[2],owned)
        assert cli('--eval',lua,*keys,',',owned)=='0'
        cli('DEL',*keys)
        cli('RPUSH',keys[0],*([other]*1000+[owned]))
        assert cli('--eval',lua,*keys,',',owned)=='2'
        assert cli('LLEN',keys[0])=='1001'
        print(json.dumps({'result':'PASS','assertions':7,'live_redis_access':False,'isolated_socket':True}))
    finally:
        server.terminate();server.wait(timeout=10)
