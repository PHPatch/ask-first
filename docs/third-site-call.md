# A call from a third website

On January 1, 2027 we called the live Update Desk from `https://nothrow.amplify.app`. That is another project of ours, with no agent and nothing to do with plugins. Nothing was installed on it. We ran this in the browser's console:

```js
const { AskFirst } = await import("https://fernway-web-care.amplify.app/js/ask-first.js");
const gate = new AskFirst({
  desk: "https://phpatch-update-desk.amplify.app",
  confirm: async ({ origin, plugins }) => true, // A real site shows its visitor a card here.
});
await gate.check([{ plugin: "wp-rocket", version: "3.24.2" }]);
await gate.check([{ plugin: "wp-rocket", version: "3.24.4" }]);
```

What came back:

| Version | Result |
| --- | --- |
| 3.24.2 | Refused: "WP Rocket 3.24.2 still has 2 known holes. The lowest version with none is 3.24.4." |
| 3.24.4 | Passed, with data from January 1, 2027 |

This shows that the desk answers other websites. It doesn't show that other people use it yet.

You can repeat it on any site whose security policy allows loading scripts from, and framing, these two addresses.
