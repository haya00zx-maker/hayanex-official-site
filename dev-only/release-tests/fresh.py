"""Switch the isolated running test server to a new empty disposable schema."""
import json, secrets, sys
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'runtime'))
import local
config=json.loads((local.RUN/'release.json').read_text())
assert config['origin']=='https://127.0.0.1:24443'
assert config['smtp']['host']=='127.0.0.1'
assert config['database']['socket']=='/runtime/mysql/mysql.sock'
container=json.loads(local.docker(['inspect',local.DB],capture_output=True,text=True).stdout)[0]
assert any(m['Source']==str(local.RUN/'mysql') and m['Destination']=='/run/mysqld' for m in container['Mounts'])
from stage import stage, create_schema
policy_hash=stage()
name,password=create_schema()
config['database'].update(schema=name,user=name,password=password)
config['delivery_enabled']=True
config['policy_sha256']=policy_hash
local.write('release.json',json.dumps(config))
