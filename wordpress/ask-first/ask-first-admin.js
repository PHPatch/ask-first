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

/** Shows the person where the list goes, and exactly what is in it. */
function askPerson({ origin, plugins }) {
  return new Promise((resolve) => {
    const d = el("dialog", "", "af-card"), list = el("ul"), yes = el("button", "Send this list", "button button-primary"), no = el("button", "Don’t send", "button");
    list.append(...plugins.map((p) => el("li", `${p.plugin} ${p.version}`)));
    yes.onclick = () => d.close("yes");
    no.onclick = () => d.close("no");
    d.onclose = () => { d.remove(); resolve(d.returnValue === "yes"); };
    d.append(el("h2", "Ask PHPatch’s Update Desk?"), el("p", `This page will send these plugin names and versions to ${origin}. Later checks on this page go there without asking again.`), list, yes, " ", no);
    document.body.append(d);
    d.showModal();
  });
}

async function busy(work) {
  const buttons = [$("af-update"), $("af-find")];
  buttons.forEach((b) => { b.disabled = true; });
  try { await work(); } catch (e) { say(e.message, "bad"); } finally { buttons.forEach((b) => { b.disabled = false; }); }
}

$("af-find").onclick = () => busy(async () => {
  say("Asking PHPatch…");
  const answer = await gate.facts([...rows.values()].map((r) => ({ plugin: r.plugin, version: r.installed.textContent })));
  if (!answer.ok) return say(answer.reason, "bad");
  for (const c of answer.checked) {
    const row = rows.get(c.plugin);
    if (!row) continue;
    row.says.textContent = c.advice;
    row.input.value = c.updateTo ?? "";
  }
  say(`Safe versions filled in. Data from ${answer.dataFrom}.`, "good");
});

$("af-update").onclick = () => busy(async () => {
  const wanted = [...rows.values()].filter((r) => r.input.value.trim()).map((r) => ({ plugin: r.plugin, version: r.input.value.trim() }));
  if (!wanted.length) return say("Type a version, or press “Find safe versions”.", "bad");
  say("Checking each version with PHPatch…");
  const answer = await gate.check(wanted);
  if (!answer.ok) return say(`Not updated. ${answer.reason}`, "bad");
  for (const { plugin, version } of wanted) {
    const row = rows.get(plugin);
    say(`Updating ${row.name} to ${version}…`);
    const body = new URLSearchParams({ action: "ask_first_update", _ajax_nonce: s.nonce, plugin, version });
    const reply = await fetch(s.ajax, { method: "POST", body }).then((r) => r.json());
    if (!reply.success) return say(`${row.name} wasn’t updated. ${reply.data}`, "bad");
    row.installed.textContent = reply.data.installed;
    row.input.value = "";
    row.says.textContent = `Updated. PHPatch knows of no hole in ${reply.data.installed}.`;
  }
  say(`Updated. PHPatch knows of no hole in these versions (data from ${answer.dataFrom}).`, "good");
});
