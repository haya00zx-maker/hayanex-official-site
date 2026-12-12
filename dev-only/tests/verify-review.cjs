// 承認対象と配置予定ファイルを比較する。検査対象の内容は実行しない。
"use strict";
const fs = require("node:fs");
const path = require("node:path");
const { createHash } = require("node:crypto");
const assert = require("node:assert/strict");

function manifest(directory) {
  const files = [];
  function walk(relative) {
    const current = path.join(directory, relative);
    const stat = fs.lstatSync(current);
    if (stat.isDirectory()) {
      for (const name of fs.readdirSync(current).sort()) {
        assert.match(name, /^[a-zA-Z0-9_.-]+$/);
        walk(path.join(relative, name));
      }
    } else {
      assert(stat.isFile() && stat.nlink === 1, "リンク・特殊ファイルを拒否");
      const hash = createHash("sha256").update(fs.readFileSync(current)).digest("hex");
      files.push(hash + "  " + relative);
    }
  }
  walk("");
  assert.equal(files.length, 14, "案内8ページと資産6件が必要です");
  return files.join("\n") + "\n";
}
module.exports = manifest;
if (require.main === module) {
  const [directory, trusted] = process.argv.slice(2);
  if (!directory || !trusted) throw new Error("配置候補と審査済み一覧のパスが必要です");
  if (manifest(directory) !== fs.readFileSync(trusted, "utf8"))
    throw new Error("審査済みの構成または内容と異なります");
  console.log("PASS: 14ファイルのパスとSHA-256が一致");
}
