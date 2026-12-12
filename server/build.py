"""Offline XServer review bundle. Build only from an explicit allowlist."""
import hashlib
import json
import os
from pathlib import Path
import tempfile
import zipfile

server=Path(__file__).resolve().parent
root=server.parent
pages='index about activities business-web business-system business-support faq pricing privacy legal'.split()
assets='css/site.css js/navigation-boot.js js/site.js images/logo-160.webp images/logo-480.webp images/logo-800.webp'.split()
libraries=('DatabaseConnection InquiryRateLimiter InquiryRepository InquiryValidator StaffAuth '
           'StaffPermissions StaffSessionPolicy StaffSessionStorage StaffInquiryList StaffLoginLimiter '
           'StaffLoginRatePolicy StaffTotp StaffMfaCrypto MailTransport').split()
private='backup.php bootstrap.php web.php auth.php accounts.php dispatch.php reconcile.php retention.php key-vault.php schema.sql config.example.json .htaccess'.split()
public='contact.php enroll.php staff.php service.css .htaccess'.split()

def read(path):
    if path.resolve()!=path or not path.is_file():
        raise ValueError('Invalid input file')
    return path.read_bytes()

def build():
    files={}
    for slug in pages:
        html=read(root/(slug+'.html')).decode()
        if 'content="noindex, nofollow"' not in html:
            raise ValueError('Review noindex required')
        html=html.replace('contact.html','contact.php')
        files['public_html/'+slug+'.html']=html.encode()
    for name in assets:
        files['public_html/assets/'+name]=read(root/'assets'/name)
    for path in (['private/'+f for f in private]+['private/lib/'+f+'.php' for f in libraries]+
                 ['public_html/'+f for f in public]):
        files[path]=read(server/path)
    default=json.loads(files['private/config.example.json'])
    if any(default[k] is not False for k in ('enabled','intake','delivery_enabled')):
        raise ValueError('Release switches must be off')
    for name,content in files.items():
        if name.endswith('.php') and any(v in content for v in
           (b'dev-only',b'example.invalid',b'hayanex_http_test',b'HAYANEX_DEV_',b'fixtures.json')):
            raise ValueError('Development dependency: '+name)
    return files

if __name__=='__main__':
    os.umask(0o077)
    files=build()
    out=Path(tempfile.mkdtemp(prefix='hayanex-xserver-'))
    archive=out/'xserver-review.zip'
    with zipfile.ZipFile(archive,'x',compression=zipfile.ZIP_DEFLATED) as z:
        for name,content in sorted(files.items()):
            item=zipfile.ZipInfo(name)
            item.compress_type=zipfile.ZIP_DEFLATED
            item.external_attr=(0o100600 if name.startswith('private/') else 0o100644)<<16
            z.writestr(item,content)
    with zipfile.ZipFile(archive) as z:
        if set(z.namelist())!=set(files) or any(z.read(p)!=v for p,v in files.items()):
            raise ValueError('Archive mismatch')
    (out/'files.sha256').write_text(''.join(hashlib.sha256(v).hexdigest()+'  '+k+'\n' for k,v in sorted(files.items())))
    (out/'archive.sha256').write_text(hashlib.sha256(archive.read_bytes()).hexdigest()+'  '+archive.name+'\n')
    print(out)
