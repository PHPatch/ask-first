# How often does a release that fixed a security hole have another one?

Counted on January 1, 2027, across the 100 plugins at the top of WordPress.org's popular list.

| | Releases | Share | Plugins |
| --- | --- | --- | --- |
| Fixed a hole published in 2026, and **have another known hole today** | 317 of 395 | 80% | 65 |
| Already had another public hole on the day the first fixed hole was published | 32 of 390 | 8% | 20 |

Most of the other holes were found later. So the fix wasn't usually bad when it came out. It's a bad place to stop now, and nobody can tell that from the version number. That's why the check belongs at the moment of the update.

## How we counted

- For each hole, we took the newest release that fixed it. When a hole was fixed in several old branches at once, only that one counts.
- Holes that the source marks as informational are left out.
- The second row uses the day the hole's record was published, not the day of the release. When a release fixed several holes, the earliest date counts. The two totals differ because five releases fixed one hole published before 2026 and another published in 2026.
- Releases often come out before their hole is made public. In a separate check against the dates of WordPress.org's release tags, which this script doesn't do, at most 6 of 385 releases had another public hole on or before release day.
- The list is the plugins that are popular now, not the ones that were popular through 2026.

## Correction

For about an hour on January 1, 2027, this page and our video said that 61 of 395 fixes left another hole open that was already public that day. That was wrong. When a release fixed several holes, the script used the latest date instead of the earliest. The right figure is 32 of 390.

## Repeat it

```bash
node docs/count-fixes.mjs rows.csv
```

It needs Node.js 22 and nothing else. It asks WordPress.org for the list and PHPatch's public checker for the holes, and writes one row per release. The numbers move as new holes are published.

Vulnerability data: Wordfence Intelligence, © Defiant Inc.; CVE, © The MITRE Corporation.
