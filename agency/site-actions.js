import { Agency } from "./js/agency.js";
import { CLIENTS } from "./js/clients.js";

const CLIENT = { type: "string", enum: CLIENTS.map((c) => c.id), description: "The client's id from website_get_client_sites." };

export function registerActions(actions) {
  actions.register({
    name: "get_client_sites",
    description: "Read the agency's clients, each site's plugins with installed versions, the update plans and their version number. Call it before answering about a client, and again in each turn that needs it: staff also use the page.",
    effect: "read",
    inputSchema: { type: "object", properties: {}, additionalProperties: false },
    execute: () => Agency.page.getState(),
  });
  actions.register({
    name: "plan_updates",
    description: "Call it only when the visitor asks to plan or change updates. Replaces one client's update plan. The page's code first checks every version with PHPatch and refuses the whole plan if one still has a known hole. Returns the plan and its version number, or ok false with the reason. Does not approve or install anything.",
    effect: "write",
    inputSchema: {
      type: "object", additionalProperties: false, required: ["client", "updates"],
      properties: {
        client: CLIENT,
        updates: {
          type: "array", minItems: 1, maxItems: 20, description: "Every update in the plan. Leave out plugins that stay as they are.",
          items: { type: "object", additionalProperties: false, required: ["plugin", "version"], properties: {
            plugin: { type: "string", minLength: 1, maxLength: 120, description: "The plugin's folder name from website_get_client_sites." },
            version: { type: "string", minLength: 1, maxLength: 40, description: "The version to update to, from PHPatch's answer or the visitor." },
          } },
        },
      },
    },
    execute: (args) => Agency.page.planUpdates(args),
  });
  actions.register({
    name: "approve_plan",
    description: "Call it only when the visitor asks to approve. In the same turn, first call website_get_client_sites and use its version. The browser asks the visitor to confirm. Sends the work order to the update team and locks the plan. Returns the work order number.",
    effect: "irreversible",
    inputSchema: {
      type: "object", additionalProperties: false, required: ["client", "expectedVersion"],
      properties: { client: CLIENT, expectedVersion: { type: "integer", minimum: 0, description: "The latest version number in this turn, from website_get_client_sites or website_plan_updates." } },
    },
    execute: (args) => Agency.page.approvePlan(args),
  });
}
