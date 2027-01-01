import { CLIENTS } from "./clients.js";

/** Compares dotted versions number by number. Enough to refuse going backwards. 5.0-beta2 comes before 5.0. */
export function newer(a, b) {
  const [[x, preA], [y, preB]] = [a, b].map((v) => {
    const [, numbers, rest] = /^v?([\d.]*)(.*)$/i.exec(v.trim());
    return [numbers.split(".").map((n) => Number.parseInt(n, 10) || 0), /^[-._]?(alpha|beta|rc|dev|pre)/i.test(rest)];
  });
  for (let i = 0; i < Math.max(x.length, y.length); i++) if ((x[i] ?? 0) !== (y[i] ?? 0)) return (x[i] ?? 0) > (y[i] ?? 0);
  return preB && !preA;
}

/** The agency's update plans, and the rules for changing them. It knows nothing about the page. */
export class Plans {
  constructor(gate) {
    this.gate = gate;
    this.version = 0;
    this.plans = new Map();
  }

  client(id) { return CLIENTS.find((c) => c.id === id) ?? null; }

  state() {
    return {
      version: this.version,
      clients: CLIENTS.map((c) => ({ id: c.id, name: c.name, note: c.contact, plugins: c.plugins.map((p) => ({ ...p })), plan: structuredClone(this.plans.get(c.id) ?? null) })),
    };
  }

  /** All or nothing: one version with a known hole and the plan stays as it was. */
  async plan(id, updates) {
    const client = this.client(id);
    if (!client) return { ok: false, reason: "There is no client with that id." };
    if (this.plans.get(id)?.approved) return { ok: false, reason: `${client.name}’s plan is already approved.` };
    if (!updates?.length) return { ok: false, reason: "Choose at least one plugin to update." };
    const items = [];
    for (const { plugin, version } of updates) {
      const have = client.plugins.find((p) => p.plugin === plugin);
      if (!have) return { ok: false, reason: `${client.name} doesn’t have ${plugin}.` };
      if (items.some((i) => i.plugin === plugin)) return { ok: false, reason: `${have.name} is in the list twice.` };
      if (!newer(version, have.installed)) return { ok: false, reason: `${have.name} is at ${have.installed} already, so ${version} isn’t an update.` };
      items.push({ plugin, name: have.name, from: have.installed, to: version });
    }
    const check = await this.gate.check(items.map((i) => ({ plugin: i.plugin, version: i.to })));
    if (!check.ok) return { ok: false, reason: check.reason };
    // The visitor may have approved it in another way while the desk was answering.
    if (this.plans.get(id)?.approved) return { ok: false, reason: `${client.name}’s plan is already approved.` };
    this.version++;
    this.plans.set(id, { items, checkedWith: "PHPatch Update Desk", dataFrom: check.dataFrom, approved: false });
    return { ok: true, version: this.version, client: client.name, planned: items, dataFrom: check.dataFrom };
  }

  /** What approving would do. Changes nothing. */
  checkApproval({ client: id, expectedVersion }) {
    const client = this.client(id);
    const plan = this.plans.get(id);
    if (!client) return { ok: false, reason: "There is no client with that id." };
    if (!plan) return { ok: false, reason: `${client.name} has no plan yet.` };
    if (plan.approved) return { ok: false, reason: `${client.name}’s plan is already approved.` };
    if (expectedVersion !== this.version) return { ok: false, reason: "The plan changed. Look at it again before approving." };
    const left = client.plugins.filter((p) => !plan.items.some((i) => i.plugin === p.plugin));
    return { ok: true, details: {
      Client: client.name,
      Updates: plan.items.map((i) => `${i.name} ${i.from} to ${i.to}`).join(", "),
      ...(left.length && { "Not in this plan": left.map((p) => `${p.name} ${p.installed}`).join(", ") }),
      "Checked with": `PHPatch, data from ${plan.dataFrom}`,
    } };
  }

  /** Asks the desk again first: a hole may have become known since the plan was saved. */
  async approve(args) {
    const before = this.checkApproval(args);
    if (!before.ok) return before;
    const plan = this.plans.get(args.client);
    const again = await this.gate.check(plan.items.map((i) => ({ plugin: i.plugin, version: i.to })));
    if (!again.ok) return { ok: false, reason: `Not approved. ${again.reason}` };
    // The plan may have changed, or been approved in another way, while the desk was answering.
    const check = this.checkApproval(args);
    if (!check.ok) return check;
    plan.dataFrom = again.dataFrom;
    this.version++;
    plan.approved = true;
    plan.order = `FW-${String(this.version).padStart(4, "0")}`;
    return { ok: true, order: plan.order, client: this.client(args.client).name, updates: structuredClone(plan.items), version: this.version };
  }
}
