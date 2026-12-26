#!/usr/bin/env bash
# Makes a folder that AWS Amplify can deploy: bash hosting/pack.sh desk|agency OUTPUT
# A deployed agency calls the deployed desk instead of localhost.
set -euo pipefail
cd "$(dirname "$0")/.."
site=$1 out=$2
case $site in desk) name=phpatch-update-desk ;; agency) name=fernway-web-care ;; *) echo "desk or agency?"; exit 2 ;; esac
desk=${DESK_URL:-https://phpatch-update-desk.amplify.app}
rm -rf "$out" && mkdir -p "$out"
cp -R hosting/app hosting/pages hosting/package.json hosting/next.config.mjs "$out/"
[ -f hosting/package-lock.json ] && cp hosting/package-lock.json "$out/"
cp -R "$site" "$out/public"
{ grep -rl "http://localhost:8081" "$out/public" --include=*.json --include=*.hocon --include=*.html --include=*.js --exclude-dir=runtime || true; } | xargs -r sed -i "s#http://localhost:8081#$desk#g"
mv "$out/public/index.html" "$out/start.html" # The start page is a route; a file with the same name would collide with it.
cat > "$out/amplify.jsonc" <<J
{
  "name": "$name",
  "deploy": { "install": "npm ci", "build": "npx @aws-amplifygen3/adapter-nextjs", "output_directory": ".amplify" }
}
J
echo "$name is ready in $out"
