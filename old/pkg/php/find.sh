#!/usr/bin/env bash

dir="${1:-.}"

find "$dir" -type d -name ".git" | while read -r gitdir; do
  repo="${gitdir%/.git}"

  if [ -n "$(git -C "$repo" status --porcelain 2>/dev/null)" ] || \
     [ -n "$(git -C "$repo" log @{u}.. 2>/dev/null)" ]; then
    echo "$repo"
  fi
done