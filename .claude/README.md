# How AI works on this project

AI writes better code when it gets **the right context, a narrow job and checks it can't talk its way
past**. This folder provides all three.

## 1. Context: look up what's needed

A long prompt costs tokens and buries what matters, so context comes in layers. An agent loads only
what its task needs:

| Layer | What it answers | How it's loaded |
|---|---|---|
| `CLAUDE.md` | the stack, the key rules, and where everything is | automatically, except for QA |
| `context/dependency-map.md` | who calls what, who owns each table and cache key, what each request costs | one lookup at a time, with `tools/ctx` |
| `rules/` | how to write code in each layer | only for the layers being changed |
| `docs/architecture.md`, `decisions.md` | how it works, and why | one section at a time, with `tools/ctx` |
| `references/` | verified facts about the exact versions we use | when needed |
| `skills/` | step-by-step workflows | when used |

What a lookup costs, in approximate tokens (characters ÷ 4, measured 2026-11-29):

| Question | Whole file | `ctx` lookup |
|---|---|---|
| Who uses the `v2:product` cache key? | 5,809 (the map) | **337** |
| Everything about `OrderService`, the busiest class | 5,809 (the map) | **1,048** |
| How does placing an order work? | 10,694 (`architecture.md`) | **1,179** |

These are the sizes of single lookups, not the saving for a whole task: agents still read the code
itself.

**A wrong map is worse than no map**, because agents trust it. `ctx check` fails if a class in the
main code folders is missing from the map, or if the map names a service, controller, rule or similar
class that no longer exists. The architecture tests check the service dependencies, layers and routes
in the code. The rest, such as each method's callers, is covered by the `sync-dependency-map` skill.

## 2. Roles: one job, a fresh context, a short handoff

`/pipeline <task>` takes a request through five agents. The task can be text, a Markdown file or a
Jira key. Each agent starts fresh and passes on **one short file**, not a conversation. The next agent
gets the conclusions, without the dead ends that led to them.

```
task → analyzer → planner → PERSON APPROVES → implementer → code-reviewer → qa → report
        what?      how?                         build it      break it       use it
                                                   ▲              │          │
                                                   └── findings ──┴──────────┘   (2 rounds at most)
```

| Agent | Model | Handoff (token limit) | May write | Deliberately can't |
|---|---|---|---|---|
| `analyzer` | Sonnet | `01-analysis.md` (1,500) | its report | design the solution |
| `planner` | Opus | `02-plan.md` (2,500) | its report | change code |
| `implementer` | Sonnet | `03-implementation.md` (800) | its report, code, tests, docs | go beyond the approved files, or change its own guardrails |
| `code-reviewer` | Opus | `04-review.md` (1,500) | its report | change code, or see the implementer's report |
| `qa` | Sonnet | `05-qa.md` (1,500) | its report | read the code |

- **The stronger model goes where judgement matters most:** planning and review. Carrying out a
  detailed plan needs less.
- **Review and QA are independent.** The reviewer judges the diff, not the implementer's description
  of it. QA uses the app in Chrome and can't see the code, so it reports what actually happens.
- **The orchestrator is a skill, not a sixth agent.** It runs in your main conversation, so it can
  stop and ask you. It passes file names between agents, which keeps its own context small.

## 3. Guardrails: enforced, not just requested

A prompt is a request. These are checks:

| Risk | What stops it |
|---|---|
| An agent goes beyond its role | `hooks/guard.sh` checks **every tool call** against a list for that role. If it breaks or is missing, the call is blocked. It never grants permission: Claude Code's own permission checks still apply. `guard.test.sh` tests it, including attempts to get around it |
| Something changes despite the guard | `run tree` fingerprints all the code git doesn't ignore before and after each read-only phase |
| The work grows beyond the plan | `run scope` compares every change, including new, deleted and committed files, with the approved file list |
| The plan changes after approval | Approval is tied to that exact file, so any edit cancels it |
| Old test results pass for new code | Review and QA reports carry the code's fingerprint, so any later change makes them out of date |
| Tests run against old code | `run live` compares the app code, tests and config in the containers with the files on disk |
| Handoffs get long or vague | `run check` enforces the required sections, one clear status and the token limit |
| Agents go round in circles | 2 fix rounds at most, a turn limit for each agent, then a person decides |
| A ticket or web page contains hidden instructions | Agents treat them as data. Even if one is fooled, the guard still limits what it can do |

**People stay in charge.** You answer the open questions, approve the plan, and decide what to commit
and push. The pipeline never does either.

**It gets better over time.** When the reviewer finds a problem, it suggests a rule or test that would
have caught it. If you add one, agents don't have to catch that problem again.

## Run it

You need the app running with its source mounted (`make install` once, then `make up`), Claude Code
opened in this folder, `jq`, and the Claude in Chrome extension for QA. On Windows, use WSL.

**Accept Claude Code's trust prompt for this folder.** The guard only runs in a trusted folder. Without
it, the checks between phases still catch code changes, but only after they happen.

```
/pipeline Keep the catalog filters in the URL
/pipeline docs/some-task.md
/pipeline ABC-123                     # needs a Jira connection, as below
/pipeline resume catalog-url-filters
```

For Jira, connect Atlassian in claude.ai, or add an MCP server called `jira`. The analyzer can only
read tickets. Each run is saved in `.claude/runs/<slug>/`, including a log of every phase.

Use it for changes worth planning. Five agents cost more than one conversation, so for a typo or a
one-line fix, just ask Claude directly.

## A real run

[`runs/catalog-url-filters/`](runs/catalog-url-filters/) is the first one. Review rejected the code three
times before passing it. QA found no failures, but **ended as blocked** because it couldn't finish its
scroll checks. [How this was built](../docs/how-it-was-built.md#6-the-ai-pipeline-and-a-real-run) covers
what each step found and what we learned.

## Known limits

- The guard blocks the tool agents use to send their final reply (`SubagentHandback`). This happened to
  every agent in the first run. The report files carry the results, so nothing was lost.
- In Claude Code's permission prompts, choose to allow something **once**. "Always" can save the choice in
  `.claude/settings.json`. That changes the fingerprint and stops the run. `settings.local.json` is
  ignored by git, so it doesn't.
- The guard controls tool calls; it isn't a sandbox. The implementer writes tests and then runs them,
  so its code does run, but inside the app's containers, which don't contain this folder.
- `ctx check` can't tell whether every description in the map is right, only that the classes match.
- The token limits cover the handoff files, not the whole run. `run.md` records the tokens each agent
  used, when Claude Code reports them.
