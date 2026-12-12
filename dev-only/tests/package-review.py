"""Build offline review archives. No remote calls, deployment or indexing."""
from hashlib import sha256
from html.parser import HTMLParser
from pathlib import Path
from subprocess import check_output, run
from tempfile import mkdtemp
from urllib.parse import urlsplit
from xml.etree import ElementTree as ET
from zipfile import ZipFile, ZIP_DEFLATED
import json
import re
import sys

TOOLS = Path(__file__).resolve().parent
ROOT = TOOLS.parents[1]
BASE = sys.argv[1] if len(sys.argv) > 1 else "https://review.example.invalid/"
if not re.fullmatch(r'https://(?:[a-z0-9-]+\.)+[a-z]{2,}/', BASE) or not urlsplit(BASE).hostname:
    raise SystemExit("HTTPSのサイトルートを指定してください")


class Metadata(HTMLParser):
    def __init__(self):
        super().__init__()
        self.values = {}

    def handle_starttag(self, tag, attrs):
        if tag != 'meta':
            return
        data = dict(attrs)
        key = data.get('name') or data.get('property')
        if key:
            if key in self.values:
                raise ValueError("メタ情報が重複しています")
            self.values[key] = data.get('content', '')


def archive(name, files):
    destination = output / name
    with ZipFile(destination, 'x', compression=ZIP_DEFLATED) as bundle:
        for source, relative in files:
            if source.resolve() != source or not source.is_file():
                raise ValueError('通常ファイルが必要です')
            bundle.writestr(relative, source.read_bytes())
    with ZipFile(destination) as bundle:
        if bundle.testzip() or sorted(bundle.namelist()) != sorted(rel for _, rel in files):
            raise ValueError('ZIP検証失敗')


candidate = Path(check_output(['node', TOOLS/'build-review.cjs'], text=True).strip())
trusted = candidate.with_suffix('.sha256')
run(['node', TOOLS/'verify-review.cjs', candidate, trusted], check=True, stdout=sys.stderr)
output = Path(mkdtemp(prefix='hayanex-review-'))
paths = sorted(p.relative_to(candidate).as_posix() for p in candidate.rglob('*') if p.is_file())
archive('information-8.zip', [(candidate/p, p) for p in paths])
(output/'information-8.sha256').write_bytes(trusted.read_bytes())
all_paths = paths + ['contact.html','privacy.html','legal.html','assets/js/contact-prototype.js']
archive('private-preview-11.zip', [(ROOT/p, p) for p in all_paths])

# Keep unapproved URLs out of both archives and keep all pages noindex.
sitemap = ET.Element('urlset', xmlns='http://www.sitemaps.org/schemas/sitemap/0.9')
metadata = {}
for page in sorted(p for p in all_paths if p.endswith('.html')):
    tags = Metadata()
    source = candidate/page if page in paths else ROOT/page
    tags.feed(source.read_text())
    values = tags.values
    if values.get('robots') != 'noindex, nofollow' or not all(
            values.get(k) for k in ('description','og:title','og:description','og:locale','og:type')):
        raise ValueError(page)
    url = BASE + ('' if page == 'index.html' else page)
    metadata[page] = {'canonical':url, 'og:url':url, 'og:title':values['og:title'],
                      'og:description':values['og:description'], 'og:site_name':'ハヤネクエンタープライズパートナーズ',
                      'og:image':BASE+'assets/images/logo-800.webp', 'twitter:card':'summary',
                      'review_only':True}
    if page in paths:
        ET.SubElement(ET.SubElement(sitemap,'url'),'loc').text = url
if len({item['og:title'] for item in metadata.values()}) != 11:
    raise ValueError('ページタイトルの重複')
ET.ElementTree(sitemap).write(output/'sitemap.draft.xml', encoding='utf-8', xml_declaration=True)
(output/'metadata.draft.json').write_text(json.dumps(metadata, ensure_ascii=False, indent=2))
(output/'archives.sha256').write_text(''.join(
    sha256(p.read_bytes()).hexdigest()+'  '+p.name+'\n' for p in sorted(output.glob('*.zip'))))
print(output)
