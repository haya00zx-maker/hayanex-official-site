"""Offline file switch rehearsal. Only writes to its own temporary directory."""
from pathlib import Path
from tempfile import TemporaryDirectory
from subprocess import CalledProcessError, run
from zipfile import ZipFile
import sys

bundle = Path(sys.argv[1]).resolve()
verify = Path(__file__).with_name('verify-review.cjs').resolve()
with TemporaryDirectory(prefix='hayanex-rehearsal-') as temp:
    root = Path(temp)
    live = root / 'current'
    for name in ('previous', 'candidate', 'maintenance'):
        (root/name).mkdir()
    (root/'previous/index.html').write_text('previous')
    (root/'maintenance/index.html').write_text('maintenance')
    with ZipFile(bundle/'information-8.zip') as archive:
        files = archive.namelist()
        if len(set(files)) != 14 or len(files) != 14 or any(
            Path(f).is_absolute() or '..' in Path(f).parts for f in files
        ):
            raise ValueError('Invalid archive paths')
        archive.extractall(root/'candidate')

    def switch(name):
        if name == 'candidate':
            run(['node', verify, root/name, bundle/'information-8.sha256'], check=True, capture_output=True)
        staged = root/'switch'
        staged.symlink_to(name, target_is_directory=True)
        staged.replace(live)

    switch('previous')
    switch('candidate')
    assert 'ハヤネク' in (live/'index.html').read_text()
    print('PASS: candidate switch')
    switch('maintenance')
    assert (live/'index.html').read_text() == 'maintenance'
    print('PASS: suspension')
    switch('previous')
    assert (live/'index.html').read_text() == 'previous'
    print('PASS: rollback')
    (root/'candidate/index.html').write_text('changed')
    try:
        switch('candidate')
    except CalledProcessError:
        assert (live/'index.html').read_text() == 'previous'
        print('PASS: changed candidate blocked')
    else:
        raise RuntimeError('Integrity failure')
