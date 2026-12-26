// What this site shares with other websites' agents: one read, open to every site.
// It returns only what the public page shows, and it can't change anything.
import { INPUT, findSafeVersions } from "../js/checker.js";

export function registerActions(actions) {
  actions.register({
    name: "find_safe_versions",
    description: "For WordPress plugins at given versions, find the lowest version with no known security hole, and the update that looks like the fix but still leaves holes open. Returns facts and a link to the worst hole's record. Changes nothing. Call it before giving any version number.",
    effect: "read",
    availability: "bridge",
    callerOrigins: ["*"],
    inputSchema: INPUT,
    execute: ({ plugins }) => findSafeVersions(plugins),
  });
}
