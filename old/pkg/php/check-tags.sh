#!/bin/sh

dir="${1:-.}"

find "$dir" -type d -name ".git" | while read -r gitdir; do
  repo="${gitdir%/.git}"

  head_commit=$(git -C "$repo" rev-parse HEAD 2>/dev/null) || continue
  last_tag=$(git -C "$repo" describe --tags --abbrev=0 2>/dev/null) || continue
  tag_commit=$(git -C "$repo" rev-list -n 1 "$last_tag" 2>/dev/null) || continue

  if [ "$head_commit" != "$tag_commit" ]; then
    echo "$repo"
    echo "  HEAD: $head_commit"
    echo "  TAG : $last_tag -> $tag_commit"
  fi
done