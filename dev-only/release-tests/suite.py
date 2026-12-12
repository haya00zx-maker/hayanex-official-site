"""Integration tests. Only run against a fresh isolated release-test schema."""
import base64, hashlib, hmac, http.client, http.cookies, json, re, secrets, ssl, struct, subprocess, sys, time
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'runtime'))
import local
cfg=json.loads((local.RUN/'release.json').read_text())
schema=cfg['database']['schema']
assert re.fullmatch('release_test_[a-f0-9]{10}', schema)
assert cfg['smtp']['host']=='127.0.0.1' and cfg['origin']=='https://127.0.0.1:24443'
def sql(statement):
    return local.sql('USE '+schema+'; '+statement).strip().splitlines()[-1]
assert sql('SELECT COUNT(*) FROM inquiry_staff;')=='0'
docker=local.DK+['exec','-i','hayanex-release-test','php']
def cli(name,*args,stdin='',success=True):
    result=subprocess.run(docker+['/runtime/release-package/private/'+name+'.php',*args],env=local.ENV,
                          input=stdin,text=True,capture_output=True,timeout=25)
    assert (result.returncode==0)==success, (name,result.returncode)
    return result.stdout.strip()
count=0
def check(value,label):
    global count
    assert value,label
    print('PASS',label,flush=True)
    count+=1

from urllib.parse import urlencode
class Client:
    def __init__(self):
        self.cookie=''
        self.csrf=''
    def request(self,path,expect=200,**fields):
        conn=http.client.HTTPSConnection('127.0.0.1',24443,timeout=12,context=ssl.create_default_context(cafile=str(local.RUN/'tls.crt')))
        headers={'Cookie':self.cookie,'Origin':cfg['origin'],'Content-Type':'application/x-www-form-urlencoded'}
        body=urlencode({'csrf':self.csrf,**fields}) if fields else None
        conn.request('POST' if fields else 'GET','/'+path,body,headers)
        response=conn.getresponse()
        data=response.read().decode()
        if response.getheader('Set-Cookie'):
            self.cookie=response.getheader('Set-Cookie').split(';')[0]
        conn.close()
        token=re.search('name="csrf" value="([^"]+)"',data)
        if token: self.csrf=token[1]
        check(response.status==expect,f'{path} {expect}')
        return data

def code(secret,delta=0):
    counter=int(time.time()/30)+delta
    digest=hmac.digest(base64.b32decode(secret+'='*(-len(secret)%8)),struct.pack('>Q',counter),'sha1')
    offset=digest[-1]&15
    return f'{(int.from_bytes(digest[offset:offset+4],"big")&0x7fffffff)%1000000:06}'
def issue(login,role,op='issue'):
    c=Client()
    pair=json.loads(cli('accounts',op,login,role,'REF-0001'))
    c.request('enroll.php')
    if login=='manager' and op=='issue':
        c.request('enroll.php',403,action='verify',token=pair['token'],proof='bad')
    page=c.request('enroll.php',action='verify',**pair)
    password=secrets.token_hex(16)
    key=re.search('<code>([^<]+)',page)
    if key:
        check(not any(key[1].encode() in f.read_bytes() for f in (local.RUN/'app-sessions').glob('sess_*')),
              'pending MFA key not present in cleartext')
    otp=code(key[1],-1) if key else ''
    c.request('enroll.php',303,action='activate',password=password,code=otp)
    if login=='manager' and op=='issue':
        second_client=Client()
        second_client.request('enroll.php')
        second_client.request('enroll.php',403,action='verify',**pair)
    c.request('staff.php')
    c.request('staff.php',303,action='login',login=login,password=password,code=code(key[1]) if key else '')
    c.request('staff.php')
    return c

customer=Client()
def submit(limited=False):
    data=customer.request('contact.php')
    payload=dict(request=re.search('name="request" value="([^"]+)"',data)[1],policy='test-v1',
                 consent='yes',person_name='PRIVATE',email='client@example.invalid',service='web',
                 message='<i>PRIVATE</i>',client_type='person',inquiry_type='consult')
    customer.request('contact.php',403,csrf='bad',**payload)
    customer.request('contact.php',422,**{**payload,'consent':'no'})
    customer.request('contact.php',303,**payload)
    customer.request('contact.php',429 if limited else 303,**payload)
    check('HX-' in customer.request('contact.php?receipt'),'receipt')
