// The start page: the site's own index.html, unchanged. (Rewriting "/" to a file does not work on Amplify.)
import { readFileSync } from "node:fs";
export const dynamic = "force-static";
export function GET() {
  return new Response(readFileSync("public/index.html", "utf8"), { headers: { "Content-Type": "text/html; charset=utf-8" } });
}
