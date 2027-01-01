import { AskFirst } from "./ask-first.js";
import { CLIENTS } from "./clients.js";
import { DESK } from "./desk-address.js";
import { Plans } from "./plans.js";

const el = (tag, text, cls) => Object.assign(document.createElement(tag), { textContent: text ?? "", className: cls ?? "" });
const $ = (s) => document.querySelector(s);

/** The page's own card before it contacts the desk: where, and exactly what is sent. */
function askVisitor({ origin, plugins }) {
  return new Promise((resolve) => {
    const d = el("dialog", "", "assistant-review");
    const h = el("h2", "Ask PHPatch’s Update Desk?");
    h.tabIndex = -1;
    h.autofocus = true;
    const list = el("ul");
    list.append(...plugins.map((p) => el("li", `${p.plugin} ${p.version}`)));
    const yes = el("button", "Send this list");
    const no = el("button", "Don’t send", "assistant-decline");
    yes.addEventListener("click", () => d.close("yes"));
    no.addEventListener("click", () => d.close("no"));
    d.addEventListener("close", () => { d.remove(); resolve(d.returnValue === "yes"); });
    d.append(h, el("p", `This page will send these plugin names and versions to ${origin}. It won’t send the client’s name. Later checks in this tab go there without asking again.`), list, yes, no);
    document.body.append(d);
    d.showModal();
  });
}

export class Agency {
  static page = new Agency();
  selected = CLIENTS[0].id;

  constructor(gate = new AskFirst({ desk: DESK, confirm: askVisitor })) {
    this.gate = gate;
    this.plans = new Plans(gate);
  }

  getState() { return { ...this.plans.state(), clientOnPage: this.selected, updateDeskPage: `${DESK}/` }; }
  checkApproval(args) { return this.plans.checkApproval(args); }

  select(id) { this.selected = id; this.say(""); this.render(); }

  async planUpdates({ client, updates }) {
    if (this.plans.client(client)) this.selected = client;
    this.render(new Map(updates.map((u) => [u.plugin, u.version])));
    this.say("Checking each version with PHPatch…");
    const result = await this.plans.plan(client, updates);
    this.say(result.ok ? `Plan saved. PHPatch knows of no hole in these versions (data from ${result.dataFrom}).` : result.reason, result.ok ? "good" : "bad");
    this.render(result.ok ? undefined : new Map(updates.map((u) => [u.plugin, u.version])));
    return result;
  }

  async approvePlan(args) {
    this.say("Checking the plan with PHPatch once more…");
    const result = await this.plans.approve(args);
    if (result.ok) {
      this.selected = args.client;
      this.say("");
      this.render();
    } else this.say(result.reason, "bad");
    return result;
  }

  /** "Find safe versions": fills the plan's boxes with the versions PHPatch names. */
  async suggest() {
    const client = this.plans.client(this.selected);
    this.say("Asking PHPatch…");
    const answer = await this.gate.facts(client.plugins.map((p) => ({ plugin: p.plugin, version: p.installed })));
    if (!answer.ok) return this.say(answer.reason, "bad");
    this.render(new Map(answer.checked.filter((c) => c.updateTo).map((c) => [c.plugin, c.updateTo])), answer.checked);
    this.say(`PHPatch answered with data from ${answer.dataFrom}. Check the versions, then save the plan.`, "good");
  }

  say(text, tone = "") {
    $("#message").textContent = text;
    $("#message").className = tone;
  }

  render(typed = new Map(), facts = []) {
    const client = this.plans.client(this.selected);
    const plan = this.plans.plans.get(client.id);
    $("#clients").replaceChildren(...CLIENTS.map((c) => {
      const b = el("button", c.name);
      b.type = "button";
      b.setAttribute("aria-pressed", String(c.id === client.id));
      const done = this.plans.plans.get(c.id);
      b.append(el("small", done?.approved ? "Approved" : done ? "Waiting for approval" : `${c.plugins.length} plugins to review`));
      b.addEventListener("click", () => this.select(c.id));
      return b;
    }));
    $("#client-name").textContent = client.name;
    $("#client-note").textContent = client.contact;
    $("#rows").replaceChildren(...client.plugins.map((p) => {
      const row = el("tr");
      const item = plan?.items.find((i) => i.plugin === p.plugin);
      const input = Object.assign(el("input"), { name: p.plugin, value: typed.get(p.plugin) ?? item?.to ?? "", disabled: !!plan?.approved, autocomplete: "off", inputMode: "decimal" });
      input.setAttribute("aria-label", `Planned version of ${p.name}`);
      const name = el("th", p.name);
      name.scope = "row";
      const cell = el("td");
      cell.append(input);
      const found = facts.find((f) => f.plugin === p.plugin);
      row.append(name, el("td", p.installed), cell, el("td", found?.advice ?? (item ? "No known hole in the planned version" : ""), "note"));
      return row;
    }));
    $("#work").hidden = !!plan?.approved;
    $("#approve").disabled = !plan || plan.approved;
    $("#order").hidden = !plan?.approved;
    if (plan?.approved) {
      $("#order-id").textContent = `Work order ${plan.order}`;
      $("#order-items").replaceChildren(...plan.items.map((i) => el("li", `${i.name}: update ${i.from} to ${i.to}`)));
      $("#order-check").textContent = `Checked with PHPatch, data from ${plan.dataFrom}. Back up the site first.`;
    }
  }
}

if (typeof window !== "undefined") {
  Agency.page.render();
  $("#suggest").addEventListener("click", () => Agency.page.suggest());
  $("#plan").addEventListener("submit", (e) => {
    e.preventDefault();
    const updates = [...new FormData(e.target)].map(([plugin, v]) => ({ plugin, version: String(v).trim() })).filter((u) => u.version);
    if (updates.length) Agency.page.planUpdates({ client: Agency.page.selected, updates });
    else Agency.page.say("Type at least one version, or find safe versions first.", "bad");
  });
  $("#approve").addEventListener("click", async () => {
    // The same dialog the assistant's approval gets.
    const { AssistantMount } = await import("../site.js");
    const args = { client: Agency.page.selected, expectedVersion: Agency.page.plans.version };
    const content = AssistantMount.dialogContent({ action: "approve_plan", origin: location.origin, effect: "irreversible", arguments: args });
    if (content.refusal) return Agency.page.say(content.refusal, "bad");
    if (await new Promise((done) => AssistantMount.openDialog(content, done))) {
      await Agency.page.approvePlan(args);
    }
  });
}
