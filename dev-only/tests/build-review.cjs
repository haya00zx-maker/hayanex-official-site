// 案内ページの審査用。公開・アップロードは行わない。
"use strict";
const fs = require("node:fs");
const path = require("node:path");
const { execFileSync } = require("node:child_process");
const root = path.resolve(__dirname, "../..");
const output = fs.mkdtempSync("/tmp/hayanex-review-site-");
const pages = [
  "index", "about", "activities", "faq", "pricing",
  "business-support", "business-system", "business-web",
];
function read(file) {
  const source = path.join(root, file);
  if (fs.realpathSync(source) !== source || !fs.statSync(source).isFile())
    throw new Error("通常ファイル以外は対象外です " + file);
  return fs.readFileSync(source);
}
for (const name of pages) {
  const file = name + ".html";
  const html = read(file).toString("utf8")
    .replaceAll("代表確認用の制作版です。最終承認前・お問い合わせ受付前です。",
      "現在はサービスのご案内のみです。お問い合わせ・お申し込みの受付は開始していません。")
    .replace(/<a\b[^>]*\bhref="(?:contact|privacy|legal)\.html"[^>]*>[^<]*<\/a\s*>/gu, "")
    .replace("検証画面への入力はお問い合わせとして受け付けません。", "")
    .replace("検証画面では架空データによる入力形式の確認だけができます。", "")
    .replace("問い合わせ画面から送信できますか？", "現在、問い合わせはできますか？")
    .replace("送信できません。架空データによる入力形式の確認だけを行います。", "現在は受付前です。")
    .replace(/^[ \t]+$/gm, "");
  if (/検証画面|架空データ|下書き|制作版|contact\.html|privacy\.html|legal\.html/u.test(html))
    throw new Error("除外対象への言及が残っています " + file);
  fs.writeFileSync(path.join(output, file), html);
}
for (const asset of [
  "css/site.css", "js/site.js", "js/navigation-boot.js",
  "images/logo-160.webp", "images/logo-480.webp", "images/logo-800.webp",
]) {
  const dest = path.join(output, "assets", asset);
  fs.mkdirSync(path.dirname(dest), { recursive: true });
  fs.writeFileSync(dest, read("assets/" + asset));
}
execFileSync(process.execPath, [path.join(__dirname, "check-release-scope.js"), output],
  { stdio: ["ignore", 2, 2] });
fs.writeFileSync(output + ".sha256", require("./verify-review.cjs")(output), { flag: "wx", mode: 0o600 });
console.log(output);
