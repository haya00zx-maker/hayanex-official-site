"""Exercise the packaged vault against the disposable database after suite.py."""
import json, secrets, sys, tempfile, subprocess, os, re
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'runtime'))
import local
from stage import stage
stage()
cfg=json.loads((local.RUN/'release.json').read_text())
source=cfg['database']['schema']
assert re.fullmatch('release_test_[a-f0-9]{10}',source)
target='restore_test_'+secrets.token_hex(5)
os.umask(0o077)
with tempfile.TemporaryDirectory(dir=local.RUN/'app-sessions') as d:
    path=Path(d)
    (path/'pass').write_text(secrets.token_hex(32))
    def vault(op,src,dst,ok=True):
        base='/runtime/app-sessions/'+path.name+'/'
        proc=subprocess.run(local.DK+['exec','hayanex-release-test','php',
            '/runtime/release-package/private/backup.php',op,base+'pass',base+src,base+dst],
            capture_output=True,env=local.ENV)
        assert (proc.returncode==0)==ok and (path/dst).exists()==ok
    with (path/'dump').open('wb') as f:
        local.docker(['exec','--env-file',str(local.RUN/'db-admin.env'),local.DB,
            'mariadb-dump','--socket=/run/mysqld/mysql.sock','-uroot','--single-transaction',
            '--skip-lock-tables','--no-tablespaces',source],stdout=f)
    vault('seal','dump','sealed')
    assert (path/'dump').read_bytes() not in (path/'sealed').read_bytes()
    vault('open','sealed','restored')
    assert (path/'dump').read_bytes()==(path/'restored').read_bytes()
    print('PASS: encrypted dump round trip')
    (path/'broken').write_bytes((path/'sealed').read_bytes()[:-1])
    vault('open','broken','partial',False)
    print('PASS: incomplete backup rejected')
    local.sql(f'CREATE DATABASE {target} CHARACTER SET utf8mb4; USE {target};\n'+(path/'restored').read_text())
    def checksums(name):
        tables=local.sql(f'SHOW TABLES FROM {name}').splitlines()[1:]
        assert len(tables)>=12 and all(re.fullmatch('[a-z_]+',t) for t in tables)
        rows=local.sql('CHECKSUM TABLE '+','.join(name+'.'+t for t in tables)).splitlines()[1:]
        assert len(rows)==len(tables) and all(row.split()[-1].isdigit() for row in rows)
        return {row.split()[0].split('.')[-1]:row.split()[-1] for row in rows}
    expected=checksums(source)
    assert expected==checksums(target)
    print('PASS: restored tables',len(expected))
