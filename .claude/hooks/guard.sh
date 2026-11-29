#!/usr/bin/env bash
# PreToolUse hook: keeps each pipeline agent inside its role. Usage: guard.sh <role> < hook-input.json
# Exit 0 lets Claude Code's normal permission checks decide; exit 2 blocks the call. It never grants
# anything. Agents call it as `guard.sh <role> || exit 2`, so a crash or a missing file blocks too.
set -uo pipefail
role=${1:-unknown}
deny() { echo "Blocked for the $role agent: $1" >&2; exit 2; }

command -v jq >/dev/null || deny "the guard needs jq to read the call"
input=$(cat)
field() { jq -er "$1 // \"\"" <<<"$input" 2>/dev/null || deny "the call could not be read"; }
tool=$(field .tool_name) || exit 2
root=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd) || deny "the project root was not found"

case "$role" in
  analyzer)      report=01-analysis ;;
  planner)       report=02-plan ;;
  implementer)   report=03-implementation ;;
  code-reviewer) report=04-review ;;
  qa)            report=05-qa ;;
  *)             deny "unknown role" ;;
esac

# The project-relative path. Anything outside the project, or using "..", is refused.
relative() {
  local path=$1
  [[ "$path" != *..* && "$path" != *\\* && "$path" != *$'\n'* ]] || deny "unsafe path"
  case "$path" in
    "$root") echo . ;;
    "$root"/*) echo "${path#"$root"/}" ;;
    /* | ~*) deny "$path is outside the project" ;;
    *) echo "${path#./}" ;;
  esac
}

case "$tool" in
  Read | Grep | Glob)
    path=$(field '.tool_input.file_path // .tool_input.path') || exit 2
    path=$(relative "${path:-.}") || exit 2
    [[ ! "$path" =~ (^|/)\.env$ && ! "$path" =~ ^(\.git|\.local)(/|$) ]] || deny "$path is private"
    if [ "$tool" = Grep ]; then
      filter=$(field .tool_input.glob) || exit 2
      [[ "$filter" != *.env* && "$filter" != *..* && "$filter" != *.local* ]] || deny "that filter reaches private files"
    fi
    if [ "$tool" = Glob ]; then
      pattern=$(field .tool_input.pattern) || exit 2
      relative "$pattern" >/dev/null || exit 2
    fi
    case "$role" in
      qa) [[ "$path" =~ ^\.claude/runs/[a-z0-9-]+/(01-analysis|02-plan|05-qa)\.md$ || "$path" = README.md ]] ||
            deny "QA tests what a user sees: read the analysis, the plan and README.md, not the code" ;;
      code-reviewer) [[ ! "$path" =~ 03-implementation ]] ||
            deny "judge the diff, not the implementer's account of it" ;;
    esac ;;

  Write | Edit)
    path=$(field .tool_input.file_path) || exit 2
    path=$(relative "$path") || exit 2
    [ ! -L "$root/$path" ] || deny "$path is a symbolic link"
    [[ "$path" =~ ^\.claude/runs/[a-z0-9-]+/$report\.md$ ]] && exit 0
    [ "$role" = implementer ] || deny "it may only write its own report, $report.md"
    case "$path" in
      */.env | .env) deny "$path is private" ;;
      backend/vendor/* | frontend/node_modules/*) deny "$path is generated" ;;
      backend/* | frontend/* | docs/* | docker/* | scripts/* | README.md | .claude/context/* | .claude/rules/*) exit 0 ;;
      *) deny "$path is outside what the implementer may change" ;;
    esac ;;

  Bash)
    command=$(field .tool_input.command) || exit 2
    # Plain words only: no pipes, redirects, chaining, quotes, variables, globs or new lines.
    [[ "$command" =~ ^[A-Za-z0-9\ _./=:,@-]+$ ]] || deny "use one plain command, with no shell syntax"
    [[ "$command" != *..* ]] || deny "unsafe path"
    slug='[a-z0-9-]+'
    exec_='docker compose exec -T'
    context='^\.claude/tools/ctx (find [A-Za-z0-9_./:-]+|toc [a-z0-9-]+|section [a-z0-9-]+ [A-Za-z0-9 _./:-]+|check)$'
    history="^\.claude/tools/run (tree|diff $slug( --stat)?)$"
    checks="^($exec_ app php artisan test( --filter=[A-Za-z0-9_:]+| --testsuite=[A-Za-z]+)?|$exec_ app vendor/bin/pint --test|$exec_ app vendor/bin/phpstan analyse --no-progress|$exec_ frontend npx vitest run( src/[A-Za-z0-9_./-]+)?|$exec_ frontend npm run (lint|typecheck))$"
    case "$role" in
      analyzer | planner) [[ "$command" =~ $context ]] ;;
      code-reviewer)      [[ "$command" =~ $context || "$command" =~ $history || "$command" =~ $checks ]] ;;
      implementer)        [[ "$command" =~ $context || "$command" =~ $history || "$command" =~ $checks ||
                            "$command" = "$exec_ app vendor/bin/pint" ]] ;;
      qa)                 [ "$command" = "$exec_ app smoke" ] ;;
    esac || deny "that command is not on its list" ;;

  ToolSearch) # loads tool definitions; each call to a loaded tool still comes through here
    [[ "$role" = analyzer || "$role" = qa ]] || deny "it needs no extra tools" ;;

  mcp__claude-in-chrome__navigate)
    [ "$role" = qa ] || deny "only QA uses the browser"
    url=$(field .tool_input.url) || exit 2
    [[ "$url" =~ ^http://localhost:5173(/[^[:space:]]*)?$ || "$url" = back || "$url" = forward ]] ||
      deny "QA may only open http://localhost:5173" ;;

  mcp__claude-in-chrome__*)
    [ "$role" = qa ] || deny "only QA uses the browser"
    [[ "$tool" =~ __(tabs_context_mcp|tabs_create_mcp|tabs_close_mcp|read_page|find|computer|form_input|resize_window|read_console_messages|read_network_requests)$ ]] ||
      deny "$tool is not on its list" ;;

  mcp__*__getJiraIssue)
    [ "$role" = analyzer ] || deny "only the analyzer reads tickets" ;;

  *) deny "$tool is not on its list" ;;
esac
exit 0
