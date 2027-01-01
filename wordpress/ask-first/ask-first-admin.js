// The Ask First page in wp-admin. Every version goes through the gate before WordPress is asked to update.
const s = JSON.parse(document.getElementById("af-settings").textContent);
const { AskFirst } = await import(s.gate);
const $ = (id) => document.getElementById(id);
const el = (tag, text, cls) => Object.assign(document.createElement(tag), { textContent: text ?? "", className: cls ?? "" });

const gate = new AskFirst({ desk: s.desk, confirm: askPerson });
const rows = new Map();
for (const p of s.plugins) {
  const tr = el("tr"), input = el("input"), cell = el("td"), installed = el("td", p.installed), says = el("td");
  Object.assign(input, { type: "text", value: s.suggest[p.plugin] ?? "" });
  input.setAttribute("aria-label", `Update ${p.name} to version`);
  cell.append(input);
  tr.append(el("td", p.name), installed, cell, says);
  $("af-rows").append(tr);
  rows.set(p.plugin, { ...p, input, installed, says });
}

function say(text, cls = "") { Object.assign($("af-status"), { textContent: text, className: cls }); }

/** A card the person has to answer. Resolves to true only for the first button. */
function card({ title, text, items, yes: yesText, no: noText }) {
  return new Promise((resolve) => {
    const d = el("dialog", "", "af-card"), list = el("ul"), yes = el("button", yesText, "button button-primary"), no = el("button", noText, "button");
    list.append(...items.map((i) => el("li", i)));
    yes.onclick = () => d.close("yes");
    no.onclick = () => d.close("no");
    d.onclose = () => { d.remove(); resolve(d.returnValue === "yes"); };
    d.append(el("h2", title), el("p", text), list, yes, " ", no);
    document.body.append(d);
    d.showModal();
  });
}

/** Shows the person where the list goes, and exactly what is in it. */
function askPerson({ origin, plugins }) {
  return card({
    title: "Ask PHPatch’s Update Desk?",
    text: `This page will send these plugin names and versions to ${origin}. Later checks on this page go there without asking again.`,
    items: plugins.map((p) => `${p.plugin} ${p.version}`),
    yes: "Send this list",
    no: "Don’t send",
  });
}

const holes = (n) => `${n} known ${n === 1 ? "hole" : "holes"}`;

/** The best version this site can run when it can't run the safe one, or null. With a version: that one, if it's just as good. */
const bestFor = (plugin, version = "") => ($("af-guard").checked ? ask("ask_first_best", { plugin, version }).catch(() => null) : null);

/** One request to this site's own WordPress. */
async function ask(action, fields = {}) {
  const reply = await fetch(s.ajax, { method: "POST", body: new URLSearchParams({ action, _ajax_nonce: s.nonce, ...fields }) }).then((r) => r.json());
  if (!reply.success) throw new Error(reply.data);
  return reply.data;
}

/** Why this site can't run a version, "" when it can, null when WordPress.org didn't say. */
const misfit = ({ plugin, version }) => ask("ask_first_fits", { plugin, version }).then((d) => d.misfit, () => null);

const decision = (d) => (d.stopped ? "Stopped" : d.failed ? "Not installed" : "Allowed");

let record = s.record;
function showRecord(rows) {
  record = rows;
  $("af-record").hidden = !rows.length && !$("af-guard").checked;
  $("af-csv").hidden = !rows.length;
  const empty = el("tr"), cell = el("td", "Nothing yet.");
  cell.colSpan = 6;
  empty.append(cell);
  $("af-decisions").replaceChildren(...(rows.length ? rows.map((d) => {
    const tr = el("tr");
    tr.append(el("td", d.when), el("td", d.plugin), el("td", d.from ? `${d.from} to ${d.version}` : `${d.version} (new)`), el("td", decision(d), d.stopped || d.failed ? "bad" : "good"), el("td", d.why), el("td", d.by));
    return tr;
  }) : [empty]));
}

$("af-csv").onclick = () => {
  // A leading =, +, - or @ would run as a formula in a spreadsheet.
  const safe = (v) => `"${String(v).replace(/^[=+\-@\t\r]/, "'$&").replaceAll('"', '""')}"`;
  const lines = [["When", "Plugin", "Installed version", "Requested version", "Decision", "Why", "Asked by"], ...record.map((d) => [d.when, d.plugin, d.from, d.version, decision(d), d.why, d.by])];
  const a = el("a");
  a.href = URL.createObjectURL(new Blob(["\ufeff" + lines.map((l) => l.map(safe).join(",")).join("\r\n")], { type: "text/csv" }));
  a.download = "ask-first-record.csv";
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 1000);
};

async function busy(work) {
  const buttons = [$("af-update"), $("af-find"), $("af-skip"), $("af-guard")];
  buttons.forEach((b) => { b.disabled = true; });
  try { await work(); } catch (e) { say(e.message, "bad"); } finally {
    await ask("ask_first_record").then(showRecord, () => {}); buttons.forEach((b) => { b.disabled = false; }); }
}

