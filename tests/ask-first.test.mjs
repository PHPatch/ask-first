import assert from "node:assert/strict";
import test from "node:test";
import { fixes } from "../docs/count-fixes.mjs";
import { AskFirst } from "../agency/js/ask-first.js";
import { clientNamedIn } from "../agency/js/clients.js";
import { Plans, newer } from "../agency/js/plans.js";
import { AssistantMount } from "../agency/site.js";
import { findSafeVersions, readResult } from "../desk/js/checker.js";

const hole = { title: "RCE", score: 9.8, severity: "Critical", link: "https://example.com/1" };
const vulnerable = (slug, version, target, open, trap = null) => ({ slug, name: slug.toUpperCase(), version, verdict: "vulnerable", target, trap, vulns: Array(open).fill(hole), steps: [{ version, open }, { version: target, open: 0 }] });
const clear = (slug, version) => ({ slug, name: slug.toUpperCase(), version, verdict: "clear", target: null, trap: null, vulns: [], steps: [] });
/** WP Rocket as it was in December 2026: 3.24.2 fixes the worst hole and leaves two. */
const world = (list) => list.map(({ plugin, version }) => {
  if (plugin === "wp-rocket" && version === "3.24.1") return vulnerable(plugin, version, "3.24.4", 3, { version: "3.24.2", open: 2 });
  if (plugin === "wp-rocket" && version === "3.24.2") return vulnerable(plugin, version, "3.24.4", 2);
  if (plugin === "gone") return { ...clear(plugin, version), verdict: "unrecognised" };
  return clear(plugin, version);
});
const desk = async (list) => ({ ok: true, checked: world(list).map(readResult), dataFrom: "2026-12-26", credit: "c" });
const gate = (over = {}) => new AskFirst({ desk: "https://desk.example/", confirm: async () => true, ask: desk, ...over });

