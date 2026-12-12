"""Extract exactly the release ZIP, outside the checkout."""
import hashlib
from pathlib import Path
import subprocess
import sys
import tempfile
import zipfile
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'runtime'))
import local


def stage():
    output=Path(subprocess.check_output([sys.executable,'-B',local.ROOT/'server/build.py'],text=True).strip())
    work=Path(tempfile.mkdtemp(dir=local.RUN))
    with zipfile.ZipFile(output/'xserver-review.zip') as z:
        z.extractall(work)
    subprocess.run(['sha256sum','--quiet','-c',output/'files.sha256'],cwd=work,check=True)
    link=local.RUN/'release-package'
    temp=work.with_suffix('.link')
    temp.symlink_to(work.name)
    temp.replace(link)
    return hashlib.sha256((work/'public_html/privacy.html').read_bytes()).hexdigest()


def create_schema():
    import secrets
    name='release_test_'+secrets.token_hex(5)
    password=secrets.token_hex(32)
    grants={
        'inquiry_staff':'SELECT,INSERT,UPDATE', 'inquiry_staff_mfa':'SELECT,INSERT,UPDATE,DELETE',
        'enrollment':'SELECT,INSERT,DELETE','inquiries':'SELECT,INSERT,UPDATE',
        'notification_outbox':'SELECT,INSERT,UPDATE','staff_login_windows':'SELECT,INSERT,UPDATE',
        'inquiry_assignments':'SELECT,INSERT,UPDATE,DELETE','inquiry_requests':'SELECT,INSERT,UPDATE',
        'inquiry_sequences':'SELECT,INSERT,UPDATE','inquiry_rate_limits':'SELECT,INSERT,UPDATE',
        'inquiry_audit_events':'SELECT,INSERT','staff_events':'SELECT,INSERT','delivery_events':'SELECT,INSERT',
    }
    local.sql(f"CREATE DATABASE {name} CHARACTER SET utf8mb4; USE {name};\n"+
              (local.RUN/'release-package/private/schema.sql').read_text()+
              f"\nCREATE USER '{name}'@'%' IDENTIFIED BY '{password}';"+
              ''.join(f"GRANT {rights} ON {name}.{table} TO '{name}'@'%';" for table,rights in grants.items()))
    return name,password
