import { CREDIT, findSafeVersions } from "./checker.js";

const el = (tag, text, cls) => Object.assign(document.createElement(tag), { textContent: text ?? "", className: cls ?? "" });
const $ = (s) => document.querySelector(s);

/** "wp-rocket 3.24.1" on each line. The version is the last word that starts with a digit. */
export function readLines(text) {
  return text.split("\n").map((l) => l.trim()).filter(Boolean).map((l) => {
    const m = /^(.*?)[\s,:@]+v?(\d\S*)$/.exec(l);
    return m ? { plugin: m[1], version: m[2] } : { plugin: l, version: "" };
  });
}

export class Desk {
  static page = new Desk();
  last = null;

  getState() {
    return { listOnPage: $("#list").value, latestAnswer: this.last };
  }

  /** The form and the assistant both come through here. */
  async show(plugins) {
    $("#list").value = plugins.map((p) => `${p.plugin} ${p.version}`.trim()).join("\n");
    $("#status").textContent = "Checking…";
    const answer = await findSafeVersions(plugins);
    this.last = answer;
    $("#answers").replaceChildren(...(answer.ok ? answer.checked.map(card) : []));
    $("#status").textContent = answer.ok
      ? `Data from ${answer.dataFrom}.${answer.sampleData ? " This is sample data." : ""}`
      : answer.reason;
    return answer;
  }
}

function card(r) {
  const li = el("li", "", r.status);
  li.append(el("h3", r.name), el("p", `Installed: ${r.installed ?? "no version given"}`, "soft"));
  if (r.status === "update") {
    li.append(el("p", `Update to ${r.updateTo} or later`, "go"));
    if (r.dontStopAt) li.append(el("p", `Don’t stop at ${r.dontStopAt.version}. It still has ${r.dontStopAt.stillOpen} open.`, "trap"));
    if (r.majorUpdate) li.append(el("p", "This is a major update, so test it on a copy of the site first."));
    const stairs = el("ol", "", "stairs");
    stairs.setAttribute("aria-label", "Known holes left at each version");
    const max = Math.max(...r.steps.map((s) => s.open));
    for (const s of r.steps) {
      const step = el("li", "", s.open ? "" : "done");
      const bar = el("span", "", "bar");
      bar.style.height = `${s.open ? 8 + Math.round((s.open / max) * 44) : 4}px`;
      step.append(el("span", s.open ? `${s.open} ${s.open === 1 ? "hole" : "holes"}` : "None known"), bar, el("span", s.version));
      stairs.append(step);
    }
    li.append(stairs);
  } else li.append(el("p", r.advice, r.status === "nothing_known" ? "go" : "trap"));
  if (r.worst) {
    const a = el("a", r.worst.title);
    Object.assign(a, { href: r.worst.link, target: "_blank", rel: "noreferrer" });
    const p = el("p", "Worst hole: ", "soft");
    p.append(a);
    li.append(p);
  }
  return li;
}

if (typeof window !== "undefined") {
  $("#credit").textContent = CREDIT;
  $("#check").addEventListener("submit", (e) => {
    e.preventDefault();
    const plugins = readLines($("#list").value);
    if (plugins.length) Desk.page.show(plugins);
    else $("#status").textContent = "Put one plugin and its version on each line.";
  });
  $("#example").addEventListener("click", () => Desk.page.show([{ plugin: "wp-rocket", version: "3.24.1" }, { plugin: "redirection", version: "5.0" }]));
  const url = new URL("update_desk", new URL("./", location.href)).href;
  $("#network-url").textContent = url;
  $("#origin").textContent = location.origin;
}