submit()
check(sql('SELECT COUNT(*) FROM notification_outbox;')=='2','idempotent outbox')
check(sql('SELECT policy_version FROM inquiries;')=='test-v1','consent version')
owner=issue('manager','owner')
staff=issue('worker','staff')
staff.request('staff.php?id=1',404)
staff.request('staff.php?audit=1',403)
owner.request('staff.php?id=1',303,action='assign',staff_id='2')
check('&lt;i&gt;PRIVATE' in staff.request('staff.php?id=1'),'assigned and escaped')
staff.request('staff.php?id=1',403,action='hold',hold='1')
staff.request('staff.php?id=1',303,action='status',status='completed',previous='new')
staff.request('staff.php?id=1',409,action='status',status='new',previous='new')
renewed=issue('worker','staff','recover')
staff.request('staff.php?id=1',401)
renewed.request('staff.php?id=1')
check('PRIVATE' not in owner.request('staff.php?audit=1'),'audit minimization')

def dispatch(*responses):
    proc=subprocess.Popen(docker+['dev-only/release-tests/smtp.php',*responses],env=local.ENV,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
    assert proc.stdout.readline().strip()=='ready'
    states=cli('dispatch').splitlines()
    check(proc.wait(timeout=18)==0,'TLS SMTP dialog and minimized body')
    return states

check(dispatch('250','451')==['sent','failed'],'accepted and retry')
check(cli('dispatch')=='','backoff')
sql("UPDATE notification_outbox SET next_attempt=NOW() WHERE status='failed'; SELECT 1;")
check(dispatch('250')==['sent'],'retry accepted')
submit(limited=True)
check(dispatch('550','drop')==['rejected','unknown'],'permanent and ambiguous')
check(cli('dispatch')=='','no duplicate delivery')
outbox=sql("SELECT id FROM notification_outbox WHERE status='unknown';")
check('通知番号 '+outbox in owner.request('staff.php?audit=1'),'ambiguous result visible')
check(cli('reconcile',outbox,'accepted','SMTP-1234')=='resolved','provider confirmation')
cli('reconcile',outbox,'not-accepted','SMTP-1234',success=False)
check(cli('dispatch')=='','confirmation prevents duplicates')
check(cli('retention')=='','recent excluded')
sql("UPDATE inquiry_audit_events SET occurred_at=DATE_SUB(NOW(),INTERVAL 367 DAY) WHERE event_type='status_change'; SELECT 1;")
owner.request('staff.php?id=1',303,action='hold',hold='1')
cli('retention','erase','1','1','CASE-123',success=False)
check(cli('retention')=='','hold blocks erasure')
owner.request('staff.php?id=1',303,action='hold',hold='0')
check(cli('retention')=='1','retention screening')
check(cli('retention','erase','1','1','CASE-123')=='erased','erase')
check(sql("SELECT COUNT(*) FROM inquiries WHERE id=1 AND email='' AND message='' AND person_name='' AND erased_at IS NOT NULL;")=='1','personal fields removed')
owner.request('staff.php?id=1',404)
secret=secrets.token_hex(32)
archive='/runtime/app-sessions/archive-'+secrets.token_hex(8)
cli('key-vault','seal',archive,stdin=secret)
cli('key-vault','recover',archive,stdin='incorrect'*5,success=False)
keys=json.loads(cli('key-vault','recover',archive,stdin=secret))
check(all(keys[k]==cfg[k] for k in ['mfa_key','hmac_key']),'key backup and authorized recovery')
# Advance only the disposable rate-limit windows for the next independent procedure.
sql("UPDATE inquiry_rate_limits SET window_start=window_start-1800; SELECT 1;")
recovered=issue('manager','owner','recover')
owner.request('staff.php?audit=1',401)
recovered.request('staff.php?audit=1')
cli('accounts','disable','worker','staff','REF-0002')
renewed.request('staff.php?id=2',401)
expired=json.loads(cli('accounts','issue','inactive','admin','REF-0003'))
sql("UPDATE enrollment SET expires_at=DATE_SUB(NOW(),INTERVAL 1 MINUTE); SELECT 1;")
candidate=Client()
candidate.request('enroll.php')
candidate.request('enroll.php',403,action='verify',**expired)
check(sql("SELECT COUNT(*) FROM inquiry_staff WHERE staff_login='inactive' AND is_active=1;")=='0','expired proof cannot activate')
print('TOTAL',count)