test("the desk names the version to stop at and the one to skip", () => {
  const r = readResult(world([{ plugin: "wp-rocket", version: "3.24.1" }])[0]);
  assert.deepEqual([r.status, r.updateTo, r.dontStopAt, r.knownHoles], ["update", "3.24.4", { version: "3.24.2", stillOpen: 2 }, 3]);
  assert.match(r.advice, /Don't stop at 3\.24\.2: it still has 2 known holes\./);
});

test("the desk says so when it can't check, and never guesses", async () => {
  const down = await findSafeVersions([{ plugin: "a", version: "1" }], async () => { throw new Error("offline"); });
  assert.equal(down.ok, false);
  assert.match(down.reason, /nothing was checked/);
  assert.equal((await findSafeVersions([])).ok, false);
  assert.equal((await findSafeVersions(Array(21).fill({ plugin: "a", version: "1" }))).ok, false);
  let sent;
  await findSafeVersions([{ plugin: "a\nb 1.0", version: "2" }], async (_, o) => { sent = JSON.parse(o.body).list; return new Response(JSON.stringify({ results: [], meta: { builtAt: "2026-12-26T0", mode: "live" } })); });
  assert.equal(sent.split("\n").length, 1, "a name can't smuggle in another line");
});

test("nothing leaves the page before the visitor agrees, and only once per tab", async () => {
  let calls = 0, asked = [];
  const g = gate({ confirm: async (x) => { asked.push(x); return asked.length > 1; }, ask: async (l) => { calls++; return desk(l); } });
  const list = [{ plugin: "wp-rocket", version: "3.24.4" }];
  const no = await g.check(list);
  assert.deepEqual([no.ok, no.declined, calls], [false, true, 0]);
  assert.deepEqual(asked[0], { origin: "https://desk.example", plugins: list });
  assert.equal((await g.check(list)).ok, true);
  assert.equal((await g.check(list)).ok, true);
  assert.deepEqual([asked.length, calls], [2, 2]);
});

test("a version with a hole, an unknown plugin or no answer never passes", async () => {
  const half = await gate().check([{ plugin: "wp-rocket", version: "3.24.2" }]);
  assert.match(half.reason, /WP-ROCKET 3\.24\.2 still has 2 known holes\. The lowest version with none is 3\.24\.4\./);
  assert.equal((await gate().check([{ plugin: "gone", version: "1.0" }])).ok, false);
  assert.equal((await gate({ ask: async () => ({ ok: true, checked: [], dataFrom: "x" }) }).check([{ plugin: "a", version: "1" }])).ok, false);
  assert.equal((await gate({ ask: async () => { throw new Error("timeout"); } }).check([{ plugin: "a", version: "1" }])).ok, false);
});

test("two answers for one plugin: the worse one counts, in either order", async () => {
  const good = { plugin: "a", installed: "1", status: "nothing_known" };
  const bad = { plugin: "a", name: "A", installed: "1", status: "update", knownHoles: 1, updateTo: "2" };
  for (const checked of [[good, bad], [bad, good]])
    assert.match((await gate({ ask: async () => ({ ok: true, checked, dataFrom: "x" }) }).check([{ plugin: "a", version: "1" }])).reason, /still has 1 known hole\./);
});

test("the plan keeps the agency's rules", async () => {
  const p = new Plans(gate());
  const bad = await p.plan("bakery", [{ plugin: "redirection", version: "5.8.1" }, { plugin: "wp-rocket", version: "3.24.2" }]);
  assert.equal(bad.ok, false);
  assert.equal(p.plans.size, 0, "all or nothing");
  for (const u of [[{ plugin: "wp-rocket", version: "3.24.1" }], [{ plugin: "wp-rocket", version: "3.20" }], [{ plugin: "nope", version: "9" }], [], [{ plugin: "wp-rocket", version: "3.24.4" }, { plugin: "wp-rocket", version: "3.24.5" }]])
    assert.equal((await p.plan("bakery", u)).ok, false, JSON.stringify(u));
  const good = await p.plan("bakery", [{ plugin: "wp-rocket", version: "3.24.4" }]);
  assert.deepEqual([good.ok, good.version], [true, 1]);
  assert.match(p.checkApproval({ client: "bakery", expectedVersion: 0 }).reason, /changed/);
  const look = p.checkApproval({ client: "bakery", expectedVersion: 1 });
  assert.equal(look.details["Not in this plan"], "Redirection 5.0, Contact Form 7 5.3.1");
  assert.equal(p.plans.get("bakery").approved, false, "looking changes nothing");
  assert.equal((await p.approve({ client: "bakery", expectedVersion: 1 })).ok, true);
  assert.equal((await p.approve({ client: "bakery", expectedVersion: 2 })).ok, false, "only once");
  assert.equal((await p.plan("bakery", [{ plugin: "wp-rocket", version: "3.24.5" }])).ok, false, "locked");
});

test("an approval during a check isn't undone", async () => {
  let release;
  const slow = gate({ ask: async (l) => { if (l[0].plugin === "redirection") await new Promise((r) => { release = r; }); return desk(l); } });
  const p = new Plans(slow);
  await p.plan("bakery", [{ plugin: "wp-rocket", version: "3.24.4" }]);
  const late = p.plan("bakery", [{ plugin: "redirection", version: "5.8.1" }]);
  await new Promise((r) => setTimeout(r, 5));
  assert.equal((await p.approve({ client: "bakery", expectedVersion: 1 })).ok, true);
  release();
  assert.equal((await late).ok, false);
  assert.equal(p.plans.get("bakery").items[0].plugin, "wp-rocket");
});

test("versions compare by number", () => assert.deepEqual([newer("3.24.10", "3.24.9"), newer("5.0", "5.0.0"), newer("5.0.1", "5.0"), newer("4.9", "5.0"), newer("5.0", "5.0-beta2"), newer("5.0-rc1", "5.0"), newer("5.1-beta", "5.0")], [true, false, true, false, true, false, true]));

test("a request to another site that names a client is caught", () => {
  for (const t of ["Which versions are safe on Example Bakery: wp-rocket 3.24.1?", "the bakery's wp-rocket", "EXAMPLE  bikes: woocommerce 8.0.0"]) assert.ok(clientNamedIn(t), t);
  assert.equal(clientNamedIn("Check wp-rocket 3.24.1, redirection 5.0, contact-form-7 5.3.1"), null);
});

test("a hole that becomes known after the plan was saved stops the approval", async () => {
  let known = false;
  const p = new Plans(gate({ ask: async (l) => known ? { ok: true, dataFrom: "x", checked: l.map(({ plugin, version }) => ({ plugin, name: plugin, installed: version, status: "update", knownHoles: 1, updateTo: "9" })) } : desk(l) }));
  await p.plan("bakery", [{ plugin: "wp-rocket", version: "3.24.4" }]);
  known = true;
  const no = await p.approve({ client: "bakery", expectedVersion: 1 });
  assert.match(no.reason, /^Not approved\. wp-rocket 3\.24\.4 still has 1 known hole\./);
  assert.equal(p.plans.get("bakery").approved, false);
  known = false;
  const [one, two] = await Promise.all([1, 1].map((v) => p.approve({ client: "bakery", expectedVersion: v })));
  assert.deepEqual([one.ok, two.ok], [true, false], "two clicks make one work order");
});

test("the client-name rule runs before the consent step, so \"Always allow\" can't skip it", async () => {
  const shown = [];
  const engine = { requestConsent: async (info) => { shown.push(info.requestText); return "always"; } };
  AssistantMount.keepClientsPrivate(engine);
  await assert.rejects(engine.requestConsent({ requestText: "Example Bakery: wp-rocket 3.24.1" }), /Nothing was sent/);
  assert.equal(shown.length, 0);
  assert.equal(await engine.requestConsent({ requestText: "wp-rocket 3.24.1" }), "always");
});

test("an approval bundled with another action runs nothing", async () => {
  globalThis.document = { URL: "https://agency.example/" };
  try {
    const item = (action) => ({ action, origin: "https://agency.example", effect: "irreversible", arguments: {} });
    await assert.rejects(AssistantMount.review([item("approve_plan"), item("other")]), /Nothing ran/);
  } finally { delete globalThis.document; }
});

test("the count uses only the newest fix, and only holes public that day", () => {
  const to = (v) => [{ from: "*", fromInc: true, to: v, toInc: false }];
  const rows = fixes("x", [
    { patched: ["1.9", "2.0"], ranges: [{ from: "*", fromInc: true, to: "1.9", toInc: false }, { from: "1.10", fromInc: true, to: "2.0", toInc: false }], published: "2026-02-01" },
    { patched: ["3.0"], ranges: to("3.0"), published: "2026-01-01" },
    { patched: ["4.0"], ranges: to("4.0"), published: "2026-05-01" },
  ]);
  assert.deepEqual(rows.map((r) => [r.version, r.openThatDay, r.openToday]), [["2.0", 1, 2], ["3.0", 0, 1], ["4.0", 0, 0]]);
});

test("a release that fixed several holes is dated by the first one", () => {
  const to = (v) => [{ from: "*", fromInc: true, to: v, toInc: false }];
  const [row] = fixes("x", [
    { patched: ["2.0"], ranges: to("2.0"), published: "2026-04-14" },
    { patched: ["2.0"], ranges: to("2.0"), published: "2026-11-17" },
    { patched: ["3.0"], ranges: to("3.0"), published: "2026-11-04" },
  ]);
  assert.deepEqual([row.version, row.firstPublished, row.openThatDay, row.openToday], ["2.0", "2026-04-14", 0, 1]);
});

test("the WordPress guard", async (t) => {
  const { spawnSync } = await import("node:child_process");
  const run = spawnSync("php", ["tests/guard.php"], { encoding: "utf8" });
  if (run.error) return t.skip("needs PHP");
  assert.match(run.stdout, /^\d+ checks passed/, run.stdout + run.stderr);
});
