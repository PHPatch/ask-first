import { CLIENTS } from "./clients.js";

/** Compares dotted versions number by number. Enough to refuse going backwards. */
export function newer(a, b) {
  const [x, y] = [a, b].map((v) => v.split(/[.-]/).map((n) => Number.parseInt(n, 10) || 0));
  for (let i = 0; i < Math.max(x.length, y.length); i++) if ((x[i] ?? 0) !== (y[i] ?? 0)) return (x[i] ?? 0) > (y[i] ?? 0);
  return false;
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

  approve(args) {
    const check = this.checkApproval(args);
    if (!check.ok) return check;
    const plan = this.plans.get(args.client);
    this.version++;
    plan.approved = true;
    plan.order = `FW-${String(this.version).padStart(4, "0")}`;
    return { ok: true, order: plan.order, client: this.client(args.client).name, updates: structuredClone(plan.items), version: this.version };
  }
}
