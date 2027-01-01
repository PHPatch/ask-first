/**
 * Ask First: a gate any website can put in front of its own plugin updates.
 *
 *   import { AskFirst } from "./ask-first.js";
 *   const gate = new AskFirst({ desk: "https://desk.example", confirm: askTheVisitor });
 *   const answer = await gate.check([{ plugin: "wp-rocket", version: "3.24.2" }]);
 *   if (!answer.ok) stop(answer.reason);
 *
 * It asks an Update Desk through that desk's own action bridge. The visitor sees the
 * desk's address and exactly what is sent before the first contact. It uses the open
 * agentic web runtime (../runtime/) and has no other dependency.
 */
export class AskFirst {
  /**
   * :param desk: The desk's address, the folder that holds its agent-manifest.json.
   * :param confirm: async ({origin, plugins}) => true when the visitor agrees.
   * :param ask: Only for tests: replaces the call to the desk.
   */
  constructor({ desk, confirm, ask }) {
    this.desk = desk.replace(/\/$/, "");
    this.confirm = confirm;
    this.ask = ask ?? ((plugins) => this.askBridge(plugins));
    this.agreed = false;
  }

  /** The desk's facts about these plugins at these versions, or {ok: false, reason}. */
  async facts(plugins) {
    const origin = new URL(this.desk).origin;
    if (!this.agreed && !(await this.confirm({ origin, plugins }))) {
      return { ok: false, declined: true, reason: `You chose not to contact ${origin}, so nothing was checked.` };
    }
    this.agreed = true;
    try {
      return await this.ask(plugins);
    } catch (error) {
      return { ok: false, reason: `${origin} didn’t answer, so nothing was checked. ${error.message ?? ""}`.trim() };
    }
  }

  /** Passes only when the desk knows of no hole in every one of these versions. */
  async check(plugins) {
    const answer = await this.facts(plugins);
    if (!answer.ok) return answer;
    const refused = plugins.flatMap(({ plugin, version }) => {
      // If the desk answers twice for one plugin, the worse answer counts.
      const same = answer.checked.filter((c) => c.plugin === plugin && c.installed === version);
      const found = same.find((c) => c.status !== "nothing_known") ?? same[0];
      if (found?.status === "nothing_known") return [];
      if (!found) return [`${plugin} ${version}: PHPatch gave no answer for it.`];
      const instead = found.updateTo ? ` The lowest version with none is ${found.updateTo}.` : "";
      return [found.knownHoles
        ? `${found.name} ${version} still has ${found.knownHoles} known ${found.knownHoles === 1 ? "hole" : "holes"}.${instead}`
        : `${found.name} ${version}: ${found.advice}`];
    });
    return refused.length ? { ok: false, reason: refused.join(" "), refused } : { ok: true, dataFrom: answer.dataFrom, credit: answer.credit };
  }

  async askBridge(plugins) {
    const { ActionBridgeClient } = await import("../runtime/action-transport.js");
    const bridge = new ActionBridgeClient(`${this.desk}/bridge/action-bridge.html`, "PHPatch Update Desk");
    try {
      await bridge.connect();
      const reply = await bridge.request("execute", { name: "find_safe_versions", args: { plugins }, requestId: crypto.randomUUID() });
      // Some runtimes wrap the result in a receipt.
      const result = reply?.result ?? reply;
      if (!result || typeof result.ok !== "boolean") throw new Error("Its answer couldn’t be read.");
      return result;
    } finally {
      bridge.dispose();
    }
  }
}
