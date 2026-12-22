#!/bin/sh
set -eu

revision=03baa50b871f2726562db06fe8df7090d6b5c6c9
source_url=https://github.com/AsyrafHussin/agent-skills.git
target=.agents/skills
set -- laravel-best-practices php-best-practices laravel-owasp-security \
    laravel-testing laravel-database-optimization

cd "$(git rev-parse --show-toplevel)"
for skill in "$@"; do
    git check-ignore -q "$target/$skill/SKILL.md" || {
        echo "Expected Git to ignore $target/$skill/SKILL.md" >&2
        exit 1
    }
done

source_dir=$(mktemp -d)
trap 'rm -r "$source_dir"' EXIT
git -C "$source_dir" init -q
git -C "$source_dir" fetch --quiet --depth=1 "$source_url" "$revision"
git -C "$source_dir" checkout -q "$revision" -- LICENSE
for skill in "$@"; do
    git -C "$source_dir" checkout -q "$revision" -- "skills/$skill"
    if [ -e "$target/$skill" ]; then
        diff -r "$source_dir/skills/$skill" "$target/$skill"
    fi
done

mkdir -p "$target"
cp -n "$source_dir/LICENSE" "$target/LICENSE"
for skill in "$@"; do
    if [ ! -e "$target/$skill" ]; then
        cp -R "$source_dir/skills/$skill" "$target/$skill"
    fi
    diff -r "$source_dir/skills/$skill" "$target/$skill"
    echo "Verified $skill"
done
