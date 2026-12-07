#!/usr/bin/env bash
# Stage and verify the exact distributable tree; never rewrite an existing SVN tag.
set -euo pipefail
mode=$1
version=$2
[[ "$mode" == verify || "$mode" == publish ]]
version_pattern='^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$'
[[ "$version" =~ $version_pattern ]] || { echo 'Expected a numeric X.Y.Z version' >&2; exit 1; }
root=$(cd "$(dirname "$0")/.." && pwd)
cd "$root"
url=https://plugins.svn.wordpress.org/dendrila-simple-edit
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
pkg="$tmp/package"
mkdir "$pkg"
cp dendrila-simple-edit.php readme.txt LICENSE.txt "$pkg/"
cp -R includes assets languages "$pkg/"
grep -Fx " * Version: $version" "$pkg/dendrila-simple-edit.php"
grep -Fx "define('DENDRILA_SIMPLE_EDIT_VERSION', '$version');" "$pkg/dendrila-simple-edit.php"
grep -Fx "Stable tag: $version" "$pkg/readme.txt"
if find "$pkg" -type l -print -quit | grep -q .; then echo 'Symlinks not allowed' >&2; exit 1; fi
if find "$pkg" -print | grep -Ei '(^|/)(tests|docs|wordpressorg-assets|\.git|\.github)(/|$)|(^|/)(icon-[0-9]+x[0-9]+|banner-[0-9]+x[0-9]+|screenshot-[0-9]+)\.(png|jpe?g|gif|webp)$'; then
  echo 'Unexpected directory-only artwork or development files in plugin package' >&2; exit 1
fi
art_pattern='^(icon-(128x128|256x256)\.(png|jpe?g)|icon\.svg|banner-(772x250|1544x500)\.(png|jpe?g)|screenshot-[1-9][0-9]*\.(png|jpe?g|gif|webp))$'
for file in wordpressorg-assets/*; do
  [[ -f "$file" && ! -L "$file" && "$(basename "$file")" =~ $art_pattern ]] || { echo "Invalid directory artwork: $file" >&2; exit 1; }
done
svn_read() { svn "$@" --non-interactive --no-auth-cache; }
tags=$(svn_read ls "$url/tags/")
current=$(svn_read cat "$url/trunk/readme.txt" | sed -n 's/^Stable tag: *//p' | tr -d '\r')
[[ "$current" =~ $version_pattern ]] || { echo 'Cannot determine current stable SVN version' >&2; exit 1; }
if grep -Fxq "$version/" <<< "$tags"; then
  [[ "$mode" == verify ]] || { echo 'This SVN tag already exists; refusing to overwrite it' >&2; exit 1; }
  svn_read export --quiet "$url/tags/$version" "$tmp/published"
  diff -qr "$pkg" "$tmp/published"
  if [[ "$version" == "$current" ]]; then
    svn_read export --quiet "$url/trunk" "$tmp/live-trunk"
    diff -qr "$pkg" "$tmp/live-trunk"
  fi
  svn_read export --quiet "$url/assets" "$tmp/live-assets"
  for file in wordpressorg-assets/*; do cmp "$file" "$tmp/live-assets/$(basename "$file")"; done
  echo "Verified existing SVN $version: package and directory artwork match."
  exit 0
fi
[[ "$version" != "$current" && "$(printf '%s\n%s\n' "$current" "$version" | sort -V | tail -n 1)" == "$version" ]] || { echo 'New version must exceed the current stable SVN version' >&2; exit 1; }
svn_read checkout --quiet --depth immediates "$url" "$tmp/svn"
cd "$tmp/svn"
svn_read update --quiet --set-depth infinity trunk assets
rsync -a --checksum --no-times --delete "$pkg/" trunk/
python3 - <<'PY'
import subprocess, xml.etree.ElementTree as ET
tree = ET.fromstring(subprocess.check_output(['svn', 'status', '--xml', 'trunk']))
missing = sorted((e.attrib['path'] for e in tree.findall('.//entry') if e.find('wc-status').attrib['item'] == 'missing'), key=lambda p: (p.count('/'), p))
removed = []
for path in missing:
    if any(path == p or path.startswith(p + '/') for p in removed):
        continue
    subprocess.run(['svn', 'delete', '--force', path], check=True)
    removed.append(path)
PY
cp -a "$root"/wordpressorg-assets/* assets/
svn add --force --no-ignore trunk assets
svn copy trunk "tags/$version"
diff -qr "$pkg" trunk
diff -qr "$pkg" "tags/$version"
svn status
if [[ "$mode" == verify ]]; then
  echo "Dry run: prepared $version without changing the remote SVN repository."
  exit 0
fi
[[ -n "${SVN_PASSWORD:-}" ]] || { echo 'SVN_PASSWORD is missing; nothing has been published.' >&2; exit 1; }
# Recheck current public version and destination tag immediately before the commit.
[[ "$(svn_read cat "$url/trunk/readme.txt" | sed -n 's/^Stable tag: *//p' | tr -d '\r')" == "$current" ]] || { echo 'SVN trunk changed during preparation' >&2; exit 1; }
latest_tags=$(svn_read ls "$url/tags/")
if grep -Fxq "$version/" <<< "$latest_tags"; then echo 'SVN tag created concurrently; aborting' >&2; exit 1; fi
printf '%s\n' "$SVN_PASSWORD" | svn commit --username juliane16 --password-from-stdin --non-interactive --no-auth-cache trunk "tags/$version" assets -m "Release Dendrila Simple Edit $version"
unset SVN_PASSWORD
svn_read export --quiet "$url/tags/$version" "$tmp/published"
svn_read export --quiet "$url/trunk" "$tmp/live-trunk"
diff -qr "$pkg" "$tmp/published"
diff -qr "$pkg" "$tmp/live-trunk"
svn_read export --quiet "$url/assets" "$tmp/live-assets"
for file in "$root"/wordpressorg-assets/*; do cmp "$file" "$tmp/live-assets/$(basename "$file")"; done
svn_read info "$url/tags/$version"
echo "Published and verified Dendrila Simple Edit $version on SVN."
