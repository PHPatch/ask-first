# How often does a security fix leave another known hole open?

Counted on January 1, 2027, across the 100 plugins at the top of WordPress.org's popular list.

| | Releases | Share | Plugins |
| --- | --- | --- | --- |
| Fixed a security hole published in 2026 | 395 | | 77 |
| Left another hole open that was **already public that day** | 61 | 15% | 27 |
| Have another known hole today | 317 | 80% | 65 |

The middle row is the one we quote. It doesn't depend on anything found later: on the day the fixed hole was published, another hole in that same release was already public, or was published the same day. The last row includes holes found afterwards, so it shows why an old fix is a bad place to stop, not that the fix was bad.

## How we counted

- For each hole, we took the newest release that fixed it. When a hole was fixed in several old branches at once, only that one counts.
- Holes that the source marks as informational are left out.
- "That day" is the day the hole's record was published, not the day of the release, because WordPress.org doesn't give release dates.
- The list is the plugins that are popular now, not the ones that were popular through 2026.

## Repeat it

```bash
node docs/count-fixes.mjs rows.csv
```

It needs Node.js 22 and nothing else. It asks WordPress.org for the list and PHPatch's public checker for the holes, and writes one row per release. The numbers move as new holes are published.

Vulnerability data: Wordfence Intelligence, © Defiant Inc.; CVE, © The MITRE Corporation.
