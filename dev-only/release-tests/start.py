"""Ephemeral release-code testing against a new schema on the owned test container."""
import base64, json, os, secrets, subprocess, sys, time
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'runtime'))
import local
root=local.ROOT
run=local.RUN
info=json.loads(local.docker(['inspect',local.DB],capture_output=True,text=True).stdout)[0]
if not any(m['Source']==str(run/'mysql') and m['Destination']=='/run/mysqld' for m in info['Mounts']):
    raise RuntimeError('Unexpected database container')
if not info['State']['Running']: raise RuntimeError('Start owned disposable DB first')
# Docker reports Running before MariaDB accepts socket connections.
for attempt in range(60):
    try:
        local.sql('SELECT 1;')
        break
    except RuntimeError:
        if attempt == 59:
            raise RuntimeError('Disposable MariaDB not ready') from None
        time.sleep(.25)
from stage import stage, create_schema
policy_hash=stage()
name,password=create_schema()
os.umask(0o077)
(run/'app-sessions').mkdir(exist_ok=True)
key=lambda:base64.b64encode(os.urandom(32)).decode()
config={'sessions':'/runtime/app-sessions','enabled':True,'origin':'https://127.0.0.1:24443','delivery_enabled':True,'intake':True,'policy_version':'test-v1',
    'database':{'schema':name,'user':name,'password':password,'socket':'/runtime/mysql/mysql.sock'},
    'mfa_key':key(),'hmac_key':key(),'retention_days':365,
    'smtp':{'host':'127.0.0.1','port':2465,'ca':'/runtime/tls.crt','user':'test','password':secrets.token_hex(24),
            'from':'noreply@example.invalid','staff':'staff@example.invalid'}}
config['policy_sha256']=policy_hash
local.write('release.json',json.dumps(config))
args=['run','--rm','-e','HAYANEX_CONFIG=/runtime/release.json','--name','hayanex-release-test','--user','1000:1000','--read-only','--network','container:'+local.DB]
for source,dest,flag in [(root,'/source',',readonly'),(run,'/runtime',',readonly'),
    (run/'app-sessions','/runtime/app-sessions','')]:
    args+=['--mount',f'type=bind,src={source},dst={dest}{flag}']
local.docker(args+[local.IMAGE,'php','-d','display_errors=0','-S','0.0.0.0:8080',
    '-t','/runtime/release-package/public_html','dev-only/release-tests/router.php'])
