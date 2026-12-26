// Asks PHPatch Safe Version about plugins and turns its answer into short, plain facts.
// The page, its assistant and other sites' agents all go through this one function.
export const CHECKER = "https://phpatch-safe-version.amplify.app/api/check";
export const MAX_PLUGINS = 20;
export const CREDIT = "Vulnerability data: Wordfence Intelligence, © Defiant Inc.; CVE, © The MITRE Corporation. Licences: https://phpatch-safe-version.amplify.app/licences";

const major = (v) => Number(/^\d+/.exec(v ?? "")?.[0] ?? 0);
const holes = (n) => `${n} known ${n === 1 ? "hole" : "holes"}`;

/** One plugin's answer. Every number and version comes from the checker, none from a model. */
export function readResult(r) {
  const base = { plugin: r.slug ?? r.name, name: r.name, installed: r.version, knownHoles: r.vulns.length, updateTo: null, dontStopAt: null };
  const top = r.vulns[0];
  if (top) base.worst = { title: top.title, score: top.score, severity: top.severity, link: top.link };
  if (r.verdict === "vulnerable" && r.target) {
    const trap = r.trap ? { version: r.trap.version, stillOpen: r.trap.open } : null;
    return {
      ...base, status: "update", updateTo: r.target, dontStopAt: trap, majorUpdate: major(r.target) > major(r.version),
      steps: r.steps,
      advice: `${holes(r.vulns.length)}. Update to ${r.target} or later.${trap ? ` Don't stop at ${trap.version}: it still has ${holes(trap.stillOpen)}.` : ""}`,
    };
  }
  if (r.verdict === "vulnerable") return { ...base, status: "no_fix", advice: `${holes(r.vulns.length)} and no fixed version is known. Turn it off and replace it.` };
  if (r.verdict === "closed") return { ...base, status: "removed", advice: "Removed from WordPress.org, so it won't get updates. Plan to replace it." };
  if (r.verdict === "clear" || r.verdict === "minor") return { ...base, status: "nothing_known", advice: "Nothing significant is known for this version. That isn't proof that it's safe." };
  if (r.verdict === "odd-version") return { ...base, status: "not_checked", advice: "This version doesn't match a known release. Check the number." };
  return { ...base, status: "not_checked", advice: "Couldn't tell which plugin this is, or its version is missing. Give its folder name, such as wp-rocket, and its version." };
}

/**
 * Finds the version each plugin can stop at.
 * Refuses by returning {ok: false, reason}; it never guesses when the checker is away.
 */
export async function findSafeVersions(plugins, fetcher = fetch) {
  if (!Array.isArray(plugins) || !plugins.length) return { ok: false, reason: "Give at least one plugin and its version." };
  if (plugins.length > MAX_PLUGINS) return { ok: false, reason: `Check up to ${MAX_PLUGINS} plugins at a time.` };
  const lines = plugins.map(({ plugin, version }) => `${String(plugin).replace(/[\r\n]+/g, " ").trim()} ${String(version ?? "").trim()}`.trim());
  let data;
  try {
    const answer = await fetcher(CHECKER, { method: "POST", credentials: "omit", body: JSON.stringify({ list: lines.join("\n") }) });
    data = await answer.json();
    if (!answer.ok) return { ok: false, reason: data?.error ?? "The checker refused this list." };
  } catch {
    return { ok: false, reason: "PHPatch's checker didn't answer, so nothing was checked. Try again in a minute." };
  }
  return { ok: true, checked: data.results.map(readResult), dataFrom: data.meta.builtAt.slice(0, 10), sampleData: data.meta.mode !== "live", credit: CREDIT };
}

/** The action's input, the same on this page and for other sites. */
export const INPUT = {
  type: "object",
  additionalProperties: false,
  required: ["plugins"],
  properties: {
    plugins: {
      type: "array", minItems: 1, maxItems: MAX_PLUGINS, description: "The plugins to check.",
      items: {
        type: "object", additionalProperties: false, required: ["plugin", "version"],
        properties: {
          plugin: { type: "string", minLength: 1, maxLength: 120, description: "The plugin's folder name, such as wp-rocket, or its full name." },
          version: { type: "string", minLength: 1, maxLength: 40, description: "The version to check, such as 3.24.1." },
        },
      },
    },
  },
};
