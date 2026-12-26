import { INPUT, findSafeVersions } from "./js/checker.js";
import { Desk } from "./js/desk.js";

export function registerActions(actions) {
  actions.register({
    name: "find_safe_versions",
    description: "For WordPress plugins at given versions, find the lowest version with no known security hole, and the update that looks like the fix but still leaves holes open. Returns facts and a link to the worst hole's record. Changes nothing. Call it before giving any version number.",
    effect: "read",
    inputSchema: INPUT,
    execute: ({ plugins }) => findSafeVersions(plugins),
  });
  actions.register({
    name: "show_check",
    description: "Call it only when the visitor asks to see the check on the page. Puts the plugins in the page's list, checks them and shows the answer with its chart. Replaces the list that is there. Returns the same facts as website_find_safe_versions.",
    effect: "write",
    inputSchema: INPUT,
    execute: ({ plugins }) => Desk.page.show(plugins),
  });
}
