import assert from "node:assert/strict";
import fs from "node:fs";
import { createRequire } from "node:module";
const puppeteer = createRequire(import.meta.url)("puppeteer-core");
const browser = await puppeteer.launch({
  browser: "firefox", executablePath: process.env.FIREFOX_PATH,
  headless: true, env: process.env,
});
try {
  const pages = fs.readdirSync(new URL("../", import.meta.url)).filter(f => f.endsWith(".html"));
  assert.equal(pages.length, 11);
  for (const width of [375, 768, 1440]) {
    const [page] = await browser.pages();
    await page.setViewport({width, height: 900});
    for (const file of pages) {
      const response = await page.goto("http://127.0.0.1:8000/" + file);
      assert.equal(response.status(), 200);
      assert(await page.evaluate(() => document.querySelectorAll("h1").length === 1 &&
        document.documentElement.scrollWidth <= innerWidth &&
        Array.from(document.images).every(i => i.naturalWidth > 0)), file);
      if (width === 375) {
        await page.click(".nav-toggle");
        await page.waitForSelector('.nav-toggle[aria-expanded="true"]');
        await page.keyboard.press("Escape");
        await page.waitForSelector('.nav-toggle[aria-expanded="false"]');
      }
      console.log("PASS", file, width);
    }
  }
} finally { await browser.close(); }
