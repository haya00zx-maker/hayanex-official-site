"""Configuration gates on the packaged entry points. Do not print secrets."""
import http.client, json, ssl, sys, time
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'runtime'))
import local
def fetch(path):
    conn=http.client.HTTPSConnection('127.0.0.1',24443,timeout=10,context=ssl.create_default_context(cafile=str(local.RUN/'tls.crt')))
    conn.request('GET','/'+path)
    response=conn.getresponse()
    response.read()
    conn.close()
    return response

def request(path,status):
    response=fetch(path)
    assert response.status==status, (path,response.status)
    return response

# A gateway without its PHP backend also returns 503. Verify a healthy
# application before counting any expected failures or changing fixtures.
for attempt in range(60):
    try:
        if fetch('staff.php').status == 200:
            break
    except ConnectionRefusedError:
        pass
    time.sleep(.25)
else:
    raise RuntimeError('Release server not ready')

# Read only the configuration of the now-running instance.
original=(local.RUN/'release.json').read_text()
config=json.loads(original)
assert config['origin']=='https://127.0.0.1:24443'
try:
    for key,value in [('sessions','/runtime/release-package/public_html'),('enabled',False),('intake',False),('policy_sha256','wrong'),('mfa_key',config['hmac_key'])]:
        local.write('release.json',json.dumps({**config,key:value}))
        request('contact.php',503)
        print('PASS: fail closed',key)
finally:
    local.write('release.json',original)
for page in ['staff.php','enroll.php','contact.php']:
    r=request(page,200)
    assert 'no-store' in r.getheader('Cache-Control')
    assert "frame-ancestors 'none'" in r.getheader('Content-Security-Policy')
    assert all(flag in r.getheader('Set-Cookie').lower() for flag in ['secure','httponly','samesite=strict'])
    print('PASS: session, cache, CSP',page)