$("af-find").onclick = () => busy(async () => {
  say("Asking PHPatch…");
  const answer = await gate.facts([...rows.values()].map((r) => ({ plugin: r.plugin, version: r.installed.textContent })));
  if (!answer.ok) return say(answer.reason, "bad");
  say("Checking that this site can run them…");
  let cannot = 0, filled = 0;
  await Promise.all(answer.checked.map(async (c) => {
    const row = rows.get(c.plugin);
    if (!row) return;
    const no = c.updateTo ? await misfit({ plugin: c.plugin, version: c.updateTo }) : "";
    const best = no ? await bestFor(c.plugin) : null;
    if (no) cannot++;
    if (best) filled++;
    row.input.value = no ? best?.version ?? "" : c.updateTo ?? "";
    row.says.textContent = [c.advice, no && `This site can’t run ${c.updateTo}. ${no}`, best && `The best it can run is ${best.version}: ${holes(best.holes)} instead of ${best.had}.`, no === null && "WordPress.org didn’t say what it needs, so WordPress will check when it installs."].filter(Boolean).join(" ");
  }));
  if (cannot) return say(`${cannot} safe ${cannot === 1 ? "version" : "versions"} can’t run on this site yet. Ask your host to update it.${filled ? " Until then, the best version it can run is filled in." : $("af-guard").checked ? "" : " To see the best version it can run until then, turn the guard on and search again."}`, "bad");
  say(`Safe versions filled in. Data from ${answer.dataFrom}.`, "good");
});

/** Asks WordPress to install these versions. The guard, when it is on, has the last word. */
async function install(wanted) {
  for (const { plugin, version } of wanted) {
    const row = rows.get(plugin);
    say(`Updating ${row.name} to ${version}…`);
    const body = new URLSearchParams({ action: "ask_first_update", _ajax_nonce: s.nonce, plugin, version });
    const reply = await fetch(s.ajax, { method: "POST", body }).then((r) => r.json());
    if (!reply.success) return void say(`${row.name} wasn’t updated. ${reply.data}`, "bad");
    row.installed.textContent = reply.data.installed;
    row.input.value = "";
    row.says.textContent = `Updated to ${reply.data.installed}.`;
  }
  return true;
}

const typed = () => [...rows.values()].filter((r) => r.input.value.trim()).map((r) => ({ plugin: r.plugin, version: r.input.value.trim() }));

$("af-update").onclick = () => busy(async () => {
  const wanted = typed();
  if (!wanted.length) return say("Type a version, or press “Find safe versions”.", "bad");
  say("Checking each version with PHPatch…");
  let answer = await gate.check(wanted);
  // A version with holes passes only as the best one this site can run, and only if the person agrees.
  const forNow = [];
  if (answer.refused) {
    for (const w of wanted) {
      const best = await bestFor(w.plugin, w.version);
      if (best) forNow.push({ ...w, ...best, name: rows.get(w.plugin).name });
    }
    const rest = wanted.filter((w) => !forNow.some((f) => f.plugin === w.plugin));
    if (forNow.length) answer = rest.length ? await gate.check(rest) : { ok: true };
  }
  if (!answer.ok) {
    const better = [];
    for (const w of answer.refused ? wanted : []) {
      const best = forNow.some((f) => f.plugin === w.plugin) ? null : await bestFor(w.plugin);
      if (best) better.push(`This site can’t run ${rows.get(w.plugin).name} ${best.target}. ${best.misfit} The best it can run is ${best.version}, with ${holes(best.holes)}.`);
    }
    return say(["Not updated.", answer.reason, ...better].join(" "), "bad");
  }
  // Every version has to run here before any of them is installed.
  say("Checking that this site can run them…");
  for (const w of wanted) {
    const no = await misfit(w);
    if (no) return say(`Nothing was updated. This site can’t run ${rows.get(w.plugin).name} ${w.version}. ${no}`, "bad");
  }
  if (forNow.length && !(await card({
    title: "Install a version that still has known holes?",
    text: "This site can’t run the safe version yet. We found no version it can run with fewer known holes.",
    items: forNow.map((f) => `${f.name} ${f.version}: ${holes(f.holes)} instead of ${f.had}. ${f.target} has none. ${f.misfit}`),
    yes: "Install for now",
    no: "Cancel",
  }))) return say("Nothing was updated.");
  if (!(await install(wanted))) return;
  if (forNow.length) return say(`Updated. ${forNow.map((f) => `${f.name} ${f.version} still has ${holes(f.holes)}.`).join(" ")} Ask your host to update this site, then update again.`, "bad");
  say(`Updated. PHPatch knows of no hole in these versions (data from ${answer.dataFrom}).`, "good");
});

// Only offered while the guard is on: it shows that skipping this page's check isn't enough.
$("af-skip").onclick = () => busy(async () => {
  const wanted = typed();
  if (!wanted.length) return say("Type a version first.", "bad");
  if (await install(wanted)) say("Installed. The record below says why the guard allowed it.", "good");
});

function showGuard(on) {
  $("af-guard").checked = on;
  $("af-skip").hidden = $("af-try").hidden = !on;
  showRecord(record);
}
$("af-guard").onchange = (e) => busy(async () => {
  const body = new URLSearchParams({ action: "ask_first_guard", _ajax_nonce: s.nonce, on: e.target.checked ? "1" : "0" });
  const reply = await fetch(s.ajax, { method: "POST", body }).then((r) => r.json());
  if (!reply.success) { showGuard(!e.target.checked); throw new Error(reply.data); }
  showGuard(reply.data.on);
  say(reply.data.on ? "The guard is on." : "The guard is off. WordPress updates without asking.", reply.data.on ? "good" : "");
});
showGuard(s.guard);
