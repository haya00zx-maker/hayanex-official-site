"use strict";
const fs = require("node:fs");
const assert = require("node:assert/strict");
const crypto = require("node:crypto");
const { chromium } = require("playwright");
const dir = process.env.HAYANEX_DEV_RUNTIME || "/tmp/hayanex-private-20261109";
const cert = new crypto.X509Certificate(fs.readFileSync(dir + "/tls.crt"));
const pin = crypto.createHash("sha256").update(cert.publicKey.export({ type:"spki", format:"der" })).digest("base64");
const axe = fs.readFileSync(require.resolve("axe-core/axe.min.js"), "utf8");
(async () => {
  const browser = await chromium.launch({executablePath:"/usr/bin/chromium",
    args:["--no-sandbox","--ignore-certificate-errors-spki-list="+pin]});
  try {
    for (const width of [375,768,1440]) {
      const page = await browser.newPage({viewport:{width,height:900}});
      for (const path of ["enroll.php","staff.php","contact.php"]) {
        const r = await page.goto("https://127.0.0.1:24443/"+path);
        assert.equal(r.status(),200);
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth &&
          document.styleSheets.length===2 && document.forms.length>0));
        await page.evaluate(axe);
        const issues = await page.evaluate(async () => (await axe.run(document,{
          runOnly:{type:"tag",values:["wcag2a","wcag2aa","wcag21a","wcag21aa"]}
        })).violations.map(v=>v.id));
        assert.deepEqual(issues,[]);
        console.log("PASS",path,width);
      }
      await page.close();
    }
  } finally {await browser.close();}
})().catch(e=>{console.error(e.message);process.exitCode=1;});
