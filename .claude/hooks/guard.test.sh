#!/usr/bin/env bash
# Tests for guard.sh: what each role may and may not do. Run: bash .claude/hooks/guard.test.sh
set -uo pipefail
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
root=$(cd "$here/../.." && pwd)
passed=0 failed=0

expect() { # allow|block role tool key value
  local want=0 got=0
  [ "$1" = block ] && want=2
  jq -n --arg tool "$3" --arg key "$4" --arg value "$5" '{tool_name: $tool, tool_input: {($key): $value}}' |
    bash "$here/guard.sh" "$2" >/dev/null 2>&1 || got=$?
  if [ "$got" = "$want" ]; then passed=$((passed + 1)); else
    failed=$((failed + 1)); echo "FAIL: expected $1 (exit $want), got exit $got: $2 $3 $5"
  fi
}
run=$root/.claude/runs/demo
ex='docker compose exec -T'

# Each role writes its own report and no other.
roles=(analyzer planner implementer code-reviewer qa)
reports=(01-analysis 02-plan 03-implementation 04-review 05-qa)
for i in "${!roles[@]}"; do for j in "${!reports[@]}"; do
  if [ "$i" = "$j" ]; then want=allow; else want=block; fi
  expect "$want" "${roles[$i]}" Write file_path "$run/${reports[$j]}.md"
done; done

# Only the implementer changes code, and never its own guardrails.
for role in analyzer planner code-reviewer qa; do expect block $role Edit file_path "$root/backend/app/Helpers/Money.php"; done
expect allow implementer Edit file_path "$root/backend/app/Helpers/Money.php"
expect allow implementer Write file_path "$root/.claude/context/dependency-map.md"
for path in .claude/hooks/guard.sh .claude/agents/qa.md .claude/tools/run .claude/settings.json .claude/skills/pipeline/SKILL.md \
  .claude/runs/demo/.approved .git/config .env backend/.env compose.yaml Makefile backend/vendor/autoload.php; do
  expect block implementer Write file_path "$root/$path"
done
expect block implementer Write file_path "$root/backend/../.claude/hooks/guard.sh"
expect block implementer Write file_path /etc/hosts

# Private files stay private. QA can't read the code, and the review can't lean on the implementer's report.
for role in "${roles[@]}"; do
  expect block $role Read file_path "$root/backend/.env"
  expect block $role Read file_path "$root/.local/HANDOFF.md"
  expect block $role Read file_path /etc/passwd
done
expect allow analyzer Read file_path "$root/backend/app/Helpers/Money.php"
expect block qa Read file_path "$root/frontend/src/App.tsx"
expect block qa Grep pattern Money
expect allow qa Read file_path "$run/02-plan.md"
expect block code-reviewer Read file_path "$run/03-implementation.md"
expect allow code-reviewer Read file_path "$root/backend/app/Helpers/Money.php"
expect block analyzer Glob pattern '/etc/*'
expect block analyzer Grep glob '**/.env'
expect allow analyzer Grep glob '*.php'

# Commands: an exact list per role, and no shell syntax.
expect allow analyzer Bash command '.claude/tools/ctx find OrderService'
expect allow planner Bash command '.claude/tools/ctx section architecture 7. Order placement'
expect block planner Bash command "$ex app php artisan test"
expect allow code-reviewer Bash command "$ex app php artisan test --filter=PlaceOrderTest"
expect allow code-reviewer Bash command '.claude/tools/run diff demo --stat'
expect block code-reviewer Bash command "$ex app vendor/bin/pint"
expect allow implementer Bash command "$ex app vendor/bin/pint"
expect allow implementer Bash command "$ex frontend npx vitest run src/api/apiCalls.test.tsx"
expect block implementer Bash command "$ex frontend npx vitest run --update"
expect allow qa Bash command "$ex app smoke"
expect block qa Bash command "$ex app php artisan test"
for role in "${roles[@]}"; do for command in 'git push' 'git commit -m x' 'docker compose down -v' 'rm -rf backend' \
  '.claude/tools/run approve demo' '.claude/tools/ctx check; git push' '.claude/tools/ctx check && git push' \
  '.claude/tools/ctx find x > backend/x' '.claude/tools/ctx find $(whoami)' '.claude/tools/ctx find `whoami`' \
  $'.claude/tools/ctx check\ngit push' "$ex app sh -c id" "$ex app php artisan migrate:fresh" 'curl example.com'; do
  expect block $role Bash command "$command"
done; done

# The browser: QA only, this app only, and no tool that runs scripts or batches other calls.
nav=mcp__claude-in-chrome__navigate
expect allow qa $nav url http://localhost:5173/review
for url in http://localhost:5173.example.com http://localhost:5173@example.com https://example.com http://localhost:8080 file:///etc/passwd; do
  expect block qa $nav url "$url"
done
expect block implementer $nav url http://localhost:5173/
expect allow qa mcp__claude-in-chrome__read_page filter all
expect block qa mcp__claude-in-chrome__javascript_tool text 1
expect block qa mcp__claude-in-chrome__browser_batch actions x
expect block planner mcp__claude-in-chrome__read_page filter all

expect allow qa ToolSearch query x
expect block implementer ToolSearch query x

# Tickets can be read, never changed. Unknown tools and roles are blocked.
expect allow analyzer mcp__jira__getJiraIssue issueIdOrKey ABC-1
expect block planner mcp__jira__getJiraIssue issueIdOrKey ABC-1
expect block analyzer mcp__jira__editJiraIssue issueIdOrKey ABC-1
expect block implementer Agent prompt x
expect block implementer NotebookEdit notebook_path "$root/backend/x.ipynb"
expect block stranger Read file_path "$root/README.md"

# When something is wrong, it blocks.
for broken in '' 'not json' '{}'; do
  got=0; printf '%s' "$broken" | bash "$here/guard.sh" analyzer >/dev/null 2>&1 || got=$?
  if [ "$got" = 2 ]; then passed=$((passed + 1)); else failed=$((failed + 1)); echo "FAIL: input '$broken' gave exit $got"; fi
done

echo "guard: $passed passed, $failed failed"
[ "$failed" = 0 ]
