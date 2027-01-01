// How often does a security fix leave another known hole open?
// Run: node docs/count-fixes.mjs [rows.csv]   (Node.js 22. It asks WordPress.org and PHPatch's public checker.)
import { compareVersions, inRange } from "./version.mjs";

const LIST = "https://api.wordpress.org/plugins/info/1.2/?action=query_plugins&request[browse]=popular&request[per_page]=100";
const CHECKER = "https://phpatch-safe-version.amplify.app/api/check";

const affects = (hole, version) => hole.ranges.some((r) => inRange(version, r));
const day = (date) => (date ?? "").slice(0, 10);

/**
 * One row for each release that fixed a hole. When a hole was fixed in several branches at once,
 * only the newest of those releases counts, so old branches don't inflate the number.
 */
export function fixes(plugin, holes) {
  const releases = new Map();
  for (const hole of holes) {
    const version = [...hole.patched].sort(compareVersions).at(-1);
    if (version && !affects(hole, version)) releases.set(version, [...(releases.get(version) ?? []), hole]);
  }
  return [...releases].map(([version, fixed]) => {
    const dates = fixed.map((h) => day(h.published)).sort();
    const open = holes.filter((h) => affects(h, version));
    return {
      plugin, version, fixed: fixed.length, firstPublished: dates[0], lastPublished: dates.at(-1),
      openToday: open.length,
      // Already public on the day the first of the fixed holes was published. That isn't the release day.
      openThatDay: open.filter((h) => h.published && day(h.published) <= dates[0]).length,
    };
  });
}

export async function measure(get = (...a) => fetch(...a)) {
  const { plugins } = await (await get(LIST)).json();
  const slugs = plugins.map((p) => p.slug);
  const rows = [];
  let dataFrom = "";
  for (let i = 0; i < slugs.length; i += 20) {
    const reply = await get(CHECKER, { method: "POST", body: JSON.stringify({ list: slugs.slice(i, i + 20).join("\n") }) });
    const data = await reply.json();
    if (!reply.ok) throw new Error(data.error);
    dataFrom = day(data.meta.builtAt);
    for (const r of data.results) rows.push(...fixes(r.slug, r.vulns));
  }
  return { dataFrom, plugins: slugs.length, rows };
}

export function summary({ dataFrom, plugins, rows }, year = "2026") {
  const count = (list, key) => {
    const hit = list.filter((r) => r[key]);
    return { of: list.length, releases: hit.length, percent: Math.round((1000 * hit.length) / list.length) / 10, plugins: new Set(hit.map((r) => r.plugin)).size };
  };
  return {
    dataFrom, year, plugins,
    anotherHoleKnownToday: count(rows.filter((r) => r.lastPublished.startsWith(year)), "openToday"),
    anotherHolePublicThatDay: count(rows.filter((r) => r.firstPublished.startsWith(year)), "openThatDay"),
  };
}

if (globalThis.process?.argv?.[1]?.endsWith("count-fixes.mjs")) {
  const found = await measure();
  console.log(JSON.stringify(summary(found), null, 2));
  if (process.argv[2]) (await import("node:fs")).writeFileSync(process.argv[2], ["plugin,release,holes_fixed,first_published,last_published,open_today,open_that_day", ...found.rows.map((r) => Object.values(r).join(","))].join("\n") + "\n");
}
