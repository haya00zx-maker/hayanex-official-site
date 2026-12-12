"""WebKitGTK 4.1 test of loopback pages. Requires Gtk 3 and PyGObject."""
import json
from pathlib import Path
import gi
gi.require_version("Gtk", "3.0")
gi.require_version("WebKit2", "4.1")
from gi.repository import Gtk, WebKit2, GLib

pages = sorted(Path(__file__).resolve().parents[1].glob("*.html"))
assert len(pages) == 11
cases = iter((width, page.name) for width in (375, 768, 1440) for page in pages)
window = Gtk.Window()
view = WebKit2.WebView()
window.add(view)
window.show_all()
passed = 0
script = """
(() => {
 const button = document.querySelector('.nav-toggle');
 if (innerWidth === 375) {
   button.click();
   if (button.getAttribute('aria-expanded') !== 'true') return 'menu';
   button.click();
   if (button.getAttribute('aria-expanded') !== 'false') return 'close';
 }
 return JSON.stringify([innerWidth,document.documentElement.scrollWidth,
   document.querySelectorAll('h1').length,
   [...document.images].every(i => i.complete && i.naturalWidth > 0)]);
})()
"""


def advance():
    global current
    current = next(cases, None)
    if current is None:
        Gtk.main_quit()
        return
    width, file = current
    window.resize(width, 900)
    view.load_uri("http://127.0.0.1:8000/" + file)


def verified(browser, result):
    global passed
    actual = browser.evaluate_javascript_finish(result).to_string()
    if json.loads(actual) != [current[0], current[0], 1, True]:
        print("FAIL", current, actual)
        Gtk.main_quit()
        return
    print("PASS", *current)
    passed += 1
    GLib.idle_add(advance)


def loaded(browser, event):
    if event == WebKit2.LoadEvent.FINISHED:
        GLib.timeout_add(200, lambda: browser.evaluate_javascript(
            script, -1, None, None, None, verified))


view.connect("load-changed", loaded)
GLib.idle_add(advance)
GLib.timeout_add_seconds(90, Gtk.main_quit)
Gtk.main()
if passed != 33:
    raise SystemExit(1)
